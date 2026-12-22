<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\RequestStatus;
use App\Models\LeaveRequest;
use App\Models\User;

/** Managers decide leave for the people they manage; employees ask for and cancel their own. */
class LeaveRequestPolicy
{
    public function __construct(private readonly EmployeePolicy $employees) {}

    public function viewAny(User $user): bool
    {
        return $this->employees->viewAny($user);
    }

    public function decide(User $user, LeaveRequest $request): bool
    {
        return $this->employees->update($user, $request->employee);
    }

    public function cancel(User $user, LeaveRequest $request): bool
    {
        return $request->status === RequestStatus::Pending
            && $user->employee !== null
            && $request->employee_id === $user->employee->id;
    }
}
