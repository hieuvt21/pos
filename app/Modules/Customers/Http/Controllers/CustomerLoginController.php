<?php

namespace App\Modules\Customers\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\PasswordGate;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Services\CustomerLogin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Khung chi tiết khách: bật / tắt đăng nhập, đặt lại mật khẩu 123456. */
class CustomerLoginController extends Controller
{
    public function __construct(private readonly CustomerLogin $login) {}

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        $enabled = $request->validate(['enabled' => ['required', 'boolean']])['enabled'];

        if (! $enabled) {
            $this->login->disable($customer);

            return back()->with('success', 'Đã tắt đăng nhập của '.$customer->name.'.');
        }

        PasswordGate::ensure($request); // cấp đăng nhập thì hỏi mật khẩu của người bấm, tắt thì không
        $this->login->enable($customer);

        return back()->with('success', 'Đã cho phép '.$customer->name.' đăng nhập.');
    }

    /** Route hỏi mật khẩu trước (RequireRecentPassword). */
    public function reset(Customer $customer): RedirectResponse
    {
        $this->login->reset($customer);

        return back()->with('success', 'Đã đặt lại mật khẩu của '.$customer->name.'.');
    }
}
