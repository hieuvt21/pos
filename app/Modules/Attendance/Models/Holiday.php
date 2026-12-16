<?php

namespace App\Modules\Attendance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Ngày nghỉ lễ của cửa hàng (một hoặc nhiều ngày liền). Không tính vắng vào những ngày này. */
#[Fillable(['name', 'start_date', 'end_date'])]
class Holiday extends Model
{
    protected $table = 'attendance_holidays';

    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
        ];
    }

    /** @return array{id: int, name: string, start: string, end: string, days: int} */
    public function toOption(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'start' => $this->start_date->toDateString(),
            'end' => $this->end_date->toDateString(),
            'days' => (int) $this->start_date->diffInDays($this->end_date) + 1,
        ];
    }
}
