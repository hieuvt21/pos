<?php

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Nhóm lựa chọn của sản phẩm ghép (Loại cột, Loại van, Phụ kiện...). */
#[Fillable(['product_id', 'name', 'multiple', 'required', 'position'])]
class ProductOptionGroup extends Model
{
    protected function casts(): array
    {
        return ['multiple' => 'boolean', 'required' => 'boolean', 'position' => 'integer'];
    }

    public function options(): HasMany
    {
        return $this->hasMany(ProductOption::class, 'group_id')->orderBy('position')->orderBy('id');
    }
}
