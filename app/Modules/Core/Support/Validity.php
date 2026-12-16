<?php

namespace App\Modules\Core\Support;

use Carbon\CarbonInterface;

/**
 * Thời hạn tính theo THÁNG hoặc theo NGÀY: hạn sử dụng, bảo hành, nhắc lại của combo / liệu trình, gia hạn gói của khách.
 *  - Tháng: cộng tháng kiểu KHÔNG tràn sang tháng sau: mua 16/12 + 1 tháng = 16/01; mua 31/01 + 1 tháng = 28/02 (năm nhuận 29/02),
 *    không phải 03/03 như phép cộng tháng thông thường.
 *  - Ngày: cộng đúng số ngày (mua 18/11 + 30 ngày = 18/12).
 * Mốc hết hạn luôn là cuối ngày (23:59:59): khách dùng được trọn ngày cuối.
 */
final class Validity
{
    public const MONTH = 'month';

    public const DAY = 'day';

    public const UNITS = [self::MONTH, self::DAY];

    /** Số lớn nhất nhập được cho mỗi đơn vị (khoảng 10 năm): hạn sử dụng, bảo hành, gia hạn. */
    public const MAX = [self::MONTH => 120, self::DAY => 3650];

    /** Số lớn nhất cho "nhắc lại sau" của mẫu gói (khoảng 1 năm). */
    public const REMIND_MAX = [self::MONTH => 12, self::DAY => 365];

    /** `$from` + `$qty` tháng / ngày, đến hết ngày đó. */
    public static function add(CarbonInterface $from, int $qty, string $unit): CarbonInterface
    {
        $to = $unit === self::MONTH ? $from->copy()->addMonthsNoOverflow($qty) : $from->copy()->addDays($qty);

        return $to->endOfDay();
    }

    /** Hạn tính từ `$from` (ngày mua). Có số tháng thì theo tháng; không có tháng lẫn ngày = không hạn (null). */
    public static function until(CarbonInterface $from, ?int $days, ?int $months): ?CarbonInterface
    {
        if ($months) {
            return self::add($from, $months, self::MONTH);
        }

        return $days ? self::add($from, $days, self::DAY) : null;
    }

    /** "1 tháng" / "30 ngày"; null nếu không hạn. */
    public static function label(?int $days, ?int $months): ?string
    {
        if ($months) {
            return "{$months} tháng";
        }

        return $days ? "{$days} ngày" : null;
    }

    /** Tên đơn vị để ghép câu: "tháng" / "ngày". */
    public static function unitLabel(string $unit): string
    {
        return $unit === self::MONTH ? 'tháng' : 'ngày';
    }
}
