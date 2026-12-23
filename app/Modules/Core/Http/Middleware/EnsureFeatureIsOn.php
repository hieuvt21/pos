<?php

namespace App\Modules\Core\Http\Middleware;

use App\Modules\Core\Support\Features;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chặn đường dẫn của tính năng đang tắt (Thiết lập cửa hàng > Loại cửa hàng). Route vẫn nạp đủ nên `route:cache`
 * chạy bình thường, bật lại là dùng được ngay.
 */
class EnsureFeatureIsOn
{
    public function handle(Request $request, Closure $next): Response
    {
        // Chưa đăng nhập thì để middleware `auth` đưa về trang đăng nhập
        $feature = $request->user() ? Features::blockedRoute($request->route()?->getName()) : null;
        if ($feature === null) {
            return $next($request);
        }

        $portal = $request->routeIs('portal.*'); // khách: không nhắc chỗ cài đặt của cửa hàng
        $message = $portal
            ? 'Cửa hàng hiện không dùng tính năng này.'
            : 'Tính năng "'.$feature['label'].'" đang tắt. Bật lại ở Hệ thống → Thiết lập cửa hàng → Loại cửa hàng.';
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 404);
        }

        return redirect()->route($portal ? 'portal.home' : 'dashboard')->with('error', $message);
    }
}
