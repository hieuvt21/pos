<?php

namespace App\Modules\Attendance\Support;

use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\NotifyChannels;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Throwable;

/**
 * Đổi tọa độ thành địa chỉ. Chỉ gọi khi nhân viên bấm ngoài cửa hàng.
 * Nguồn chọn ở Cài đặt chấm công (`address_source`):
 *  - osm (mặc định): OpenStreetMap, miễn phí, không cần mã. Nominatim (chính thức, ghi phường theo tên mới, chậm 1–8 giây),
 *    không trả lời thì thử Photon (komoot, nhanh nhưng chỉ là bản dùng thử). Theo quy định Nominatim: User-Agent riêng,
 *    tối đa 1 lượt/giây, nhớ kết quả, ghi "© OpenStreetMap" nơi hiện địa chỉ.
 *  - google: Google Geocoding API, cần mã (lưu mã hóa ở Setting `attendance_geocode`, không gửi ra trình duyệt) + thẻ thanh toán.
 *  - off: không tra.
 * Cùng một chỗ (làm tròn ~10 m) nhớ 30 ngày. Lỗi / hết hạn mức thì trả null, không chặn chấm công.
 */
final class Geocoder
{
    public const OSM = 'osm';

    public const GOOGLE = 'google';

    public const OFF = 'off';

    public const SOURCES = [self::OSM, self::GOOGLE, self::OFF];

    private const KEY = 'attendance_geocode';

    private const GOOGLE_URL = 'https://maps.googleapis.com/maps/api/geocode/json';

    private const NOMINATIM_URL = 'https://nominatim.openstreetmap.org/reverse';

    private const PHOTON_URL = 'https://photon.komoot.io/reverse';

    public static function source(): string
    {
        return AttendanceSettings::get()['address_source'];
    }

    /** Có tra địa chỉ không (OpenStreetMap luôn được; Google cần mã). */
    public static function enabled(): bool
    {
        return match (self::source()) {
            self::OSM => true,
            self::GOOGLE => self::hasKey(),
            default => false,
        };
    }

    /** Ghi nguồn cạnh địa chỉ (điều kiện dùng miễn phí của OpenStreetMap). */
    public static function credit(): ?string
    {
        return self::source() === self::OSM ? 'OpenStreetMap' : null;
    }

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

    /** Địa chỉ đã tra trước đó cho chỗ này (không gọi ra ngoài). */
    public static function cached(?float $lat, ?float $lng): ?string
    {
        $hit = $lat === null || $lng === null ? null : Cache::get(self::cacheKey($lat, $lng));

        return is_string($hit) ? $hit : null;
    }

    /** Địa chỉ của tọa độ theo nguồn đang chọn; null nếu tắt, chưa có mã hoặc tra lỗi. */
    public static function lookup(?float $lat, ?float $lng): ?string
    {
        if ($lat === null || $lng === null || ! self::enabled()) {
            return null;
        }
        if (($hit = self::cached($lat, $lng)) !== null) {
            return $hit;
        }
        $address = self::source() === self::GOOGLE
            ? self::google($lat, $lng, (string) self::apiKey(), 5)['address']
            : self::osm($lat, $lng)['address'];
        if ($address !== null) {
            Cache::put(self::cacheKey($lat, $lng), $address, now()->addDays(30));
        }

        return $address;
    }

