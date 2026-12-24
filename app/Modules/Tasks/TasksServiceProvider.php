<?php

namespace App\Modules\Tasks;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class TasksServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Vào trang Công việc và Nhật ký: có một trong ba quyền (thấy việc nào thì TaskAccess lọc)
        Gate::define('tasks.access', fn ($user) => $user->can('tasks.work') || $user->can('tasks.assign') || $user->can('tasks.view'));
    }
}
