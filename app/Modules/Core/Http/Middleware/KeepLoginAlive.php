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
 * Giữ đăng nhập "vĩnh viễn" cho tới khi bấm Đăng xuất (nhân viên, và khách ở trang khách hàng `portal.*`).
 *
 * Mỗi ngày (lần đầu mở app trong ngày) gửi lại cookie ghi nhớ đăng nhập với hạn 400 ngày
 * (trình duyệt không cho dài hơn), nên còn dùng app là cookie không bao giờ hết hạn.
 * Cookie luôn tạo mới từ dữ liệu hiện tại của người dùng, nên đổi mật khẩu xong vẫn giữ đăng nhập trên máy đang dùng.
 */
class KeepLoginAlive
{
    /** 400 ngày, đúng mức tối đa trình duyệt cho phép. */
    public const MINUTES = 400 * 24 * 60;

    /** Khoá session ghi ngày đã gửi lại cookie (của khách thêm đuôi `_customer`). */
    public const SESSION_KEY = 'remember_cookie_refreshed_on';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Chạy sau controller: thấy được trạng thái mới nhất (vừa đăng nhập, vừa đăng xuất, vừa đổi mật khẩu)
        if ($request->hasSession()) {
            $this->refresh($request, $request->routeIs('portal.*') ? 'customer' : 'web');
        }

        return $response;
    }

    private function refresh(Request $request, string $name): void
    {
        /** @var SessionGuard $guard */
        $guard = Auth::guard($name);
        $user = $guard->user();
        if (! $user) {
            return;
        }

        if (empty($user->getRememberToken())) {
            $guard->getProvider()->updateRememberToken($user, Str::random(60));
        }

        $cookie = $guard->getRecallerName();
        $value = $user->getAuthIdentifier().'|'.$user->getRememberToken().'|'.$guard->hashPasswordForCookie($user->getAuthPassword());
        $today = now()->toDateString();
        $key = self::SESSION_KEY.($name === 'web' ? '' : '_'.$name);

        if ($request->cookies->get($cookie) === $value && $request->session()->get($key) === $today) {
            return;
        }

        Cookie::queue(Cookie::make($cookie, $value, self::MINUTES));
        $request->session()->put($key, $today);
    }
}
