<?php

namespace App\Modules\Sales\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Một dòng hóa đơn. Mọi giá trị là bản chụp lúc bán, sửa sản phẩm/dịch vụ sau không làm lệch hóa đơn cũ. */
#[Fillable([
    'sale_id', 'line_no', 'type', 'item_id', 'customer_package_id', 'item_code', 'item_name', 'options', 'unit_name', 'quantity', 'unit_price', 'list_price', 'gross',
    'discount_type', 'discount_value', 'discount_amount', 'invoice_discount', 'line_total', 'tax_rate', 'tax_amount',
    'cost_price', 'price_list_id', 'staff_id', 'commission_type', 'commission_value', 'commission_amount', 'returned_qty', 'returned_amount',
])]
class SaleLine extends Model
{
    public const PRODUCT = 'product';

    public const SERVICE = 'service';

    public const PACKAGE = 'package';

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'quantity' => 'float',
            'unit_price' => 'float',
            'list_price' => 'float',
            'gross' => 'float',
            'discount_value' => 'float',
            'discount_amount' => 'float',
            'invoice_discount' => 'float',
            'line_total' => 'float',
            'tax_rate' => 'float',
            'tax_amount' => 'float',
            'cost_price' => 'float',
            'commission_value' => 'float',
            'commission_amount' => 'float',
            'returned_qty' => 'float',
            'returned_amount' => 'float',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /** Linh kiện đã trừ kho của dòng sản phẩm ghép. */
    public function components(): HasMany
    {
        return $this->hasMany(SaleLineComponent::class)->orderBy('id');
    }

    /** Dòng sản phẩm ghép (kể cả khi khách không chọn thêm gì). */
    public function isAssembled(): bool
    {
        return $this->options !== null;
    }

    /** Lựa chọn của khách, gộp theo nhóm: "Loại cột: Inox · Phụ kiện: Khung đỡ, Mái che". Null nếu không có. */
    public function optionsText(): ?string
    {
        $groups = [];
        foreach ($this->options ?? [] as $o) {
            $groups[$o['group']][] = $o['name'];
        }

        return $groups ? implode(' · ', array_map(fn (string $g, array $names) => $g.': '.implode(', ', $names), array_keys($groups), $groups)) : null;
    }
}
