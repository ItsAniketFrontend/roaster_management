<?php

use App\Enums\Role;
use App\Enums\RosterStatus;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Roster;
use App\Models\Shift;
use App\Models\TimeOff;
use App\Models\User;
use App\Support\CurrentCompany;
use Database\Seeders\Delhi6Seeder;
use Illuminate\Support\Facades\DB;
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

        $this->employee = User::factory()->forCompany($this->company)->create();
        $this->employee->assignRole(Role::Employee->value);
    });

    $other = Company::factory()->create();
    $this->outsider = User::factory()->forCompany($other)->create();
    CurrentCompany::run($other, fn () => $this->outsider->assignRole(Role::CompanyAdmin->value));
    CurrentCompany::set(null);

    $this->week = Delhi6Seeder::WEEK;
});

function shiftInput(Employee $employee, array $overrides = []): array
{
    return ['employee_id' => $employee->id, 'date' => '2026-12-23', 'kind' => 'timed', 'start' => '17:00', 'end' => '21:00', 'break_minutes' => 0, ...$overrides];
}

test('the Super admin sees the week with its people, issues and status', function () {
    $this->actingAs($this->admin)
        ->get("/branches/{$this->wanneroo->id}/roster?week=2026-12-23")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('roster/show')
            ->where('week.start', '2026-12-21')
            ->where('roster.status', 'published')
            ->has('employees', 13)
            ->has('issues', 3)
            ->where('summary.shifts', 48)
            ->where('days.4.holiday', 'Christmas')
            ->where('can.edit', true));
});

test('/roster opens the first branch the user may see', function () {
    $this->actingAs($this->srManager)->get('/roster')->assertRedirect("/branches/{$this->sr->id}/roster");
});

test('a branch manager can\'t open another branch, an employee none, another company\'s admin gets 404', function () {
    $url = "/branches/{$this->wanneroo->id}/roster";

    $this->actingAs($this->srManager)->get($url)->assertForbidden();
    $this->actingAs($this->employee)->get($url)->assertForbidden();
    $this->actingAs($this->outsider)->get($url)->assertNotFound();
    $this->actingAs($this->outsider)->post("/branches/{$this->wanneroo->id}/shifts", shiftInput($this->people['Harleen']))->assertNotFound();
});

test('adding a shift saves it in UTC and marks a published week as changed', function () {
    $this->actingAs($this->admin)
        ->post("/branches/{$this->wanneroo->id}/shifts", shiftInput($this->people['Harleen']))
        ->assertRedirect("/branches/{$this->wanneroo->id}/roster?week={$this->week}")
        ->assertSessionHasNoErrors();

    CurrentCompany::set($this->company);
    $shift = Shift::query()->where('employee_id', $this->people['Harleen']->id)->where('roster_date', '2026-12-23')->firstOrFail();

    expect($shift->starts_at->toDateTimeString())->toBe('2026-12-23 09:00:00') // 5pm Perth
        ->and($shift->ends_at->toDateTimeString())->toBe('2026-12-23 13:00:00')
        ->and(Roster::query()->where('branch_id', $this->wanneroo->id)->firstOrFail()->status)->toBe(RosterStatus::PublishedWithChanges);
});

test('an overnight shift ends the next day', function () {
    $this->actingAs($this->admin)->post("/branches/{$this->wanneroo->id}/shifts", shiftInput($this->people['Harleen'], ['start' => '22:00', 'end' => '02:00']))->assertSessionHasNoErrors();

    CurrentCompany::set($this->company);
    $shift = Shift::query()->where('employee_id', $this->people['Harleen']->id)->where('roster_date', '2026-12-23')->firstOrFail();

    expect($shift->ends_at->diffInHours($shift->starts_at, true))->toBe(4.0);
});

test('an overlapping shift is refused with the reason', function () {
    // Gajalpreet works 8:30am–3:30pm on Wed 23 Dec.
    $this->actingAs($this->admin)
        ->post("/branches/{$this->wanneroo->id}/shifts", shiftInput($this->people['Gajalpreet'], ['start' => '14:00', 'end' => '18:00']))
        ->assertSessionHasErrors(['shift' => "Overlaps Gajalpreet's 8:30am–3:30pm shift at Wanneroo"]);
});

test('someone who doesn\'t work at the branch can\'t be rostered there', function () {
    $this->actingAs($this->admin)
        ->post("/branches/{$this->sr->id}/shifts", shiftInput($this->people['Harleen']))
        ->assertSessionHasErrors(['employee_id' => "This person doesn't work at SR."]);
});

