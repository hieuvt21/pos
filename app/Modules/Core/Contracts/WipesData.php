<?php

namespace App\Modules\Core\Contracts;

/**
 * Phần xóa dữ liệu của một module (Hệ thống → Dữ liệu → Xóa dữ liệu).
 * Khai ở khóa `wipe` của module.php, mỗi mục một khóa (`$set`), xem docs/modules/core.md.
 */
interface WipesData
{
    /** Số lượng sẽ xóa của riêng mục này (chưa tính mục xóa kèm). @return array<string, int> [nhãn => số lượng] */
    public function counts(string $set): array;

    /**
     * Xóa dữ liệu của mục. Luôn chạy trong transaction do `DataWiper` mở, sau các module phụ thuộc vào module này.
     *
     * @return list<string> ảnh tải lên cần xóa sau khi xong ('uploads/...' hoặc 'private-uploads/...')
     */
    public function wipe(string $set): array;
}
