<?php

declare(strict_types=1);

namespace App\Rostering;

use App\Enums\IssueCode;
use App\Enums\TimeOffKind;
use App\Rostering\Data\EmployeeSchedule;
use App\Rostering\Data\ShiftData;

/**
 * The checks on shifts (BUSINESS_RULES.md, "Checks on shifts"). OVERLAP,
 * DOUBLE_SHIFT, SHORT_REST and OVER_MAX_HOURS count the person's shifts at
 * every branch.
 */
final class ShiftValidator
{
    private const int MAX_SHIFT_MINUTES = 16 * 60;

    private const int TRADING_SLACK_MINUTES = 120;

    /**
     * Every issue for one shift about to be saved, blocking ones first.
     *
     * @return list<Issue>
     */
    public function checkShift(ShiftData $shift, RosterContext $context): array
    {
        $person = $context->employees[$shift->employeeId] ?? null;

        if ($person === null) {
            return [];
        }

        if ($person->archived) {
            return [$this->issue(IssueCode::ArchivedEmployee, "{$person->name} is archived and can't be rostered", $shift)];
        }

        $issues = [];

        if (! $shift->isDuty) {
            $minutes = $shift->minutes();

            if ($shift->start === null || $shift->end === null || $minutes <= 0) {
                return [$this->issue(IssueCode::InvalidTimes, 'End time must be after the start time', $shift)];
            }

            if ($minutes > self::MAX_SHIFT_MINUTES) {
                return [$this->issue(IssueCode::InvalidTimes, 'A shift can be at most 16 hours long', $shift)];
            }
        }

        $others = $person->otherShifts($shift->id);

        foreach ($others as $other) {
            if ($shift->overlaps($other)) {
                $issues[] = $this->issue(IssueCode::Overlap, sprintf(
                    "Overlaps %s's %s shift at %s",
                    $person->firstName(),
                    Format::range($other->localStart($context->timezone), $other->localEnd($context->timezone)),
                    $context->branchLabel($other->branchId),
                ), $shift);
            }
        }

        $sameDay = array_filter($others, fn (ShiftData $other): bool => $other->date === $shift->date);

        if ($sameDay !== []) {
            $issues[] = $this->doubleShift($person, $shift, count($sameDay) + 1);
        }

        array_push($issues, ...$this->dayIssues($person, $shift));

        if ($shift->isTimed()) {
            $previous = $this->previousTimed($others, $shift);
            $next = $this->nextTimed($others, $shift);

            if ($previous !== null && ($rest = $this->restHours($previous, $shift)) < $context->minRestHours) {
                $issues[] = $this->shortRest($person, $shift, $rest, $shift->date);
            }

            if ($next !== null && ($rest = $this->restHours($shift, $next)) < $context->minRestHours) {
                $issues[] = $this->shortRest($person, $shift, $rest, $next->date);
            }

            if ($shift->branchId === $context->branchId) {
                array_push($issues, ...$this->tradingIssues($shift, $context));
            }
        }

        if ($person->maxHours !== null && $context->inWeek($shift->date)) {
            $total = $person->paidHours($context->dates(), $shift->id) + $shift->paidHours();

            if ($total > $person->maxHours) {
                $issues[] = $this->overMax($person, $total, $context->weekStart, $shift->date);
            }
        }

        usort($issues, fn (Issue $a, Issue $b): int => (int) $b->blocks() <=> (int) $a->blocks());

        return $issues;
    }

    /**
     * The warnings listed on one branch's roster for its week.
     *
     * @return list<Issue>
     */
    public function checkWeek(RosterContext $context): array
    {
        $issues = [];
        $dates = $context->dates();

        foreach ($context->employees as $person) {
            $mine = array_values(array_filter(
                $person->shifts,
                fn (ShiftData $shift): bool => $shift->branchId === $context->branchId && in_array($shift->date, $dates, true),
            ));

            foreach ($mine as $shift) {
                array_push($issues, ...$this->dayIssues($person, $shift));

                if (! $shift->isTimed()) {
                    continue;
                }

                $previous = $this->previousTimed($person->otherShifts($shift->id), $shift);

                if ($previous !== null && ($rest = $this->restHours($previous, $shift)) < $context->minRestHours) {
                    $issues[] = $this->shortRest($person, $shift, $rest, $shift->date);
                }

                array_push($issues, ...$this->tradingIssues($shift, $context));
            }

            // Two or more shifts on one day: reported on the last of this branch's shifts that day.
            foreach ($dates as $date) {
                $day = array_values(array_filter($person->shifts, fn (ShiftData $shift): bool => $shift->date === $date));
                $here = array_values(array_filter($day, fn (ShiftData $shift): bool => $shift->branchId === $context->branchId));

                if (count($day) > 1 && $here !== []) {
                    $issues[] = $this->doubleShift($person, $here[count($here) - 1], count($day));
                }
            }

            if ($person->maxHours !== null && $mine !== []) {
                $total = $person->paidHours($dates);

                if ($total > $person->maxHours) {
                    $issues[] = $this->overMax($person, $total, $context->weekStart, null);
                }
            }
        }

        usort($issues, fn (Issue $a, Issue $b): int => [$a->date ?? '9999', $a->employeeId] <=> [$b->date ?? '9999', $b->employeeId]);

        return $issues;
    }

