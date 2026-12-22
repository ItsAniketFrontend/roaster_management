<?php

declare(strict_types=1);

namespace App\Http\Presenters;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\Roster;
use App\Models\ShiftTemplate;
use App\Models\TimeOff;
use App\Models\User;
use App\Rostering\CoverageCalculator;
use App\Rostering\Data\ShiftData;
use App\Rostering\Format;
use App\Rostering\Issue;
use App\Rostering\RosterContext;
use App\Rostering\RosterContextLoader;
use App\Rostering\ShiftValidator;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Closure;

/**
 * The roster page's props: only what the grid shows, in branch-local time.
 */
final class RosterWeekPresenter
{
    /** Props computed from the week's roster context; the page reloads these after a change. */
    public const array GRID_KEYS = ['days', 'employees', 'shifts', 'timeOff', 'leave', 'issues', 'coverage', 'templates', 'summary', 'minStaff'];

    public function __construct(
        private readonly RosterContextLoader $loader,
        private readonly ShiftValidator $validator,
        private readonly CoverageCalculator $coverage,
    ) {}

    /**
     * Props for the page. `branch`, `week`, `roster` and `can` are cheap and always sent;
     * the grid is computed once, only when a key of it is asked for, so the
     * 20-second poll (`only: ['roster']`) costs one small query.
     *
     * @return array<string, mixed>
     */
    public function present(Branch $branch, string $weekStart, User $user): array
    {
        $branch->loadMissing('company');
        $roster = Roster::query()->where('branch_id', $branch->id)->where('week_start', $weekStart)->first(['id', 'status', 'version', 'revision']);
        $grid = null;
        $full = function () use (&$grid, $branch, $weekStart): array {
            return $grid ??= $this->grid($branch, $weekStart);
        };
        $lazy = fn (string $key): Closure => fn (): mixed => $full()[$key];

        return [
            'branch' => ['id' => $branch->id, 'name' => $branch->name, 'code' => $branch->code, 'timezone' => $branch->timezone],
            'branches' => fn (): array => $this->branches($user),
            'week' => [
                'start' => $weekStart,
                'previous' => CarbonImmutable::parse($weekStart)->subWeek()->toDateString(),
                'next' => CarbonImmutable::parse($weekStart)->addWeek()->toDateString(),
                'label' => $this->weekLabel($weekStart),
                'today' => CarbonImmutable::now($branch->timezone)->toDateString(),
            ],
            'roster' => [
                'id' => $roster?->id,
                'status' => $roster?->status->value ?? 'draft',
                'statusLabel' => $roster?->status->label() ?? 'Draft',
                'version' => $roster->version ?? 0,
                'revision' => $roster->revision ?? 0,
            ],
            'can' => [
                'edit' => $user->can('manageRoster', $branch),
                'publish' => $user->can('manageRoster', $branch),
            ],
            ...array_combine(self::GRID_KEYS, array_map($lazy, self::GRID_KEYS)),
        ];
    }

    /**
     * A branch's week in a few figures, for the dashboard.
     *
     * @return array{shifts: int, hours: string, wages: string, issues: int, shortPeriods: int, today: list<array{name: string, label: string, band: string}>}
     */
    public function overview(Branch $branch, string $weekStart, string $today): array
    {
        $branch->loadMissing('company');
        $context = $this->loader->load($branch, $weekStart);
        $dates = $context->dates();
        $count = 0;
        $hours = 0.0;
        $wages = 0.0;
        $working = [];

        foreach ($context->employees as $person) {
            foreach ($person->shifts as $shift) {
                if ($shift->branchId !== $branch->id || ! in_array($shift->date, $dates, true)) {
                    continue;
                }

                if ($shift->isTimed()) {
                    $count++;
                    $hours += $shift->paidHours();
                    $wages += $shift->paidHours() * $person->hourlyRate;
                }

                if ($shift->date === $today) {
                    $times = $this->times($shift, $context->timezone);
                    $working[] = ['name' => $person->name, 'label' => $times['label'], 'band' => $times['band'], 'sort' => $shift->isTimed() ? $shift->localStart($context->timezone) : -1];
                }
            }
        }

        usort($working, fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);
        $short = 0;

        foreach ($this->coverage->forWeek($context) as $day) {
            $short += count(array_filter($day['periods'], fn (array $period): bool => $period['short'] > 0));
        }

        return [
            'shifts' => $count,
            'hours' => Format::hours($hours),
            'wages' => Money::format($wages, $branch->company->currency),
            'issues' => count($this->validator->checkWeek($context)),
            'shortPeriods' => $short,
            'today' => array_map(fn (array $w): array => ['name' => $w['name'], 'label' => $w['label'], 'band' => $w['band']], $working),
        ];
    }

