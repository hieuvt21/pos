<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Contracts\WipesData;
use Illuminate\Support\Facades\DB;

/** Xóa thông báo trong chuông và nhật ký gửi; giữ `notification_marks` để tin theo giờ hôm nay không gửi lại. */
class NotificationWipe implements WipesData
{
    public function counts(string $set): array
    {
        return [
            'thông báo' => DB::table('app_notifications')->count(),
            'dòng nhật ký gửi' => DB::table('notification_deliveries')->count(),
        ];
    }

    public function wipe(string $set): array
    {
        DB::table('app_notifications')->delete();
        DB::table('notification_deliveries')->delete();

        return [];
    }
}
