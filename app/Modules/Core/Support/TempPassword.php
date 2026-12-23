<?php

namespace App\Modules\Core\Support;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * Mật khẩu tạm khi đặt lại mật khẩu cho nhân viên hoặc khách (quyết định #131): luôn là 123456, dùng được 24 giờ,
 * đăng nhập xong phải đổi ngay. Đặt lại thì mọi máy đang dùng tài khoản đó bị thoát.
 */
final class TempPassword
{
    public const VALUE = '123456';

    public const HOURS = 24;

    /** Đặt mật khẩu tạm và lưu. */
    public static function issue(Authenticatable&Model $account): void
    {
        $account->forceFill([
            'password' => self::VALUE,
            'must_change_password' => true,
            'temp_password_expires_at' => now()->addHours(self::HOURS),
        ]);
        LoginStamp::rotate($account);
        $account->save();
    }

    /** Mật khẩu tạm đã quá hạn: không cho đăng nhập, không cho đổi mật khẩu. */
    public static function expired(Authenticatable&Model $account): bool
    {
        $until = $account->getAttribute('temp_password_expires_at');

        return $account->getAttribute('must_change_password') && $until instanceof CarbonInterface && $until->isPast();
    }

    /** Mật khẩu do chính chủ đặt (hoặc quản trị viên gõ riêng ở form Sửa): bỏ hạn dùng. Người gọi tự `save()`. */
    public static function clear(Authenticatable&Model $account): void
    {
        $account->forceFill(['temp_password_expires_at' => null]);
    }

    /** Dữ liệu cho giao diện. @return array{value: string, hours: int} */
    public static function props(): array
    {
        return ['value' => self::VALUE, 'hours' => self::HOURS];
    }

    /** Hạn dùng để hiện trên giao diện; null khi tài khoản không dùng mật khẩu tạm. @return array{until: string, expired: bool}|null */
    public static function state(Authenticatable&Model $account): ?array
    {
        $until = $account->getAttribute('temp_password_expires_at');

        return $account->getAttribute('must_change_password') && $until instanceof CarbonInterface
            ? ['until' => $until->format('H:i d/m/Y'), 'expired' => $until->isPast()]
            : null;
    }

    public static function expiredMessage(bool $customer = false): string
    {
        return 'Mật khẩu tạm đã hết hạn (chỉ dùng được '.self::HOURS.' giờ). '
            .($customer ? 'Vui lòng liên hệ cửa hàng để đặt lại.' : 'Nhờ quản trị viên đặt lại.');
    }
}
