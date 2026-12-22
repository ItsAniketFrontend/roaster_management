<?php

declare(strict_types=1);

namespace App\Enums;

/** A timed shift has hours; a duty is an all-day labelled assignment with none (BUSINESS_RULES.md). */
enum ShiftKind: string
{
    case Timed = 'timed';
    case Duty = 'duty';
}
