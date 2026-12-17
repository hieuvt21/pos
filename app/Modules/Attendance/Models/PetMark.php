<?php

namespace App\Modules\Attendance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Tình trạng thú đã báo gần nhất của một người trong một tháng (để báo nở, lớn, ốm, chết đúng một lần). */
#[Fillable(['user_id', 'month', 'stage', 'mood', 'deaths'])]
class PetMark extends Model
{
    protected $table = 'attendance_pet_marks';

    protected $primaryKey = null;

    public $incrementing = false;
}
