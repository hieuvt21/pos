<?php

namespace App\Modules\Portal\Support;

use App\Modules\Portal\Models\BookingRequest;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Cache;

/** Số yêu cầu đang chờ duyệt cho mục menu "Yêu cầu đặt lịch"; xóa bộ nhớ mỗi khi có yêu cầu mới hoặc vừa xử lý. */
final class BookingRequestCounter
{
    private const KEY = 'booking_requests.pending';

    public static function pending(?Authenticatable $user = null): int
    {
        return Cache::remember(self::KEY, 300, fn () => BookingRequest::where('status', BookingRequest::PENDING)->count());
    }

    /** Hỏi lại trước khi tắt Lịch hẹn. @return array<string, int> */
    public static function inUse(): array
    {
        return ['yêu cầu đặt lịch chờ duyệt' => BookingRequest::where('status', BookingRequest::PENDING)->count()];
    }

    public static function forget(): void
    {
        Cache::forget(self::KEY);
    }
}
