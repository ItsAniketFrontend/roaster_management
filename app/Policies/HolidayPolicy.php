<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Role;
use App\Models\Holiday;
use App\Models\User;

/**
 * Holidays are seen by managers of the branches they affect (company-wide
 * holidays by every manager in the company) and changed by the Super admin.
 */
class HolidayPolicy
{
    public function view(User $user, Holiday $holiday): bool
    {
        if ($holiday->branch_id !== null) {
            return $user->managesBranch($holiday->branch);
        }

        return $user->company_id === $holiday->company_id
            && $user->hasAnyRole([Role::CompanyAdmin->value, Role::BranchManager->value]);
    }

    public function create(User $user): bool
    {
        return $user->isCompanyAdminOf($user->company_id);
    }

    public function update(User $user, Holiday $holiday): bool
    {
        return $user->isCompanyAdminOf($holiday->company_id);
    }

    public function delete(User $user, Holiday $holiday): bool
    {
        return $user->isCompanyAdminOf($holiday->company_id);
    }
}
