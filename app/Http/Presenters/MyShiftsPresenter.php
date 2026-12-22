<?php

declare(strict_types=1);

namespace App\Http\Presenters;

use App\Enums\RequestStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Roster;
use App\Models\TimeOff;
use App\Rostering\Data\ShiftData;
use App\Rostering\Format;
use App\Rostering\Week;
use Carbon\CarbonImmutable;

/**
 * The employee app's home: this week and next, from published snapshots only,
 * so staff never see a draft. Times are in each shift's branch time zone.
 */
final class MyShiftsPresenter
{
    /** @return array<string, mixed> */
    public function present(Employee $employee): array
    {
        $branches = $employee->branches()->orderByDesc('branch_employee.is_primary')->get(['branches.id', 'name', 'code', 'timezone']);
        $timezone = $branches->first()->timezone ?? 'UTC';
        $weekStartsOn = (int) (Company::query()->whereKey($employee->company_id)->value('week_starts_on') ?? 1);
        $now = CarbonImmutable::now($timezone);
        $today = $now->toDateString();
        $starts = [Week::start($today, $weekStartsOn), CarbonImmutable::parse(Week::start($today, $weekStartsOn))->addWeek()->toDateString()];
        $end = CarbonImmutable::parse($starts[1])->addDays(6)->toDateString();

        $rosters = Roster::query()
            ->whereIn('branch_id', $branches->pluck('id'))
            ->whereIn('week_start', $starts)
            ->whereNotNull('published_at')
            ->with('latestSnapshot')
            ->get(['id', 'branch_id', 'week_start', 'published_at']);

        /** @var array<string, list<array<string, mixed>>> $byDate */
        $byDate = [];
        $published = [];

        foreach ($rosters as $roster) {
            $published[$roster->week_start->toDateString()] = true;
            $branch = $branches->firstWhere('id', $roster->branch_id);

            foreach ($roster->latestSnapshot->shifts ?? [] as $row) {
                if ($row['employee_id'] !== $employee->id || ! $branch instanceof Branch) {
                    continue;
                }

                $byDate[$row['roster_date']][] = $this->shift($row, $branch, $branches->count() > 1);
            }
        }

        $leave = LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->where('status', RequestStatus::Approved->value)
            ->where('starts_on', '<=', $end)
            ->where('ends_on', '>=', $starts[0])
            ->with('leaveType:id,name')
            ->get(['id', 'leave_type_id', 'starts_on', 'ends_on']);
        $off = TimeOff::query()
            ->where('employee_id', $employee->id)
            ->whereBetween('date', [$starts[0], $end])
            ->get(['id', 'date', 'kind'])
            ->keyBy(fn (TimeOff $t): string => $t->date->toDateString());

        $weeks = [];
        $next = null;
        $hoursThisWeek = 0.0;

        foreach ($starts as $i => $start) {
            $days = [];

            for ($d = 0; $d < 7; $d++) {
                $date = CarbonImmutable::parse($start)->addDays($d)->toDateString();
                $shifts = $byDate[$date] ?? [];
                usort($shifts, fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);
                $onLeave = $leave->first(fn (LeaveRequest $l): bool => $l->starts_on->toDateString() <= $date && $l->ends_on->toDateString() >= $date);

                foreach ($shifts as $shift) {
                    if ($i === 0) {
                        $hoursThisWeek += $shift['paid'];
                    }

                    if ($next === null && ($date > $today || ($date === $today && $shift['endMinutes'] > $now->hour * 60 + $now->minute))) {
                        $next = [...$shift, 'when' => $date === $today ? 'Today' : ($date === $now->addDay()->toDateString() ? 'Tomorrow' : Format::day($date))];
                    }
                }

                $days[] = [
                    'date' => $date,
                    'weekday' => CarbonImmutable::parse($date)->format('D'),
                    'day' => CarbonImmutable::parse($date)->day,
                    'isToday' => $date === $today,
                    'isPast' => $date < $today,
                    'shifts' => array_map(fn (array $s): array => array_diff_key($s, ['sort' => 0, 'paid' => 0, 'endMinutes' => 0]), $shifts),
                    'note' => $onLeave !== null ? "{$onLeave->leaveType->name} leave" : (isset($off[$date]) ? $off[$date]->kind->label() : null),
                ];
            }

            $weeks[] = [
                'title' => $i === 0 ? 'This week' : 'Next week',
                'label' => Format::shortDate($start).' – '.Format::shortDate(CarbonImmutable::parse($start)->addDays(6)->toDateString()),
                'published' => isset($published[$start]),
                'days' => $days,
            ];
        }

        return [
            'me' => ['name' => $employee->display_name, 'firstName' => $employee->first_name],
            'hoursThisWeek' => Format::hours($hoursThisWeek),
            'next' => $next !== null ? array_diff_key($next, ['sort' => 0, 'paid' => 0, 'endMinutes' => 0]) : null,
            'weeks' => $weeks,
        ];
    }

    /**
     * @param  array{kind: string, roster_date: string, starts_at: string|null, ends_at: string|null, break_minutes: int, duty_label: string|null, note: string|null}  $row
     * @return array<string, mixed>
     */
    private function shift(array $row, Branch $branch, bool $showBranch): array
    {
        $base = ['branch' => $showBranch ? ($branch->code ?? $branch->name) : null, 'note' => $row['note'], 'breakMinutes' => $row['break_minutes']];

        if ($row['starts_at'] === null || $row['ends_at'] === null) {
            return [...$base, 'label' => $row['duty_label'] ?? 'Duty', 'detail' => 'All-day duty', 'band' => 'duty', 'sort' => -1, 'paid' => 0.0, 'endMinutes' => 1440];
        }

        $start = ShiftData::minutesFromMidnight(CarbonImmutable::parse($row['starts_at']), $row['roster_date'], $branch->timezone);
        $end = ShiftData::minutesFromMidnight(CarbonImmutable::parse($row['ends_at']), $row['roster_date'], $branch->timezone);
        $paid = max(0, $end - $start - $row['break_minutes']) / 60;

        return [
            ...$base,
            'label' => Format::range($start, $end),
            'detail' => Format::hours($paid).($row['break_minutes'] > 0 ? " · {$row['break_minutes']} min break" : ''),
            'band' => $start < 600 ? 'morning' : ($start < 900 ? 'midday' : 'evening'),
            'sort' => $start,
            'paid' => $paid,
            'endMinutes' => $end,
        ];
    }
}
