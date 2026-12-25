<?php

namespace App\Modules\Core\Support;

use App\Models\User;
use App\Modules\Core\Contracts\CleansUploads;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Các kho ảnh riêng tư lớn dần theo thời gian (vd ảnh công việc): xem đang chiếm bao nhiêu, quản trị viên tự dọn ảnh cũ
 * (quyết định #150, app không tự xóa), và mặc định không đưa vào bản sao lưu (#151).
 *
 * Module khai ở khóa `uploads` trong module.php:
 *   'uploads' => ['tasks' => [
 *       'label' => 'Ảnh công việc',
 *       'folder' => 'tasks',              // thư mục trong private-uploads
 *       'feature' => 'tasks',             // tắt tính năng này và không có ảnh thì ẩn
 *       'scope' => 'của việc xong hoặc hủy', // ghép thành "120 ảnh của việc xong hoặc hủy trước ngày 25/09/2026"
 *       'keeps' => 'Việc, ghi chú và nhật ký vẫn còn.',
 *       'help' => 'Chú thích sau dấu ?',
 *       'handler' => TaskPhotos::class,   // Contracts\CleansUploads
 *   ]]
 * Khóa phải trùng khóa mục `wipe` xóa các ảnh này: bản sao lưu tự tạo trước khi xóa mục đó luôn kèm ảnh.
 * Thư mục private-uploads không khai ở đây thì luôn có trong bản sao lưu.
 */
class UploadStores
{
    /** Mốc chọn sẵn: ảnh cũ hơn bấy nhiêu tháng. */
    public const MONTHS = [3, 6, 12];

    /** File thừa mới hơn bấy nhiêu giờ thì chưa đụng tới: có thể là ảnh đang lưu dở. */
    public const ORPHAN_HOURS = 24;

    public function __construct(private readonly ModuleRegistry $registry, private readonly DataWiper $wiper) {}

    /** @return array<string, array{label: string, folder: string, feature: ?string, scope: string, keeps: string, help: ?string, handler: class-string<CleansUploads>}> */
    public function all(): array
    {
        $out = [];
        foreach ($this->registry->modules() as $module) {
            foreach ($module['uploads'] ?? [] as $key => $def) {
                $out[$key] = $def + ['feature' => null, 'help' => null];
            }
        }

        return $out;
    }

    /**
     * Dữ liệu cho giao diện. `days` là số ảnh xóa được gộp theo ngày, nên đổi mốc thì trình duyệt tự cộng, không phải hỏi lại máy chủ.
     *
     * @return list<array{key: string, label: string, scope: string, keeps: string, help: ?string, count: int, bytes: int, orphans: array{count: int, bytes: int}, days: list<array{date: string, count: int, bytes: int}>, cutoffs: list<array{months: int, date: string}>, today: string}>
     */
    public function overview(): array
    {
        $out = [];
        foreach ($this->all() as $key => $def) {
            $files = PrivateUpload::files($def['folder']);
            if ($files === [] && $def['feature'] && ! Features::on($def['feature'])) {
                continue;
            }
            $handler = $this->handler($def);

            $days = [];
            foreach (array_intersect_key($handler->removable(), $files) as $path => $date) {
                $days[$date] ??= ['date' => $date, 'count' => 0, 'bytes' => 0];
                $days[$date]['count']++;
                $days[$date]['bytes'] += $files[$path]['size'];
            }
            ksort($days);
            $orphans = $this->orphans($files, $handler);

            $out[] = [
                'key' => $key,
                'label' => $def['label'],
                'scope' => $def['scope'],
                'keeps' => $def['keeps'],
                'help' => $def['help'],
                'count' => count($files),
                'bytes' => self::bytes($files),
                'orphans' => ['count' => count($orphans), 'bytes' => self::bytes($orphans)],
                'days' => array_values($days),
                'cutoffs' => array_map(fn (int $m) => ['months' => $m, 'date' => now()->subMonthsNoOverflow($m)->toDateString()], self::MONTHS),
                'today' => now()->toDateString(),
            ];
        }

        return $out;
    }

    /**
     * Xóa ảnh cũ hơn ngày `$before` và file thừa. Cơ sở dữ liệu xong trước rồi mới xóa file: lỗi giữa chừng thì chỉ còn
     * file thừa, lần dọn sau xóa tiếp. `left` = số file máy chủ chưa cho xóa.
     *
     * @return array{count: int, bytes: int, left: int}
     */
    public function clean(string $key, string $before, User $user): array
    {
        $def = $this->all()[$key];
        $handler = $this->handler($def);

        $files = PrivateUpload::files($def['folder']); // trước khi đọc CSDL: ảnh vừa lưu xong không bị coi là file thừa
        $removed = DB::transaction(fn () => $handler->remove($before, $user));
        $targets = array_intersect_key($files, array_flip($removed)) + $this->orphans($files, $handler);

        PrivateUpload::delete(array_keys($targets));
        $gone = array_filter($targets, fn (string $path) => PrivateUpload::path($path) === null, ARRAY_FILTER_USE_KEY);
        $done = ['count' => count($gone), 'bytes' => self::bytes($gone), 'left' => count($targets) - count($gone)];
        if ($removed !== [] || $gone !== []) {
            $this->wiper->note('Xóa '.Str::lcfirst($def['label']).' trước ngày '.date('d/m/Y', (int) strtotime($before)).": {$done['count']} ảnh, ".self::sizeText($done['bytes']), $user);
        }

        return $done;
    }

    /**
     * Kho ảnh phải có trong bản sao lưu tự tạo trước khi xóa các mục này (đường lùi duy nhất của ảnh sắp mất).
     *
     * @param  list<string>  $sets  mọi mục sẽ xóa, kể cả mục xóa kèm (`DataWiper::expand`)
     * @return list<string>
     */
    public function lostWith(array $sets): array
    {
        $known = $this->wiper->sets();

        // Kho khai khóa lạ (không trùng mục xóa nào) thì không biết có mất hay không: cứ kèm cho chắc
        return array_values(array_filter(array_keys($this->all()), fn (string $key) => in_array($key, $sets, true) || ! isset($known[$key])));
    }

    /** "24,3 MB", "820 KB" (giống utils/fileSize.js). */
    public static function sizeText(int $bytes): string
    {
        $mb = $bytes / 1024 / 1024;

        return $mb >= 1 ? number_format($mb, 1, ',', '.').' MB' : ($bytes > 0 ? max(1, (int) round($bytes / 1024)) : 0).' KB';
    }

    /**
     * @param  array<string, array{size: int, mtime: int}>  $files
     * @return array<string, array{size: int, mtime: int}>
     */
    private function orphans(array $files, CleansUploads $handler): array
    {
        $limit = now()->subHours(self::ORPHAN_HOURS)->getTimestamp();

        return array_filter(array_diff_key($files, array_flip($handler->paths())), fn (array $f) => $f['mtime'] < $limit);
    }

    /** @param array<string, array{size: int, mtime: int}> $files */
    private static function bytes(array $files): int
    {
        return array_sum(array_column($files, 'size'));
    }

    private function handler(array $def): CleansUploads
    {
        return app($def['handler']);
    }
}
