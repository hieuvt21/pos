<?php

namespace App\Modules\Core\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Dấu đăng nhập: thoát mọi máy đang dùng một tài khoản (nhân viên hoặc khách).
 *
 * Mỗi tài khoản có cột `login_stamp`; lúc đăng nhập chép vào phiên (sự kiện Login, kể cả vào bằng cookie ghi nhớ).
 * `rotate()` đổi dấu và mã ghi nhớ: phiên cũ không khớp dấu, cookie cũ không khớp mã, nên máy nào cũng phải đăng nhập lại
 * (middleware `CheckLoginStamp`). Chỉ đổi khi người khác đặt lại mật khẩu hoặc tắt đăng nhập; tự đổi mật khẩu thì giữ nguyên.
 */
final class LoginStamp
{
    private const SESSION = 'login_stamp.';

    /** Ghi dấu vào phiên vừa đăng nhập. */
    public static function remember(string $guard, Authenticatable $account): void
    {
        if (request()->hasSession()) {
            request()->session()->put(self::SESSION.$guard, self::of($account));
        }
    }

    public static function valid(Request $request, string $guard, Authenticatable $account): bool
    {
        // Phiên có trước khi có cột này: cả hai đều trống nên vẫn khớp
        return ! $request->hasSession() || (string) $request->session()->get(self::SESSION.$guard, '') === self::of($account);
    }

    /** Thoát mọi máy đang đăng nhập tài khoản này. Chỉ gán giá trị, người gọi tự `save()`. */
    public static function rotate(Authenticatable&Model $account): void
    {
        $account->forceFill(['login_stamp' => Str::random(20), 'remember_token' => Str::random(60)]);
    }

    private static function of(Authenticatable $account): string
    {
        return $account instanceof Model ? (string) $account->getAttribute('login_stamp') : '';
    }
}
