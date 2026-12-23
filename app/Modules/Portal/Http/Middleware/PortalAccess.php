<?php

namespace App\Modules\Portal\Http\Middleware;

use App\Modules\Core\Support\TempPassword;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Services\CustomerLogin;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mọi trang của khách (sau `auth:customer`): khách còn được cho đăng nhập, mật khẩu tạm chưa quá hạn, đã đổi mật khẩu tạm.
 * Chia sẻ thông tin gọn của khách cho khung trang (`portal`).
 */
class PortalAccess
{
    public function __construct(private readonly CustomerLogin $login) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Customer $customer */
        $customer = $request->user('customer');

        if (! $this->login->allowed($customer)) {
            return $this->out(self::closedMessage());
        }
        if (TempPassword::expired($customer)) {
            return $this->out(TempPassword::expiredMessage(true));
        }
        if ($customer->must_change_password && ! $request->routeIs('portal.password.*', 'portal.logout')) {
            return redirect()->route('portal.password.edit');
        }

        Inertia::share('portal', ['name' => $customer->name, 'phone' => $customer->phone, 'avatar_url' => $customer->avatar_url]);

        return $next($request);
    }

    public static function closedMessage(): string
    {
        return 'Cửa hàng chưa mở đăng nhập cho số này. Vui lòng liên hệ cửa hàng.';
    }

    private function out(string $message): Response
    {
        Auth::guard('customer')->logoutCurrentDevice();

        return redirect()->route('portal.login')->with('error', $message);
    }
}
