<?php

declare(strict_types=1);

namespace App\Rostering;

use Carbon\CarbonImmutable;

/** Wording used in issue messages and the roster, matching the prototype ("8:30am–3:30pm", "Sat 26 Dec"). */
final class Format
{
    /** Minutes from local midnight (may pass 24h) as "8:30am". */
    public static function time(int $minutes): string
    {
        $minutes = (($minutes % 1440) + 1440) % 1440;
        $hour = intdiv($minutes, 60);
        $minute = $minutes % 60;
        $suffix = $hour < 12 ? 'am' : 'pm';
        $hour12 = $hour % 12 === 0 ? 12 : $hour % 12;

        return $hour12.($minute > 0 ? sprintf(':%02d', $minute) : '').$suffix;
    }

    public static function range(int $from, int $to): string
    {
        return self::time($from).'–'.self::time($to);
    }

    /** "Sat 26 Dec" */
    public static function day(string $date): string
    {
        return CarbonImmutable::parse($date)->format('D j M');
    }

    /** "26 Dec" */
    public static function shortDate(string $date): string
    {
        return CarbonImmutable::parse($date)->format('j M');
    }

    /** "9h", "56.5h" */
    public static function hours(float $hours): string
    {
        return rtrim(rtrim(number_format(round($hours, 1), 1, '.', ''), '0'), '.').'h';
    }

    /** "HH:MM" for form inputs. */
    public static function clock(int $minutes): string
    {
        $minutes = (($minutes % 1440) + 1440) % 1440;

        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /** "HH:MM[:SS]" to minutes from midnight. */
    public static function toMinutes(string $clock): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $clock) + [1 => 0]);

        return $hours * 60 + $minutes;
    }
}
