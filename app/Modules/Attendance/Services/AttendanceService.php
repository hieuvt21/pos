<?php

namespace App\Modules\Attendance\Services;

use App\Models\User;
use App\Modules\Attendance\Models\AttendanceLock;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Models\Shift;
use App\Modules\Attendance\Models\StaffSetting;
use App\Modules\Attendance\Support\AttendanceSettings;
use App\Modules\Attendance\Support\Geo;
use App\Modules\Attendance\Support\Geocoder;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\Notifier;
use App\Modules\Core\Support\StaffDirectory;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

use function Illuminate\Support\defer;

/**
 * Chấm công bằng GPS: ghi giờ (theo server) và vị trí lúc bấm, tự phân loại Tại cửa hàng / Công tác / Chưa rõ.
 * Không chặn ai: quản lý từ chối, sửa hoặc xác nhận sau. Ba kiểu chấm: 1 lần/ngày, theo ca, theo giờ.
 * Bấm ngoài cửa hàng thì tra địa chỉ (Google Maps). Nhân viên gửi yêu cầu sửa giờ, quản lý duyệt.
 */
class AttendanceService
{
    /** Nhân viên xin sửa giờ được cho tối đa bao nhiêu ngày trước. */
    public const REQUEST_DAYS = 31;

    public function __construct(private readonly AttendanceLocks $locks) {}

    /**
     * Cài đặt áp dụng cho một nhân viên (riêng nếu có, không thì theo cài đặt chung).
     *
     * @return array{mode: string, start_time: string, half_after: ?string, tracked: bool, allow_away: bool, start_date: ?string, own_mode: ?string, own_start: ?string, own_half: ?string}
     */
    public function profile(int $userId): array
    {
        return $this->profiles([$userId])[$userId];
    }

    /**
     * Như `profile()` cho nhiều nhân viên, lấy một lần.
     *
     * @param  array<int>  $userIds
     * @return array<int, array<string, mixed>> [user_id => cài đặt]
     */
    public function profiles(array $userIds): array
    {
        $s = AttendanceSettings::get();
        $own = StaffSetting::whereIn('user_id', $userIds)->get()->keyBy('user_id');
        $out = [];
        foreach ($userIds as $id) {
            $out[$id] = $this->profileOf($s, $own->get($id));
        }

        return $out;
    }

