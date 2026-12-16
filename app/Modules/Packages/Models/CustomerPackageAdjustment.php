<?php

namespace App\Modules\Packages\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Sổ điều chỉnh gói: gia hạn, tặng buổi, hủy. Chỉ thêm. */
#[Fillable(['customer_package_id', 'type', 'customer_package_item_id', 'quantity', 'unit', 'amount', 'reason', 'created_by'])]
class CustomerPackageAdjustment extends Model
{
    public const UPDATED_AT = null;

    public const EXTEND = 'extend';

    public const GRANT = 'grant';

    public const CANCEL = 'cancel';

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'amount' => 'float'];
    }
}
