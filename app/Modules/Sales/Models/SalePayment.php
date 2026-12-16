<?php

namespace App\Modules\Sales\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Một khoản thanh toán của hóa đơn (mỗi phương thức một dòng, tiền mặt đã trừ tiền thừa). */
#[Fillable(['sale_id', 'method', 'amount'])]
class SalePayment extends Model
{
    protected function casts(): array
    {
        return ['amount' => 'float'];
    }
}
