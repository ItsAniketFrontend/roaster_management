<?php

declare(strict_types=1);

namespace App\Rostering\Data;

use App\Models\Shift;
use Carbon\CarbonImmutable;

/**
 * A shift as the rules see it. Times are UTC instants; `date` is the
 * branch-local roster date it belongs to. `id` is null for a shift not saved yet.
 */
final readonly class ShiftData
{
    public function __construct(
        public ?int $id,
        public int $employeeId,
        public int $branchId,
        public string $date,
        public ?CarbonImmutable $start,
        public ?CarbonImmutable $end,
        public int $breakMinutes = 0,
        public bool $isDuty = false,
        public ?string $dutyLabel = null,
        public ?string $note = null,
    ) {}

    public static function fromModel(Shift $shift): self
    {
        return new self(
            id: $shift->id,
            employeeId: (int) $shift->employee_id,
            branchId: $shift->branch_id,
            date: $shift->roster_date->toDateString(),
            start: $shift->starts_at?->toImmutable(),
            end: $shift->ends_at?->toImmutable(),
            breakMinutes: $shift->break_minutes,
            isDuty: $shift->isDuty(),
            dutyLabel: $shift->duty_label,
            note: $shift->note,
        );
    }

    public function isTimed(): bool
    {
        return ! $this->isDuty && $this->start !== null && $this->end !== null;
    }

    public function paidHours(): float
    {
        if (! $this->isTimed()) {
            return 0.0;
        }

        return max(0, $this->minutes() - $this->breakMinutes) / 60;
    }

    /** Length in minutes, break included. */
    public function minutes(): int
    {
        return $this->isTimed() ? (int) $this->start?->diffInMinutes($this->end, false) : 0;
    }

    public function overlaps(self $other): bool
    {
        return $this->isTimed() && $other->isTimed()
            && $this->start < $other->end && $this->end > $other->start;
    }

    /** Minutes from local midnight of the roster date to the start (may pass 1440 overnight). */
    public function localStart(string $timezone): int
    {
        return $this->start === null ? 0 : self::minutesFromMidnight($this->start, $this->date, $timezone);
    }

    public function localEnd(string $timezone): int
    {
        return $this->end === null ? 0 : self::minutesFromMidnight($this->end, $this->date, $timezone);
    }

    public static function minutesFromMidnight(CarbonImmutable $instant, string $date, string $timezone): int
    {
        $midnight = CarbonImmutable::parse($date, $timezone)->startOfDay();

        return (int) $midnight->diffInMinutes($instant, false);
    }

    /** UTC instant for a local roster date plus minutes from its midnight. */
    public static function instant(string $date, int $minutes, string $timezone): CarbonImmutable
    {
        return CarbonImmutable::parse($date, $timezone)->startOfDay()->addMinutes($minutes)->utc();
    }
}
