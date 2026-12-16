<?php

namespace App\Modules\Inventory;

use App\Modules\Catalog\Contracts\StockReader;
use App\Modules\Inventory\Services\StockService;
use Illuminate\Support\ServiceProvider;

class InventoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Cấp số tồn thật cho trang Sản phẩm (Catalog)
        $this->app->bind(StockReader::class, StockService::class);
    }
}
