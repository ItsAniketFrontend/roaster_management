<?php

use App\Enums\Role;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveType;
use App\Models\Shift;
use App\Models\ShiftTemplate;
use App\Models\TradingHour;
use App\Models\User;
use App\Support\CurrentCompany;
use Database\Seeders\Delhi6CompanySeeder;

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

test('the production setup seeder adds Delhi 6 without people or shifts, and can run twice', function () {
    $this->seed(Delhi6CompanySeeder::class);
    $this->seed(Delhi6CompanySeeder::class);

    $company = Company::query()->where('slug', 'delhi-6')->sole();

    CurrentCompany::set($company);
    expect(Branch::query()->count())->toBe(2)
        ->and(TradingHour::query()->count())->toBe(14)
        ->and(Holiday::query()->count())->toBe(2)
        ->and(LeaveType::query()->count())->toBe(count(LeaveType::DEFAULTS))
        ->and(ShiftTemplate::query()->count())->toBe(3)
        ->and(Employee::query()->count())->toBe(0)
        ->and(Shift::query()->count())->toBe(0);
});
