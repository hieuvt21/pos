<?php

namespace App\Modules\Packages\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Gói khách đã mua. Không có quan hệ tới Customer (module Khách hàng): chỉ giữ `customer_id`.
 */
#[Fillable([
    'code', 'customer_id', 'service_package_id', 'type', 'name', 'list_price', 'discount_amount', 'price', 'paid_amount', 'debt_amount',
    'payment_method', 'validity_days', 'validity_months', 'warranty_days', 'warranty_months', 'purchased_at', 'expires_at', 'completed_at', 'warranty_until',
    'cancelled_at', 'refund_amount', 'refund_method', 'cancel_reason', 'cancelled_by',
    'sale_commission_type', 'sale_commission_value', 'sale_commission', 'sold_by', 'created_by', 'note', 'idempotency_key', 'sale_id',
])]
class CustomerPackage extends Model
{
    public const ACTIVE = 'active';        // đang dùng được

    public const WARRANTY = 'warranty';    // đã dùng hết, còn trong thời gian bảo hành

    public const CLOSED = 'closed';        // đã dùng hết (hết bảo hành hoặc không bảo hành)

    public const EXPIRED = 'expired';      // quá hạn sử dụng khi chưa dùng hết

    public const CANCELLED = 'cancelled'; // đã hủy / hoàn tiền

    public const STATUS_LABELS = [
        self::CANCELLED => 'Đã hủy',
        self::ACTIVE => 'Đang dùng',
        self::WARRANTY => 'Bảo hành',
        self::CLOSED => 'Đã dùng hết',
        self::EXPIRED => 'Hết hạn',
    ];

    protected function casts(): array
    {
        return [
            'list_price' => 'float',
            'discount_amount' => 'float',
            'price' => 'float',
            'paid_amount' => 'float',
            'debt_amount' => 'float',
            'validity_days' => 'integer',
            'validity_months' => 'integer',
            'warranty_days' => 'integer',
            'warranty_months' => 'integer',
            'purchased_at' => 'datetime',
            'expires_at' => 'datetime',
            'completed_at' => 'datetime',
            'warranty_until' => 'datetime',
            'cancelled_at' => 'datetime',
            'refund_amount' => 'float',
            'sale_commission_value' => 'float',
            'sale_commission' => 'float',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(CustomerPackageItem::class)->orderBy('id');
    }

    public function uses(): HasMany
    {
        return $this->hasMany(CustomerPackageUse::class)->orderBy('id');
    }

    /**
     * Trạng thái tính khi đọc từ các mốc thời gian (không cần cron):
     * đã dùng hết thì là bảo hành hoặc đã dùng hết; chưa dùng hết mà quá hạn thì hết hạn; còn lại là đang dùng.
     */
    public function status(?CarbonInterface $now = null): string
    {
        $now ??= now();

        if ($this->cancelled_at) {
            return self::CANCELLED;
        }

        if ($this->completed_at) {
            return $this->warranty_until && $now->lte($this->warranty_until) ? self::WARRANTY : self::CLOSED;
        }

        return $this->expires_at && $now->gt($this->expires_at) ? self::EXPIRED : self::ACTIVE;
    }
}
