<?php

namespace App\Modules\Core\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Hỏi mật khẩu trước thao tác quan trọng (quyết định #124). Người đang thao tác nhập mật khẩu của chính mình.
 *
 * - Luôn hỏi (xóa dữ liệu, tạo / xóa dữ liệu mẫu): ô mật khẩu nằm ngay trong hộp xác nhận, gọi `check()`.
 * - Nhớ 10 phút trên máy đó (tải / xóa bản sao lưu, Google Drive, loại cửa hàng, người dùng, vai trò): route gắn
 *   middleware `RequireRecentPassword` hoặc controller gọi `ensure()`; giao diện hỏi qua `usePasswordGate` rồi gửi
 *   `POST /password/confirm`. Nhập đúng ở bất kỳ chỗ nào cũng tính là vừa xác nhận.
 * Sai 5 lần thì khóa 1 phút (theo người dùng, mọi chỗ hỏi mật khẩu dùng chung).
 */
final class PasswordGate
{
    /** Số giây không hỏi lại sau khi nhập đúng. */
    public const WINDOW = 600;

    public const MAX_TRIES = 5;

    public const LOCK_SECONDS = 60;

    /** Khóa lỗi khi chưa xác nhận (giao diện mở hộp hỏi mật khẩu). */
    public const ERROR = 'password_confirm';

    /** Khóa phiên giống Laravel (`Session\Store::passwordConfirmed`). */
    private const SESSION = 'auth.password_confirmed_at';

    /** Kiểm tra mật khẩu của người đang đăng nhập; lỗi gắn vào ô `$field`. Đúng thì mở khung 10 phút. */
    public static function check(Request $request, mixed $password, string $field = 'password'): void
    {
        $user = $request->user();
        $key = 'password-gate:'.$user->getAuthIdentifier();

        if (RateLimiter::tooManyAttempts($key, self::MAX_TRIES)) {
            throw ValidationException::withMessages([$field => 'Nhập sai quá nhiều lần. Thử lại sau '.RateLimiter::availableIn($key).' giây.']);
        }
        if (! is_string($password) || $password === '') {
            throw ValidationException::withMessages([$field => 'Nhập mật khẩu của bạn.']);
        }
        if (! Hash::check($password, (string) $user->getAuthPassword())) {
            RateLimiter::hit($key, self::LOCK_SECONDS);
            $left = self::MAX_TRIES - RateLimiter::attempts($key);

            throw ValidationException::withMessages([$field => $left > 0 && $left <= 2
                ? "Mật khẩu không đúng. Còn {$left} lần thử."
                : 'Mật khẩu không đúng.']);
        }

        RateLimiter::clear($key);
        $request->session()->put(self::SESSION, now()->getTimestamp());
    }

    /** Số giây còn lại của lần xác nhận gần nhất trên máy này (0 = phải hỏi lại). */
    public static function remaining(Request $request): int
    {
        if (! $request->hasSession()) {
            return 0;
        }
        $at = (int) $request->session()->get(self::SESSION, 0);

        return max(0, $at + self::WINDOW - now()->getTimestamp());
    }

    /** Thao tác "nhớ 10 phút": chưa xác nhận thì báo lỗi để giao diện hỏi mật khẩu. */
    public static function ensure(Request $request): void
    {
        if (self::remaining($request) === 0) {
            throw ValidationException::withMessages([self::ERROR => self::message()]);
        }
    }

    public static function message(): string
    {
        return 'Cần nhập mật khẩu của bạn để làm việc này. Bấm lại thao tác để nhập.';
    }
}
