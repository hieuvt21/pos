<?php

namespace App\Modules\Attendance\Support;

use Carbon\Carbon;

/**
 * Ngày nghỉ lễ Việt Nam của một năm (gợi ý để quản lý điền nhanh, sửa lại được).
 * Đổi ngày âm lịch sang dương lịch theo thuật toán của Hồ Ngọc Đức, múi giờ +7.
 */
final class VietnamHolidays
{
    private const TZ = 7;

    /**
     * @return list<array{name: string, start: string, end: string}>
     */
    public static function for(int $year): array
    {
        $tet = self::lunarToSolar(1, 1, $year);
        $hung = self::lunarToSolar(10, 3, $year);

        // Quốc khánh nghỉ 2/9 và 1 ngày liền kề: 2/9 rơi vào thứ Ba thì nghỉ 1/9 cho liền cuối tuần, còn lại nghỉ 3/9
        $national = Carbon::create($year, 9, 2);
        [$nStart, $nEnd] = $national->dayOfWeekIso === 2
            ? [$national->copy()->subDay(), $national]
            : [$national, $national->copy()->addDay()];

        $list = [
            ['name' => 'Tết Dương lịch', 'start' => "$year-01-01", 'end' => "$year-01-01"],
            ['name' => 'Tết Nguyên đán', 'start' => $tet->copy()->subDay()->toDateString(), 'end' => $tet->copy()->addDays(3)->toDateString()],
            ['name' => 'Giỗ Tổ Hùng Vương', 'start' => $hung->toDateString(), 'end' => $hung->toDateString()],
            ['name' => 'Giải phóng miền Nam', 'start' => "$year-04-30", 'end' => "$year-04-30"],
            ['name' => 'Quốc tế Lao động', 'start' => "$year-05-01", 'end' => "$year-05-01"],
        ];
        if ($year >= 2027) {
            $list[] = ['name' => 'Ngày Thương binh Liệt sĩ', 'start' => "$year-07-27", 'end' => "$year-07-27"];
        }
        $list[] = ['name' => 'Quốc khánh', 'start' => $nStart->toDateString(), 'end' => $nEnd->toDateString()];
        if ($year >= 2026) {
            $list[] = ['name' => 'Ngày Văn hóa Việt Nam', 'start' => "$year-11-24", 'end' => "$year-11-24"];
        }

        usort($list, fn ($a, $b) => strcmp($a['start'], $b['start']));

        return $list;
    }

    /** Ngày dương lịch của một ngày âm lịch (không nhuận). */
    public static function lunarToSolar(int $day, int $month, int $year): Carbon
    {
        if ($month < 11) {
            $a11 = self::lunarMonth11($year - 1);
            $b11 = self::lunarMonth11($year);
        } else {
            $a11 = self::lunarMonth11($year);
            $b11 = self::lunarMonth11($year + 1);
        }
        $k = self::int(0.5 + ($a11 - 2415021.076998695) / 29.530588853);
        $off = $month - 11;
        if ($off < 0) {
            $off += 12;
        }
        if ($b11 - $a11 > 365) {
            $leapOff = self::leapMonthOffset($a11);
            if ($off >= $leapOff) {
                $off += 1;
            }
        }
        $monthStart = self::newMoonDay($k + $off);
        [$d, $m, $y] = self::jdToDate($monthStart + $day - 1);

        return Carbon::create($y, $m, $d)->startOfDay();
    }

    private static function int(float $x): int
    {
        return (int) floor($x);
    }

    private static function jdFromDate(int $dd, int $mm, int $yy): int
    {
        $a = self::int((14 - $mm) / 12);
        $y = $yy + 4800 - $a;
        $m = $mm + 12 * $a - 3;
        $jd = $dd + self::int((153 * $m + 2) / 5) + 365 * $y + self::int($y / 4) - self::int($y / 100) + self::int($y / 400) - 32045;
        if ($jd < 2299161) {
            $jd = $dd + self::int((153 * $m + 2) / 5) + 365 * $y + self::int($y / 4) - 32083;
        }

        return $jd;
    }

