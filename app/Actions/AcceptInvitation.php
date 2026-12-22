<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Employee;
use App\Models\Invitation;
use App\Models\Scopes\CompanyScope;
use App\Models\User;
use App\Support\CurrentCompany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** Turns an invitation into a login linked to the team member. */
final class AcceptInvitation
{
    /** The usable invitation for a link's token, from outside any company. */
    public function find(string $token): ?Invitation
    {
        $invitation = Invitation::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->where('token_hash', hash('sha256', $token))
            ->first();

        return $invitation?->isUsable() ? $invitation : null;
    }

    public function handle(Invitation $invitation, string $email, string $password): User
    {
        return CurrentCompany::run($invitation->company_id, fn (): User => DB::transaction(function () use ($invitation, $email, $password): User {
            /** @var Employee $employee */
            $employee = Employee::query()->whereKey($invitation->employee_id)->lockForUpdate()->firstOrFail();

            $user = new User;
            $user->forceFill([
                'name' => $employee->display_name,
                'email' => $email,
                'password' => Hash::make($password),
                'company_id' => $invitation->company_id,
                // The invite link was handed to this person by their manager, so
                // it stands in for the email check (DECISIONS.md #18).
                'email_verified_at' => now(),
            ])->save();
            $user->assignRole($invitation->role->value);

            $employee->user()->associate($user);
            $employee->email ??= $email;
            $employee->save();

            $invitation->update(['accepted_at' => now()]);

            return $user;
        }));
    }
}
