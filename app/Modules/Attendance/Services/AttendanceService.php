<?php

namespace App\Modules\Attendance\Services;

use App\Models\User;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Models\Shift;
use App\Modules\Attendance\Models\StaffSetting;
use App\Modules\Attendance\Support\AttendanceSettings;
use App\Modules\Attendance\Support\Geo;
use App\Modules\Core\Support\Notifier;
use App\Modules\Core\Support\StaffDirectory;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Chấm công bằng GPS: ghi giờ (theo server) và vị trí lúc bấm, tự phân loại Tại cửa hàng / Công tác / Chưa rõ.
 * Không chặn ai: quản lý từ chối, sửa hoặc xác nhận sau. Ba kiểu chấm: 1 lần/ngày, theo ca, theo giờ.
 */
class AttendanceService
{
    /**
     * Cài đặt áp dụng cho một nhân viên (riêng nếu có, không thì theo cài đặt chung).
     *
     * @return array{mode: string, start_time: string, tracked: bool, own_mode: ?string, own_start: ?string}
     */
    public function profile(int $userId): array
    {
        $s = AttendanceSettings::get();
        $own = StaffSetting::find($userId);
        $ownMode = $own && in_array($own->mode, AttendanceRecord::MODES, true) ? $own->mode : null;
        $ownStart = $own?->start_time ? substr((string) $own->start_time, 0, 5) : null;

        return [
            'mode' => $ownMode ?? $s['mode'],
            'start_time' => $ownStart ?? $s['start_time'],
            'tracked' => $own?->tracked ?? true,
            'own_mode' => $ownMode,
            'own_start' => $ownStart,
        ];
    }

    /** @return Collection<int, Shift> */
    public function shifts(bool $activeOnly = true): Collection
    {
        return Shift::query()->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->orderBy('position')->orderBy('start_time')->orderBy('id')->get();
    }

    /**
     * Gợi ý ca khi bấm "Vào ca": ca chưa chấm hôm nay đang diễn ra hoặc sắp bắt đầu (trước tối đa 60 phút),
     * gần giờ bắt đầu nhất; không có thì ca sắp tới gần nhất.
     *
     * @param  Collection<int, Shift>  $shifts
     * @param  array<int>  $takenIds
     */
    public function suggestShift(Collection $shifts, array $takenIds, ?CarbonInterface $now = null): ?Shift
    {
        $now = Carbon::instance($now ?? now());
        $date = $now->toDateString();
        $free = $shifts->reject(fn (Shift $s) => in_array($s->id, $takenIds, true));

        $current = $free->filter(function (Shift $s) use ($now, $date) {
            [$start, $end] = $this->shiftWindow($date, $s->startLabel(), $s->endLabel());

            return $now->gte($start->copy()->subMinutes(60)) && $now->lt($end);
        })->sortBy(fn (Shift $s) => abs($this->shiftWindow($date, $s->startLabel(), $s->endLabel())[0]->diffInMinutes($now)));

        if ($current->isNotEmpty()) {
            return $current->first();
        }

        return $free->filter(fn (Shift $s) => $this->shiftWindow($date, $s->startLabel(), $s->endLabel())[0]->gt($now))
            ->sortBy(fn (Shift $s) => $s->startLabel())->first();
    }

