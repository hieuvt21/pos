<?php

namespace App\Modules\Core\Support;

use Closure;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

/**
 * Gửi email thông báo bằng SMTP do cửa hàng tự nhập (mặc định Gmail + Mật khẩu ứng dụng),
 * dựng mailer tại chỗ nên không cần sửa .env. Lỗi ném RuntimeException với câu tiếng Việt.
 */
final class MailSender
{
    /** Chỉ dùng trong test: thay việc gửi thật. fn(array $cfg, list<string> $to, string $subject, string $html) */
    public static ?Closure $fake = null;

    /**
     * @param  array{host: string, port: int, username: string, from_name: string}  $cfg
     * @param  list<string>  $to
     */
    public static function send(array $cfg, string $password, array $to, string $subject, string $html): void
    {
        if (self::$fake) {
            (self::$fake)($cfg, $to, $subject, $html);

            return;
        }

        try {
            Mail::build([
                'transport' => 'smtp',
                'host' => $cfg['host'],
                'port' => (int) $cfg['port'],
                'username' => $cfg['username'],
                'password' => $password,
                'timeout' => 10,
            ])->html($html, function ($message) use ($cfg, $to, $subject) {
                $message->from($cfg['username'], $cfg['from_name'] ?: null)->to($to)->subject($subject);
            });
        } catch (Throwable $e) {
            $raw = $e->getMessage();
            throw new RuntimeException(match (true) {
                str_contains($raw, '535'), str_contains($raw, 'Username and Password not accepted'), str_contains($raw, 'authenticate') => 'Sai email hoặc mật khẩu. Gmail cần "Mật khẩu ứng dụng" (16 ký tự), không dùng mật khẩu đăng nhập thường.',
                str_contains($raw, 'Connection could not be established'), str_contains($raw, 'timed out'), str_contains($raw, 'Connection refused') => 'Không kết nối được máy chủ thư '.$cfg['host'].':'.$cfg['port'].'. Hosting có thể chặn cổng gửi thư, thử cổng 465 hoặc 587.',
                default => 'Gửi email lỗi: '.mb_substr($raw, 0, 200),
            }, 0, $e);
        }
    }
}
