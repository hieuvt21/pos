<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\LoginThrottle;
use App\Modules\Core\Support\TempPassword;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Services\CustomerLogin;
use App\Modules\Portal\Http\Middleware\PortalAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Khách đăng nhập bằng số điện thoại (guard `customer`), tách hẳn trang đăng nhập của nhân viên. */
class PortalLoginController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Portal/Login', ['status' => session('status') ?: session('error')]);
    }

    public function store(Request $request, CustomerLogin $login): RedirectResponse
    {
        $request->merge(['phone' => preg_replace('/\D+/', '', (string) $request->input('phone'))]);
        $data = $request->validate([
            'phone' => ['required', 'digits:10'],
            'password' => ['required', 'string'],
        ], [
            'phone.required' => 'Vui lòng nhập số điện thoại.',
            'phone.digits' => 'Số điện thoại gồm đúng 10 số.',
            'password.*' => 'Vui lòng nhập mật khẩu.',
        ]);

        $throttle = LoginThrottle::for($request, 'customer', $data['phone']);
        $throttle->ensureAllowed('phone');

        $problem = null; // đúng mật khẩu nhưng chưa vào được
        $allowed = function (Customer $c) use ($login, &$problem): bool {
            $problem = match (true) {
                ! $login->allowed($c) => PortalAccess::closedMessage(),
                TempPassword::expired($c) => TempPassword::expiredMessage(true),
                default => null,
            };

            return $problem === null;
        };

        if (! Auth::guard('customer')->attemptWhen($data, $allowed, true)) {
            if ($problem === null) {
                $throttle->failed();
            }
            throw ValidationException::withMessages(['phone' => $problem ?? 'Số điện thoại hoặc mật khẩu không đúng.']);
        }

        $throttle->passed();
        $request->session()->regenerate();
        $request->session()->forget('url.intended'); // luôn vào trang chính của khách
        $login->touch(Auth::guard('customer')->user());

        return redirect()->route('portal.home');
    }

    public function destroy(Request $request): RedirectResponse
    {
        // Chỉ thoát máy đang dùng. Không xóa cả phiên: máy của cửa hàng có thể đang đăng nhập tài khoản nhân viên
        Auth::guard('customer')->logoutCurrentDevice();
        $request->session()->regenerate(true);

        return redirect()->route('portal.login');
    }
}
