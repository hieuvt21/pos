<?php

namespace App\Modules\Core\Http\Middleware;

use App\Modules\Core\Support\TempPassword;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chặn mọi trang (trừ đổi mật khẩu và đăng xuất) cho tới khi người dùng đổi mật khẩu lần đầu. Mật khẩu tạm quá 24 giờ thì
 * thoát luôn. Chỉ dành cho nhân viên; khách có `Portal\Http\Middleware\PortalAccess`.
 */
class EnsurePasswordIsChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->routeIs('portal.*') ? null : $request->user('web');

        if (! $user || ! $user->must_change_password || $request->routeIs('logout')) {
            return $next($request);
        }

        if (TempPassword::expired($user)) {
            Auth::guard('web')->logoutCurrentDevice();

            return redirect()->route('login')->with('error', TempPassword::expiredMessage());
        }

        return $request->routeIs('password.force', 'password.update') ? $next($request) : redirect()->route('password.force');
    }
}
