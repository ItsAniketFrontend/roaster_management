<?php

use App\Exceptions\CompanyMismatch;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Holiday;
use App\Models\TradingHour;
use App\Models\User;
use App\Support\CurrentCompany;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->delhi6 = Company::factory()->create(['name' => 'Delhi 6']);
    $this->other = Company::factory()->create(['name' => 'Other Co']);

    $this->wanneroo = Branch::factory()->for($this->delhi6)->withTradingHours()->create(['name' => 'Wanneroo']);
    $this->otherBranch = Branch::factory()->for($this->other)->withTradingHours()->create(['name' => 'Elsewhere']);

    Holiday::factory()->for($this->delhi6)->create(['name' => 'Christmas Day']);
    Holiday::factory()->forBranch($this->otherBranch)->create(['name' => 'Other holiday']);
});

test('queries see only the current company', function () {
    CurrentCompany::set($this->delhi6);

    expect(Branch::pluck('name')->all())->toBe(['Wanneroo'])
        ->and(TradingHour::count())->toBe(7)
        ->and(TradingHour::pluck('branch_id')->unique()->all())->toBe([$this->wanneroo->id])
        ->and(Holiday::pluck('name')->all())->toBe(['Christmas Day'])
        ->and(Branch::find($this->otherBranch->id))->toBeNull();
});

test('with no current company, queries return nothing', function () {
    CurrentCompany::set(null);

    expect(Branch::count())->toBe(0)
        ->and(TradingHour::count())->toBe(0)
        ->and(Holiday::count())->toBe(0);
});

test('relations are scoped too', function () {
    CurrentCompany::set($this->delhi6);

    expect($this->delhi6->branches()->count())->toBe(1)
        ->and($this->other->branches()->count())->toBe(0);
});

test('new records get the current company', function () {
    CurrentCompany::set($this->delhi6);

    $branch = Branch::create(['name' => 'SR', 'code' => 'SR', 'timezone' => 'Australia/Perth']);

    expect($branch->company_id)->toBe($this->delhi6->id);
});

test('a record cannot be created without a company', function () {
    CurrentCompany::set(null);

    Branch::create(['name' => 'SR', 'timezone' => 'Australia/Perth']);
})->throws(CompanyMismatch::class, 'without a company');

test('a record cannot be created for another company', function () {
    CurrentCompany::set($this->delhi6);

    $branch = new Branch(['name' => 'Sneaky', 'timezone' => 'Australia/Perth']);
    $branch->company_id = $this->other->id;
    $branch->save();
})->throws(CompanyMismatch::class, 'for another company');

test('a record cannot be moved to another company', function () {
    CurrentCompany::set($this->delhi6);

    $branch = Branch::firstOrFail();
    $branch->company_id = $this->other->id;
    $branch->save();
})->throws(CompanyMismatch::class, 'move');

test('run() works for a company and then restores the previous one', function () {
    CurrentCompany::set($this->delhi6);

    $names = CurrentCompany::run($this->other, fn () => Branch::pluck('name')->all());

    expect($names)->toBe(['Elsewhere'])
        ->and(CurrentCompany::id())->toBe($this->delhi6->id);
});

test('a signed-in user only reaches their own company\'s records by URL', function () {
    Route::middleware(['web', 'auth'])->get('/_test/branches/{branch}', fn (Branch $branch) => $branch->name);

    $user = User::factory()->forCompany($this->delhi6)->create();

    $this->actingAs($user)->get("/_test/branches/{$this->wanneroo->id}")->assertOk()->assertSee('Wanneroo');
    $this->actingAs($user)->get("/_test/branches/{$this->otherBranch->id}")->assertNotFound();
});

test('a user without a company reaches no company records', function () {
    Route::middleware(['web', 'auth'])->get('/_test/branches/{branch}', fn (Branch $branch) => $branch->name);

    $user = User::factory()->create();

    $this->actingAs($user)->get("/_test/branches/{$this->wanneroo->id}")->assertNotFound();
});

test('the signed-in user\'s company is used for role checks', function () {
    Route::middleware(['web', 'auth'])->get('/_test/team', fn () => (string) getPermissionsTeamId());

    $user = User::factory()->forCompany($this->other)->create();

    $this->actingAs($user)->get('/_test/team')->assertOk()->assertSeeText((string) $this->other->id);
});
