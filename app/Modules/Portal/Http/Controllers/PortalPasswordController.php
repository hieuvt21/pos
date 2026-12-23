<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Http\Controllers\Auth\PasswordController;
use App\Modules\Core\Support\TempPassword;
use App\Modules\Customers\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Khách đổi mật khẩu: bắt buộc sau khi vào bằng mật khẩu tạm (không hỏi mật khẩu cũ), hoặc tự đổi. */
class PortalPasswordController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('Portal/Password', ['forced' => $this->customer($request)->must_change_password]);
    }

    public function update(Request $request): RedirectResponse
    {
        $customer = $this->customer($request);
        $forced = $customer->must_change_password;

        $data = $request->validate([
            'current_password' => $forced ? ['prohibited'] : ['required', 'string', 'current_password:customer'],
            'password' => ['required', 'string', 'min:'.PasswordController::MIN_LENGTH, 'max:100', 'confirmed'],
        ], [
            'current_password.current_password' => 'Mật khẩu hiện tại không đúng.',
            'current_password.*' => 'Vui lòng nhập mật khẩu hiện tại.',
            'password.required' => 'Vui lòng nhập mật khẩu mới.',
            'password.min' => 'Mật khẩu mới tối thiểu '.PasswordController::MIN_LENGTH.' ký tự.',
            'password.max' => 'Mật khẩu tối đa 100 ký tự.',
            'password.confirmed' => 'Hai lần nhập mật khẩu không giống nhau.',
        ]);

        $error = match (true) {
            $data['password'] === TempPassword::VALUE => 'Mật khẩu '.TempPassword::VALUE.' ai cũng đoán được. Hãy chọn mật khẩu khác.',
            $data['password'] === $customer->phone => 'Đừng dùng số điện thoại làm mật khẩu. Hãy chọn mật khẩu khác.',
            Hash::check($data['password'], (string) $customer->password) => 'Mật khẩu mới phải khác mật khẩu cũ.',
            default => null,
        };
        if ($error) {
            throw ValidationException::withMessages(['password' => $error]);
        }

        $customer->forceFill(['password' => $data['password'], 'must_change_password' => false, 'temp_password_expires_at' => null])->save();

        return redirect()->route('portal.home')->with('success', 'Đã đổi mật khẩu.');
    }

    private function customer(Request $request): Customer
    {
        return $request->user('customer');
    }
}
