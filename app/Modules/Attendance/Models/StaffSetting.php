<?php

namespace App\Modules\Attendance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Cài đặt chấm công riêng của một nhân viên; cột để trống = theo cài đặt chung. */
#[Fillable(['user_id', 'mode', 'start_time', 'half_after', 'allow_away', 'start_date', 'tracked'])]
class StaffSetting extends Model
{
    protected $table = 'attendance_staff';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected function casts(): array
    {
        return ['tracked' => 'boolean', 'allow_away' => 'boolean', 'start_date' => 'date'];
    }
}
