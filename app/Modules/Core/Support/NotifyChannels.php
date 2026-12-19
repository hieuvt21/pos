<?php

namespace App\Modules\Core\Support;

use App\Models\User;
use App\Modules\Core\Models\NotificationDelivery;
use App\Modules\Core\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Kênh thông báo. Hai tầng:
 * - Cửa hàng: nhóm Telegram + email chung (setting `notify`), bảng `types` chọn loại nào đi kênh nào; cột `app` là
 *   công tắc gửi tới nhân viên liên quan (chuông + đẩy, và Telegram / email riêng nếu họ bật).
 * - Từng người: `users.notify_prefs` [loại => {app, telegram, email}] (mặc định chỉ App), `users.telegram_chat_id`.
 * Mã bot và mật khẩu email mã hóa bằng Crypt, không trả ra trình duyệt.
 */
final class NotifyChannels
{
    public const KEY = 'notify';

    public const CHANNELS = ['app', 'telegram', 'email'];

    /** Kênh gửi ra ngoài app (ghi nhật ký `notification_deliveries`). */
    public const EXTERNAL = ['telegram', 'email'];

    public const LABELS = ['app' => 'App', 'telegram' => 'Telegram', 'email' => 'Email'];

    /** Mặc định khi loại thông báo chưa được chỉnh (module có thể khai `defaults` riêng). */
    public const DEFAULT_ROUTE = ['app' => true, 'telegram' => false, 'email' => false];

    /** Mặc định của từng người: chỉ App. */
    public const DEFAULT_USER_ROUTE = ['app' => true, 'telegram' => false, 'email' => false];

    /** Tùy chọn giờ gửi và ngưỡng. */
    public const DEFAULT_OPTIONS = [
        'appointment_digest' => '07:00',   // gửi danh sách lịch hẹn hôm nay
        'appointment_before' => 60,        // nhắc trước giờ hẹn (phút), 0 = tắt
        'package_expiring_time' => '08:00',
        'package_expiring_days' => 7,
        'daily_summary' => '21:00',
        'sale_min_total' => 0,             // chỉ báo đơn hàng từ số tiền này
    ];

    /** Số lần gửi tối đa của một tin (kể cả bấm Gửi lại). */
    public const MAX_ATTEMPTS = 5;

    /**
     * Cài đặt đầy đủ (mã bí mật còn mã hóa).
     *
     * @return array{app: array{enabled: bool}, telegram: array<string, mixed>, email: array<string, mixed>, types: array<string, array<string, bool>>, options: array<string, mixed>, cron_key: string}
     */
    public static function config(): array
    {
        $c = Setting::json(self::KEY, []);

        return [
            // Đẩy thông báo về máy đã bật; tắt thì chuông trong app vẫn ghi
            'app' => ['enabled' => (bool) ($c['app']['enabled'] ?? true)],
            'telegram' => array_replace(
                ['enabled' => false, 'token' => null, 'bot' => '', 'chat_id' => '', 'chat_title' => ''],
                is_array($c['telegram'] ?? null) ? $c['telegram'] : [],
            ),
            'email' => array_replace(
                ['enabled' => false, 'host' => 'smtp.gmail.com', 'port' => 587, 'username' => '', 'password' => null, 'from_name' => '', 'to' => []],
                is_array($c['email'] ?? null) ? $c['email'] : [],
            ),
            'types' => is_array($c['types'] ?? null) ? $c['types'] : [],
            'options' => array_replace(self::DEFAULT_OPTIONS, is_array($c['options'] ?? null) ? $c['options'] : []),
            'cron_key' => is_string($c['cron_key'] ?? null) ? $c['cron_key'] : '',
        ];
    }

    /** @param  array<string, mixed>  $config */
    public static function save(array $config): void
    {
        Setting::putJson(self::KEY, $config);
    }

    /** Cửa hàng có cho đẩy thông báo về máy không (công tắc chung ở Cài đặt > Thông báo > App). */
    public static function pushEnabled(): bool
    {
        return self::config()['app']['enabled'];
    }

    /** @return array<string, mixed> */
    public static function options(): array
    {
        return self::config()['options'];
    }

