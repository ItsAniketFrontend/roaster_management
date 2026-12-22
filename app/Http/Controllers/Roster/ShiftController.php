<?php

declare(strict_types=1);

namespace App\Http\Controllers\Roster;

use App\Actions\SaveShift;
use App\Http\Controllers\Controller;
use App\Http\Requests\Roster\SaveShiftRequest;
use App\Models\Branch;
use App\Models\Shift;
use App\Rostering\Issue;
use App\Rostering\Week;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/** Shifts on one branch's roster; `{shift}` is scoped to `{branch}`. */
class ShiftController extends Controller
{
    public function store(SaveShiftRequest $request, Branch $branch, SaveShift $save): RedirectResponse
    {
        $this->authorize('manageRoster', $branch);
        $result = $save->handle($branch, $request->shiftInput(), null, $request->user());

        return $this->back($branch, $result['shift'], $result['issues'], 'Shift added.');
    }

    public function update(SaveShiftRequest $request, Branch $branch, Shift $shift, SaveShift $save): RedirectResponse
    {
        $this->authorize('manageRoster', $branch);
        $result = $save->handle($branch, $request->shiftInput(), $shift, $request->user());

        return $this->back($branch, $result['shift'], $result['issues'], 'Shift saved.');
    }

    public function destroy(Branch $branch, Shift $shift): RedirectResponse
    {
        $this->authorize('manageRoster', $branch);
        $shift->delete();
        $shift->roster->markChanged();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Shift deleted.']);

        return $this->toWeek($branch, $shift);
    }

    /** @param  list<Issue>  $issues  warnings: saved, but shown */
    private function back(Branch $branch, Shift $shift, array $issues, string $message): RedirectResponse
    {
        Inertia::flash('toast', $issues === []
            ? ['type' => 'success', 'message' => $message]
            : ['type' => 'warning', 'message' => $message.' '.$issues[0]->message.'.']);

        return $this->toWeek($branch, $shift);
    }

    private function toWeek(Branch $branch, Shift $shift): RedirectResponse
    {
        $branch->loadMissing('company');

        return to_route('roster.show', [$branch, 'week' => Week::start($shift->roster_date->toDateString(), $branch->company->week_starts_on)]);
    }
}
