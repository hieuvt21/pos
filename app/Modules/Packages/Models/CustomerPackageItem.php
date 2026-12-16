<?php

namespace App\Modules\Packages\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['customer_package_id', 'service_id', 'service_name', 'service_price', 'total_qty', 'used_qty', 'commission_type', 'commission_value'])]
class CustomerPackageItem extends Model
{
    protected function casts(): array
    {
        return ['service_price' => 'float', 'total_qty' => 'integer', 'used_qty' => 'integer', 'commission_value' => 'float'];
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(CustomerPackage::class, 'customer_package_id');
    }

    /** Số buổi còn lại; null nếu không giới hạn số lần. */
    public function remaining(): ?int
    {
        return $this->total_qty === null ? null : max(0, $this->total_qty - $this->used_qty);
    }
}
