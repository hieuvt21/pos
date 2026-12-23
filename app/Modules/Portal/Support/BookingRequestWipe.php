<?php

namespace App\Modules\Portal\Support;

use App\Modules\Core\Contracts\WipesData;
use Illuminate\Support\Facades\DB;

/** Yêu cầu đặt lịch: xóa kèm khi xóa Khách hàng hoặc Lịch hẹn. */
class BookingRequestWipe implements WipesData
{
    public function counts(string $set): array
    {
        return ['yêu cầu đặt lịch' => DB::table('booking_requests')->count()];
    }

    public function wipe(string $set): array
    {
        DB::table('booking_request_items')->delete();
        DB::table('booking_requests')->delete();
        BookingRequestCounter::forget();

        return [];
    }
}
