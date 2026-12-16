<?php

use App\Modules\Appointments\Http\Controllers\AppointmentController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    // Route cố định phải đứng trước route có {appointment}
    Route::get('/appointments', [AppointmentController::class, 'index'])
        ->middleware('can:appointments.view')->name('appointments.index');
    Route::get('/appointments/month', [AppointmentController::class, 'month'])
        ->middleware(['can:appointments.view', 'throttle:120,1'])->name('appointments.month');
    Route::get('/appointments/customers', [AppointmentController::class, 'searchCustomers'])
        ->middleware(['can:appointments.view', 'throttle:90,1'])->name('appointments.customers');
    Route::post('/appointments/customers', [AppointmentController::class, 'storeCustomer'])
        ->middleware(['can:appointments.manage', 'can:customers.create', 'throttle:30,1'])->name('appointments.customers.store');
    Route::get('/appointments/customers/{customer}', [AppointmentController::class, 'customerOptions'])
        ->whereNumber('customer')->middleware(['can:appointments.view', 'throttle:90,1'])->name('appointments.customer_options');
    Route::post('/appointments', [AppointmentController::class, 'store'])
        ->middleware(['can:appointments.manage', 'throttle:60,1'])->name('appointments.store');
    Route::put('/appointments/{appointment}', [AppointmentController::class, 'update'])
        ->whereNumber('appointment')->middleware(['can:appointments.manage', 'throttle:60,1'])->name('appointments.update');
    Route::post('/appointments/{appointment}/arrive', [AppointmentController::class, 'arrive'])
        ->whereNumber('appointment')->middleware(['can:appointments.manage', 'throttle:60,1'])->name('appointments.arrive');
    Route::post('/appointments/{appointment}/cancel', [AppointmentController::class, 'cancel'])
        ->whereNumber('appointment')->middleware(['can:appointments.manage', 'throttle:60,1'])->name('appointments.cancel');
    Route::post('/appointments/{appointment}/reopen', [AppointmentController::class, 'reopen'])
        ->whereNumber('appointment')->middleware(['can:appointments.manage', 'throttle:60,1'])->name('appointments.reopen');
});
