<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Models\NotificationDelivery;
use App\Modules\Core\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Kênh thông báo của cửa hàng: App (chuông + đẩy về máy), Telegram (một nhóm/chat), Email (SMTP, mặc định Gmail).
 * Cài đặt ở setting `notify` (JSON); mã bot và mật khẩu email mã hóa bằng Crypt, không trả ra trình duyệt.
 * Bảng `types` chọn loại thông báo nào đi kênh nào (loại do module khai báo ở module.php, khóa `notifications`).
 */
final class NotifyChannels
{
    public const KEY = 'notify';

    public const CHANNELS = ['app', 'telegram', 'email'];

    /** Kênh gửi ra ngoài app (ghi nhật ký `notification_deliveries`). */
    public const EXTERNAL = ['telegram', 'email'];

    public const LABELS = ['app' => 'App', 'telegram' => 'Telegram', 'email' => 'Email'];

    /** Mặc định khi loại thông báo chưa được chỉnh: chỉ gửi trong app. */
    public const DEFAULT_ROUTE = ['app' => true, 'telegram' => false, 'email' => false];

    /** Số lần gửi tối đa của một tin (kể cả bấm Gửi lại). */
    public const MAX_ATTEMPTS = 5;

    /**
     * Cài đặt đầy đủ (mã bí mật còn mã hóa).
     *
     * @return array{telegram: array<string, mixed>, email: array<string, mixed>, types: array<string, array<string, bool>>}
     */
    public static function config(): array
    {
        $c = Setting::json(self::KEY, []);

        return [
            'telegram' => array_replace(
                ['enabled' => false, 'token' => null, 'bot' => '', 'chat_id' => '', 'chat_title' => ''],
                is_array($c['telegram'] ?? null) ? $c['telegram'] : [],
            ),
            'email' => array_replace(
                ['enabled' => false, 'host' => 'smtp.gmail.com', 'port' => 587, 'username' => '', 'password' => null, 'from_name' => '', 'to' => []],
                is_array($c['email'] ?? null) ? $c['email'] : [],
            ),
            'types' => is_array($c['types'] ?? null) ? $c['types'] : [],
        ];
    }

    /** @param  array<string, mixed>  $config */
    public static function save(array $config): void
    {
        Setting::putJson(self::KEY, $config);
    }

    public static function encrypt(string $value): string
    {
        return Crypt::encryptString($value);
    }

