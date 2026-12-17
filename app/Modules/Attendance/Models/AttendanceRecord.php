<?php

namespace App\Modules\Attendance\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Một lượt chấm công: giờ vào (luôn có), giờ ra (kiểu theo ca / theo giờ), vị trí lúc bấm.
 * Trạng thái "đang trong ca" / "quên chấm ra" tính khi đọc (không cron), giống quyết định #26.
 */
#[Fillable([
    'user_id', 'user_name', 'work_date', 'mode', 'shift_id', 'shift_name', 'shift_start', 'shift_end', 'workday', 'expected_start',
    'check_in_at', 'in_lat', 'in_lng', 'in_accuracy', 'in_distance', 'in_place', 'in_note', 'in_address',
    'check_out_at', 'out_lat', 'out_lng', 'out_accuracy', 'out_distance', 'out_place', 'out_note', 'out_address',
    'place', 'late_minutes', 'early_minutes', 'worked_minutes',
    'status', 'source', 'created_by', 'reviewed_by', 'reviewed_at', 'review_note', 'history', 'ip', 'user_agent',
])]
class AttendanceRecord extends Model
{
    public const DAILY = 'daily';

    public const SHIFT = 'shift';

    public const HOURS = 'hours';

    public const MODES = [self::DAILY, self::SHIFT, self::HOURS];

    public const MODE_LABELS = [
        self::DAILY => 'Chấm 1 lần/ngày',
        self::SHIFT => 'Theo ca',
        self::HOURS => 'Theo giờ',
    ];

    public const OFFICE = 'office';

    public const AWAY = 'away';

    public const UNKNOWN = 'unknown';

    public const PLACE_LABELS = [
        self::OFFICE => 'Tại cửa hàng',
        self::AWAY => 'Công tác',
        self::UNKNOWN => 'Chưa rõ vị trí',
    ];

    public const VALID = 'valid';

    public const REJECTED = 'rejected';

    protected function casts(): array
    {
        return [
            'work_date' => 'date:Y-m-d',
            'check_in_at' => 'datetime',
            'check_out_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'in_lat' => 'float',
            'in_lng' => 'float',
            'out_lat' => 'float',
            'out_lng' => 'float',
            'workday' => 'float',
            'history' => 'array',
        ];
    }

    public function isRejected(): bool
    {
        return $this->status === self::REJECTED;
    }

    /** Lượt có giờ ra (kiểu theo ca / theo giờ) nhưng chưa chấm ra. */
    public function isOpen(): bool
    {
        return $this->mode !== self::DAILY && $this->check_out_at === null;
    }

    /** Chưa chấm ra mà đã qua ngày làm việc. */
    public function missingOut(?CarbonInterface $now = null): bool
    {
        return $this->isOpen() && $this->work_date->lt(($now ?? now())->copy()->startOfDay());
    }

    /** Trạng thái hiển thị: rejected | missing_out | open | done. */
    public function state(?CarbonInterface $now = null): string
    {
        return match (true) {
            $this->isRejected() => 'rejected',
            $this->missingOut($now) => 'missing_out',
            $this->isOpen() => 'open',
            default => 'done',
        };
    }

    /**
     * Cài đặt chấm công riêng của người chấm (quyền đi công tác...).
     *
     * @return HasOne<StaffSetting, $this>
     */
    public function staffSetting(): HasOne
    {
        return $this->hasOne(StaffSetting::class, 'user_id', 'user_id');
    }

    /** Công tác của người được cấp quyền đi công tác: không cần quản lý xem lại (quyết định #82). */
    public function trustedAway(): bool
    {
        return $this->place === self::AWAY && $this->user_id !== null && (bool) $this->staffSetting?->allow_away;
    }

    /**
     * Lượt cần quản lý xem, chưa ai xem: công tác của người chưa được cấp quyền đi công tác,
     * chưa rõ vị trí, hoặc quên chấm ra (kể cả người được cấp quyền).
     */
    public function needsReview(?CarbonInterface $now = null): bool
    {
        return ! $this->isRejected() && $this->reviewed_at === null
            && (($this->place !== self::OFFICE && ! $this->trustedAway()) || $this->missingOut($now));
    }
}
