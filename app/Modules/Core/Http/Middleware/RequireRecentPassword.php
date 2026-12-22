<?php

namespace App\Modules\Core\Http\Middleware;

use App\Modules\Core\Support\PasswordGate;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Thao tác quan trọng loại "nhớ 10 phút" (xem `PasswordGate`): chưa nhập mật khẩu trong 10 phút qua thì chặn.
 * Giao diện hỏi mật khẩu trước khi gửi (`usePasswordGate`), nên lỗi này chỉ gặp khi hết hạn giữa chừng.
 */
class RequireRecentPassword
{
    public function handle(Request $request, Closure $next): Response
    {
        if (PasswordGate::remaining($request) > 0) {
            return $next($request);
        }

        // Tải file (GET): quay lại trang trước, báo bằng thông báo nổi
        if ($request->isMethod('GET') && ! $request->expectsJson()) {
            return back()->with('error', PasswordGate::message());
        }

        PasswordGate::ensure($request); // ném lỗi xác thực khóa `password_confirm`

        return $next($request);
    }
}
