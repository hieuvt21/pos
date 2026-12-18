<?php

namespace App\Modules\ServiceCatalog\Support;

use App\Modules\Core\Contracts\WipesData;
use Illuminate\Support\Facades\DB;

/** Xóa dịch vụ, combo, liệu trình và danh mục dịch vụ. */
class ServiceWipe implements WipesData
{
    public function counts(string $set): array
    {
        return [
            'dịch vụ' => DB::table('services')->count(),
            'combo, liệu trình' => DB::table('service_packages')->count(),
            'danh mục dịch vụ' => DB::table('service_categories')->count(),
        ];
    }

    public function wipe(string $set): array
    {
        $images = [
            ...DB::table('services')->whereNotNull('image')->pluck('image')->all(),
            ...DB::table('service_packages')->whereNotNull('image')->pluck('image')->all(),
        ];
        foreach (['service_package_items', 'service_packages', 'services', 'service_categories'] as $table) {
            DB::table($table)->delete();
        }

        return $images;
    }
}