    /**
     * Nút "Thử tra" ở trang Cài đặt: tra thật (không dùng bộ nhớ), báo nguồn nào trả lời và mất bao lâu.
     * Chạy trên máy chủ nên cho biết mạng của hosting có gọi được dịch vụ không.
     *
     * @return array{ok: bool, message: string}
     */
    public static function test(float $lat, float $lng, ?string $source = null, ?string $key = null): array
    {
        $source ??= self::source();
        if ($source === self::GOOGLE) {
            $key ??= self::apiKey();
            if (! $key) {
                return ['ok' => false, 'message' => 'Chưa nhập mã Google Maps.'];
            }
            $r = self::timed(fn () => self::google($lat, $lng, $key, 8));

            return $r['address'] !== null
                ? ['ok' => true, 'message' => 'Google Maps tra được ('.$r['time'].'): '.$r['address']]
                : ['ok' => false, 'message' => (string) $r['error']];
        }
        if ($source !== self::OSM) {
            return ['ok' => false, 'message' => 'Đang tắt tra địa chỉ.'];
        }

        $n = self::timed(fn () => self::nominatim($lat, $lng, 10));
        if ($n['address'] !== null) {
            return ['ok' => true, 'message' => 'OpenStreetMap (Nominatim) tra được ('.$n['time'].'): '.$n['address']];
        }
        $p = self::timed(fn () => self::photon($lat, $lng, 6));

        return $p['address'] !== null
            ? ['ok' => true, 'message' => 'Nominatim: '.$n['error'].' Dùng dự phòng Photon tra được ('.$p['time'].'): '.$p['address']]
            : ['ok' => false, 'message' => 'Nominatim: '.$n['error'].' Photon: '.$p['error']];
    }

    /** @return array{address: ?string, error: ?string} */
    private static function osm(float $lat, float $lng): array
    {
        $r = self::nominatim($lat, $lng, 10);

        return $r['address'] !== null ? $r : self::photon($lat, $lng, 6);
    }

    /** @return array{address: ?string, error: ?string} */
    private static function nominatim(float $lat, float $lng, int $timeout): array
    {
        self::pace();
        try {
            $res = self::http($timeout)->get(self::NOMINATIM_URL, [
                'format' => 'jsonv2',
                'lat' => $lat,
                'lon' => $lng,
                'zoom' => 18,
                'accept-language' => 'vi',
            ]);
            if (! $res->successful()) {
                return ['address' => null, 'error' => self::httpError($res->status())];
            }
            $name = trim((string) ($res->json('display_name') ?? ''));

            return $name !== ''
                ? ['address' => self::cleanOsm($name), 'error' => null]
                : ['address' => null, 'error' => 'Không tìm thấy địa chỉ cho vị trí này.'];
        } catch (Throwable) {
            return ['address' => null, 'error' => 'Không kết nối được (mạng chặn hoặc quá '.$timeout.' giây).'];
        }
    }

    /** @return array{address: ?string, error: ?string} */
    private static function photon(float $lat, float $lng, int $timeout): array
    {
        try {
            $res = self::http($timeout)->get(self::PHOTON_URL, ['lat' => $lat, 'lon' => $lng, 'limit' => 1]);
            if (! $res->successful()) {
                return ['address' => null, 'error' => self::httpError($res->status())];
            }
            $p = $res->json('features.0.properties');
            if (! is_array($p)) {
                return ['address' => null, 'error' => 'Không tìm thấy địa chỉ cho vị trí này.'];
            }
            $street = trim(($p['housenumber'] ?? '').' '.($p['street'] ?? ''));
            $parts = [
                ($p['name'] ?? null) !== ($p['street'] ?? null) ? ($p['name'] ?? null) : null,
                $street,
                $p['locality'] ?? null,
                $p['district'] ?? null,
                $p['city'] ?? ($p['county'] ?? null),
                empty($p['city']) ? ($p['state'] ?? null) : null,
            ];

            return ['address' => self::cleanOsm(implode(', ', array_filter($parts, fn ($v) => trim((string) $v) !== ''))) ?: null, 'error' => null];
        } catch (Throwable) {
            return ['address' => null, 'error' => 'Không kết nối được (mạng chặn hoặc quá '.$timeout.' giây).'];
        }
    }

    /** @return array{address: ?string, error: ?string} */
    private static function google(float $lat, float $lng, string $key, int $timeout): array
    {
        try {
            $res = Http::timeout($timeout)->connectTimeout(min(3, $timeout))->get(self::GOOGLE_URL, [
                'latlng' => $lat.','.$lng,
                'language' => 'vi',
                'key' => $key,
            ]);
            $data = $res->json() ?? [];
            $status = $data['status'] ?? 'HTTP_'.$res->status();
            if ($status !== 'OK') {
                return ['address' => null, 'error' => self::googleError($status, $data['error_message'] ?? null)];
            }
            foreach ($data['results'] ?? [] as $r) {
                if (! in_array('plus_code', $r['types'] ?? [], true) && ! empty($r['formatted_address'])) {
                    return ['address' => self::clean($r['formatted_address']), 'error' => null];
                }
            }

            return ['address' => null, 'error' => 'Google không tìm thấy địa chỉ cho vị trí này.'];
        } catch (Throwable) {
            return ['address' => null, 'error' => 'Không kết nối được Google Maps.'];
        }
    }

