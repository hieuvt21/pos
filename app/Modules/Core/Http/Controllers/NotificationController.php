<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\AppNotification;
use App\Modules\Core\Models\PushSubscription;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\WebPush;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/**
 * Chuông thông báo trên thanh trên (trình duyệt hỏi lại khoảng 30 giây một lần) và đăng ký thông báo đẩy theo máy.
 * Mỗi người chỉ thấy thông báo của mình.
 */
class NotificationController extends Controller
{
    /** Màu đậm (mức 600) của từng chủ đề, dùng cho thanh trạng thái khi mở app từ màn hình chính. */
    private const THEME_COLORS = [
        'teal' => '#0d9488', 'emerald' => '#059669', 'green' => '#16a34a', 'lime' => '#65a30d', 'cyan' => '#0891b2',
        'sky' => '#0284c7', 'blue' => '#2563eb', 'indigo' => '#4f46e5', 'violet' => '#7c3aed', 'purple' => '#9333ea',
        'fuchsia' => '#c026d3', 'pink' => '#db2777', 'rose' => '#e11d48', 'red' => '#dc2626', 'orange' => '#ea580c',
        'amber' => '#d97706', 'slate' => '#475569',
    ];

    public function feed(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $items = AppNotification::where('user_id', $userId)->orderByDesc('id')->limit(20)->get()
            ->map(fn (AppNotification $n) => [
                'id' => $n->id,
                'type' => $n->type,
                'title' => $n->title,
                'body' => $n->body,
                'url' => $n->url,
                'data' => $n->data,
                'read' => $n->read_at !== null,
                'created_at' => $n->created_at?->toIso8601String(),
            ]);

        return response()->json([
            'unread' => AppNotification::where('user_id', $userId)->whereNull('read_at')->count(),
            'items' => $items,
            'push_key' => $request->boolean('key') ? $this->pushKey() : null,
        ]);
    }

    /** Đánh dấu đã đọc: một số thông báo (`ids`) hoặc tất cả. */
    public function read(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['nullable', 'array', 'max:100'], 'ids.*' => ['integer']]);

        AppNotification::where('user_id', $request->user()->id)->whereNull('read_at')
            ->when(! empty($data['ids']), fn ($q) => $q->whereIn('id', $data['ids']))
            ->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function subscribe(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000', 'url:https'],
            'keys.p256dh' => ['required', 'string', 'max:120'],
            'keys.auth' => ['required', 'string', 'max:60'],
        ], [
            'endpoint.*' => 'Địa chỉ nhận thông báo không hợp lệ.',
            'keys.*' => 'Khóa nhận thông báo không hợp lệ.',
        ]);

        // Một máy chỉ thuộc một người: đăng nhập tài khoản khác trên cùng máy thì chuyển sang người mới
        PushSubscription::updateOrCreate(
            ['endpoint_hash' => hash('sha256', $data['endpoint'])],
            [
                'user_id' => $request->user()->id,
                'endpoint' => $data['endpoint'],
                'p256dh' => $data['keys']['p256dh'],
                'auth' => $data['keys']['auth'],
                'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
            ],
        );

        return response()->json(['ok' => true]);
    }

    public function unsubscribe(Request $request): JsonResponse
    {
        $endpoint = (string) $request->input('endpoint');
        PushSubscription::where('user_id', $request->user()->id)->where('endpoint_hash', hash('sha256', $endpoint))->delete();

        return response()->json(['ok' => true]);
    }

    /** Tệp manifest để "Thêm vào màn hình chính" (iPhone chỉ nhận thông báo đẩy khi mở app từ màn hình chính). */
    public function manifest(): JsonResponse
    {
        $branding = Setting::branding();
        $icon = $branding['logo']['type'] === 'image' && $branding['logo']['image_url'] ? $branding['logo']['image_url'] : null;

        return response()->json([
            'name' => $branding['name'],
            'short_name' => Str::limit($branding['name'], 12, ''),
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => $branding['theme'] === 'custom' ? $branding['theme_custom'] : (self::THEME_COLORS[$branding['theme']] ?? '#0d9488'),
            'lang' => 'vi',
            'icons' => $icon ? [['src' => $icon, 'sizes' => '512x512', 'purpose' => 'any']] : [],
        ], 200, ['Content-Type' => 'application/manifest+json']);
    }

    private function pushKey(): ?string
    {
        try {
            return WebPush::publicKey();
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }
}
