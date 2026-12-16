<?php

namespace App\Modules\Sales\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['sale_return_id', 'sale_line_id', 'quantity', 'amount', 'restocked'])]
class SaleReturnLine extends Model
{
    protected function casts(): array
    {
        return ['quantity' => 'float', 'amount' => 'float', 'restocked' => 'boolean'];
    }

    public function saleLine(): BelongsTo
    {
        return $this->belongsTo(SaleLine::class);
    }
}
