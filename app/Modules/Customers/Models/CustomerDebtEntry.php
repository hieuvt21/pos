<?php

namespace App\Modules\Customers\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sổ công nợ khách: chỉ thêm, không sửa, không xóa. */
#[Fillable(['customer_id', 'type', 'amount', 'balance_after', 'ref_type', 'ref_id', 'payment_method', 'note', 'created_by'])]
class CustomerDebtEntry extends Model
{
    public const UPDATED_AT = null;

    public const TYPE_CHARGE = 'charge';

    public const TYPE_PAYMENT = 'payment';

    public const TYPE_ADJUST = 'adjust';

    protected function casts(): array
    {
        return ['amount' => 'float', 'balance_after' => 'float', 'ref_id' => 'integer'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
