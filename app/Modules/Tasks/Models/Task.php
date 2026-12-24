<?php

namespace App\Modules\Tasks\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Một việc được giao. Trạng thái còn mở tính lại từ trả lời của từng người (`refreshStatus`). */
#[Fillable([
    'code', 'idempotency_key', 'title', 'items', 'sale_id', 'sale_code', 'customer_id', 'customer_name', 'customer_phone', 'address',
    'date', 'time', 'note', 'status', 'revision', 'created_by',
    'completed_at', 'completed_by', 'result_note', 'cancelled_at', 'cancelled_by', 'cancel_reason',
])]
class Task extends Model
{
    /** Chưa ai nhận, còn người chưa trả lời. */
    public const PENDING = 'pending';

    /** Có ít nhất một người đã nhận. */
    public const ACCEPTED = 'accepted';

    /** Mọi người đều từ chối / trả lại: người giao phải chọn người khác. */
    public const DECLINED = 'declined';

    public const DONE = 'done';

    public const CANCELLED = 'cancelled';

    /** Các trạng thái chưa xong. */
    public const OPEN = [self::PENDING, self::ACCEPTED, self::DECLINED];

    public const STATUS_LABELS = [
        self::PENDING => 'Chờ nhận',
        self::ACCEPTED => 'Đã nhận',
        self::DECLINED => 'Cần chọn người khác',
        self::DONE => 'Đã xong',
        self::CANCELLED => 'Đã hủy',
    ];

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'date' => 'date:Y-m-d',
            'revision' => 'integer',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function staff(): HasMany
    {
        return $this->hasMany(TaskStaff::class)->orderBy('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(TaskEvent::class)->orderBy('id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(TaskPhoto::class)->orderBy('id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    /** Dòng của một người trong việc này (quan hệ `staff` cần nạp sẵn). */
    public function staffRow(?int $userId): ?TaskStaff
    {
        return $userId ? $this->staff->first(fn (TaskStaff $s) => $s->user_id === $userId) : null;
    }

    /** Trạng thái của việc còn mở, theo trả lời của từng người. */
    public function openStatus(): string
    {
        return match (true) {
            $this->staff->contains('status', TaskStaff::ACCEPTED) => self::ACCEPTED,
            $this->staff->contains('status', TaskStaff::PENDING) => self::PENDING,
            default => self::DECLINED,
        };
    }

    /** Giờ hẹn dạng HH:MM, null nếu chưa hẹn giờ. */
    public function timeLabel(): ?string
    {
        return $this->time ? substr((string) $this->time, 0, 5) : null;
    }

    /** "09:30 26/12" hoặc "26/12". */
    public function whenLabel(): string
    {
        return trim(($this->timeLabel() ?? '').' '.$this->date->format('d/m'));
    }

    /** Quá ngày giờ hẹn mà chưa xong. */
    public function isLate(?CarbonInterface $now = null): bool
    {
        $now ??= now();
        $day = $this->date->toDateString();
        $today = $now->toDateString();

        return $this->isOpen() && ($day < $today || ($day === $today && $this->time && $this->timeLabel() < $now->format('H:i')));
    }
}
