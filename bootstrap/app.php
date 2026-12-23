<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Modules\Core\Http\Middleware\CheckLoginStamp;
use App\Modules\Core\Http\Middleware\EnsureFeatureIsOn;
use App\Modules\Core\Http\Middleware\EnsurePasswordIsChanged;
use App\Modules\Core\Http\Middleware\KeepLoginAlive;
use App\Modules\Core\Http\Middleware\RunNotifySchedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Route của từng module nằm trong app/Modules/<Ten>/routes.php, do CoreServiceProvider nạp.
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Thiếu HandleInertiaRequests thì mất toàn bộ dữ liệu dùng chung (auth, menu, flash...)
        $middleware->web(append: [
            CheckLoginStamp::class, // mật khẩu vừa được đặt lại thì thoát phiên cũ
            KeepLoginAlive::class, // gia hạn cookie ghi nhớ đăng nhập mỗi ngày (giữ đăng nhập tới khi bấm Đăng xuất)
            HandleInertiaRequests::class,
            EnsurePasswordIsChanged::class,
            EnsureFeatureIsOn::class, // chặn đường dẫn của tính năng đang tắt (Loại cửa hàng)
            RunNotifySchedule::class, // "cron giả": tin theo giờ (nhắc lịch hẹn, tổng kết ngày...)
        ]);

        // Khách hàng có trang đăng nhập riêng (module Portal)
        $portal = fn (Request $request) => $request->is('portal', 'portal/*');
        $middleware->redirectGuestsTo(fn (Request $request) => route($portal($request) ? 'portal.login' : 'login'));
        $middleware->redirectUsersTo(fn (Request $request) => route($portal($request) ? 'portal.home' : 'dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // 419 (trang để lâu, mã chống giả mạo đã cũ): quay lại trang cũ với mã mới thay cho trang lỗi "Page Expired"
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            if ($response->getStatusCode() === 419 && ! $request->expectsJson()) {
                return back(303)->with('error', 'Trang để lâu nên vừa được làm mới. Vui lòng bấm lại thao tác vừa rồi.');
            }

            return $response;
        });
    })->create();
