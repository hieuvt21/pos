<?php

namespace App\Modules\Sales\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Linh kiện đã dùng cho một dòng sản phẩm ghép (bản chụp lúc bán). `quantity` tính cho MỘT bộ. */
#[Fillable(['sale_line_id', 'product_id', 'name', 'unit_name', 'quantity', 'unit_cost'])]
class SaleLineComponent extends Model
{
    protected function casts(): array
    {
        return ['quantity' => 'float', 'unit_cost' => 'float'];
    }
}
