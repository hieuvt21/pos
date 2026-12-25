<?php

use App\Modules\Core\Http\Controllers\AppCacheController;
use App\Modules\Core\Http\Controllers\AppearanceController;
use App\Modules\Core\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Modules\Core\Http\Controllers\Auth\PasswordController;
use App\Modules\Core\Http\Controllers\DataController;
use App\Modules\Core\Http\Controllers\HomeController;
use App\Modules\Core\Http\Controllers\InstallAppController;
use App\Modules\Core\Http\Controllers\MemberTierController;
use App\Modules\Core\Http\Controllers\NotificationController;
use App\Modules\Core\Http\Controllers\NotifySettingsController;
use App\Modules\Core\Http\Controllers\ProfileController;
use App\Modules\Core\Http\Controllers\ProfileNotifyController;
use App\Modules\Core\Http\Controllers\RoleController;
use App\Modules\Core\Http\Controllers\StoreSettingsController;
use App\Modules\Core\Http\Controllers\UserController;
use App\Modules\Core\Http\Middleware\RequireRecentPassword;
use App\Modules\Core\Support\Backup;
use Illuminate\Support\Facades\Route;

// Không dùng closure trong file route để `php artisan route:cache` chạy được trên cPanel.

Route::get('/', HomeController::class)->name('home');
// Cài app lên màn hình chính: manifest + biểu tượng (công khai, trình duyệt tải không kèm đăng nhập)
Route::get('/manifest.webmanifest', [InstallAppController::class, 'manifest'])->name('manifest');
Route::get('/apps/{app}/manifest.webmanifest', [InstallAppController::class, 'manifest'])
    ->where('app', '[a-z][a-z0-9-]*')->name('apps.manifest');
Route::get('/apps/{app}/icon-{variant}-{size}.png', [InstallAppController::class, 'icon'])
    ->where(['app' => '[a-z][a-z0-9-]*', 'variant' => 'any|maskable|apple|badge', 'size' => '[0-9]+'])->name('apps.icon');

