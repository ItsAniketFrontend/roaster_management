<?php

declare(strict_types=1);

namespace App\Rostering;

use Carbon\CarbonImmutable;

final class Week
{
    /** The first day of the roster week containing $date (week start set per company; 1 = Monday). */
    public static function start(string $date, int $weekStartsOn = 1): string
    {
        $day = CarbonImmutable::parse($date);
        $back = ($day->dayOfWeekIso - $weekStartsOn + 7) % 7;

        return $day->subDays($back)->toDateString();
    }

    /** Today in the given time zone. */
    public static function today(string $timezone): string
    {
        return CarbonImmutable::now($timezone)->toDateString();
    }
}
