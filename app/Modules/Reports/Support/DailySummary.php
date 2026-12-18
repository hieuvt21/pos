<?php

namespace App\Modules\Reports\Support;

use App\Modules\Appointments\Services\AppointmentService;
use App\Modules\Core\Support\Features;
use App\Modules\Core\Support\Money;
use App\Modules\Core\Support\Notifier;
use App\Modules\Core\Support\NotifyChannels;
use App\Modules\Core\Support\NotifyScheduler;
use App\Modules\Packages\Services\PackageReport;
use App\Modules\Sales\Services\SalesReport;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Tổng kết cuối ngày (việc theo giờ, khai ở module.php `schedules`): doanh thu bán hàng trừ trả hàng,
 * số đơn, gói bán trong ngày, công nợ phát sinh và số lịch hẹn ngày mai (bỏ phần của tính năng đang tắt). Mỗi ngày một tin.
 */
final class DailySummary
{
    public static function run(CarbonInterface $now): void
    {
        $now = CarbonImmutable::instance($now);
        if (! NotifyScheduler::due((string) NotifyChannels::options()['daily_summary'], $now) || ! NotifyScheduler::once('daily.summary:'.$now->toDateString())) {
            return;
        }

        [$title, $body] = self::build($now);
        Notifier::event('daily.summary', $title, $body, route('dashboard', [], false));
    }

    /** @return array{0: string, 1: string} tiêu đề, nội dung */
    public static function build(CarbonImmutable $now): array
    {
        $from = $now->startOfDay();
        $to = $now->endOfDay();

        $sales = app(SalesReport::class)->totals($from, $to);
        $returns = app(SalesReport::class)->returnTotals($from, $to);
        $packages = app(PackageReport::class)->totals($from, $to);
        $revenue = $sales['total'] - $returns['amount'] + $packages['total'] - $packages['refunds'];

        $lines = [$sales['count'].' đơn: '.Money::format($sales['total'])];
        if ($returns['count'] > 0) {
            $lines[] = 'Trả hàng: '.Money::format($returns['amount']).' ('.$returns['count'].' phiếu)';
        }
        if ($packages['count'] > 0 && Features::on('packages')) {
            $lines[] = 'Gói bán riêng: '.$packages['count'].' gói, '.Money::format($packages['total']);
        }
        $debt = $sales['debt'] + $packages['debt'];
        if ($debt > 0) {
            $lines[] = 'Ghi nợ: '.Money::format($debt);
        }
        if (Features::on('appointments')) {
            $tomorrow = collect(app(AppointmentService::class)->forDate($now->addDay()))
                ->filter(fn (array $a) => ($a['status'] ?? '') !== 'cancelled')->count();
            $lines[] = 'Ngày mai: '.($tomorrow > 0 ? $tomorrow.' lịch hẹn' : 'chưa có lịch hẹn');
        }

        return ['Tổng kết '.$now->format('d/m').': '.Money::format($revenue), implode("\n", $lines)];
    }
}
