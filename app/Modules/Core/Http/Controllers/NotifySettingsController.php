<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\NotificationDelivery;
use App\Modules\Core\Models\PushSubscription;
use App\Modules\Core\Support\ModuleRegistry;
use App\Modules\Core\Support\Notifier;
use App\Modules\Core\Support\NotifyChannels;
use App\Modules\Core\Support\NotifyScheduler;
use App\Modules\Core\Support\StaffDirectory;
use App\Modules\Core\Support\TelegramBot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Cài đặt > Thông báo: kênh App (đẩy về máy), Telegram, Email và bảng chọn loại thông báo nào gửi qua kênh nào.
 * Mã bot / mật khẩu không bao giờ trả ra trình duyệt; để trống khi lưu = giữ mã cũ.
 */
class NotifySettingsController extends Controller
{
    public function edit(ModuleRegistry $registry): Response
    {
        $config = NotifyChannels::config();
        $types = array_map(fn (array $t) => $t + ['route' => NotifyChannels::route($t['key'], $config)], $registry->notificationTypes());
        $recent = NotificationDelivery::latest('id')->limit(30)->pluck('user_id')->filter()->all();
        $names = StaffDirectory::names($recent);

        return Inertia::render('NotifySettings/Edit', [
            'push' => ['enabled' => (bool) $config['app']['enabled']],
            'telegram' => [
                'enabled' => (bool) $config['telegram']['enabled'],
                'has_token' => NotifyChannels::decrypt($config['telegram']['token']) !== null,
                'bot' => (string) $config['telegram']['bot'],
                'chat_id' => (string) $config['telegram']['chat_id'],
                'chat_title' => (string) $config['telegram']['chat_title'],
            ],
            'email' => [
                'enabled' => (bool) $config['email']['enabled'],
                'host' => (string) $config['email']['host'],
                'port' => (int) $config['email']['port'],
                'username' => (string) $config['email']['username'],
                'has_password' => NotifyChannels::decrypt($config['email']['password']) !== null,
                'from_name' => (string) $config['email']['from_name'],
                'to' => implode(', ', $config['email']['to']),
            ],
            'types' => $types,
            'options' => $config['options'],
            'cron' => [
                'url' => route('notify.cron', NotifyChannels::cronKey()),
                'command' => 'php '.base_path('artisan').' pos:notify',
                'last_run' => ($last = NotifyScheduler::lastRun()) ? Carbon::parse($last)->format('H:i d/m/Y') : null,
            ],
            'ready' => ['telegram' => NotifyChannels::ready('telegram', $config), 'email' => NotifyChannels::ready('email', $config)],
            'deliveries' => NotificationDelivery::latest('id')->limit(30)->get()->map(fn (NotificationDelivery $d) => [
                'id' => $d->id,
                'channel' => (NotifyChannels::LABELS[$d->channel] ?? $d->channel).($d->user_id ? ' riêng: '.($names[$d->user_id] ?? 'đã xóa') : ''),
                'title' => $d->title,
                'status' => $d->status,
                'error' => $d->error,
                'attempts' => $d->attempts,
                'can_retry' => $d->status !== NotificationDelivery::SENT && $d->attempts < NotifyChannels::MAX_ATTEMPTS,
                'created_at' => $d->created_at->format('d/m H:i'),
            ]),
        ]);
    }

    /** Công tắc chung: có đẩy thông báo về máy nhân viên không (tắt thì chuông trong app vẫn ghi). */
    public function updateApp(Request $request): RedirectResponse
    {
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $config = NotifyChannels::config();
        $config['app'] = ['enabled' => (bool) $data['enabled']];
        NotifyChannels::save($config);

        return back()->with('success', $data['enabled'] ? 'Đã bật thông báo qua app.' : 'Đã tắt thông báo qua app.');
    }

