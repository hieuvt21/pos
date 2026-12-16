<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Models\StaffSetting;
use App\Modules\Core\Support\StaffDirectory;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** Số liệu chấm công: theo ngày (ai đã vào, ai chưa), danh sách cần xem, bảng công tháng. */
class AttendanceReport
{
    public function __construct(private readonly AttendanceService $attendance) {}

    /**
     * Nhân viên cần theo dõi: có quyền chấm công và không bị tắt theo dõi, cộng người đã có công trong kỳ.
     *
     * @param  array<int>  $withIds
     * @return list<array{id: int, name: string, avatar_url: ?string, mode: string, tracked: bool}>
     */
    public function staff(array $withIds = []): array
    {
        $untracked = StaffSetting::where('tracked', false)->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        $ids = array_diff(StaffDirectory::idsCan('attendance.checkin'), $untracked);

        return array_map(function (array $p) use ($untracked) {
            $profile = $this->attendance->profile($p['id']);

            return $p + ['mode' => $profile['mode'], 'tracked' => ! in_array($p['id'], $untracked, true)];
        }, StaffDirectory::profiles([...$ids, ...$withIds]));
    }

    /** Một ngày: từng nhân viên kèm các lượt chấm và tình trạng. */
    public function day(string $date, bool $withHistory = false): array
    {
        $records = AttendanceRecord::whereDate('work_date', $date)->orderBy('check_in_at')->get();
        $byUser = $records->groupBy('user_id');
        $staff = $this->staff($records->pluck('user_id')->filter()->map(fn ($id) => (int) $id)->all());

        $rows = array_map(function (array $s) use ($byUser, $withHistory) {
            /** @var Collection<int, AttendanceRecord> $mine */
            $mine = $byUser->get($s['id'], collect());
            $valid = $mine->reject(fn (AttendanceRecord $r) => $r->isRejected());

            $state = match (true) {
                $valid->isEmpty() => $mine->isEmpty() ? 'absent' : 'rejected',
                $valid->contains(fn (AttendanceRecord $r) => $r->state() === 'open') => 'working',
                $valid->contains(fn (AttendanceRecord $r) => $r->state() === 'missing_out') => 'missing_out',
                default => 'done',
            };

            return $s + [
                'state' => $state,
                'away' => $valid->contains(fn (AttendanceRecord $r) => $r->place === AttendanceRecord::AWAY),
                'late_minutes' => (int) $valid->sum('late_minutes'),
                'records' => $mine->map(fn (AttendanceRecord $r) => $this->attendance->present($r, $withHistory))->values()->all(),
            ];
        }, $staff);

        // Người đã xóa tài khoản nhưng còn lượt chấm trong ngày
        foreach ($records->whereNull('user_id') as $r) {
            $rows[] = ['id' => null, 'name' => $r->user_name, 'avatar_url' => null, 'mode' => $r->mode, 'tracked' => false,
                'state' => $r->isRejected() ? 'rejected' : 'done', 'away' => $r->place === AttendanceRecord::AWAY, 'late_minutes' => (int) $r->late_minutes,
                'records' => [$this->attendance->present($r, $withHistory)]];
        }

        $count = fn (string $state) => count(array_filter($rows, fn ($r) => $r['state'] === $state));

        return [
            'rows' => $rows,
            'counts' => [
                'staff' => count($rows),
                'present' => count(array_filter($rows, fn ($r) => in_array($r['state'], ['working', 'done', 'missing_out'], true))),
                'working' => $count('working'),
                'absent' => $count('absent'),
                'away' => count(array_filter($rows, fn ($r) => $r['away'])),
                'late' => count(array_filter($rows, fn ($r) => $r['late_minutes'] > 0)),
            ],
        ];
    }

