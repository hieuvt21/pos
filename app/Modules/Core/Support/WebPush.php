<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use OpenSSLAsymmetricKey;
use RuntimeException;
use Throwable;

/**
 * Gửi thông báo đẩy (Web Push, RFC 8030/8291/8292) chỉ bằng OpenSSL của PHP, không cần thư viện ngoài.
 * Khóa VAPID tạo một lần, lưu ở Setting `webpush` (khóa riêng mã hóa bằng APP_KEY).
 */
final class WebPush
{
    private const SETTING = 'webpush';

    /** Tiền tố DER của khóa công khai P-256 dạng SubjectPublicKeyInfo (ghép với 65 byte khóa thô). */
    private const P256_SPKI_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    /** Khóa công khai VAPID (base64url) để trình duyệt đăng ký nhận thông báo. */
    public static function publicKey(): string
    {
        return self::keys()['public'];
    }

    /**
     * Gửi một thông báo tới một máy.
     *
     * @param  array<string, mixed>  $payload  {title, body, url, tag}
     * @return string 'ok' | 'gone' (máy đã hủy đăng ký, nên xóa) | 'error'
     */
    public static function send(string $endpoint, string $p256dh, string $auth, array $payload, int $ttl = 86400): string
    {
        try {
            $body = self::encrypt(
                (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                self::b64d($p256dh),
                self::b64d($auth),
            );
            $parts = parse_url($endpoint);
            $audience = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : '');

            $response = Http::timeout(8)
                ->withHeaders([
                    'TTL' => (string) $ttl,
                    'Urgency' => 'high',
                    'Content-Encoding' => 'aes128gcm',
                    'Authorization' => 'vapid t='.self::vapidToken($audience).', k='.self::publicKey(),
                ])
                ->withBody($body, 'application/octet-stream')
                ->post($endpoint);
        } catch (Throwable $e) {
            Log::warning('Web Push: không gửi được', ['error' => $e->getMessage()]);

            return 'error';
        }

        if ($response->successful()) {
            return 'ok';
        }
        if (in_array($response->status(), [404, 410], true)) {
            return 'gone';
        }
        Log::warning('Web Push: máy chủ đẩy từ chối', ['status' => $response->status(), 'body' => mb_substr($response->body(), 0, 300)]);

        return 'error';
    }

    /**
     * Mã hóa nội dung theo RFC 8291 (aes128gcm), một bản ghi.
     *
     * @param  string  $uaPublic  khóa công khai của trình duyệt (65 byte thô)
     * @param  string  $authSecret  16 byte
     */
    public static function encrypt(string $plaintext, string $uaPublic, string $authSecret): string
    {
        if (strlen($uaPublic) !== 65 || strlen($authSecret) < 16) {
            throw new RuntimeException('Khóa đăng ký thông báo không hợp lệ.');
        }

        $local = self::newKey();
        $localPublic = self::rawPublic($local);
        $shared = openssl_pkey_derive(self::publicKeyFromRaw($uaPublic), $local, 32);
        if ($shared === false) {
            throw new RuntimeException('Không tạo được khóa chung.');
        }

        $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0".$uaPublic.$localPublic, $authSecret);
        $salt = random_bytes(16);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);

        $tag = '';
        $cipher = openssl_encrypt($plaintext."\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);
        if ($cipher === false) {
            throw new RuntimeException('Không mã hóa được nội dung.');
        }

        return $salt.pack('N', 4096).chr(65).$localPublic.$cipher.$tag;
    }

    /** Khóa công khai OpenSSL từ 65 byte khóa P-256 thô. */
    public static function publicKeyFromRaw(string $raw): OpenSSLAsymmetricKey
    {
        $pem = "-----BEGIN PUBLIC KEY-----\n"
            .chunk_split(base64_encode(hex2bin(self::P256_SPKI_PREFIX).$raw), 64, "\n")
            ."-----END PUBLIC KEY-----\n";
        $key = openssl_pkey_get_public($pem);
        if ($key === false) {
            throw new RuntimeException('Khóa công khai không hợp lệ.');
        }

        return $key;
    }

