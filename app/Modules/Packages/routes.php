<?php

use App\Modules\Packages\Http\Controllers\CustomerPackageController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    // Route cố định phải đứng trước route có {package}
    Route::get('/customer-packages', [CustomerPackageController::class, 'index'])
        ->middleware('can:customer_packages.view')->name('customer_packages.index');
    Route::get('/customer-packages/customers', [CustomerPackageController::class, 'searchCustomers'])
        ->middleware(['can:customer_packages.view', 'throttle:90,1'])->name('customer_packages.customers');
    Route::get('/customer-packages/customers/{customer}', [CustomerPackageController::class, 'forCustomer'])
        ->whereNumber('customer')->middleware('can:customer_packages.view')->name('customer_packages.for_customer');
    Route::post('/customer-packages', [CustomerPackageController::class, 'store'])
        ->middleware(['can:customer_packages.sell', 'throttle:30,1'])->name('customer_packages.store');
    Route::get('/customer-packages/{package}/uses', [CustomerPackageController::class, 'history'])
        ->whereNumber('package')->middleware('can:customer_packages.view')->name('customer_packages.history');
    Route::post('/customer-packages/{package}/uses', [CustomerPackageController::class, 'consume'])
        ->whereNumber('package')->middleware(['can:customer_packages.use', 'throttle:60,1'])->name('customer_packages.use');
    Route::post('/customer-packages/{package}/warranty', [CustomerPackageController::class, 'warranty'])
        ->whereNumber('package')->middleware(['can:customer_packages.use', 'throttle:60,1'])->name('customer_packages.warranty');
    Route::post('/customer-packages/{package}/extend', [CustomerPackageController::class, 'extend'])
        ->whereNumber('package')->middleware(['can:customer_packages.adjust', 'throttle:30,1'])->name('customer_packages.extend');
    Route::post('/customer-packages/{package}/grant', [CustomerPackageController::class, 'grant'])
        ->whereNumber('package')->middleware(['can:customer_packages.adjust', 'throttle:30,1'])->name('customer_packages.grant');
    Route::post('/customer-packages/{package}/cancel', [CustomerPackageController::class, 'cancel'])
        ->whereNumber('package')->middleware(['can:customer_packages.adjust', 'throttle:30,1'])->name('customer_packages.cancel');
    Route::post('/customer-package-uses/{usage}/undo', [CustomerPackageController::class, 'undo'])
        ->whereNumber('usage')->middleware(['can:customer_packages.use', 'throttle:30,1'])->name('customer_packages.undo');
});
