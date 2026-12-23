<?php

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Linh kiện của sản phẩm ghép. `option_id` trống = bộ nào cũng có; có giá trị = chỉ khi khách chọn lựa chọn đó. */
#[Fillable(['product_id', 'option_id', 'component_id', 'qty', 'position'])]
class ProductComponent extends Model
{
    protected function casts(): array
    {
        return ['qty' => 'float', 'position' => 'integer'];
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'component_id')->withTrashed();
    }
}
