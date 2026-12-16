<?php

namespace App\Modules\Attendance\Support;

use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\NotifyChannels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Đổi tọa độ thành địa chỉ bằng Google Maps (Geocoding API). Chỉ gọi khi nhân viên bấm ngoài cửa hàng.
 * Mã API lưu mã hóa (Setting `attendance_geocode`), không gửi ra trình duyệt.
 * Cùng một chỗ (làm tròn ~10 m) nhớ 30 ngày để đỡ tốn lượt tra. Lỗi / hết hạn mức thì trả null, không chặn chấm công.
 */
final class Geocoder
{
    private const KEY = 'attendance_geocode';

    private const URL = 'https://maps.googleapis.com/maps/api/geocode/json';

    public static function apiKey(): ?string
    {
        return NotifyChannels::decrypt(Setting::read(self::KEY));
    }

    public static function hasKey(): bool
    {
        return self::apiKey() !== null;
    }

    public static function saveKey(?string $key): void
    {
        $key = trim((string) $key);
        Setting::write([self::KEY => $key === '' ? null : NotifyChannels::encrypt($key)]);
    }

    /** Địa chỉ của tọa độ, null nếu chưa có mã hoặc tra lỗi. */
    public static function lookup(?float $lat, ?float $lng): ?string
    {
        if ($lat === null || $lng === null || ! ($key = self::apiKey())) {
            return null;
        }
        $cacheKey = 'attendance.geo.'.round($lat, 4).','.round($lng, 4);
        if (($hit = Cache::get($cacheKey)) !== null) {
            return $hit;
        }
        $result = self::request($lat, $lng, $key, 3);
        if ($result['address'] !== null) {
            Cache::put($cacheKey, $result['address'], now()->addDays(30));
        }

        return $result['address'];
    }

    /**
     * Thử mã ở trang Cài đặt (không dùng bộ nhớ đệm).
     *
     * @return array{address: ?string, error: ?string}
     */
    public static function test(float $lat, float $lng, ?string $key = null): array
    {
        $key ??= self::apiKey();

        return $key ? self::request($lat, $lng, $key, 8) : ['address' => null, 'error' => 'Chưa nhập mã Google Maps.'];
    }

    /** @return array{address: ?string, error: ?string} */
    private static function request(float $lat, float $lng, string $key, int $timeout): array
    {
        try {
            $res = Http::timeout($timeout)->connectTimeout(min(3, $timeout))->get(self::URL, [
                'latlng' => $lat.','.$lng,
                'language' => 'vi',
                'key' => $key,
            ]);
            $data = $res->json() ?? [];
            $status = $data['status'] ?? 'HTTP_'.$res->status();
            if ($status !== 'OK') {
                return ['address' => null, 'error' => self::errorText($status, $data['error_message'] ?? null)];
            }
            foreach ($data['results'] ?? [] as $r) {
                if (! in_array('plus_code', $r['types'] ?? [], true) && ! empty($r['formatted_address'])) {
                    return ['address' => self::clean($r['formatted_address']), 'error' => null];
                }
            }

            return ['address' => null, 'error' => 'Google không tìm thấy địa chỉ cho vị trí này.'];
        } catch (Throwable $e) {
            report($e);

            return ['address' => null, 'error' => 'Không kết nối được Google Maps.'];
        }
    }

    /** "12 Lê Lợi, Bến Nghé, Quận 1, Hồ Chí Minh 700000, Việt Nam" -> "12 Lê Lợi, Bến Nghé, Quận 1, Hồ Chí Minh". */
    private static function clean(string $address): string
    {
        $address = preg_replace('/,\s*(Việt Nam|Vietnam)$/u', '', trim($address));
        $address = preg_replace('/\s+\d{5,6}$/', '', (string) $address);

        return Str::limit((string) $address, 250, '');
    }

    private static function errorText(string $status, ?string $message): string
    {
        return match ($status) {
            'REQUEST_DENIED' => 'Google từ chối mã này. Kiểm tra mã, đã bật Geocoding API và đã gắn thẻ thanh toán chưa.',
            'OVER_QUERY_LIMIT', 'OVER_DAILY_LIMIT' => 'Đã hết hạn mức tra cứu của Google.',
            'ZERO_RESULTS' => 'Google không tìm thấy địa chỉ cho vị trí này.',
            'INVALID_REQUEST' => 'Tọa độ không hợp lệ.',
            default => 'Google báo lỗi: '.$status.($message ? ' – '.Str::limit($message, 120) : ''),
        };
    }
}