    /** Gửi kèm tên app (quy định của Nominatim: không dùng User-Agent mặc định của thư viện). */
    private static function http(int $timeout): PendingRequest
    {
        $site = parse_url((string) config('app.url'), PHP_URL_HOST);

        return Http::timeout($timeout)->connectTimeout(min(4, $timeout))->acceptJson()
            ->withUserAgent('POS-ChamCong/1.0'.($site ? ' (+https://'.$site.')' : ''));
    }

    /** Nominatim cho tối đa 1 lượt/giây: lượt sau trong cùng giây thì chờ. Khóa 2 giây vì bộ nhớ đệm tính theo giây chẵn (khóa 1 giây có khi hết hạn sớm). */
    private static function pace(): void
    {
        if (! Cache::add('attendance.geo.osm.pace', 1, 2)) {
            Sleep::for(1100)->milliseconds();
            Cache::put('attendance.geo.osm.pace', 1, 2);
        }
    }

    /**
     * Gọn địa chỉ OpenStreetMap: bỏ mã bưu chính và "Việt Nam", ghép số nhà với tên đường.
     * "79, Phố Đinh Tiên Hoàng, Phường Hoàn Kiếm, Hà Nội, 10140, Việt Nam" -> "79 Phố Đinh Tiên Hoàng, Phường Hoàn Kiếm, Hà Nội".
     */
    private static function cleanOsm(string $address): string
    {
        $out = [];
        $number = null;
        foreach (array_map('trim', explode(',', $address)) as $part) {
            if ($part === '' || preg_match('/^(Việt Nam|Vietnam)$/iu', $part) || preg_match('/^\d{5,6}$/', $part)) {
                continue;
            }
            if (preg_match('/^\d+[A-Za-z]?([\/\-]\d+[A-Za-z]?)*$/', $part)) {
                $number = $part; // số nhà đứng riêng: ghép vào phần sau (tên đường)

                continue;
            }
            $part = $number !== null ? $number.' '.$part : $part;
            $number = null;
            if (end($out) !== $part) {
                $out[] = $part;
            }
        }

        return Str::limit(implode(', ', $out), 250, '');
    }

    /** "12 Lê Lợi, Bến Nghé, Quận 1, Hồ Chí Minh 700000, Việt Nam" -> "12 Lê Lợi, Bến Nghé, Quận 1, Hồ Chí Minh". */
    private static function clean(string $address): string
    {
        $address = preg_replace('/,\s*(Việt Nam|Vietnam)$/u', '', trim($address));
        $address = preg_replace('/\s+\d{5,6}$/', '', (string) $address);

        return Str::limit((string) $address, 250, '');
    }

    /** @return array{address: ?string, error: ?string, time: string} */
    private static function timed(callable $fn): array
    {
        $start = microtime(true);
        $r = $fn();

        return $r + ['time' => str_replace('.', ',', (string) round(microtime(true) - $start, 1)).' giây'];
    }

    private static function cacheKey(float $lat, float $lng): string
    {
        return 'attendance.geo.'.round($lat, 4).','.round($lng, 4);
    }

    private static function httpError(int $status): string
    {
        return match (true) {
            $status === 403 => 'Dịch vụ từ chối (mã 403).',
            $status === 429 => 'Tra quá nhiều, dịch vụ tạm chặn (mã 429).',
            $status >= 500 => 'Dịch vụ đang lỗi (mã '.$status.').',
            default => 'Lỗi mã '.$status.'.',
        };
    }

    private static function googleError(string $status, ?string $message): string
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
