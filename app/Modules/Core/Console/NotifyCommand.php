<?php

namespace App\Modules\Core\Console;

use App\Modules\Core\Support\NotifyScheduler;
use Illuminate\Console\Command;

/**
 * Chạy việc theo giờ của thông báo (nhắc lịch hẹn, gói sắp hết hạn, tổng kết cuối ngày).
 * Đặt ở Cron Jobs của cPanel mỗi 5 phút: php /home/<user>/<thư mục>/artisan pos:notify
 */
class NotifyCommand extends Command
{
    protected $signature = 'pos:notify';

    protected $description = 'Gửi thông báo theo giờ (nhắc lịch hẹn, gói sắp hết hạn, tổng kết cuối ngày)';

    public function handle(): int
    {
        $count = NotifyScheduler::run();
        $this->info("Đã chạy {$count} việc.");

        return self::SUCCESS;
    }
}
