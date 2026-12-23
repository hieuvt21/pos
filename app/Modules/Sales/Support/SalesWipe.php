<?php

namespace App\Modules\Sales\Support;

use App\Modules\Core\Contracts\WipesData;
use Illuminate\Support\Facades\DB;

/**
 * `sales`: hóa đơn, phiếu trả hàng. `sale_links`: hóa đơn được giữ lại nhưng khách / gói bị xóa
 * thì gỡ liên kết (hai cột này không có khóa ngoại nên cơ sở dữ liệu không tự gỡ).
 */
class SalesWipe implements WipesData
{
    public function counts(string $set): array
    {
        return $set === 'sales'
            ? ['hóa đơn' => DB::table('sales')->count(), 'phiếu trả hàng' => DB::table('sale_returns')->count()]
            : [];
    }

    public function wipe(string $set): array
    {
        if ($set === 'sale_links') {
            DB::table('sale_lines')->whereNotNull('customer_package_id')->update(['customer_package_id' => null]);

            return [];
        }
        if ($set === 'sale_customers') {
            DB::table('sale_returns')->whereNotNull('customer_id')->update(['customer_id' => null]);

            return [];
        }

        foreach (['sale_return_lines', 'sale_returns', 'sale_payments', 'sale_line_components', 'sale_lines', 'sales'] as $table) {
            DB::table($table)->delete();
        }

        return [];
    }
}
