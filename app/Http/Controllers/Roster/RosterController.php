<?php

declare(strict_types=1);

namespace App\Http\Controllers\Roster;

use App\Actions\CopyPreviousWeek;
use App\Actions\PublishRoster;
use App\Http\Controllers\Controller;
use App\Http\Presenters\RosterWeekPresenter;
use App\Http\Requests\Roster\WeekRequest;
use App\Models\Branch;
use App\Models\Roster;
use App\Models\Shift;
use App\Rostering\Week;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class RosterController extends Controller
{
    /** The roster of the first branch the user may open. */
    public function index(Request $request): RedirectResponse
    {
        $this->authorize('viewAny', Branch::class);
        $user = $request->user();
        $user?->loadMissing('managedBranches');

        $branch = Branch::query()->orderBy('name')->get()->first(fn (Branch $branch): bool => (bool) $user?->can('view', $branch));

        abort_if($branch === null, 404, 'No branches yet.');

        return to_route('roster.show', $branch);
    }

    public function show(Request $request, Branch $branch, RosterWeekPresenter $presenter): Response
    {
        $this->authorize('view', $branch);
        $branch->loadMissing('company');

        $week = $request->query('week');
        $date = is_string($week) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $week) === 1 ? $week : Week::today($branch->timezone);

        return Inertia::render('roster/show', $presenter->present(
            $branch,
            Week::start($date, $branch->company->week_starts_on),
            $request->user(),
        ));
    }

    public function publish(WeekRequest $request, Branch $branch, PublishRoster $publish): RedirectResponse
    {
        $this->authorize('manageRoster', $branch);
        $weekStart = $request->weekStart($branch);

        $publish->handle(Roster::forWeek($branch, $weekStart), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Roster published. Staff can now see this week.']);

        return to_route('roster.show', [$branch, 'week' => $weekStart]);
    }

    public function copyPrevious(WeekRequest $request, Branch $branch, CopyPreviousWeek $copy): RedirectResponse
    {
        $this->authorize('manageRoster', $branch);
        $weekStart = $request->weekStart($branch);
        $result = $copy->handle($branch, $weekStart, $request->user());

        Inertia::flash('toast', [
            'type' => $result['copied'] > 0 ? 'success' : 'info',
            'message' => $result['copied'] === 0 && $result['skipped'] === 0
                ? 'Last week has no shifts to copy.'
                : "Copied {$result['copied']} ".($result['copied'] === 1 ? 'shift' : 'shifts')
                    .($result['skipped'] > 0 ? ", skipped {$result['skipped']} that would clash" : '').'.',
        ]);

        return to_route('roster.show', [$branch, 'week' => $weekStart]);
    }

    public function clear(WeekRequest $request, Branch $branch): RedirectResponse
    {
        $this->authorize('manageRoster', $branch);
        $weekStart = $request->weekStart($branch);

        $removed = DB::transaction(function () use ($branch, $weekStart): int {
            $count = Shift::query()
                ->where('branch_id', $branch->id)
                ->whereBetween('roster_date', [$weekStart, CarbonImmutable::parse($weekStart)->addDays(6)->toDateString()])
                ->delete();

            if ($count > 0) {
                Roster::forWeek($branch, $weekStart)->markChanged();
            }

            return (int) $count;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => "Removed {$removed} ".($removed === 1 ? 'shift' : 'shifts').'.']);

        return to_route('roster.show', [$branch, 'week' => $weekStart]);
    }
}
