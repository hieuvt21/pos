<?php

use App\Modules\Attendance\Http\Controllers\AttendanceController;
use App\Modules\Attendance\Http\Controllers\AttendanceSettingsController;
use App\Modules\Attendance\Http\Controllers\BoardController;
use App\Modules\Attendance\Http\Controllers\RecordController;
use App\Modules\Attendance\Http\Controllers\TimesheetController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    // Chấm công của bản thân
    Route::get('/attendance', [AttendanceController::class, 'index'])
        ->middleware('can:attendance.checkin')->name('attendance.index');
    Route::post('/attendance/punch', [AttendanceController::class, 'punch'])
        ->middleware(['can:attendance.checkin', 'throttle:20,1'])->name('attendance.punch');

    // Xem của mọi người (quyền xem, hoặc cài đặt cho phép nhân viên xem của nhau)
    Route::get('/attendance/board', [BoardController::class, 'index'])
        ->middleware('can:attendance.board')->name('attendance.board');
    Route::get('/attendance/timesheet', [TimesheetController::class, 'index'])
        ->middleware('can:attendance.board')->name('attendance.timesheet');
    Route::get('/attendance/timesheet/export', [TimesheetController::class, 'export'])
        ->middleware(['can:attendance.board', 'throttle:20,1'])->name('attendance.timesheet.export');
    Route::get('/attendance/timesheet/{user}', [TimesheetController::class, 'user'])
        ->whereNumber('user')->middleware(['can:attendance.board', 'throttle:120,1'])->name('attendance.timesheet.user');

    // Quản lý: thêm công, sửa giờ, xác nhận / từ chối
    Route::post('/attendance/records', [RecordController::class, 'store'])
        ->middleware(['can:attendance.manage', 'throttle:60,1'])->name('attendance.records.store');
    Route::put('/attendance/records/{record}', [RecordController::class, 'update'])
        ->whereNumber('record')->middleware(['can:attendance.manage', 'throttle:60,1'])->name('attendance.records.update');
    Route::post('/attendance/records/{record}/review', [RecordController::class, 'review'])
        ->whereNumber('record')->middleware(['can:attendance.manage', 'throttle:120,1'])->name('attendance.records.review');

    // Cài đặt
    Route::middleware('can:attendance.settings')->prefix('attendance/settings')->name('attendance.settings')->group(function () {
        Route::get('/', [AttendanceSettingsController::class, 'edit']);
        Route::put('/', [AttendanceSettingsController::class, 'update'])->name('.update');
        Route::post('/shifts', [AttendanceSettingsController::class, 'storeShift'])->name('.shifts.store');
        Route::put('/shifts/{shift}', [AttendanceSettingsController::class, 'updateShift'])->whereNumber('shift')->name('.shifts.update');
        Route::delete('/shifts/{shift}', [AttendanceSettingsController::class, 'destroyShift'])->whereNumber('shift')->name('.shifts.destroy');
        Route::put('/staff/{user}', [AttendanceSettingsController::class, 'updateStaff'])->whereNumber('user')->name('.staff.update');
    });
});
