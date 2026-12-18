<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Models\Shift;
use App\Modules\Attendance\Models\StaffSetting;
use App\Modules\Attendance\Support\ClosedDays;
use App\Modules\Attendance\Support\Geo;
use App\Modules\Attendance\Support\PlaceName;
use App\Modules\Core\Support\StaffDirectory;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Số liệu chấm công: theo ngày (ai đã vào, ai chưa), danh sách cần xem, bảng công tháng.
 * Vắng = ngày cửa hàng mở (không phải thứ đóng cửa, không phải ngày lễ) mà không có lượt hợp lệ, tính tới hôm qua,
 * từ ngày 1 của tháng hoặc "Ngày bắt đầu làm" của nhân viên (không tính các tháng trước khi cửa hàng bắt đầu chấm công).
 */
class AttendanceReport
{
    /** Các cột số liệu của phần Tổng hợp, đúng thứ tự (quyết định #97). Nửa công đã cộng 0,5 vào Công nên không có cột riêng. */
    public const COLUMNS = ['days', 'workdays', 'minutes', 'absent', 'late_count', 'away_days', 'early_count', 'missing_out', 'unknown', 'rejected'];

    /** Cột luôn hiện (kể cả khi cả tháng bằng 0); cột khác không ai có số liệu thì ẩn. */
    private const COLUMNS_ALWAYS = ['days', 'workdays', 'absent', 'late_count'];

    public function __construct(private readonly AttendanceService $attendance, private readonly AttendanceLocks $locks) {}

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
     * Lượt cần quản lý xem (31 ngày gần nhất), chưa ai xem: công tác của người chưa được cấp quyền đi công tác,
     * chưa rõ vị trí, quên chấm ra. Công tác của người được cấp quyền thì không cần xem (quyết định #82).
     *
     * @return list<array<string, mixed>>
     */
    public function needsReview(int $days = 31): array
    {
        return $this->reviewQuery($days)
            ->orderByDesc('work_date')->orderByDesc('check_in_at')->limit(100)->get()
            ->load('staffSetting')
            ->map(fn (AttendanceRecord $r) => $this->attendance->present($r, true))->values()->all();
    }

    public function needsReviewCount(int $days = 31): int
    {
        return $this->reviewQuery($days)->count();
    }

    /**
     * Điều kiện chung của danh sách "Cần xem" (giống AttendanceRecord::needsReview).
     *
     * @return Builder<AttendanceRecord>
     */
    private function reviewQuery(int $days): Builder
    {
        $trusted = StaffSetting::where('allow_away', true)->select('user_id'); // người được cấp quyền đi công tác

        return AttendanceRecord::where('status', AttendanceRecord::VALID)->whereNull('reviewed_at')
            ->whereDate('work_date', '>=', now()->subDays($days)->toDateString())
            ->where(fn ($q) => $q->where('place', AttendanceRecord::UNKNOWN)
                ->orWhere(fn ($q) => $q->where('place', AttendanceRecord::AWAY)
                    ->where(fn ($q) => $q->whereNull('user_id')->orWhereNotIn('user_id', $trusted)))
                ->orWhere(fn ($q) => $q->where('mode', '!=', AttendanceRecord::DAILY)->whereNull('check_out_at')->whereDate('work_date', '<', now()->toDateString())));
    }

    /**
     * Bảng công tháng: tổng hợp từng nhân viên, ô từng ngày và diễn giải tự động.
     *
     * @param  array<int>|null  $onlyUserIds  null = mọi người
     */
    public function month(string $ym, ?array $onlyUserIds = null): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $ym.'-01')->startOfDay();
        $end = $start->copy()->endOfMonth()->startOfDay();
        $days = (int) $start->daysInMonth;

        $records = AttendanceRecord::query()
            ->whereDate('work_date', '>=', $start->toDateString())->whereDate('work_date', '<=', $end->toDateString())
            ->when($onlyUserIds !== null, fn ($q) => $q->whereIn('user_id', $onlyUserIds))
            ->orderBy('check_in_at')->get();
        $requests = CorrectionRequest::with('shift')->where('status', '!=', CorrectionRequest::CANCELLED)
            ->whereDate('work_date', '>=', $start->toDateString())->whereDate('work_date', '<=', $end->toDateString())
            ->when($onlyUserIds !== null, fn ($q) => $q->whereIn('user_id', $onlyUserIds))
            ->orderBy('id')->get()->groupBy('user_id');

