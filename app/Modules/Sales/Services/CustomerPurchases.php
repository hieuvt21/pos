<?php

namespace App\Modules\Sales\Services;

use App\Modules\Core\Support\PaymentMethods;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Models\SaleLine;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Hóa đơn cho chính khách xem (module Portal). Chỉ trả những gì khách được biết: không ghi chú, hoa hồng, nhân viên, giá vốn.
 * Luôn truyền id của khách đang đăng nhập; hóa đơn của khách khác coi như không có.
 */
class CustomerPurchases
{
    public const STATUS_LABELS = [
        Sale::COMPLETED => 'Hoàn tất',
        Sale::PARTIAL_RETURN => 'Trả một phần',
        Sale::RETURNED => 'Đã trả hàng',
    ];

    public function forCustomer(int $customerId, int $perPage = 15): LengthAwarePaginator
    {
        return Sale::where('customer_id', $customerId)
            ->with('lines:id,sale_id,line_no,item_name,quantity')
            ->orderByDesc('sold_at')->orderByDesc('id')
            ->paginate($perPage)
            ->through(fn (Sale $s) => $this->brief($s) + [
                'items' => $s->lines->map(fn (SaleLine $l) => $l->item_name.($l->quantity != 1.0 ? ' ×'.rtrim(rtrim(number_format($l->quantity, 3, ',', '.'), '0'), ',') : ''))->implode(', '),
            ]);
    }

    /** @return array<string, mixed>|null null khi không phải hóa đơn của khách này */
    public function detail(int $customerId, int $saleId): ?array
    {
        $s = Sale::where('customer_id', $customerId)->with(['lines', 'payments'])->find($saleId);
        if (! $s) {
            return null;
        }

        return $this->brief($s) + [
            'subtotal' => $s->subtotal,
            'tier_name' => $s->tier_name,
            'tier_percent' => $s->tier_percent,
            'tier_discount' => $s->tier_discount,
            'discount_amount' => $s->discount_amount,
            'tax_total' => $s->tax_total,
            'rounding_amount' => $s->rounding_amount,
            'paid' => max(0, $s->paid_total - $s->change_amount),
            'lines' => $s->lines->map(fn (SaleLine $l) => [
                'name' => $l->item_name,
                'options' => $l->optionsText(),
                'unit' => $l->unit_name,
                'quantity' => $l->quantity,
                'unit_price' => $l->unit_price,
                'discount_amount' => $l->discount_amount,
                'line_total' => $l->line_total,
                'returned_qty' => $l->returned_qty,
            ])->values()->all(),
            'payments' => $s->payments->map(fn ($p) => ['label' => PaymentMethods::label($p->method), 'amount' => (float) $p->amount])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function brief(Sale $s): array
    {
        return [
            'id' => $s->id,
            'code' => $s->code,
            'sold_at' => $s->sold_at?->format('H:i d/m/Y'),
            'status' => $s->status,
            'status_label' => self::STATUS_LABELS[$s->status] ?? $s->status,
            'total' => $s->total,
            'debt_amount' => $s->debt_amount, // phần ghi nợ lúc mua, số còn nợ hiện tại xem ở Công nợ
            'returned_total' => $s->returned_total,
        ];
    }
}
