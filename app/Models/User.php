<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property int|null $company_id Null only for platform admins
 * @property bool $is_platform_admin
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Company|null $company
 * @property-read Collection<int, Branch> $managedBranches
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'is_platform_admin' => 'boolean',
        ];
    }

    /**
     * The company the user works in. `company_id` is not fillable: only trusted
     * code (invites, platform admins) sets it.
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return HasOne<Employee, $this> */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    /**
     * Branches this user manages as a branch manager. Goes through the
     * branch's company scope, so only the current company's branches appear.
     *
     * @return BelongsToMany<Branch, $this>
     */
    public function managedBranches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class)->withTimestamps();
    }

    /**
     * The user's role in the current company (roles are checked in the
     * company set by CurrentCompany), highest first.
     */
    public function role(): ?Role
    {
        foreach (Role::cases() as $role) {
            if ($this->hasRole($role->value)) {
                return $role;
            }
        }

        return null;
    }

    /** Super admin of the given company. */
    public function isCompanyAdminOf(?int $companyId): bool
    {
        return $companyId !== null
            && $this->company_id === $companyId
            && $this->hasRole(Role::CompanyAdmin->value);
    }

    /** May run this branch: its company's Super admin, or one of its branch managers. */
    public function managesBranch(Branch $branch): bool
    {
        if ($this->company_id !== $branch->company_id) {
            return false;
        }

        return $this->hasRole(Role::CompanyAdmin->value)
            || ($this->hasRole(Role::BranchManager->value) && $this->managedBranchesInclude($branch));
    }

    private function managedBranchesInclude(Branch $branch): bool
    {
        return $this->relationLoaded('managedBranches')
            ? $this->managedBranches->contains($branch)
            : $this->managedBranches()->whereKey($branch->getKey())->exists();
    }
}
