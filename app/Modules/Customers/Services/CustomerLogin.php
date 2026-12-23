<?php

namespace App\Modules\Customers\Services;

use App\Modules\Core\Support\LoginStamp;
use App\Modules\Core\Support\TempPassword;
use App\Modules\Customers\Models\Customer;
use Illuminate\Validation\ValidationException;

/** Cấp, tắt đăng nhập và đặt lại mật khẩu cho khách (quyền `customers.login`). Trang của khách ở module Portal. */
class CustomerLogin
{
    /** Cho phép đăng nhập bằng SĐT. Khách đã tự đặt mật khẩu thì giữ, chưa thì cấp mật khẩu tạm. */
    public function enable(Customer $customer): void
    {
        $this->needPhone($customer);
        $customer->can_login = true;

        if ($customer->password === null || $customer->must_change_password) {
            TempPassword::issue($customer);
        } else {
            $customer->save();
        }
    }

    /** Tắt đăng nhập: mọi máy khách đang dùng bị thoát. Mật khẩu giữ nguyên để bật lại. */
    public function disable(Customer $customer): void
    {
        $customer->can_login = false;
        LoginStamp::rotate($customer);
        $customer->save();
    }

    public function reset(Customer $customer): void
    {
        $this->needPhone($customer);
        if (! $customer->can_login) {
            throw ValidationException::withMessages(['login' => 'Hãy bật cho phép đăng nhập trước.']);
        }

        TempPassword::issue($customer);
    }

    /** Khách này vào được trang khách hàng không. */
    public function allowed(Customer $customer): bool
    {
        return $customer->can_login && $customer->phone !== null;
    }

    /** Ghi lần đăng nhập gần nhất, không đổi `updated_at`. */
    public function touch(Customer $customer): void
    {
        $customer->timestamps = false;
        $customer->forceFill(['last_login_at' => now()])->save();
        $customer->timestamps = true;
    }

    /**
     * Trạng thái đăng nhập cho khung chi tiết khách.
     *
     * @return array{enabled: bool, last_login: string|null, temp: array{until: string, expired: bool}|null}
     */
    public function state(Customer $customer): array
    {
        return [
            'enabled' => $this->allowed($customer),
            'last_login' => $customer->last_login_at?->format('H:i d/m/Y'),
            'temp' => TempPassword::state($customer),
        ];
    }

    private function needPhone(Customer $customer): void
    {
        if ($customer->phone === null) {
            throw ValidationException::withMessages(['login' => 'Khách chưa có số điện thoại. Hãy thêm số điện thoại trước, khách dùng số này để đăng nhập.']);
        }
    }
}