    /** Gửi thử tới các máy của chính người bấm (cả khi công tắc chung đang tắt). */
    public function testApp(Request $request): JsonResponse
    {
        $id = (int) $request->user()->id;
        if (! PushSubscription::where('user_id', $id)->exists()) {
            return response()->json(['ok' => false, 'message' => 'Bạn chưa bật thông báo trên máy nào. Bật "Thông báo trên máy này" trước.']);
        }

        $sent = Notifier::push([$id], [
            'title' => 'Thông báo thử',
            'body' => 'Máy này nhận được thông báo của app. Gửi lúc '.now()->format('H:i d/m/Y').'.',
            'url' => route('notify-settings.edit', [], false),
            'tag' => 'test',
        ], true);

        return response()->json($sent > 0
            ? ['ok' => true, 'message' => "Đã gửi tới {$sent} máy của bạn."]
            : ['ok' => false, 'message' => 'Không gửi được. Tắt rồi bật lại "Thông báo trên máy này" và thử lại.']);
    }

    public function updateTelegram(Request $request): RedirectResponse
    {
        $config = NotifyChannels::config();
        $config['telegram'] = $this->telegramFrom($request, $config, true);
        NotifyChannels::save($config);

        return back()->with('success', 'Đã lưu cài đặt Telegram.');
    }

    public function updateEmail(Request $request): RedirectResponse
    {
        $config = NotifyChannels::config();
        $config['email'] = $this->emailFrom($request, $config, true);
        NotifyChannels::save($config);

        return back()->with('success', 'Đã lưu cài đặt email.');
    }

    public function updateTypes(Request $request, ModuleRegistry $registry): RedirectResponse
    {
        $data = $request->validate([
            'types' => ['present', 'array'],
            'types.*.app' => ['boolean'],
            'types.*.telegram' => ['boolean'],
            'types.*.email' => ['boolean'],
        ]);

        // Chỉ lưu loại có gửi lên; loại không gửi giữ cài cũ (hoặc mặc định của loại)
        $config = NotifyChannels::config();
        $types = $config['types'];
        foreach (array_column($registry->notificationTypes(), 'key') as $key) {
            if (! isset($data['types'][$key])) {
                continue;
            }
            $current = NotifyChannels::route($key, $config);
            foreach (NotifyChannels::CHANNELS as $channel) {
                $types[$key][$channel] = (bool) ($data['types'][$key][$channel] ?? $current[$channel]);
            }
        }
        // Dọn loại không còn module nào khai; loại của tính năng đang tắt vẫn giữ cài cũ
        $config['types'] = array_intersect_key($types, array_flip(array_column($registry->notificationTypes(true), 'key')));
        NotifyChannels::save($config);

        return back()->with('success', 'Đã lưu loại thông báo.');
    }

    /** Giờ gửi tin theo giờ và ngưỡng báo đơn hàng. */
    public function updateOptions(Request $request): RedirectResponse
    {
        $time = ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];
        $data = $request->validate([
            'appointment_digest' => $time,
            'appointment_before' => ['required', 'integer', 'min:0', 'max:720'],
            'package_expiring_time' => $time,
            'package_expiring_days' => ['required', 'integer', 'min:1', 'max:60'],
            'daily_summary' => $time,
            'sale_min_total' => ['required', 'numeric', 'min:0', 'max:100000000000'],
        ], [
            '*.regex' => 'Giờ dạng HH:MM, ví dụ 07:00.',
            'appointment_before.max' => 'Tối đa 720 phút (12 tiếng).',
            'package_expiring_days.min' => 'Ít nhất 1 ngày.',
            'package_expiring_days.max' => 'Tối đa 60 ngày.',
        ]);

        $config = NotifyChannels::config();
        $config['options'] = [
            'appointment_digest' => $data['appointment_digest'],
            'appointment_before' => (int) $data['appointment_before'],
            'package_expiring_time' => $data['package_expiring_time'],
            'package_expiring_days' => (int) $data['package_expiring_days'],
            'daily_summary' => $data['daily_summary'],
            'sale_min_total' => (float) $data['sale_min_total'],
        ];
        NotifyChannels::save($config);

