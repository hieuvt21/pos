<?php

namespace App\Modules\Core\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Chặn dò mật khẩu ở trang đăng nhập (nhân viên và khách):
 * - một tài khoản từ một nơi: sai 5 lần thì chờ 1 phút;
 * - một nơi (địa chỉ IP) thử nhiều tài khoản: sai 30 lần trong 10 phút thì chờ. Cần vì mật khẩu tạm ai cũng biết (123456).
 */
final class LoginThrottle
{
    public const PER_ACCOUNT = 5;

    public const PER_IP = 30;

    private const IP_SECONDS = 600;

    public function __construct(private readonly string $area, private readonly string $login, private readonly string $ip) {}

    public static function for(Request $request, string $area, string $login): self
    {
        return new self($area, Str::transliterate(Str::lower($login)), (string) $request->ip());
    }

    /** Đang bị khóa thì ném lỗi gắn vào ô `$field`. */
    public function ensureAllowed(string $field): void
    {
        foreach ([[$this->accountKey(), self::PER_ACCOUNT], [$this->ipKey(), self::PER_IP]] as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $seconds = RateLimiter::availableIn($key);
                $wait = $seconds > 90 ? ceil($seconds / 60).' phút' : $seconds.' giây';

                throw ValidationException::withMessages([$field => "Đăng nhập sai quá nhiều lần. Vui lòng thử lại sau {$wait}."]);
            }
        }
    }

    public function failed(): void
    {
        RateLimiter::hit($this->accountKey());
        RateLimiter::hit($this->ipKey(), self::IP_SECONDS);
    }

    /** Đăng nhập đúng: xóa số lần sai của tài khoản này (số lần sai của cả IP vẫn đếm tiếp). */
    public function passed(): void
    {
        RateLimiter::clear($this->accountKey());
    }

    private function accountKey(): string
    {
        return "login:{$this->area}:{$this->login}|{$this->ip}";
    }

    private function ipKey(): string
    {
        return "login-ip:{$this->area}:{$this->ip}";
    }
}
