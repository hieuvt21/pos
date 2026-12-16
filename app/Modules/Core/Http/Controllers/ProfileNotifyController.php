<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Support\ModuleRegistry;
use App\Modules\Core\Support\NotifyChannels;
use App\Modules\Core\Support\TelegramBot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Hồ sơ > Thông báo: mỗi người chọn kênh (App / Telegram riêng / Email riêng) cho từng loại thông báo mình được nhận,
 * và kết nối Telegram riêng bằng link t.me/<bot>?start=<mã một lần> (không cần webhook).
 */
class ProfileNotifyController extends Controller
{
    /** Dữ liệu cho phần Thông báo ở trang Hồ sơ. */
    public static function props(User $user): array
    {
        $config = NotifyChannels::config();
        $types = [];
        foreach (app(ModuleRegistry::class)->notificationTypes() as $t) {
            if ($t['can'] && ! $user->can($t['can'])) {
                continue;
            }
            $types[] = [
                'key' => $t['key'],
                'label' => $t['label'],
                'module' => $t['module'],
                'hint' => $t['hint'],
                'schedule' => $t['schedule'],
                'shop_on' => NotifyChannels::route($t['key'], $config)['app'],
                'mine' => NotifyChannels::userRoute($user->notify_prefs, $t['key']),
            ];
        }

        return [
            'types' => $types,
            'telegram' => [
                'ready' => NotifyChannels::botToken($config) !== null,
                'connected' => (bool) $user->telegram_chat_id,
                'bot' => (string) $config['telegram']['bot'],
            ],
            'email' => ['address' => (string) $user->email, 'ready' => NotifyChannels::mailReady($config)],
        ];
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'prefs' => ['present', 'array'],
            'prefs.*.app' => ['boolean'],
            'prefs.*.telegram' => ['boolean'],
            'prefs.*.email' => ['boolean'],
        ]);

        $user = $request->user();
        $allowed = array_column(self::props($user)['types'], 'key');
        $prefs = is_array($user->notify_prefs) ? $user->notify_prefs : [];
        foreach ($allowed as $key) {
            if (! isset($data['prefs'][$key])) {
                continue;
            }
            $current = NotifyChannels::userRoute($prefs, $key);
            foreach (NotifyChannels::CHANNELS as $channel) {
                $prefs[$key][$channel] = (bool) ($data['prefs'][$key][$channel] ?? $current[$channel]);
            }
        }
        $user->forceFill(['notify_prefs' => $prefs])->save();

        return back()->with('success', 'Đã lưu cài đặt thông báo.');
    }

    /** Tạo link kết nối Telegram (mã dùng trong 30 phút). */
    public function link(Request $request): JsonResponse
    {
        $config = NotifyChannels::config();
        $token = NotifyChannels::botToken($config);
        if (! $token) {
            return response()->json(['ok' => false, 'message' => 'Cửa hàng chưa cài bot Telegram (Cài đặt > Thông báo).']);
        }

        $bot = (string) $config['telegram']['bot'];
        if ($bot === '') {
            try {
                $bot = TelegramBot::me($token);
            } catch (RuntimeException $e) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()]);
            }
            $config['telegram']['bot'] = $bot;
            NotifyChannels::save($config);
        }

        $code = Str::random(16);
        Cache::put(self::cacheKey($request->user()), $code, now()->addMinutes(30));

        return response()->json(['ok' => true, 'url' => 'https://t.me/'.$bot.'?start='.$code, 'bot' => $bot]);
    }

    /** Sau khi bấm Start trong Telegram: tìm tin "/start <mã>" để lấy mã chat riêng. */
    public function check(Request $request): JsonResponse
    {
        $user = $request->user();
        $code = Cache::get(self::cacheKey($user));
        $token = NotifyChannels::botToken();
        if (! $code || ! $token) {
            return response()->json(['ok' => false, 'message' => 'Mã kết nối đã hết hạn. Bấm "Kết nối Telegram" lại.']);
        }

        try {
            $chatId = TelegramBot::findStart($token, $code);
            if (! $chatId) {
                return response()->json(['ok' => false, 'message' => 'Chưa thấy bạn bấm Start (Bắt đầu) trong Telegram. Mở link, bấm Start rồi thử lại.']);
            }
            $user->forceFill(['telegram_chat_id' => $chatId])->save();
            Cache::forget(self::cacheKey($user));
            NotifyChannels::sendTo('telegram', 'Đã kết nối Telegram', 'Xin chào '.$user->name.', từ giờ bạn nhận thông báo riêng ở đây (chọn loại ở Hồ sơ > Thông báo).', null, null, $chatId);
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()]);
        }

        return response()->json(['ok' => true, 'message' => 'Đã kết nối Telegram.']);
    }

    public function disconnect(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['telegram_chat_id' => null])->save();

        return back()->with('success', 'Đã ngắt kết nối Telegram.');
    }

    /** Gửi thử tới Telegram riêng và email riêng của chính mình. */
    public function test(Request $request): JsonResponse
    {
        $user = $request->user();
        $props = self::props($user);
        $results = [];

        if ($props['telegram']['ready'] && $user->telegram_chat_id) {
            $results[] = $this->try('Telegram', fn () => NotifyChannels::sendTo('telegram', 'Thông báo thử', 'Tin riêng gửi cho '.$user->name.'.', null, null, $user->telegram_chat_id));
        }
        if ($props['email']['ready'] && $user->email) {
            $results[] = $this->try('Email', fn () => NotifyChannels::sendTo('email', 'Thông báo thử', 'Tin riêng gửi cho '.$user->name.'.', null, null, $user->email));
        }
        if ($results === []) {
            return response()->json(['ok' => false, 'message' => 'Bạn chưa có kênh riêng nào: kết nối Telegram hoặc thêm email ở Thông tin cá nhân.']);
        }

        $ok = ! in_array(false, array_column($results, 'ok'), true);

        return response()->json(['ok' => $ok, 'message' => implode(' ', array_column($results, 'message'))]);
    }

    /** @return array{ok: bool, message: string} */
    private function try(string $label, callable $send): array
    {
        try {
            $send();

            return ['ok' => true, 'message' => $label.': đã gửi.'];
        } catch (RuntimeException $e) {
            return ['ok' => false, 'message' => $label.': '.$e->getMessage()];
        }
    }

    private static function cacheKey(User $user): string
    {
        return 'tg-link:'.$user->id;
    }
}