    /** Khóa bí mật của đường dẫn cron (tự tạo lần đầu). */
    public static function cronKey(): string
    {
        $config = self::config();
        if ($config['cron_key'] === '') {
            $config['cron_key'] = Str::random(32);
            self::save($config);
        }

        return $config['cron_key'];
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
     * Loại thông báo này đi những kênh nào ở tầng cửa hàng (theo bảng chọn; chưa chỉnh thì theo mặc định của loại).
     *
     * @return array{app: bool, telegram: bool, email: bool}
     */
    public static function route(string $type, ?array $config = null): array
    {
        $t = ($config ?? self::config())['types'][$type] ?? [];
        $defaults = array_replace(self::DEFAULT_ROUTE, app(ModuleRegistry::class)->notificationType($type)['defaults'] ?? []);
        $out = [];
        foreach ($defaults as $channel => $default) {
            $out[$channel] = (bool) ($t[$channel] ?? $default);
        }

        return $out;
    }

    /**
     * Kênh riêng một người chọn cho loại này.
     *
     * @param  array<string, mixed>|null  $prefs  `users.notify_prefs`
     * @return array{app: bool, telegram: bool, email: bool}
     */
    public static function userRoute(?array $prefs, string $type): array
    {
        $t = is_array($prefs[$type] ?? null) ? $prefs[$type] : [];
        $out = [];
        foreach (self::DEFAULT_USER_ROUTE as $channel => $default) {
            $out[$channel] = (bool) ($t[$channel] ?? $default);
        }

        return $out;
    }

    /** Mã bot đã lưu (dùng cho cả nhóm và tin riêng). */
    public static function botToken(?array $config = null): ?string
    {
        return self::decrypt(($config ?? self::config())['telegram']['token']);
    }

    /** Đã cài máy chủ gửi thư (dùng cho cả email chung và email riêng). */
    public static function mailReady(?array $config = null): bool
    {
        $c = ($config ?? self::config())['email'];

        return $c['username'] !== '' && self::decrypt($c['password']) !== null;
    }

    /** Kênh chung của cửa hàng đã bật và đủ thông tin để gửi. */
    public static function ready(string $channel, ?array $config = null): bool
    {
        $config ??= self::config();

        return match ($channel) {
            'telegram' => $config['telegram']['enabled'] && $config['telegram']['chat_id'] !== '' && self::botToken($config) !== null,
            'email' => $config['email']['enabled'] && self::mailReady($config),
            default => false,
        };
    }

    /**
     * Ghi nhật ký (chờ gửi): kênh chung của cửa hàng theo bảng chọn, và Telegram / email riêng của những người nhận
     * đã bật cho loại này. Trả về id để gửi sau khi trả trang.
     *
     * @param  list<int>  $userIds  người nhận trong app (đã lọc theo cột App của cửa hàng)
     * @return list<int>
     */
    public static function queue(string $type, string $title, ?string $body, ?string $url, array $userIds = []): array
    {
        $config = self::config();
        $route = self::route($type, $config);
        $url = $url !== null && $url !== '' ? Str::limit(url($url), 300, '') : null;
        $rows = [];

        foreach (self::EXTERNAL as $channel) {
            if ($route[$channel] && self::ready($channel, $config)) {
                $rows[] = ['channel' => $channel, 'user_id' => null];
            }
        }

        $hasBot = self::botToken($config) !== null;
        $hasMail = self::mailReady($config);
        if ($userIds !== [] && ($hasBot || $hasMail)) {
            $users = User::whereIn('id', $userIds)->get(['id', 'email', 'telegram_chat_id', 'notify_prefs']);
            foreach ($users as $user) {
                $mine = self::userRoute($user->notify_prefs, $type);
                if ($hasBot && $mine['telegram'] && $user->telegram_chat_id) {
                    $rows[] = ['channel' => 'telegram', 'user_id' => $user->id];
                }
                if ($hasMail && $mine['email'] && $user->email) {
                    $rows[] = ['channel' => 'email', 'user_id' => $user->id];
                }
            }
        }

        $ids = [];
        foreach ($rows as $row) {
            $ids[] = NotificationDelivery::create($row + [
                'type' => $type,
                'title' => $title,
                'body' => $body,
                'url' => $url,
                'status' => NotificationDelivery::PENDING,
                'created_at' => now(),
            ])->id;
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
            $target = null;
            if ($delivery->user_id) {
                $user = User::query()->whereKey($delivery->user_id)->first() ?? throw new RuntimeException('Người nhận không còn.');
                $target = $delivery->channel === 'telegram' ? $user->telegram_chat_id : $user->email;
                if (! $target) {
                    throw new RuntimeException($delivery->channel === 'telegram' ? 'Người nhận đã ngắt kết nối Telegram.' : 'Người nhận chưa có email.');
                }
            }
            self::sendTo($delivery->channel, $delivery->title, $delivery->body, $delivery->url, null, $target);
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
     * @param  string|null  $target  gửi riêng: mã chat Telegram hoặc địa chỉ email của một người (null = nhóm / email chung)
     */
    public static function sendTo(string $channel, string $title, ?string $body, ?string $url, ?array $config = null, ?string $target = null): void
    {
        $config ??= self::config();
        $shop = Setting::storeInfo()['name'] ?: Setting::branding()['name'];
        $e = fn (?string $s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        if ($channel === 'telegram') {
            $c = $config['telegram'];
            $token = self::botToken($config) ?? throw new RuntimeException('Chưa nhập mã bot Telegram.');
            $chatId = $target ?? (string) $c['chat_id'];
            if ($chatId === '') {
                throw new RuntimeException('Chưa chọn nhóm / chat Telegram nhận thông báo.');
            }
            $html = '<b>'.$e($title).'</b>'
                .($body ? "\n".$e($body) : '')
                .($url ? "\n".'<a href="'.$e($url).'">Mở trong app</a>' : '')
                ."\n<i>".$e($shop).'</i>';

            $newChatId = TelegramBot::send($token, $chatId, $html);
            if ($newChatId !== null && $target === null) {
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
            $to = $target !== null ? [$target] : ($c['to'] !== [] ? array_values($c['to']) : [$c['username']]);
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