    /** @return array<string, mixed> */
    private function grid(Branch $branch, string $weekStart): array
    {
        $context = $this->loader->load($branch, $weekStart);
        $dates = $context->dates();
        $today = CarbonImmutable::now($branch->timezone)->toDateString();
        $currency = $branch->company->currency;

        $employees = Employee::query()
            ->whereIn('id', array_keys($context->employees))
            ->orderBy('id')
            ->get(['id', 'display_name', 'position', 'colour', 'max_hours_per_week', 'hourly_rate']);

        $shifts = [];
        $hoursTotal = 0.0;
        $wagesTotal = 0.0;

        foreach ($context->employees as $person) {
            foreach ($person->shifts as $shift) {
                if (! in_array($shift->date, $dates, true)) {
                    continue;
                }

                $own = $shift->branchId === $branch->id;
                $shifts[] = $this->shift($shift, $context, $own);

                if ($own) {
                    $hoursTotal += $shift->paidHours();
                    $wagesTotal += $shift->paidHours() * $person->hourlyRate;
                }
            }
        }

        $issues = $this->validator->checkWeek($context);

        return [
            'days' => array_map(fn (string $date): array => [
                'date' => $date,
                'weekday' => CarbonImmutable::parse($date)->format('D'),
                'day' => CarbonImmutable::parse($date)->day,
                'label' => Format::day($date),
                'trading' => $context->tradingHours->label($date),
                'close' => ($hours = $context->tradingHours->forDate($date)) !== null ? Format::clock($hours['close']) : null,
                'holiday' => $context->tradingHours->holidayName($date),
                'isToday' => $date === $today,
            ], $dates),
            'employees' => $employees->map(function (Employee $employee) use ($context, $dates): array {
                $person = $context->employees[$employee->id];
                $hours = $person->paidHours($dates);
                $duties = count(array_filter($person->shifts, fn (ShiftData $s): bool => $s->isDuty && in_array($s->date, $dates, true)));

                return [
                    'id' => $employee->id,
                    'name' => $employee->display_name,
                    'position' => $employee->position,
                    'colour' => $employee->colour,
                    'hours' => $hours > 0 || $duties === 0
                        ? Format::hours($hours).($person->maxHours !== null ? ' of '.Format::hours($person->maxHours) : '')
                        : $duties.' duty '.($duties === 1 ? 'day' : 'days'),
                    'overMax' => $person->maxHours !== null && $hours > $person->maxHours,
                ];
            })->values()->all(),
            'shifts' => $shifts,
            'timeOff' => TimeOff::query()
                ->whereIn('employee_id', array_keys($context->employees))
                ->whereBetween('date', [$dates[0], $dates[6]])
                ->get()
                ->map(fn (TimeOff $off): array => [
                    'id' => $off->id,
                    'employeeId' => $off->employee_id,
                    'date' => $off->date->toDateString(),
                    'kind' => $off->kind->value,
                    'label' => $off->kind->label(),
                ])->values()->all(),
            'leave' => $this->leave($context, $dates),
            'issues' => array_map(fn (Issue $issue): array => $issue->toArray(), $issues),
            'coverage' => array_values(array_map(fn (array $day): array => [
                'date' => $day['date'],
                'closed' => $day['closed'],
                'periods' => array_map(fn (array $period): array => [
                    'from' => Format::clock($period['from']),
                    'to' => Format::clock($period['to']),
                    'label' => Format::range($period['from'], $period['to']),
                    'short' => $period['short'],
                ], $day['periods']),
            ], $this->coverage->forWeek($context))),
            'templates' => ShiftTemplate::query()
                ->where(fn ($query) => $query->whereNull('branch_id')->orWhere('branch_id', $branch->id))
                ->orderBy('sort_order')
                ->get()
                ->map(fn (ShiftTemplate $template): array => [
                    'id' => $template->id,
                    'name' => $template->name,
                    'start' => substr($template->starts_at, 0, 5),
                    'end' => $template->ends_at !== null ? substr($template->ends_at, 0, 5) : null,
                    'closeOffset' => $template->ends_relative_to_close ? $template->close_offset_minutes : null,
                    'breakMinutes' => $template->break_minutes,
                ])->values()->all(),
            'summary' => [
                'shifts' => count(array_filter($shifts, fn (array $s): bool => $s['editable'] && $s['kind'] === 'timed')),
                'hours' => Format::hours($hoursTotal),
                'wages' => Money::format($wagesTotal, $currency),
            ],
            'minStaff' => $context->minStaff,
        ];
    }

