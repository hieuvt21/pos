<?php

namespace App\Modules\Tasks\Support;

use App\Models\User;
use App\Modules\Core\Models\Setting;

/**
 * Ai xem được nhật ký công việc của ai (quyết định #153):
 * - `tasks.view` (quản lý): xem của mọi người và là người bật / tắt "Cho nhân viên xem nhật ký của nhau".
 * - Tắt (mặc định): người khác chỉ xem của chính mình. Bật: xem của mọi người nhưng chỉ xem.
 * Xem được nhật ký không có nghĩa là mở được từng việc: chi tiết việc luôn theo `TaskAccess`.
 */
final class JournalAccess
{
    private const KEY = 'tasks_settings';

    public static function shared(): bool
    {
        return (bool) (Setting::json(self::KEY, [])['share_journal'] ?? false);
    }

    public static function share(bool $on): void
    {
        Setting::putJson(self::KEY, ['share_journal' => $on] + Setting::json(self::KEY, []));
    }

    public static function canShare(User $user): bool
    {
        return $user->can('tasks.view');
    }

    /** Xem được của mọi người. */
    public static function all(User $user): bool
    {
        return $user->can('tasks.view') || (self::shared() && $user->can('tasks.access'));
    }

    /** `$key`: xem TaskJournal::person. */
    public static function sees(User $user, string $key): bool
    {
        return $key === (string) $user->id || self::all($user);
    }
}
