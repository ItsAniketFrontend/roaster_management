<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\Role;
use App\Models\Employee;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Makes a one-time link for a team member to set up their login. Only the
 * token's SHA-256 is stored; an older unused link for the same person stops working.
 */
final class InviteEmployee
{
    public const int DAYS_VALID = 7;

    /** @return string the link to share */
    public function handle(Employee $employee, ?User $by): string
    {
        $token = Str::random(48);

        DB::transaction(function () use ($employee, $by, $token): void {
            Invitation::query()->where('employee_id', $employee->id)->whereNull('accepted_at')->delete();
            Invitation::query()->create([
                'employee_id' => $employee->id,
                'email' => $employee->email,
                'role' => Role::Employee,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addDays(self::DAYS_VALID),
                'created_by' => $by?->id,
            ]);
        });

        return route('invitations.show', $token);
    }
}