    /** @param array<string, mixed> $s cài đặt chung */
    private function profileOf(array $s, ?StaffSetting $own): array
    {
        $ownMode = $own && in_array($own->mode, AttendanceRecord::MODES, true) ? $own->mode : null;
        $ownStart = $own?->start_time ? substr((string) $own->start_time, 0, 5) : null;
        $ownHalf = $own?->half_after ? substr((string) $own->half_after, 0, 5) : null;

        return [
            'mode' => $ownMode ?? $s['mode'],
            'start_time' => $ownStart ?? $s['start_time'],
            'half_after' => $ownHalf ?? $s['half_after'],
            'tracked' => $own?->tracked ?? true,
            'allow_away' => (bool) ($own?->allow_away ?? false), // được chấm ngoài cửa hàng (công tác)
            'start_date' => $own?->start_date?->toDateString(),  // ngày bắt đầu làm (trước đó không tính vắng)
            'own_mode' => $ownMode,
            'own_start' => $ownStart,
            'own_half' => $ownHalf,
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
        $settings = AttendanceSettings::get();
        $where = Geo::classify($loc['lat'] ?? null, $loc['lng'] ?? null, $loc['accuracy'] ?? null, $settings);
        $this->guardPunch($user, $where, $loc, $settings);
        [$address, $later] = $this->addressFor($loc); // chỗ đã tra thì có ngay, chưa thì tra sau khi trả lời

        $record = $this->locked($user->id, function () use ($user, $loc, $shiftId, $note, $meta, $settings, $where, $address) {
            $now = now();
            $today = $now->toDateString();
            $profile = $this->profile($user->id);
            $records = $this->dayRecords($user->id, $today)->reject(fn (AttendanceRecord $r) => $r->isRejected());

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
                'in_address' => $address,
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
                        'workday' => $this->dailyWorkday($now, $profile['half_after']),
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
            if ($settings['away_no_late'] && $where['place'] === AttendanceRecord::AWAY) {
                $base['late_minutes'] = 0; // công tác không tính muộn (quyết định #94)
            }

            return AttendanceRecord::create($base);
        });

        $this->afterPunch($record, 'in', $later ? $loc : null);

        return $record;
    }

    /**
     * Ra ca. Không chỉ định lượt thì lấy lượt đang mở gần nhất của hôm nay.
     *
     * @param  array{lat?: ?float, lng?: ?float, accuracy?: ?float}  $loc
     */
    public function checkOut(User $user, array $loc, ?int $recordId = null, ?string $note = null): AttendanceRecord
    {
        $settings = AttendanceSettings::get();
        $where = Geo::classify($loc['lat'] ?? null, $loc['lng'] ?? null, $loc['accuracy'] ?? null, $settings);
        $this->guardPunch($user, $where, $loc, $settings);
        [$address, $later] = $this->addressFor($loc);

        $record = $this->locked($user->id, function () use ($user, $loc, $recordId, $note, $settings, $where, $address) {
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

            $open->fill([
                'check_out_at' => $now,
                'out_lat' => $loc['lat'] ?? null,
                'out_lng' => $loc['lng'] ?? null,
                'out_accuracy' => isset($loc['accuracy']) ? (int) round($loc['accuracy']) : null,
                'out_distance' => $where['distance'],
                'out_place' => $where['place'],
                'out_note' => $this->cleanNote($note),
                'out_address' => $address,
            ]);
            $open->place = $open->reviewed_at && $open->place === AttendanceRecord::OFFICE
                ? AttendanceRecord::OFFICE // quản lý đã xác nhận tại cửa hàng thì giữ
                : Geo::combine($open->in_place, $where['place']);
            $this->refreshLate($open, $settings);
            $open->save();

            return $open;
        });

        $this->afterPunch($record, 'out', $later ? $loc : null);

        return $record;
    }

    /* ---------- Quản lý ---------- */

    public function reject(AttendanceRecord $record, string $reason, User $actor): AttendanceRecord
    {
        $this->locks->guard($record->user_id, $record->work_date->toDateString());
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
        $this->locks->guard($record->user_id, $record->work_date->toDateString());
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
        $this->locks->guard($record->user_id, $record->work_date->toDateString());
        $old = $record->place;
        $record->forceFill(['place' => $place, 'reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => $this->cleanNote($note)]);
        $this->refreshLate($record); // đổi sang / khỏi công tác: tính lại muộn, về sớm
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
        $this->locks->guard($record->user_id, $record->work_date->toDateString());
        $changes = $this->setTimes($record, $data);
        $record->forceFill(['reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => $this->cleanNote($reason)]);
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
        $this->locks->guard($user->id, $data['date']);
        $profile = $this->profile($user->id);
        [$in, $out] = $this->parseTimes($data['date'], $data['check_in'], $data['check_out'] ?? null, $profile['mode']);
        $this->guardNotFuture($in, $out);

        return $this->locked($user->id, function () use ($user, $profile, $data, $in, $out, $reason, $actor) {
            $existing = $this->dayRecords($user->id, $data['date'])->reject(fn (AttendanceRecord $r) => $r->isRejected());
            if ($profile['mode'] === AttendanceRecord::DAILY && $existing->isNotEmpty()) {
                throw ValidationException::withMessages(['date' => $user->name.' đã có công ngày này. Hãy sửa lượt đã có.']);
            }
            $record = $this->buildRecord($user, $profile, $data['date'], $in, $out, (int) ($data['shift_id'] ?? 0), $data['place'], 'manual', $actor, $reason, $existing);
            $this->log($record, $actor, 'manual', $reason);
            $record->save();

            return $record;
        });
    }

    /* ---------- Yêu cầu sửa giờ của nhân viên ---------- */

    /**
     * Nhân viên xin sửa giờ một lượt, hoặc xin thêm công khi quên chấm. Gửi lại cho cùng lượt (cùng ngày khi xin thêm)
     * thì yêu cầu cũ đang chờ được thay bằng yêu cầu mới.
     *
     * @param  array{date: string, record_id?: ?int, check_in: string, check_out?: ?string, shift_id?: ?int, reason: string}  $data
     */
    public function requestCorrection(User $user, array $data): CorrectionRequest
    {
        $date = $data['date'];
        $this->locks->guard($user->id, $date, staff: true); // tháng đã chốt công: không xin sửa nữa
        $profile = $this->profile($user->id);
        $record = null;
        if (! empty($data['record_id'])) {
            $record = AttendanceRecord::where('user_id', $user->id)->whereKey((int) $data['record_id'])->first();
            if (! $record || $record->work_date->toDateString() !== $date) {
                throw ValidationException::withMessages(['record_id' => 'Không tìm thấy lượt chấm công này.']);
            }
        } elseif ($profile['mode'] === AttendanceRecord::DAILY) {
            // Kiểu 1 lần/ngày: ngày đó đã có lượt thì là xin sửa giờ lượt đó
            $record = $this->dayRecords($user->id, $date)->sortBy(fn (AttendanceRecord $r) => $r->isRejected() ? 1 : 0)->first();
        }

        $mode = $record->mode ?? $profile['mode'];
        [$in, $out] = $this->parseTimes($date, $data['check_in'], $data['check_out'] ?? null, $mode);
        $this->guardNotFuture($in, $out);
        $shiftId = null;
        if ($mode === AttendanceRecord::SHIFT) {
            $shiftId = $this->findShift((int) ($data['shift_id'] ?? $record->shift_id ?? 0))->id;
        }
        if ($record && ! $record->isRejected() && $record->check_in_at->format('H:i') === $in->format('H:i')
            && $record->check_out_at?->format('H:i') === $out?->format('H:i') && (int) $record->shift_id === (int) $shiftId) {
            throw ValidationException::withMessages(['check_in' => 'Giờ mới giống giờ đã chấm. Hãy chọn lại giờ.']);
        }

        $request = DB::transaction(function () use ($user, $date, $record, $in, $out, $shiftId, $data) {
            CorrectionRequest::where('user_id', $user->id)->where('status', CorrectionRequest::PENDING)->whereDate('work_date', $date)
                ->when($record, fn ($q) => $q->where('record_id', $record->id), fn ($q) => $q->whereNull('record_id')->when($shiftId, fn ($q) => $q->where('shift_id', $shiftId)))
                ->update(['status' => CorrectionRequest::CANCELLED, 'review_note' => 'Đã gửi yêu cầu mới thay thế.', 'reviewed_at' => now()]);

            return CorrectionRequest::create([
                'user_id' => $user->id,
                'user_name' => $user->name,
                'record_id' => $record?->id,
                'work_date' => $date,
                'check_in' => $in->format('H:i'),
                'check_out' => $out?->format('H:i'),
                'shift_id' => $shiftId,
                'reason' => $this->cleanNote($data['reason']),
                'status' => CorrectionRequest::PENDING,
            ]);
        });

        Notifier::event(
            'attendance.request',
            $user->name.' xin '.($record ? 'sửa giờ' : 'thêm công').' ngày '.$request->work_date->format('d/m'),
            $this->requestTimes($request).' · Lý do: '.$request->reason,
            route('attendance.index', ['date' => $date], false).'#yeu-cau', // phần Theo ngày cuối trang Chấm công
            ['request_id' => $request->id],
            except: $user->id,
        );

        return $request;
    }

    /** Quản lý duyệt: áp giờ vào lượt chấm (hoặc tạo lượt mới), lịch sử ghi lý do của nhân viên. */
    public function approveCorrection(CorrectionRequest $request, User $actor, ?string $note = null): AttendanceRecord
    {
        $user = $request->user_id ? User::find($request->user_id) : null;
        if (! $user) {
            throw ValidationException::withMessages(['request' => 'Tài khoản của nhân viên này không còn.']);
        }
        $this->locks->guard($user->id, $request->work_date->toDateString());

        $record = $this->locked($user->id, function () use ($request, $user, $actor, $note) {
            $request->refresh();
            if (! $request->isPending()) {
                throw ValidationException::withMessages(['request' => 'Yêu cầu này đã được xử lý.']);
            }
            $date = $request->work_date->toDateString();
            $data = ['check_in' => $request->inLabel(), 'check_out' => $request->outLabel(), 'shift_id' => $request->shift_id];
            $extra = ['requested_by' => $request->user_name];

            $record = $request->record_id ? AttendanceRecord::find($request->record_id) : null;
            $profile = $this->profile($user->id);
            $existing = $this->dayRecords($user->id, $date)->reject(fn (AttendanceRecord $r) => $r->isRejected());
            // Trong lúc chờ duyệt đã có lượt (vd quản lý vừa thêm) thì sửa lượt đó thay vì tạo trùng
            $record ??= match ($profile['mode']) {
                AttendanceRecord::DAILY => $existing->first(),
                AttendanceRecord::SHIFT => $request->shift_id ? $existing->firstWhere('shift_id', $request->shift_id) : null,
                default => null,
            };

            if ($record) {
                $changes = $this->setTimes($record, $data);
                if ($record->isRejected()) {
                    $record->status = AttendanceRecord::VALID;
                    $changes['status'] = ['rejected', 'valid'];
                }
                $record->forceFill(['reviewed_by' => $actor->id, 'reviewed_at' => now(), 'review_note' => $request->reason]);
            } else {
                [$in, $out] = $this->parseTimes($date, $data['check_in'], $data['check_out'], $profile['mode']);
                $record = $this->buildRecord($user, $profile, $date, $in, $out, (int) $request->shift_id, AttendanceRecord::OFFICE, 'request', $actor, $request->reason, $existing);
                $changes = [];
            }
            $this->log($record, $actor, 'request', $request->reason, $changes, $extra);
            $record->save();

            $request->forceFill([
                'status' => CorrectionRequest::APPROVED,
                'record_id' => $record->id,
                'reviewed_by' => $actor->id,
                'reviewer_name' => $actor->name,
                'reviewed_at' => now(),
                'review_note' => $this->cleanNote($note),
            ])->save();

            return $record;
        });

        $this->notifyResult($request);

        return $record;
    }

    public function rejectCorrection(CorrectionRequest $request, string $note, User $actor): void
    {
        if (! $request->isPending()) {
            throw ValidationException::withMessages(['request' => 'Yêu cầu này đã được xử lý.']);
        }
        $request->forceFill([
            'status' => CorrectionRequest::REJECTED,
            'reviewed_by' => $actor->id,
            'reviewer_name' => $actor->name,
            'reviewed_at' => now(),
            'review_note' => $this->cleanNote($note),
        ])->save();

        $this->notifyResult($request);
    }

    /** Nhân viên tự hủy yêu cầu đang chờ của mình. */
    public function cancelCorrection(CorrectionRequest $request, User $user): void
    {
        if ((int) $request->user_id !== $user->id) {
            abort(403);
        }
        if (! $request->isPending()) {
            throw ValidationException::withMessages(['request' => 'Yêu cầu này đã được xử lý.']);
        }
        $request->forceFill(['status' => CorrectionRequest::CANCELLED, 'reviewed_at' => now()])->save();
    }

    /** Yêu cầu dạng mảng cho giao diện. */
    public function presentRequest(CorrectionRequest $q): array
    {
        $old = $q->relationLoaded('record') ? $q->record : ($q->record_id ? AttendanceRecord::find($q->record_id) : null);

        return [
            'id' => $q->id,
            'user_id' => $q->user_id,
            'user_name' => $q->user_name,
            'date' => $q->work_date->toDateString(),
            'record_id' => $q->record_id,
            'kind' => $q->record_id || $q->status === CorrectionRequest::APPROVED ? 'edit' : 'add',
            'check_in' => $q->inLabel(),
            'check_out' => $q->outLabel(),
            'shift_name' => $q->shift?->name,
            'old' => $old && $q->isPending() ? [
                'in' => $old->check_in_at->format('H:i'),
                'out' => $old->check_out_at?->format('H:i'),
                'shift_name' => $old->shift_name,
                'rejected' => $old->isRejected(),
            ] : null,
            'reason' => $q->reason,
            'status' => $q->status,
            'status_label' => CorrectionRequest::STATUS_LABELS[$q->status] ?? $q->status,
            'sent_at' => $q->created_at?->format('d/m H:i'),
            'reviewer_name' => $q->reviewer_name,
            'reviewed_at' => $q->reviewed_at?->format('d/m H:i'),
            'review_note' => $q->review_note,
        ];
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
            // Tại cửa hàng: lấy địa chỉ cửa hàng; ngoài cửa hàng: địa chỉ tra lúc bấm
            'address' => $r->{$p.'_address'} ?? ($r->{$p.'_place'} === AttendanceRecord::OFFICE ? $this->storeAddress() : null),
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
            'half' => $r->mode === AttendanceRecord::DAILY && $r->workday !== null && $r->workday < 1,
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

    /**
     * Nơi chấm của từng lần bấm (vào, ra), dạng gọn cho khung chi tiết trên Bảng công; lần bấm không có vị trí thì bỏ.
     *
     * @return list<array{kind: string, at: string, place: ?string, address: ?string, distance: ?string, lat: ?float, lng: ?float}>
     */
    public function points(AttendanceRecord $r): array
    {
        $out = [];
        foreach (['in' => $r->check_in_at, 'out' => $r->check_out_at] as $p => $at) {
            $place = $r->{$p.'_place'};
            if (! $at || ! $place || ($r->{$p.'_lat'} === null && $place === AttendanceRecord::UNKNOWN)) {
                continue;
            }
            $out[] = [
                'kind' => $p,
                'at' => $at->format('H:i'),
                'place' => $place,
                'address' => $r->{$p.'_address'} ?? ($place === AttendanceRecord::OFFICE ? $this->storeAddress() : null),
                'distance' => Geo::label($r->{$p.'_distance'}),
                'lat' => $r->{$p.'_lat'},
                'lng' => $r->{$p.'_lng'},
            ];
        }

        return $out;
    }

    /* ---------- Nội bộ ---------- */

    /**
     * Đặt giờ vào / ra (và ca), tính lại trễ, về sớm, giờ làm, số công (1 lần/ngày: có thể còn nửa công).
     *
     * @param  array{check_in: string, check_out?: ?string, shift_id?: ?int}  $data
     * @return array<string, array{0: mixed, 1: mixed}> các thay đổi để ghi lịch sử
     */
    private function setTimes(AttendanceRecord $record, array $data): array
    {
        $date = $record->work_date->toDateString();
        $before = ['in' => $record->check_in_at?->format('H:i'), 'out' => $record->check_out_at?->format('H:i'), 'shift' => $record->shift_name, 'workday' => $record->workday];

        [$in, $out] = $this->parseTimes($date, $data['check_in'], $data['check_out'] ?? null, $record->mode);
        $this->guardNotFuture($in, $out);

        if ($record->mode === AttendanceRecord::SHIFT && ! empty($data['shift_id']) && (int) $data['shift_id'] !== (int) $record->shift_id) {
            $this->applyShift($record, $this->findShift((int) $data['shift_id']));
        }

        $record->check_in_at = $in;
        $record->check_out_at = $out;
        if ($record->mode === AttendanceRecord::DAILY) {
            $record->workday = $this->dailyWorkday($in, $this->profile((int) $record->user_id)['half_after']);
        }
        $this->refreshLate($record);

        $after = ['in' => $in->format('H:i'), 'out' => $out?->format('H:i'), 'shift' => $record->shift_name, 'workday' => $record->workday];
        $changes = [];
        foreach ($before as $k => $v) {
            if ($v !== $after[$k]) {
                $changes[$k] = [$v, $after[$k]];
            }
        }

        return $changes;
    }

    /**
     * Giờ HH:MM của một ngày thành thời điểm; giờ ra nhỏ hơn giờ vào là ra sau nửa đêm. Kiểu 1 lần/ngày không có giờ ra.
     *
     * @return array{0: Carbon, 1: ?Carbon}
     */
    private function parseTimes(string $date, string $checkIn, ?string $checkOut, string $mode): array
    {
        $in = Carbon::parse($date.' '.$checkIn);
        $out = $mode === AttendanceRecord::DAILY || empty($checkOut) ? null : Carbon::parse($date.' '.$checkOut);
        if ($out && $out->lte($in)) {
            $out->addDay();
        }

        return [$in, $out];
    }

    /**
     * Lượt mới do quản lý thêm hoặc từ yêu cầu đã duyệt (chưa lưu).
     *
     * @param  array{mode: string, start_time: string, half_after: ?string}  $profile
     * @param  Collection<int, AttendanceRecord>  $existing  các lượt hợp lệ cùng ngày
     */
    private function buildRecord(User $user, array $profile, string $date, Carbon $in, ?Carbon $out, int $shiftId, string $place, string $source, User $actor, string $reason, Collection $existing): AttendanceRecord
    {
        $record = new AttendanceRecord([
            'user_id' => $user->id,
            'user_name' => $user->name,
            'work_date' => $date,
            'mode' => $profile['mode'],
            'check_in_at' => $in,
            'check_out_at' => $out,
            'in_place' => $place,
            'out_place' => $out ? $place : null,
            'place' => $place,
            'status' => AttendanceRecord::VALID,
            'source' => $source,
            'created_by' => $actor->id,
            'reviewed_by' => $actor->id,
            'reviewed_at' => now(),
            'review_note' => $this->cleanNote($reason),
        ]);

        if ($profile['mode'] === AttendanceRecord::SHIFT) {
            $shift = $this->findShift($shiftId);
            if ($existing->firstWhere('shift_id', $shift->id)) {
                throw ValidationException::withMessages(['shift_id' => $user->name.' đã có '.$shift->name.' ngày này.']);
            }
            $this->applyShift($record, $shift);
        } else {
            $record->workday = $profile['mode'] === AttendanceRecord::DAILY ? $this->dailyWorkday($in, $profile['half_after']) : null;
            $record->expected_start = $profile['mode'] === AttendanceRecord::DAILY || $existing->isEmpty() ? $profile['start_time'] : null;
        }
        $this->refreshLate($record);

        return $record;
    }

    /** Kiểu 1 lần/ngày: chấm sau giờ trừ công (vd sau 12:00) thì chỉ tính nửa công. */
    private function dailyWorkday(CarbonInterface $in, ?string $halfAfter): float
    {
        return $halfAfter !== null && $in->format('H:i') > $halfAfter ? 0.5 : 1.0;
    }

    /**
     * Điều kiện để tự chấm công: trong giờ cho phép, có GPS, đứng tại cửa hàng
     * (ngoài cửa hàng chỉ khi được cấp quyền công tác). Quản lý vẫn thêm / sửa công bằng tay như thường.
     *
     * @param  array{place: string, distance: ?int}  $where
     * @param  array{lat?: ?float, lng?: ?float, accuracy?: ?float}  $loc
     * @param  array{lat: ?float, lng: ?float, punch_from: ?string, punch_to: ?string}  $settings
     */
    private function guardPunch(User $user, array $where, array $loc, array $settings): void
    {
        if (! AttendanceSettings::inWindow(now()->format('H:i'), $settings['punch_from'], $settings['punch_to'])) {
            throw ValidationException::withMessages(['action' => 'Chỉ chấm công được '.AttendanceSettings::windowText($settings['punch_from'], $settings['punch_to']).'.']);
        }
        if (($loc['lat'] ?? null) === null || ($loc['lng'] ?? null) === null) {
            throw ValidationException::withMessages(['action' => 'Chưa lấy được vị trí GPS. Bật định vị cho trình duyệt rồi thử lại.']);
        }
        if ($settings['lat'] === null || $settings['lng'] === null) {
            return; // cửa hàng chưa cài vị trí: vẫn cho chấm, ghi "chưa rõ vị trí"
        }
        if ($where['place'] === AttendanceRecord::UNKNOWN) {
            throw ValidationException::withMessages(['action' => 'Vị trí chưa đủ chính xác (sai số '.Geo::label((int) round((float) ($loc['accuracy'] ?? 0))).'). Ra chỗ thoáng hoặc bật Wi-Fi, chờ vài giây rồi thử lại.']);
        }
        if ($where['place'] === AttendanceRecord::AWAY && ! $this->profile($user->id)['allow_away']) {
            throw ValidationException::withMessages(['action' => 'Bạn đang cách cửa hàng '.Geo::label($where['distance']).'. Bạn chưa được cấp quyền công tác nên chỉ chấm công được tại cửa hàng.']);
        }
    }

    /**
     * Địa chỉ nơi bấm (tra cả khi ở cửa hàng để hiện giống công tác).
     * Chỗ đã tra rồi (vd trang Chấm công vừa hiện địa chỉ đang đứng) thì có ngay; chưa thì báo cần tra sau.
     *
     * @param  array{lat?: ?float, lng?: ?float}  $loc
     * @return array{0: ?string, 1: bool} [địa chỉ có sẵn, cần tra sau khi trả lời]
     */
    private function addressFor(array $loc): array
    {
        $lat = $loc['lat'] ?? null;
        $lng = $loc['lng'] ?? null;
        if ($lat === null || $lng === null || ! Geocoder::enabled()) {
            return [null, false];
        }
        $hit = Geocoder::cached((float) $lat, (float) $lng);

        return [$hit, $hit === null];
    }

    /**
     * Gửi thông báo. Nếu còn phải tra địa chỉ thì để sau khi đã trả lời nhân viên (OpenStreetMap có khi mất vài giây):
     * tra xong ghi vào lượt rồi mới báo, để thông báo có địa chỉ.
     *
     * @param  array{lat?: ?float, lng?: ?float}|null  $loc
     */
    private function afterPunch(AttendanceRecord $record, string $kind, ?array $loc): void
    {
        if ($loc === null) {
            $this->notify($record, $kind);

            return;
        }
        defer(function () use ($record, $kind, $loc) {
            $column = $kind.'_address';
            if ($address = Geocoder::lookup($loc['lat'] ?? null, $loc['lng'] ?? null)) {
                AttendanceRecord::whereKey($record->id)->whereNull($column)->update([$column => $address]);
                $record->{$column} = $address;
            }
            $this->notify($record, $kind);
        });
    }

    private function storeAddress(): ?string
    {
        return once(fn () => trim((string) (Setting::storeInfo()['address'] ?? '')) ?: null); // gọi cho từng lượt trên Bảng công: đọc một lần
    }

    /** "Vào 08:00" / "Ca sáng, 08:00 → 12:00". */
    private function requestTimes(CorrectionRequest $q): string
    {
        $shift = $q->shift_id ? Shift::find($q->shift_id)?->name : null;

        return ($shift ? $shift.', ' : '').($q->outLabel() ? $q->inLabel().' → '.$q->outLabel() : 'Vào '.$q->inLabel());
    }

    /** Báo kết quả duyệt cho người gửi yêu cầu. */
    private function notifyResult(CorrectionRequest $q): void
    {
        if (! $q->user_id) {
            return;
        }
        $ok = $q->status === CorrectionRequest::APPROVED;
        Notifier::send(
            [$q->user_id],
            'attendance.request_result',
            ($ok ? 'Đã duyệt' : 'Không duyệt').' yêu cầu sửa công ngày '.$q->work_date->format('d/m'),
            $ok ? $this->requestTimes($q).($q->review_note ? ' · '.$q->review_note : '') : 'Lý do: '.$q->review_note,
            route('attendance.timesheet', ['month' => $q->work_date->format('Y-m')], false),
            ['request_id' => $q->id],
        );
    }

    /** Khóa theo nhân viên để bấm đúp / hai máy cùng lúc không tạo hai lượt. */
    private function locked(int $userId, callable $fn): mixed
    {
        return Cache::lock('attendance.punch.'.$userId, 10)->block(5, fn () => DB::transaction($fn));
    }

    /**
     * Tính lại đi trễ (từ giờ vào chuẩn của lượt), về sớm, giờ làm. Bật "Công tác không tính muộn" thì lượt công tác
     * không trễ, không về sớm (quyết định #94).
     *
     * @param  array{grace_minutes: int, away_no_late: bool}|null  $settings
     */
    private function refreshLate(AttendanceRecord $r, ?array $settings = null): void
    {
        $settings ??= AttendanceSettings::get();
        $grace = $settings['grace_minutes'];
        if ($r->expected_start) { // không có giờ vào chuẩn (lượt sau của kiểu theo giờ): không xét trễ
            $r->late_minutes = $this->lateMinutes($r->check_in_at, $r->work_date->toDateString(), substr((string) $r->expected_start, 0, 5), $grace);
        }
        $this->computeTimes($r, $grace);
        if ($settings['away_no_late'] && $r->place === AttendanceRecord::AWAY) {
            $r->late_minutes = 0;
            $r->early_minutes = 0;
        }
    }

    /**
     * Bật / tắt "Công tác không tính muộn": tính lại trễ, về sớm của mọi lượt công tác trong các tháng chưa chốt công.
     * Tháng đã chốt giữ nguyên.
     *
     * @return int số lượt đã đổi
     */
    public function recalcAway(): int
    {
        $settings = AttendanceSettings::get();
        $locked = [];
        foreach (AttendanceLock::whereNotNull('locked_at')->get(['user_id', 'month']) as $l) {
            $locked[$l->user_id.'|'.$l->month] = true;
        }
        $n = 0;
        foreach (AttendanceRecord::where('place', AttendanceRecord::AWAY)->lazyById(200) as $r) {
            if (isset($locked[$r->user_id.'|'.$r->work_date->format('Y-m')])) {
                continue;
            }
            $this->refreshLate($r, $settings);
            if ($r->isDirty(['late_minutes', 'early_minutes'])) {
                $r->save();
                $n++;
            }
        }

        return $n;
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

    private function log(AttendanceRecord $r, User $actor, string $action, ?string $note = null, array $changes = [], array $extra = []): void
    {
        $history = $r->history ?? [];
        $history[] = array_filter([
            'at' => now()->format('Y-m-d H:i'),
            'by' => $actor->name,
            'action' => $action,
            'note' => $this->cleanNote($note),
            'changes' => $changes ?: null,
            ...$extra,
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
        if ($address = $kind === 'in' ? $r->in_address : $r->out_address) {
            $where .= ' · '.$address;
        }
        $lat = $kind === 'in' ? $r->in_lat : $r->out_lat;
        $lng = $kind === 'in' ? $r->in_lng : $r->out_lng;

        Notifier::send(
            $ids,
            'attendance',
            $title,
            $at->format('H:i').' · '.$where,
            route('attendance.index', ['date' => $r->work_date->toDateString()], false).'#theo-ngay',
            array_filter(['record_id' => $r->id, 'place' => $place, 'lat' => $lat, 'lng' => $lng], fn ($v) => $v !== null),
        );
    }
}
