<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Models\Setting;
use Illuminate\Support\Str;

/**
 * Bộ nhớ đệm trên máy người dùng (Hệ thống → Cài đặt app), mặc định TẮT.
 * Bật: service worker (public/sw.js) giữ sẵn JS, CSS, font, biểu tượng; menu tải trước trang khi rê chuột / chạm.
 * Không bao giờ lưu trang hay số liệu (tiền, tồn kho, hóa đơn) trong service worker: luôn lấy từ máy chủ.
 * `version` đổi thì mọi máy tự bỏ phần đã lưu ở lần tải trang kế tiếp (nút "Xóa cache mọi máy").
 */
final class AppCache
{
    public const KEY = 'app_cache';

    /** @return array{enabled: bool, version: string} */
    public static function props(): array
    {
        $c = Setting::json(self::KEY, ['enabled' => false, 'version' => '1']);

        return ['enabled' => (bool) $c['enabled'], 'version' => (string) $c['version']];
    }

    public static function toggle(bool $enabled): void
    {
        Setting::putJson(self::KEY, ['enabled' => $enabled, 'version' => self::newVersion()]);
    }

    /** Buộc mọi máy xóa phần đã lưu. */
    public static function clear(): void
    {
        self::toggle(self::props()['enabled']);
    }

    private static function newVersion(): string
    {
        return Str::lower(Str::random(10));
    }
}