// Gọi theo lịch (Cron Jobs của cPanel / cron-job.org): chạy tin theo giờ. Khóa bí mật trong đường dẫn.
Route::get('/cron/notify/{key}', [NotifySettingsController::class, 'cron'])
    ->where('key', '[A-Za-z0-9]{32}')->middleware('throttle:30,1')->name('notify.cron');

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store']);
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    // Đổi mật khẩu (bắt buộc ở lần đăng nhập đầu, hoặc tự đổi ở trang Hồ sơ)
    Route::get('password/change', [PasswordController::class, 'edit'])->name('password.force');
    Route::put('password', [PasswordController::class, 'update'])->name('password.update');
    // Hỏi mật khẩu trước thao tác quan trọng (Core\Support\PasswordGate): đúng thì 10 phút không hỏi lại trên máy này
    Route::post('password/confirm', [PasswordController::class, 'confirm'])->middleware('throttle:20,1')->name('password.confirm');

    // Chuông thông báo + thông báo đẩy (mỗi người chỉ thấy thông báo của mình)
    Route::get('/notifications', [NotificationController::class, 'feed'])->middleware('throttle:120,1')->name('notifications.feed');
    Route::post('/notifications/read', [NotificationController::class, 'read'])->middleware('throttle:60,1')->name('notifications.read');
    Route::post('/notifications/push', [NotificationController::class, 'subscribe'])->middleware('throttle:20,1,push')->name('notifications.push.subscribe');
    Route::delete('/notifications/push', [NotificationController::class, 'unsubscribe'])->middleware('throttle:20,1,push')->name('notifications.push.unsubscribe');

    // Hệ thống → Cài đặt app (ai cũng mở được); đổi tên, ảnh app riêng cần quyền module khai báo (vd. attendance.settings)
    Route::get('/apps', [InstallAppController::class, 'index'])->name('apps.index');
    Route::post('/apps/{app}', [InstallAppController::class, 'update'])
        ->where('app', '[a-z][a-z0-9-]*')->middleware('throttle:20,1')->name('apps.update');
    Route::post('/apps/{app}/badge-preview', [InstallAppController::class, 'badgePreview'])
        ->where('app', '[a-z][a-z0-9-]*')->middleware('throttle:60,1,badge-preview')->name('apps.badge-preview');

    // Hệ thống → Dữ liệu (Sao lưu, Ảnh cũ, Dữ liệu mẫu, Xóa dữ liệu): chỉ quản trị viên (cổng data.manage ở CoreServiceProvider).
    // Xóa dữ liệu, tạo / xóa dữ liệu mẫu luôn hỏi mật khẩu trong hộp xác nhận; các việc có RequireRecentPassword hỏi lại sau 10 phút.
    Route::middleware('can:data.manage')->prefix('app-data')->name('app-data.')->group(function () {
        Route::get('/', [DataController::class, 'index'])->name('index');
        Route::post('/wipe', [DataController::class, 'wipe'])->middleware('throttle:6,1,data-wipe')->name('wipe');
        Route::post('/demo', [DataController::class, 'createDemo'])->middleware('throttle:6,1,data-demo')->name('demo.store');
        Route::delete('/demo', [DataController::class, 'wipeDemo'])->middleware('throttle:6,1,data-demo')->name('demo.destroy');
        Route::delete('/uploads/{store}', [DataController::class, 'cleanUploads'])
            ->where('store', '[a-z][a-z0-9_]*')->middleware(['throttle:10,1,data-uploads', RequireRecentPassword::class])->name('uploads.clean');
        Route::put('/drive', [DataController::class, 'connectDrive'])->middleware(['throttle:10,1,data-drive', RequireRecentPassword::class])->name('drive.connect');
        Route::delete('/drive', [DataController::class, 'disconnectDrive'])->middleware(RequireRecentPassword::class)->name('drive.disconnect');
        Route::post('/backups', [DataController::class, 'backup'])->middleware('throttle:6,1,data-backup')->name('backups.store');
        Route::where(['file' => Backup::PATTERN])->prefix('backups/{file}')->name('backups.')->group(function () {
            Route::get('/', [DataController::class, 'download'])->middleware(RequireRecentPassword::class)->name('download');
            Route::delete('/', [DataController::class, 'destroyBackup'])->middleware(RequireRecentPassword::class)->name('destroy');
            Route::post('/drive', [DataController::class, 'sendToDrive'])->middleware('throttle:120,1,data-send')->name('drive');
        });
    });

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

    // Hồ sơ > Thông báo: mỗi người chọn kênh cho từng loại, kết nối Telegram riêng
    Route::put('/profile/notifications', [ProfileNotifyController::class, 'update'])->name('profile.notify');
    Route::post('/profile/telegram/link', [ProfileNotifyController::class, 'link'])->middleware('throttle:20,1')->name('profile.telegram.link');
    Route::post('/profile/telegram/check', [ProfileNotifyController::class, 'check'])->middleware('throttle:20,1')->name('profile.telegram.check');
    Route::delete('/profile/telegram', [ProfileNotifyController::class, 'disconnect'])->name('profile.telegram.disconnect');
    Route::post('/profile/notifications/test', [ProfileNotifyController::class, 'test'])->middleware('throttle:10,1')->name('profile.notify.test');

    // Giao diện: ai cũng xem được; lưu thương hiệu cửa hàng cần settings.manage
    Route::get('/appearance', [AppearanceController::class, 'edit'])->name('appearance.edit');
    Route::post('/appearance/branding', [AppearanceController::class, 'updateBranding'])
        ->middleware('can:settings.manage')->name('appearance.branding');
    Route::post('/appearance/item-images', [AppearanceController::class, 'updateItemImages'])
        ->middleware('can:settings.manage')->name('appearance.item_images');
    Route::put('/appearance/background', [AppearanceController::class, 'updateBackground'])
        ->middleware('can:settings.manage')->name('appearance.background');

    // Cửa hàng: thông tin, tiền tệ & thuế, đánh số chứng từ
    Route::middleware('can:settings.manage')->prefix('store')->name('store.')->group(function () {
        Route::get('/', [StoreSettingsController::class, 'edit'])->name('edit');
        Route::put('/info', [StoreSettingsController::class, 'updateInfo'])->name('info');
        Route::put('/finance', [StoreSettingsController::class, 'updateFinance'])->name('finance');
        Route::put('/numbering', [StoreSettingsController::class, 'updateNumbering'])->name('numbering');
        // Loại cửa hàng (bật / tắt tính năng): chỉ quản trị viên (cổng features.manage ở CoreServiceProvider)
        Route::put('/features', [StoreSettingsController::class, 'updateFeatures'])->middleware(['can:features.manage', RequireRecentPassword::class])->name('features');
    });

    // Hạng thành viên
    Route::middleware('can:settings.manage')->prefix('member-tiers')->name('member-tiers.')->group(function () {
        Route::get('/', [MemberTierController::class, 'edit'])->name('edit');
        Route::put('/', [MemberTierController::class, 'update'])->name('update');
    });

    // Bộ nhớ đệm trên máy người dùng (Hệ thống → Cài đặt app)
    Route::middleware('can:settings.manage')->prefix('app-cache')->name('app-cache.')->group(function () {
        Route::put('/', [AppCacheController::class, 'update'])->middleware('throttle:20,1')->name('update');
        Route::post('/clear', [AppCacheController::class, 'clear'])->middleware('throttle:20,1')->name('clear');
    });

    // Thông báo: kênh App / Telegram / Email và loại thông báo đi kênh nào
    Route::middleware('can:settings.manage')->prefix('notify-settings')->name('notify-settings.')->group(function () {
        Route::get('/', [NotifySettingsController::class, 'edit'])->name('edit');
        Route::put('/app', [NotifySettingsController::class, 'updateApp'])->name('app');
        Route::post('/app/test', [NotifySettingsController::class, 'testApp'])->middleware('throttle:10,1')->name('app.test');
        Route::put('/telegram', [NotifySettingsController::class, 'updateTelegram'])->name('telegram');
        Route::put('/email', [NotifySettingsController::class, 'updateEmail'])->name('email');
        Route::put('/types', [NotifySettingsController::class, 'updateTypes'])->name('types');
        Route::put('/options', [NotifySettingsController::class, 'updateOptions'])->name('options');
        Route::post('/cron-key', [NotifySettingsController::class, 'resetCronKey'])->middleware('throttle:10,1')->name('cron_key');
        Route::post('/telegram/chats', [NotifySettingsController::class, 'telegramChats'])->middleware('throttle:20,1')->name('telegram.chats');
        Route::post('/test/{channel}', [NotifySettingsController::class, 'test'])
            ->whereIn('channel', ['telegram', 'email'])->middleware('throttle:10,1')->name('test');
        Route::post('/deliveries/{delivery}/retry', [NotifySettingsController::class, 'retry'])->middleware('throttle:20,1')->name('retry');
    });

    // Người dùng (route cố định /users/check đứng trước route có {user}). Xóa người dùng hỏi mật khẩu (nhớ 10 phút);
    // đặt lại mật khẩu người khác, cấp / bỏ quyền Quản trị viên: UserController gọi PasswordGate::ensure
    Route::get('/users/check', [UserController::class, 'check'])->middleware('throttle:90,1')->name('users.check');
    Route::get('/users', [UserController::class, 'index'])->middleware('can:users.view')->name('users.index');
    Route::post('/users', [UserController::class, 'store'])->middleware('can:users.create')->name('users.store');
    Route::put('/users/{user}', [UserController::class, 'update'])->middleware('can:users.update')->name('users.update');
    Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword'])
        ->whereNumber('user')->middleware(['can:users.update', 'throttle:30,1,reset-password', RequireRecentPassword::class])->name('users.reset_password');
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->middleware(['can:users.delete', RequireRecentPassword::class])->name('users.destroy');

    // Vai trò & quyền
    Route::middleware('can:roles.manage')->prefix('roles')->name('roles.')->group(function () {
        Route::get('/', [RoleController::class, 'index'])->name('index');
        Route::post('/', [RoleController::class, 'store'])->name('store');
        // Sửa, xóa vai trò hỏi mật khẩu (nhớ 10 phút), quyết định #124
        Route::put('/{role}', [RoleController::class, 'update'])->middleware(RequireRecentPassword::class)->name('update');
        Route::delete('/{role}', [RoleController::class, 'destroy'])->middleware(RequireRecentPassword::class)->name('destroy');
    });
});
