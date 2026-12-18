<?php

namespace App\Modules\Core\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Route;

/**
 * Đọc file module.php của các module trong app/Modules và gom lại:
 * quyền, vai trò mặc định, menu. Thêm module mới không cần sửa file chung nào.
 */
final class ModuleRegistry
{
    /** Thứ tự nhóm menu; nhóm lạ nằm trước "Hệ thống". */
    private const GROUP_ORDER = [
        'Tổng quan' => 10,
        'Bán hàng' => 20,
        'Khách hàng' => 22,
        'Sản phẩm' => 24,
        'Dịch vụ' => 25,
        'Kho' => 26,
        'Hàng hóa' => 30,
        'Báo cáo' => 40,
        'Hệ thống' => 90,
    ];

    /** @var array<string, array<string, mixed>>|null */
    private ?array $modules = null;

    /** @var array<string, array<string, mixed>>|null */
    private ?array $features = null;

    public function __construct(private readonly string $path) {}

    /**
     * Tất cả module (Core đứng đầu, còn lại theo tên). Mỗi phần tử là nội dung module.php
     * kèm 'name' và 'path'.
     *
     * @return array<string, array<string, mixed>>
     */
    public function modules(): array
    {
        if ($this->modules !== null) {
            return $this->modules;
        }

        $modules = [];
        $dirs = glob($this->path.'/*', GLOB_ONLYDIR) ?: [];
        sort($dirs);

        foreach ($dirs as $dir) {
            $name = basename($dir);
            $file = $dir.'/module.php';
            if (! is_file($file)) {
                continue;
            }
            $manifest = require $file;
            $modules[$name] = (is_array($manifest) ? $manifest : []) + ['name' => $name, 'path' => $dir];
        }

        // Core luôn đứng đầu
        if (isset($modules['Core'])) {
            $modules = ['Core' => $modules['Core']] + $modules;
        }

        return $this->modules = $modules;
    }

