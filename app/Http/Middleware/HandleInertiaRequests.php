<?php

namespace App\Http\Middleware;

use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\AppCache;
use App\Modules\Core\Support\Features;
use App\Modules\Core\Support\InstallableApps;
use App\Modules\Core\Support\ModuleRegistry;
use App\Modules\Core\Support\PasswordGate;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Spatie\Permission\Models\Permission;

class HandleInertiaRequests extends Middleware
{
    /** Giao diện gốc được nạp ở lần truy cập đầu tiên. */
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Dữ liệu dùng chung cho mọi trang.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        // Trang của khách (portal.*) không nhận gì của nhân viên, kể cả khi máy đó cũng đang đăng nhập tài khoản nhân viên;
        // thông tin khách do Portal\Http\Middleware\PortalAccess chia sẻ (`portal`)
        $user = $request->routeIs('portal.*') ? null : $request->user('web');

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'avatar_url' => $user->avatar_url,
                    'email' => $user->email,
                    'roles' => $user->getRoleNames(),
                    // Bỏ quyền của tính năng đang tắt (giống Gate), kể cả với quản trị viên
                    'permissions' => ($user->hasRole('admin')
                        ? Permission::pluck('name')
                        : $user->getAllPermissions()->pluck('name'))
                        ->reject(fn (string $name) => Features::blocks($name))->values(),
                ] : null,
                'blocked' => $user ? Features::blockedGroups() : [], // nhóm quyền của tính năng đang tắt
                // Số giây còn lại trước khi phải nhập lại mật khẩu cho thao tác quan trọng (usePasswordGate, PasswordGate)
                'password_fresh' => $user ? PasswordGate::remaining($request) : 0,
            ],
            // Công tắc tính năng theo loại cửa hàng: [khóa => đang bật] (composable useFeatures)
            'features' => fn () => Features::all(),
            // Menu do các module tự khai báo (module.php), đã lọc theo quyền
            'navigation' => fn () => $user ? app(ModuleRegistry::class)->navigation($user) : [],
            // Nút tắt trên thanh trên (POS, Gói của khách, Lịch hẹn...), khai báo ở module.php
            'shortcuts' => fn () => $user ? app(ModuleRegistry::class)->shortcuts($user) : [],
            'branding' => fn () => Setting::branding(),
            // App cài lên màn hình chính gắn với trang này (app chính, hoặc app riêng như Chấm công)
            'pwa' => fn () => app(InstallableApps::class)->forRequest($request),
            // App riêng người dùng được dùng (để khi mở từ biểu tượng app riêng chỉ hiện trang của app đó)
            'pwaApps' => fn () => $user ? app(InstallableApps::class)->scopes($user, $request->userAgent()) : [],
            // Bộ nhớ đệm trên máy người dùng: [enabled, version] (composables/useAppCache.js)
            'appCache' => fn () => AppCache::props(),
            'finance' => fn () => Setting::finance(),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
