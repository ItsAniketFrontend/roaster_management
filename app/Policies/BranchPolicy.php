<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Role;
use App\Models\Branch;
use App\Models\User;

/**
 * Super admins run every branch of their company; branch managers see and
 * run their own branches but can't change branch settings (PRD.md, "Who uses it").
 */
class BranchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->company_id !== null
            && $user->hasAnyRole([Role::CompanyAdmin->value, Role::BranchManager->value]);
    }

    public function view(User $user, Branch $branch): bool
    {
        return $user->managesBranch($branch);
    }

    /** Add, change and publish shifts on this branch's roster. */
    public function manageRoster(User $user, Branch $branch): bool
    {
        return $user->managesBranch($branch);
    }

    public function create(User $user): bool
    {
        return $user->isCompanyAdminOf($user->company_id);
    }

    public function update(User $user, Branch $branch): bool
    {
        return $user->isCompanyAdminOf($branch->company_id);
    }

    public function delete(User $user, Branch $branch): bool
    {
        return $user->isCompanyAdminOf($branch->company_id);
    }

    public function restore(User $user, Branch $branch): bool
    {
        return $user->isCompanyAdminOf($branch->company_id);
    }
}
