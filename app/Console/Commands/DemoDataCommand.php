<?php

namespace App\Console\Commands;

use App\Support\DemoData;
use Illuminate\Console\Command;

/**
 * Tạo dữ liệu mẫu trên máy dev (phần tạo nằm ở App\Support\DemoData, dùng chung với nút Tạo dữ liệu mẫu
 * ở Hệ thống → Dữ liệu). Chỉ chạy một lần (dựa vào tài khoản mẫu); không chạy ở production: trên web dùng nút ở Hệ thống → Dữ liệu.
 */
class DemoDataCommand extends Command
{
    protected $signature = 'pos:demo {--days=60 : Số ngày hóa đơn lùi về trước} {--password= : Mật khẩu cho tài khoản mẫu (mặc định lấy DEMO_PASSWORD trong .env)} {--no-attendance : Không tạo chấm công mẫu}';

    protected $description = 'Tạo dữ liệu mẫu để chạy thử (chỉ dùng trên máy dev)';

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('Không chạy lệnh này trên máy thật (APP_ENV=production). Trên web dùng Hệ thống → Dữ liệu → Dữ liệu mẫu.');

            return self::FAILURE;
        }
        if (DemoData::exists()) {
            $this->warn('Đã có dữ liệu mẫu (tài khoản demo.*). Bỏ qua.');

            return self::SUCCESS;
        }
        $password = (string) ($this->option('password') ?: env('DEMO_PASSWORD', ''));
        if (strlen($password) < 6) {
            $this->error('Cần mật khẩu cho tài khoản mẫu: đặt DEMO_PASSWORD trong .env (tối thiểu 6 ký tự) hoặc dùng --password=...');

            return self::FAILURE;
        }

        $this->info('Đang tạo dữ liệu mẫu...');
        $done = DemoData::create($password, (int) $this->option('days'), ! $this->option('no-attendance'));

        $this->newLine();
        $this->info("Xong: {$done['sales']} hóa đơn, bỏ qua {$done['skipped']} (hết hàng hoặc giờ ở tương lai), {$done['attendance']} lượt chấm công.");
        $this->line('Tài khoản mẫu (mật khẩu chung là DEMO_PASSWORD): '.implode(', ', array_map(
            fn (string $username, array $a) => "{$username} ({$a[3]})",
            array_keys(DemoData::ACCOUNTS),
            DemoData::ACCOUNTS,
        )).'.');

        return self::SUCCESS;
    }
}
