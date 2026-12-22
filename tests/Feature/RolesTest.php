<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role as RoleModel;

uses(RefreshDatabase::class);

afterEach(function () {
    setPermissionsTeamId(null);
});

test('every role in the enum exists as a role shared by all companies', function () {
    foreach (Role::cases() as $role) {
        expect(RoleModel::query()->where('name', $role->value)->whereNull('company_id')->exists())
            ->toBeTrue("Role {$role->value} is missing");
    }

    expect(RoleModel::query()->count())->toBe(count(Role::cases()));
});

test('company admin is shown as Super admin', function () {
    expect(Role::CompanyAdmin->label())->toBe('Super admin')
        ->and(Role::BranchManager->label())->toBe('Branch manager')
        ->and(Role::Employee->label())->toBe('Employee');
});

test('a role given in one company does not apply in another', function () {
    $user = User::factory()->create();

    setPermissionsTeamId(1);
    $user->assignRole(Role::CompanyAdmin->value);
    expect($user->hasRole(Role::CompanyAdmin->value))->toBeTrue();

    setPermissionsTeamId(2);
    $user->unsetRelation('roles');
    expect($user->hasRole(Role::CompanyAdmin->value))->toBeFalse()
        ->and($user->roles)->toBeEmpty();
});

test('the same person can hold different roles in different companies', function () {
    $user = User::factory()->create();

    setPermissionsTeamId(1);
    $user->assignRole(Role::BranchManager->value);

    setPermissionsTeamId(2);
    $user->unsetRelation('roles');
    $user->assignRole(Role::Employee->value);

    setPermissionsTeamId(1);
    $user->unsetRelation('roles');
    expect($user->getRoleNames()->all())->toBe([Role::BranchManager->value]);

    setPermissionsTeamId(2);
    $user->unsetRelation('roles');
    expect($user->getRoleNames()->all())->toBe([Role::Employee->value]);
});
