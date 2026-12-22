<?php

declare(strict_types=1);

namespace App\Enums;

/** Checks on shifts (BUSINESS_RULES.md, "Checks on shifts"). */
enum IssueCode: string
{
    case InvalidTimes = 'INVALID_TIMES';
    case Overlap = 'OVERLAP';
    case DoubleShift = 'DOUBLE_SHIFT';
    case OnLeave = 'ON_LEAVE';
    case Unavailable = 'UNAVAILABLE';
    case ShortRest = 'SHORT_REST';
    case OverMaxHours = 'OVER_MAX_HOURS';
    case OutsideTrading = 'OUTSIDE_TRADING';
    case ArchivedEmployee = 'ARCHIVED_EMPLOYEE';

    public function severity(): Severity
    {
        return match ($this) {
            self::InvalidTimes, self::Overlap, self::ArchivedEmployee => Severity::Block,
            default => Severity::Warn,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::InvalidTimes => 'Invalid times',
            self::Overlap => 'Overlap',
            self::DoubleShift => 'Double shift',
            self::OnLeave => 'On leave',
            self::Unavailable => 'Unavailable',
            self::ShortRest => 'Short rest',
            self::OverMaxHours => 'Over max hours',
            self::OutsideTrading => 'Outside trading hours',
            self::ArchivedEmployee => 'Archived',
        };
    }
}
