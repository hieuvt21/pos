<?php

namespace App\Modules\Core\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/** Sinh nhật theo giờ Việt Nam. Người sinh 29/2: năm không nhuận tính là 28/2. */
final class Birthday
{
    public const TZ = 'Asia/Ho_Chi_Minh';

    public static function isToday(?CarbonInterface $birth, ?CarbonInterface $now = null): bool
    {
        if (! $birth) {
            return false;
        }
        $today = ($now ? Carbon::instance($now) : Carbon::now())->setTimezone(self::TZ);
        $md = $birth->format('m-d');
        if ($md === '02-29' && ! $today->isLeapYear()) {
            $md = '02-28';
        }

        return $today->format('m-d') === $md;
    }
}
