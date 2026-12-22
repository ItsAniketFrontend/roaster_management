<?php

use App\Enums\Role;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Holiday;
use App\Models\TradingHour;
use App\Models\User;
use App\Support\CurrentCompany;
use Illuminate\Support\Facades\Gate;

function userWithRole(Company $company, Role $role): User
{
    $user = User::factory()->forCompany($company)->create();
    CurrentCompany::run($company, fn () => $user->assignRole($role->value));

    return $user;
}

/** Checks an ability the way a request would: in the user's own company. */
function allows(User $user, string $ability, mixed $arguments): bool
{
    CurrentCompany::set($user->company_id);
    $user->unsetRelation('roles')->unsetRelation('managedBranches');

    return Gate::forUser($user)->allows($ability, $arguments);
}

beforeEach(function () {
    $this->delhi6 = Company::factory()->create();
    $this->other = Company::factory()->create();

    $this->wanneroo = Branch::factory()->for($this->delhi6)->withTradingHours()->create(['name' => 'Wanneroo']);
    $this->sr = Branch::factory()->for($this->delhi6)->withTradingHours()->create(['name' => 'SR']);
    $this->elsewhere = Branch::factory()->for($this->other)->create();

    $this->admin = userWithRole($this->delhi6, Role::CompanyAdmin);
    $this->manager = userWithRole($this->delhi6, Role::BranchManager);
    $this->manager->managedBranches()->attach($this->wanneroo);
    $this->employee = userWithRole($this->delhi6, Role::Employee);
    $this->otherAdmin = userWithRole($this->other, Role::CompanyAdmin);
    $this->platformAdmin = User::factory()->platformAdmin()->create();

    $this->wanneroosMonday = TradingHour::withoutGlobalScopes()->where('branch_id', $this->wanneroo->id)->where('weekday', 1)->firstOrFail();
    $this->companyHoliday = Holiday::factory()->for($this->delhi6)->create();
    $this->srHoliday = Holiday::factory()->forBranch($this->sr)->create();
});

test('the Super admin runs everything in their own company', function () {
    expect(allows($this->admin, 'view', $this->delhi6))->toBeTrue()
        ->and(allows($this->admin, 'update', $this->delhi6))->toBeTrue()
        ->and(allows($this->admin, 'viewAny', Branch::class))->toBeTrue()
        ->and(allows($this->admin, 'create', Branch::class))->toBeTrue()
        ->and(allows($this->admin, 'view', $this->sr))->toBeTrue()
        ->and(allows($this->admin, 'update', $this->sr))->toBeTrue()
        ->and(allows($this->admin, 'delete', $this->sr))->toBeTrue()
        ->and(allows($this->admin, 'update', $this->wanneroosMonday))->toBeTrue()
        ->and(allows($this->admin, 'update', $this->srHoliday))->toBeTrue();
});

test('a branch manager sees their own branches but changes no settings', function () {
    expect(allows($this->manager, 'view', $this->delhi6))->toBeTrue()
        ->and(allows($this->manager, 'update', $this->delhi6))->toBeFalse()
        ->and(allows($this->manager, 'viewAny', Branch::class))->toBeTrue()
        ->and(allows($this->manager, 'view', $this->wanneroo))->toBeTrue()
        ->and(allows($this->manager, 'view', $this->sr))->toBeFalse()
        ->and(allows($this->manager, 'create', Branch::class))->toBeFalse()
        ->and(allows($this->manager, 'update', $this->wanneroo))->toBeFalse()
        ->and(allows($this->manager, 'view', $this->wanneroosMonday))->toBeTrue()
        ->and(allows($this->manager, 'update', $this->wanneroosMonday))->toBeFalse()
        ->and(allows($this->manager, 'view', $this->companyHoliday))->toBeTrue()
        ->and(allows($this->manager, 'view', $this->srHoliday))->toBeFalse();
});

test('an employee has no admin access', function () {
    expect(allows($this->employee, 'view', $this->delhi6))->toBeFalse()
        ->and(allows($this->employee, 'viewAny', Branch::class))->toBeFalse()
        ->and(allows($this->employee, 'view', $this->wanneroo))->toBeFalse()
        ->and(allows($this->employee, 'view', $this->companyHoliday))->toBeFalse()
        ->and(allows($this->employee, 'create', Branch::class))->toBeFalse();
});

test('a Super admin of another company is refused', function () {
    expect(allows($this->otherAdmin, 'view', $this->delhi6))->toBeFalse()
        ->and(allows($this->otherAdmin, 'update', $this->delhi6))->toBeFalse()
        ->and(allows($this->otherAdmin, 'view', $this->wanneroo))->toBeFalse()
        ->and(allows($this->otherAdmin, 'update', $this->wanneroo))->toBeFalse()
        ->and(allows($this->otherAdmin, 'update', $this->wanneroosMonday))->toBeFalse()
        ->and(allows($this->otherAdmin, 'view', $this->companyHoliday))->toBeFalse()
        ->and(allows($this->otherAdmin, 'update', $this->srHoliday))->toBeFalse();
});

test('a role given in one company does not count in another', function () {
    // The same person, Super admin in Delhi 6, checked in the other company.
    expect(CurrentCompany::run($this->other, fn () => $this->admin->unsetRelation('roles')->hasRole(Role::CompanyAdmin->value)))->toBeFalse()
        ->and(allows($this->admin, 'update', $this->elsewhere))->toBeFalse();
});

test('a branch manager assigned to another company\'s branch gets nothing from it', function () {
    $this->manager->managedBranches()->attach($this->elsewhere);

    expect(allows($this->manager, 'view', $this->elsewhere))->toBeFalse();
});

test('platform admins pass every check', function () {
    expect(allows($this->platformAdmin, 'update', $this->delhi6))->toBeTrue()
        ->and(allows($this->platformAdmin, 'delete', $this->elsewhere))->toBeTrue();
});

test('pages get the user\'s role in their company', function () {
    $this->actingAs($this->manager)->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('auth.role', ['value' => 'branch_manager', 'label' => 'Branch manager']));

    $this->actingAs($this->platformAdmin)->get('/dashboard')
        ->assertInertia(fn ($page) => $page->where('auth.role', null));
});
