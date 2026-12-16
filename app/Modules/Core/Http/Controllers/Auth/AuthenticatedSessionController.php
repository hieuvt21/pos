<?php

namespace App\Modules\Core\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Modules\Core\Http\Requests\LoginRequest;
use App\Modules\Core\Support\InstallableApps;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    public function __construct(private readonly InstallableApps $apps) {}

    public function create(): Response
    {
        return Inertia::render('Auth/Login', [
            'status' => session('status'),
            // Mở app riêng (vd. Chấm công) khi chưa đăng nhập: trang định vào có ?pwa=, tự bật Ghi nhớ đăng nhập
            'app' => $this->apps->fromUrl(session('url.intended')),
        ]);
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        // Đăng nhập trong app riêng (vd. sau khi đăng xuất) thì về trang của app đó thay cho trang chủ
        $home = $this->apps->startRoute($request->string('app')->toString() ?: null, $request->user()) ?? $request->user()->homeRoute();

        return redirect()->intended(route($home, absolute: false));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
