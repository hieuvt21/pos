<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Models\Setting;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * App cài lên màn hình chính (PWA). 'main' = app chính (tên, logo, màu của cửa hàng).
 * Module khai báo thêm app riêng ở module.php (`apps`), ví dụ Chấm công:
 * mở app là vào thẳng trang của module; các trang khớp `match` gắn manifest của app đó.
 * Tên và ảnh của app riêng đổi được (Setting `app_<key>`), ảnh lưu ở public/uploads/branding.
 */
final class InstallableApps
{
    public const NAME_MAX = 30;

    private ?array $definitions = null;

    public function __construct(private readonly ModuleRegistry $modules) {}

    /** @return array<string, array{name: string, description?: string, icon?: string, route: string, match?: string, can?: string, manage?: string, notify?: list<string>}> */
    public function definitions(): array
    {
        if ($this->definitions !== null) {
            return $this->definitions;
        }

        $apps = [];
        foreach ($this->modules->modules() as $module) {
            foreach ($module['apps'] ?? [] as $key => $def) {
                if (is_string($key) && $key !== 'main' && preg_match('/^[a-z][a-z0-9-]*$/', $key) && Route::has($def['route'])) {
                    $apps[$key] = $def;
                }
            }
        }

        return $this->definitions = $apps;
    }

    public function exists(string $key): bool
    {
        return $key === 'main' || isset($this->definitions()[$key]);
    }

    /**
     * Thông tin đầy đủ của một app (đã áp tên, ảnh riêng).
     *
     * @return array{key: string, name: string, default_name: string, custom_name: ?string, id: string, start_url: string, route: ?string, can: ?string, manage: ?string, image: ?string, spec: array}|null
     */
    public function get(string $key): ?array
    {
        $color = Setting::themeColor();

        if ($key === 'main') {
            $branding = Setting::branding();
            $image = $branding['logo']['type'] === 'image' ? $this->ownImage(Setting::read('logo_image')) : null;

            return [
                'key' => 'main',
                'name' => $branding['name'],
                'default_name' => $branding['name'],
                'custom_name' => null,
                'id' => '/',
                'start_url' => '/',
                'route' => null,
                'can' => null,
                'manage' => null,
                'image' => $image,
                'spec' => $this->spec($color, $branding['logo']['icon'], $branding['name'], $image),
            ];
        }

        $def = $this->definitions()[$key] ?? null;
        if (! $def) {
            return null;
        }

        $own = Setting::json('app_'.$key, ['name' => null, 'image' => null]);
        $custom = is_string($own['name']) && trim($own['name']) !== '' ? trim($own['name']) : null;
        $image = $this->ownImage($own['image']);
        $name = $custom ?? $def['name'];

        return [
            'key' => $key,
            'name' => $name,
            'default_name' => $def['name'],
            'custom_name' => $custom,
            'id' => '/app/'.$key,
            'start_url' => route($def['route'], ['pwa' => $key], false), // ?pwa= để trang biết đang mở trong app nào
            'route' => $def['route'],
            'can' => $def['can'] ?? null,
            'manage' => $def['manage'] ?? null,
            'image' => $image,
            'spec' => $this->spec($color, $def['icon'] ?? 'letter', $name, $image),
        ];
    }

    /**
     * App gắn với trang đang mở (chia sẻ cho mọi trang qua Inertia, `pwa`).
     *
     * @return array{key: string, name: string, manifest: string, icon: ?string}
     */
    public function forRequest(Request $request): array
    {
        $route = $request->route()?->getName();
        $user = $request->user();
        $key = 'main';

        if ($route) {
            foreach ($this->definitions() as $k => $def) {
                $allowed = empty($def['can']) || ($user && $user->can($def['can']));
                if ($allowed && Str::is($def['match'] ?? $def['route'], $route)) {
                    $key = $k;
                    break;
                }
            }
        }

        $app = $this->get($key);

        return [
            'key' => $key,
            'name' => $app['name'],
            'manifest' => $key === 'main' ? '/manifest.webmanifest' : route('apps.manifest', $key, false),
            'icon' => $this->iconUrl($app, 'apple', 180),
        ];
    }

    /**
     * App riêng người dùng được dùng, chia sẻ cho mọi trang (`pwaApps`): mở từ biểu tượng app riêng thì
     * giao diện chỉ còn các trang khớp `match` (menu, nút tắt; trang khác tự quay về `home`).
     *
     * @return list<array{key: string, name: string, home: string, match: string, icon: ?string}>
     */
    public function scopes(?Authenticatable $user): array
    {
        $list = [];
        foreach ($this->definitions() as $key => $def) {
            if (! empty($def['can']) && ! ($user && $user->can($def['can']))) {
                continue;
            }
            $app = $this->get($key);
            $list[] = [
                'key' => $key,
                'name' => $app['name'],
                'home' => route($def['route'], [], false),
                'match' => $def['match'] ?? $def['route'],
                'icon' => $this->iconUrl($app, 'any', 192), // logo ở thanh bên khi mở trong app riêng
            ];
        }

        return $list;
    }

