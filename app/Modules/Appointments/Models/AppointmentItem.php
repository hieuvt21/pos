<?php

namespace App\Modules\Appointments\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['appointment_id', 'service_id', 'service_name', 'customer_package_id', 'package_name', 'position'])]
class AppointmentItem extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }
}
