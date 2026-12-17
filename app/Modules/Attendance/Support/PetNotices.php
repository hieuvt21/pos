<?php

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Models\PetMark;
use App\Modules\Attendance\Services\PetGame;
use App\Modules\Core\Support\NotifyScheduler;
use Carbon\CarbonInterface;

/** Việc theo giờ của game nuôi thú (khai ở module.php `schedules`): mỗi sáng báo thú ốm / chết do vắng hôm qua. */
final class PetNotices
{
    public const TIME = '07:00';

    public static function run(CarbonInterface $now): void
    {
        if (! PetSettings::get()['enabled'] || ! NotifyScheduler::due(self::TIME, $now)) {
            return;
        }
        if (! NotifyScheduler::once('attendance.pet:'.$now->toDateString())) {
            return;
        }
        $game = app(PetGame::class);
        foreach ($game->players() as $p) {
            $game->check($p['id']);
        }
        PetMark::where('month', '<', $now->copy()->subMonthsNoOverflow(2)->format('Y-m'))->delete();
    }
}
