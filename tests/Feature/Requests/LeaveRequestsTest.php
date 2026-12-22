<?php

use App\Enums\RequestStatus;
use App\Enums\Role;
use App\Enums\RosterStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Roster;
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
        $this->sr = Branch::query()->where('name', 'SR')->firstOrFail();
        $this->annual = LeaveType::query()->where('name', 'Annual')->firstOrFail();

        $this->admin = User::factory()->forCompany($this->company)->create();
        $this->admin->assignRole(Role::CompanyAdmin->value);

        $this->srManager = User::factory()->forCompany($this->company)->create();
        $this->srManager->assignRole(Role::BranchManager->value);
        $this->srManager->managedBranches()->attach($this->sr);

        $this->gajalpreet = User::factory()->forCompany($this->company)->create();
        $this->gajalpreet->assignRole(Role::Employee->value);
        $this->people['Gajalpreet']->user()->associate($this->gajalpreet)->save();

        // Gajalpreet asks for the weekend she is rostered on.
        $this->weekend = LeaveRequest::query()->create([
            'employee_id' => $this->people['Gajalpreet']->id,
            'leave_type_id' => $this->annual->id,
            'starts_on' => '2026-12-26',
            'ends_on' => '2026-12-27',
            'status' => RequestStatus::Pending,
        ]);
    });

    $other = Company::factory()->create();
    $this->outsider = User::factory()->forCompany($other)->create();
    CurrentCompany::run($other, fn () => $this->outsider->assignRole(Role::CompanyAdmin->value));
    CurrentCompany::set(null);
});

test('managers see waiting requests with the shifts they would remove', function () {
    $this->actingAs($this->admin)->get('/requests')->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('requests/index')
            ->where('waiting', 2)
            ->has('requests', 2)
            ->where('requests.0.employee', 'Gajalpreet')
            ->where('requests.0.dates', 'Sat 26 Dec – Sun 27 Dec')
            ->has('requests.0.shifts', 2)
            ->where('requests.1.employee', 'Manpreet Kaur'));
});

test('approving removes the person\'s shifts in the period and marks the week changed', function () {
    $this->actingAs($this->admin)->post("/leave-requests/{$this->weekend->id}/approve")->assertRedirect();

    CurrentCompany::set($this->company);
    expect($this->weekend->fresh()->status)->toBe(RequestStatus::Approved)
        ->and(Shift::query()->where('employee_id', $this->people['Gajalpreet']->id)->whereBetween('roster_date', ['2026-12-26', '2026-12-27'])->count())->toBe(0)
        ->and(Shift::query()->where('employee_id', $this->people['Gajalpreet']->id)->count())->toBeGreaterThan(0)
        ->and(Roster::query()->where('branch_id', $this->wanneroo->id)->firstOrFail()->status)->toBe(RosterStatus::PublishedWithChanges);
});

test('declining keeps the shifts and records the note; a decided request can\'t be decided again', function () {
    $this->actingAs($this->admin)->post("/leave-requests/{$this->weekend->id}/decline", ['note' => 'Busy weekend, sorry'])->assertSessionHasNoErrors();

    expect($this->weekend->fresh()->status)->toBe(RequestStatus::Declined)
        ->and($this->weekend->fresh()->decision_note)->toBe('Busy weekend, sorry');

    $this->actingAs($this->admin)->post("/leave-requests/{$this->weekend->id}/approve")->assertSessionHasErrors('request');
});

test('only managers of the person decide; other companies get 404', function () {
    $this->actingAs($this->srManager)->post("/leave-requests/{$this->weekend->id}/approve")->assertForbidden();
    $this->actingAs($this->gajalpreet)->post("/leave-requests/{$this->weekend->id}/approve")->assertForbidden();
    $this->actingAs($this->gajalpreet)->get('/requests')->assertForbidden();
    $this->actingAs($this->outsider)->post("/leave-requests/{$this->weekend->id}/approve")->assertNotFound();
});

test('an employee requests leave from tomorrow on, without overlaps', function () {
    $this->actingAs($this->gajalpreet)
        ->post('/app/leave-requests', ['leave_type_id' => $this->annual->id, 'starts_on' => '2026-12-22', 'ends_on' => '2026-12-22'])
        ->assertSessionHasErrors(['starts_on' => 'Leave can start from tomorrow at the earliest.']);

    $this->actingAs($this->gajalpreet)
        ->post('/app/leave-requests', ['leave_type_id' => $this->annual->id, 'starts_on' => '2026-12-27', 'ends_on' => '2026-12-28'])
        ->assertSessionHasErrors(['starts_on' => 'You already have leave requested or approved in these dates.']);

    $this->actingAs($this->gajalpreet)
        ->post('/app/leave-requests', ['leave_type_id' => $this->annual->id, 'starts_on' => '2027-01-04', 'ends_on' => '2027-01-05', 'reason' => 'Family visit'])
        ->assertSessionHasNoErrors();

    CurrentCompany::set($this->company);
    expect(LeaveRequest::query()->where('employee_id', $this->people['Gajalpreet']->id)->count())->toBe(2);
});

test('an employee cancels only their own pending request', function () {
    CurrentCompany::set($this->company);
    $manpreets = LeaveRequest::query()->where('employee_id', $this->people['Manpreet Kaur']->id)->firstOrFail();
    CurrentCompany::set(null);

    $this->actingAs($this->gajalpreet)->post("/app/leave-requests/{$manpreets->id}/cancel")->assertForbidden();
    $this->actingAs($this->gajalpreet)->post("/app/leave-requests/{$this->weekend->id}/cancel")->assertRedirect();

    expect($this->weekend->fresh()->status)->toBe(RequestStatus::Cancelled);
});
