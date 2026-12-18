<?php

namespace App\Modules\Packages\Support;

use App\Modules\Core\Contracts\WipesData;
use Illuminate\Support\Facades\DB;

/** Gói của khách: luôn bị xóa kèm khi xóa Khách hàng, Dịch vụ hoặc Bán hàng. */
class PackageWipe implements WipesData
{
    public function counts(string $set): array
    {
        return ['gói của khách' => DB::table('customer_packages')->count()];
    }

    public function wipe(string $set): array
    {
        foreach (['customer_package_adjustments', 'customer_package_uses', 'customer_package_items', 'customer_packages'] as $table) {
            DB::table($table)->delete();
        }

        return [];
    }
}
