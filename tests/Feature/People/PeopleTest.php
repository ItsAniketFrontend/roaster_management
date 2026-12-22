<?php

use App\Enums\EmployeeStatus;
use App\Enums\Role;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Invitation;
use App\Models\User;
use App\Support\CurrentCompany;
use Database\Seeders\Delhi6Seeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $seeder = new Delhi6Seeder;
    $seeder->run();
    $this->company = $seeder->company;
    $this->people = $seeder->employees;

    CurrentCompany::run($this->company, function () {
        $this->wanneroo = Branch::query()->where('name', 'Wanneroo')->firstOrFail();
        $this->sr = Branch::query()->where('name', 'SR')->firstOrFail();

        $this->admin = User::factory()->forCompany($this->company)->create();
        $this->admin->assignRole(Role::CompanyAdmin->value);

        $this->srManager = User::factory()->forCompany($this->company)->create();
        $this->srManager->assignRole(Role::BranchManager->value);
        $this->srManager->managedBranches()->attach($this->sr);

        $this->staff = User::factory()->forCompany($this->company)->create();
        $this->staff->assignRole(Role::Employee->value);
    });

    $other = Company::factory()->create();
    $this->outsider = User::factory()->forCompany($other)->create();
    CurrentCompany::run($other, fn () => $this->outsider->assignRole(Role::CompanyAdmin->value));
    CurrentCompany::set(null);
});

function personInput(array $branchIds, array $overrides = []): array
{
    return ['first_name' => 'Aniket', 'last_name' => 'Sharma', 'position' => 'Kitchen hand', 'colour' => '#5B3DF5', 'employment_type' => 'casual', 'hourly_rate' => 31.5, 'max_hours_per_week' => 20, 'branch_ids' => $branchIds, ...$overrides];
}

test('the Super admin sees everyone; a branch manager only their branch\'s people', function () {
    $this->actingAs($this->admin)->get('/people')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('people/index')->where('people.total', 13)->has('branches', 2));

    $this->actingAs($this->srManager)->get('/people')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('people.total', 1)->where('people.data.0.name', 'Garima')->has('branches', 1));
});

test('people can be searched by name or position', function () {
    $this->actingAs($this->admin)->get('/people?search=gaja')
        ->assertInertia(fn (Assert $page) => $page->where('people.total', 1)->where('people.data.0.name', 'Gajalpreet'));
});

test('employees and other companies can\'t open People', function () {
    $this->actingAs($this->staff)->get('/people')->assertForbidden();
    $this->actingAs($this->outsider)->patch("/people/{$this->people['Harleen']->id}", personInput([1]))->assertNotFound();
    $this->actingAs($this->outsider)->post("/people/{$this->people['Harleen']->id}/archive")->assertNotFound();
    $this->actingAs($this->outsider)->post("/people/{$this->people['Harleen']->id}/invitation")->assertNotFound();
});

test('adding a team member puts them on the chosen branches', function () {
    $this->actingAs($this->admin)->post('/people', personInput([$this->wanneroo->id, $this->sr->id]))->assertSessionHasNoErrors()->assertRedirect();

    CurrentCompany::set($this->company);
    $person = Employee::query()->where('display_name', 'Aniket Sharma')->firstOrFail();

    expect($person->company_id)->toBe($this->company->id)
        ->and($person->colour)->toBe('#5b3df5')
        ->and($person->branches()->pluck('branches.id')->sort()->values()->all())->toBe(collect([$this->wanneroo->id, $this->sr->id])->sort()->values()->all());
});

test('a branch manager can\'t add someone to a branch they don\'t run', function () {
    $this->actingAs($this->srManager)->post('/people', personInput([$this->wanneroo->id]))->assertSessionHasErrors('branch_ids.0');
});

test('a branch manager\'s edit keeps the person\'s other branches', function () {
    $garima = $this->people['Garima'];

    $this->actingAs($this->srManager)->patch("/people/{$garima->id}", personInput([$this->sr->id], ['first_name' => 'Garima', 'last_name' => '']))->assertSessionHasNoErrors();

    CurrentCompany::set($this->company);
    expect($garima->fresh()->display_name)->toBe('Garima')
        ->and($garima->branches()->count())->toBe(2);
});

test('a branch manager can\'t edit someone who works only at another branch', function () {
    $this->actingAs($this->srManager)->patch("/people/{$this->people['Harleen']->id}", personInput([$this->sr->id]))->assertForbidden();
});

test('archiving takes someone off the list and the roster, and can be undone', function () {
    $harleen = $this->people['Harleen'];

    $this->actingAs($this->admin)->post("/people/{$harleen->id}/archive")->assertRedirect();
    expect($harleen->fresh()->status)->toBe(EmployeeStatus::Archived);

    $this->actingAs($this->admin)->get("/branches/{$this->wanneroo->id}/roster?week=2026-12-28")
        ->assertInertia(fn (Assert $page) => $page->has('employees', 12));

    $this->actingAs($this->admin)->post("/people/{$harleen->id}/restore");
    expect($harleen->fresh()->status)->toBe(EmployeeStatus::Active);
});

test('an invite link lets the person set a password once, and logs them in as an employee', function () {
    $harleen = $this->people['Harleen'];

    $response = $this->actingAs($this->admin)->post("/people/{$harleen->id}/invitation")->assertRedirect();
    $url = $response->getSession()->get('inertia.flash_data')['invitation']['url'] ?? null;
    expect($url)->toBeString()->toContain('/invite/');
    $path = parse_url($url, PHP_URL_PATH);

    auth()->logout();

    $this->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('auth/accept-invitation')
        ->where('invitation.name', 'Harleen')
        ->where('invitation.company', 'Delhi 6'));

    $this->post($path, ['email' => 'harleen@example.test', 'password' => 'a-Strong-pass-123', 'password_confirmation' => 'a-Strong-pass-123'])
        ->assertRedirect('/app');

    $user = User::query()->where('email', 'harleen@example.test')->firstOrFail();
    $this->assertAuthenticatedAs($user);

    CurrentCompany::set($this->company);
    expect($user->company_id)->toBe($this->company->id)
        ->and($user->hasRole(Role::Employee->value))->toBeTrue()
        ->and($harleen->fresh()->user_id)->toBe($user->id);

    auth()->logout();
    $this->get($path)->assertInertia(fn (Assert $page) => $page->where('invitation', null));
    $this->post($path, ['email' => 'again@example.test', 'password' => 'a-Strong-pass-123', 'password_confirmation' => 'a-Strong-pass-123'])->assertStatus(410);
});

test('a new invite stops the old link working, and someone with a login can\'t be invited', function () {
    $harleen = $this->people['Harleen'];

    $this->actingAs($this->admin)->post("/people/{$harleen->id}/invitation");
    $this->actingAs($this->admin)->post("/people/{$harleen->id}/invitation");

    CurrentCompany::set($this->company);
    expect(Invitation::query()->where('employee_id', $harleen->id)->count())->toBe(1);

    $harleen->user()->associate($this->staff)->save();
    CurrentCompany::set(null);
    $this->actingAs($this->admin)->post("/people/{$harleen->id}/invitation")->assertForbidden();
});
