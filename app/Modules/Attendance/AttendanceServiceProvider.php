<?php

namespace App\Modules\Attendance;

use App\Modules\Attendance\Support\AttendanceSettings;
use App\Modules\Attendance\Support\PetSettings;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AttendanceServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Xem chấm công của mọi người: có quyền xem, hoặc cửa hàng cho phép nhân viên xem của nhau
        Gate::define('attendance.board', fn ($user) => $user->can('attendance.view')
            || (AttendanceSettings::get()['allow_view_others'] && $user->can('attendance.checkin')));

        // Vườn thú (game nuôi thú): game đang bật và có quyền chấm công
        Gate::define('attendance.garden', fn ($user) => $user->can('attendance.checkin') && PetSettings::get()['enabled']);
    }
}
