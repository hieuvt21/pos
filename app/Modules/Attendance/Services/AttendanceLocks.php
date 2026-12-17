<?php

namespace App\Modules\Attendance\Services;

use App\Models\User;
use App\Modules\Attendance\Models\AttendanceLock;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Models\StaffSetting;
use App\Modules\Attendance\Support\ClosedDays;
use App\Modules\Core\Support\NotifyScheduler;
use App\Modules\Core\Support\StaffDirectory;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Chốt công theo từng người, từng tháng (quyết định #95).
 * - Nhân viên tự chốt từ ngày làm việc cuối cùng của tháng tới hết ngày 5 tháng sau (nút "Chốt công tháng M" trên trang Chấm công).
 * - Từ ngày 6 tháng sau, app tự chốt tháng trước cho người Cần chấm công chưa có dòng chốt nào và không còn yêu cầu chờ duyệt
 *   (người đã được Mở chốt thì không tự chốt lại).
 * - Đã chốt: không gửi yêu cầu sửa được; quản lý sửa giờ, thêm công, đổi nơi, từ chối, duyệt yêu cầu bị chặn cho tới khi Mở chốt.
 *   Chấm công vào / ra vẫn bình thường.
 */
class AttendanceLocks
{
    /** Tháng đầu tiên app tự chốt (chốt công có từ 17/12/2026); các tháng trước để nguyên, quản lý vẫn chốt tay được. */
    public const AUTO_FROM = '2026-12';

    /** Nhân viên tự chốt được tới hết ngày này của tháng sau; từ ngày hôm sau app tự chốt. */
    public const LAST_DAY = 5;

    /** Giờ app tự chốt mỗi ngày (việc theo giờ). */
    public const TIME = '07:00';

    /** "Tháng 12/2026". */
    public static function label(string $ym): string
    {
        return 'Tháng '.(int) substr($ym, 5, 2).'/'.substr($ym, 0, 4);
    }

    /** Ngày làm việc cuối cùng của tháng: ngày cửa hàng mở cuối cùng (bỏ thứ đóng cửa, ngày lễ). */
    public static function lastWorkday(string $ym): string
    {
        $start = Carbon::parse($ym.'-01')->startOfDay();
        $end = $start->copy()->endOfMonth()->startOfDay();
        $closed = ClosedDays::between($start, $end);
        for ($d = $end->copy(); $d->gte($start); $d->subDay()) {
            if (! isset($closed[$d->toDateString()])) {
                return $d->toDateString();
            }
        }

        return $end->toDateString();
    }

    /** Hạn nhân viên tự chốt: ngày 5 tháng sau. */
    public static function deadline(string $ym): string
    {
        return Carbon::parse($ym.'-01')->addMonthNoOverflow()->day(self::LAST_DAY)->toDateString();
    }

    /** Tháng đã tới lúc chốt chưa (từ ngày làm việc cuối cùng của tháng). */
    public static function canClose(string $ym): bool
    {
        return now()->toDateString() >= self::lastWorkday($ym);
    }

    public function isLocked(int $userId, string $ym): bool
    {
        return AttendanceLock::where('user_id', $userId)->where('month', $ym)->whereNotNull('locked_at')->exists();
    }

    /**
     * Các dòng chốt của một tháng (cả dòng đã mở chốt), theo người.
     *
     * @param  array<int>|null  $userIds
     * @return Collection<int, AttendanceLock>
     */
    public function forMonth(string $ym, ?array $userIds = null): Collection
    {
        return AttendanceLock::where('month', $ym)
            ->when($userIds !== null, fn ($q) => $q->whereIn('user_id', $userIds))
            ->get()->keyBy('user_id');
    }

    /** Dạng gửi lên giao diện (null = chưa từng chốt). */
    public function present(int $userId, string $ym): ?array
    {
        return AttendanceLock::where('user_id', $userId)->where('month', $ym)->first()?->present();
    }

    /**
     * Chặn sửa ngày thuộc tháng đã chốt.
     *
     * @param  bool  $staff  nhân viên xin sửa (câu báo khác với quản lý sửa)
     */
    public function guard(?int $userId, string $date, bool $staff = false): void
    {
        if ($userId === null) {
            return;
        }
        $ym = substr($date, 0, 7);
        if ($this->isLocked($userId, $ym)) {
            throw ValidationException::withMessages(['date' => $staff
                ? self::label($ym).' đã chốt công nên không xin sửa được nữa.'
                : 'Tháng này đã chốt công. Bấm Mở chốt trước khi sửa.']);
        }
    }

    /** Số yêu cầu sửa đang chờ duyệt của một người trong tháng. */
    public function pendingCount(int $userId, string $ym): int
    {
        return CorrectionRequest::where('user_id', $userId)->where('status', CorrectionRequest::PENDING)
            ->whereDate('work_date', '>=', $ym.'-01')->whereDate('work_date', '<=', Carbon::parse($ym.'-01')->endOfMonth()->toDateString())
            ->count();
    }

    /** Tháng nhân viên tự chốt được lúc này: từ ngày làm việc cuối cùng của tháng tới hết ngày 5 tháng sau, chưa chốt (null = không có). */
    public function offer(int $userId): ?string
    {
        $today = now()->toDateString();
        foreach ([now()->copy()->subMonthNoOverflow()->format('Y-m'), now()->format('Y-m')] as $ym) {
            if ($today >= self::lastWorkday($ym) && $today <= self::deadline($ym) && ! $this->isLocked($userId, $ym)) {
                return $ym;
            }
        }

        return null;
    }

    /** Chốt công một người một tháng. Còn yêu cầu chờ duyệt thì báo lỗi, không chốt. */
    public function lock(int $userId, string $ym, ?User $actor, bool $auto = false): AttendanceLock
    {
        if ($n = $this->pendingCount($userId, $ym)) {
            throw ValidationException::withMessages(['month' => 'Còn '.$n.' yêu cầu sửa đang chờ duyệt trong '.mb_strtolower(self::label($ym)).'. Duyệt hoặc hủy yêu cầu rồi mới chốt được.']);
        }

        return DB::transaction(function () use ($userId, $ym, $actor, $auto) {
            $lock = AttendanceLock::where('user_id', $userId)->where('month', $ym)->lockForUpdate()->first()
                ?? new AttendanceLock(['user_id' => $userId, 'month' => $ym]);
            if ($lock->isLocked()) {
                return $lock;
            }
            $lock->fill(['locked_at' => now(), 'locked_by' => $actor?->id, 'auto' => $auto]);
            $lock->history = [...($lock->history ?? []), $this->entry('lock', $actor)];
            $lock->save();

            return $lock;
        });
    }

    /** Mở chốt (quản lý): ghi lịch sử, giữ dòng để app không tự chốt lại. */
    public function unlock(int $userId, string $ym, User $actor): void
    {
        DB::transaction(function () use ($userId, $ym, $actor) {
            $lock = AttendanceLock::where('user_id', $userId)->where('month', $ym)->lockForUpdate()->first();
            if (! $lock?->isLocked()) {
                throw ValidationException::withMessages(['month' => 'Tháng này chưa chốt công.']);
            }
            $lock->fill(['locked_at' => null, 'locked_by' => null, 'auto' => false]);
            $lock->history = [...($lock->history ?? []), $this->entry('unlock', $actor)];
            $lock->save();
        });
    }

    /**
     * Chốt tất cả (quản lý): mọi người trong danh sách chưa chốt; bỏ qua người còn yêu cầu chờ duyệt.
     *
     * @param  list<array{id: int, name: string}>  $staff  người đang Cần chấm công
     * @return array{locked: int, skipped: list<string>}
     */
    public function lockAll(string $ym, User $actor, array $staff): array
    {
        $locks = $this->forMonth($ym, array_column($staff, 'id'));
        $locked = 0;
        $skipped = [];
        foreach ($staff as $s) {
            if ($locks->get($s['id'])?->isLocked()) {
                continue;
            }
            if ($n = $this->pendingCount($s['id'], $ym)) {
                $skipped[] = $s['name'].' (còn '.$n.' yêu cầu chờ duyệt)';

                continue;
            }
            $this->lock($s['id'], $ym, $actor);
            $locked++;
        }

        return ['locked' => $locked, 'skipped' => $skipped];
    }

    /**
     * Việc theo giờ (khai ở module.php `schedules`): mỗi ngày sau 07:00, từ ngày 6 tháng sau trở đi, tự chốt tháng trước.
     */
    public static function run(CarbonInterface $now): void
    {
        if ($now->day <= self::LAST_DAY || ! NotifyScheduler::due(self::TIME, $now)) {
            return;
        }
        $ym = $now->copy()->subMonthNoOverflow()->format('Y-m');
        if ($ym < self::AUTO_FROM || ! NotifyScheduler::once('attendance.lock:'.$now->toDateString())) {
            return;
        }
        app(self::class)->autoLock($ym);
    }

    /**
     * Tự chốt một tháng cho người Cần chấm công chưa có dòng chốt nào (kể cả đã được Mở chốt) và không còn yêu cầu chờ duyệt.
     * Người bắt đầu làm sau tháng đó thì bỏ qua.
     *
     * @return int số người đã chốt
     */
    public function autoLock(string $ym): int
    {
        $untracked = StaffSetting::where('tracked', false)->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        $has = AttendanceLock::where('month', $ym)->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        $ids = array_values(array_diff(StaffDirectory::idsCan('attendance.checkin'), $untracked, $has));
        $monthEnd = Carbon::parse($ym.'-01')->endOfMonth()->toDateString();
        $starts = StaffSetting::whereIn('user_id', $ids)->whereNotNull('start_date')->pluck('start_date', 'user_id');

        $n = 0;
        foreach ($ids as $id) {
            if (substr((string) $starts->get($id, ''), 0, 10) > $monthEnd || $this->pendingCount($id, $ym)) {
                continue;
            }
            $this->lock($id, $ym, null, true);
            $n++;
        }

        return $n;
    }

    /** @return array{action: string, by: ?int, by_name: string, at: string} */
    private function entry(string $action, ?User $actor): array
    {
        return ['action' => $action, 'by' => $actor?->id, 'by_name' => $actor?->name ?? 'App tự chốt', 'at' => now()->format('Y-m-d H:i')];
    }
}
