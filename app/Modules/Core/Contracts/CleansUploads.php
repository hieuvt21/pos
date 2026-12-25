<?php

namespace App\Modules\Core\Contracts;

use App\Models\User;

/**
 * Một kho ảnh riêng tư mà module cho quản trị viên tự dọn (Hệ thống → Dữ liệu, xem `Core\Support\UploadStores`).
 * Khai ở khóa `uploads` của module.php. Đường dẫn ở mọi hàm có dạng 'private-uploads/<thư mục>/xxx.jpg'.
 */
interface CleansUploads
{
    /** Mọi ảnh còn ghi trong cơ sở dữ liệu. File không có trong này là file thừa. @return list<string> */
    public function paths(): array;

    /** Các ảnh được phép xóa và ngày dùng để tính tuổi. @return array<string, string> [đường dẫn => 'YYYY-MM-DD'] */
    public function removable(): array;

    /**
     * Gỡ khỏi cơ sở dữ liệu các ảnh có ngày tính tuổi trước `$before`, ghi dấu để người xem biết ảnh đã bị xóa.
     * Luôn chạy trong transaction do `UploadStores` mở; file được xóa sau khi commit.
     *
     * @param  string  $before  'YYYY-MM-DD', không tính chính ngày này
     * @return list<string> các ảnh vừa gỡ
     */
    public function remove(string $before, User $user): array;
}
