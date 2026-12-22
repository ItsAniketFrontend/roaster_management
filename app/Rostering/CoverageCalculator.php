<?php

declare(strict_types=1);

namespace App\Rostering;

/**
 * Staff on the floor per 30-minute slot of trading hours, and the
 * short-staffed periods (BUSINESS_RULES.md, "Coverage"). Counts only the
 * branch's own timed shifts; duties add no staff.
 */
final class CoverageCalculator
{
    public const int SLOT_MINUTES = 30;

    /**
     * @return array<string, array{date: string, closed: bool, slots: list<array{start: int, count: int}>, periods: list<array{date: string, from: int, to: int, short: int}>}>
     */
    public function forWeek(RosterContext $context): array
    {
        $result = [];

        foreach ($context->dates() as $date) {
            $result[$date] = $this->forDate($context, $date);
        }

        return $result;
    }

    /**
     * @return array{date: string, closed: bool, slots: list<array{start: int, count: int}>, periods: list<array{date: string, from: int, to: int, short: int}>}
     */
    public function forDate(RosterContext $context, string $date): array
    {
        $hours = $context->tradingHours->forDate($date);

        if ($hours === null) {
            return ['date' => $date, 'closed' => true, 'slots' => [], 'periods' => []];
        }

        $spans = [];

        foreach ($context->employees as $person) {
            foreach ($person->shifts as $shift) {
                if ($shift->date === $date && $shift->branchId === $context->branchId && $shift->isTimed()) {
                    $spans[] = [$shift->localStart($context->timezone), $shift->localEnd($context->timezone)];
                }
            }
        }

        $slots = [];
        $periods = [];
        $current = null;

        for ($start = $hours['open']; $start + self::SLOT_MINUTES <= $hours['close']; $start += self::SLOT_MINUTES) {
            $count = count(array_filter($spans, fn (array $span): bool => $span[0] <= $start && $span[1] >= $start + self::SLOT_MINUTES));
            $slots[] = ['start' => $start, 'count' => $count];
            $short = $context->minStaff - $count;

            if ($short > 0) {
                if ($current !== null && $current['to'] === $start) {
                    $current['to'] = $start + self::SLOT_MINUTES;
                    $current['short'] = max($current['short'], $short);
                } else {
                    if ($current !== null) {
                        $periods[] = $current;
                    }

                    $current = ['date' => $date, 'from' => $start, 'to' => $start + self::SLOT_MINUTES, 'short' => $short];
                }
            } elseif ($current !== null) {
                $periods[] = $current;
                $current = null;
            }
        }

        if ($current !== null) {
            $periods[] = $current;
        }

        return ['date' => $date, 'closed' => false, 'slots' => $slots, 'periods' => $periods];
    }
}
