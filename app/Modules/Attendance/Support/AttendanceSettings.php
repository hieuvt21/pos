<?php

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Core\Models\Setting;

/** Cài đặt chấm công chung (Setting key `attendance`). */
final class AttendanceSettings
{
    public const DEFAULTS = [
        'lat' => null,               // vị trí cửa hàng
        'lng' => null,
        'radius' => 100,             // mét
        'mode' => AttendanceRecord::DAILY,
        'start_time' => '08:00',     // giờ vào chuẩn (kiểu 1 lần/ngày và theo giờ)
        'grace_minutes' => 10,       // trễ quá số phút này mới tính là đi trễ
        'half_after' => null,        // kiểu 1 lần/ngày: chấm sau giờ này chỉ tính nửa công (null = không trừ)
        'closed_weekdays' => [7],    // thứ cửa hàng đóng cửa (1 = thứ Hai … 7 = Chủ nhật), không tính vắng
        'allow_view_others' => false,
        'notify' => true,            // thông báo khi có người chấm công
        'address_source' => Geocoder::OSM, // tra địa chỉ khi chấm ngoài cửa hàng: osm (miễn phí) / google (cần mã) / off
    ];

    /** @return array{lat: ?float, lng: ?float, radius: int, mode: string, start_time: string, grace_minutes: int, half_after: ?string, closed_weekdays: list<int>, allow_view_others: bool, notify: bool, address_source: string} */
    public static function get(): array
    {
        $s = Setting::json('attendance', self::DEFAULTS);

        return [
            'lat' => is_numeric($s['lat']) ? (float) $s['lat'] : null,
            'lng' => is_numeric($s['lng']) ? (float) $s['lng'] : null,
            'radius' => max(20, (int) $s['radius']),
            'mode' => in_array($s['mode'], AttendanceRecord::MODES, true) ? $s['mode'] : AttendanceRecord::DAILY,
            'start_time' => preg_match('/^\d{2}:\d{2}$/', (string) $s['start_time']) ? $s['start_time'] : '08:00',
            'grace_minutes' => max(0, (int) $s['grace_minutes']),
            'half_after' => preg_match('/^\d{2}:\d{2}$/', (string) $s['half_after']) ? $s['half_after'] : null,
            'closed_weekdays' => self::weekdays($s['closed_weekdays']),
            'allow_view_others' => (bool) $s['allow_view_others'],
            'notify' => (bool) $s['notify'],
            'address_source' => in_array($s['address_source'], Geocoder::SOURCES, true) ? $s['address_source'] : Geocoder::OSM,
        ];
    }

    public static function save(array $data): void
    {
        Setting::putJson('attendance', array_replace(self::get(), array_intersect_key($data, self::DEFAULTS)));
    }

    /** @return list<int> */
    public static function weekdays(mixed $value): array
    {
        $days = array_values(array_unique(array_filter(array_map('intval', is_array($value) ? $value : []), fn ($d) => $d >= 1 && $d <= 7)));
        sort($days);

        return $days;
    }

    public static function hasLocation(): bool
    {
        $s = self::get();

        return $s['lat'] !== null && $s['lng'] !== null;
    }
}
