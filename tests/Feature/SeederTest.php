<?php

use App\Enums\Role;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Support\CurrentCompany;

test('`db:seed` builds the Delhi 6 roster with one login per role', function () {
    $this->seed(); // through Artisan, as `php artisan db:seed` runs it

    $company = Company::query()->where('slug', 'delhi-6')->firstOrFail();
    $admin = User::query()->where('email', 'admin@delhi6.test')->firstOrFail();

    CurrentCompany::set($company);
    expect(Branch::query()->pluck('name')->sort()->values()->all())->toBe(['SR', 'Wanneroo'])
        ->and($admin->company_id)->toBe($company->id)
        ->and($admin->hasRole(Role::CompanyAdmin->value))->toBeTrue()
        ->and(User::query()->where('email', 'gajalpreet@delhi6.test')->firstOrFail()->employee)->not->toBeNull();
});
