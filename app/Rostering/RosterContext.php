<?php

declare(strict_types=1);

namespace App\Rostering;

use App\Rostering\Data\EmployeeSchedule;
use Carbon\CarbonImmutable;

/**
 * Everything the rules need for one branch's week: its settings, trading
 * hours, and the schedules of the people on its roster (their shifts at
 * every branch, from the day before the week to the day after).
 */
final class RosterContext
{
    /**
     * @param  array<int, EmployeeSchedule>  $employees  keyed by employee id
     * @param  array<int, string>  $branchLabels  branch id => code (or name)
     */
    public function __construct(
        public readonly int $branchId,
        public readonly string $timezone,
        public readonly string $weekStart,
        public readonly int $minStaff,
        public readonly float $minRestHours,
        public readonly TradingHours $tradingHours,
        public array $employees,
        public readonly array $branchLabels = [],
    ) {}

    /** @return list<string> the seven local dates of the week */
    public function dates(): array
    {
        $start = CarbonImmutable::parse($this->weekStart);

        return array_map(fn (int $day): string => $start->addDays($day)->toDateString(), range(0, 6));
    }

    public function inWeek(string $date): bool
    {
        return in_array($date, $this->dates(), true);
    }

    public function branchLabel(int $branchId): string
    {
        return $this->branchLabels[$branchId] ?? 'another branch';
    }
}
