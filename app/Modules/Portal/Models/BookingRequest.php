<?php

namespace App\Modules\Portal\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['customer_id', 'date', 'time', 'note', 'status', 'reject_reason', 'handled_by', 'handled_at', 'appointment_id'])]
class BookingRequest extends Model
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const CANCELLED = 'cancelled';

    public const STATUS_LABELS = [
        self::PENDING => 'Chờ duyệt',
        self::APPROVED => 'Đã duyệt',
        self::REJECTED => 'Từ chối',
        self::CANCELLED => 'Khách đã rút',
    ];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'handled_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(BookingRequestItem::class)->orderBy('position')->orderBy('id');
    }

    /** Giờ mong muốn dạng HH:MM, null nếu giờ nào cũng được. */
    public function timeLabel(): ?string
    {
        return $this->time ? substr((string) $this->time, 0, 5) : null;
    }
}