        $staff = $onlyUserIds !== null
            ? array_map(function ($p) {
                $profile = $this->attendance->profile($p['id']);

                return $p + ['mode' => $profile['mode'], 'tracked' => $profile['tracked']];
            }, StaffDirectory::profiles($onlyUserIds))
            : $this->staff($records->pluck('user_id')->filter()->map(fn ($id) => (int) $id)->all());
        $byUser = $records->groupBy('user_id');

        $closed = ClosedDays::between($start, $end);
        $dayList = [];
        for ($d = 1; $d <= $days; $d++) {
            $date = $start->copy()->day($d);
            $off = $closed[$date->toDateString()] ?? null;
            $dayList[] = [
                'day' => $d,
                'date' => $date->toDateString(),
                'weekday' => $date->dayOfWeekIso,
                'future' => $date->gt(now()),
                'closed' => $off !== null,
                'holiday' => $off['holiday'] ?? null,
            ];
        }

        // Vắng tính từ ngày 1 của tháng (hoặc ngày bắt đầu làm nếu có) tới hôm qua.
        // Các tháng trước tháng cửa hàng bắt đầu dùng chấm công thì không tính vắng.
        $firstDay = AttendanceRecord::min('work_date');
        $usedFrom = $firstDay ? substr((string) $firstDay, 0, 7).'-01' : '9999-12-31';
        $startDates = StaffSetting::whereIn('user_id', array_column($staff, 'id'))->whereNotNull('start_date')->pluck('start_date', 'user_id');
        $yesterday = now()->subDay()->toDateString();

        $locks = $this->locks->forMonth($ym, array_column($staff, 'id'));
        $shop = $records->contains(fn (AttendanceRecord $r) => $r->place === AttendanceRecord::AWAY) ? PlaceName::shopProvince() : null;

        $rows = [];
        foreach ($staff as $s) {
            $from = max($start->toDateString(), $usedFrom, substr((string) $startDates->get($s['id'], ''), 0, 10));
            $absentFrom = $s['tracked'] ? $from : '9999-12-31';
            $mine = $byUser->get($s['id'], collect());
            $asks = $requests->get($s['id'], collect());
            $rows[] = $this->summarize($s, $mine, $asks->filter(fn (CorrectionRequest $q) => $q->isPending()), $dayList, $absentFrom, $yesterday)
                + ['lock' => $locks->get($s['id'])?->present(), 'notes' => $this->notes($mine, $asks, $dayList, $shop)]; // chốt công: null = chưa từng chốt
        }
        foreach ($records->whereNull('user_id')->groupBy('user_name') as $name => $list) {
            $rows[] = $this->summarize(['id' => null, 'name' => (string) $name, 'avatar_url' => null, 'mode' => $list->first()->mode, 'tracked' => false], $list, collect(), $dayList, '9999-12-31', $yesterday)
                + ['lock' => null, 'notes' => $this->notes($list, collect(), $dayList, $shop)];
        }

