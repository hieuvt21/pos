<?php

namespace App\Modules\Core\Http\Middleware;

use App\Modules\Core\Support\NotifyScheduler;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** "Cron giả": mỗi lần có người mở app (đã đăng nhập), tối đa 5 phút / lần, chạy việc theo giờ sau khi trả trang. */
class RunNotifySchedule
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->user() && $request->isMethod('GET')) {
            NotifyScheduler::maybeRun();
        }

        return $response;
    }
}
