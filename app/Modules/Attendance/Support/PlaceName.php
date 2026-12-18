<?php

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Models\AttendanceRecord;
use App\Modules\Core\Models\Setting;

/**
 * Tên nơi công tác rút gọn từ địa chỉ đã tra (phần Diễn giải của Bảng công, quyết định #97):
 * khác tỉnh / thành với cửa hàng thì ghi tỉnh / thành ("Phú Thọ"), cùng tỉnh thì ghi phường / xã ("Phường Bến Thành").
 * Không gọi ra ngoài: chỉ dùng địa chỉ đã lưu.
 */
final class PlaceName
{
    /** "79 Phố X, Phường Hoàn Kiếm, Thành phố Hà Nội" -> "Hà Nội" (phần cuối địa chỉ, bỏ "Tỉnh" / "Thành phố"). */
    public static function province(?string $address): ?string
    {
        $parts = self::parts($address);
        if (count($parts) < 2) {
            return null; // chỉ có một phần (vd "12 Lê Lợi"): không biết tỉnh nào
        }
        $name = trim((string) preg_replace('/^(tỉnh|thành phố|tp\.?)\s+|^tp\./iu', '', end($parts)));

        return match (mb_strtolower(str_replace(['.', ' '], '', $name))) {
            'hcm', 'tphcm', 'sàigòn' => 'Hồ Chí Minh',
            'hn', 'tphn' => 'Hà Nội',
            '' => null,
            default => $name,
        };
    }

    /** Phường / xã trong địa chỉ; địa chỉ không ghi thì lấy phần ngay trước tỉnh / thành. */
    public static function ward(?string $address): ?string
    {
        $parts = self::parts($address);
        foreach (array_reverse($parts) as $part) {
            if (preg_match('/^(phường|xã|thị trấn|đặc khu)\s+/iu', $part)) {
                return $part;
            }
        }

        return count($parts) >= 2 ? $parts[count($parts) - 2] : null;
    }

    /** Tên nơi gọn để ghi Diễn giải; null = không có địa chỉ. */
    public static function short(?string $address, ?string $shopProvince): ?string
    {
        if (self::parts($address) === []) {
            return null;
        }
        $province = self::province($address);
        if ($province === null) {
            return trim((string) $address);
        }
        if ($shopProvince === null) { // chưa biết tỉnh của cửa hàng: ghi đủ phường / xã và tỉnh
            return implode(', ', array_unique(array_filter([self::ward($address), $province])));
        }

        return mb_strtolower($province) === mb_strtolower($shopProvince) ? (self::ward($address) ?? $province) : $province;
    }

    /**
     * Tỉnh / thành của cửa hàng: theo địa chỉ lượt chấm tại cửa hàng gần nhất (cùng nguồn tra nên cùng cách viết),
     * không có thì theo tọa độ cửa hàng đã tra, rồi tới địa chỉ cửa hàng ở Cài đặt.
     */
    public static function shopProvince(): ?string
    {
        $s = AttendanceSettings::get();
        $office = AttendanceRecord::where('in_place', AttendanceRecord::OFFICE)->whereNotNull('in_address')->latest('id')->value('in_address');

        return self::province($office)
            ?? self::province(Geocoder::cached($s['lat'], $s['lng']))
            ?? self::province((string) (Setting::storeInfo()['address'] ?? ''));
    }

    /** @return list<string> */
    private static function parts(?string $address): array
    {
        $parts = array_values(array_filter(array_map('trim', explode(',', (string) $address)), fn ($p) => $p !== ''));
        while ($parts !== [] && preg_match('/^(việt nam|vietnam|\d{5,6})$/iu', end($parts))) {
            array_pop($parts);
        }

        return $parts;
    }
}
