<?php

namespace App\Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Giữ đăng nhập "vĩnh viễn" cho tới khi bấm Đăng xuất.
 *
 * Mỗi ngày (lần đầu mở app trong ngày) gửi lại cookie ghi nhớ đăng nhập với hạn 400 ngày
 * (trình duyệt không cho dài hơn), nên còn dùng app là cookie không bao giờ hết hạn.
 * Cookie luôn tạo mới từ dữ liệu hiện tại của người dùng, nên đổi mật khẩu xong vẫn giữ đăng nhập trên máy đang dùng.
 */
class KeepLoginAlive
{
    /** 400 ngày, đúng mức tối đa trình duyệt cho phép. */
    public const MINUTES = 400 * 24 * 60;

    /** Khoá session ghi ngày đã gửi lại cookie. */
    public const SESSION_KEY = 'remember_cookie_refreshed_on';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Chạy sau controller: thấy được trạng thái mới nhất (vừa đăng nhập, vừa đăng xuất, vừa đổi mật khẩu)
        if (! $request->hasSession()) {
            return $response;
        }

        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');
        $user = $guard->user();
        if (! $user) {
            return $response;
        }

        if (empty($user->getRememberToken())) {
            $guard->getProvider()->updateRememberToken($user, Str::random(60));
        }

        $name = $guard->getRecallerName();
        $value = $user->getAuthIdentifier().'|'.$user->getRememberToken().'|'.$guard->hashPasswordForCookie($user->getAuthPassword());
        $today = now()->toDateString();

        if ($request->cookies->get($name) === $value && $request->session()->get(self::SESSION_KEY) === $today) {
            return $response;
        }

        Cookie::queue(Cookie::make($name, $value, self::MINUTES));
        $request->session()->put(self::SESSION_KEY, $today);

        return $response;
    }
}
