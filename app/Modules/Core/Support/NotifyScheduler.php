<?php

namespace App\Modules\Core\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Chạy việc theo giờ của các module (nhắc lịch hẹn, gói sắp hết hạn, tổng kết cuối ngày...) mà không cần cron:
 * - "cron giả": sau mỗi trang có người mở, tối đa 5 phút / lần (middleware `RunNotifySchedule`);
 * - hoặc gọi theo lịch thật: `php artisan pos:notify` / đường dẫn `/cron/notify/{khóa}` (Cron Jobs của cPanel, cron-job.org).
 * Mỗi tin đánh dấu bằng `once($key)` nên chạy nhiều lần không gửi trùng.
 */
final class NotifyScheduler
{
    /** Khoảng cách tối thiểu giữa hai lần chạy của "cron giả" (giây). */
    public const INTERVAL = 300;

    /** Bật "cron giả" (tắt trong test để không gửi lung tung). */
    public static ?bool $auto = null;

    /** Gọi sau mỗi lần trả trang: đủ 5 phút từ lần trước thì chạy (sau khi trả trang). */
    public static function maybeRun(): void
    {
        if (! (self::$auto ?? ! app()->runningUnitTests())) {
            return;
        }
        try {
            if (Cache::add('notify:tick', 1, self::INTERVAL)) {
                defer(fn () => self::run());
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Chạy mọi việc theo giờ. Lỗi của một việc không chặn việc khác.
     *
     * @return int số việc đã chạy không lỗi
     */
    public static function run(?CarbonInterface $now = null): int
    {
        $now = CarbonImmutable::instance($now ?? now());
        $ok = 0;
        foreach (app(ModuleRegistry::class)->schedules() as $task) {
            try {
                if (is_callable($task)) {
                    $task($now);
                    $ok++;
                }
            } catch (Throwable $e) {
                report($e);
            }
        }
        if (random_int(1, 20) === 1) {
            DB::table('notification_marks')->where('created_at', '<', now()->subDays(60))->delete();
        }
        Cache::put('notify:last_run', $now->toIso8601String(), now()->addDays(7));

        return $ok;
    }

    /** Đánh dấu một tin theo giờ; trả về true nếu đây là lần đầu (được phép gửi). */
    public static function once(string $key): bool
    {
        return DB::table('notification_marks')->insertOrIgnore(['key' => mb_substr($key, 0, 120), 'created_at' => now()]) === 1;
    }

    /** Đã tới giờ "HH:MM" của ngày `$now` chưa (giờ sai thì coi như chưa). */
    public static function due(string $time, CarbonInterface $now): bool
    {
        if (! preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $m)) {
            return false;
        }

        return $now->greaterThanOrEqualTo($now->copy()->setTime((int) $m[1], (int) $m[2]));
    }

    /** Lần chạy gần nhất (hiện ở trang cài đặt). */
    public static function lastRun(): ?string
    {
        return Cache::get('notify:last_run');
    }
}
