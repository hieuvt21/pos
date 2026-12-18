<?php

namespace App\Modules\Attendance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Thú một nhân viên tự chọn cho một tháng (mỗi tháng một lần, không đổi). Không có dòng = nuôi linh vật của tháng. */
#[Fillable(['user_id', 'month', 'species'])]
class PetPick extends Model
{
    protected $table = 'attendance_pet_picks';
}