    /**
     * Lượt cần quản lý xem (31 ngày gần nhất): công tác, chưa rõ vị trí, quên chấm ra; chưa ai xem.
     *
     * @return list<array<string, mixed>>
     */
    public function needsReview(int $days = 31): array
    {
        $from = now()->subDays($days)->toDateString();

        return AttendanceRecord::where('status', AttendanceRecord::VALID)->whereNull('reviewed_at')
            ->whereDate('work_date', '>=', $from)
            ->where(fn ($q) => $q->where('place', '!=', AttendanceRecord::OFFICE)
                ->orWhere(fn ($q) => $q->where('mode', '!=', AttendanceRecord::DAILY)->whereNull('check_out_at')->whereDate('work_date', '<', now()->toDateString())))
            ->orderByDesc('work_date')->orderByDesc('check_in_at')->limit(100)->get()
            ->map(fn (AttendanceRecord $r) => $this->attendance->present($r, true))->values()->all();
    }

    public function needsReviewCount(int $days = 31): int
    {
        return AttendanceRecord::where('status', AttendanceRecord::VALID)->whereNull('reviewed_at')
            ->whereDate('work_date', '>=', now()->subDays($days)->toDateString())
            ->where(fn ($q) => $q->where('place', '!=', AttendanceRecord::OFFICE)
                ->orWhere(fn ($q) => $q->where('mode', '!=', AttendanceRecord::DAILY)->whereNull('check_out_at')->whereDate('work_date', '<', now()->toDateString())))
            ->count();
    }

