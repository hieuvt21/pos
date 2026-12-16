<?php

namespace App\Modules\Catalog\Contracts;

/**
 * Nguồn số tồn cho Catalog. Catalog không phụ thuộc Inventory: Inventory tự đăng ký cài đặt
 * (InventoryServiceProvider). Không có module Kho thì Catalog hiện tồn 0.
 */
interface StockReader
{
    /**
     * @param  list<int>  $productIds
     * @return array<int, float> [product_id => tồn]
     */
    public function onHandMany(array $productIds): array;
}
