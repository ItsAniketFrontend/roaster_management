<?php

declare(strict_types=1);

namespace App\Rostering\Data;

use App\Enums\TimeOffKind;

/** One person's shifts around the roster week (every branch), days off and leave. */
final class EmployeeSchedule
{
    /**
     * @param  list<ShiftData>  $shifts  sorted by date and start
     * @param  array<string, TimeOffKind>  $timeOff  keyed by date
     * @param  list<LeavePeriod>  $leave
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly ?float $maxHours,
        public readonly float $hourlyRate,
        public readonly bool $archived,
        public array $shifts = [],
        public array $timeOff = [],
        public array $leave = [],
    ) {}

    public function firstName(): string
    {
        return explode(' ', $this->name)[0];
    }

    public function approvedLeaveOn(string $date): ?LeavePeriod
    {
        foreach ($this->leave as $period) {
            if ($period->approved && $period->covers($date)) {
                return $period;
            }
        }

        return null;
    }

    public function pendingLeaveOn(string $date): ?LeavePeriod
    {
        foreach ($this->leave as $period) {
            if (! $period->approved && $period->covers($date)) {
                return $period;
            }
        }

        return null;
    }

    /**
     * Shifts other than the given one.
     *
     * @return list<ShiftData>
     */
    public function otherShifts(?int $exceptId): array
    {
        return array_values(array_filter(
            $this->shifts,
            fn (ShiftData $shift): bool => $exceptId === null || $shift->id !== $exceptId,
        ));
    }

    /**
     * Paid hours across every branch for the given dates.
     *
     * @param  list<string>  $dates
     */
    public function paidHours(array $dates, ?int $exceptId = null): float
    {
        return array_sum(array_map(
            fn (ShiftData $shift): float => in_array($shift->date, $dates, true) ? $shift->paidHours() : 0.0,
            $this->otherShifts($exceptId),
        ));
    }
}
