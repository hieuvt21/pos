<?php

namespace App\Modules\Appointments\Support;

use App\Modules\Core\Contracts\WipesData;
use Illuminate\Support\Facades\DB;

class AppointmentWipe implements WipesData
{
    public function counts(string $set): array
    {
        return ['lịch hẹn' => DB::table('appointments')->count()];
    }

    public function wipe(string $set): array
    {
        DB::table('appointment_items')->delete();
        DB::table('appointments')->delete();

        return [];
    }
}
