<?php

declare(strict_types=1);

namespace App\Rostering;

use App\Enums\EmployeeStatus;
use App\Enums\RequestStatus;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\Shift;
use App\Models\TimeOff;
use App\Models\TradingHour;
use App\Rostering\Data\EmployeeSchedule;
use App\Rostering\Data\LeavePeriod;
use App\Rostering\Data\ShiftData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Loads a RosterContext with a fixed number of bounded queries (no N+1):
 * one branch, one week, the people on its roster.
 */
final class RosterContextLoader
{
    /**
     * @param  list<int>|null  $onlyEmployees  load just these people (when checking one shift)
     */
    public function load(Branch $branch, string $weekStart, ?array $onlyEmployees = null): RosterContext
    {
        $branch->loadMissing('company');
        $weekEnd = CarbonImmutable::parse($weekStart)->addDays(6)->toDateString();
        $from = CarbonImmutable::parse($weekStart)->subDay()->toDateString();
        $to = CarbonImmutable::parse($weekEnd)->addDay()->toDateString();

        $employeeIds = $onlyEmployees ?? $this->rosterEmployeeIds($branch, $weekStart, $weekEnd);

        $employees = Employee::query()
            ->whereIn('id', $employeeIds)
            ->orderBy('id')
            ->get(['id', 'display_name', 'max_hours_per_week', 'hourly_rate', 'status']);

        $schedules = [];

        foreach ($employees as $employee) {
            $schedules[$employee->id] = new EmployeeSchedule(
                id: $employee->id,
                name: $employee->display_name,
                maxHours: $employee->max_hours_per_week !== null ? (float) $employee->max_hours_per_week : null,
                hourlyRate: (float) ($employee->hourly_rate ?? 0),
                archived: $employee->status === EmployeeStatus::Archived,
            );
        }

        $ids = array_keys($schedules);

        Shift::query()
            ->whereIn('employee_id', $ids)
            ->whereBetween('roster_date', [$from, $to])
            ->orderBy('roster_date')
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get()
            ->each(function (Shift $shift) use (&$schedules): void {
                $schedules[(int) $shift->employee_id]->shifts[] = ShiftData::fromModel($shift);
            });

        TimeOff::query()
            ->whereIn('employee_id', $ids)
            ->whereBetween('date', [$weekStart, $weekEnd])
            ->get()
            ->each(function (TimeOff $timeOff) use (&$schedules): void {
                $schedules[$timeOff->employee_id]->timeOff[$timeOff->date->toDateString()] = $timeOff->kind;
            });

        LeaveRequest::query()
            ->with('leaveType:id,name')
            ->whereIn('employee_id', $ids)
            ->whereIn('status', [RequestStatus::Approved->value, RequestStatus::Pending->value])
            ->where('starts_on', '<=', $weekEnd)
            ->where('ends_on', '>=', $weekStart)
            ->get()
            ->each(function (LeaveRequest $request) use (&$schedules): void {
                $schedules[$request->employee_id]->leave[] = new LeavePeriod(
                    from: $request->starts_on->toDateString(),
                    to: $request->ends_on->toDateString(),
                    typeName: $request->leaveType->name,
                    approved: $request->status === RequestStatus::Approved,
                    requestId: $request->id,
                );
            });

        $tradingHours = TradingHours::fromModels(
            TradingHour::query()->where('branch_id', $branch->id)->get(),
            Holiday::query()
                ->whereBetween('date', [$weekStart, $weekEnd])
                ->where(fn ($query) => $query->whereNull('branch_id')->orWhere('branch_id', $branch->id))
                ->get(),
        );

        return new RosterContext(
            branchId: $branch->id,
            timezone: $branch->timezone,
            weekStart: $weekStart,
            minStaff: $branch->minStaff(),
            minRestHours: (float) $branch->company->setting('min_rest_hours'),
            tradingHours: $tradingHours,
            employees: $schedules,
            branchLabels: Branch::query()->get(['id', 'code', 'name'])
                ->mapWithKeys(fn (Branch $other): array => [$other->id => $other->code ?: $other->name])
                ->all(),
        );
    }

    /**
     * People on a branch's roster: assigned to it and active, or with a shift there that week.
     *
     * @return list<int>
     */
    private function rosterEmployeeIds(Branch $branch, string $weekStart, string $weekEnd): array
    {
        $assigned = DB::table('branch_employee')
            ->join('employees', 'employees.id', '=', 'branch_employee.employee_id')
            ->where('branch_employee.branch_id', $branch->id)
            ->where('employees.company_id', $branch->company_id)
            ->where('employees.status', EmployeeStatus::Active->value)
            ->whereNull('employees.deleted_at')
            ->pluck('branch_employee.employee_id');

        $rostered = Shift::query()
            ->where('branch_id', $branch->id)
            ->whereBetween('roster_date', [$weekStart, $weekEnd])
            ->whereNotNull('employee_id')
            ->distinct()
            ->pluck('employee_id');

        return array_values($assigned->merge($rostered)->map(fn ($id): int => (int) $id)->unique()->all());
    }
}
