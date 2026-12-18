<?php

namespace App\Modules\Attendance\Support;

use App\Modules\Core\Contracts\WipesData;
use Illuminate\Support\Facades\DB;

/** Xóa lượt chấm, yêu cầu sửa, chốt công, thú và cây; giữ ca làm, ngày lễ, cài đặt chung và cài đặt từng người. */
class AttendanceWipe implements WipesData
{
    public function counts(string $set): array
    {
        return [
            'lượt chấm công' => DB::table('attendance_records')->count(),
            'yêu cầu sửa công' => DB::table('attendance_requests')->count(),
            'lần chốt công' => DB::table('attendance_locks')->count(),
            'cây may mắn' => DB::table('attendance_pet_trees')->count(),
        ];
    }

    public function wipe(string $set): array
    {
        foreach ([
            'attendance_requests', 'attendance_records', 'attendance_locks',
            'attendance_pet_marks', 'attendance_pet_picks', 'attendance_pet_trees', 'attendance_pet_months',
        ] as $table) {
            DB::table($table)->delete();
        }

        return [];
    }
}
