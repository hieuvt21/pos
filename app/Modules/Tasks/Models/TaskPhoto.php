<?php

namespace App\Modules\Tasks\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ảnh chụp lúc làm xong. File nằm ngoài public, chỉ xem được qua route có kiểm quyền (`tasks.photo`). */
#[Fillable(['task_id', 'path', 'uploaded_by', 'created_at'])]
class TaskPhoto extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
