<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Role;
use App\Models\Company;
use App\Models\User;

/**
 * Creating, suspending and deleting companies is for platform admins only
 * (AppServiceProvider lets them through every check).
 */
class CompanyPolicy
{
    public function view(User $user, Company $company): bool
    {
        return $user->company_id === $company->id
            && $user->hasAnyRole([Role::CompanyAdmin->value, Role::BranchManager->value]);
    }

    public function update(User $user, Company $company): bool
    {
        return $user->isCompanyAdminOf($company->id);
    }
}
