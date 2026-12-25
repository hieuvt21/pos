<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property ?string $telegram_chat_id mã chat Telegram riêng (Hồ sơ > Thông báo)
 * @property ?array<string, array<string, bool>> $notify_prefs kênh riêng theo loại thông báo
 * @property ?Carbon $birth_date ngày sinh (không bắt buộc, chỉ trang Người dùng thấy; nơi khác chỉ dùng cờ sinh nhật)
 */
#[Fillable(['name', 'username', 'email', 'phone', 'password', 'birth_date'])]
#[Hidden(['password', 'remember_token', 'login_stamp', 'telegram_chat_id', 'notify_prefs', 'birth_date'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /** Có một trong các quyền này thì trang Cửa hàng có thứ để xem. */
    private const STORE_PERMISSIONS = ['reports.view', 'sales.pos', 'sales.view', 'inventory.view', 'customers.debt', 'customer_packages.view', 'appointments.view'];

    /** Ảnh đại diện có sẵn: public/avatars/{key}.svg */
    public const AVATAR_PRESETS = ['a01', 'a02', 'a03', 'a04', 'a05', 'a06', 'a07', 'a08', 'a09', 'a10', 'a11', 'a12'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'temp_password_expires_at' => 'datetime',
            'notify_prefs' => 'array',
            'birth_date' => 'date:Y-m-d',
        ];
    }

    /** Địa chỉ ảnh đại diện (null nếu chưa có -> giao diện hiện chữ cái đầu). */
    protected function avatarUrl(): Attribute
    {
        return Attribute::get(function () {
            if (! $this->avatar) {
                return null;
            }

            return str_starts_with($this->avatar, 'preset:')
                ? asset('avatars/'.substr($this->avatar, 7).'.svg')
                : asset($this->avatar);
        });
    }

    /** Xóa file ảnh đã tải lên (không đụng tới ảnh có sẵn). */
    public function deleteUploadedAvatar(): void
    {
        if ($this->avatar && str_starts_with($this->avatar, 'uploads/avatars/')) {
            @unlink(public_path($this->avatar));
        }
    }

    public static function avatarPresets(): array
    {
        return array_map(
            fn (string $key) => ['key' => $key, 'url' => asset("avatars/{$key}.svg")],
            self::AVATAR_PRESETS,
        );
    }

    /**
     * Trang đích sau khi đăng nhập: trang Cửa hàng. Người chỉ nhận việc (vd vai trò Kỹ thuật) thì vào thẳng trang Công việc.
     */
    public function homeRoute(): string
    {
        return $this->can('tasks.work') && ! $this->canAny(self::STORE_PERMISSIONS) ? 'tasks.index' : 'dashboard';
    }
}
