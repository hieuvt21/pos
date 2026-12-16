<?php

namespace App\Modules\Attendance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Nhân viên xin sửa giờ chấm công (quên chấm, quên điện thoại...). Quản lý duyệt thì áp vào lượt chấm
 * (`record_id`) hoặc tạo lượt mới; từ chối thì giữ nguyên. Một ngày chỉ giữ một yêu cầu đang chờ cho cùng một lượt.
 */
#[Fillable([
    'user_id', 'user_name', 'record_id', 'work_date', 'check_in', 'check_out', 'shift_id', 'reason',
    'status', 'reviewed_by', 'reviewer_name', 'reviewed_at', 'review_note',
])]
class CorrectionRequest extends Model
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const CANCELLED = 'cancelled';

    public const STATUS_LABELS = [
        self::PENDING => 'Chờ duyệt',
        self::APPROVED => 'Đã duyệt',
        self::REJECTED => 'Bị từ chối',
        self::CANCELLED => 'Đã hủy',
    ];

    protected $table = 'attendance_requests';

    protected function casts(): array
    {
        return [
            'work_date' => 'date:Y-m-d',
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<AttendanceRecord, $this> */
    public function record(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'record_id');
    }

    /** @return BelongsTo<Shift, $this> */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'shift_id');
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    public function inLabel(): string
    {
        return substr((string) $this->check_in, 0, 5);
    }

    public function outLabel(): ?string
    {
        return $this->check_out ? substr((string) $this->check_out, 0, 5) : null;
    }
}
