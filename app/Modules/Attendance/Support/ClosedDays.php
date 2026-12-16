<?php

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Models\Holiday;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;

/** Ngày cửa hàng nghỉ: thứ đóng cửa hằng tuần (Cài đặt chấm công) + ngày lễ đã khai. Những ngày này không tính vắng. */
final class ClosedDays
{
    public const WEEKDAY_LABELS = [1 => 'Thứ Hai', 2 => 'Thứ Ba', 3 => 'Thứ Tư', 4 => 'Thứ Năm', 5 => 'Thứ Sáu', 6 => 'Thứ Bảy', 7 => 'Chủ nhật'];

    /**
     * Ngày nghỉ trong khoảng [from, to]: ngày => tên (tên ngày lễ, hoặc "Chủ nhật"...).
     *
     * @return array<string, array{holiday: ?string, weekly: bool}>
     */
    public static function between(CarbonInterface $from, CarbonInterface $to): array
    {
        $weekly = AttendanceSettings::get()['closed_weekdays'];
        $out = [];

        foreach (Holiday::whereDate('start_date', '<=', $to->toDateString())->whereDate('end_date', '>=', $from->toDateString())->orderBy('start_date')->get() as $h) {
            foreach (CarbonPeriod::create(max($h->start_date->toDateString(), $from->toDateString()), min($h->end_date->toDateString(), $to->toDateString())) as $d) {
                $out[$d->toDateString()] = ['holiday' => $h->name, 'weekly' => in_array($d->dayOfWeekIso, $weekly, true)];
            }
        }
        if ($weekly) {
            foreach (CarbonPeriod::create($from->toDateString(), $to->toDateString()) as $d) {
                if (in_array($d->dayOfWeekIso, $weekly, true)) {
                    $out[$d->toDateString()] ??= ['holiday' => null, 'weekly' => true];
                }
            }
        }

        return $out;
    }

    /** Tên ngày nghỉ của một ngày (null = cửa hàng mở). */
    public static function label(string $date): ?string
    {
        $d = Carbon::parse($date);
        $info = self::between($d, $d)[$date] ?? null;

        return $info ? ($info['holiday'] ?? self::WEEKDAY_LABELS[$d->dayOfWeekIso]) : null;
    }
}
