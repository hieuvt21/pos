<?php

namespace App\Modules\Packages\Contracts;

/**
 * Bán một combo / liệu trình KÈM HÓA ĐƠN. Trang Gói của khách gọi qua đây; module Bán hàng cài đặt
 * (Sales phụ thuộc Packages nên Packages không gọi thẳng Sales).
 */
interface SellsPackages
{
    /**
     * `$data`: customer_id, service_package_id, sold_by, discount_type ('amount' | 'percent'), discount_value,
     * paid_amount (bỏ trống = thu đủ, thu thiếu thì ghi nợ), payment_method, note, idempotency_key.
     * Quyền bán và quyền giảm giá do nơi gọi kiểm tra. Lỗi ném ValidationException với khóa trùng tên các ô trên.
     *
     * @param  array<string, mixed>  $data
     * @return array{package_name: string, package_code: string, sale_id: int, sale_code: string}
     */
    public function sell(array $data, int $actorId): array;
}
