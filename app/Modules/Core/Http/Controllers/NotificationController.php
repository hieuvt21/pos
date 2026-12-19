<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\AppNotification;
use App\Modules\Core\Models\PushSubscription;
use App\Modules\Core\Support\InstallableApps;
use App\Modules\Core\Support\NotifyChannels;
use App\Modules\Core\Support\WebPush;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/**
 * Chuông thông báo trên thanh trên (trình duyệt hỏi lại khoảng 30 giây một lần) và đăng ký thông báo đẩy theo máy.
 * Mỗi người chỉ thấy thông báo của mình. Mở trong app riêng (`?pwa=attendance`) thì chỉ các loại của app đó.
 * Không đặt tên tham số là `app` trên địa chỉ: tường lửa của hosting chặn (lỗi 406).
 */
class NotificationController extends Controller
{
    public function __construct(private readonly InstallableApps $apps) {}

    public function feed(Request $request): JsonResponse
    {
        $types = $this->apps->notifyTypes($request->string('pwa')->toString() ?: null);
        $mine = fn () => $this->ofTypes(AppNotification::where('user_id', $request->user()->id), $types);

        $items = $mine()->orderByDesc('id')->limit(20)->get()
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
            'unread' => $mine()->whereNull('read_at')->count(),
            'items' => $items,
            'push_enabled' => NotifyChannels::pushEnabled(), // công tắc chung của cửa hàng
            'push_key' => $request->boolean('key') ? $this->pushKey() : null,
        ]);
    }

    /** Đánh dấu đã đọc: một số thông báo (`ids`) hoặc tất cả. */
    public function read(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['nullable', 'array', 'max:100'], 'ids.*' => ['integer'], 'app' => ['nullable', 'string', 'max:40']]);
        $types = $this->apps->notifyTypes($data['app'] ?? null);

        $this->ofTypes(AppNotification::where('user_id', $request->user()->id), $types)->whereNull('read_at')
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
            'app' => ['nullable', 'string', 'max:40'],
            'device' => ['nullable', 'string', 'max:40'],
            'replaces' => ['nullable', 'string', 'max:2000'],
        ], [
            'endpoint.*' => 'Địa chỉ nhận thông báo không hợp lệ.',
            'keys.*' => 'Khóa nhận thông báo không hợp lệ.',
        ]);

        $app = isset($data['app']) && $this->apps->exists($data['app']) ? $data['app'] : null;

        // App riêng chuyển từ đăng ký chung của trang web sang đăng ký của riêng nó (phạm vi hẹp trên Android):
        // chỉ chuyển khi đăng ký cũ không phải của app khác (vd. app chính đã cài trên cùng máy)
        if (! empty($data['replaces'])) {
            $old = PushSubscription::where('user_id', $request->user()->id)->where('endpoint_hash', hash('sha256', $data['replaces']))->first();
            if (! $old || ($old->app !== null && $old->app !== $app)) {
                return response()->json(['ok' => false]);
            }
            $old->delete();
        }

        // Một máy chỉ thuộc một người: đăng nhập tài khoản khác trên cùng máy thì chuyển sang người mới
        PushSubscription::updateOrCreate(
            ['endpoint_hash' => hash('sha256', $data['endpoint'])],
            [
                'user_id' => $request->user()->id,
                'endpoint' => $data['endpoint'],
                'p256dh' => $data['keys']['p256dh'],
                'auth' => $data['keys']['auth'],
                'app' => $app,
                'device' => $data['device'] ?? null,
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

    /**
     * Chỉ các loại thông báo khớp mẫu (`attendance`, `attendance.*`); null = không lọc.
     *
     * @param  Builder<AppNotification>  $query
     * @param  list<string>|null  $types
     * @return Builder<AppNotification>
     */
    private function ofTypes(Builder $query, ?array $types): Builder
    {
        if ($types === null) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($types) {
            foreach ($types as $type) {
                if (str_contains($type, '*')) {
                    $q->orWhere('type', 'like', str_replace('*', '%', $type)); // tên loại chỉ có chữ, số, dấu chấm, gạch dưới
                } else {
                    $q->orWhere('type', $type);
                }
            }
        });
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
