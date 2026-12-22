<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Role;
use App\Models\Employee;
use App\Models\User;

/**
 * Super admins manage everyone in their company; branch managers manage the
 * people who work at one of their branches.
 */
class EmployeePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->company_id !== null
            && $user->hasAnyRole([Role::CompanyAdmin->value, Role::BranchManager->value]);
    }

    public function view(User $user, Employee $employee): bool
    {
        return $this->manages($user, $employee);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Employee $employee): bool
    {
        return $this->manages($user, $employee);
    }

    /** Archive or bring back. */
    public function delete(User $user, Employee $employee): bool
    {
        return $this->manages($user, $employee);
    }

    /** Send a link to set up a login. */
    public function invite(User $user, Employee $employee): bool
    {
        return $this->manages($user, $employee) && $employee->user_id === null;
    }

    private function manages(User $user, Employee $employee): bool
    {
        if ($user->company_id === null || $user->company_id !== $employee->company_id) {
            return false;
        }

        if ($user->hasRole(Role::CompanyAdmin->value)) {
            return true;
        }

        if (! $user->hasRole(Role::BranchManager->value)) {
            return false;
        }

        $managed = $user->managedBranches()->pluck('branches.id');

        return $employee->branches()->whereIn('branches.id', $managed)->exists();
    }
}
