<?php

namespace App\Modules\Core\Support;

/**
 * Phương thức thanh toán dùng chung (bán gói, thu nợ, sau này Bán hàng và Thu chi).
 * Hiện là danh sách cố định; khi làm Bán hàng sẽ cho cửa hàng tự thêm/bớt ở Cài đặt (giữ nguyên các khóa này).
 */
final class PaymentMethods
{
    public const CASH = 'cash';

    public const TRANSFER = 'transfer';

    public const CARD = 'card';

    public const LABELS = [
        self::CASH => 'Tiền mặt',
        self::TRANSFER => 'Chuyển khoản',
        self::CARD => 'Thẻ',
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::LABELS);
    }

    /** Dùng cho ô chọn ở giao diện. @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (string $key) => ['value' => $key, 'label' => self::LABELS[$key]], self::keys());
    }

    public static function label(?string $key): string
    {
        return self::LABELS[$key] ?? '';
    }
}
