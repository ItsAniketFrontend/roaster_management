<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ShiftTemplate;
use App\Models\User;

/** Shift templates are company settings: the Super admin manages them. */
class ShiftTemplatePolicy
{
    public function create(User $user): bool
    {
        return $user->isCompanyAdminOf($user->company_id);
    }

    public function update(User $user, ShiftTemplate $template): bool
    {
        return $user->isCompanyAdminOf($template->company_id);
    }

    public function delete(User $user, ShiftTemplate $template): bool
    {
        return $user->isCompanyAdminOf($template->company_id);
    }
}