    /** @return array<string, mixed> */
    private function shift(ShiftData $shift, RosterContext $context, bool $own): array
    {
        return [
            'id' => $shift->id,
            'employeeId' => $shift->employeeId,
            'branchId' => $shift->branchId,
            'branchLabel' => $context->branchLabel($shift->branchId),
            'date' => $shift->date,
            'kind' => $shift->isDuty ? 'duty' : 'timed',
            ...$this->times($shift, $context->timezone),
            'breakMinutes' => $shift->breakMinutes,
            'dutyLabel' => $shift->dutyLabel,
            'note' => $shift->note,
            'editable' => $own,
        ];
    }

    /**
     * Local clock times, label and colour band of a shift.
     *
     * @return array{start: string|null, end: string|null, label: string, hours: string|null, band: string}
     */
    private function times(ShiftData $shift, string $timezone): array
    {
        if (! $shift->isTimed()) {
            return ['start' => null, 'end' => null, 'label' => $shift->dutyLabel ?? 'Duty', 'hours' => null, 'band' => 'duty'];
        }

        $start = $shift->localStart($timezone);
        $end = $shift->localEnd($timezone);

        return [
            'start' => Format::clock($start),
            'end' => Format::clock($end),
            'label' => Format::range($start, $end),
            'hours' => Format::hours($shift->paidHours()),
            // Bands as in the prototype: starts before 10am, before 3pm, from 3pm.
            'band' => $start < 600 ? 'morning' : ($start < 900 ? 'midday' : 'evening'),
        ];
    }

    /**
     * Leave shown in cells: approved as "Annual leave", pending as "Leave requested".
     *
     * @param  list<string>  $dates
     * @return list<array{employeeId: int, date: string, label: string, pending: bool}>
     */
    private function leave(RosterContext $context, array $dates): array
    {
        $cells = [];

        foreach ($context->employees as $person) {
            foreach ($dates as $date) {
                $approved = $person->approvedLeaveOn($date);
                $pending = $approved === null ? $person->pendingLeaveOn($date) : null;

                if ($approved !== null || $pending !== null) {
                    $cells[] = [
                        'employeeId' => $person->id,
                        'date' => $date,
                        'label' => $approved !== null ? "{$approved->typeName} leave" : 'Leave requested',
                        'pending' => $approved === null,
                    ];
                }
            }
        }

        return $cells;
    }

    /** @return list<array{id: int, name: string}> branches the user may open */
    private function branches(User $user): array
    {
        $user->loadMissing('managedBranches');

        return array_values(Branch::query()->orderBy('name')->get(['id', 'name', 'company_id'])
            ->filter(fn (Branch $branch): bool => $user->can('view', $branch))
            ->map(fn (Branch $branch): array => ['id' => $branch->id, 'name' => $branch->name])
            ->all());
    }

    /** "21 – 27 Dec 2026" */
    private function weekLabel(string $weekStart): string
    {
        $start = CarbonImmutable::parse($weekStart);
        $end = $start->addDays(6);

        return $start->month === $end->month
            ? $start->format('j').' – '.$end->format('j M Y')
            : $start->format('j M').' – '.$end->format('j M Y');
    }
}
