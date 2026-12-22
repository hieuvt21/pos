<?php

namespace App\Modules\Sales;

use App\Modules\Packages\Contracts\SellsPackages;
use App\Modules\Sales\Services\PackageCheckout;
use Illuminate\Support\ServiceProvider;

class SalesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Bán gói ở trang Gói của khách cũng ra hóa đơn HD
        $this->app->bind(SellsPackages::class, PackageCheckout::class);
    }
}
