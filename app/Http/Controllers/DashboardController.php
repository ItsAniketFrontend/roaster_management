<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\EmployeeStatus;
use App\Enums\RequestStatus;
use App\Enums\Role;
use App\Http\Presenters\RosterWeekPresenter;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Roster;
use App\Rostering\Format;
use App\Rostering\Week;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The manager's home: this week at each of their branches, what needs
 * attention, and who works today. Employees go to their app instead.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, RosterWeekPresenter $presenter): Response|RedirectResponse
    {
        $user = $this->currentUser($request);

        if (! $user->is_platform_admin && ! $user->hasAnyRole([Role::CompanyAdmin->value, Role::BranchManager->value])) {
            return redirect()->route('app.home');
        }

        $user->loadMissing('managedBranches');
        $admin = $user->hasRole(Role::CompanyAdmin->value) || $user->is_platform_admin;
        $managed = $user->managedBranches->pluck('id');
        $branches = Branch::query()->orderBy('name')->get()->filter(fn (Branch $branch): bool => $user->can('view', $branch))->values();

        return Inertia::render('dashboard', [
            'name' => $user->name,
            'waiting' => LeaveRequest::query()
                ->where('status', RequestStatus::Pending->value)
                ->when(! $admin, fn (Builder $q) => $q->whereHas('employee.branches', fn (Builder $b) => $b->whereIn('branches.id', $managed)))
                ->count(),
            'people' => Employee::query()
                ->where('status', EmployeeStatus::Active->value)
                ->when(! $admin, fn (Builder $q) => $q->whereHas('branches', fn (Builder $b) => $b->whereIn('branches.id', $managed)))
                ->count(),
            // The week's rules and coverage per branch: computed after the page shows.
            'branches' => Inertia::defer(fn (): array => $branches->map(function (Branch $branch) use ($presenter): array {
                $branch->loadMissing('company');
                $today = Week::today($branch->timezone);
                $weekStart = Week::start($today, $branch->company->week_starts_on);
                $roster = Roster::query()->where('branch_id', $branch->id)->where('week_start', $weekStart)->first(['id', 'status']);

                return [
                    'id' => $branch->id,
                    'name' => $branch->name,
                    'week' => ['start' => $weekStart, 'label' => Format::shortDate($weekStart).' – '.Format::shortDate(CarbonImmutable::parse($weekStart)->addDays(6)->toDateString())],
                    'roster' => ['status' => $roster->status->value ?? 'draft', 'statusLabel' => $roster?->status->label() ?? 'Draft'],
                ] + $this->card($presenter->overview($branch, $weekStart, $today));
            })->all()),
        ]);
    }

    /**
     * The overview in the shape the page's branch card reads.
     *
     * @param  array{shifts: int, hours: string, wages: string, issues: int, shortPeriods: int, today: list<array{name: string, label: string, band: string}>}  $week
     * @return array{summary: array{shifts: int, hours: string, wages: string}, issues: int, shortPeriods: int, today: list<array{name: string, label: string, band: string}>}
     */
    private function card(array $week): array
    {
        return [
            'summary' => ['shifts' => $week['shifts'], 'hours' => $week['hours'], 'wages' => $week['wages']],
            'issues' => $week['issues'],
            'shortPeriods' => $week['shortPeriods'],
            'today' => $week['today'],
        ];
    }
}
