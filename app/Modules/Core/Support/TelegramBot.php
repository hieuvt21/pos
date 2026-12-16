<?php

namespace App\Modules\Core\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Gọi Telegram Bot API (chỉ là POST https, không cần thư viện, không cần webhook).
 * Lỗi ném RuntimeException với câu tiếng Việt dễ hiểu.
 */
final class TelegramBot
{
    private const API = 'https://api.telegram.org/bot';

    /** Mã chat hợp lệ: số (nhóm là số âm) hoặc @tên_kênh. */
    public const CHAT_ID_PATTERN = '/^(-?\d{1,20}|@[A-Za-z0-9_]{5,32})$/';

    /** Loại tin lấy qua getUpdates (dùng chung mọi lần gọi). */
    private const UPDATES = ['message', 'my_chat_member', 'channel_post'];

    /** Mã bot dạng 123456:ABC... */
    public const TOKEN_PATTERN = '/^\d{5,15}:[A-Za-z0-9_-]{30,60}$/';

    /**
     * Gửi tin (HTML). Nhóm thường đã nâng lên siêu nhóm thì Telegram báo mã mới: gửi lại vào mã mới và trả về mã đó
     * để lưu lại; còn lại trả null.
     */
    public static function send(string $token, string $chatId, string $html): ?string
    {
        $params = ['chat_id' => $chatId, 'text' => $html, 'parse_mode' => 'HTML', 'link_preview_options' => ['is_disabled' => true]];
        $res = self::call($token, 'sendMessage', $params);
        $newId = $res->json('parameters.migrate_to_chat_id');
        if ($newId) {
            self::check(self::call($token, 'sendMessage', ['chat_id' => (string) $newId] + $params));

            return (string) $newId;
        }
        self::check($res);

        return null;
    }

    /** Tên bot (để hiện "Đã kết nối @ten_bot"). */
    public static function me(string $token): string
    {
        return (string) self::check(self::call($token, 'getMe'))->json('result.username');
    }

    /**
     * Các nhóm / chat bot vừa thấy (người dùng thêm bot vào nhóm rồi nhắn một câu, hoặc nhắn riêng cho bot).
     *
     * @return list<array{id: string, title: string, type: string}>
     */
    public static function chats(string $token): array
    {
        // offset -100: lấy 100 tin gần nhất (tin cũ không bị "xác nhận" nên không mất)
        $res = self::check(self::call($token, 'getUpdates', ['offset' => -100, 'limit' => 100, 'allowed_updates' => self::UPDATES]));

        $chats = [];
        foreach ($res->json('result') ?? [] as $update) {
            $chat = $update['message']['chat'] ?? $update['my_chat_member']['chat'] ?? $update['channel_post']['chat'] ?? null;
            if (! is_array($chat) || ! isset($chat['id'])) {
                continue;
            }
            $title = $chat['title'] ?? trim(($chat['first_name'] ?? '').' '.($chat['last_name'] ?? ''));
            unset($chats[(string) $chat['id']]); // chat nhắn gần nhất đứng đầu sau khi đảo
            $chats[(string) $chat['id']] = [
                'id' => (string) $chat['id'],
                'title' => $title !== '' ? $title : (string) $chat['id'],
                'type' => match ($chat['type'] ?? '') {
                    'private' => 'Chat riêng',
                    'channel' => 'Kênh',
                    default => 'Nhóm',
                },
            ];
        }

        return array_values(array_reverse($chats));
    }

    /**
     * Tìm mã chat riêng của người vừa bấm Start với mã kết nối `$code` (link t.me/bot?start=<mã>).
     */
    public static function findStart(string $token, string $code): ?string
    {
        // allowed_updates giữ giống chats(): Telegram nhớ danh sách này cho các lần gọi sau
        $res = self::check(self::call($token, 'getUpdates', ['offset' => -100, 'limit' => 100, 'allowed_updates' => self::UPDATES]));
        foreach (array_reverse($res->json('result') ?? []) as $update) {
            $msg = $update['message'] ?? null;
            if (($msg['chat']['type'] ?? '') === 'private' && trim((string) ($msg['text'] ?? '')) === '/start '.$code) {
                return (string) $msg['chat']['id'];
            }
        }

        return null;
    }

    /** @param  array<string, mixed>  $params */
    private static function call(string $token, string $method, array $params = []): Response
    {
        try {
            return Http::timeout(8)->connectTimeout(5)->asJson()->post(self::API.$token.'/'.$method, $params);
        } catch (ConnectionException) {
            throw new RuntimeException('Không kết nối được tới Telegram. Kiểm tra mạng của máy chủ.');
        }
    }

    private static function check(Response $res): Response
    {
        if ($res->successful() && $res->json('ok') === true) {
            return $res;
        }

        $desc = (string) $res->json('description', 'HTTP '.$res->status());
        $message = match (true) {
            $res->status() === 401, $res->status() === 404 => 'Mã bot (token) không đúng.',
            str_contains($desc, 'chat not found') => 'Không tìm thấy nhóm/chat. Kiểm tra mã chat và chắc chắn bot đã ở trong nhóm.',
            str_contains($desc, 'kicked'), str_contains($desc, 'not a member') => 'Bot đã bị xóa khỏi nhóm. Thêm lại bot vào nhóm.',
            str_contains($desc, 'blocked by the user') => 'Người nhận đã chặn bot.',
            str_contains($desc, 'webhook') => 'Bot đang dùng webhook ở nơi khác, không lấy được danh sách nhóm. Nhập mã chat bằng tay.',
            $res->status() === 429 => 'Telegram đang giới hạn số tin, thử lại sau ít phút.',
            default => 'Telegram báo lỗi: '.$desc,
        };

        throw new RuntimeException($message);
    }
}
