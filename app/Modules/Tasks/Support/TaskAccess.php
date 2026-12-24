<?php

namespace App\Modules\Tasks\Support;

use App\Models\User;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskStaff;
use Illuminate\Database\Eloquent\Builder;

/**
 * Ai thấy và làm được gì với một việc (quyết định #146):
 * - `tasks.view`: thấy việc của mọi người; `tasks.assign`: thấy việc mình giao; `tasks.work`: thấy việc được giao cho mình.
 * - Sửa, hủy, mở lại: có `tasks.assign` và là người giao (hoặc có thêm `tasks.view`).
 */
final class TaskAccess
{
    /** Chỉ giữ các việc người này được thấy. Truy vấn phải có bảng `tasks`. @template T of Builder @param T $query @return T */
    public static function scope(Builder $query, User $user): Builder
    {
        if ($user->can('tasks.view')) {
            return $query;
        }

        return $query->where(function (Builder $w) use ($user) {
            $w->whereRaw('1 = 0');
            if ($user->can('tasks.assign')) {
                $w->orWhere('tasks.created_by', $user->id);
            }
            if ($user->can('tasks.work')) {
                $w->orWhereIn('tasks.id', TaskStaff::query()->select('task_id')->where('user_id', $user->id));
            }
        });
    }

    /** Quan hệ `staff` cần nạp sẵn. */
    public static function sees(User $user, Task $task): bool
    {
        return $user->can('tasks.view')
            || ($task->created_by === $user->id && $user->can('tasks.assign'))
            || ($task->staffRow($user->id) !== null && $user->can('tasks.work'));
    }

    public static function manages(User $user, Task $task): bool
    {
        return $user->can('tasks.assign') && ($task->created_by === $user->id || $user->can('tasks.view'));
    }

    /** Dòng của người này nếu họ được giao và có quyền làm việc. Quan hệ `staff` cần nạp sẵn. */
    public static function workerRow(User $user, Task $task): ?TaskStaff
    {
        return $user->can('tasks.work') ? $task->staffRow($user->id) : null;
    }
}