    /** @return list<Issue> leave and time off on the shift's day */
    private function dayIssues(EmployeeSchedule $person, ShiftData $shift): array
    {
        $issues = [];
        $leave = $person->approvedLeaveOn($shift->date);

        if ($leave !== null) {
            $issues[] = $this->issue(IssueCode::OnLeave, sprintf(
                '%s is on %s leave but rostered on %s',
                $person->name,
                strtolower($leave->typeName),
                Format::day($shift->date),
            ), $shift);
        }

        $timeOff = $person->timeOff[$shift->date] ?? null;

        if ($timeOff !== null) {
            $issues[] = $this->issue(IssueCode::Unavailable, sprintf(
                '%s is %s but rostered on %s',
                $person->name,
                $timeOff === TimeOffKind::DayOff ? 'on a day off' : 'marked unavailable',
                Format::day($shift->date),
            ), $shift);
        }

        return $issues;
    }

    /** @return list<Issue> */
    private function tradingIssues(ShiftData $shift, RosterContext $context): array
    {
        $hours = $context->tradingHours->forDate($shift->date);

        if ($hours === null) {
            return [];
        }

        $start = $shift->localStart($context->timezone);
        $end = $shift->localEnd($context->timezone);
        $issues = [];

        if ($hours['open'] - $start > self::TRADING_SLACK_MINUTES) {
            $issues[] = $this->issue(IssueCode::OutsideTrading, sprintf('Shift starts %s before opening', Format::hours(($hours['open'] - $start) / 60)), $shift);
        }

        if ($end - $hours['close'] > self::TRADING_SLACK_MINUTES) {
            $issues[] = $this->issue(IssueCode::OutsideTrading, sprintf('Shift ends %s after closing', Format::hours(($end - $hours['close']) / 60)), $shift);
        }

        return $issues;
    }

    /** @param  list<ShiftData>  $others */
    private function previousTimed(array $others, ShiftData $shift): ?ShiftData
    {
        $previous = null;

        foreach ($others as $other) {
            if ($other->isTimed() && $other->date < $shift->date && $other->end <= $shift->start
                && ($previous === null || $other->end > $previous->end)) {
                $previous = $other;
            }
        }

        return $previous;
    }

    /** @param  list<ShiftData>  $others */
    private function nextTimed(array $others, ShiftData $shift): ?ShiftData
    {
        $next = null;

        foreach ($others as $other) {
            if ($other->isTimed() && $other->date > $shift->date && $other->start >= $shift->end
                && ($next === null || $other->start < $next->start)) {
                $next = $other;
            }
        }

        return $next;
    }

    private function restHours(ShiftData $earlier, ShiftData $later): float
    {
        return (float) $earlier->end?->diffInMinutes($later->start, false) / 60;
    }

    private function doubleShift(EmployeeSchedule $person, ShiftData $shift, int $count): Issue
    {
        return $this->issue(IssueCode::DoubleShift, sprintf('%s has %d shifts on %s', $person->name, $count, Format::day($shift->date)), $shift);
    }

    private function shortRest(EmployeeSchedule $person, ShiftData $shift, float $rest, string $before): Issue
    {
        return $this->issue(IssueCode::ShortRest, sprintf(
            '%s gets only %s rest before %s',
            $person->name,
            Format::hours($rest),
            Format::day($before),
        ), $shift);
    }

    private function overMax(EmployeeSchedule $person, float $total, string $weekStart, ?string $date): Issue
    {
        return new Issue(IssueCode::OverMaxHours, sprintf(
            '%s: %s in week of %s, %s over the %s limit',
            $person->name,
            Format::hours($total),
            Format::shortDate($weekStart),
            Format::hours($total - (float) $person->maxHours),
            Format::hours((float) $person->maxHours),
        ), null, $person->id, $date);
    }

    private function issue(IssueCode $code, string $message, ShiftData $shift): Issue
    {
        return new Issue($code, $message, $shift->id, $shift->employeeId, $shift->date);
    }
}
