<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\NotificationDelivery;
use App\Modules\Core\Support\ModuleRegistry;
use App\Modules\Core\Support\NotifyChannels;
use App\Modules\Core\Support\TelegramBot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Cài đặt > Thông báo: kênh Telegram, Email và bảng chọn loại thông báo nào gửi qua kênh nào.
 * Mã bot / mật khẩu không bao giờ trả ra trình duyệt; để trống khi lưu = giữ mã cũ.
 */
class NotifySettingsController extends Controller
{
    public function edit(ModuleRegistry $registry): Response
    {
        $config = NotifyChannels::config();
        $types = array_map(fn (array $t) => $t + ['route' => NotifyChannels::route($t['key'], $config)], $registry->notificationTypes());

        return Inertia::render('NotifySettings/Edit', [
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
            'ready' => ['telegram' => NotifyChannels::ready('telegram', $config), 'email' => NotifyChannels::ready('email', $config)],
            'deliveries' => NotificationDelivery::latest('id')->limit(30)->get()->map(fn (NotificationDelivery $d) => [
                'id' => $d->id,
                'channel' => NotifyChannels::LABELS[$d->channel] ?? $d->channel,
                'title' => $d->title,
                'status' => $d->status,
                'error' => $d->error,
                'attempts' => $d->attempts,
                'can_retry' => $d->status !== NotificationDelivery::SENT && $d->attempts < NotifyChannels::MAX_ATTEMPTS,
                'created_at' => $d->created_at->format('d/m H:i'),
            ]),
        ]);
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

        $known = array_column($registry->notificationTypes(), 'key');
        $types = [];
        foreach ($known as $key) {
            $row = $data['types'][$key] ?? [];
            foreach (NotifyChannels::CHANNELS as $channel) {
                $types[$key][$channel] = (bool) ($row[$channel] ?? NotifyChannels::DEFAULT_ROUTE[$channel]);
            }
        }

        $config = NotifyChannels::config();
        $config['types'] = $types;
        NotifyChannels::save($config);

        return back()->with('success', 'Đã lưu loại thông báo.');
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