    /** @return array{0: int, 1: int, 2: int} ngày, tháng, năm */
    private static function jdToDate(int $jd): array
    {
        if ($jd > 2299160) {
            $a = $jd + 32044;
            $b = self::int((4 * $a + 3) / 146097);
            $c = $a - self::int(($b * 146097) / 4);
        } else {
            $b = 0;
            $c = $jd + 32082;
        }
        $d = self::int((4 * $c + 3) / 1461);
        $e = $c - self::int((1461 * $d) / 4);
        $m = self::int((5 * $e + 2) / 153);

        return [
            $e - self::int((153 * $m + 2) / 5) + 1,
            $m + 3 - 12 * self::int($m / 10),
            $b * 100 + $d - 4800 + self::int($m / 10),
        ];
    }

    private static function newMoon(int $k): float
    {
        $t = $k / 1236.85;
        $t2 = $t * $t;
        $t3 = $t2 * $t;
        $dr = M_PI / 180;
        $jd1 = 2415020.75933 + 29.53058868 * $k + 0.0001178 * $t2 - 0.000000155 * $t3;
        $jd1 += 0.00033 * sin((166.56 + 132.87 * $t - 0.009173 * $t2) * $dr);
        $m = 359.2242 + 29.10535608 * $k - 0.0000333 * $t2 - 0.00000347 * $t3;
        $mpr = 306.0253 + 385.81691806 * $k + 0.0107306 * $t2 + 0.00001236 * $t3;
        $f = 21.2964 + 390.67050646 * $k - 0.0016528 * $t2 - 0.00000239 * $t3;
        $c1 = (0.1734 - 0.000393 * $t) * sin($m * $dr) + 0.0021 * sin(2 * $dr * $m);
        $c1 = $c1 - 0.4068 * sin($mpr * $dr) + 0.0161 * sin($dr * 2 * $mpr);
        $c1 -= 0.0004 * sin($dr * 3 * $mpr);
        $c1 = $c1 + 0.0104 * sin($dr * 2 * $f) - 0.0051 * sin($dr * ($m + $mpr));
        $c1 = $c1 - 0.0074 * sin($dr * ($m - $mpr)) + 0.0004 * sin($dr * (2 * $f + $m));
        $c1 = $c1 - 0.0004 * sin($dr * (2 * $f - $m)) - 0.0006 * sin($dr * (2 * $f + $mpr));
        $c1 = $c1 + 0.0010 * sin($dr * (2 * $f - $mpr)) + 0.0005 * sin($dr * (2 * $mpr + $m));
        $deltat = $t < -11
            ? 0.001 + 0.000839 * $t + 0.0002261 * $t2 - 0.00000845 * $t3 - 0.000000081 * $t * $t3
            : -0.000278 + 0.000265 * $t + 0.000262 * $t2;

        return $jd1 + $c1 - $deltat;
    }

    private static function sunLongitude(float $jdn): float
    {
        $t = ($jdn - 2451545.0) / 36525;
        $t2 = $t * $t;
        $dr = M_PI / 180;
        $m = 357.52910 + 35999.05030 * $t - 0.0001559 * $t2 - 0.00000048 * $t * $t2;
        $l0 = 280.46645 + 36000.76983 * $t + 0.0003032 * $t2;
        $dl = (1.914600 - 0.004817 * $t - 0.000014 * $t2) * sin($dr * $m);
        $dl = $dl + (0.019993 - 0.000101 * $t) * sin($dr * 2 * $m) + 0.000290 * sin($dr * 3 * $m);
        $l = ($l0 + $dl) * $dr;

        return $l - M_PI * 2 * self::int($l / (M_PI * 2));
    }

    private static function sunSector(int $dayNumber): int
    {
        return self::int(self::sunLongitude($dayNumber - 0.5 - self::TZ / 24) / M_PI * 6);
    }

    private static function newMoonDay(int $k): int
    {
        return self::int(self::newMoon($k) + 0.5 + self::TZ / 24);
    }

    private static function lunarMonth11(int $yy): int
    {
        $off = self::jdFromDate(31, 12, $yy) - 2415021;
        $k = self::int($off / 29.530588853);
        $nm = self::newMoonDay($k);
        if (self::sunSector($nm) >= 9) {
            $nm = self::newMoonDay($k - 1);
        }

        return $nm;
    }

    private static function leapMonthOffset(int $a11): int
    {
        $k = self::int(($a11 - 2415021.076998695) / 29.530588853 + 0.5);
        $i = 1;
        $arc = self::sunSector(self::newMoonDay($k + $i));
        do {
            $last = $arc;
            $i++;
            $arc = self::sunSector(self::newMoonDay($k + $i));
        } while ($arc !== $last && $i < 14);

        return $i - 1;
    }
}
