<?php

namespace App\Modules\Tasks\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Một dòng lịch sử thao tác của việc: ai, lúc nào, đổi gì. */
#[Fillable(['task_id', 'user_id', 'user_name', 'type', 'note', 'changes', 'created_at'])]
class TaskEvent extends Model
{
    public const LABELS = [
        'created' => 'Giao việc',
        'accepted' => 'Nhận việc',
        'declined' => 'Từ chối',
        'returned' => 'Trả lại việc',
        'updated' => 'Sửa việc',
        'completed' => 'Hoàn thành',
        'cancelled' => 'Hủy việc',
        'reopened' => 'Mở lại việc',
    ];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['changes' => 'array', 'created_at' => 'datetime'];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
