<?php

namespace App\Modules\Portal\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['booking_request_id', 'service_id', 'service_name', 'customer_package_id', 'package_name', 'position'])]
class BookingRequestItem extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }
}
