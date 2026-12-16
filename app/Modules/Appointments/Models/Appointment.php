<?php

namespace App\Modules\Appointments\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'code', 'customer_id', 'date', 'time', 'status', 'source', 'note', 'created_by',
    'arrived_at', 'arrived_by', 'cancelled_at', 'cancelled_by', 'cancel_reason',
])]
class Appointment extends Model
{
    public const BOOKED = 'booked';

    public const ARRIVED = 'arrived';

    public const CANCELLED = 'cancelled';

    /** Không lưu: lịch đã qua ngày mà vẫn "chờ đến". */
    public const MISSED = 'missed';

    public const STATUS_LABELS = [
        self::BOOKED => 'Chờ đến',
        self::ARRIVED => 'Đã đến',
        self::CANCELLED => 'Đã hủy',
        self::MISSED => 'Lỡ hẹn',
    ];

    public const SOURCE_STAFF = 'staff';

    public const SOURCE_PACKAGE_USE = 'package_use';

    public const SOURCE_PORTAL = 'portal';

    public const SOURCES = [self::SOURCE_STAFF, self::SOURCE_PACKAGE_USE, self::SOURCE_PORTAL];

    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'arrived_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(AppointmentItem::class)->orderBy('position')->orderBy('id');
    }

    /** Trạng thái hiển thị: lịch chờ đến của ngày đã qua là "Lỡ hẹn" (tính khi đọc, không cron). */
    public function status(?CarbonInterface $now = null): string
    {
        $today = ($now ?? now())->copy()->startOfDay();

        return $this->status === self::BOOKED && $this->date->lt($today) ? self::MISSED : $this->status;
    }

    /** Giờ hẹn dạng HH:MM, null nếu chưa hẹn giờ. */
    public function timeLabel(): ?string
    {
        return $this->time ? substr((string) $this->time, 0, 5) : null;
    }
}
