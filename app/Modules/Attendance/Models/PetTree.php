<?php

namespace App\Modules\Attendance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Cây may mắn một nhân viên chọn cho một năm (chế độ "mỗi người tự chọn cây"). */
#[Fillable(['user_id', 'year', 'tree'])]
class PetTree extends Model
{
    protected $table = 'attendance_pet_trees';
}
