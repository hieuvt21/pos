<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\AppIcon;
use App\Modules\Core\Support\DataWiper;
use App\Modules\Core\Support\InstallableApps;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Cài app lên màn hình chính: trang Hệ thống → Cài đặt app, manifest, biểu tượng PNG của app chính
 * và các app riêng của module (ví dụ Chấm công), đổi tên / ảnh app riêng.
 */
class InstallAppController extends Controller
{
    public function __construct(private readonly InstallableApps $apps) {}

    /**
     * Hệ thống → Cài đặt app: ai cũng mở được. Chỉ liệt kê app riêng người dùng được dùng;
     * ô đổi tên, ảnh chỉ có khi có quyền `manage` của app đó.
     */
    public function index(Request $request, DataWiper $wiper): Response
    {
        $user = $request->user();
        $main = $this->apps->get('main');

        $apps = [[
            'key' => 'main',
            'name' => $main['name'],
            'note' => 'Đủ mọi chức năng: bán hàng, khách hàng, lịch hẹn, chấm công…',
            'icon' => $this->apps->iconUrl($main, 'any', 192),
            'glyph' => 'pi-shop',
            'url' => null, // cài ngay tại trang này (trang của app chính)
            'settings' => null,
        ]];

        foreach ($this->apps->definitions() as $key => $def) {
            if (! empty($def['can']) && ! $user->can($def['can'])) {
                continue;
            }
            $app = $this->apps->get($key);
            $apps[] = [
                'key' => $key,
                'name' => $app['name'],
                'note' => $def['description'] ?? null,
                'icon' => $this->apps->iconUrl($app, 'any', 192),
                'glyph' => $def['icon'] ?? 'pi-mobile',
                // Trình duyệt chỉ mời cài app của trang đang mở, nên sang trang của app rồi mới cài (?cai-app hiện ô mời).
                // Kèm ?pwa= để iPhone ("Thêm vào MH chính" lưu địa chỉ đang mở) mở lên cũng biết là app riêng.
                'url' => route($def['route'], ['pwa' => $key, 'cai-app' => 1], false),
                'settings' => ! empty($def['manage']) && $user->can($def['manage']) ? $this->apps->settings($key) : null,
            ];
        }

        return Inertia::render('Apps/Index', [
            'apps' => $apps,
            'canBrand' => $user->can('settings.manage'), // tên, logo app chính đổi ở Giao diện
            'data' => $user->can('data.manage') ? DataController::props($wiper) : null, // sao lưu, xóa dữ liệu: chỉ quản trị viên
        ]);
    }

    public function manifest(string $app = 'main'): JsonResponse
    {
        abort_unless($this->apps->exists($app), 404);

        return response()->json(
            $this->apps->manifest($app),
            200,
            ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'no-cache'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }

    public function icon(string $app, string $variant, string $size): BinaryFileResponse
    {
        abort_unless(
            AppIcon::supported() && $this->apps->exists($app)
                && in_array($variant, AppIcon::VARIANTS, true) && in_array((int) $size, AppIcon::SIZES, true),
            404,
        );

        // URL có ?v= đổi theo hình nên cho trình duyệt giữ lâu
        return response()->file($this->apps->iconFile($app, $variant, (int) $size), [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    public function update(Request $request, string $app): RedirectResponse
    {
        $def = $this->apps->definitions()[$app] ?? null;
        abort_unless($def, 404);
        abort_unless(! empty($def['manage']) && $request->user()->can($def['manage']), 403);

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:'.InstallableApps::NAME_MAX],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:min_width=192,min_height=192'],
            'remove_image' => ['boolean'],
        ], [
            'name.max' => 'Tên app tối đa '.InstallableApps::NAME_MAX.' ký tự.',
            'image.image' => 'Ảnh phải là JPG, PNG hoặc WebP.',
            'image.mimes' => 'Ảnh phải là JPG, PNG hoặc WebP.',
            'image.max' => 'Ảnh tối đa 2 MB.',
            'image.dimensions' => 'Ảnh tối thiểu 192 × 192 px (nên dùng ảnh vuông 512 × 512 px).',
        ]);

        $this->apps->save($app, $data['name'] ?? null, $request->file('image'), (bool) ($data['remove_image'] ?? false));

        return back()->with('success', 'Đã lưu app '.$this->apps->get($app)['name'].'.');
    }
}
