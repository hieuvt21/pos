<?php

namespace App\Modules\Tasks\Services;

use App\Models\User;
use App\Modules\Core\Support\Period;
use App\Modules\Core\Support\StaffDirectory;
use App\Modules\Sales\Services\SellerJournal;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskStaff;
use App\Modules\Tasks\Support\TaskAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Nhật ký công việc: mỗi ngày, mỗi nhân viên làm gì. Không ai phải nhập tay, tính từ giờ giao, nhận, xong, hủy đã lưu.
 * Ai xem được của ai thì `JournalAccess` quyết định trước khi gọi vào đây.
 *
 * - Một việc hiện ở mọi ngày có thao tác với người đó (giao hôm nay, xong ngày mai thì hiện ở cả hai ngày),
 *   và ở ngày hẹn làm nếu tới giờ vẫn chưa xong.
 * - Hóa đơn không có việc nào còn hiệu lực là việc đã xong của người bán, ở giờ bán (quyết định #154). Đọc thẳng từ hóa đơn
 *   (`Sales\Services\SellerJournal`), không tạo dòng nào trong bảng `tasks`. Đã giao việc thì chỉ tính cho người thực hiện.
 *
 * `$key` của một người: id tài khoản; tài khoản đã xóa thì 'x' + mã băm của tên đã chụp trong việc; `NO_SELLER` gom hóa đơn
 * của các tài khoản đã xóa (hóa đơn không chụp tên người bán).
 */
class TaskJournal
{
    /** Số ngày trên một trang. */
    public const DAYS_PER_PAGE = 7;

    /** Ngày có từ bấy nhiêu hóa đơn trở xuống thì hiện luôn, nhiều hơn thì gom một nhóm, bấm mới tải. */
    public const INLINE_SALES = 3;

    /** Tối đa bấy nhiêu hóa đơn của một ngày khi mở nhóm. */
    public const MAX_SALES = 200;

    public const NO_SELLER = 'x0';

    public function __construct(private readonly SellerJournal $sales) {}

    /**
     * Mọi nhân viên và số việc trong kỳ: người có việc trong kỳ (kể cả tài khoản đã xóa), rồi người nhận việc được mà kỳ này chưa có gì.
     *
     * @return list<array{key: string, id: ?int, name: string, avatar_url: ?string, done: int, doing: int, cancelled: int, sales: int}>
     */
    public function people(Period $period): array
    {
        [$people] = $this->tally($period, $this->rows($period)->toBase()->get());

        foreach ($this->sales->counts($period->from, $period->to, $this->assignedSales()) as $id => $count) {
            $key = $id ? (string) $id : self::NO_SELLER;
            $people[$key] ??= $this->blank($key, $id ?: null, 'Tài khoản đã xóa');
            $people[$key]['done'] += $count;
            $people[$key]['sales'] = $count;
        }

        $profiles = array_column(StaffDirectory::profiles([...array_column($people, 'id'), ...StaffDirectory::idsCan('tasks.work')]), null, 'id');
        $list = [];
        foreach ($profiles as $id => $p) { // đã xếp theo tên
            $list[] = array_replace($people[$id] ?? $this->blank((string) $id, $id, ''), ['name' => $p['name'], 'avatar_url' => $p['avatar_url']]);
            unset($people[$id]);
        }
        $list = [...$list, ...array_values($people)]; // còn lại: tài khoản đã xóa
        $idle = fn (array $p) => $p['done'] + $p['doing'] + $p['cancelled'] === 0;
        usort($list, fn (array $a, array $b) => $idle($a) <=> $idle($b));

        return $list;
    }

    /**
     * Nhật ký của một người, null nếu không có người này. `$viewer` quyết định việc nào mở được (`open`); việc không mở được
     * thì không kèm địa chỉ khách.
     *
     * @return array{
     *     person: array{key: string, id: ?int, name: string, avatar_url: ?string, done: int, doing: int, cancelled: int, sales: int},
     *     days: list<array{date: string, entries: list<array<string, mixed>>, sales: array{count: int, rows: ?list<array<string, mixed>>}}>,
     *     total_days: int, page: int, per_page: int
     * }|null
     */
    public function person(Period $period, string $key, User $viewer, int $page = 1): ?array
    {
        $who = $this->who($key);
        if ($who === null) {
            return null;
        }

        $rows = $key === self::NO_SELLER ? [] : $this->rows($period)
            ->where('task_staff.user_id', $who['id'])
            ->when($who['id'] === null, fn (Builder $q) => $q->where('task_staff.user_name', $who['name']))
            ->toBase()->get();
        [$people, $days] = $this->tally($period, $rows);
        $sold = $this->sellsAs($key) ? $this->sales->days($who['id'], $period->from, $period->to, $this->assignedSales()) : [];

        $total = array_sum($sold);
        $person = array_replace($who, array_intersect_key(array_values($people)[0] ?? [], ['done' => 1, 'doing' => 1, 'cancelled' => 1]));
        $person['done'] += $total;
        $person['sales'] = $total;

        $dates = array_keys($days + $sold);
        rsort($dates);
        $count = count($dates);
        $page = max(1, min($page, (int) max(1, ceil($count / self::DAYS_PER_PAGE))));
        $dates = array_slice($dates, ($page - 1) * self::DAYS_PER_PAGE, self::DAYS_PER_PAGE);

        return [
            'person' => $person,
            'days' => $this->present($dates, $days, $sold, $who['id'], $viewer),
            'total_days' => $count,
            'page' => $page,
            'per_page' => self::DAYS_PER_PAGE,
        ];
    }

    /** Hóa đơn một người bán trong một ngày (khi bấm mở nhóm). @return list<array<string, mixed>> */
    public function sold(string $key, string $date): array
    {
        $who = $this->who($key);

        return $who && $this->sellsAs($key) ? $this->sales->list($who['id'], [$date], $this->assignedSales(), self::MAX_SALES) : [];
    }

    /** @return array{key: string, id: ?int, name: string, avatar_url: ?string, done: int, doing: int, cancelled: int, sales: int}|null */
    private function who(string $key): ?array
    {
        if (ctype_digit($key)) {
            $p = StaffDirectory::profiles([(int) $key])[0] ?? null;

            return $p ? array_replace($this->blank($key, $p['id'], $p['name']), ['avatar_url' => $p['avatar_url']]) : null;
        }
        if ($key === self::NO_SELLER) {
            return $this->blank($key, null, 'Tài khoản đã xóa');
        }
        $name = TaskStaff::whereNull('user_id')->distinct()->pluck('user_name')->first(fn (string $n) => self::goneKey($n) === $key);

        return $name === null ? null : $this->blank($key, null, $name);
    }

    /** Có phần hóa đơn không: tài khoản đã xóa thì hóa đơn chỉ nằm ở nhóm NO_SELLER, vì không còn biết ai bán. */
    private function sellsAs(string $key): bool
    {
        return ctype_digit($key) || $key === self::NO_SELLER;
    }

    private static function goneKey(string $name): string
    {
        return 'x'.substr(sha1($name), 0, 12);
    }

    /** @return array{key: string, id: ?int, name: string, avatar_url: ?string, done: int, doing: int, cancelled: int, sales: int} */
    private function blank(string $key, ?int $id, string $name): array
    {
        return ['key' => $key, 'id' => $id, 'name' => $name, 'avatar_url' => null, 'done' => 0, 'doing' => 0, 'cancelled' => 0, 'sales' => 0];
    }

    /** Hóa đơn đã có việc còn hiệu lực (kể cả việc chưa ai nhận): không tính cho người bán. */
    private function assignedSales(): QueryBuilder
    {
        return Task::query()->toBase()->select('sale_id')->whereNotNull('sale_id')->where('status', '!=', Task::CANCELLED);
    }

    /** Từng cặp (việc, người được giao) có gì đó xảy ra trong kỳ. */
    private function rows(Period $period): Builder
    {
        $from = $period->from->toDateTimeString();
        $to = $period->to->toDateTimeString();

        return TaskStaff::query()
            ->join('tasks', 'tasks.id', '=', 'task_staff.task_id')
            ->where(fn (Builder $w) => $w
                ->whereBetween('task_staff.assigned_at', [$from, $to])
                ->orWhereBetween('task_staff.accepted_at', [$from, $to])
                ->orWhereBetween('task_staff.declined_at', [$from, $to])
                ->orWhereBetween('tasks.completed_at', [$from, $to])
                ->orWhereBetween('tasks.cancelled_at', [$from, $to])
                ->orWhere(fn (Builder $o) => $o->whereIn('tasks.status', Task::OPEN)
                    ->whereBetween('tasks.date', [$period->from->toDateString(), $period->to->toDateString()])))
            ->select([
                'tasks.id', 'tasks.status', 'tasks.date', 'tasks.time', 'tasks.completed_at', 'tasks.cancelled_at',
                'task_staff.user_id', 'task_staff.user_name', 'task_staff.status as reply',
                'task_staff.assigned_at', 'task_staff.accepted_at', 'task_staff.declined_at', 'task_staff.worked',
            ]);
    }

    /**
     * Đếm theo người và gom mốc theo ngày.
     *
     * @param  iterable<object>  $rows
     * @return array{0: array<string, array<string, mixed>>, 1: array<string, array<int, list<array{type: string, time: ?string, at: string}>>>}
     */
    private function tally(Period $period, iterable $rows): array
    {
        $from = $period->from->toDateTimeString();
        $to = $period->to->toDateTimeString();
        $people = [];
        $days = [];
        foreach ($rows as $r) {
            $key = $r->user_id ? (string) $r->user_id : self::goneKey($r->user_name);
            $marks = array_filter($this->marks($r), fn (array $m) => $m['at'] >= $from && $m['at'] <= $to);
            if ($marks === []) {
                continue;
            }
            $people[$key] ??= $this->blank($key, $r->user_id ? (int) $r->user_id : null, $r->user_name);
            $types = array_column($marks, 'type');
            if (in_array('done', $types, true)) {
                $people[$key]['done']++;
            } elseif (in_array('cancelled', $types, true)) {
                $people[$key]['cancelled']++;
            } elseif (in_array($r->status, Task::OPEN, true) && $r->reply !== TaskStaff::DECLINED) {
                $people[$key]['doing']++;
            }
            foreach ($marks as $m) {
                $days[substr($m['at'], 0, 10)][(int) $r->id][] = ['type' => $m['type'], 'time' => $m['timed'] ? substr($m['at'], 11, 5) : null, 'at' => $m['at']];
            }
        }

        return [$people, $days];
    }

    /**
     * Các mốc của một người trong một việc.
     *
     * @return list<array{type: string, at: string, timed: bool}>
     */
    private function marks(object $r): array
    {
        $out = [['type' => 'assigned', 'at' => $r->assigned_at, 'timed' => true]];
        if ($r->accepted_at) {
            $out[] = ['type' => 'accepted', 'at' => $r->accepted_at, 'timed' => true];
        }
        if ($r->reply === TaskStaff::DECLINED) {
            $out[] = ['type' => $r->accepted_at ? 'returned' : 'declined', 'at' => $r->declined_at, 'timed' => true];
        }
        if ($r->status === Task::DONE) {
            if ($r->worked) {
                $out[] = ['type' => 'done', 'at' => $r->completed_at, 'timed' => true];
            } elseif ($r->reply !== TaskStaff::DECLINED) {
                $out[] = ['type' => 'skipped', 'at' => $r->completed_at, 'timed' => true]; // việc xong nhưng người này không làm
            }
        } elseif ($r->reply !== TaskStaff::DECLINED) {
            if ($r->status === Task::CANCELLED) {
                $out[] = ['type' => 'cancelled', 'at' => $r->cancelled_at, 'timed' => true];
            } else {
                $out[] = ['type' => 'planned', 'at' => substr((string) $r->date, 0, 10).' '.($r->time ?: '00:00:00'), 'timed' => (bool) $r->time];
            }
        }

        return array_values(array_filter($out, fn (array $m) => $m['at'] !== null));
    }

    /**
     * @param  list<string>  $dates  các ngày của trang này
     * @param  array<string, array<int, list<array{type: string, time: ?string, at: string}>>>  $days
     * @param  array<string, int>  $sold
     */
    private function present(array $dates, array $days, array $sold, ?int $staffId, User $viewer): array
    {
        $ids = [];
        foreach ($dates as $date) {
            $ids += $days[$date] ?? [];
        }
        $tasks = Task::with('staff')->whereKey(array_keys($ids))->get()->keyBy('id')->toBase();

        $few = array_values(array_filter($dates, fn (string $d) => ($sold[$d] ?? 0) > 0 && $sold[$d] <= self::INLINE_SALES));
        $rows = collect($this->sales->list($staffId, $few, $this->assignedSales()))->groupBy('date');

        $out = [];
        foreach ($dates as $date) {
            $entries = [];
            foreach ($days[$date] ?? [] as $id => $marks) {
                if ($task = $tasks->get($id)) {
                    $entries[] = $this->entry($task, $marks, $staffId, $viewer);
                }
            }
            usort($entries, fn (array $a, array $b) => $a['first'] <=> $b['first']);
            $count = $sold[$date] ?? 0;
            $out[] = [
                'date' => $date,
                'entries' => $entries,
                'sales' => ['count' => $count, 'rows' => $count > self::INLINE_SALES ? null : ($rows->get($date)?->values()->all() ?? [])],
            ];
        }

        return $out;
    }

    /** @param list<array{type: string, time: ?string, at: string}> $marks @return array<string, mixed> */
    private function entry(Task $task, array $marks, ?int $staffId, User $viewer): array
    {
        usort($marks, fn (array $a, array $b) => $a['at'] <=> $b['at']);
        $open = TaskAccess::sees($viewer, $task);

        return [
            'id' => $task->id,
            'open' => $open,
            'code' => $task->code,
            'title' => $task->title,
            'customer_name' => $task->customer_name,
            'address' => $open ? $task->address : null,
            'status' => $task->status,
            'status_label' => Task::STATUS_LABELS[$task->status],
            'late' => $task->isLate(),
            'with' => $task->staff->filter(fn (TaskStaff $s) => $s->user_id !== $staffId
                && ($task->status === Task::DONE ? $s->worked : $s->status !== TaskStaff::DECLINED))->pluck('user_name')->values()->all(),
            'first' => $marks[0]['at'],
            'marks' => array_map(fn (array $m) => ['type' => $m['type'], 'time' => $m['time']], $marks),
        ];
    }
}
