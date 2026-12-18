<?php

namespace App\Modules\Appointments\Support;

use App\Modules\Appointments\Models\Appointment;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Cache;

/**
 * Số lịch hẹn hôm nay (không tính lịch đã hủy) cho nút "Lịch hẹn" trên thanh trên.
 * Cache ngắn theo ngày (sang ngày mới tự dùng khóa mới), xóa mỗi khi có lịch thay đổi.
 */
final class AppointmentCounter
{
    private const TTL = 300;

    public static function today(?Authenticatable $user = null): int
    {
        return Cache::remember(self::key(), self::TTL, fn () => Appointment::query()
            ->where('date', now()->toDateString())
            ->where('status', '!=', Appointment::CANCELLED)
            ->count());
    }

    /** Lịch từ hôm nay còn chờ khách đến (hỏi lại trước khi tắt Lịch hẹn). @return array<string, int> */
    public static function inUse(): array
    {
        return ['lịch hẹn sắp tới' => Appointment::query()
            ->where('date', '>=', now()->toDateString())
            ->where('status', Appointment::BOOKED)
            ->count()];
    }

    /** Gọi sau mỗi thay đổi lịch (đặt, sửa, đổi trạng thái). */
    public static function forget(): void
    {
        Cache::forget(self::key());
    }

    private static function key(): string
    {
        return 'appointments.today.'.now()->toDateString();
    }
}
