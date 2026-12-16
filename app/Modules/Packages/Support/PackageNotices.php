<?php

namespace App\Modules\Packages\Support;

use App\Modules\Core\Support\Money;
use App\Modules\Core\Support\Notifier;
use App\Modules\Core\Support\NotifyChannels;
use App\Modules\Core\Support\NotifyScheduler;
use App\Modules\Core\Support\StaffDirectory;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Packages\Models\CustomerPackage;
use App\Modules\Packages\Models\CustomerPackageItem;
use Carbon\CarbonInterface;

/** Thông báo của Gói của khách: mua gói, dùng buổi, hủy gói (loại khai ở module.php). */
final class PackageNotices
{
    private const KINDS = ['combo' => 'Combo', 'course' => 'Liệu trình'];

    public static function sold(CustomerPackage $p, int $actorId): void
    {
        $kind = self::KINDS[$p->type] ?? 'Gói';
        $seller = StaffDirectory::names([$p->sold_by])[$p->sold_by] ?? null;
        $body = [Money::format((float) $p->price)];
        if ((float) $p->debt_amount > 0) {
            $body[] = 'còn nợ '.Money::format((float) $p->debt_amount);
        }
        if ($p->expires_at) {
            $body[] = 'hạn '.$p->expires_at->format('d/m/Y');
        }
        if ($p->sale_id) {
            $body[] = 'qua hóa đơn';
        }
        if ($seller) {
            $body[] = $seller;
        }

        Notifier::event(
            'package.sold',
            self::customer($p).' mua '.mb_strtolower($kind).' '.$p->name,
            implode(' · ', $body),
            self::url($p),
            ['package_id' => $p->id],
            [],
            $actorId,
        );
    }

    public static function used(CustomerPackage $p, CustomerPackageItem $item, int $quantity, int $staffId, ?int $actorId): void
    {
        $staff = StaffDirectory::names([$staffId])[$staffId] ?? null;
        $left = $item->total_qty === null ? 'không giới hạn' : 'còn '.max(0, $item->total_qty - $item->used_qty).'/'.$item->total_qty;

        Notifier::event(
            'package.used',
            self::customer($p).' dùng '.($quantity > 1 ? "{$quantity} buổi " : '').$item->service_name,
            $p->name.' · '.$left.($staff ? ' · '.$staff : ''),
            self::url($p),
            ['package_id' => $p->id],
            [],
            $actorId,
        );
    }

    public static function cancelled(CustomerPackage $p, int $actorId): void
    {
        $actor = StaffDirectory::names([$actorId])[$actorId] ?? null;
        $refund = (float) $p->refund_amount > 0 ? 'hoàn '.Money::format((float) $p->refund_amount) : 'không hoàn tiền';

        Notifier::event(
            'package.cancelled',
            'Hủy gói '.$p->name.' của '.self::customer($p),
            $refund.' · lý do: '.$p->cancel_reason.($actor ? ' · '.$actor : ''),
            self::url($p),
            ['package_id' => $p->id],
            [],
            $actorId,
        );
    }

    /**
     * Việc theo giờ (khai ở module.php `schedules`): mỗi ngày một tin liệt kê gói còn buổi sắp hết hạn
     * (chưa hủy, chưa dùng hết, hết hạn trong N ngày tới).
     */
    public static function run(CarbonInterface $now): void
    {
        $options = NotifyChannels::options();
        $days = max(1, (int) $options['package_expiring_days']);
        if (! NotifyScheduler::due((string) $options['package_expiring_time'], $now) || ! NotifyScheduler::once('package.expiring:'.$now->toDateString())) {
            return;
        }

        $rows = CustomerPackage::query()
            ->whereNull('cancelled_at')->whereNull('completed_at')
            ->whereNotNull('expires_at')
            ->where('expires_at', '>=', $now)
            ->where('expires_at', '<=', $now->copy()->addDays($days)->endOfDay())
            ->orderBy('expires_at')
            ->get();
        if ($rows->isEmpty()) {
            return;
        }

        $names = app(CustomerService::class)->briefs($rows->pluck('customer_id')->all());
        $lines = $rows->map(fn (CustomerPackage $p) => ($names[$p->customer_id]['name'] ?? 'Khách').' – '.$p->name.' (hết '.$p->expires_at->format('d/m').')');

        Notifier::event(
            'package.expiring',
            $rows->count().' gói sắp hết hạn trong '.$days.' ngày',
            $lines->implode("\n"),
            route('customer_packages.index', [], false),
        );
    }

    private static function customer(CustomerPackage $p): string
    {
        return app(CustomerService::class)->briefs([$p->customer_id])[$p->customer_id]['name'] ?? 'Khách';
    }

    private static function url(CustomerPackage $p): string
    {
        return route('customer_packages.index', ['customer' => $p->customer_id], false);
    }
}
