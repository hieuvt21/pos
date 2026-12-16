<?php

namespace App\Modules\Sales\Support;

use App\Modules\Core\Support\Money;
use App\Modules\Core\Support\Notifier;
use App\Modules\Core\Support\NotifyChannels;
use App\Modules\Core\Support\StaffDirectory;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleReturn;

/** Thông báo của Bán hàng: đơn hàng mới, bán ghi nợ, trả hàng (loại khai ở module.php). */
final class SaleNotices
{
    /** Gọi khi vừa lập hóa đơn (trong transaction; tin gửi sau khi trả trang). */
    public static function created(Sale $sale, int $actorId, ?float $debtBalance = null): void
    {
        $seller = StaffDirectory::names([$sale->sold_by])[$sale->sold_by] ?? null;
        $customer = $sale->customer_name ?: 'Khách lẻ';
        $url = route('sales.show', $sale->id, false);
        $total = (float) $sale->total;

        if ($total >= (float) NotifyChannels::options()['sale_min_total']) {
            Notifier::event(
                'sale.created',
                "Đơn mới {$sale->code}: ".Money::format($total),
                $customer.($seller ? ' · '.$seller : '').' · '.$sale->sold_at?->format('H:i d/m'),
                $url,
                ['sale_id' => $sale->id],
                [],
                $actorId,
            );
        }

        if ((float) $sale->debt_amount > 0) {
            Notifier::event(
                'sale.debt',
                "{$customer} nợ ".Money::format((float) $sale->debt_amount),
                "Hóa đơn {$sale->code} · tổng ".Money::format($total).' · đã trả '.Money::format((float) $sale->paid_total)
                    .($debtBalance !== null ? ' · tổng nợ hiện tại '.Money::format($debtBalance) : ''),
                $url,
                ['sale_id' => $sale->id],
                [],
                $actorId,
            );
        }
    }

    public static function returned(SaleReturn $return, Sale $sale, int $actorId): void
    {
        $customer = $sale->customer_name ?: 'Khách lẻ';
        $parts = ['Trả '.Money::format((float) $return->refund_total)];
        if ((float) $return->cash_refund > 0) {
            $parts[] = 'hoàn tiền '.Money::format((float) $return->cash_refund);
        }
        if ((float) $return->debt_offset > 0) {
            $parts[] = 'trừ nợ '.Money::format((float) $return->debt_offset);
        }
        $actor = StaffDirectory::names([$actorId])[$actorId] ?? null;

        Notifier::event(
            'sale.return',
            "Trả hàng {$return->code} của {$sale->code}",
            $customer.' · '.implode(', ', $parts).($actor ? ' · '.$actor : ''),
            route('sales.show', $sale->id, false),
            ['sale_id' => $sale->id, 'return_id' => $return->id],
            [],
            $actorId,
        );
    }
}
