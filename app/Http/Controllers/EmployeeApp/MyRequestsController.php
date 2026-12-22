<?php

declare(strict_types=1);

namespace App\Http\Controllers\EmployeeApp;

use App\Actions\RequestLeave;
use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Rostering\Format;
use App\Rostering\Week;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Employee app: ask for leave and see my requests. */
class MyRequestsController extends Controller
{
    public function index(Request $request): Response
    {
        $employee = $this->me($request);
        $timezone = $employee->branches()->orderByDesc('branch_employee.is_primary')->value('timezone') ?? 'UTC';

        return Inertia::render('app/requests', [
            'leaveTypes' => LeaveType::query()->orderBy('sort_order')->get(['id', 'name'])->map(fn (LeaveType $t): array => ['id' => $t->id, 'name' => $t->name])->values()->all(),
            'tomorrow' => CarbonImmutable::parse(Week::today($timezone))->addDay()->toDateString(),
            'requests' => LeaveRequest::query()
                ->where('employee_id', $employee->id)
                ->with('leaveType:id,name')
                ->latest('id')
                ->limit(30)
                ->get()
                ->map(fn (LeaveRequest $leave): array => [
                    'id' => $leave->id,
                    'type' => $leave->leaveType->name,
                    'dates' => $leave->starts_on->equalTo($leave->ends_on)
                        ? Format::day($leave->starts_on->toDateString())
                        : Format::day($leave->starts_on->toDateString()).' – '.Format::day($leave->ends_on->toDateString()),
                    'status' => $leave->status->value,
                    'statusLabel' => $leave->status->label(),
                    'decisionNote' => $leave->decision_note,
                    'canCancel' => $request->user()?->can('cancel', $leave) ?? false,
                ])->values()->all(),
        ]);
    }

    public function store(Request $request, RequestLeave $requestLeave): RedirectResponse
    {
        $employee = $this->me($request);
        $data = $request->validate([
            'leave_type_id' => ['required', 'integer', Rule::exists('leave_types', 'id')->where('company_id', $employee->company_id)],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $requestLeave->handle($employee, [
            'leave_type_id' => (int) $data['leave_type_id'],
            'starts_on' => $data['starts_on'],
            'ends_on' => $data['ends_on'],
            'reason' => isset($data['reason']) && trim($data['reason']) !== '' ? trim($data['reason']) : null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Leave requested. Your manager will get back to you.']);

        return back();
    }

    public function cancel(LeaveRequest $leaveRequest): RedirectResponse
    {
        $this->authorize('cancel', $leaveRequest);
        $leaveRequest->update(['status' => RequestStatus::Cancelled]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Request cancelled.']);

        return back();
    }

    private function me(Request $request): Employee
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->employee !== null, 403, 'Your login is not linked to a team member yet. Ask your manager.');

        return $user->employee;
    }
}
