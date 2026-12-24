<?php

namespace App\Modules\Tasks\Services;

use App\Models\User;
use App\Modules\Core\Support\Period;
use App\Modules\Core\Support\StaffDirectory;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskStaff;
use App\Modules\Tasks\Support\TaskAccess;

/**
 * Nhật ký công việc: mỗi ngày, mỗi nhân viên có việc gì. Không ai phải nhập tay, tính từ giờ giao, nhận, xong, hủy đã lưu.
 *
 * Một việc hiện ở mọi ngày có thao tác với người đó (giao hôm nay, xong ngày mai thì hiện ở cả hai ngày),
 * và ở ngày hẹn làm nếu tới giờ vẫn chưa xong.
 */
class TaskJournal
{
    /** Số ngày trên một trang. */
    public const DAYS_PER_PAGE = 7;

    /**
     * @return array{
     *     people: list<array{key: string, id: ?int, name: string, avatar_url: ?string, done: int, doing: int, cancelled: int}>,
     *     days: list<array{date: string, groups: list<array{key: string, name: string, avatar_url: ?string, entries: list<array<string, mixed>>}>}>,
     *     total_days: int, page: int, per_page: int
     * }
     */
    public function build(Period $period, ?int $staffId, User $user, int $page = 1): array
    {
        $from = $period->from->toDateTimeString();
        $to = $period->to->toDateTimeString();

        $query = TaskAccess::scope(Task::query(), $user)
            ->join('task_staff', 'task_staff.task_id', '=', 'tasks.id')
            ->where(fn ($w) => $w
                ->whereBetween('task_staff.assigned_at', [$from, $to])
                ->orWhereBetween('task_staff.accepted_at', [$from, $to])
                ->orWhereBetween('task_staff.declined_at', [$from, $to])
                ->orWhereBetween('tasks.completed_at', [$from, $to])
                ->orWhereBetween('tasks.cancelled_at', [$from, $to])
                ->orWhere(fn ($o) => $o->whereIn('tasks.status', Task::OPEN)
                    ->whereBetween('tasks.date', [$period->from->toDateString(), $period->to->toDateString()])))
            ->when($staffId, fn ($q, int $id) => $q->where('task_staff.user_id', $id));
        // Không có quyền xem của mọi người: chỉ dòng của chính mình và của việc mình giao, không xem nhật ký của người làm cùng
        if (! $user->can('tasks.view')) {
            $query->where(fn ($w) => $w->where('task_staff.user_id', $user->id)
                ->when($user->can('tasks.assign'), fn ($o) => $o->orWhere('tasks.created_by', $user->id)));
        }

        $rows = $query->toBase()->get([
            'tasks.id', 'tasks.status', 'tasks.date', 'tasks.time', 'tasks.completed_at', 'tasks.cancelled_at',
            'task_staff.user_id', 'task_staff.user_name', 'task_staff.status as reply',
            'task_staff.assigned_at', 'task_staff.accepted_at', 'task_staff.declined_at', 'task_staff.worked',
        ]);

        $people = [];
        $days = [];
        foreach ($rows as $r) {
            $key = $r->user_id ? (string) $r->user_id : 'x:'.$r->user_name; // tài khoản đã xóa: gom theo tên đã chụp
            $marks = array_filter($this->marks($r), fn (array $m) => $m['at'] >= $from && $m['at'] <= $to);
            if ($marks === []) {
                continue;
            }
            $people[$key] ??= ['key' => $key, 'id' => $r->user_id ? (int) $r->user_id : null, 'name' => $r->user_name, 'avatar_url' => null, 'done' => 0, 'doing' => 0, 'cancelled' => 0];
            $types = array_column($marks, 'type');
            if (in_array('done', $types, true)) {
                $people[$key]['done']++;
            } elseif (in_array('cancelled', $types, true)) {
                $people[$key]['cancelled']++;
            } elseif (in_array($r->status, Task::OPEN, true) && $r->reply !== TaskStaff::DECLINED) {
                $people[$key]['doing']++;
            }
            foreach ($marks as $m) {
                $days[substr($m['at'], 0, 10)][$key][(int) $r->id][] = ['type' => $m['type'], 'time' => $m['timed'] ? substr($m['at'], 11, 5) : null, 'at' => $m['at']];
            }
        }

        $profiles = array_column(StaffDirectory::profiles(array_column($people, 'id')), null, 'id');
        foreach ($people as $key => $p) {
            $people[$key] = array_replace($p, array_intersect_key($profiles[$p['id']] ?? [], ['name' => 1, 'avatar_url' => 1]));
        }
        $order = array_flip(array_keys($profiles)); // cơ sở dữ liệu đã xếp theo tên; tài khoản đã xóa đứng cuối
        uasort($people, fn (array $a, array $b) => ($order[$a['id']] ?? PHP_INT_MAX) <=> ($order[$b['id']] ?? PHP_INT_MAX));

        krsort($days);
        $total = count($days);
        $page = max(1, min($page, (int) max(1, ceil($total / self::DAYS_PER_PAGE))));
        $days = array_slice($days, ($page - 1) * self::DAYS_PER_PAGE, self::DAYS_PER_PAGE, true);

        return [
            'people' => array_values($people),
            'days' => $this->present($days, $people),
            'total_days' => $total,
            'page' => $page,
            'per_page' => self::DAYS_PER_PAGE,
        ];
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
     * @param  array<string, array<string, array<int, list<array{type: string, time: ?string, at: string}>>>>  $days
     * @param  array<string, array<string, mixed>>  $people
     */
    private function present(array $days, array $people): array
    {
        $ids = [];
        foreach ($days as $groups) {
            foreach ($groups as $tasks) {
                $ids += $tasks;
            }
        }
        $tasks = Task::with('staff')->whereKey(array_keys($ids))->get()->keyBy('id')->toBase();

        $out = [];
        foreach ($days as $date => $groups) {
            $list = [];
            foreach (array_keys($people) as $key) { // theo thứ tự tên
                if (! isset($groups[$key])) {
                    continue;
                }
                $entries = [];
                foreach ($groups[$key] as $id => $marks) {
                    if (! $task = $tasks->get($id)) {
                        continue;
                    }
                    usort($marks, fn (array $a, array $b) => $a['at'] <=> $b['at']);
                    $entries[] = [
                        'id' => $id,
                        'code' => $task->code,
                        'title' => $task->title,
                        'customer_name' => $task->customer_name,
                        'address' => $task->address,
                        'date' => $task->date->toDateString(),
                        'time' => $task->timeLabel(),
                        'status' => $task->status,
                        'status_label' => Task::STATUS_LABELS[$task->status],
                        'late' => $task->isLate(),
                        'with' => $task->staff->filter(fn (TaskStaff $s) => (string) $s->user_id !== (string) $key
                            && ($task->status === Task::DONE ? $s->worked : $s->status !== TaskStaff::DECLINED))->pluck('user_name')->values()->all(),
                        'first' => $marks[0]['at'],
                        'marks' => array_map(fn (array $m) => ['type' => $m['type'], 'time' => $m['time']], $marks),
                    ];
                }
                usort($entries, fn (array $a, array $b) => $a['first'] <=> $b['first']);
                $list[] = ['key' => (string) $key, 'name' => $people[$key]['name'], 'avatar_url' => $people[$key]['avatar_url'], 'entries' => $entries];
            }
            $out[] = ['date' => (string) $date, 'groups' => $list];
        }

        return $out;
    }
}