    /**
     * Vào ca (kiểu 1 lần/ngày: chấm công).
     *
     * @param  array{lat?: ?float, lng?: ?float, accuracy?: ?float}  $loc
     * @param  array{ip?: ?string, user_agent?: ?string}  $meta
     */
    public function checkIn(User $user, array $loc, ?int $shiftId = null, ?string $note = null, array $meta = []): AttendanceRecord
    {
        $record = $this->locked($user->id, function () use ($user, $loc, $shiftId, $note, $meta) {
            $now = now();
            $today = $now->toDateString();
            $profile = $this->profile($user->id);
            $settings = AttendanceSettings::get();
            $records = $this->dayRecords($user->id, $today)->reject(fn (AttendanceRecord $r) => $r->isRejected());
            $where = Geo::classify($loc['lat'] ?? null, $loc['lng'] ?? null, $loc['accuracy'] ?? null, $settings);

            $base = [
                'user_id' => $user->id,
                'user_name' => $user->name,
                'work_date' => $today,
                'mode' => $profile['mode'],
                'check_in_at' => $now,
                'in_lat' => $loc['lat'] ?? null,
                'in_lng' => $loc['lng'] ?? null,
                'in_accuracy' => isset($loc['accuracy']) ? (int) round($loc['accuracy']) : null,
                'in_distance' => $where['distance'],
                'in_place' => $where['place'],
                'in_note' => $this->cleanNote($note),
                'place' => $where['place'],
                'status' => AttendanceRecord::VALID,
                'source' => 'self',
                'created_by' => $user->id,
                'ip' => $meta['ip'] ?? null,
                'user_agent' => isset($meta['user_agent']) ? Str::limit($meta['user_agent'], 250, '') : null,
            ];

            switch ($profile['mode']) {
                case AttendanceRecord::DAILY:
                    if ($done = $records->first()) {
                        throw ValidationException::withMessages(['action' => 'Hôm nay bạn đã chấm công lúc '.$done->check_in_at->format('H:i').'.']);
                    }
                    $base += [
                        'workday' => 1,
                        'expected_start' => $profile['start_time'],
                        'late_minutes' => $this->lateMinutes($now, $today, $profile['start_time'], $settings['grace_minutes']),
                    ];
                    break;

                case AttendanceRecord::HOURS:
                    if ($open = $records->first(fn (AttendanceRecord $r) => $r->isOpen())) {
                        throw ValidationException::withMessages(['action' => 'Bạn đang trong ca từ '.$open->check_in_at->format('H:i').'. Hãy bấm Ra ca trước.']);
                    }
                    // Chỉ lượt đầu tiên trong ngày mới xét đi trễ
                    $base += [
                        'expected_start' => $records->isEmpty() ? $profile['start_time'] : null,
                        'late_minutes' => $records->isEmpty() ? $this->lateMinutes($now, $today, $profile['start_time'], $settings['grace_minutes']) : 0,
                    ];
                    break;

                case AttendanceRecord::SHIFT:
                    $shifts = $this->shifts();
                    if ($shifts->isEmpty()) {
                        throw ValidationException::withMessages(['action' => 'Cửa hàng chưa khai báo ca làm việc. Báo quản lý vào Cài đặt chấm công.']);
                    }
                    $taken = $records->pluck('shift_id')->filter()->map(fn ($id) => (int) $id)->all();
                    $shift = $shiftId ? $shifts->firstWhere('id', $shiftId) : $this->suggestShift($shifts, $taken, $now);
                    if (! $shift) {
                        throw ValidationException::withMessages(['action' => $shiftId ? 'Ca này không còn sử dụng.' : 'Không có ca nào phù hợp lúc này. Hãy chọn ca trong danh sách.']);
                    }
                    if ($dup = $records->firstWhere('shift_id', $shift->id)) {
                        throw ValidationException::withMessages(['action' => 'Bạn đã vào '.$shift->name.' lúc '.$dup->check_in_at->format('H:i').'.']);
                    }
                    $base += [
                        'shift_id' => $shift->id,
                        'shift_name' => $shift->name,
                        'shift_start' => $shift->startLabel(),
                        'shift_end' => $shift->endLabel(),
                        'workday' => (float) $shift->workday,
                        'expected_start' => $shift->startLabel(),
                        'late_minutes' => $this->lateMinutes($now, $today, $shift->startLabel(), $settings['grace_minutes']),
                    ];
                    break;
            }

            return AttendanceRecord::create($base);
        });

        $this->notify($record, 'in');

        return $record;
    }

