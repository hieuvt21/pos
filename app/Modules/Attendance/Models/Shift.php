<?php

namespace App\Modules\Attendance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'start_time', 'end_time', 'workday', 'position', 'is_active'])]
class Shift extends Model
{
    protected $table = 'attendance_shifts';

    protected function casts(): array
    {
        return [
            'workday' => 'float',
            'is_active' => 'boolean',
            'position' => 'integer',
        ];
    }

    public function startLabel(): string
    {
        return substr((string) $this->start_time, 0, 5);
    }

    public function endLabel(): string
    {
        return substr((string) $this->end_time, 0, 5);
    }

    /** @return array{id: int, name: string, start: string, end: string, workday: float, is_active: bool} */
    public function toOption(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'start' => $this->startLabel(),
            'end' => $this->endLabel(),
            'workday' => (float) $this->workday,
            'is_active' => (bool) $this->is_active,
        ];
    }
}
