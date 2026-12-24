<?php

namespace App\Modules\Tasks\Support;

use App\Modules\Core\Support\Notifier;
use App\Modules\Core\Support\NotifyScheduler;
use App\Modules\Core\Support\StaffDirectory;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskStaff;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Thông báo của Giao việc: cho người được giao (việc mới, đổi, hủy, mở lại), cho người giao (nhận, từ chối, trả lại, xong)
 * và nhắc theo giờ. Luôn gửi đích danh, không gửi người vừa thao tác. Quan hệ `staff` cần nạp sẵn.
 */
final class TaskNotices
{
    /** Loại thông báo (khai ở module.php). */
    public const STAFF = 'task.assigned';

    public const ASSIGNER = 'task.response';

    public const REMINDER = 'task.reminder';

    public const UNACCEPTED = 'task.unaccepted';

    /** Nhắc người làm trước giờ hẹn (phút). */
    public const BEFORE = 60;

    /** Giao xong bấy nhiêu phút chưa ai nhận thì báo người giao. */
    public const UNACCEPTED_AFTER = 30;

    /** Việc mới. @param list<int> $userIds */
    public static function assigned(Task $task, array $userIds, ?int $actorId): void
    {
        $names = $task->staff->where('status', '!=', TaskStaff::DECLINED)->pluck('user_name')->implode(', ');
        self::send($userIds, $actorId, self::STAFF, 'Việc mới: '.self::label($task), [
            ...self::details($task), $task->note, 'giao cho '.$names,
        ], $task);
    }

    /** Đổi ngày giờ hoặc nội dung: báo những người đang làm việc này. @param list<int> $userIds @param list<array{label: string, from: ?string, to: ?string}> $changes */
    public static function updated(Task $task, array $userIds, array $changes, bool $rescheduled, ?int $actorId): void
    {
        $lines = array_map(fn (array $c) => $c['label'].': '.($c['to'] ?? 'bỏ trống'), $changes);
        self::send($userIds, $actorId, self::STAFF, ($rescheduled ? 'Đổi lịch: ' : 'Sửa việc: ').self::label($task), $lines, $task);
    }

    /** Không còn được giao việc này. @param list<int> $userIds */
    public static function removed(Task $task, array $userIds, ?int $actorId): void
    {
        self::send($userIds, $actorId, self::STAFF, 'Bạn không còn làm: '.self::label($task), ['Người giao đã chọn người khác.'], $task, route('tasks.index', [], false));
    }

    public static function cancelled(Task $task, ?int $actorId): void
    {
        self::send([...self::active($task), $task->created_by], $actorId, self::STAFF, 'Hủy việc: '.self::label($task), ['lý do: '.$task->cancel_reason], $task);
    }

    public static function reopened(Task $task, ?int $actorId): void
    {
        self::send([...self::active($task), $task->created_by], $actorId, self::STAFF, 'Mở lại việc: '.self::label($task), self::details($task), $task);
    }

    public static function accepted(Task $task, TaskStaff $who): void
    {
        self::send(self::assigners($task), $who->user_id, self::ASSIGNER, $who->user_name.' đã nhận việc: '.self::label($task), self::details($task), $task);
    }

    /** Từ chối hoặc trả lại việc. Không còn ai thì tin nói rõ phải chọn người khác. */
    public static function declined(Task $task, TaskStaff $who): void
    {
        $action = $who->accepted_at ? 'trả lại việc' : 'từ chối';
        $nobody = $task->status === Task::DECLINED;
        self::send(
            self::assigners($task), $who->user_id, self::ASSIGNER,
            ($nobody ? 'Cần chọn người khác: ' : $who->user_name.' '.$action.': ').self::label($task),
            [($nobody ? $who->user_name.' '.$action.', ' : '').'lý do: '.$who->reason, $nobody ? 'không còn ai nhận việc này' : null],
            $task,
        );
    }

    public static function completed(Task $task, ?int $actorId): void
    {
        $names = $task->staff->where('worked', true)->pluck('user_name')->implode(', ');
        self::send(self::assigners($task), $actorId, self::ASSIGNER, 'Đã xong: '.self::label($task), ['người làm: '.$names, $task->result_note], $task);
    }

