<?php

namespace App\Modules\Core\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Ảnh tải lên lưu thẳng trong public/uploads/<thư mục> (không dùng storage:link, hợp cPanel).
 * Dùng cho ảnh dịch vụ, combo / liệu trình. Sản phẩm và khách hàng có cách làm riêng từ trước.
 */
final class UploadedImage
{
    /** Luật kiểm tra dùng chung cho ô `image_file` + `remove_image`. */
    public const RULES = [
        'image_file' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        'remove_image' => ['nullable', 'boolean'],
    ];

    public const MESSAGES = [
        'image_file.image' => 'Tệp phải là ảnh.',
        'image_file.mimes' => 'Ảnh chỉ nhận định dạng JPG, PNG hoặc WebP.',
        'image_file.max' => 'Ảnh tối đa 2 MB.',
    ];

    /**
     * Ảnh tải lên > xóa ảnh > giữ nguyên. Trả về ['image' => đường dẫn|null] cần cập nhật, hoặc [] nếu giữ nguyên.
     * Ảnh cũ (nếu thuộc đúng thư mục) bị xóa khi thay hoặc bỏ.
     */
    public static function apply(?string $current, mixed $file, mixed $remove, string $folder): array
    {
        if ($file instanceof UploadedFile) {
            self::delete($current, $folder);
            $name = Str::uuid().'.'.$file->extension();
            $file->move(public_path('uploads/'.$folder), $name);

            return ['image' => 'uploads/'.$folder.'/'.$name];
        }

        if (filter_var($remove ?? false, FILTER_VALIDATE_BOOLEAN)) {
            self::delete($current, $folder);

            return ['image' => null];
        }

        return [];
    }

    public static function delete(?string $path, string $folder): void
    {
        if ($path && str_starts_with($path, 'uploads/'.$folder.'/')) {
            @unlink(public_path($path));
        }
    }

    public static function url(?string $path): ?string
    {
        return $path ? asset($path) : null;
    }
}
