<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Models\Setting;
use Illuminate\Support\Str;
use Throwable;

/**
 * Công tắc tính năng theo loại cửa hàng (Thiết lập cửa hàng > Loại cửa hàng). Mỗi cửa hàng một bản cài riêng nên
 * đây là cài đặt của cả bản cài, không theo người dùng.
 *
 * Tính năng khai ở khóa `features` của module.php (nhóm quyền + tên route thuộc tính năng đó); tắt thì chỉ ẨN và CHẶN
 * (quyền, menu, đường dẫn, thông báo, việc theo giờ), không xóa dữ liệu: bật lại là thấy như cũ.
 * Tính năng chưa có trong cài đặt thì theo mẫu của loại cửa hàng (chưa cài gì = Spa). Một bản ghi setting JSON `features`: {store_type, <khóa tính năng>: bool}.
 */
final class Features
{
    public const KEY = 'features';

    public const PACKAGES = 'packages';

    public const APPOINTMENTS = 'appointments';

    public const COMMISSION = 'commission';

    public const ASSEMBLED = 'assembled';

    public const TASKS = 'tasks';

    public const DEFAULT_TYPE = 'spa';

    public const CUSTOM = 'custom';

    /** Loại cửa hàng: `off` = các tính năng tắt theo mẫu (tính năng mới thêm sau này mặc định bật). */
    public const STORE_TYPES = [
        'spa' => ['label' => 'Spa', 'icon' => 'pi pi-sparkles', 'hint' => 'Đủ tính năng cho spa, không có sản phẩm ghép và giao việc.', 'off' => [self::ASSEMBLED, self::TASKS]],
        'retail' => ['label' => 'Bán lẻ', 'icon' => 'pi pi-shopping-bag', 'hint' => 'Có sản phẩm ghép, giao việc. Không có combo, liệu trình và hoa hồng.', 'off' => [self::PACKAGES, self::COMMISSION]],
        self::CUSTOM => ['label' => 'Tùy chỉnh', 'icon' => 'pi pi-sliders-h', 'hint' => 'Tự chọn từng tính năng.', 'off' => []],
    ];

    /** Trạng thái đọc một lần cho mỗi request (Gate hỏi nhiều lần trên một trang). @var array<string, bool>|null */
    private ?array $flags = null;

    public function __construct(private readonly ModuleRegistry $registry) {}

    /** Tính năng đang bật? Khóa lạ coi như bật. */
    public static function on(string $key): bool
    {
        return app(self::class)->flags()[$key] ?? true;
    }

    /** @return array<string, bool> [khóa tính năng => đang bật] */
    public static function all(): array
    {
        return app(self::class)->flags();
    }

    public static function storeType(): string
    {
        $type = Setting::json(self::KEY, [])['store_type'] ?? null;

        return is_string($type) && isset(self::STORE_TYPES[$type]) ? $type : self::DEFAULT_TYPE;
    }

    /**
     * Lưu loại cửa hàng. Mẫu có sẵn (spa, bán lẻ) thì công tắc theo mẫu; "Tùy chỉnh" thì theo `$flags`.
     *
     * @param  array<string, bool>  $flags
     */
    public static function save(string $type, array $flags = []): void
    {
        $type = isset(self::STORE_TYPES[$type]) ? $type : self::DEFAULT_TYPE;
        $current = self::all();
        $value = ['store_type' => $type];
        foreach ($type === self::CUSTOM ? $current : self::preset($type) as $key => $on) {
            $value[$key] = $type === self::CUSTOM ? (bool) ($flags[$key] ?? $on) : $on;
        }

        Setting::putJson(self::KEY, $value);
        app()->forgetInstance(self::class);
    }

    /** Công tắc theo mẫu của một loại cửa hàng. @return array<string, bool> */
    public static function preset(string $type): array
    {
        $off = self::STORE_TYPES[$type]['off'] ?? [];

        return array_map(fn (array $f) => ! in_array($f['key'], $off, true), app(ModuleRegistry::class)->features());
    }

    /** Nhóm quyền của các tính năng đang tắt. @return list<string> */
    public static function blockedGroups(): array
    {
        $groups = [];
        foreach (app(ModuleRegistry::class)->features() as $key => $f) {
            if (! self::on($key)) {
                array_push($groups, ...$f['permissions']);
            }
        }

        return array_values(array_unique($groups));
    }

    /** Quyền ("nhóm.hành động") hoặc nhóm quyền thuộc một tính năng đang tắt? */
    public static function blocks(?string $permission): bool
    {
        if ($permission === null || $permission === '') {
            return false;
        }
        $group = Str::before($permission, '.');
        foreach (app(ModuleRegistry::class)->features() as $key => $f) {
            if (in_array($group, $f['permissions'], true) && ! self::on($key)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Tính năng đang tắt mà route này thuộc về (null = không bị chặn).
     *
     * @return array{key: string, label: string}|null
     */
    public static function blockedRoute(?string $name): ?array
    {
        if ($name === null || $name === '') {
            return null;
        }
        foreach (app(ModuleRegistry::class)->features() as $key => $f) {
            if ($f['routes'] !== [] && Str::is($f['routes'], $name) && ! self::on($key)) {
                return ['key' => $key, 'label' => $f['label']];
            }
        }

        return null;
    }

    /**
     * Dữ liệu còn đang dùng của một tính năng (hỏi lại trước khi tắt), theo `in_use` ở module.php.
     *
     * @return array<string, int> ['gói của khách còn hiệu lực' => 3], chỉ các mục lớn hơn 0
     */
    public static function inUse(string $key): array
    {
        $out = [];
        foreach (app(ModuleRegistry::class)->features()[$key]['in_use'] ?? [] as $task) {
            try {
                foreach ((array) $task() as $label => $count) {
                    $out[$label] = ($out[$label] ?? 0) + (int) $count;
                }
            } catch (Throwable $e) {
                report($e); // không đếm được thì vẫn cho mở trang thiết lập
            }
        }

        return array_filter($out, fn (int $n) => $n > 0);
    }

    /** @return array<string, bool> */
    private function flags(): array
    {
        if ($this->flags !== null) {
            return $this->flags;
        }
        $saved = Setting::json(self::KEY, []);
        $preset = self::preset(self::storeType());

        return $this->flags = array_map(fn (array $f) => (bool) ($saved[$f['key']] ?? $preset[$f['key']]), $this->registry->features());
    }
}