    /** Việc theo giờ (khai ở module.php `schedules`). */
    public static function run(CarbonInterface $now): void
    {
        $now = CarbonImmutable::instance($now);
        self::remindBefore($now);
        self::remindUnaccepted($now);
    }

    /** Trước giờ hẹn 60 phút: nhắc người đã nhận và người chưa trả lời. */
    private static function remindBefore(CarbonImmutable $now): void
    {
        $today = $now->toDateString();
        $until = $now->addMinutes(self::BEFORE);
        $tasks = Task::with('staff')->whereIn('status', Task::OPEN)->where('date', $today)
            ->whereNotNull('time')
            ->where('time', '>', $now->format('H:i:s'))
            ->where('time', '<=', $until->isSameDay($now) ? $until->format('H:i:s') : '23:59:59')
            ->get();
        foreach ($tasks as $task) {
            $ids = self::active($task);
            if ($ids !== [] && NotifyScheduler::once("task.before:{$task->id}:{$today} {$task->timeLabel()}")) {
                self::send($ids, null, self::REMINDER, 'Sắp đến giờ làm lúc '.$task->timeLabel().': '.self::label($task, false), self::details($task), $task);
            }
        }
    }

    /** Giao quá 30 phút mà chưa ai nhận: báo người giao. Thêm người mới thì tính lại từ lúc thêm. */
    private static function remindUnaccepted(CarbonImmutable $now): void
    {
        $limit = $now->subMinutes(self::UNACCEPTED_AFTER);
        $tasks = Task::with('staff')->where('status', Task::PENDING)
            ->whereDoesntHave('staff', fn ($q) => $q->where('status', TaskStaff::PENDING)->where('assigned_at', '>', $limit->toDateTimeString()))
            ->get();
        foreach ($tasks as $task) {
            $waiting = $task->staff->where('status', TaskStaff::PENDING);
            $last = $waiting->max('assigned_at');
            if ($last && NotifyScheduler::once("task.unaccepted:{$task->id}:{$last->timestamp}")) {
                self::send(
                    self::assigners($task), null, self::UNACCEPTED, 'Chưa ai nhận việc: '.self::label($task),
                    ['đã giao '.self::UNACCEPTED_AFTER.' phút cho '.$waiting->pluck('user_name')->implode(', ')], $task,
                );
            }
        }
    }

    /**
     * @param  array<int|null>  $ids
     * @param  list<?string>  $lines
     */
    private static function send(array $ids, ?int $except, string $type, string $title, array $lines, Task $task, ?string $url = null): void
    {
        $ids = array_diff(array_filter($ids), array_filter([$except]));
        if ($ids === []) {
            return;
        }
        $body = implode(' · ', array_filter($lines));
        // Người giao, người làm nhận tin riêng nên lỗi gửi không được làm hỏng thao tác vừa bấm
        rescue(fn () => Notifier::send(
            $ids, $type, $title, $body === '' ? null : mb_strtoupper(mb_substr($body, 0, 1)).mb_substr($body, 1),
            $url ?? route('tasks.show', $task->id, false), ['task_id' => $task->id],
        ));
    }

    /** Người còn trong việc này (chưa từ chối). @return list<int> */
    private static function active(Task $task): array
    {
        return $task->staff->where('status', '!=', TaskStaff::DECLINED)->pluck('user_id')->filter()->values()->all();
    }

    /** Người giao; tài khoản đó đã xóa thì báo những người quản lý việc của mọi người. @return list<int> */
    private static function assigners(Task $task): array
    {
        return $task->created_by
            ? [$task->created_by]
            : array_values(array_intersect(StaffDirectory::idsCan('tasks.assign'), StaffDirectory::idsCan('tasks.view')));
    }

    /** "Lắp đặt, Nguyễn Văn A (09:30 26/12)". */
    private static function label(Task $task, bool $when = true): string
    {
        return implode(', ', array_filter([$task->title, $task->customer_name])).($when ? ' ('.$task->whenLabel().')' : '');
    }

    /** @return list<?string> */
    private static function details(Task $task): array
    {
        return [self::items($task), $task->address, $task->customer_phone];
    }

    private static function items(Task $task): ?string
    {
        return implode(', ', array_column($task->items ?? [], 'name')) ?: null;
    }
}
