<?php

declare(strict_types=1);

namespace App\Enums;

/** Days a manager marks on the roster. */
enum TimeOffKind: string
{
    case DayOff = 'day_off';
    case Unavailable = 'unavailable';

    public function label(): string
    {
        return match ($this) {
            self::DayOff => 'Day off',
            self::Unavailable => 'Unavailable',
        };
    }
}
