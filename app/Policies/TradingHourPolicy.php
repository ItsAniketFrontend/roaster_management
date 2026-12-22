<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\TradingHour;
use App\Models\User;

/** Trading hours are branch settings: seen by the branch's managers, changed by the Super admin. */
class TradingHourPolicy
{
    public function view(User $user, TradingHour $tradingHour): bool
    {
        return $user->managesBranch($tradingHour->branch);
    }

    public function create(User $user): bool
    {
        return $user->isCompanyAdminOf($user->company_id);
    }

    public function update(User $user, TradingHour $tradingHour): bool
    {
        return $user->isCompanyAdminOf($tradingHour->company_id);
    }

    public function delete(User $user, TradingHour $tradingHour): bool
    {
        return $user->isCompanyAdminOf($tradingHour->company_id);
    }
}
