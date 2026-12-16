<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Models\AppNotification;
use App\Modules\Core\Models\PushSubscription;
use Illuminate\Support\Str;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Gửi thông báo cho nhân viên: lưu vào chuông trên thanh trên và đẩy tới các máy đã bật thông báo;
 * đồng thời gửi Telegram / email cho cửa hàng nếu loại thông báo này được chọn ở Cài đặt > Thông báo.
 * Phần gửi đi chạy sau khi đã trả trang cho người bấm (không làm chậm thao tác).
 * `$type` nên khai báo ở module.php (khóa `notifications`) để hiện trong bảng chọn kênh.
 */
final class Notifier
{
    /**
     * @param  array<int|null>  $userIds
     * @param  array<string, mixed>  $data
     */
    public static function send(array $userIds, string $type, string $title, ?string $body = null, ?string $url = null, array $data = []): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds))));

        $now = now();
        $title = Str::limit($title, 150, '');
        $body = $body !== null ? Str::limit($body, 300, '') : null;
        $url = $url !== null ? Str::limit($url, 300, '') : null;

        // Kênh ngoài app (Telegram, email): gửi một lần cho cả cửa hàng, theo Cài đặt > Thông báo
        try {
            $external = NotifyChannels::queue($type, $title, $body, $url);
            if ($external !== []) {
                defer(fn () => NotifyChannels::deliver($external));
                if (random_int(1, 50) === 1) {
                    NotifyChannels::prune();
                }
            }
        } catch (Throwable $e) {
            report($e);
        }

        if ($ids === [] || ! NotifyChannels::route($type)['app']) {
            return;
        }

        AppNotification::insert(array_map(fn (int $id) => [
            'user_id' => $id,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'url' => $url,
            'data' => $data ? json_encode($data, JSON_UNESCAPED_UNICODE) : null,
            'read_at' => null,
            'created_at' => $now,
        ], $ids));

        if (random_int(1, 50) === 1) {
            self::prune();
        }

        defer(fn () => self::push($ids, ['title' => $title, 'body' => $body, 'url' => $url, 'tag' => $type.'-'.$now->timestamp]));
    }

    /**
     * Đẩy tới mọi máy đã bật thông báo của những người này. Máy đã hủy đăng ký thì xóa.
     *
     * @param  array<int>  $userIds
     * @param  array<string, mixed>  $payload
     */
    public static function push(array $userIds, array $payload): void
    {
        try {
            foreach (PushSubscription::whereIn('user_id', $userIds)->get() as $sub) {
                $result = WebPush::send($sub->endpoint, $sub->p256dh, $sub->auth, $payload);
                if ($result === 'gone') {
                    $sub->delete();
                } elseif ($result === 'ok') {
                    $sub->forceFill(['last_used_at' => now()])->saveQuietly();
                }
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Xóa thông báo cũ hơn 60 ngày. */
    public static function prune(): void
    {
        AppNotification::where('created_at', '<', now()->subDays(60))->delete();
    }
}