    /**
     * Ra ca. Không chỉ định lượt thì lấy lượt đang mở gần nhất của hôm nay.
     *
     * @param  array{lat?: ?float, lng?: ?float, accuracy?: ?float}  $loc
     */
    public function checkOut(User $user, array $loc, ?int $recordId = null, ?string $note = null): AttendanceRecord
    {
        $record = $this->locked($user->id, function () use ($user, $loc, $recordId, $note) {
            $now = now();
            $open = $this->dayRecords($user->id, $now->toDateString())
                ->filter(fn (AttendanceRecord $r) => ! $r->isRejected() && $r->isOpen())
                ->when($recordId, fn ($c) => $c->where('id', $recordId))
                ->sortByDesc('check_in_at')->first();

            if (! $open) {
                throw ValidationException::withMessages(['action' => $this->profile($user->id)['mode'] === AttendanceRecord::DAILY
                    ? 'Kiểu chấm 1 lần/ngày không cần chấm ra.'
                    : 'Bạn chưa vào ca nào hôm nay.']);
            }

            $settings = AttendanceSettings::get();
            $where = Geo::classify($loc['lat'] ?? null, $loc['lng'] ?? null, $loc['accuracy'] ?? null, $settings);
            $open->fill([
                'check_out_at' => $now,
                'out_lat' => $loc['lat'] ?? null,
                'out_lng' => $loc['lng'] ?? null,
                'out_accuracy' => isset($loc['accuracy']) ? (int) round($loc['accuracy']) : null,
                'out_distance' => $where['distance'],
                'out_place' => $where['place'],
                'out_note' => $this->cleanNote($note),
            ]);
            $open->place = $open->reviewed_at && $open->place === AttendanceRecord::OFFICE
                ? AttendanceRecord::OFFICE // quản lý đã xác nhận tại cửa hàng thì giữ
                : Geo::combine($open->in_place, $where['place']);
            $this->computeTimes($open, $settings['grace_minutes']);
            $open->save();

            return $open;
        });

        $this->notify($record, 'out');

        return $record;
    }

    /* ---------- Quản lý ---------- */

    public function reject(AttendanceRecord $record, string $reason, User $actor): AttendanceRecord
    {
        $record->forceFill([
            'status' => AttendanceRecord::REJECTED,
            'reviewed_by' => $actor->id,
            'reviewed_at' => now(),
            'review_note' => $this->cleanNote($reason),
        ]);
        $this->log($record, $actor, 'reject', $reason);
        $record->save();

        return $record;
    }

    public function restore(AttendanceRecord $record, User $actor): AttendanceRecord
    {
        $record->forceFill(['status' => AttendanceRecord::VALID, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => null]);
        $this->log($record, $actor, 'restore');
        $record->save();

        return $record;
    }