    /** @return list<string> */
    public function permissionNames(): array
    {
        $names = [];
        foreach ($this->modules() as $module) {
            foreach ($module['permissions'] ?? [] as $group => $def) {
                foreach (array_keys($def['actions'] ?? []) as $action) {
                    $names[] = "{$group}.{$action}";
                }
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * Tính năng bật / tắt được (khóa `features` của module.php), gộp từ mọi module: nhiều module có thể cùng góp
     * nhóm quyền và route vào một tính năng. `permissions` = nhóm quyền, `routes` = mẫu tên route bị chặn khi tắt,
     * `in_use` = [Class::class, 'method'] trả ['nhãn' => số lượng] dữ liệu còn đang dùng (hỏi lại trước khi tắt).
     * Trạng thái bật / tắt nằm ở `Features`.
     *
     * @return array<string, array{key: string, label: string, help: ?string, order: int, permissions: list<string>, routes: list<string>, in_use: list<callable>}>
     */
    public function features(): array
    {
        if ($this->features !== null) {
            return $this->features;
        }

        $out = [];
        foreach ($this->modules() as $module) {
            foreach ($module['features'] ?? [] as $key => $def) {
                $f = $out[$key] ?? ['key' => (string) $key, 'label' => null, 'help' => null, 'order' => 50, 'permissions' => [], 'routes' => [], 'in_use' => []];
                $f['label'] ??= $def['label'] ?? null;
                $f['help'] ??= $def['help'] ?? null;
                $f['order'] = $def['order'] ?? $f['order'];
                $f['permissions'] = array_values(array_unique([...$f['permissions'], ...($def['permissions'] ?? [])]));
                $f['routes'] = array_values(array_unique([...$f['routes'], ...($def['routes'] ?? [])]));
                if (isset($def['in_use'])) {
                    $f['in_use'][] = $def['in_use'];
                }
                $out[$key] = $f;
            }
        }
        foreach ($out as $key => $f) {
            $out[$key]['label'] ??= $key;
        }
        uasort($out, fn (array $a, array $b) => $a['order'] <=> $b['order']);

        return $this->features = $out;
    }

    /**
     * Quyền chia nhóm kèm nhãn tiếng Việt, dùng cho trang Vai trò & quyền. Nhóm quyền của tính năng đang tắt thì ẩn
     * (vai trò vẫn giữ quyền đó, bật lại tính năng là có ngay).
     *
     * @return list<array{key: string, label: string, items: list<array{name: string, label: string}>}>
     */
    public function permissionGroups(): array
    {
        $groups = [];
        foreach ($this->modules() as $module) {
            foreach ($module['permissions'] ?? [] as $group => $def) {
                if (Features::blocks($group)) {
                    continue;
                }
                $groups[$group] ??= ['key' => $group, 'label' => $def['label'] ?? $group, 'items' => []];
                foreach ($def['actions'] ?? [] as $action => $label) {
                    $groups[$group]['items'][] = ['name' => "{$group}.{$action}", 'label' => $label];
                }
            }
        }

        return array_values($groups);
    }

    /**
     * Loại thông báo các module gửi qua `Notifier` (khóa `notifications` của module.php), dùng cho bảng chọn kênh
     * ở Cài đặt > Thông báo và Hồ sơ > Thông báo. Mỗi loại: `'loai' => 'Nhãn'` hoặc
     * `'loai' => ['label', 'can' => quyền người nhận trong app, 'hint', 'schedule' => true (gửi theo giờ),
     * 'defaults' => ['app' => bool, 'telegram' => bool, 'email' => bool]]`.
     * Loại có `can` thuộc tính năng đang tắt thì bỏ qua; `$all` = lấy cả các loại đó (khi lưu cài đặt, để không mất cài cũ).
     *
     * @return list<array{key: string, label: string, module: string, can: ?string, hint: ?string, schedule: bool, defaults: array<string, bool>}>
     */
    public function notificationTypes(bool $all = false): array
    {
        $types = [];
        foreach ($this->modules() as $module) {
            foreach ($module['notifications'] ?? [] as $key => $def) {
                $def = is_array($def) ? $def : ['label' => $def];
                if (! $all && Features::blocks($def['can'] ?? null)) {
                    continue;
                }
                $types[$key] ??= [
                    'key' => (string) $key,
                    'label' => (string) ($def['label'] ?? $key),
                    'module' => (string) ($module['label'] ?? $module['name']),
                    'can' => $def['can'] ?? null,
                    'hint' => $def['hint'] ?? null,
                    'schedule' => (bool) ($def['schedule'] ?? false),
                    'defaults' => array_map('boolval', (array) ($def['defaults'] ?? [])),
                ];
            }
        }

        return array_values($types);
    }

    /** Khai báo của một loại thông báo, kể cả loại thuộc tính năng đang tắt. @return array{key: string, label: string, module: string, can: ?string, hint: ?string, schedule: bool, defaults: array<string, bool>}|null */
    public function notificationType(string $key): ?array
    {
        foreach ($this->notificationTypes(true) as $type) {
            if ($type['key'] === $key) {
                return $type;
            }
        }

        return null;
    }

    /**
     * Việc chạy theo giờ của các module (khóa `schedules` của module.php: danh sách [Class::class, 'method'], hoặc
     * ['feature' => khóa tính năng, 'task' => [Class::class, 'method']] để không chạy khi tính năng đó tắt),
     * gọi bởi `NotifyScheduler` với thời điểm hiện tại.
     *
     * @return list<mixed>
     */
    public function schedules(): array
    {
        $out = [];
        foreach ($this->modules() as $module) {
            foreach ($module['schedules'] ?? [] as $task) {
                if (isset($task['task'])) {
                    if (isset($task['feature']) && ! Features::on($task['feature'])) {
                        continue;
                    }
                    $task = $task['task'];
                }
                $out[] = $task;
            }
        }

        return $out;
    }

    /** @return list<string> */
    public function systemRoles(): array
    {
        $roles = [];
        foreach ($this->modules() as $module) {
            array_push($roles, ...($module['roles'] ?? []));
        }

        return array_values(array_unique($roles));
    }

    /**
     * Quyền mặc định của từng vai trò, gộp từ mọi module.
     *
     * @return array<string, list<string>>
     */
    public function defaultRoles(): array
    {
        $roles = [];
        foreach ($this->modules() as $module) {
            foreach ($module['default_roles'] ?? [] as $role => $permissions) {
                $roles[$role] = array_values(array_unique([...($roles[$role] ?? []), ...$permissions]));
            }
        }

        return $roles;
    }

    /**
     * Menu cho người dùng hiện tại: bỏ mục không đủ quyền hoặc chưa có route.
     *
     * @return list<array{label: string, items: list<array<string, mixed>>}>
     */
    public function navigation(?Authenticatable $user): array
    {
        $groups = [];

        foreach ($this->modules() as $module) {
            foreach ($module['navigation'] ?? [] as $group) {
                $label = $group['group'];
                $groups[$label] ??= ['label' => $label, 'order' => $group['order'] ?? self::GROUP_ORDER[$label] ?? 80, 'items' => []];

                foreach ($group['items'] ?? [] as $item) {
                    $allowed = ! isset($item['can']) || ($user && $user->can($item['can']));
                    if ($allowed && Route::has($item['route'])) {
                        $groups[$label]['items'][] = $item;
                    }
                }
            }
        }

        $groups = array_filter($groups, fn (array $g) => $g['items'] !== []);
        uasort($groups, fn (array $a, array $b) => $a['order'] <=> $b['order']);

        return array_values(array_map(function (array $g) use ($user) {
            usort($g['items'], fn (array $a, array $b) => ($a['order'] ?? 50) <=> ($b['order'] ?? 50));

            return [
                'label' => $g['label'],
                'items' => array_map(fn (array $i) => [
                    'label' => $i['label'],
                    'icon' => $i['icon'] ?? 'pi pi-circle',
                    'route' => $i['route'],
                    'match' => $i['match'] ?? $i['route'],
                    'badge' => $this->badge($i, $user),
                ], $g['items']),
            ];
        }, $groups));
    }

    /**
     * Nút tắt trên thanh trên (cạnh tên người dùng), khai báo ở khóa `shortcuts` của module.php:
     * `['label', 'icon', 'route', 'match', 'can', 'order', 'dark' => true (nút nền tối, nổi bật), 'badge' => [Class::class, 'method'], 'badge_label']`.
     * Bỏ nút không đủ quyền hoặc chưa có route; xếp theo `order`.
     *
     * @return list<array{label: string, icon: string, route: string, match: string, dark: bool, badge: ?int, badge_label: ?string}>
     */
    public function shortcuts(?Authenticatable $user): array
    {
        $items = [];
        foreach ($this->modules() as $module) {
            foreach ($module['shortcuts'] ?? [] as $item) {
                $allowed = ! isset($item['can']) || ($user && $user->can($item['can']));
                if ($allowed && Route::has($item['route'])) {
                    $items[] = $item;
                }
            }
        }

        usort($items, fn (array $a, array $b) => ($a['order'] ?? 50) <=> ($b['order'] ?? 50));

        return array_map(fn (array $i) => [
            'label' => $i['label'],
            'icon' => $i['icon'] ?? 'pi pi-circle',
            'route' => $i['route'],
            'match' => $i['match'] ?? $i['route'],
            'dark' => (bool) ($i['dark'] ?? false),
            'badge' => $this->badge($i, $user),
            'badge_label' => $i['badge_label'] ?? null,
        ], $items);
    }

    /** Huy hiệu số bên cạnh mục menu: `'badge' => [Class::class, 'method']`, gọi với người dùng, trả số hoặc null. Lỗi thì bỏ huy hiệu, không làm hỏng menu. */
    private function badge(array $item, ?Authenticatable $user): ?int
    {
        if (! isset($item['badge']) || ! is_callable($item['badge'])) {
            return null;
        }

        try {
            return ($item['badge'])($user) ?: null;
        } catch (\Throwable) {
            return null;
        }
    }
}