    /**
     * Bảng công tháng: tổng hợp từng nhân viên và ô từng ngày.
     *
     * @param  array<int>|null  $onlyUserIds  null = mọi người
     */
    public function month(string $ym, ?array $onlyUserIds = null): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $ym.'-01')->startOfDay();
        $end = $start->copy()->endOfMonth();
        $days = (int) $start->daysInMonth;

        $records = AttendanceRecord::query()
            ->whereDate('work_date', '>=', $start->toDateString())->whereDate('work_date', '<=', $end->toDateString())
            ->when($onlyUserIds !== null, fn ($q) => $q->whereIn('user_id', $onlyUserIds))
            ->orderBy('check_in_at')->get();

        $staff = $onlyUserIds !== null
            ? array_map(fn ($p) => $p + ['mode' => $this->attendance->profile($p['id'])['mode'], 'tracked' => true], StaffDirectory::profiles($onlyUserIds))
            : $this->staff($records->pluck('user_id')->filter()->map(fn ($id) => (int) $id)->all());
        $byUser = $records->groupBy('user_id');

        $rows = [];
        foreach ($staff as $s) {
            $rows[] = $this->summarize($s, $byUser->get($s['id'], collect()), $start, $days);
        }
        foreach ($records->whereNull('user_id')->groupBy('user_name') as $name => $list) {
            $rows[] = $this->summarize(['id' => null, 'name' => (string) $name, 'avatar_url' => null, 'mode' => $list->first()->mode, 'tracked' => false], $list, $start, $days);
        }

        $dayList = [];
        for ($d = 1; $d <= $days; $d++) {
            $date = $start->copy()->day($d);
            $dayList[] = ['day' => $d, 'date' => $date->toDateString(), 'weekday' => $date->dayOfWeekIso, 'future' => $date->gt(now())];
        }

        return ['month' => $ym, 'days' => $dayList, 'rows' => $rows];
    }

    /** Các lượt của một nhân viên trong tháng (khung chi tiết). */
    public function userMonth(int $userId, string $ym, bool $withHistory = false): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $ym.'-01')->startOfDay();

        return AttendanceRecord::where('user_id', $userId)
            ->whereDate('work_date', '>=', $start->toDateString())->whereDate('work_date', '<=', $start->copy()->endOfMonth()->toDateString())
            ->orderBy('work_date')->orderBy('check_in_at')->get()
            ->map(fn (AttendanceRecord $r) => $this->attendance->present($r, $withHistory))->values()->all();
    }

    /**
     * Dòng cho file Excel: mỗi nhân viên một dòng, cột ngày 1..31 rồi các cột tổng.
     *
     * @return array{rows: list<list<string|int|float|null>>, widths: list<float>, numbers: list<int>}
     */
    public function exportRows(string $ym): array
    {
        $data = $this->month($ym);
        $head = ['Nhân viên', 'Kiểu chấm'];
        foreach ($data['days'] as $d) {
            $head[] = (string) $d['day'];
        }
        $head = [...$head, 'Ngày đi làm', 'Công', 'Giờ làm', 'Tại cửa hàng (lượt)', 'Công tác (ngày)', 'Chưa rõ vị trí (lượt)', 'Đi trễ (lần)', 'Đi trễ (phút)', 'Về sớm (lần)', 'Quên chấm ra', 'Bị từ chối'];

        $rows = [$head];
        foreach ($data['rows'] as $r) {
            $line = [$r['name'], AttendanceRecord::MODE_LABELS[$r['mode']] ?? $r['mode']];
            foreach ($r['cells'] as $cell) {
                $line[] = $cell ? $cell['value'] : null;
            }
            $s = $r['summary'];
            $rows[] = [...$line, $s['days'], $s['workdays'], round($s['minutes'] / 60, 1), $s['office'], $s['away_days'], $s['unknown'],
                $s['late_count'], $s['late_minutes'], $s['early_count'], $s['missing_out'], $s['rejected']];
        }

        $widths = [24, 16, ...array_fill(0, count($data['days']), 5), 11, 8, 9, 13, 13, 15, 11, 11, 11, 12, 10];

        return ['rows' => $rows, 'widths' => $widths, 'numbers' => []];
    }

    /**
     * @param  array{id: ?int, name: string, avatar_url: ?string, mode: string, tracked: bool}  $s
     * @param  Collection<int, AttendanceRecord>  $records
     */
    private function summarize(array $s, Collection $records, Carbon $start, int $days): array
    {
        $valid = $records->reject(fn (AttendanceRecord $r) => $r->isRejected());
        $byDay = $records->groupBy(fn (AttendanceRecord $r) => $r->work_date->toDateString());

        $cells = [];
        for ($d = 1; $d <= $days; $d++) {
            $date = $start->copy()->day($d)->toDateString();
            /** @var Collection<int, AttendanceRecord> $list */
            $list = $byDay->get($date, collect());
            if ($list->isEmpty()) {
                $cells[] = null;

                continue;
            }
            $ok = $list->reject(fn (AttendanceRecord $r) => $r->isRejected());
            $hasWorkday = $ok->contains(fn (AttendanceRecord $r) => $r->workday !== null);
            $minutes = (int) $ok->sum('worked_minutes');
            $cells[] = [
                'value' => $ok->isEmpty() ? 0 : ($hasWorkday ? round((float) $ok->sum('workday'), 2) : round($minutes / 60, 1)),
                'unit' => $hasWorkday || $ok->isEmpty() ? 'cong' : 'h',
                'away' => $ok->contains(fn (AttendanceRecord $r) => $r->place === AttendanceRecord::AWAY),
                'unknown' => $ok->contains(fn (AttendanceRecord $r) => $r->place === AttendanceRecord::UNKNOWN),
                'late' => $ok->contains(fn (AttendanceRecord $r) => $r->late_minutes > 0),
                'missing_out' => $ok->contains(fn (AttendanceRecord $r) => $r->missingOut()),
                'open' => $ok->contains(fn (AttendanceRecord $r) => $r->state() === 'open'),
                'rejected' => $ok->isEmpty(),
            ];
        }

        $dates = fn (Collection $c) => $c->map(fn (AttendanceRecord $r) => $r->work_date->toDateString())->unique()->count();

        return $s + [
            'cells' => $cells,
            'summary' => [
                'days' => $dates($valid),
                'workdays' => round((float) $valid->sum(fn (AttendanceRecord $r) => (float) ($r->workday ?? 0)), 2),
                'minutes' => (int) $valid->sum('worked_minutes'),
                'office' => $valid->where('place', AttendanceRecord::OFFICE)->count(),
                'away_days' => $dates($valid->where('place', AttendanceRecord::AWAY)),
                'unknown' => $valid->where('place', AttendanceRecord::UNKNOWN)->count(),
                'late_count' => $valid->filter(fn (AttendanceRecord $r) => $r->late_minutes > 0)->count(),
                'late_minutes' => (int) $valid->sum('late_minutes'),
                'early_count' => $valid->filter(fn (AttendanceRecord $r) => $r->early_minutes > 0)->count(),
                'missing_out' => $valid->filter(fn (AttendanceRecord $r) => $r->missingOut())->count(),
                'rejected' => $records->filter(fn (AttendanceRecord $r) => $r->isRejected())->count(),
            ],
        ];
    }
}
