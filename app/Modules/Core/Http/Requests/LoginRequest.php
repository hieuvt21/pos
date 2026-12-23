<?php

namespace App\Modules\Core\Http\Requests;

use App\Models\User;
use App\Modules\Core\Support\LoginThrottle;
use App\Modules\Core\Support\TempPassword;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'login' => ['required', 'string'],
            'password' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'login.required' => 'Vui lòng nhập tên đăng nhập, số điện thoại hoặc email.',
            'password.required' => 'Vui lòng nhập mật khẩu.',
        ];
    }

    /**
     * Đăng nhập bằng tên đăng nhập, số điện thoại HOẶC email.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $login = trim($this->string('login')->toString());
        $password = $this->string('password')->toString();

        $throttle = LoginThrottle::for($this, 'staff', $login);
        $throttle->ensureAllowed('login');

        // Thử lần lượt: email -> tên đăng nhập -> số điện thoại (10 số, có thể có dấu chấm/cách)
        $attempts = [];
        if (filter_var($login, FILTER_VALIDATE_EMAIL)) {
            $attempts[] = ['email' => strtolower($login)];
        } else {
            $attempts[] = ['username' => strtolower($login)];

            $digits = preg_replace('/[\s.\-]/', '', $login);
            if (preg_match('/^\d{10}$/', $digits)) {
                $attempts[] = ['phone' => $digits];
            }
        }

        $expired = false; // đúng mật khẩu tạm nhưng đã quá 24 giờ
        $allowed = function (User $user) use (&$expired): bool {
            $expired = TempPassword::expired($user);

            return ! $expired;
        };

        foreach ($attempts as $credentials) {
            // Luôn ghi nhớ đăng nhập: chỉ thoát khi bấm Đăng xuất (KeepLoginAlive gia hạn cookie mỗi ngày)
            if (Auth::attemptWhen($credentials + ['password' => $password], $allowed, true)) {
                $throttle->passed();

                return;
            }
            if ($expired) {
                throw ValidationException::withMessages(['login' => TempPassword::expiredMessage()]);
            }
        }

        $throttle->failed();

        throw ValidationException::withMessages([
            'login' => 'Tên đăng nhập, số điện thoại, email hoặc mật khẩu không đúng.',
        ]);
    }
}
