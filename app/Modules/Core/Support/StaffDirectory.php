<?php

namespace App\Modules\Core\Support;

use App\Models\User;
use Throwable;

/**
 * Danh sách nhân viên (tài khoản đăng nhập) cho các ô "nhân viên bán", "nhân viên thực hiện".
 * Module khác gọi qua lớp này, không truy cập bảng users trực tiếp.
 */
final class StaffDirectory
{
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
}
