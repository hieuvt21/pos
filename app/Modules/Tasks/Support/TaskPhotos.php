<?php

namespace App\Modules\Tasks\Support;

use App\Models\User;
use App\Modules\Core\Contracts\CleansUploads;
use App\Modules\Tasks\Models\Task;
use App\Modules\Tasks\Models\TaskEvent;
use App\Modules\Tasks\Models\TaskPhoto;
use Illuminate\Support\Facades\DB;

/**
 * Dọn ảnh công việc cũ (Hệ thống → Dữ liệu → Ảnh công việc, quyết định #150). Chỉ ảnh của việc đã xong hoặc đã hủy,
 * tính tuổi theo ngày xong / hủy; việc đang mở (kể cả mở lại) giữ nguyên ảnh. Mỗi việc bị xóa ảnh có một dòng lịch sử.
 */
class TaskPhotos implements CleansUploads
{
    public function paths(): array
    {
        return DB::table('task_photos')->pluck('path')->all();
    }

    public function removable(): array
    {
        return DB::table('task_photos')->join('tasks', 'tasks.id', '=', 'task_photos.task_id')
            ->whereIn('tasks.status', [Task::DONE, Task::CANCELLED])
            ->get(['task_photos.path', 'tasks.status', 'tasks.completed_at', 'tasks.cancelled_at'])
            ->mapWithKeys(fn (object $r) => [$r->path => substr((string) ($r->status === Task::DONE ? $r->completed_at : $r->cancelled_at), 0, 10)])
            ->filter()->all();
    }

    public function remove(string $before, User $user): array
    {
        $limit = $before.' 00:00:00';
        // Khóa việc trước: người khác đang bấm Mở lại thì hoặc họ xong trước (việc không còn trong danh sách), hoặc đợi xóa xong
        $ids = Task::query()->whereHas('photos')
            ->where(fn ($q) => $q
                ->where(fn ($w) => $w->where('status', Task::DONE)->where('completed_at', '<', $limit))
                ->orWhere(fn ($w) => $w->where('status', Task::CANCELLED)->where('cancelled_at', '<', $limit)))
            ->lockForUpdate()->pluck('id');

        $paths = [];
        foreach ($ids->chunk(500) as $chunk) {
            $photos = TaskPhoto::whereIn('task_id', $chunk)->get(['id', 'task_id', 'path']);
            TaskEvent::insert($photos->countBy('task_id')->map(fn (int $count, int $taskId) => [
                'task_id' => $taskId,
                'user_id' => $user->id,
                'user_name' => $user->name,
                'type' => TaskEvent::PHOTOS_DELETED,
                'changes' => json_encode([['label' => 'Ảnh', 'from' => "{$count} ảnh", 'to' => null]], JSON_UNESCAPED_UNICODE),
                'created_at' => now()->toDateTimeString(),
            ])->values()->all());
            TaskPhoto::whereKey($photos->modelKeys())->delete();
            array_push($paths, ...$photos->pluck('path')->all());
        }

        return $paths;
    }
}
