<?php

use App\Modules\Attendance\Http\Controllers\AttendanceController;
use App\Modules\Attendance\Http\Controllers\AttendanceSettingsController;
use App\Modules\Attendance\Http\Controllers\BoardController;
use App\Modules\Attendance\Http\Controllers\HolidayController;
use App\Modules\Attendance\Http\Controllers\LockController;
use App\Modules\Attendance\Http\Controllers\PetController;
use App\Modules\Attendance\Http\Controllers\RecordController;
use App\Modules\Attendance\Http\Controllers\RequestController;
use App\Modules\Attendance\Http\Controllers\TimesheetController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    // Chấm công của bản thân
    Route::get('/attendance', [AttendanceController::class, 'index'])
        ->middleware('can:attendance.checkin')->name('attendance.index');
    Route::post('/attendance/punch', [AttendanceController::class, 'punch'])
        ->middleware(['can:attendance.checkin', 'throttle:20,1'])->name('attendance.punch');
    Route::get('/attendance/geocode', [AttendanceController::class, 'geocode'])
        ->middleware(['can:attendance.checkin', 'throttle:10,1'])->name('attendance.geocode');

    // Bảng công: nhân viên xem dòng của mình; xem của mọi người theo cổng attendance.board (kiểm tra trong controller)
    Route::get('/attendance/timesheet', [TimesheetController::class, 'index'])
        ->middleware('can:attendance.checkin')->name('attendance.timesheet');
    Route::get('/attendance/timesheet/export', [TimesheetController::class, 'export'])
        ->middleware(['can:attendance.board', 'throttle:20,1'])->name('attendance.timesheet.export');
    Route::get('/attendance/timesheet/{user}', [TimesheetController::class, 'user'])
        ->whereNumber('user')->middleware(['can:attendance.checkin', 'throttle:120,1'])->name('attendance.timesheet.user');

    // Yêu cầu sửa giờ: nhân viên gửi / hủy của mình, quản lý duyệt / từ chối
    Route::post('/attendance/requests', [RequestController::class, 'store'])
        ->middleware(['can:attendance.checkin', 'throttle:20,1'])->name('attendance.requests.store');
    Route::delete('/attendance/requests/{correction}', [RequestController::class, 'cancel'])
        ->whereNumber('correction')->middleware(['can:attendance.checkin', 'throttle:30,1'])->name('attendance.requests.cancel');
    Route::post('/attendance/requests/{correction}/approve', [RequestController::class, 'approve'])
        ->whereNumber('correction')->middleware(['can:attendance.manage', 'throttle:60,1'])->name('attendance.requests.approve');
    Route::post('/attendance/requests/{correction}/reject', [RequestController::class, 'reject'])
        ->whereNumber('correction')->middleware(['can:attendance.manage', 'throttle:60,1'])->name('attendance.requests.reject');

    // Chốt công (quyết định #95): nhân viên tự chốt tháng của mình; quản lý chốt / Mở chốt từng người, Chốt tất cả
    Route::post('/attendance/lock', [LockController::class, 'own'])
        ->middleware(['can:attendance.checkin', 'throttle:20,1'])->name('attendance.lock');
    Route::post('/attendance/locks/all', [LockController::class, 'all'])
        ->middleware(['can:attendance.manage', 'throttle:20,1'])->name('attendance.locks.all');
    Route::post('/attendance/locks/{user}', [LockController::class, 'store'])
        ->whereNumber('user')->middleware(['can:attendance.manage', 'throttle:60,1'])->name('attendance.locks.store');
    Route::delete('/attendance/locks/{user}', [LockController::class, 'destroy'])
        ->whereNumber('user')->middleware(['can:attendance.manage', 'throttle:60,1'])->name('attendance.locks.destroy');

    // Game nuôi thú: Vườn thú, chọn thú tháng này, chọn cây may mắn (cổng attendance.garden = game đang bật + có quyền chấm công)
    Route::get('/attendance/garden', [PetController::class, 'garden'])
        ->middleware('can:attendance.garden')->name('attendance.garden');
    Route::post('/attendance/garden/tree', [PetController::class, 'pickTree'])
        ->middleware(['can:attendance.garden', 'throttle:20,1'])->name('attendance.garden.tree');
    Route::post('/attendance/garden/species', [PetController::class, 'pickSpecies'])
        ->middleware(['can:attendance.garden', 'throttle:20,1'])->name('attendance.garden.species');

    // Xem của mọi người (quyền xem, hoặc cài đặt cho phép nhân viên xem của nhau)
    Route::get('/attendance/board', [BoardController::class, 'index'])
        ->middleware('can:attendance.board')->name('attendance.board');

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
        Route::get('/pet', [PetController::class, 'settings'])->name('.pet');
        Route::put('/pet', [PetController::class, 'update'])->name('.pet.update');
        Route::put('/staff/{user}', [AttendanceSettingsController::class, 'updateStaff'])->whereNumber('user')->name('.staff.update');
        Route::put('/closed-days', [HolidayController::class, 'closedDays'])->name('.closed');
        Route::post('/holidays', [HolidayController::class, 'store'])->name('.holidays.store');
        Route::post('/holidays/fill', [HolidayController::class, 'fill'])->name('.holidays.fill');
        Route::put('/holidays/{holiday}', [HolidayController::class, 'update'])->whereNumber('holiday')->name('.holidays.update');
        Route::delete('/holidays/{holiday}', [HolidayController::class, 'destroy'])->whereNumber('holiday')->name('.holidays.destroy');
        Route::put('/geocode/source', [AttendanceSettingsController::class, 'saveGeoSource'])->name('.geocode.source');
        Route::put('/geocode', [AttendanceSettingsController::class, 'saveGeocode'])->name('.geocode');
        Route::delete('/geocode', [AttendanceSettingsController::class, 'destroyGeocode'])->name('.geocode.destroy');
        Route::post('/geocode/test', [AttendanceSettingsController::class, 'testGeocode'])->middleware('throttle:10,1')->name('.geocode.test');
    });
});
