<?php

declare(strict_types=1);

namespace App\Http\Controllers\Roster;

use App\Enums\TimeOffKind;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Roster;
use App\Models\TimeOff;
use App\Rostering\Week;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Day off / unavailable, marked from a branch's roster for someone who works there. */
class TimeOffController extends Controller
{
    public function store(Request $request, Branch $branch): RedirectResponse
    {
        $this->authorize('manageRoster', $branch);

        $data = $request->validate([
            'employee_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'kind' => ['required', Rule::enum(TimeOffKind::class)],
        ]);

        $employee = $branch->employees()->whereKey($data['employee_id'])->firstOrFail();

        TimeOff::query()->updateOrCreate(
            ['employee_id' => $employee->id, 'date' => $data['date']],
            ['kind' => $data['kind'], 'created_by' => $request->user()?->id],
        );

        return $this->changed($branch, $data['date'], TimeOffKind::from($data['kind'])->label().' marked.');
    }

    public function destroy(Branch $branch, TimeOff $timeOff): RedirectResponse
    {
        $this->authorize('manageRoster', $branch);
        abort_unless($branch->employees()->whereKey($timeOff->employee_id)->exists(), 404);

        $date = $timeOff->date->toDateString();
        $timeOff->delete();

        return $this->changed($branch, $date, 'Cleared.');
    }

    private function changed(Branch $branch, string $date, string $message): RedirectResponse
    {
        $branch->loadMissing('company');
        $weekStart = Week::start($date, $branch->company->week_starts_on);
        Roster::forWeek($branch, $weekStart)->markChanged();
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('roster.show', [$branch, 'week' => $weekStart]);
    }
}
