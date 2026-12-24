<?php

namespace App\Modules\Tasks\Support;

use App\Modules\Core\Contracts\WipesData;
use Illuminate\Support\Facades\DB;

/**
 * Xóa công việc và ảnh chụp. Xóa riêng Khách hàng / Bán hàng thì việc được giữ lại (nhật ký của nhân viên):
 * khóa ngoại tự gỡ liên kết, tên khách và mã hóa đơn đã chụp sẵn trong việc.
 */
class TaskWipe implements WipesData
{
    public function counts(string $set): array
    {
        return ['công việc' => DB::table('tasks')->count(), 'ảnh' => DB::table('task_photos')->count()];
    }

    public function wipe(string $set): array
    {
        $photos = DB::table('task_photos')->pluck('path')->all();
        foreach (['task_photos', 'task_events', 'task_staff', 'tasks'] as $table) {
            DB::table($table)->delete();
        }

        return $photos;
    }
}
