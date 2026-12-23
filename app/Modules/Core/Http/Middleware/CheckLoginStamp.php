<?php

namespace App\Modules\Core\Http\Middleware;

use App\Modules\Core\Support\LoginStamp;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Mật khẩu vừa được người khác đặt lại (hoặc vừa bị tắt đăng nhập): thoát phiên cũ, đưa về trang đăng nhập (xem `LoginStamp`). */
class CheckLoginStamp
{
    public function handle(Request $request, Closure $next): Response
    {
        $portal = $request->routeIs('portal.*');
        $guard = $portal ? 'customer' : 'web';
        $account = Auth::guard($guard)->user();

        if (! $account || LoginStamp::valid($request, $guard, $account)) {
            return $next($request);
        }

        Auth::guard($guard)->logoutCurrentDevice();
        $request->session()->flash('error', 'Mật khẩu vừa được đặt lại hoặc tài khoản vừa bị tắt đăng nhập. Vui lòng đăng nhập lại.');

        throw new AuthenticationException('Cần đăng nhập lại.', [$guard], route($portal ? 'portal.login' : 'login'));
    }
}
