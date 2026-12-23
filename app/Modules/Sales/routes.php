<?php

use App\Modules\Sales\Http\Controllers\SaleController;
use App\Modules\Sales\Http\Controllers\SalesSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    // Màn bán hàng. Route cố định (/pos/...) không trùng route có {sale}
    // throttle có tên riêng: không thì mọi route đếm chung, quét / tìm nhanh là nút Thanh toán bị chặn (lỗi 429)
    Route::get('/pos', [SaleController::class, 'pos'])->middleware('can:sales.pos')->name('pos.index');
    Route::get('/pos/lookup', [SaleController::class, 'lookup'])->middleware(['can:sales.pos', 'throttle:240,1,pos-find'])->name('pos.lookup');
    Route::get('/pos/scan', [SaleController::class, 'scan'])->middleware(['can:sales.pos', 'throttle:240,1,pos-find'])->name('pos.scan');
    Route::get('/pos/customers/{customer}/packages', [SaleController::class, 'customerPackages'])->whereNumber('customer')->middleware(['can:sales.pos', 'throttle:120,1,pos-customer'])->name('pos.customer_packages');
    Route::get('/pos/customers/{customer}/profile', [SaleController::class, 'customerProfile'])->whereNumber('customer')->middleware(['can:sales.pos', 'throttle:120,1,pos-customer'])->name('pos.customer_profile');
    Route::get('/pos/customers', [SaleController::class, 'customers'])->middleware(['can:sales.pos', 'throttle:120,1,pos-customer'])->name('pos.customers');
    Route::post('/pos/customers', [SaleController::class, 'storeCustomer'])->middleware(['can:sales.pos', 'can:customers.create', 'throttle:30,1,pos-customer-add'])->name('pos.customers.store');
    Route::post('/pos/quote', [SaleController::class, 'quote'])->middleware(['can:sales.pos', 'throttle:240,1,pos-quote'])->name('pos.quote');
    Route::post('/pos/checkout', [SaleController::class, 'store'])->middleware(['can:sales.pos', 'throttle:60,1,pos-store'])->name('pos.store');

    // Cài đặt bán hàng (tên riêng `sales-settings.*` để menu Bán hàng, Hóa đơn không sáng theo)
    Route::get('/sales-settings', [SalesSettingsController::class, 'edit'])->middleware('can:sales.settings')->name('sales-settings.edit');
    Route::put('/sales-settings', [SalesSettingsController::class, 'update'])->middleware('can:sales.settings')->name('sales-settings.update');

    // Hóa đơn đã lập
    Route::get('/sales', [SaleController::class, 'index'])->middleware('can:sales.view')->name('sales.index');
    Route::get('/sales/lookup', [SaleController::class, 'filterLookup'])->middleware(['can:sales.view', 'throttle:120,1'])->name('sales.lookup');
    Route::get('/sales/packages/{package}', [SaleController::class, 'package'])->whereNumber('package')->middleware(['can:sales.view', 'throttle:120,1'])->name('sales.package');
    Route::get('/sales/{sale}/preview', [SaleController::class, 'preview'])->whereNumber('sale')->middleware(['can:sales.view', 'throttle:120,1'])->name('sales.preview');
    Route::get('/sales/{sale}', [SaleController::class, 'show'])->whereNumber('sale')->middleware('can:sales.view')->name('sales.show');
    Route::get('/sales/{sale}/print', [SaleController::class, 'print'])->whereNumber('sale')->middleware('can:sales.view')->name('sales.print');

    // Trả hàng
    Route::get('/sales/{sale}/return', [SaleController::class, 'returnForm'])->whereNumber('sale')->middleware('can:sales.return')->name('sales.return');
    Route::post('/sales/{sale}/return/preview', [SaleController::class, 'returnPreview'])->whereNumber('sale')->middleware(['can:sales.return', 'throttle:120,1'])->name('sales.return.preview');
    Route::post('/sales/{sale}/return', [SaleController::class, 'returnStore'])->whereNumber('sale')->middleware(['can:sales.return', 'throttle:30,1'])->name('sales.return.store');
});