    /** Giải mã mã bí mật; APP_KEY đổi hoặc dữ liệu hỏng thì coi như chưa nhập. */
    public static function decrypt(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        try {
            return Crypt::decryptString($value);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Loại thông báo này đi những kênh nào (theo bảng chọn; chưa chỉnh thì chỉ App).
     *
     * @return array{app: bool, telegram: bool, email: bool}
     */
    public static function route(string $type, ?array $config = null): array
    {
        $t = ($config ?? self::config())['types'][$type] ?? [];
        $out = [];
        foreach (self::DEFAULT_ROUTE as $channel => $default) {
            $out[$channel] = (bool) ($t[$channel] ?? $default);
        }

        return $out;
    }

    /** Kênh ngoài đã bật và đủ thông tin để gửi. */
    public static function ready(string $channel, ?array $config = null): bool
    {
        $config ??= self::config();

        return match ($channel) {
            'telegram' => $config['telegram']['enabled'] && $config['telegram']['chat_id'] !== '' && self::decrypt($config['telegram']['token']) !== null,
            'email' => $config['email']['enabled'] && $config['email']['username'] !== '' && self::decrypt($config['email']['password']) !== null,
            default => false,
        };
    }

    /**
     * Ghi nhật ký (chờ gửi) cho từng kênh ngoài mà loại này được chọn. Trả về id để gửi sau khi trả trang.
     *
     * @return list<int>
     */
    public static function queue(string $type, string $title, ?string $body, ?string $url): array
    {
        $config = self::config();
        $route = self::route($type, $config);
        $url = $url !== null && $url !== '' ? Str::limit(url($url), 300, '') : null;

        $ids = [];
        foreach (self::EXTERNAL as $channel) {
            if ($route[$channel] && self::ready($channel, $config)) {
                $ids[] = NotificationDelivery::create([
                    'channel' => $channel,
                    'type' => $type,
                    'title' => $title,
                    'body' => $body,
                    'url' => $url,
                    'status' => NotificationDelivery::PENDING,
                    'created_at' => now(),
                ])->id;
            }
        }

        return $ids;
    }

    /**
     * Gửi các tin đã ghi nhật ký. Lỗi chỉ ghi vào nhật ký, không làm hỏng thao tác chính.
     *
     * @param  list<int>  $ids
     */
    public static function deliver(array $ids): void
    {
        foreach (NotificationDelivery::whereIn('id', $ids)->get() as $delivery) {
            self::attempt($delivery);
        }
    }

    /** Gửi một tin; trả về true nếu thành công. */
    public static function attempt(NotificationDelivery $delivery): bool
    {
        $delivery->attempts++;
        try {
            self::sendTo($delivery->channel, $delivery->title, $delivery->body, $delivery->url);
            $delivery->forceFill(['status' => NotificationDelivery::SENT, 'error' => null, 'sent_at' => now()])->save();

            return true;
        } catch (Throwable $e) {
            if (! $e instanceof RuntimeException) {
                report($e);
            }
            $delivery->forceFill(['status' => NotificationDelivery::FAILED, 'error' => Str::limit($e->getMessage(), 300, '')])->save();

            return false;
        }
    }

    /**
     * Gửi ngay một tin qua kênh (dùng cho gửi thật và nút "Gửi thử"). Lỗi ném RuntimeException tiếng Việt.
     *
     * @param  array<string, mixed>|null  $config  cài đặt dùng để gửi (mặc định: đã lưu)
     */
    public static function sendTo(string $channel, string $title, ?string $body, ?string $url, ?array $config = null): void
    {
        $config ??= self::config();
        $shop = Setting::storeInfo()['name'] ?: Setting::branding()['name'];

        if ($channel === 'telegram') {
            $c = $config['telegram'];
            $token = self::decrypt($c['token']) ?? throw new RuntimeException('Chưa nhập mã bot Telegram.');
            if ($c['chat_id'] === '') {
                throw new RuntimeException('Chưa chọn nhóm / chat Telegram nhận thông báo.');
            }
            $e = fn (?string $s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html = '<b>'.$e($title).'</b>'
                .($body ? "\n".$e($body) : '')
                .($url ? "\n".'<a href="'.$e($url).'">Mở trong app</a>' : '')
                ."\n<i>".$e($shop).'</i>';

            $newChatId = TelegramBot::send($token, (string) $c['chat_id'], $html);
            if ($newChatId !== null) {
                $saved = self::config();
                $saved['telegram']['chat_id'] = $newChatId;
                self::save($saved);
            }

            return;
        }

        if ($channel === 'email') {
            $c = $config['email'];
            $password = self::decrypt($c['password']) ?? throw new RuntimeException('Chưa nhập mật khẩu email.');
            if ($c['username'] === '') {
                throw new RuntimeException('Chưa nhập địa chỉ email gửi.');
            }
            $to = $c['to'] !== [] ? array_values($c['to']) : [$c['username']];
            $e = fn (?string $s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html = '<div style="font-family:Arial,sans-serif;font-size:15px;color:#1f2937;line-height:1.5">'
                .'<p style="margin:0 0 8px;font-size:17px"><strong>'.$e($title).'</strong></p>'
                .($body ? '<p style="margin:0 0 12px">'.nl2br($e($body)).'</p>' : '')
                .($url ? '<p style="margin:0 0 12px"><a href="'.$e($url).'">Mở trong app</a></p>' : '')
                .'<p style="margin:16px 0 0;font-size:12px;color:#6b7280">'.$e($shop).' · thông báo tự động</p></div>';

            MailSender::send($c, $password, $to, '['.$shop.'] '.$title, $html);

            return;
        }

        throw new RuntimeException('Kênh không hỗ trợ.');
    }

    /** Xóa nhật ký cũ hơn 60 ngày. */
    public static function prune(): void
    {
        NotificationDelivery::where('created_at', '<', now()->subDays(60))->delete();
    }
}
