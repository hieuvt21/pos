<?php

namespace App\Modules\Core\Support;

use Illuminate\Support\Facades\DB;

/**
 * Biểu thức SQL nhóm cột ngày giờ theo giờ / ngày / tháng, chạy được trên MySQL (máy thật) và SQLite (test).
 * Giá trị trả về là chuỗi: hour = 'HH', day = 'YYYY-MM-DD', month = 'YYYY-MM'.
 * Ngày giờ trong DB là giờ của ứng dụng (`config('app.timezone')`), nên nhóm trực tiếp không cần đổi múi giờ.
 */
final class SqlDate
{
    public const HOUR = 'hour';

    public const DAY = 'day';

    public const MONTH = 'month';

    /** @param  string  $column  tên cột đã đặt trong dấu nháy nếu cần, ví dụ `sales.sold_at` */
    public static function bucket(string $column, string $bucket): string
    {
        $sqlite = DB::connection()->getDriverName() === 'sqlite';

        return match ($bucket) {
            self::HOUR => $sqlite ? "strftime('%H', $column)" : "DATE_FORMAT($column, '%H')",
            self::MONTH => $sqlite ? "strftime('%Y-%m', $column)" : "DATE_FORMAT($column, '%Y-%m')",
            default => $sqlite ? "strftime('%Y-%m-%d', $column)" : "DATE_FORMAT($column, '%Y-%m-%d')",
        };
    }
}
