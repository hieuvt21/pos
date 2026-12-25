<?php

namespace App\Modules\Tasks;

use App\Modules\Sales\Contracts\AssignsTasks;
use App\Modules\Tasks\Support\SaleTaskAssigner;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class TasksServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Màn Bán hàng chỉ định nhân viên thực hiện thì tạo luôn việc
        $this->app->bind(AssignsTasks::class, SaleTaskAssigner::class);
    }

    public function boot(): void
    {
        // Vào trang Công việc và Nhật ký: có một trong ba quyền (thấy việc nào thì TaskAccess lọc)
        Gate::define('tasks.access', fn ($user) => $user->can('tasks.work') || $user->can('tasks.assign') || $user->can('tasks.view'));
    }
}
