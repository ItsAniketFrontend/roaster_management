<?php

declare(strict_types=1);

namespace App\Rostering;

use App\Enums\RequestStatus;
use App\Models\LeaveRequest;
use App\Models\Shift;
use App\Rostering\Data\ShiftData;
use Illuminate\Support\Collection;

/**
 * What approving a leave request would change (BUSINESS_RULES.md, "Leave requests"):
 * the person's shifts in the period, at every branch, and who else is on
 * approved leave then.
 */
final class LeaveImpact
{
    /**
     * @param  Collection<int, LeaveRequest>  $requests  with employee loaded
     * @return array<int, array{shifts: list<array{date: string, label: string, branch: string}>, othersOnLeave: list<string>}>
     */
    public function forRequests(Collection $requests): array
    {
        if ($requests->isEmpty()) {
            return [];
        }

        $from = $requests->min(fn (LeaveRequest $r): string => $r->starts_on->toDateString());
        $to = $requests->max(fn (LeaveRequest $r): string => $r->ends_on->toDateString());

        // Two bounded queries for every card on the page.
        $shifts = Shift::query()
            ->whereIn('employee_id', $requests->pluck('employee_id')->unique())
            ->whereBetween('roster_date', [$from, $to])
            ->with('branch:id,name,code,timezone')
            ->orderBy('roster_date')
            ->orderBy('starts_at')
            ->get(['id', 'employee_id', 'branch_id', 'roster_date', 'kind', 'starts_at', 'ends_at', 'duty_label']);

        $approved = LeaveRequest::query()
            ->where('status', RequestStatus::Approved->value)
            ->where('starts_on', '<=', $to)
            ->where('ends_on', '>=', $from)
            ->with('employee:id,display_name')
            ->get(['id', 'employee_id', 'starts_on', 'ends_on']);

        $impact = [];

        foreach ($requests as $request) {
            $start = $request->starts_on->toDateString();
            $end = $request->ends_on->toDateString();

            $impact[$request->id] = [
                'shifts' => array_values($shifts
                    ->filter(fn (Shift $s): bool => $s->employee_id === $request->employee_id
                        && $s->roster_date->toDateString() >= $start
                        && $s->roster_date->toDateString() <= $end)
                    ->map(fn (Shift $s): array => [
                        'date' => Format::day($s->roster_date->toDateString()),
                        'label' => $s->starts_at !== null && $s->ends_at !== null
                            ? Format::range(
                                ShiftData::minutesFromMidnight($s->starts_at, $s->roster_date->toDateString(), $s->branch->timezone),
                                ShiftData::minutesFromMidnight($s->ends_at, $s->roster_date->toDateString(), $s->branch->timezone),
                            )
                            : ($s->duty_label ?? 'Duty'),
                        'branch' => $s->branch->code ?? $s->branch->name,
                    ])
                    ->all()),
                'othersOnLeave' => array_values($approved
                    ->filter(fn (LeaveRequest $other): bool => $other->id !== $request->id
                        && $other->employee_id !== $request->employee_id
                        && $other->starts_on->toDateString() <= $end
                        && $other->ends_on->toDateString() >= $start)
                    ->map(fn (LeaveRequest $other): string => $other->employee->display_name)
                    ->unique()
                    ->all()),
            ];
        }

        return $impact;
    }
}
