<?php

use App\Enums\Role;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Holiday;
use App\Models\ShiftTemplate;
use App\Models\TradingHour;
use App\Models\User;
use App\Support\CurrentCompany;
use Database\Seeders\Delhi6Seeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(new DateTimeImmutable('2026-12-22 09:00', new DateTimeZone('Australia/Perth')));
    $seeder = new Delhi6Seeder;
    $seeder->run();
    $this->company = $seeder->company;

    CurrentCompany::run($this->company, function () {
        $this->wanneroo = Branch::query()->where('name', 'Wanneroo')->firstOrFail();
        $this->admin = User::factory()->forCompany($this->company)->create();
        $this->admin->assignRole(Role::CompanyAdmin->value);
        $this->manager = User::factory()->forCompany($this->company)->create();
        $this->manager->assignRole(Role::BranchManager->value);
        $this->manager->managedBranches()->attach($this->wanneroo);
        $this->template = ShiftTemplate::query()->orderBy('sort_order')->firstOrFail();
        $this->holiday = Holiday::query()->firstOrFail();
    });

    $other = Company::factory()->create();
    $this->outsider = User::factory()->forCompany($other)->create();
    CurrentCompany::run($other, fn () => $this->outsider->assignRole(Role::CompanyAdmin->value));
    CurrentCompany::set(null);
});

function weekHours(array $overrides = []): array
{
    return array_map(fn (int $day) => ['weekday' => $day, 'closed' => false, 'opens' => '09:00', 'closes' => '22:00', ...($overrides[$day] ?? [])], range(1, 7));
}

test('the Super admin sees the rules, branches with trading hours, holidays and templates', function () {
    $this->actingAs($this->admin)->get('/company')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('company/index')
            ->where('company.minRestHours', 10)
            ->where('company.minStaff', 2)
            ->has('branches', 2)
            ->has('branches.1.hours', 7)
            ->where('branches.1.hours.4.closes', '23:00')
            ->where('holidays.0.name', 'Christmas')
            ->has('templates', 3));
});

test('only the Super admin can change company settings', function () {
    $this->actingAs($this->manager)->get('/company')->assertForbidden();
    $this->actingAs($this->manager)->put('/company/rules', ['min_rest_hours' => 8, 'min_staff' => 1, 'week_starts_on' => 1])->assertForbidden();
    $this->actingAs($this->manager)->put("/company/branches/{$this->wanneroo->id}", ['name' => 'X', 'hours' => weekHours()])->assertForbidden();
    $this->actingAs($this->outsider)->put("/company/branches/{$this->wanneroo->id}", ['name' => 'X', 'hours' => weekHours()])->assertNotFound();
    $this->actingAs($this->outsider)->delete("/company/holidays/{$this->holiday->id}")->assertNotFound();
    $this->actingAs($this->outsider)->delete("/company/templates/{$this->template->id}")->assertNotFound();
});

test('changing the rest rule changes the roster\'s issues', function () {
    $this->actingAs($this->admin)->put('/company/rules', ['min_rest_hours' => 8, 'min_staff' => 2, 'week_starts_on' => 1])->assertSessionHasNoErrors();

    // Inderjit's 9h rest is fine under an 8h rule.
    $this->actingAs($this->admin)->get("/branches/{$this->wanneroo->id}/roster?week=2026-12-21")
        ->assertInertia(fn (Assert $page) => $page->has('issues', 0));
});

test('trading hours are saved per weekday and closing must be after opening', function () {
    $this->actingAs($this->admin)
        ->put("/company/branches/{$this->wanneroo->id}", ['name' => 'Wanneroo', 'code' => 'WAN', 'min_staff' => 3, 'hours' => weekHours([7 => ['closed' => true, 'opens' => null, 'closes' => null]])])
        ->assertSessionHasNoErrors();

    CurrentCompany::set($this->company);
    expect(TradingHour::query()->where('branch_id', $this->wanneroo->id)->where('weekday', 7)->value('is_closed'))->toBeTruthy()
        ->and($this->wanneroo->fresh()->min_staff)->toBe(3)
        ->and($this->wanneroo->fresh()->code)->toBe('WAN');
    CurrentCompany::set(null);

    $this->actingAs($this->admin)
        ->put("/company/branches/{$this->wanneroo->id}", ['name' => 'Wanneroo', 'hours' => weekHours([1 => ['opens' => '22:00', 'closes' => '09:00']])])
        ->assertSessionHasErrors(['hours.0.closes' => 'Mon: closing time must be after opening time.']);
});

test('holidays and templates can be added, changed and removed', function () {
    $this->actingAs($this->admin)->post('/company/holidays', ['date' => '2027-01-26', 'name' => 'Australia Day', 'closed' => false])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->delete("/company/holidays/{$this->holiday->id}")->assertRedirect();

    $this->actingAs($this->admin)->post('/company/templates', ['name' => 'Late', 'start' => '18:00', 'ends_at_close' => true, 'close_offset' => 15, 'break_minutes' => 0])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->patch("/company/templates/{$this->template->id}", ['name' => 'Early', 'start' => '08:00', 'ends_at_close' => false, 'end' => '14:00', 'break_minutes' => 30])->assertSessionHasNoErrors();

    CurrentCompany::set($this->company);
    expect(Holiday::query()->pluck('name')->all())->toContain('Australia Day')->not->toContain($this->holiday->name)
        ->and(ShiftTemplate::query()->where('name', 'Late')->value('ends_relative_to_close'))->toBeTruthy()
        ->and($this->template->fresh()->ends_at)->toStartWith('14:00');
});
