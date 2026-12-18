<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Core\Contracts\WipesData;
use Illuminate\Support\Facades\DB;

/** `stock_book`: phiếu kho, thẻ kho, số tồn (xóa kèm Sản phẩm và Kho); `stock`: nhà cung cấp. */
class InventoryWipe implements WipesData
{
    public function counts(string $set): array
    {
        return $set === 'stock'
            ? ['nhà cung cấp' => DB::table('suppliers')->count()]
            : [
                'phiếu kho' => DB::table('stock_documents')->count(),
                'dòng thẻ kho' => DB::table('stock_movements')->count(),
            ];
    }

    public function wipe(string $set): array
    {
        if ($set === 'stock') {
            DB::table('suppliers')->delete();

            return [];
        }

        foreach (['stock_movements', 'stock_document_lines', 'stock_documents', 'stock_levels'] as $table) {
            DB::table($table)->delete();
        }

        return [];
    }
}
