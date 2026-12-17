<?php

namespace App\Modules\Attendance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Loài thú của một tháng (chốt lần đầu có người xem trong tháng, không đổi nữa). */
#[Fillable(['month', 'species'])]
class PetMonth extends Model
{
    protected $table = 'attendance_pet_months';

    protected $primaryKey = 'month';

    protected $keyType = 'string';

    public $incrementing = false;
}
