<?php

namespace App\Modules\Sales\Services;

use App\Modules\Core\Support\PaymentMethods;
use App\Modules\Packages\Contracts\SellsPackages;
use App\Modules\Packages\Services\PackageService;
use App\Modules\Sales\Models\SaleLine;
use Illuminate\Validation\ValidationException;

/**
 * Bán gói ở trang Gói của khách: lập hóa đơn một dòng gói qua `SaleService::checkout` nên mã HD, công nợ, chi tiêu, làm tròn
 * và thông báo giống hệt bán ở POS. Không tự áp giảm hạng thành viên (hộp Bán gói không có phần này).
 */
final class PackageCheckout implements SellsPackages
{
    /** Khóa lỗi của SaleService => ô tương ứng trên hộp Bán gói. */
    private const FIELDS = [
        'lines.0.id' => 'service_package_id',
        'lines.0.discount_value' => 'discount_value',
        'lines.0.staff_id' => 'sold_by',
        'payments.0.method' => 'payment_method',
        'payments' => 'paid_amount',
    ];

    public function __construct(
        private readonly SaleService $sales,
        private readonly PackageService $packages,
    ) {}

    public function sell(array $data, int $actorId): array
    {
        $cart = [
            'customer_id' => (int) ($data['customer_id'] ?? 0),
            'sold_by' => (int) ($data['sold_by'] ?? 0),
            'apply_tier' => false,
            'lines' => [[
                'type' => SaleLine::PACKAGE, 'id' => (int) ($data['service_package_id'] ?? 0), 'qty' => 1,
                'discount_type' => $data['discount_type'] ?? 'amount', 'discount_value' => $data['discount_value'] ?? 0,
            ]],
        ];

        try {
            $total = $this->sales->quote($cart)['totals']['total'];
            $paid = ($data['paid_amount'] ?? null) === null || $data['paid_amount'] === '' ? $total : (float) $data['paid_amount'];
            if ($paid < 0 || $paid > $total) {
                throw ValidationException::withMessages(['paid_amount' => 'Số đã thu không được âm và không được lớn hơn giá bán.']);
            }
            $method = $data['payment_method'] ?? null;
            if ($paid > 0 && ! in_array($method, PaymentMethods::keys(), true)) {
                throw ValidationException::withMessages(['payment_method' => 'Vui lòng chọn phương thức thanh toán.']);
            }

            $sale = $this->sales->checkout($cart + [
                'payments' => $paid > 0 ? [['method' => $method, 'amount' => $paid]] : [],
                'note' => $data['note'] ?? null,
                'idempotency_key' => $data['idempotency_key'] ?? null,
            ], $actorId, ['allow_discount' => true, 'allow_debt' => true]);
        } catch (ValidationException $e) {
            $errors = [];
            foreach ($e->errors() as $key => $messages) {
                $errors[self::FIELDS[$key] ?? $key] = $messages;
            }
            throw ValidationException::withMessages($errors);
        }

        $line = $sale->lines->firstWhere('type', SaleLine::PACKAGE);

        return [
            'package_name' => (string) $line?->item_name,
            'package_code' => (string) ($this->packages->codes([(int) $line?->customer_package_id])[(int) $line?->customer_package_id] ?? ''),
            'sale_id' => $sale->id,
            'sale_code' => $sale->code,
        ];
    }
}
