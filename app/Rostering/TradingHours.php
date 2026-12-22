<?php

declare(strict_types=1);

namespace App\Rostering;

use App\Models\Holiday;
use App\Models\TradingHour;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * When a branch is open on a date, in minutes from local midnight. A
 * holiday's own hours replace the weekday's; a holiday with no hours and not
 * closed is a label only (BUSINESS_RULES.md, "Trading hours").
 */
final class TradingHours
{
    /**
     * @param  array<int, array{open: int, close: int}|null>  $weekdays  1 = Monday … 7 = Sunday; null = closed
     * @param  array<string, array{name: string, hours: array{open: int, close: int}|null, closed: bool}>  $holidays
     */
    public function __construct(
        private readonly array $weekdays,
        private readonly array $holidays = [],
    ) {}

    /**
     * @param  Collection<int, TradingHour>  $tradingHours
     * @param  Collection<int, Holiday>  $holidays  for this branch or company-wide
     */
    public static function fromModels(Collection $tradingHours, Collection $holidays): self
    {
        $weekdays = [];

        foreach ($tradingHours as $row) {
            $weekdays[$row->weekday] = $row->is_closed || $row->opens_at === null || $row->closes_at === null
                ? null
                : self::span($row->opens_at, $row->closes_at);
        }

        $byDate = [];

        // Company-wide first, so a branch's own holiday on the same date wins.
        foreach ($holidays->sortBy(fn (Holiday $holiday): int => $holiday->branch_id === null ? 0 : 1) as $holiday) {
            $byDate[$holiday->date->toDateString()] = [
                'name' => $holiday->name,
                'closed' => $holiday->is_closed,
                'hours' => $holiday->opens_at !== null && $holiday->closes_at !== null
                    ? self::span($holiday->opens_at, $holiday->closes_at)
                    : null,
            ];
        }

        return new self($weekdays, $byDate);
    }

    /** @return array{open: int, close: int} */
    private static function span(string $opens, string $closes): array
    {
        $open = Format::toMinutes($opens);
        $close = Format::toMinutes($closes);

        // Trading past midnight.
        if ($close <= $open) {
            $close += 1440;
        }

        return ['open' => $open, 'close' => $close];
    }

    /** @return array{open: int, close: int}|null  null when closed */
    public function forDate(string $date): ?array
    {
        $holiday = $this->holidays[$date] ?? null;

        if ($holiday !== null) {
            if ($holiday['closed']) {
                return null;
            }

            if ($holiday['hours'] !== null) {
                return $holiday['hours'];
            }
        }

        $weekday = CarbonImmutable::parse($date)->dayOfWeekIso;

        return $this->weekdays[$weekday] ?? null;
    }

    public function holidayName(string $date): ?string
    {
        return $this->holidays[$date]['name'] ?? null;
    }

    /** "9am–10pm" or "Closed" */
    public function label(string $date): string
    {
        $hours = $this->forDate($date);

        return $hours === null ? 'Closed' : Format::range($hours['open'], $hours['close']);
    }
}
