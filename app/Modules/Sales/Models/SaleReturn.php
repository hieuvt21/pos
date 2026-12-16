<?php

namespace App\Modules\Sales\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Phiếu trả hàng của một hóa đơn. Chỉ thêm, không sửa hoặc xóa. */
#[Fillable(['code', 'idempotency_key', 'sale_id', 'customer_id', 'refund_total', 'debt_offset', 'cash_refund', 'refund_method', 'note', 'created_by', 'returned_at'])]
class SaleReturn extends Model
{
    protected function casts(): array
    {
        return ['refund_total' => 'float', 'debt_offset' => 'float', 'cash_refund' => 'float', 'returned_at' => 'datetime'];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SaleReturnLine::class);
    }
}
