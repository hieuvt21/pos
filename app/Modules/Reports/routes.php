<?php

use App\Modules\Reports\Http\Controllers\StoreController;
use Illuminate\Support\Facades\Route;

// Trang Cửa hàng là trang chủ sau đăng nhập: giữ tên route `dashboard` (Core chuyển hướng về đây)
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', StoreController::class)->name('dashboard');
});
