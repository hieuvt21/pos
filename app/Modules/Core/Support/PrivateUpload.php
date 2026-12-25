<?php

namespace App\Modules\Core\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Ảnh tải lên KHÔNG được mở bằng đường dẫn trực tiếp (vd ảnh chụp ở nhà khách): lưu ở storage/app/private/private-uploads/<thư mục>,
 * module tự làm route xem ảnh có kiểm quyền. Bản sao lưu và "Xóa dữ liệu" đều tính cả các ảnh này.
 * Đường dẫn lưu trong cơ sở dữ liệu có dạng 'private-uploads/tasks/xxx.jpg'.
 * Ảnh ai xem cũng được (sản phẩm, dịch vụ, ảnh đại diện) thì dùng public/uploads như cũ (`UploadedImage`).
 */
final class PrivateUpload
{
    public const ROOT = 'private-uploads';

    private const PATTERN = '#^private-uploads/(?:[a-z0-9_-]+/)+[a-z0-9_-][a-z0-9._-]*$#iD';

    /** Lưu file, trả về đường dẫn để ghi vào cơ sở dữ liệu. */
    public static function store(UploadedFile $file, string $folder): string
    {
        $name = Str::uuid().'.'.$file->extension();
        $file->move(Storage::disk('local')->path(self::ROOT.'/'.$folder), $name);

        return self::ROOT.'/'.$folder.'/'.$name;
    }

    /** Đường dẫn thật trên máy chủ, null nếu đường dẫn lạ hoặc file không còn. */
    public static function path(?string $relative): ?string
    {
        if (! $relative || ! preg_match(self::PATTERN, $relative)) {
            return null;
        }
        $path = Storage::disk('local')->path($relative);

        return is_file($path) ? $path : null;
    }

    /** @param iterable<?string> $relatives */
    public static function delete(iterable $relatives): void
    {
        foreach ($relatives as $relative) {
            if ($path = self::path($relative)) {
                @unlink($path);
            }
        }
    }

    /** File đang có trong một thư mục (kể cả thư mục con). @return array<string, array{size: int, mtime: int}> [đường dẫn => thông tin] */
    public static function files(string $folder): array
    {
        $root = Storage::disk('local')->path(self::ROOT.'/'.$folder);
        if (! is_dir($root)) {
            return [];
        }
        $out = [];
        foreach (File::allFiles($root) as $file) {
            $relative = self::ROOT.'/'.$folder.'/'.str_replace('\\', '/', $file->getRelativePathname());
            if (preg_match(self::PATTERN, $relative)) { // tên lạ là file chép tay vào, không phải của app
                $out[$relative] = ['size' => (int) $file->getSize(), 'mtime' => (int) $file->getMTime()];
            }
        }

        return $out;
    }

    /** Mọi ảnh riêng tư đang có. @return list<string> */
    public static function all(): array
    {
        $root = Storage::disk('local')->path(self::ROOT);
        if (! is_dir($root)) {
            return [];
        }
        $out = [];
        foreach (File::allFiles($root) as $file) {
            $out[] = self::ROOT.'/'.str_replace('\\', '/', $file->getRelativePathname());
        }
        sort($out);

        return $out;
    }
}
