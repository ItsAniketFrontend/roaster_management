<?php

use App\Enums\Role;
use App\Models\User;
use App\Support\CurrentCompany;
use Database\Seeders\Delhi6Seeder;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are sent to the login page', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

test('the Super admin sees this week at each branch, after the page shows', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-22 09:00', new DateTimeZone('Australia/Perth')));
    $seeder = new Delhi6Seeder;
    $seeder->run();

    $admin = User::factory()->forCompany($seeder->company)->create(['name' => 'Delhi Admin']);
    CurrentCompany::run($seeder->company, fn () => $admin->assignRole(Role::CompanyAdmin->value));
    CurrentCompany::set(null);

    $this->actingAs($admin)->get('/dashboard')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('firstName', 'Delhi')
            ->where('waiting', 1)
            ->where('people', 13)
            ->missing('branches')
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->has('branches', 2)
                ->where('branches.1.name', 'Wanneroo')
                ->where('branches.1.issues', 3)
                ->where('branches.1.roster.status', 'published')
                ->has('branches.1.today')));
});

test('employees go to their app', function () {
    $seeder = new Delhi6Seeder;
    $seeder->run();
    $staff = User::factory()->forCompany($seeder->company)->create();
    CurrentCompany::run($seeder->company, fn () => $staff->assignRole(Role::Employee->value));
    CurrentCompany::set(null);

    $this->actingAs($staff)->get('/dashboard')->assertRedirect('/app');
});
