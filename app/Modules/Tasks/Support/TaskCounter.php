<?php

namespace App\Modules\Tasks\Support;

use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskStaff;
use Illuminate\Contracts\Auth\Authenticatable;

final class TaskCounter
{
    /** Số việc đang chờ người này bấm Nhận việc (huy hiệu ở menu). Không cache: đếm theo chỉ mục, luôn đúng ngay sau khi bấm. */
    public static function waiting(?Authenticatable $user = null): int
    {
        if (! $user || ! $user->can('tasks.work')) {
            return 0;
        }

        return TaskStaff::query()
            ->where('user_id', $user->getAuthIdentifier())->where('status', TaskStaff::PENDING)
            ->whereHas('task', fn ($q) => $q->whereIn('status', Task::OPEN))
            ->count();
    }

    /** Việc chưa xong (hỏi lại trước khi tắt Giao việc). @return array<string, int> */
    public static function inUse(): array
    {
        return ['công việc chưa xong' => Task::whereIn('status', Task::OPEN)->count()];
    }
}