        return back()->with('success', 'Đã lưu giờ gửi.');
    }

    /** Tạo khóa cron mới (đường dẫn cũ hết dùng được). */
    public function resetCronKey(): RedirectResponse
    {
        $config = NotifyChannels::config();
        $config['cron_key'] = Str::random(32);
        NotifyChannels::save($config);

        return back()->with('success', 'Đã đổi đường dẫn cron. Nhớ cập nhật lại ở nơi gọi.');
    }

    /** Đường dẫn cron (không cần đăng nhập, khóa bí mật trong đường dẫn). */
    public function cron(string $key): JsonResponse
    {
        if (! hash_equals(NotifyChannels::cronKey(), $key)) {
            abort(404);
        }

        return response()->json(['ok' => true, 'tasks' => NotifyScheduler::run()]);
    }

    /** Gửi thử bằng thông tin đang nhập trên form (chưa cần lưu). */
    public function test(Request $request, string $channel): JsonResponse
    {
        $config = NotifyChannels::config();
        $config[$channel] = $channel === 'telegram'
            ? $this->telegramFrom($request, $config, false)
            : $this->emailFrom($request, $config, false);

        try {
            NotifyChannels::sendTo($channel, 'Thông báo thử', 'Nếu bạn đọc được tin này thì kênh '.NotifyChannels::LABELS[$channel].' đã chạy. Gửi lúc '.now()->format('H:i d/m/Y').'.', route('notify-settings.edit'), $config);
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()]);
        }

        return response()->json(['ok' => true, 'message' => 'Đã gửi tin thử. Kiểm tra '.($channel === 'telegram' ? 'Telegram' : 'hộp thư').'.']);
    }

    /** Tìm nhóm / chat mà bot vừa nhận tin (người dùng thêm bot vào nhóm rồi nhắn một câu). */
    public function telegramChats(Request $request): JsonResponse
    {
        $request->validate(['token' => ['nullable', 'string', 'regex:'.TelegramBot::TOKEN_PATTERN]], [
            'token.regex' => 'Mã bot không đúng dạng, ví dụ 123456789:AAH...',
        ]);
        $config = NotifyChannels::config();
        $token = trim((string) $request->input('token')) ?: NotifyChannels::decrypt($config['telegram']['token']);
        if (! $token) {
            throw ValidationException::withMessages(['token' => 'Nhập mã bot trước.']);
        }

        try {
            $bot = TelegramBot::me($token);
            $chats = TelegramBot::chats($token);
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()]);
        }

        // Nhớ tên bot để hiện ở trang cài đặt (chỉ khi mã đã lưu là mã này)
        if (NotifyChannels::decrypt($config['telegram']['token']) === $token && $config['telegram']['bot'] !== $bot) {
            $config['telegram']['bot'] = $bot;
            NotifyChannels::save($config);
        }

        return response()->json([
            'ok' => true,
            'bot' => $bot,
            'chats' => $chats,
            'message' => $chats === [] ? 'Chưa thấy nhóm nào. Thêm @'.$bot.' vào nhóm, nhắn một câu trong nhóm rồi bấm Tìm lại.' : null,
        ]);
    }

    public function retry(NotificationDelivery $delivery): RedirectResponse
    {
        if ($delivery->status === NotificationDelivery::SENT) {
            return back()->with('error', 'Tin này đã gửi được rồi.');
        }
        if ($delivery->attempts >= NotifyChannels::MAX_ATTEMPTS) {
            return back()->with('error', 'Đã thử gửi '.NotifyChannels::MAX_ATTEMPTS.' lần, không gửi lại nữa.');
        }

        return NotifyChannels::attempt($delivery)
            ? back()->with('success', 'Đã gửi lại.')
            : back()->with('error', 'Vẫn chưa gửi được: '.$delivery->error);
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private function telegramFrom(Request $request, array $config, bool $saving): array
    {
        $data = $request->validate([
            'enabled' => ['boolean'],
            'token' => ['nullable', 'string', 'regex:'.TelegramBot::TOKEN_PATTERN],
            'chat_id' => [$saving ? 'required_if:enabled,true' : 'required', 'nullable', 'string', 'regex:'.TelegramBot::CHAT_ID_PATTERN],
            'chat_title' => ['nullable', 'string', 'max:100'],
        ], [
            'token.regex' => 'Mã bot không đúng dạng, ví dụ 123456789:AAH...',
            'chat_id.required' => 'Chọn nhóm hoặc nhập mã chat.',
            'chat_id.required_if' => 'Chọn nhóm hoặc nhập mã chat.',
            'chat_id.regex' => 'Mã chat là số (nhóm thường là số âm, ví dụ -1001234567890) hoặc @ten_kenh.',
        ]);

        $old = $config['telegram'];
        $token = trim((string) ($data['token'] ?? ''));
        $hasOld = NotifyChannels::decrypt($old['token']) !== null;
        if ($token === '' && ! $hasOld && (! $saving || ($data['enabled'] ?? false))) {
            throw ValidationException::withMessages(['token' => 'Nhập mã bot (lấy từ @BotFather).']);
        }

        return [
            'enabled' => (bool) ($data['enabled'] ?? false),
            'token' => $token !== '' ? NotifyChannels::encrypt($token) : $old['token'],
            'bot' => $token !== '' ? '' : $old['bot'],
            'chat_id' => trim((string) ($data['chat_id'] ?? '')),
            'chat_title' => trim((string) ($data['chat_title'] ?? '')),
        ];
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private function emailFrom(Request $request, array $config, bool $saving): array
    {
        $need = $saving ? 'required_if:enabled,true' : 'required';
        $data = $request->validate([
            'enabled' => ['boolean'],
            'host' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9.-]+$/'],
            'port' => ['required', 'integer', 'in:25,465,587,2525'],
            'username' => [$need, 'nullable', 'email', 'max:100'],
            'password' => ['nullable', 'string', 'max:100'],
            'from_name' => ['nullable', 'string', 'max:60'],
            'to' => ['nullable', 'string', 'max:500'],
        ], [
            'host.required' => 'Nhập máy chủ gửi thư.',
            'host.regex' => 'Máy chủ không hợp lệ, ví dụ smtp.gmail.com.',
            'port.in' => 'Cổng chỉ nhận 587, 465, 25 hoặc 2525.',
            'username.required' => 'Nhập địa chỉ email gửi.',
            'username.required_if' => 'Nhập địa chỉ email gửi.',
            'username.email' => 'Email không hợp lệ.',
        ]);

        $to = array_values(array_unique(array_filter(array_map('trim', preg_split('/[,;\s]+/', (string) ($data['to'] ?? '')) ?: []))));
        foreach ($to as $address) {
            if (! filter_var($address, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages(['to' => 'Email nhận không hợp lệ: '.$address]);
            }
        }
        if (count($to) > 5) {
            throw ValidationException::withMessages(['to' => 'Tối đa 5 email nhận.']);
        }

        $old = $config['email'];
        $password = (string) ($data['password'] ?? '');
        // Mật khẩu ứng dụng Gmail hiện dạng "abcd efgh ijkl mnop": bỏ khoảng trắng
        if (str_contains(strtolower($data['host']), 'gmail')) {
            $password = str_replace(' ', '', $password);
        }
        $hasOld = NotifyChannels::decrypt($old['password']) !== null;
        if ($password === '' && ! $hasOld && (! $saving || ($data['enabled'] ?? false))) {
            throw ValidationException::withMessages(['password' => 'Nhập mật khẩu (Gmail: Mật khẩu ứng dụng).']);
        }

        return [
            'enabled' => (bool) ($data['enabled'] ?? false),
            'host' => strtolower($data['host']),
            'port' => (int) $data['port'],
            'username' => strtolower(trim((string) ($data['username'] ?? ''))),
            'password' => $password !== '' ? NotifyChannels::encrypt($password) : $old['password'],
            'from_name' => trim((string) ($data['from_name'] ?? '')),
            'to' => $to,
        ];
    }
}
