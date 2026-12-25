<?php

namespace App\Modules\Sales\Contracts;

use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Giao việc cho nhân viên thực hiện ngay lúc bán hàng. Module Giao việc cài đặt và bind (Tasks phụ thuộc Sales nên
 * Sales không gọi thẳng Tasks). Không có module nào bind thì màn Bán hàng không có ô Nhân viên thực hiện.
 * Sales gọi qua `Sales\Support\SaleAssignment`.
 */
interface AssignsTasks
{
    /**
     * Dữ liệu cho ô Nhân viên thực hiện, người vai trò Kỹ thuật đứng đầu.
     *
     * @return array{staff: list<array{id: int, name: string, avatar_url: ?string, technician: bool}>, titles: list<string>, max_staff: int, max_days: int}
     */
    public function options(): array;

    /**
     * Kiểm tra trước khi lập hóa đơn, không ghi gì.
     *
     * @param  array<string, mixed>  $data  staff (id nhân viên), title, date, time?, address?, note?
     *
     * @throws ValidationException khóa lỗi có tiền tố `task.`
     */
    public function check(array $data): void;

    /**
     * Tạo việc của hóa đơn. Gọi trong transaction lập hóa đơn; thông báo chỉ gửi khi transaction đã lưu xong.
     *
     * @param  array<string, mixed>  $data  như `check`
     */
    public function assign(int $saleId, array $data, User $actor): void;

    /**
     * Việc đã tạo kèm lúc lập hóa đơn này, null nếu lúc đó không giao cho ai.
     *
     * @return array{id: int, code: string, staff: list<string>}|null
     */
    public function assigned(int $saleId): ?array;
}
