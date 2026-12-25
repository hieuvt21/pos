<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Exceptions\DataException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * Sao lưu: một file zip gồm `database.sql` (mọi bảng của app) + `uploads/` (ảnh tải lên) + `private-uploads/`
 * (ảnh chỉ xem được khi có quyền, xem `PrivateUpload`), viết bằng PHP vì cPanel không có SSH / mysqldump.
 * Kho ảnh khai ở `UploadStores` (vd ảnh công việc) chỉ kèm khi người gọi yêu cầu: giữ KEEP bản thì ảnh bị nhân lên bấy nhiêu lần (quyết định #151).
 * Lưu ở storage/app/private/backups (không mở được từ trình duyệt),
 * giữ KEEP bản gần nhất. Khôi phục bằng tay: nhập database.sql trong phpMyAdmin, chép uploads vào public,
 * private-uploads vào storage/app/private.
 */
final class Backup
{
    public const KEEP = 5;

    public const MANUAL = 'thu-cong';

    public const BEFORE_WIPE = 'truoc-khi-xoa';

    /** Tên file hợp lệ (dùng cả ở route: không cho đọc file khác). */
    public const PATTERN = 'pos-\d{8}-\d{6}-(?:thu-cong|truoc-khi-xoa)\.zip';

    /** Dung lượng mỗi phần khi gửi lên Drive (byte, đã nén). */
    public const PART_BYTES = 10 * 1024 * 1024;

    private const DIR = 'backups';

    private const ROWS_PER_INSERT = 200;

    /**
     * Tạo bản sao lưu, trả về tên file. Lỗi ở bất kỳ bước nào thì ném DataException và không để lại file dở.
     *
     * @param  list<string>  $stores  khóa các kho ảnh (`UploadStores`) cần kèm; mặc định không kèm kho nào
     */
    public static function create(string $kind = self::MANUAL, array $stores = []): string
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(600);
        }
        ignore_user_abort(true);

        $disk = Storage::disk('local');
        $disk->makeDirectory(self::DIR);

        $at = now();
        while ($disk->exists(self::DIR.'/'.($name = 'pos-'.$at->format('Ymd-His').'-'.$kind.'.zip'))) {
            $at = $at->addSecond();
        }
        $path = $disk->path(self::DIR.'/'.$name);
        $sql = $path.'.sql.tmp';
        $tmp = $path.'.tmp';

        try {
            self::dump($sql);

            $zip = new ZipArchive;
            if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new DataException('Không tạo được file sao lưu.');
            }
            $zip->addFile($sql, 'database.sql');
            [$images, $notes] = self::select($stores);
            $zip->addFromString('HUONG-DAN.txt', self::guide($notes));
            foreach ($images as $relative) {
                $zip->addFile(PrivateUpload::path($relative) ?? public_path($relative), $relative);
                $zip->setCompressionName($relative, ZipArchive::CM_STORE); // ảnh đã nén sẵn
            }
            if (! $zip->close()) {
                throw new DataException('Không ghi được file sao lưu (có thể hết dung lượng).');
            }
            self::verify($tmp, (int) filesize($sql));
            if (! rename($tmp, $path)) {
                throw new DataException('Không lưu được file sao lưu.');
            }
        } finally {
            File::delete([$sql, $tmp]);
        }

        foreach (array_slice(self::all(), self::KEEP) as $old) {
            self::delete($old['name']);
        }

        return $name;
    }

    /** Các bản đang có, mới nhất trước. @return list<array{name: string, kind: string, size: int, created_at: string}> */
    public static function all(): array
    {
        $disk = Storage::disk('local');
        $out = [];
        foreach ($disk->files(self::DIR) as $file) {
            $name = basename($file);
            if (preg_match('/^pos-(\d{8}-\d{6})-([a-z-]+)\.zip$/', $name, $m) && self::valid($name)) {
                $out[] = [
                    'name' => $name,
                    'kind' => $m[2],
                    'size' => $disk->size($file),
                    'created_at' => Carbon::createFromFormat('Ymd-His', $m[1])->toIso8601String(),
                ];
            }
        }
        usort($out, fn (array $a, array $b) => strcmp($b['created_at'], $a['created_at']));

        return $out;
    }

    public static function valid(string $name): bool
    {
        return preg_match('/^'.self::PATTERN.'$/D', $name) === 1;
    }

    /** Đường dẫn file, null nếu tên sai hoặc không còn. */
    public static function path(string $name): ?string
    {
        $disk = Storage::disk('local');

        return self::valid($name) && $disk->exists(self::DIR.'/'.$name) ? $disk->path(self::DIR.'/'.$name) : null;
    }

    public static function delete(string $name): void
    {
        if (self::valid($name)) {
            Storage::disk('local')->delete(self::DIR.'/'.$name);
        }
    }

    /**
     * Chia file thành các phần để gửi lên Drive: phần đầu là dữ liệu, các phần sau là ảnh.
     * Mỗi phần là một file zip mở được riêng, không phải ghép. File nhỏ thì chỉ một phần.
     *
     * @return list<list<string>> tên các mục trong zip của từng phần
     */
    public static function parts(string $path): array
    {
        $zip = self::open($path);
        $whole = filesize($path) <= self::PART_BYTES;
        $parts = [[]];
        $size = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $last = count($parts) - 1;
            $first = $parts[$last][0] ?? null;
            $firstImage = self::isImage($stat['name']) && $first !== null && ! self::isImage($first);
            if (! $whole && $parts[$last] !== [] && ($firstImage || $size + $stat['comp_size'] > self::PART_BYTES)) {
                $parts[++$last] = [];
                $size = 0;
            }
            $parts[$last][] = $stat['name'];
            $size += $stat['comp_size'];
        }
        $zip->close();

        return $parts;
    }

    /** Tách một phần ra file tạm (người gọi tự xóa). @param list<string> $entries */
    public static function extractPart(string $path, array $entries): string
    {
        // Chép cả file rồi bỏ các mục thừa: không phải giải nén vào bộ nhớ
        $tmp = $path.'.'.bin2hex(random_bytes(4)).'.part.tmp';
        $zip = new ZipArchive;
        if (! copy($path, $tmp) || $zip->open($tmp) !== true) {
            File::delete($tmp);
            throw new DataException('Không tạo được file tạm (có thể hết dung lượng).');
        }
        $keep = array_flip($entries);
        for ($i = $zip->numFiles - 1; $i >= 0; $i--) {
            if (! isset($keep[$zip->getNameIndex($i)])) {
                $zip->deleteIndex($i);
            }
        }
        if (! $zip->close()) {
            File::delete($tmp);
            throw new DataException('Không ghi được file tạm (có thể hết dung lượng).');
        }

        return $tmp;
    }

    /** Kho ảnh có trong một bản sao lưu (nhãn, vd "Ảnh công việc"). Bản hỏng thì coi như không có. @return list<string> */
    public static function stores(string $name): array
    {
        $path = self::path($name);
        $zip = new ZipArchive;
        if ($path === null || $zip->open($path, ZipArchive::RDONLY) !== true) {
            return [];
        }
        $left = app(UploadStores::class)->all();
        $found = [];
        for ($i = $zip->numFiles - 1; $i >= 0 && $left !== []; $i--) { // ảnh riêng tư nằm cuối file
            foreach ($left as $key => $def) {
                if (str_starts_with((string) $zip->getNameIndex($i), self::prefix($def))) {
                    $found[] = $def['label'];
                    unset($left[$key]);
                }
            }
        }
        $zip->close();

        return $found;
    }

    /**
     * Ảnh đưa vào bản sao lưu và dòng ghi chú cho file hướng dẫn: kho nào có kèm, kho nào không.
     *
     * @param  list<string>  $stores
     * @return array{list<string>, list<string>}
     */
    private static function select(array $stores): array
    {
        $images = self::uploads();
        $notes = [];
        foreach (app(UploadStores::class)->all() as $key => $def) {
            $mine = array_filter($images, fn (string $path) => str_starts_with($path, self::prefix($def)));
            $count = count($mine);
            if ($count === 0) {
                $notes[] = "{$def['label']}: lúc sao lưu chưa có ảnh nào.";
            } elseif (in_array($key, $stores, true)) {
                $notes[] = "{$def['label']}: CÓ kèm ({$count} ảnh), trong thư mục ".rtrim(self::prefix($def), '/').'.';
            } else {
                $notes[] = "{$def['label']}: KHÔNG kèm ({$count} ảnh vẫn nằm trên máy chủ lúc sao lưu). Khôi phục sang máy chủ khác thì sẽ thiếu các ảnh này.";
                $images = array_diff($images, $mine);
            }
        }

        return [array_values($images), $notes];
    }

    /** @param array{folder: string} $def */
    private static function prefix(array $def): string
    {
        return PrivateUpload::ROOT.'/'.$def['folder'].'/';
    }

    /** Mọi ảnh đã tải lên, dạng 'uploads/products/x.jpg' hoặc 'private-uploads/tasks/x.jpg'. @return list<string> */
    public static function uploads(): array
    {
        return [...self::publicUploads(), ...PrivateUpload::all()];
    }

    private static function isImage(string $entry): bool
    {
        return str_starts_with($entry, 'uploads/') || str_starts_with($entry, PrivateUpload::ROOT.'/');
    }

    /** @return list<string> */
    private static function publicUploads(): array
    {
        $root = public_path('uploads');
        if (! is_dir($root)) {
            return [];
        }
        $out = [];
        foreach (File::allFiles($root) as $file) { // bỏ qua file ẩn (.gitignore, .htaccess)
            $out[] = 'uploads/'.str_replace('\\', '/', $file->getRelativePathname());
        }
        sort($out);

        return $out;
    }

    private static function open(string $path): ZipArchive
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new DataException('Không mở được file sao lưu.');
        }

        return $zip;
    }

    /** Mở lại file vừa ghi: phải đọc được và database.sql còn nguyên kích thước. */
    private static function verify(string $path, int $sqlSize): void
    {
        $zip = self::open($path);
        $stat = $zip->statName('database.sql');
        $zip->close();
        if ($sqlSize === 0 || ! $stat || $stat['size'] !== $sqlSize) {
            throw new DataException('File sao lưu bị lỗi khi ghi.');
        }
    }

    /** Ghi toàn bộ cấu trúc + dữ liệu thành file .sql nhập được bằng phpMyAdmin. */
    private static function dump(string $file): void
    {
        $out = fopen($file, 'wb');
        if (! $out) {
            throw new DataException('Không ghi được file sao lưu.');
        }
        $write = function (string $text) use ($out) {
            if (fwrite($out, $text) !== strlen($text)) {
                throw new DataException('Không ghi được file sao lưu (có thể hết dung lượng).');
            }
        };

        $mysql = in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);

        try {
            $write('-- Sao lưu POS '.now()->format('d/m/Y H:i:s')."\n");
            $write($mysql
                ? "SET NAMES utf8mb4;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\nSET FOREIGN_KEY_CHECKS=0;\n\n"
                : "PRAGMA foreign_keys=OFF;\n\n");

            // Trong transaction: mọi bảng đọc ở cùng một thời điểm (MySQL REPEATABLE READ)
            DB::transaction(function () use ($write, $mysql) {
                // Bảng cha trước; kèm bảng migrations để bản cũ nhập vào app mới vẫn migrate tiếp được
                foreach (['migrations', ...array_reverse(AppTables::all())] as $table) {
                    self::dumpTable($table, $mysql, $write);
                }
            });

            $write($mysql ? "SET FOREIGN_KEY_CHECKS=1;\n" : "PRAGMA foreign_keys=ON;\n");
        } finally {
            fclose($out);
        }
    }

    private static function dumpTable(string $table, bool $mysql, callable $write): void
    {
        $q = fn (string $name) => $mysql ? "`{$name}`" : "\"{$name}\"";

        $create = $mysql
            ? ((array) DB::selectOne("SHOW CREATE TABLE `{$table}`"))['Create Table']
            : DB::table('sqlite_master')->where('type', 'table')->where('name', $table)->value('sql');
        $write("DROP TABLE IF EXISTS {$q($table)};\n{$create};\n");

        if (in_array($table, AppTables::RUNTIME, true)) {
            $write("\n");

            return;
        }

        $pdo = DB::connection()->getPdo();
        $value = fn (mixed $v) => match (true) {
            $v === null => 'NULL',
            is_bool($v) => $v ? '1' : '0',
            is_int($v) => (string) $v,
            is_float($v) => var_export($v, true),
            default => $pdo->quote((string) $v),
        };

        foreach (DB::table($table)->cursor()->chunk(self::ROWS_PER_INSERT) as $rows) {
            $columns = array_keys((array) $rows->first());
            $values = $rows->map(fn (object $row) => '('.implode(', ', array_map($value, (array) $row)).')');
            $write("INSERT INTO {$q($table)} (".implode(', ', array_map($q, $columns)).") VALUES\n".$values->implode(",\n").";\n");
        }
        $write("\n");
    }

    /** @param list<string> $notes các kho ảnh có kèm hay không */
    private static function guide(array $notes): string
    {
        return implode("\r\n", [
            'BẢN SAO LƯU NÀY GỒM',
            '',
            '- Toàn bộ dữ liệu (database.sql) và ảnh sản phẩm, dịch vụ, logo, ảnh đại diện (thư mục uploads).',
            ...array_map(fn (string $note) => '- '.$note, $notes),
            '',
            'CÁCH KHÔI PHỤC',
            '',
            '1. Giải nén file này.',
            '2. Vào cPanel > phpMyAdmin, chọn cơ sở dữ liệu của app, bấm Nhập (Import), chọn database.sql.',
            '   Dữ liệu hiện có trong app sẽ bị thay bằng dữ liệu của bản sao lưu.',
            '3. Chép thư mục uploads vào thư mục public của app (ghi đè).',
            '   Có thư mục private-uploads thì chép vào storage/app/private của app.',
            '4. Xóa các file trong storage/framework/cache/data để app đọc lại cài đặt.',
            '5. Đăng nhập bằng tài khoản và mật khẩu lúc sao lưu.',
            '',
            'Nếu app có bản cập nhật sau ngày sao lưu: cập nhật app lại một lần nữa (deploy) sau khi nhập.',
            'Giữ file này riêng tư: có thông tin khách hàng và tài khoản.',
            '',
        ]);
    }
}
