<?php

use App\Enums\CompanyStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Support\CurrentCompany;

test('company settings fall back to the defaults', function () {
    $company = Company::factory()->create(['settings' => ['min_rest_hours' => 12]]);

    expect($company->setting('min_rest_hours'))->toBe(12)
        ->and($company->setting('min_staff'))->toBe(2)
        ->and($company->status)->toBe(CompanyStatus::Active);
});

test('a branch needs its own minimum staff, else the company\'s', function () {
    $company = Company::factory()->create(['settings' => ['min_staff' => 3]]);
    $own = Branch::factory()->for($company)->create(['min_staff' => 4]);
    $inherits = Branch::factory()->for($company)->create();

    CurrentCompany::set($company);

    expect($own->minStaff())->toBe(4)
        ->and(Branch::with('company')->findOrFail($inherits->id)->minStaff())->toBe(3);
});

test('trading hours come back in weekday order', function () {
    $branch = Branch::factory()->withTradingHours()->create();

    CurrentCompany::set($branch->company_id);

    expect(Branch::with('tradingHours')->findOrFail($branch->id)->tradingHours->pluck('weekday')->all())
        ->toBe([1, 2, 3, 4, 5, 6, 7]);
});
