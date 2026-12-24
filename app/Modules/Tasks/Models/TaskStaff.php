<?php

namespace App\Modules\Tasks\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Một người được giao một việc và trả lời của người đó. */
#[Fillable(['task_id', 'user_id', 'user_name', 'status', 'assigned_at', 'accepted_at', 'declined_at', 'reason', 'worked'])]
class TaskStaff extends Model
{
    public const PENDING = 'pending';

    public const ACCEPTED = 'accepted';

    public const DECLINED = 'declined';

    protected $table = 'task_staff';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'assigned_at' => 'datetime',
            'accepted_at' => 'datetime',
            'declined_at' => 'datetime',
            'worked' => 'boolean',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** Chờ nhận / Đã nhận / Từ chối / Trả lại việc. */
    public function label(): string
    {
        return match ($this->status) {
            self::ACCEPTED => 'Đã nhận',
            self::DECLINED => $this->accepted_at ? 'Trả lại việc' : 'Từ chối',
            default => 'Chờ nhận',
        };
    }
}