    /** Đã xem, giữ nguyên phân loại (vd công tác là đúng). */
    public function confirm(AttendanceRecord $record, User $actor, ?string $note = null): AttendanceRecord
    {
        $record->forceFill(['reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => $this->cleanNote($note)]);
        $this->log($record, $actor, 'confirm', $note);
        $record->save();

        return $record;
    }

    /** Đổi phân loại (vd GPS sai nhưng nhân viên thực sự ở cửa hàng). */
    public function setPlace(AttendanceRecord $record, string $place, ?string $note, User $actor): AttendanceRecord
    {
        $old = $record->place;
        $record->forceFill(['place' => $place, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => $this->cleanNote($note)]);
        $this->log($record, $actor, 'place', $note, ['place' => [$old, $place]]);
        $record->save();

        return $record;
    }

    /**
     * Sửa giờ vào / ra (và ca với kiểu theo ca). Bắt buộc lý do.
     *
     * @param  array{check_in: string, check_out?: ?string, shift_id?: ?int}  $data  giờ dạng HH:MM
     */
    public function updateTimes(AttendanceRecord $record, array $data, string $reason, User $actor): AttendanceRecord
    {
        $date = $record->work_date->toDateString();
        $before = ['in' => $record->check_in_at?->format('H:i'), 'out' => $record->check_out_at?->format('H:i'), 'shift' => $record->shift_name];

        $in = Carbon::parse($date.' '.$data['check_in']);
        $out = $record->mode === AttendanceRecord::DAILY || empty($data['check_out']) ? null : Carbon::parse($date.' '.$data['check_out']);
        if ($out && $out->lte($in)) {
            $out->addDay(); // ra ca sau nửa đêm
        }
        $this->guardNotFuture($in, $out);

        if ($record->mode === AttendanceRecord::SHIFT && ! empty($data['shift_id']) && (int) $data['shift_id'] !== (int) $record->shift_id) {
            $this->applyShift($record, $this->findShift((int) $data['shift_id']));
        }

        $record->check_in_at = $in;
        $record->check_out_at = $out;
        $grace = AttendanceSettings::get()['grace_minutes'];
        if ($record->expected_start) {
            $record->late_minutes = $this->lateMinutes($in, $date, substr((string) $record->expected_start, 0, 5), $grace);
        }
        $this->computeTimes($record, $grace);
        $record->forceFill(['reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => $this->cleanNote($reason)]);

        $after = ['in' => $in->format('H:i'), 'out' => $out?->format('H:i'), 'shift' => $record->shift_name];
        $changes = [];
        foreach ($before as $k => $v) {
            if ($v !== $after[$k]) {
                $changes[$k] = [$v, $after[$k]];
            }
        }
        $this->log($record, $actor, 'edit', $reason, $changes);
        $record->save();

        return $record;
    }

    /**
     * Quản lý thêm công cho nhân viên (quên chấm). Bắt buộc lý do.
     *
     * @param  array{user_id: int, date: string, check_in: string, check_out?: ?string, shift_id?: ?int, place: string}  $data
     */
    public function addManual(array $data, string $reason, User $actor): AttendanceRecord
    {
        $user = User::findOrFail($data['user_id']);
        $profile = $this->profile($user->id);
        $date = $data['date'];
        $in = Carbon::parse($date.' '.$data['check_in']);
        $out = $profile['mode'] === AttendanceRecord::DAILY || empty($data['check_out']) ? null : Carbon::parse($date.' '.$data['check_out']);
        if ($out && $out->lte($in)) {
            $out->addDay();
        }
        $this->guardNotFuture($in, $out);
        $grace = AttendanceSettings::get()['grace_minutes'];

        return $this->locked($user->id, function () use ($user, $profile, $date, $in, $out, $data, $reason, $actor, $grace) {
            $existing = $this->dayRecords($user->id, $date)->reject(fn (AttendanceRecord $r) => $r->isRejected());
            if ($profile['mode'] === AttendanceRecord::DAILY && $existing->isNotEmpty()) {
                throw ValidationException::withMessages(['date' => $user->name.' đã có công ngày này. Hãy sửa lượt đã có.']);
            }

            $record = new AttendanceRecord([
                'user_id' => $user->id,
                'user_name' => $user->name,
                'work_date' => $date,
                'mode' => $profile['mode'],
                'check_in_at' => $in,
                'check_out_at' => $out,
                'in_place' => $data['place'],
                'out_place' => $out ? $data['place'] : null,
                'place' => $data['place'],
                'status' => AttendanceRecord::VALID,
                'source' => 'manual',
                'created_by' => $actor->id,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'review_note' => $this->cleanNote($reason),
            ]);

            if ($profile['mode'] === AttendanceRecord::SHIFT) {
                $shift = $this->findShift((int) ($data['shift_id'] ?? 0));
                if ($existing->firstWhere('shift_id', $shift->id)) {
                    throw ValidationException::withMessages(['shift_id' => $user->name.' đã có '.$shift->name.' ngày này.']);
                }
                $this->applyShift($record, $shift);
            } else {
                $record->workday = $profile['mode'] === AttendanceRecord::DAILY ? 1 : null;
                $record->expected_start = $profile['mode'] === AttendanceRecord::DAILY || $existing->isEmpty() ? $profile['start_time'] : null;
            }
            if ($record->expected_start) {
                $record->late_minutes = $this->lateMinutes($in, $date, substr((string) $record->expected_start, 0, 5), $grace);
            }
            $this->computeTimes($record, $grace);
            $this->log($record, $actor, 'manual', $reason);
            $record->save();

            return $record;
        });
    }

    /* ---------- Dữ liệu cho màn hình ---------- */

    /** @return Collection<int, AttendanceRecord> */
    public function dayRecords(int $userId, string $date): Collection
    {
        return AttendanceRecord::where('user_id', $userId)->whereDate('work_date', $date)->orderBy('check_in_at')->get();
    }

    /** Một lượt dạng mảng cho giao diện. */
    public function present(AttendanceRecord $r, bool $withHistory = false): array
    {
        $point = fn (string $p) => [
            'at' => $p === 'in' ? $r->check_in_at?->format('H:i') : $r->check_out_at?->format('H:i'),
            'next_day' => $p === 'out' && $r->check_out_at && $r->check_out_at->toDateString() !== $r->work_date->toDateString(),
            'place' => $r->{$p.'_place'},
            'place_label' => AttendanceRecord::PLACE_LABELS[$r->{$p.'_place'}] ?? null,
            'distance' => $r->{$p.'_distance'},
            'distance_label' => Geo::label($r->{$p.'_distance'}),
            'lat' => $r->{$p.'_lat'},
            'lng' => $r->{$p.'_lng'},
            'accuracy' => $r->{$p.'_accuracy'},
            'note' => $r->{$p.'_note'},
        ];

        return [
            'id' => $r->id,
            'user_id' => $r->user_id,
            'user_name' => $r->user_name,
            'date' => $r->work_date->toDateString(),
            'mode' => $r->mode,
            'mode_label' => AttendanceRecord::MODE_LABELS[$r->mode] ?? $r->mode,
            'shift_id' => $r->shift_id,
            'shift_name' => $r->shift_name,
            'shift_start' => $r->shift_start ? substr((string) $r->shift_start, 0, 5) : null,
            'shift_end' => $r->shift_end ? substr((string) $r->shift_end, 0, 5) : null,
            'workday' => $r->workday,
            'in' => $point('in'),
            'out' => $r->check_out_at ? $point('out') : null,
            'place' => $r->place,
            'place_label' => AttendanceRecord::PLACE_LABELS[$r->place] ?? $r->place,
            'late_minutes' => (int) $r->late_minutes,
            'early_minutes' => (int) $r->early_minutes,
            'worked_minutes' => $r->worked_minutes,
            'state' => $r->state(),
            'needs_review' => $r->needsReview(),
            'status' => $r->status,
            'source' => $r->source,
            'reviewed' => $r->reviewed_at !== null,
            'review_note' => $r->review_note,
            'history' => $withHistory ? array_values($r->history ?? []) : null,
        ];
    }

    /* ---------- Nội bộ ---------- */

    /** Khóa theo nhân viên để bấm đúp / hai máy cùng lúc không tạo hai lượt. */
    private function locked(int $userId, callable $fn): mixed
    {
        return Cache::lock('attendance.punch.'.$userId, 10)->block(5, fn () => DB::transaction($fn));
    }

    /** Số phút đi trễ: chỉ tính khi trễ hơn số phút cho phép, và tính từ giờ vào chuẩn. */
    private function lateMinutes(CarbonInterface $at, string $date, string $start, int $grace): int
    {
        $minutes = (int) floor(Carbon::parse($date.' '.$start)->diffInMinutes($at, false));

        return $minutes > $grace ? min($minutes, 65535) : 0;
    }

    /** Giờ làm, về sớm (kiểu theo ca). */
    private function computeTimes(AttendanceRecord $r, int $grace): void
    {
        $r->worked_minutes = $r->check_out_at ? max(0, (int) floor($r->check_in_at->diffInMinutes($r->check_out_at, false))) : null;
        $r->early_minutes = 0;
        if ($r->mode === AttendanceRecord::SHIFT && $r->check_out_at && $r->shift_end) {
            [, $end] = $this->shiftWindow($r->work_date->toDateString(), substr((string) $r->shift_start, 0, 5), substr((string) $r->shift_end, 0, 5));
            $early = (int) floor($r->check_out_at->diffInMinutes($end, false));
            $r->early_minutes = $early > $grace ? min($early, 65535) : 0;
        }
    }

    /** @return array{0: Carbon, 1: Carbon} giờ bắt đầu, giờ kết thúc (ca qua đêm thì kết thúc ngày hôm sau) */
    private function shiftWindow(string $date, string $start, string $end): array
    {
        $s = Carbon::parse($date.' '.$start);
        $e = Carbon::parse($date.' '.$end);
        if ($e->lte($s)) {
            $e->addDay();
        }

        return [$s, $e];
    }

    private function applyShift(AttendanceRecord $r, Shift $shift): void
    {
        $r->shift_id = $shift->id;
        $r->shift_name = $shift->name;
        $r->shift_start = $shift->startLabel();
        $r->shift_end = $shift->endLabel();
        $r->workday = (float) $shift->workday;
        $r->expected_start = $shift->startLabel();
    }

    private function findShift(int $id): Shift
    {
        return Shift::find($id) ?? throw ValidationException::withMessages(['shift_id' => 'Vui lòng chọn ca.']);
    }

    private function guardNotFuture(Carbon $in, ?Carbon $out): void
    {
        if ($in->gt(now()) || ($out && $out->gt(now()->addMinute()))) {
            throw ValidationException::withMessages(['check_in' => 'Không ghi công cho thời điểm trong tương lai.']);
        }
    }

    private function log(AttendanceRecord $r, User $actor, string $action, ?string $note = null, array $changes = []): void
    {
        $history = $r->history ?? [];
        $history[] = array_filter([
            'at' => now()->format('Y-m-d H:i'),
            'by' => $actor->name,
            'action' => $action,
            'note' => $this->cleanNote($note),
            'changes' => $changes ?: null,
        ], fn ($v) => $v !== null);
        $r->history = $history;
    }

    private function cleanNote(?string $note): ?string
    {
        $note = trim((string) $note);

        return $note === '' ? null : Str::limit($note, 250, '');
    }

    /** Báo cho quản lý (và mọi nhân viên nếu cho phép xem của nhau) khi có người chấm công. */
    private function notify(AttendanceRecord $r, string $kind): void
    {
        $settings = AttendanceSettings::get();
        if (! $settings['notify']) {
            return;
        }

        $ids = StaffDirectory::idsCan('attendance.view');
        if ($settings['allow_view_others']) {
            $ids = [...$ids, ...StaffDirectory::idsCan('attendance.checkin')];
        }
        // Không có ai nhận trong app vẫn gọi Notifier: Telegram / email của cửa hàng có thể vẫn cần gửi
        $ids = array_values(array_diff(array_unique($ids), [$r->user_id]));

        $at = $kind === 'in' ? $r->check_in_at : $r->check_out_at;
        $place = $kind === 'in' ? $r->in_place : $r->out_place;
        $distance = $kind === 'in' ? $r->in_distance : $r->out_distance;
        $title = $r->user_name.' '.match (true) {
            $r->mode === AttendanceRecord::DAILY => 'đã chấm công',
            $kind === 'in' => 'vào ca',
            default => 'ra ca',
        }.($r->shift_name ? ' ('.$r->shift_name.')' : '');
        $where = AttendanceRecord::PLACE_LABELS[$place] ?? '';
        if ($place === AttendanceRecord::AWAY && $distance !== null) {
            $where .= ', cách '.Geo::label($distance);
        }
        $lat = $kind === 'in' ? $r->in_lat : $r->out_lat;
        $lng = $kind === 'in' ? $r->in_lng : $r->out_lng;

        Notifier::send(
            $ids,
            'attendance',
            $title,
            $at->format('H:i').' · '.$where,
            route('attendance.board', ['date' => $r->work_date->toDateString()], false),
            array_filter(['record_id' => $r->id, 'place' => $place, 'lat' => $lat, 'lng' => $lng], fn ($v) => $v !== null),
        );
    }
}
