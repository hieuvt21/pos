<?php

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Một lựa chọn trong nhóm. `price` = tiền cộng thêm vào giá của sản phẩm. */
#[Fillable(['group_id', 'name', 'price', 'is_default', 'position'])]
class ProductOption extends Model
{
    protected function casts(): array
    {
        return ['price' => 'float', 'is_default' => 'boolean', 'position' => 'integer'];
    }
}