    /**
     * Loại thông báo hiện ở chuông khi mở trong app riêng (mẫu kiểu `Str::is`, vd `attendance.*`); null = mọi loại.
     *
     * @return list<string>|null
     */
    public function notifyTypes(?string $key): ?array
    {
        $types = $key ? ($this->definitions()[$key]['notify'] ?? null) : null;

        return is_array($types) && $types !== [] ? $types : null;
    }

    /** Nội dung manifest.webmanifest. */
    public function manifest(string $key): array
    {
        $app = $this->get($key);

        if (AppIcon::supported()) {
            $icons = [
                ['src' => $this->iconUrl($app, 'any', 192), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => $this->iconUrl($app, 'any', 512), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => $this->iconUrl($app, 'maskable', 512), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ];
        } else {
            $icons = $app['image'] ? [['src' => asset($app['image']), 'sizes' => '512x512', 'purpose' => 'any']] : [];
        }

        return [
            'id' => $app['id'],
            'name' => $app['name'],
            'short_name' => Str::limit($app['name'], 12, ''),
            'start_url' => $app['start_url'],
            'scope' => '/', // cả app riêng cũng dùng "/": trang đăng nhập, menu sang trang khác vẫn nằm trong app
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => Setting::themeColor(),
            'lang' => 'vi',
            'icons' => $icons,
        ];
    }

    /** Địa chỉ ảnh biểu tượng (có ?v= đổi theo hình); máy chủ không có GD thì dùng ảnh tải lên nếu có. */
    public function iconUrl(array $app, string $variant, int $size): ?string
    {
        if (! AppIcon::supported()) {
            return $app['image'] ? asset($app['image']) : null;
        }

        return route('apps.icon', ['app' => $app['key'], 'variant' => $variant, 'size' => $size, 'v' => AppIcon::version($app['spec'])], false);
    }

    public function iconFile(string $key, string $variant, int $size): string
    {
        return AppIcon::file($this->get($key)['spec'], $variant, $size);
    }

    /** Dữ liệu cho ô đổi tên, ảnh app riêng (trang Hệ thống → Cài đặt app). */
    public function settings(string $key): array
    {
        $app = $this->get($key);

        return [
            'key' => $key,
            'name' => $app['name'],
            'default_name' => $app['default_name'],
            'custom_name' => $app['custom_name'],
            'has_image' => $app['image'] !== null,
            'glyph' => $this->definitions()[$key]['icon'] ?? 'pi-mobile', // biểu tượng mặc định (khi bỏ ảnh)
            'icon' => $this->iconUrl($app, 'any', 192),
            'name_max' => self::NAME_MAX,
        ];
    }

    /** Đổi tên, ảnh của app riêng. Tên trống hoặc trùng tên gốc = dùng tên gốc. */
    public function save(string $key, ?string $name, ?UploadedFile $file, bool $removeImage): void
    {
        $def = $this->definitions()[$key];
        $own = Setting::json('app_'.$key, ['name' => null, 'image' => null]);
        $name = trim((string) $name);
        $own['name'] = $name !== '' && $name !== $def['name'] ? $name : null;

        if ($file) {
            $fileName = 'app-'.$key.'-'.Str::random(12).'.'.$file->extension();
            $file->move(public_path('uploads/branding'), $fileName);
            $this->deleteImage($own['image']);
            $own['image'] = 'uploads/branding/'.$fileName;
        } elseif ($removeImage) {
            $this->deleteImage($own['image']);
            $own['image'] = null;
        }

        Setting::putJson('app_'.$key, $own);
    }

    /** Route mở đầu của app (khi đăng nhập trong app riêng mà không có trang định vào). */
    public function startRoute(?string $key, ?Authenticatable $user): ?string
    {
        $def = $key ? ($this->definitions()[$key] ?? null) : null;

        return $def && $user && (empty($def['can']) || $user->can($def['can'])) ? $def['route'] : null;
    }

    /** App riêng đang mở trang đăng nhập (đọc ?pwa= trong trang định vào trước khi bị đẩy ra đăng nhập). */
    public function fromUrl(?string $url): ?array
    {
        parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $query);
        $key = is_string($query['pwa'] ?? null) ? $query['pwa'] : null;
        $app = $key && $key !== 'main' ? $this->get($key) : null;

        return $app ? ['key' => $app['key'], 'name' => $app['name']] : null;
    }

    private function spec(string $color, string $glyph, string $name, ?string $image): array
    {
        if ($image) {
            return ['color' => $color, 'image' => public_path($image)];
        }

        return $glyph === 'letter'
            ? ['color' => $color, 'glyph' => 'letter', 'text' => mb_strtoupper(mb_substr(trim($name) ?: 'A', 0, 1))]
            : ['color' => $color, 'glyph' => $glyph];
    }

    private function ownImage(mixed $path): ?string
    {
        return is_string($path) && str_starts_with($path, 'uploads/branding/') && is_file(public_path($path)) ? $path : null;
    }

    private function deleteImage(mixed $path): void
    {
        if (is_string($path) && str_starts_with($path, 'uploads/branding/app-')) {
            @unlink(public_path($path));
        }
    }
}
