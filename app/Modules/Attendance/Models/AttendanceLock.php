<?php

namespace App\Modules\Attendance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Chốt công một tháng của một nhân viên (quyết định #95). Đã chốt: không xin sửa, quản lý không sửa được ngày trong tháng đó
 * cho tới khi Mở chốt. Chấm công vào / ra vẫn bình thường.
 */
#[Fillable(['user_id', 'month', 'locked_at', 'locked_by', 'auto', 'history'])]
class AttendanceLock extends Model
{
    protected function casts(): array
    {
        return ['locked_at' => 'datetime', 'auto' => 'boolean', 'history' => 'array'];
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }

    /**
     * Dạng gửi lên giao diện: đã chốt (lúc nào, ai chốt / app tự chốt) hoặc đã mở chốt.
     *
     * @return array{locked: bool, auto: bool, at: ?string, by: ?string, text: string}
     */
    public function present(): array
    {
        $history = $this->history ?? [];
        $last = end($history) ?: [];
        $by = $last['by_name'] ?? null;

        if ($this->isLocked()) {
            $at = $this->locked_at->format('d/m/Y H:i');

            return ['locked' => true, 'auto' => $this->auto, 'at' => $at, 'by' => $by,
                'text' => $this->auto ? 'App tự chốt lúc '.$at : 'Đã chốt lúc '.$at.($by ? ' · '.$by : '')];
        }

        $at = isset($last['at']) ? date('d/m/Y H:i', strtotime((string) $last['at'])) : null;

        return ['locked' => false, 'auto' => false, 'at' => $at, 'by' => $by,
            'text' => 'Đã mở chốt'.($at ? ' lúc '.$at : '').($by ? ' · '.$by : '')];
    }
}
