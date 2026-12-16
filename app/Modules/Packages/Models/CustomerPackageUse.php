<?php

namespace App\Modules\Packages\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sổ dùng buổi: chỉ thêm. */
#[Fillable(['customer_package_id', 'customer_package_item_id', 'type', 'quantity', 'staff_id', 'recorded_by', 'used_at', 'commission', 'reverses_id', 'note', 'idempotency_key'])]
class CustomerPackageUse extends Model
{
    public const UPDATED_AT = null;

    public const TYPE_USE = 'use';

    public const TYPE_REVERSE = 'reverse';

    public const TYPE_WARRANTY = 'warranty'; // lượt bảo hành: không trừ buổi, không hoa hồng

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'commission' => 'float', 'used_at' => 'datetime', 'reverses_id' => 'integer'];
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(CustomerPackage::class, 'customer_package_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(CustomerPackageItem::class, 'customer_package_item_id');
    }
}
