<?php

namespace App\Modules\Core\Support;

use App\Models\User;
use Spatie\Permission\Models\Role;
use Throwable;

/**
 * Danh sách nhân viên (tài khoản đăng nhập) cho các ô "nhân viên bán", "nhân viên thực hiện".
 * Module khác gọi qua lớp này, không truy cập bảng users trực tiếp.
 */
final class StaffDirectory
{
    /** Vai trò Kỹ thuật (người đi lắp đặt, bảo hành). */
    public const TECHNICIAN = 'technician';

    /** Tên hiện của vai trò trên (khớp utils/labels.js), để nhận ra vai trò tự tạo trùng tên. */
    private const TECHNICIAN_LABEL = 'kỹ thuật';

    /** @return list<array{id: int, name: string}> */
    public static function options(): array
    {
        return User::query()->orderBy('name')->get(['id', 'name'])
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->values()->all();
    }

    public static function exists(int $id): bool
    {
        return User::whereKey($id)->exists();
    }

    /**
     * Tên theo id (id không còn thì không có trong kết quả).
     *
     * @param  array<int|null>  $ids
     * @return array<int, string>
     */
    public static function names(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));

        return $ids === [] ? [] : User::whereIn('id', $ids)->pluck('name', 'id')->all();
    }

    /**
     * Id những người có quyền này (qua vai trò hoặc gán trực tiếp), luôn gồm quản trị viên.
     *
     * @return list<int>
     */
    public static function idsCan(string $permission): array
    {
        try {
            $ids = User::permission($permission)->pluck('id')->all();
        } catch (Throwable) {
            $ids = []; // quyền chưa đồng bộ (chưa chạy pos:sync)
        }
        try {
            $ids = [...$ids, ...User::role('admin')->pluck('id')->all()];
        } catch (Throwable) {
            // chưa có vai trò admin
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * Tên và ảnh đại diện theo id, xếp theo tên.
     *
     * @param  array<int>  $ids
     * @return list<array{id: int, name: string, avatar_url: ?string}>
     */
    public static function profiles(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));

        return $ids === [] ? [] : User::whereIn('id', $ids)->orderBy('name')->get()
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'avatar_url' => $u->avatar_url])->values()->all();
    }

    /**
     * Những người hôm nay sinh nhật (giờ Việt Nam, 29/2 tính là 28/2 năm không nhuận). Không trả ngày sinh.
     *
     * @param  array<int>  $ids
     * @return list<int>
     */
    public static function birthdaysToday(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));

        return $ids === [] ? [] : User::whereIn('id', $ids)->whereNotNull('birth_date')->get(['id', 'birth_date'])
            ->filter(fn (User $u) => Birthday::isToday($u->birth_date))->map(fn (User $u) => (int) $u->id)->values()->all();
    }

    /**
     * Như `profiles` cho ô chọn người thực hiện: người vai trò Kỹ thuật đứng đầu, rồi tới tên.
     *
     * @param  array<int>  $ids
     * @return list<array{id: int, name: string, avatar_url: ?string, technician: bool}>
     */
    public static function performers(array $ids): array
    {
        $technicians = array_flip(self::technicianIds());
        $list = array_map(fn (array $p) => $p + ['technician' => isset($technicians[$p['id']])], self::profiles($ids));
        usort($list, fn (array $a, array $b) => $b['technician'] <=> $a['technician']); // sắp xếp ổn định: trong mỗi nhóm vẫn theo tên

        return $list;
    }

    /**
     * Người vai trò Kỹ thuật, gồm cả vai trò "Kỹ thuật" cửa hàng tự tạo trước khi có vai trò mặc định này.
     *
     * @return list<int>
     */
    public static function technicianIds(): array
    {
        $roles = Role::pluck('name')
            ->filter(fn (string $name) => $name === self::TECHNICIAN || mb_strtolower(trim($name)) === self::TECHNICIAN_LABEL)->values()->all();

        return $roles === [] ? [] : User::role($roles)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }
}
