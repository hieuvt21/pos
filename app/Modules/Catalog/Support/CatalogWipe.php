<?php

namespace App\Modules\Catalog\Support;

use App\Modules\Core\Contracts\WipesData;
use Illuminate\Support\Facades\DB;

/** Xóa sản phẩm (kèm công thức sản phẩm ghép), giá bán, danh mục; giữ đơn vị tính và bảng giá. */
class CatalogWipe implements WipesData
{
    public function counts(string $set): array
    {
        return [
            'sản phẩm' => DB::table('products')->count(),
            'danh mục sản phẩm' => DB::table('categories')->count(),
        ];
    }

    public function wipe(string $set): array
    {
        $images = DB::table('products')->whereNotNull('image')->pluck('image')->all();
        foreach (['product_components', 'product_options', 'product_option_groups', 'product_prices'] as $table) {
            DB::table($table)->delete();
        }
        DB::table('products')->delete();
        DB::table('categories')->delete();

        return $images;
    }

    /** Dữ liệu có sẵn lúc mới cài (giống migration tạo bảng), dùng khi "Xóa tất cả". */
    public static function defaults(): void
    {
        $common = ['is_default' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()];
        DB::table('units')->insert(['name' => 'Cái'] + $common);
        DB::table('price_lists')->insert(['name' => 'Bán lẻ'] + $common);
    }
}
