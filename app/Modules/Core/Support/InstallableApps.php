<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Models\Setting;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * App cài lên màn hình chính (PWA). 'main' = app chính (app full): mặc định theo tên, logo, màu ở Giao diện.
 * Module khai báo thêm app riêng ở module.php (`apps`), ví dụ Chấm công:
 * mở app là vào thẳng trang của module; các trang khớp `match` gắn manifest của app đó.
 * Tên và ảnh của mọi app đổi được (Setting `app_<key>`, kể cả `app_main`), ảnh lưu ở public/uploads/branding.
 * Biểu tượng nhỏ trên thông báo (`badge`): theo logo app (mặc định), hình có sẵn (`BadgeIcons`) hoặc ảnh riêng.
 * Đổi tên, ảnh app chính không đụng tới tên, logo trong app (vẫn theo Giao diện).
 */
final class InstallableApps
{
    public const NAME_MAX = 30;

    /** Kiểu biểu tượng nhỏ trên thông báo: theo logo app, hình có sẵn, ảnh tải riêng. */
    public const BADGE_TYPES = ['logo', 'icon', 'image'];

    /** Quyền đổi tên, ảnh app chính (giống trang Giao diện, Thiết lập cửa hàng). */
    private const MAIN_MANAGE = 'settings.manage';

    private ?array $definitions = null;

    public function __construct(private readonly ModuleRegistry $modules) {}

    /** @return array<string, array{name: string, description?: string, icon?: string, route: string, match?: string, can?: string, manage?: string, notify?: list<string>, like_main?: bool}> `like_main` = app của khách hàng: tên, logo theo app chính, không hiện cho nhân viên */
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

    /** App riêng dành cho nhân viên (bỏ app của khách hàng). @return array<string, array<string, mixed>> */
    public function forStaff(): array
    {
        return array_filter($this->definitions(), fn (array $def) => empty($def['like_main']));
    }

    public function exists(string $key): bool
    {
        return $key === 'main' || isset($this->definitions()[$key]);
    }

