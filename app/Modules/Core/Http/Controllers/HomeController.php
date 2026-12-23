<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

class HomeController extends Controller
{
    /** Vào app: chưa đăng nhập -> trang đăng nhập, đã đăng nhập -> trang chủ của tài khoản (khách -> trang khách hàng). */
    public function __invoke(): RedirectResponse
    {
        $user = Auth::guard('web')->user();

        if ($user) {
            return redirect()->route($user->homeRoute());
        }

        return redirect()->route(Route::has('portal.home') && Auth::guard('customer')->check() ? 'portal.home' : 'login');
    }
}
