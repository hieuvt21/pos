<?php

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Models\AttendanceRecord;

/** Khoảng cách và phân loại vị trí chấm công so với cửa hàng. */
final class Geo
{
    /** Khoảng cách (mét) giữa hai tọa độ, công thức haversine. */
    public static function distance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1.0, sqrt($a)));
    }

    /**
     * Phân loại một lần bấm:
     * - trong bán kính -> tại cửa hàng;
     * - ngoài bán kính kể cả khi trừ sai số GPS -> công tác;
     * - còn lại (không có vị trí, cửa hàng chưa cài vị trí, hoặc sai số lớn tới mức không kết luận được) -> chưa rõ.
     *
     * @return array{place: string, distance: ?int}
     */
    public static function classify(?float $lat, ?float $lng, ?float $accuracy, array $settings): array
    {
        if ($lat === null || $lng === null || $settings['lat'] === null || $settings['lng'] === null) {
            return ['place' => AttendanceRecord::UNKNOWN, 'distance' => null];
        }

        $d = self::distance($settings['lat'], $settings['lng'], $lat, $lng);
        $radius = (float) $settings['radius'];
        $place = match (true) {
            $d <= $radius => AttendanceRecord::OFFICE,
            $d - max(0.0, (float) $accuracy) > $radius => AttendanceRecord::AWAY,
            default => AttendanceRecord::UNKNOWN,
        };

        return ['place' => $place, 'distance' => (int) round($d)];
    }

    /** Phân loại cả lượt từ lúc vào và lúc ra: có lúc công tác thì là công tác, có lúc chưa rõ thì chưa rõ. */
    public static function combine(string $in, ?string $out): string
    {
        $all = array_filter([$in, $out]);

        return match (true) {
            in_array(AttendanceRecord::AWAY, $all, true) => AttendanceRecord::AWAY,
            in_array(AttendanceRecord::UNKNOWN, $all, true) => AttendanceRecord::UNKNOWN,
            default => AttendanceRecord::OFFICE,
        };
    }

    /** "35 m" hoặc "3,2 km". */
    public static function label(?int $meters): ?string
    {
        if ($meters === null) {
            return null;
        }

        return $meters < 1000 ? $meters.' m' : str_replace('.', ',', (string) round($meters / 1000, 1)).' km';
    }
}
