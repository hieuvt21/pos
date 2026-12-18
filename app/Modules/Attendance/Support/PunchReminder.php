<?php

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Attendance\Models\StaffSetting;
use App\Modules\Attendance\Services\AttendanceLocks;
use App\Modules\Core\Support\Notifier;
use App\Modules\Core\Support\NotifyScheduler;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Nhắc chấm công trước giờ vào (quyết định #102; việc theo giờ, khai ở module.php `schedules`).
 * Báo cho chính nhân viên: Cần chấm công, kiểu 1 lần/ngày, hôm nay cửa hàng mở, chưa có lượt hợp lệ hôm nay;
 * từ (giờ vào − `remind_before` phút) tới (giờ vào + 30 phút), mỗi người mỗi ngày một lần.
 * Người chấm theo ca / theo giờ không có giờ vào cố định nên không nhắc.
 */
final class PunchReminder
{
    /** Loại thông báo (khai ở module.php, chỉ gửi cho chính nhân viên). */
    public const TYPE = 'attendance.punch_reminder';

    /** Quá giờ vào hơn số phút này thì thôi nhắc. */
    public const UNTIL = 30;

    public static function run(CarbonInterface $now): void
    {
        $s = AttendanceSettings::get();
        if ($s['remind_before'] <= 0) {
            return;
        }
        $now = CarbonImmutable::instance($now);
        $today = $now->toDateString();
        $start = fn (string $hm) => $now->setTime((int) substr($hm, 0, 2), (int) substr($hm, 3, 2));
        $inWindow = fn (string $hm) => $now->betweenIncluded($start($hm)->subMinutes($s['remind_before']), $start($hm)->addMinutes(self::UNTIL));

        // Giờ vào hiệu lực của từng người (riêng, trống thì theo giờ chung); không giờ nào tới lúc nhắc thì dừng sớm
        $own = StaffSetting::all(['user_id', 'mode', 'start_time'])->keyBy('user_id')->toBase();
        $startOf = fn (int $id) => $own->get($id)?->start_time ? substr((string) $own->get($id)->start_time, 0, 5) : $s['start_time'];
        $starts = $own->map(fn (StaffSetting $o) => $startOf((int) $o->user_id))->push($s['start_time'])->unique();
        if (! $starts->contains($inWindow) || ClosedDays::label($today) !== null) {
            return;
        }

        $ids = array_filter(AttendanceLocks::trackedIds($today), function (int $id) use ($own, $s, $startOf, $inWindow) {
            $mode = $own->get($id)?->mode;

            return (in_array($mode, AttendanceRecord::MODES, true) ? $mode : $s['mode']) === AttendanceRecord::DAILY && $inWindow($startOf($id));
        });
        $done = AttendanceRecord::where('status', AttendanceRecord::VALID)->whereDate('work_date', $today)->whereIn('user_id', $ids)
            ->pluck('user_id')->map(fn ($id) => (int) $id)->all();

        $groups = [];
        foreach (array_diff($ids, $done) as $id) {
            if (NotifyScheduler::once(self::TYPE.':'.$id.':'.$today)) {
                $groups[$startOf($id)][] = $id;
            }
        }
        foreach ($groups as $hm => $list) {
            $text = ($now->lessThan($start($hm)) ? 'Sắp tới' : 'Đã tới').' giờ làm ('.$hm.'), nhớ chấm công.';
            Notifier::send($list, self::TYPE, 'Nhắc chấm công', $text, route('attendance.index', [], false), ['date' => $today]);
        }
    }
}