test('a shift can be changed, moved to someone else, and deleted', function () {
    CurrentCompany::set($this->company);
    $shift = Shift::query()->where('employee_id', $this->people['Harleen']->id)->orderBy('roster_date')->firstOrFail();
    CurrentCompany::set(null);

    $this->actingAs($this->admin)
        ->patch("/branches/{$this->wanneroo->id}/shifts/{$shift->id}", shiftInput($this->people['Bhavi Chaudhari'], ['date' => '2026-12-26', 'start' => '18:00', 'end' => '21:00']))
        ->assertSessionHasNoErrors();

    expect($shift->fresh()->employee_id)->toBe($this->people['Bhavi Chaudhari']->id);

    $this->actingAs($this->admin)->delete("/branches/{$this->wanneroo->id}/shifts/{$shift->id}")->assertRedirect();

    expect($shift->fresh()->trashed())->toBeTrue();
});

test('a shift can\'t be reached through another branch\'s URL', function () {
    CurrentCompany::set($this->company);
    $wanneroosShift = Shift::query()->where('branch_id', $this->wanneroo->id)->firstOrFail();
    CurrentCompany::set(null);

    $this->actingAs($this->srManager)->delete("/branches/{$this->sr->id}/shifts/{$wanneroosShift->id}")->assertNotFound();
});

test('publishing keeps a new snapshot', function () {
    $this->actingAs($this->admin)->post("/branches/{$this->wanneroo->id}/roster/publish", ['week' => $this->week])->assertRedirect();

    CurrentCompany::set($this->company);
    $roster = Roster::query()->where('branch_id', $this->wanneroo->id)->firstOrFail();

    expect($roster->version)->toBe(2)->and($roster->snapshots()->count())->toBe(2);
});

test('copying last week brings its shifts forward a week, as a draft', function () {
    $this->actingAs($this->admin)->post("/branches/{$this->wanneroo->id}/roster/copy-previous", ['week' => '2026-12-28'])->assertRedirect();

    CurrentCompany::set($this->company);
    $next = Roster::query()->where('branch_id', $this->wanneroo->id)->where('week_start', '2026-12-28')->firstOrFail();

    expect($next->shifts()->count())->toBe(49)->and($next->status)->toBe(RosterStatus::Draft);
});

test('clearing a week removes its shifts', function () {
    $this->actingAs($this->admin)->post("/branches/{$this->wanneroo->id}/roster/clear", ['week' => $this->week])->assertRedirect();

    CurrentCompany::set($this->company);
    expect(Shift::query()->where('branch_id', $this->wanneroo->id)->count())->toBe(0)
        ->and(Shift::query()->where('branch_id', $this->sr->id)->count())->toBe(5);
});

test('days off can be marked and cleared, only for people at the branch', function () {
    $this->actingAs($this->admin)->post("/branches/{$this->wanneroo->id}/time-off", ['employee_id' => $this->people['Harleen']->id, 'date' => '2026-12-22', 'kind' => 'day_off'])->assertRedirect();
    $this->actingAs($this->admin)->post("/branches/{$this->sr->id}/time-off", ['employee_id' => $this->people['Harleen']->id, 'date' => '2026-12-22', 'kind' => 'day_off'])->assertNotFound();

    CurrentCompany::set($this->company);
    $off = TimeOff::query()->where('employee_id', $this->people['Harleen']->id)->firstOrFail();
    CurrentCompany::set(null);

    $this->actingAs($this->admin)->delete("/branches/{$this->wanneroo->id}/time-off/{$off->id}")->assertRedirect();
    expect(TimeOff::withoutGlobalScopes()->find($off->id))->toBeNull();
});

test('the 20-second poll gets only the roster status, without building the grid', function () {
    $version = app(HandleInertiaRequests::class)->version(request());

    DB::enableQueryLog();

    $this->actingAs($this->admin)
        ->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) $version,
            'X-Inertia-Partial-Component' => 'roster/show',
            'X-Inertia-Partial-Data' => 'roster',
        ])
        ->get("/branches/{$this->wanneroo->id}/roster?week={$this->week}")
        ->assertOk()
        ->assertJsonPath('props.roster.status', 'published')
        ->assertJsonMissingPath('props.shifts');

    $shiftQueries = array_filter(DB::getQueryLog(), fn (array $q): bool => str_contains($q['query'], '"shifts"'));
    expect($shiftQueries)->toBeEmpty();
});
