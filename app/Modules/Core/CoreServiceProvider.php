<?php

namespace App\Modules\Core;

use App\Modules\Core\Console\NotifyCommand;
use App\Modules\Core\Console\SyncCommand;
use App\Modules\Core\Support\Features;
use App\Modules\Core\Support\InstallableApps;
use App\Modules\Core\Support\LoginStamp;
use App\Modules\Core\Support\ModuleRegistry;
use Illuminate\Auth\Events\Login;
use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Nạp mọi module trong app/Modules: migration, route, (tùy chọn) provider riêng.
 * Thêm module mới = tạo thư mục app/Modules/<Ten> kèm module.php và routes.php, không sửa file nào khác.
 */
class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ModuleRegistry::class, fn () => new ModuleRegistry(app_path('Modules')));
        $this->app->scoped(Features::class); // công tắc tính năng theo loại cửa hàng
        $this->app->scoped(InstallableApps::class); // app cài lên màn hình chính (PWA)

        // Quyền của tính năng đang tắt (Loại cửa hàng) thì không ai có, kể cả quản trị viên. Đăng ký ở register() để đứng
        // TRƯỚC callback của Spatie (gắn lúc boot): callback đầu tiên trả khác null sẽ quyết định kết quả.
        $this->callAfterResolving(GateContract::class, function (GateContract $gate): void {
            $gate->before(fn ($user, $ability) => Features::blocks($ability) ? false : null);
        });

        // Module nào có <Ten>ServiceProvider riêng thì đăng ký luôn
        foreach (glob(app_path('Modules').'/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $name = basename($dir);
            $provider = "App\\Modules\\{$name}\\{$name}ServiceProvider";

            if ($name !== 'Core' && class_exists($provider)) {
                $this->app->register($provider);
            }
        }
    }

    public function boot(): void
    {
        // Quản trị viên luôn có mọi quyền (kể cả quyền của module thêm sau này)
        Gate::before(fn ($user) => method_exists($user, 'hasRole') && $user->hasRole('admin') ? true : null);

        // Sao lưu, dữ liệu mẫu, xóa dữ liệu (Hệ thống → Dữ liệu): chỉ quản trị viên. Là cổng chứ không phải quyền nên không gán được cho vai trò khác
        Gate::define('data.manage', fn ($user) => $user->hasRole('admin'));
        // Đổi loại cửa hàng, bật / tắt tính năng: cũng chỉ quản trị viên
        Gate::define('features.manage', fn ($user) => $user->hasRole('admin'));

        // Đặt lại mật khẩu thì thoát mọi máy: ghi dấu đăng nhập vào phiên mỗi lần đăng nhập (xem LoginStamp)
        Event::listen(Login::class, fn (Login $e) => LoginStamp::remember($e->guard, $e->user));

        foreach ($this->app->make(ModuleRegistry::class)->modules() as $module) {
            $migrations = $module['path'].'/Database/migrations';
            if (is_dir($migrations)) {
                $this->loadMigrationsFrom($migrations);
            }

            $routes = $module['path'].'/routes.php';
            if (is_file($routes) && ! $this->app->routesAreCached()) {
                Route::middleware('web')->group($routes);
            }
        }

        $this->commands([SyncCommand::class, NotifyCommand::class]);
    }
}
