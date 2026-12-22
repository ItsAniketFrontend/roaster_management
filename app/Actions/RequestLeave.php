<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\RequestStatus;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Rostering\Week;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * An employee asks for leave (BUSINESS_RULES.md, "Leave requests"): from
 * tomorrow on, at most 60 days, not overlapping their other pending or approved requests.
 */
final class RequestLeave
{
    public const int MAX_DAYS = 60;

    /** @param  array{leave_type_id: int, starts_on: string, ends_on: string, reason: string|null}  $input */
    public function handle(Employee $employee, array $input): LeaveRequest
    {
        $timezone = $employee->branches()->orderByDesc('branch_employee.is_primary')->value('timezone') ?? 'UTC';
        $tomorrow = CarbonImmutable::parse(Week::today($timezone))->addDay()->toDateString();

        if ($input['starts_on'] < $tomorrow) {
            throw ValidationException::withMessages(['starts_on' => 'Leave can start from tomorrow at the earliest.']);
        }

        if ($input['ends_on'] < $input['starts_on']) {
            throw ValidationException::withMessages(['ends_on' => 'The last day must be on or after the first day.']);
        }

        if (CarbonImmutable::parse($input['starts_on'])->diffInDays(CarbonImmutable::parse($input['ends_on'])) + 1 > self::MAX_DAYS) {
            throw ValidationException::withMessages(['ends_on' => 'Ask for at most '.self::MAX_DAYS.' days at a time.']);
        }

        return DB::transaction(function () use ($employee, $input): LeaveRequest {
            // Serialise this person's requests so two at once can't overlap.
            Employee::query()->whereKey($employee->id)->lockForUpdate()->first();

            $overlaps = LeaveRequest::query()
                ->where('employee_id', $employee->id)
                ->whereIn('status', [RequestStatus::Pending->value, RequestStatus::Approved->value])
                ->where('starts_on', '<=', $input['ends_on'])
                ->where('ends_on', '>=', $input['starts_on'])
                ->exists();

            if ($overlaps) {
                throw ValidationException::withMessages(['starts_on' => 'You already have leave requested or approved in these dates.']);
            }

            return LeaveRequest::query()->create([
                'employee_id' => $employee->id,
                'leave_type_id' => $input['leave_type_id'],
                'starts_on' => $input['starts_on'],
                'ends_on' => $input['ends_on'],
                'reason' => $input['reason'],
                'status' => RequestStatus::Pending,
            ]);
        });
    }
}
