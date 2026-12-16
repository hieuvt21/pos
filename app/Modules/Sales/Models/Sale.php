<?php

namespace App\Modules\Sales\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Hóa đơn bán hàng. Không có quan hệ tới Customer (module Khách hàng): chỉ giữ `customer_id` và bản chụp tên.
 */
#[Fillable([
    'code', 'idempotency_key', 'customer_id', 'customer_name', 'customer_phone',
    'gross_total', 'line_discount_total', 'subtotal', 'tier_name', 'tier_percent', 'tier_discount',
    'discount_type', 'discount_value', 'discount_amount', 'tax_total', 'rounding_amount', 'total',
    'paid_total', 'change_amount', 'debt_amount', 'returned_total', 'status', 'note',
    'sold_by', 'created_by', 'sold_at',
])]
class Sale extends Model
{
    public const COMPLETED = 'completed';

    public const PARTIAL_RETURN = 'partial_return';

    public const RETURNED = 'returned';

    protected function casts(): array
    {
        return [
            'gross_total' => 'float',
            'line_discount_total' => 'float',
            'subtotal' => 'float',
            'tier_percent' => 'float',
            'tier_discount' => 'float',
            'discount_value' => 'float',
            'discount_amount' => 'float',
            'tax_total' => 'float',
            'rounding_amount' => 'float',
            'total' => 'float',
            'paid_total' => 'float',
            'change_amount' => 'float',
            'debt_amount' => 'float',
            'returned_total' => 'float',
            'sold_at' => 'datetime',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SaleLine::class)->orderBy('line_no');
    }

    public function returns(): HasMany
    {
        return $this->hasMany(SaleReturn::class)->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class)->orderBy('id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sold_by');
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
