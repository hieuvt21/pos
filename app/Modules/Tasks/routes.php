<?php

use App\Modules\Tasks\Http\Controllers\TaskController;
use App\Modules\Tasks\Http\Controllers\TaskJournalController;
use Illuminate\Support\Facades\Route;

// `tasks.access` = có một trong ba quyền tasks.work / assign / view. Việc cụ thể nào được xem, được bấm gì thì
// TaskAccess và TaskService kiểm tiếp theo từng việc.
Route::middleware(['auth', 'can:tasks.access'])->group(function () {
    Route::get('/task-journal', [TaskJournalController::class, 'index'])->name('task_journal.index');

    // Route cố định phải đứng trước route có {task}. throttle có tên riêng để không đếm chung với trang khác
    Route::get('/tasks', [TaskController::class, 'index'])->name('tasks.index');
    Route::get('/tasks/form', [TaskController::class, 'form'])->middleware(['can:tasks.assign', 'throttle:120,1,tasks-form'])->name('tasks.form');
    Route::get('/tasks/customers', [TaskController::class, 'customers'])->middleware(['can:tasks.assign', 'throttle:90,1,tasks-find'])->name('tasks.customers');
    Route::get('/tasks/sales/{sale}', [TaskController::class, 'forSale'])->whereNumber('sale')->middleware('throttle:120,1,tasks-sale')->name('tasks.for_sale');
    Route::post('/tasks', [TaskController::class, 'store'])->middleware(['can:tasks.assign', 'throttle:60,1,tasks-write'])->name('tasks.store');

    Route::whereNumber(['task', 'photo'])->prefix('tasks/{task}')->name('tasks.')->group(function () {
        Route::get('/', [TaskController::class, 'show'])->name('show');
        Route::get('/photos/{photo}', [TaskController::class, 'photo'])->name('photo');
        Route::middleware('throttle:60,1,tasks-write')->group(function () {
            Route::put('/', [TaskController::class, 'update'])->middleware('can:tasks.assign')->name('update');
            Route::post('/accept', [TaskController::class, 'accept'])->middleware('can:tasks.work')->name('accept');
            Route::post('/decline', [TaskController::class, 'decline'])->middleware('can:tasks.work')->name('decline');
            Route::post('/complete', [TaskController::class, 'complete'])->name('complete');
            Route::post('/cancel', [TaskController::class, 'cancel'])->middleware('can:tasks.assign')->name('cancel');
            Route::post('/reopen', [TaskController::class, 'reopen'])->middleware('can:tasks.assign')->name('reopen');
        });
    });
});