    /** 65 byte khóa công khai thô (0x04 || X || Y) của một khóa EC. */
    public static function rawPublic(OpenSSLAsymmetricKey $key): string
    {
        $ec = openssl_pkey_get_details($key)['ec'] ?? null;
        if (! $ec) {
            throw new RuntimeException('Không đọc được khóa EC.');
        }

        return "\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
    }

    /** Tạo khóa P-256 mới. Kèm file cấu hình tối thiểu vì PHP trên Windows thường thiếu openssl.cnf. */
    public static function newKey(): OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC] + self::opensslOptions());
        if ($key === false) {
            throw new RuntimeException('Máy chủ không tạo được khóa mã hóa (OpenSSL).');
        }

        return $key;
    }

    public static function b64(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function b64d(string $text): string
    {
        $text = strtr(trim($text), '-_', '+/');

        return (string) base64_decode($text.str_repeat('=', (4 - strlen($text) % 4) % 4), true);
    }

    /** JWT ES256 của VAPID cho một máy chủ đẩy. */
    private static function vapidToken(string $audience): string
    {
        $input = self::b64((string) json_encode(['typ' => 'JWT', 'alg' => 'ES256']))
            .'.'.self::b64((string) json_encode(['aud' => $audience, 'exp' => time() + 12 * 3600, 'sub' => self::subject()], JSON_UNESCAPED_SLASHES));

        $private = openssl_pkey_get_private(Crypt::decryptString(self::keys()['private']));
        if ($private === false || ! openssl_sign($input, $der, $private, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Không ký được VAPID.');
        }

        return $input.'.'.self::b64(self::derToRaw($der));
    }

    /** Địa chỉ liên hệ bắt buộc của VAPID: dùng APP_URL nếu là https, không thì một địa chỉ mailto. */
    private static function subject(): string
    {
        $url = (string) config('app.url');

        return str_starts_with($url, 'https://') ? $url : 'mailto:noreply@'.(parse_url($url, PHP_URL_HOST) ?: 'localhost');
    }

    /** @return array{public: string, private: string} */
    private static function keys(): array
    {
        $keys = Setting::json(self::SETTING, ['public' => null, 'private' => null]);
        if ($keys['public'] && $keys['private']) {
            return $keys;
        }

        // Tạo một lần; khóa lại để hai yêu cầu cùng lúc không tạo hai cặp khóa khác nhau
        return Cache::lock('webpush.keys', 10)->block(5, function () {
            $keys = Setting::json(self::SETTING, ['public' => null, 'private' => null]);
            if ($keys['public'] && $keys['private']) {
                return $keys;
            }
            $key = self::newKey();
            if (! openssl_pkey_export($key, $pem, null, self::opensslOptions())) {
                throw new RuntimeException('Không lưu được khóa VAPID.');
            }
            $keys = ['public' => self::b64(self::rawPublic($key)), 'private' => Crypt::encryptString($pem)];
            Setting::putJson(self::SETTING, $keys);

            return $keys;
        });
    }

    /** Chữ ký DER (ASN.1) -> 64 byte r || s mà JWT ES256 yêu cầu. */
    private static function derToRaw(string $der): string
    {
        $pos = 2;
        if (ord($der[1]) & 0x80) {
            $pos += ord($der[1]) & 0x7F;
        }
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            $pos++; // 0x02 (INTEGER)
            $len = ord($der[$pos]);
            $pos++;
            $int = ltrim(substr($der, $pos, $len), "\0");
            $pos += $len;
            $out .= str_pad($int, 32, "\0", STR_PAD_LEFT);
        }

        return $out;
    }

    /** @return array{config: string} */
    private static function opensslOptions(): array
    {
        return ['config' => __DIR__.DIRECTORY_SEPARATOR.'openssl.cnf'];
    }
}