    /**
     * Thông tin đầy đủ của một app (đã áp tên, ảnh riêng).
     *
     * `custom_image` = ảnh riêng của app; `default_image` = logo ở Giao diện (chỉ app chính); `image` = ảnh đang dùng.
     *
     * @return array{key: string, name: string, default_name: string, custom_name: ?string, id: string, start_url: string, route: ?string, can: ?string, manage: ?string, image: ?string, custom_image: ?string, default_image: ?string, glyph: string, badge: array, spec: array}|null
     */
    public function get(string $key): ?array
    {
        $def = $key === 'main' ? null : ($this->definitions()[$key] ?? null);
        if ($key !== 'main' && ! $def) {
            return null;
        }
        if ($def['like_main'] ?? false) {
            return [
                'key' => $key,
                'id' => '/app/'.$key,
                'start_url' => route($def['route'], ['pwa' => $key], false),
                'route' => $def['route'],
                'manage' => null,
            ] + $this->get('main');
        }

        $color = Setting::themeColor();
        $own = Setting::json('app_'.$key, ['name' => null, 'image' => null]);
        $custom = is_string($own['name']) && trim($own['name']) !== '' ? trim($own['name']) : null;
        $customImage = $this->ownImage($own['image']);
        $badge = $this->badge($own['badge'] ?? null);

        if ($key === 'main') {
            $branding = Setting::branding();
            $logo = $branding['logo']['type'] === 'image' ? $this->ownImage(Setting::read('logo_image')) : null;
            $image = $customImage ?? $logo;

            return [
                'key' => 'main',
                'name' => $custom ?? $branding['name'],
                'default_name' => $branding['name'],
                'custom_name' => $custom,
                'id' => '/',
                'start_url' => '/',
                'route' => null,
                'can' => null,
                'manage' => self::MAIN_MANAGE,
                'image' => $image,
                'custom_image' => $customImage,
                'default_image' => $logo,
                'glyph' => $branding['logo']['icon'],
                'badge' => $badge,
                // chữ cái lấy theo tên ở Giao diện: chỉ đổi tên app thì biểu tượng giữ nguyên
                'spec' => $this->spec($color, $branding['logo']['icon'], $branding['name'], $image),
            ];
        }

        $image = $customImage;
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
            'custom_image' => $customImage,
            'default_image' => null,
            'glyph' => $def['icon'] ?? 'pi-mobile',
            'badge' => $badge,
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
                if (Str::is($def['match'] ?? $def['route'], $route) && (empty($def['can']) || ($user && $user->can($def['can'])))) {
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
     * @return list<array{key: string, name: string, home: string, scope: string, match: string, icon: ?string}>
     */
    public function scopes(?Authenticatable $user, ?string $userAgent = null): array
    {
        $list = [];
        foreach ($this->forStaff() as $key => $def) {
            if (! empty($def['can']) && ! ($user && $user->can($def['can']))) {
                continue;
            }
            $app = $this->get($key);
            $list[] = [
                'key' => $key,
                'name' => $app['name'],
                'home' => route($def['route'], [], false),
                'scope' => $this->scope($key, $userAgent), // service worker của app đăng ký cùng phạm vi để thông báo mang tên app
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

    /**
     * Phạm vi (`scope`) của app. Chrome Android coi trang nằm trong phạm vi của app đã cài là "đã cài rồi", nên app riêng
     * chỉ nhận phần đường dẫn của nó (vd `/attendance`) thì mới cài được cạnh app chính (cài app riêng trước).
     * Máy khác giữ "/": iPhone mở trang ngoài phạm vi (đăng nhập, hồ sơ) sang cửa sổ khác nên không thu hẹp.
     */
    public function scope(string $key, ?string $userAgent): string
    {
        $def = $this->definitions()[$key] ?? null;

        return $def && str_contains((string) $userAgent, 'Android') ? route($def['route'], [], false) : '/';
    }

    /** Nội dung manifest.webmanifest. */
    public function manifest(string $key, ?string $userAgent = null): array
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
            'scope' => $this->scope($key, $userAgent),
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

        return route('apps.icon', ['app' => $app['key'], 'variant' => $variant, 'size' => $size, 'v' => AppIcon::version($this->specFor($app, $variant))], false);
    }

    public function iconFile(string $key, string $variant, int $size): string
    {
        return AppIcon::file($this->specFor($this->get($key), $variant), $variant, $size);
    }

    /**
     * Biểu tượng gửi kèm thông báo đẩy; app không còn thì dùng app chính.
     *
     * @return array{icon: ?string, badge: ?string}
     */
    public function notifyIcons(string $key): array
    {
        $app = $this->get($this->exists($key) ? $key : 'main');

        return [
            'icon' => $this->iconUrl($app, 'any', 192),
            'badge' => AppIcon::supported() ? $this->iconUrl($app, 'badge', 192) : null,
        ];
    }

    private function specFor(array $app, string $variant): array
    {
        if ($variant !== 'badge') {
            return $app['spec'];
        }

        return match ($app['badge']['type']) {
            'icon' => $this->spec('#ffffff', $app['badge']['icon'], $app['name'], null),
            'image' => $this->logoBadge($app, public_path($app['badge']['image'])),
            default => $this->logoBadge($app, $app['image'] ? public_path($app['image']) : null),
        };
    }

    /** Hình một màu tách từ ảnh; không có ảnh hoặc không tách được thì vẽ biểu tượng / chữ cái của app. */
    private function logoBadge(array $app, ?string $image): array
    {
        return $this->spec('#ffffff', $app['glyph'], $app['default_name'], null) + ($image ? ['image' => $image] : []);
    }

    /** @return array{type: string, icon: ?string, image: ?string} biểu tượng nhỏ đang dùng; dữ liệu hỏng thì theo logo */
    private function badge(mixed $own): array
    {
        $type = is_array($own) ? ($own['type'] ?? null) : null;
        $icon = $type === 'icon' && in_array($own['icon'] ?? null, BadgeIcons::keys(), true) ? $own['icon'] : null;
        $image = $type === 'image' ? $this->ownImage($own['image'] ?? null) : null;

        return ['type' => $icon || $image ? $type : 'logo', 'icon' => $icon, 'image' => $image];
    }

    /**
     * Xem trước biểu tượng nhỏ (PNG dạng data:) theo logo của app hoặc theo ảnh vừa chọn, chưa lưu gì.
     * `null` = ảnh này không tách ra hình được.
     */
    public function badgePreview(string $key, ?string $path = null): ?string
    {
        if (! AppIcon::supported() || ($path && ! AppIcon::hasShape($path))) {
            return null;
        }
        $app = $this->get($key);
        $png = $path
            ? AppIcon::png(['image' => $path], 'badge', 192)
            : (string) file_get_contents(AppIcon::file($this->specFor(['badge' => $this->badge(null)] + $app, 'badge'), 'badge', 192));

        return 'data:image/png;base64,'.base64_encode($png);
    }

    /** Quyền cần có để đổi tên, ảnh của app; null = không đổi được. */
    public function manageAbility(string $key): ?string
    {
        return $key === 'main' ? self::MAIN_MANAGE : ($this->definitions()[$key]['manage'] ?? null);
    }

    /** Logo có tách được thành hình một màu không (nhớ lại theo ảnh cho khỏi tính mỗi lần mở trang). */
    private function logoHasShape(?string $image): bool
    {
        $path = $image ? public_path($image) : null;

        return ! $path || Cache::remember('app-shape:'.md5($path.filemtime($path)), now()->addDays(30), fn () => AppIcon::hasShape($path));
    }

    /** Dữ liệu cho ô đổi tên, ảnh app (trang Hệ thống → Cài đặt app). */
    public function settings(string $key): array
    {
        $app = $this->get($key);

        return [
            'key' => $key,
            'name' => $app['name'],
            'default_name' => $app['default_name'],
            'custom_name' => $app['custom_name'],
            'has_image' => $app['custom_image'] !== null,
            // Biểu tượng mặc định (khi bỏ ảnh riêng): logo ở Giao diện, chữ cái đầu ('letter') hoặc biểu tượng PrimeIcons
            'default_image' => $app['default_image'] ? asset($app['default_image']) : null,
            'glyph' => $app['glyph'],
            'icon' => $this->iconUrl($app, 'any', 192),
            'name_max' => self::NAME_MAX,
            // Biểu tượng nhỏ trên thông báo; máy chủ không có GD thì không vẽ được nên ẩn phần này
            'badge' => AppIcon::supported() ? [
                'type' => $app['badge']['type'],
                'icon' => $app['badge']['icon'],
                'has_image' => $app['badge']['image'] !== null,
                'image_url' => $app['badge']['image'] ? $this->iconUrl($app, 'badge', 192) : null,
                'logo_url' => $this->badgePreview($key), // hình khi chọn "Theo logo app"
                'logo_ok' => $this->logoHasShape($app['image']),
            ] : null,
        ];
    }

    /**
     * Đổi tên, ảnh của app. Tên trống hoặc trùng tên gốc = dùng tên gốc (app chính: tên ở Giao diện).
     *
     * @param  array{type: string, icon?: ?string, file?: ?UploadedFile}|null  $badge  biểu tượng nhỏ trên thông báo, null = giữ nguyên
     */
    public function save(string $key, ?string $name, ?UploadedFile $file, bool $removeImage, ?array $badge = null): void
    {
        $default = $this->get($key)['default_name'];
        $own = Setting::json('app_'.$key, ['name' => null, 'image' => null]);
        $name = trim((string) $name);
        $own['name'] = $name !== '' && $name !== $default ? $name : null;

        if ($file) {
            $path = $this->storeImage($file, 'app-'.$key);
            $this->deleteImage($own['image']);
            $own['image'] = $path;
        } elseif ($removeImage) {
            $this->deleteImage($own['image']);
            $own['image'] = null;
        }

        if ($badge) {
            $old = $own['badge']['image'] ?? null;
            $upload = $badge['type'] === 'image' ? ($badge['file'] ?? null) : null;
            $image = $upload ? $this->storeImage($upload, 'app-'.$key.'-badge') : ($badge['type'] === 'image' ? $old : null);
            if ($old && $old !== $image) {
                $this->deleteImage($old);
            }
            $own['badge'] = match ($badge['type']) {
                'icon' => ['type' => 'icon', 'icon' => $badge['icon']],
                'image' => ['type' => 'image', 'image' => $image],
                default => null,
            };
            if (! $own['badge']) {
                unset($own['badge']); // theo logo app = mặc định, không cần lưu
            }
        }

        Setting::putJson('app_'.$key, $own);
    }

    /** Route mở đầu của app (khi đăng nhập trong app riêng mà không có trang định vào). */
    public function startRoute(?string $key, ?Authenticatable $user): ?string
    {
        $def = $key ? ($this->forStaff()[$key] ?? null) : null;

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

    private function storeImage(UploadedFile $file, string $prefix): string
    {
        $name = $prefix.'-'.Str::random(12).'.'.$file->extension();
        $file->move(public_path('uploads/branding'), $name);

        return 'uploads/branding/'.$name;
    }

    private function deleteImage(mixed $path): void
    {
        if (is_string($path) && str_starts_with($path, 'uploads/branding/app-')) {
            @unlink(public_path($path));
        }
    }
}
