<?php

namespace App\Modules\Core\Support;

use App\Models\User;
use App\Modules\Core\Models\AppNotification;
use App\Modules\Core\Models\PushSubscription;
use Illuminate\Support\Collection;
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
    /** Tắt mọi thông báo (lệnh tạo dữ liệu mẫu, nhập hàng loạt). */
    public static bool $muted = false;

    /**
     * Gửi theo loại đã khai ở module.php: người nhận trong app = người có quyền `can` của loại đó (luôn gồm quản trị viên)
     * + `$extra`, trừ `$except` (thường là người vừa thao tác).
     *
     * @param  array<string, mixed>  $data
     * @param  array<int|null>  $extra
     */
    public static function event(string $type, string $title, ?string $body = null, ?string $url = null, array $data = [], array $extra = [], ?int $except = null): void
    {
        if (self::$muted) {
            return;
        }
        try {
            $can = app(ModuleRegistry::class)->notificationType($type)['can'] ?? null;
            $ids = array_merge($can ? StaffDirectory::idsCan($can) : [], array_map('intval', array_filter($extra)));
            if ($except) {
                $ids = array_diff($ids, [$except]);
            }
            self::send($ids, $type, $title, $body, $url, $data);
        } catch (Throwable $e) {
            report($e); // thông báo lỗi không được làm hỏng thao tác chính
        }
    }

    /**
     * @param  array<int|null>  $userIds
     * @param  array<string, mixed>  $data
     */
    public static function send(array $userIds, string $type, string $title, ?string $body = null, ?string $url = null, array $data = []): void
    {
        // Loại thuộc tính năng đang tắt (Loại cửa hàng) thì không gửi đi đâu cả
        if (self::$muted || Features::blocks(app(ModuleRegistry::class)->notificationType($type)['can'] ?? null)) {
            return;
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds))));

        $now = now();
        $title = Str::limit($title, 150, '');
        $body = $body !== null ? Str::limit($body, 300, '') : null;
        $url = $url !== null ? Str::limit($url, 300, '') : null;
        $toStaff = NotifyChannels::route($type)['app'];

        // Kênh ngoài app: nhóm / email chung của cửa hàng + Telegram / email riêng của người nhận đã bật
        try {
            $external = NotifyChannels::queue($type, $title, $body, $url, $toStaff ? $ids : []);
            if ($external !== []) {
                defer(fn () => NotifyChannels::deliver($external));
                if (random_int(1, 50) === 1) {
                    NotifyChannels::prune();
                }
            }
        } catch (Throwable $e) {
            report($e);
        }

        if ($ids === [] || ! $toStaff) {
            return;
        }

        // Ai tự tắt App cho loại này ở Hồ sơ > Thông báo thì không ghi chuông
        $ids = User::whereIn('id', $ids)->get(['id', 'notify_prefs'])
            ->filter(fn (User $u) => NotifyChannels::userRoute($u->notify_prefs, $type)['app'])
            ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        if ($ids === []) {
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

        defer(fn () => self::push($ids, ['title' => $title, 'body' => $body, 'url' => $url, 'tag' => $type.'-'.$now->timestamp], type: $type));
    }

    /**
     * Đẩy tới mọi máy đã bật thông báo của những người này, kèm biểu tượng của app đã cài trên từng máy.
     * Máy đã hủy đăng ký thì xóa. Cửa hàng tắt thông báo qua app thì không đẩy (trừ `$force`: nút Gửi thử).
     *
     * @param  array<int>  $userIds
     * @param  array<string, mixed>  $payload
     * @param  ?string  $type  loại thông báo: máy cài nhiều app thì chỉ báo ở app hợp với loại đó (null = mọi app)
     * @return int số máy đã gửi được
     */
    public static function push(array $userIds, array $payload, bool $force = false, ?string $type = null): int
    {
        $sent = 0;
        try {
            if (! $force && ! NotifyChannels::pushEnabled()) {
                return 0;
            }
            $icons = [];
            foreach (self::onePerDevice(PushSubscription::whereIn('user_id', $userIds)->get(), $type) as $sub) {
                $app = $sub->app ?? 'main';
                $icons[$app] ??= app(InstallableApps::class)->notifyIcons($app);
                $result = WebPush::send($sub->endpoint, $sub->p256dh, $sub->auth, $payload + $icons[$app]);
                if ($result === 'gone') {
                    $sub->delete();
                } elseif ($result === 'ok') {
                    $sent++;
                    $sub->forceFill(['last_used_at' => now()])->saveQuietly();
                }
            }
        } catch (Throwable $e) {
            report($e);
        }

        return $sent;
    }

    /**
     * Máy cài cả app chính và app riêng có 2 đăng ký: loại của app riêng (vd chấm công) báo ở app riêng, còn lại ở app chính.
     *
     * @param  Collection<int, PushSubscription>  $subs
     * @return Collection<int, PushSubscription>
     */
    private static function onePerDevice(Collection $subs, ?string $type): Collection
    {
        if ($type === null) {
            return $subs;
        }
        $apps = app(InstallableApps::class);

        return $subs->groupBy(fn (PushSubscription $s) => $s->device ? $s->user_id.'|'.$s->device : 'sub-'.$s->id)
            ->flatMap(function (Collection $group) use ($apps, $type) {
                if ($group->count() < 2) {
                    return $group;
                }
                $own = $group->filter(fn (PushSubscription $s) => Str::is($apps->notifyTypes($s->app) ?? [], $type));
                $main = $group->filter(fn (PushSubscription $s) => $apps->notifyTypes($s->app) === null);

                return $own->isNotEmpty() ? $own : ($main->isNotEmpty() ? $main : $group);
            })->values();
    }

    /** Xóa thông báo cũ hơn 60 ngày. */
    public static function prune(): void
    {
        AppNotification::where('created_at', '<', now()->subDays(60))->delete();
    }
}
