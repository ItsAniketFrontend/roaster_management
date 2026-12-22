<?php

use App\Enums\Role;
use App\Models\Branch;
use App\Models\Shift;
use App\Models\User;
use App\Support\CurrentCompany;
use Database\Seeders\Delhi6Seeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(new DateTimeImmutable('2026-12-22 09:00', new DateTimeZone('Australia/Perth')));

    $seeder = new Delhi6Seeder;
    $seeder->run();
    $this->company = $seeder->company;
    $this->people = $seeder->employees;

    CurrentCompany::run($this->company, function () {
        $this->wanneroo = Branch::query()->where('name', 'Wanneroo')->firstOrFail();
        $this->user = User::factory()->forCompany($this->company)->create();
        $this->user->assignRole(Role::Employee->value);
        $this->people['Gajalpreet']->user()->associate($this->user)->save();
    });
    CurrentCompany::set(null);
});

test('my shifts shows the published week in Perth time, with the next shift first', function () {
    // 9am Perth on Tue 22 Dec: Gajalpreet's shift later today is next.
    $this->actingAs($this->user)->get('/app')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('app/index')
            ->where('me.firstName', 'Gajalpreet')
            ->where('weeks.0.title', 'This week')
            ->where('weeks.0.published', true)
            ->where('weeks.1.published', false)
            ->where('next.when', 'Today')
            ->where('weeks.0.days.1.isToday', true));
});

test('changes not yet published stay hidden from staff', function () {
    CurrentCompany::set($this->company);
    Shift::query()->where('employee_id', $this->people['Gajalpreet']->id)->delete();
    CurrentCompany::set(null);

    $this->actingAs($this->user)->get('/app')
        ->assertInertia(fn (Assert $page) => $page->whereNot('next', null));
});

test('a login that isn\'t linked to a team member is told so', function () {
    $loose = User::factory()->forCompany($this->company)->create();
    CurrentCompany::run($this->company, fn () => $loose->assignRole(Role::Employee->value));

    $this->actingAs($loose)->get('/app')->assertForbidden();
});
