<?php

use App\Modules\Portal\Http\Controllers\BookingRequestController;
use App\Modules\Portal\Http\Controllers\PortalBookingController;
use App\Modules\Portal\Http\Controllers\PortalController;
use App\Modules\Portal\Http\Controllers\PortalLoginController;
use App\Modules\Portal\Http\Controllers\PortalPasswordController;
use App\Modules\Portal\Http\Middleware\PortalAccess;
use Illuminate\Support\Facades\Route;

// Trang của khách: guard `customer`, không dùng quyền (`can:`). Mọi truy vấn gắn với khách đang đăng nhập.
Route::prefix('portal')->name('portal.')->group(function () {
    Route::middleware('guest:customer')->group(function () {
        Route::get('/login', [PortalLoginController::class, 'create'])->name('login');
        Route::post('/login', [PortalLoginController::class, 'store'])->middleware('throttle:20,1,portal-login')->name('login.store');
    });

    Route::middleware(['auth:customer', PortalAccess::class])->group(function () {
        Route::post('/logout', [PortalLoginController::class, 'destroy'])->name('logout');
        Route::get('/password', [PortalPasswordController::class, 'edit'])->name('password.edit');
        Route::put('/password', [PortalPasswordController::class, 'update'])->middleware('throttle:10,1,portal-password')->name('password.update');

        Route::get('/', [PortalController::class, 'home'])->name('home');
        Route::get('/packages', [PortalController::class, 'packages'])->name('packages');
        Route::get('/purchases', [PortalController::class, 'purchases'])->name('purchases');
        Route::get('/purchases/{sale}', [PortalController::class, 'purchase'])->whereNumber('sale')
            ->middleware('throttle:90,1,portal-purchase')->name('purchases.show');

        Route::get('/bookings', [PortalBookingController::class, 'index'])->name('bookings');
        Route::post('/bookings', [PortalBookingController::class, 'store'])->middleware('throttle:10,1,portal-booking')->name('bookings.store');
        Route::post('/bookings/{booking}/cancel', [PortalBookingController::class, 'cancel'])->whereNumber('booking')
            ->middleware('throttle:20,1,portal-booking-cancel')->name('bookings.cancel');
    });
});

// Nhân viên duyệt yêu cầu của khách
Route::middleware(['auth', 'can:booking_requests.manage'])->prefix('booking-requests')->name('booking_requests.')->group(function () {
    Route::get('/', [BookingRequestController::class, 'index'])->name('index');
    Route::get('/{booking}/options', [BookingRequestController::class, 'options'])->whereNumber('booking')->name('options');
    Route::post('/{booking}/approve', [BookingRequestController::class, 'approve'])->whereNumber('booking')->name('approve');
    Route::post('/{booking}/reject', [BookingRequestController::class, 'reject'])->whereNumber('booking')->name('reject');
});