        return [
            'month' => $ym,
            'days' => $dayList,
            'rows' => $rows,
            'columns' => self::columns($rows),
            'canClose' => AttendanceLocks::canClose($ym), // đã tới ngày làm việc cuối cùng của tháng: chốt được
            'lastWorkday' => AttendanceLocks::lastWorkday($ym),
        ];
    }

    /**
     * Lịch tháng của một nhân viên (trang Chấm công): mỗi ngày một ô gọn, tính như Bảng công (dùng lại month()).
     * state: ontime = đi làm đúng giờ (xanh) · late = trễ / về sớm / nửa công / quên chấm ra (vàng)
     *        · absent = vắng (đỏ) · off = cửa hàng nghỉ, ngày lễ (xám) · none = chưa tới, chưa tính, chưa chấm hôm nay.
     *
     * @return array{days: list<array<string, mixed>>, summary: ?array<string, mixed>}
     */
    public function calendar(string $ym, int $userId): array
    {
        $data = $this->month($ym, [$userId]);
        $row = $data['rows'][0] ?? null;
        $absent = array_flip($row['absent'] ?? []);
        $today = now()->toDateString();

        $days = [];
        foreach ($data['days'] as $i => $d) {
            $c = $row['cells'][$i] ?? null;
            $worked = $c !== null && $c['count'] > 0;
            // Ngày vàng: ghi lý do chính (đi muộn trước, rồi về sớm, nửa công, quên chấm ra)
            $warn = $worked ? match (true) {
                $c['late'] => 'Đi muộn',
                $c['early'] => 'Về sớm',
                $c['half'] => 'Nửa công',
                $c['missing_out'] => 'Quên chấm ra',
                default => null,
            } : null;
            $state = match (true) {
                $worked => $warn !== null ? 'late' : 'ontime',
                isset($absent[$d['day']]) => 'absent',
                $d['closed'] => 'off',
                default => 'none',
            };
            $days[] = [
                'day' => $d['day'],
                'date' => $d['date'],
                'weekday' => $d['weekday'],
                'state' => $state,
                'label' => match ($state) {
                    'ontime' => 'Đúng giờ',
                    'late' => $warn,
                    'absent' => 'Vắng',
                    'off' => $d['holiday'] !== null ? 'Nghỉ lễ' : 'Cửa hàng nghỉ',
                    default => $d['future'] ? 'Chưa tới' : 'Chưa chấm công',
                },
                'today' => $d['date'] === $today,
                'future' => $d['future'],
                'closed' => $d['closed'],
                'holiday' => $d['holiday'], // tên ngày lễ: ô ghi "Lễ"
                'in' => $worked ? $c['in'] : null,
                'out' => $worked ? $c['out'] : null,
                'more' => $worked ? $c['count'] - 1 : 0, // theo ca / theo giờ: số lượt thêm ngoài lượt đầu
                'away' => $worked && $c['away'], // có lượt công tác: ô nền xanh dương, ghi "CT"
                'late' => $worked && ($c['late'] || $c['early']), // ngày công tác mà muộn / về sớm: thêm chấm đỏ
                'rejected' => (bool) ($c['rejected'] ?? false),
                'edits' => $c['edits'] ?? [], // đã sửa / đã duyệt: chấm vàng nhỏ ở góc
                'pending' => ($c['pending'] ?? null) !== null, // đang chờ duyệt yêu cầu sửa: viền nét đứt
            ];
        }

        return ['days' => $days, 'summary' => $row['summary'] ?? null];
    }

    /**
     * Phần "Theo ngày" ở cuối trang Chấm công: ai đã vào, ai chưa, ai công tác;
     * quản lý thấy thêm yêu cầu sửa giờ chờ duyệt, danh sách cần xem và dữ liệu cho các khung Thêm công / Sửa.
     */
    public function board(string $date, bool $canManage): array
    {
        return [
            'date' => $date,
            'today' => now()->toDateString(),
            'day' => $this->day($date, $canManage),
            'closed' => ClosedDays::label($date), // tên ngày nghỉ (Chủ nhật, Tết...) nếu cửa hàng nghỉ
            'review' => $canManage ? $this->needsReview() : [],
            'requests' => $canManage ? $this->requests(pendingOnly: true) : [],
            'canManage' => $canManage,
            'shifts' => $canManage ? $this->attendance->shifts(false)->map(fn (Shift $s) => $s->toOption())->values()->all() : [],
            'staffOptions' => $canManage ? array_map(fn ($s) => ['id' => $s['id'], 'name' => $s['name'], 'mode' => $s['mode']], $this->staff()) : [],
            'modeLabels' => AttendanceRecord::MODE_LABELS,
        ];
    }

    /**
     * Yêu cầu sửa giờ: đang chờ (cho quản lý), hoặc của một nhân viên (mới nhất trước).
     *
     * @return list<array<string, mixed>>
     */
    public function requests(?int $userId = null, ?string $ym = null, bool $pendingOnly = false, int $limit = 100): array
    {
        return CorrectionRequest::with(['record', 'shift'])
            ->when($userId !== null, fn ($q) => $q->where('user_id', $userId))
            ->when($pendingOnly, fn ($q) => $q->where('status', CorrectionRequest::PENDING))
            ->when($ym !== null, fn ($q) => $q->whereDate('work_date', '>=', $ym.'-01')->whereDate('work_date', '<=', Carbon::parse($ym.'-01')->endOfMonth()->toDateString()))
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [CorrectionRequest::PENDING])
            ->orderByDesc('work_date')->orderByDesc('id')->limit($limit)->get()
            ->map(fn (CorrectionRequest $q) => $this->attendance->presentRequest($q))->values()->all();
    }

    public function pendingCount(): int
    {
        return CorrectionRequest::where('status', CorrectionRequest::PENDING)->count();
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
        $head = [...$head, 'Ngày đi làm', 'Công', 'Giờ làm', 'Vắng (ngày)', 'Đi trễ (lần)', 'Đi trễ (phút)', 'Công tác (ngày)', 'Tại cửa hàng (lượt)', 'Về sớm (lần)', 'Quên chấm ra', 'Chưa rõ vị trí (lượt)', 'Bị từ chối', 'Chốt công', 'Diễn giải'];

        $rows = [$head];
        foreach ($data['rows'] as $r) {
            $line = [$r['name'], AttendanceRecord::MODE_LABELS[$r['mode']] ?? $r['mode']];
            foreach ($r['cells'] as $cell) {
                $line[] = $cell ? $cell['value'] : null;
            }
            $s = $r['summary'];
            $rows[] = [...$line, $s['days'], $s['workdays'], round($s['minutes'] / 60, 1), $s['absent'], $s['late_count'], $s['late_minutes'], $s['away_days'],
                $s['office'], $s['early_count'], $s['missing_out'], $s['unknown'], $s['rejected'], $this->lockText($r['lock'] ?? null),
                implode('; ', array_map(fn (array $n) => $n['days'].': '.$n['text'], $r['notes'])) ?: null];
        }

        $widths = [24, 16, ...array_fill(0, count($data['days']), 5), 11, 8, 9, 10, 11, 11, 13, 15, 11, 12, 16, 10, 30, 70];

        return ['rows' => $rows, 'widths' => $widths, 'numbers' => []];
    }

    /** Cột "Chốt công" của file Excel. */
    private function lockText(?array $lock): string
    {
        return match (true) {
            $lock === null => 'Chưa chốt',
            $lock['locked'] && $lock['auto'] => 'App tự chốt '.$lock['at'],
            $lock['locked'] => 'Đã chốt '.$lock['at'].($lock['by'] ? ' ('.$lock['by'].')' : ''),
            default => 'Đã mở chốt, chưa chốt lại',
        };
    }

    /**
     * Cột số liệu cần hiện ở phần Tổng hợp: cột cả tháng không ai có số liệu thì ẩn (Công chỉ ẩn khi cả cửa hàng chấm theo giờ).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<string>
     */
    private static function columns(array $rows): array
    {
        $has = fn (string $k) => array_filter($rows, fn (array $r) => $r['summary'][$k] > 0) !== [];
        $hide = $has('minutes') && ! $has('workdays') ? ['workdays'] : [];

        return array_values(array_filter(self::COLUMNS, fn (string $k) => ! in_array($k, $hide, true) && (in_array($k, self::COLUMNS_ALWAYS, true) || $has($k))));
    }

    /**
     * Diễn giải tự động của một nhân viên trong tháng (quyết định #97), theo ngày:
     * - công tác ở đâu (các ngày liền nhau cùng một nơi gộp "01 - 03", ngày cửa hàng nghỉ xen giữa vẫn coi là liền);
     * - yêu cầu sửa giờ của nhân viên (chờ duyệt, đã duyệt, không duyệt) kèm lý do;
     * - quản lý sửa giờ, thêm công, đổi nơi làm việc kèm lý do.
     *
     * @param  Collection<int, AttendanceRecord>  $records
     * @param  Collection<int, CorrectionRequest>  $requests  không gồm yêu cầu đã hủy
     * @param  list<array{day: int, date: string, closed: bool}>  $days
     * @return list<array{days: string, from: int, to: int, kind: string, status: ?string, text: string}>
     */
    private function notes(Collection $records, Collection $requests, array $days, ?string $shop): array
    {
        $valid = $records->reject(fn (AttendanceRecord $r) => $r->isRejected());
        $byDay = $valid->groupBy(fn (AttendanceRecord $r) => $r->work_date->day);
        $out = [];
        $add = function (int $from, int $to, string $kind, string $text, ?string $status = null) use (&$out) {
            $out[] = ['days' => sprintf('%02d', $from).($to > $from ? sprintf(' - %02d', $to) : ''), 'from' => $from, 'to' => $to, 'kind' => $kind, 'status' => $status, 'text' => $text];
        };

        $run = null; // đợt công tác đang gộp: [từ ngày, đến ngày, nội dung]
        foreach ($days as $d) {
            $list = $byDay->get($d['day'], collect());
            $text = $this->awayText($list->where('place', AttendanceRecord::AWAY), $shop);
            if ($text !== null && $run !== null && $run[2] === $text) {
                $run[1] = $d['day'];

                continue;
            }
            if ($text === null && $d['closed'] && $list->isEmpty()) {
                continue; // ngày nghỉ xen giữa: chưa ngắt đợt
            }
            if ($run !== null) {
                $add($run[0], $run[1], 'away', $run[2]);
            }
            $run = $text !== null ? [$d['day'], $d['day'], $text] : null;
        }
        if ($run !== null) {
            $add($run[0], $run[1], 'away', $run[2]);
        }

        $why = fn (?string $reason) => ($reason = trim((string) $reason)) !== '' ? ', lý do: '.$reason : '';
        foreach ($requests as $q) {
            $new = ! $q->record_id || $records->firstWhere('id', $q->record_id)?->source === 'request'; // xin thêm công (quên chấm)
            $add($q->work_date->day, $q->work_date->day, 'request',
                ($new ? 'Xin thêm công' : 'Xin sửa giờ').($q->shift ? ' '.$q->shift->name : '')
                    .($q->outLabel() ? ' '.$q->inLabel().' → '.$q->outLabel() : ' vào '.$q->inLabel()).$why($q->reason)
                    .' ('.match ($q->status) {
                        CorrectionRequest::APPROVED => 'đã duyệt',
                        CorrectionRequest::REJECTED => 'không duyệt'.($q->review_note ? ': '.$q->review_note : ''),
                        default => 'chờ duyệt',
                    }.')',
                $q->status);
        }

        foreach ($valid as $r) {
            foreach ($r->history ?? [] as $h) {
                $change = fn (string $k) => ($h['changes'][$k] ?? null) !== null ? ($h['changes'][$k][0] ?? 'trống').' → '.($h['changes'][$k][1] ?? 'trống') : null;
                $text = match ($h['action'] ?? null) {
                    'manual' => 'Quản lý thêm công',
                    'edit' => 'Quản lý sửa giờ'.implode(',', array_filter([
                        $change('in') ? ' vào '.$change('in') : null,
                        $change('out') ? ' ra '.$change('out') : null,
                    ])),
                    'place' => 'Quản lý đổi nơi làm việc thành '.mb_strtolower(AttendanceRecord::PLACE_LABELS[$h['changes']['place'][1] ?? ''] ?? 'nơi khác'),
                    default => null,
                };
                if ($text !== null && ($h['action'] !== 'place' || trim((string) ($h['note'] ?? '')) !== '')) {
                    $add($r->work_date->day, $r->work_date->day, $h['action'], $text.$why($h['note'] ?? null));
                }
            }
        }

        usort($out, fn (array $a, array $b) => $a['from'] <=> $b['from']); // usort giữ thứ tự khi bằng nhau: công tác, yêu cầu, quản lý sửa

        return $out;
    }

    /**
     * "Công tác tại Phú Thọ" từ các lượt công tác của một ngày; không có địa chỉ thì "Công tác, cách cửa hàng 12 km"; null = không công tác.
     *
     * @param  Collection<int, AttendanceRecord>  $away
     */
    private function awayText(Collection $away, ?string $shop): ?string
    {
        if ($away->isEmpty()) {
            return null;
        }
        $names = [];
        $far = null;
        foreach ($away as $r) {
            foreach (['in', 'out'] as $p) {
                if ($r->{$p.'_place'} !== AttendanceRecord::AWAY) {
                    continue;
                }
                $names[] = PlaceName::short($r->{$p.'_address'}, $shop);
                $far = max($far, $r->{$p.'_distance'});
            }
        }
        $names = array_unique(array_filter($names));

        return match (true) {
            $names !== [] => 'Công tác tại '.implode(', ', $names),
            // Làm tròn km để các ngày cùng chỗ gộp được với nhau
            $far !== null => 'Công tác, cách cửa hàng '.($far >= 1000 ? round($far / 1000).' km' : Geo::label((int) $far)),
            default => 'Công tác',
        };
    }

    /**
     * @param  array{id: ?int, name: string, avatar_url: ?string, mode: string, tracked: bool}  $s
     * @param  Collection<int, AttendanceRecord>  $records
     * @param  Collection<int, CorrectionRequest>  $pending
     * @param  list<array{day: int, date: string, closed: bool}>  $days
     */
    private function summarize(array $s, Collection $records, Collection $pending, array $days, string $absentFrom, string $absentTo): array
    {
        $valid = $records->reject(fn (AttendanceRecord $r) => $r->isRejected());
        $byDay = $records->groupBy(fn (AttendanceRecord $r) => $r->work_date->toDateString());
        $pendingByDay = $pending->groupBy(fn (CorrectionRequest $q) => $q->work_date->toDateString());

        $cells = [];
        $absent = [];
        foreach ($days as $day) {
            $date = $day['date'];
            /** @var Collection<int, AttendanceRecord> $list */
            $list = $byDay->get($date, collect());
            $ok = $list->reject(fn (AttendanceRecord $r) => $r->isRejected());
            $ask = $pendingByDay->get($date)?->last();
            if ($ok->isEmpty() && ! $day['closed'] && $date >= $absentFrom && $date <= $absentTo) {
                $absent[] = $day['day'];
            }
            if ($list->isEmpty() && ! $ask) {
                $cells[] = null;

                continue;
            }
            $hasWorkday = $ok->contains(fn (AttendanceRecord $r) => $r->workday !== null);
            $minutes = (int) $ok->sum('worked_minutes');
            $shown = $ok->isNotEmpty() ? $ok : $list;
            $lastOut = $shown->filter(fn (AttendanceRecord $r) => $r->check_out_at !== null)->sortBy('check_out_at')->last();
            $cells[] = [
                'value' => $list->isEmpty() ? null : ($ok->isEmpty() ? 0 : ($hasWorkday ? round((float) $ok->sum('workday'), 2) : round($minutes / 60, 1))),
                'unit' => $hasWorkday || $ok->isEmpty() ? 'cong' : 'h',
                'in' => $shown->first()?->check_in_at->format('H:i'),
                'out' => $lastOut?->check_out_at->format('H:i'),
                'count' => $ok->count(),
                'half' => $ok->contains(fn (AttendanceRecord $r) => $r->mode === AttendanceRecord::DAILY && $r->workday !== null && $r->workday < 1),
                'away' => $ok->contains(fn (AttendanceRecord $r) => $r->place === AttendanceRecord::AWAY),
                'unknown' => $ok->contains(fn (AttendanceRecord $r) => $r->place === AttendanceRecord::UNKNOWN),
                'late' => $ok->contains(fn (AttendanceRecord $r) => $r->late_minutes > 0),
                'early' => $ok->contains(fn (AttendanceRecord $r) => $r->early_minutes > 0),
                'missing_out' => $ok->contains(fn (AttendanceRecord $r) => $r->missingOut()),
                'open' => $ok->contains(fn (AttendanceRecord $r) => $r->state() === 'open'),
                'rejected' => $list->isNotEmpty() && $ok->isEmpty(),
                'edits' => $this->edits($list),
                // Các lượt trong ngày (để mở khung Sửa ngay trên bảng)
                'recs' => $list->map(fn (AttendanceRecord $r) => $this->recLine($r))->values()->all(),
                'pending' => $ask ? ['id' => $ask->id, 'check_in' => $ask->inLabel(), 'check_out' => $ask->outLabel(), 'reason' => $ask->reason] : null,
            ];
        }

        $dates = fn (Collection $c) => $c->map(fn (AttendanceRecord $r) => $r->work_date->toDateString())->unique()->count();

        return $s + [
            'cells' => $cells,
            'absent' => $absent,
            'summary' => [
                'days' => $dates($valid),
                'workdays' => round((float) $valid->sum(fn (AttendanceRecord $r) => (float) ($r->workday ?? 0)), 2),
                'minutes' => (int) $valid->sum('worked_minutes'),
                'absent' => count($absent),
                'half_days' => $dates($valid->filter(fn (AttendanceRecord $r) => $r->mode === AttendanceRecord::DAILY && $r->workday !== null && $r->workday < 1)),
                'office' => $valid->where('place', AttendanceRecord::OFFICE)->count(),
                'away_days' => $dates($valid->where('place', AttendanceRecord::AWAY)),
                'unknown' => $valid->where('place', AttendanceRecord::UNKNOWN)->count(),
                'late_count' => $valid->filter(fn (AttendanceRecord $r) => $r->late_minutes > 0)->count(),
                'late_minutes' => (int) $valid->sum('late_minutes'),
                'early_count' => $valid->filter(fn (AttendanceRecord $r) => $r->early_minutes > 0)->count(),
                'missing_out' => $valid->filter(fn (AttendanceRecord $r) => $r->missingOut())->count(),
                'rejected' => $records->filter(fn (AttendanceRecord $r) => $r->isRejected())->count(),
                'pending' => $pending->count(),
            ],
        ];
    }

    /**
     * Một lượt trong ô bảng công: giờ (mở khung Sửa ngay trên bảng), nơi chấm từng lần bấm (khung chi tiết khi rê chuột / bấm).
     *
     * @return array<string, mixed>
     */
    private function recLine(AttendanceRecord $r): array
    {
        return [
            'id' => $r->id,
            'mode' => $r->mode,
            'shift_id' => $r->shift_id,
            'shift_name' => $r->shift_name,
            'in' => $r->check_in_at->format('H:i'),
            'out' => $r->check_out_at?->format('H:i'),
            'rejected' => $r->isRejected(),
            'late' => (int) $r->late_minutes,
            'early' => (int) $r->early_minutes,
            'place' => $r->place, // nơi đã gộp vào + ra, hoặc quản lý đã đổi
            'points' => $this->attendance->points($r),
        ];
    }

    /**
     * Lần sửa giờ / thêm công / duyệt yêu cầu trong ngày (chấm vàng trên bảng công), mới nhất trước, tối đa 3.
     *
     * @param  Collection<int, AttendanceRecord>  $list
     * @return list<array{at: string, by: string, action: string, note: ?string, requested_by: ?string}>
     */
    private function edits(Collection $list): array
    {
        $out = [];
        foreach ($list as $r) {
            foreach ($r->history ?? [] as $h) {
                if (in_array($h['action'] ?? null, ['edit', 'manual', 'request'], true)) {
                    $out[] = [
                        'at' => (string) ($h['at'] ?? ''),
                        'by' => (string) ($h['by'] ?? ''),
                        'action' => $h['action'],
                        'note' => $h['note'] ?? null,
                        'requested_by' => $h['requested_by'] ?? null,
                    ];
                }
            }
        }
        usort($out, fn ($a, $b) => strcmp($b['at'], $a['at']));

        return array_slice($out, 0, 3);
    }
}
