<?php

declare(strict_types=1);

namespace App\Http\Controllers\Requests;

use App\Actions\DecideLeave;
use App\Enums\RequestStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Rostering\Format;
use App\Rostering\LeaveImpact;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The manager's Requests page: leave waiting for a decision, and recent decisions. */
class LeaveRequestController extends Controller
{
    public function index(Request $request, LeaveImpact $impact): Response
    {
        $this->authorize('viewAny', LeaveRequest::class);
        /** @var User $user */
        $user = $request->user();
        $decided = $request->query('show') === 'decided';

        $requests = $this->visibleTo($user, LeaveRequest::query())
            ->when(
                $decided,
                fn (Builder $q) => $q->whereIn('status', [RequestStatus::Approved->value, RequestStatus::Declined->value])->latest('decided_at'),
                fn (Builder $q) => $q->where('status', RequestStatus::Pending->value)->orderBy('starts_on'),
            )
            ->with(['employee:id,display_name,position,colour', 'leaveType:id,name'])
            ->limit(50)
            ->get();

        $effects = $decided ? [] : $impact->forRequests($requests);

        return Inertia::render('requests/index', [
            'show' => $decided ? 'decided' : 'waiting',
            'waiting' => $this->visibleTo($user, LeaveRequest::query())->where('status', RequestStatus::Pending->value)->count(),
            'requests' => $requests->map(fn (LeaveRequest $leave): array => [
                'id' => $leave->id,
                'employee' => $leave->employee->display_name,
                'position' => $leave->employee->position,
                'colour' => $leave->employee->colour,
                'type' => $leave->leaveType->name,
                'dates' => $this->dates($leave),
                'days' => (int) $leave->starts_on->diffInDays($leave->ends_on) + 1,
                'reason' => $leave->reason,
                'status' => $leave->status->value,
                'statusLabel' => $leave->status->label(),
                'decisionNote' => $leave->decision_note,
                'shifts' => $effects[$leave->id]['shifts'] ?? [],
                'othersOnLeave' => $effects[$leave->id]['othersOnLeave'] ?? [],
            ])->values()->all(),
        ]);
    }

    public function approve(Request $request, LeaveRequest $leaveRequest, DecideLeave $decide): RedirectResponse
    {
        $this->authorize('decide', $leaveRequest);
        /** @var User $user */
        $user = $request->user();
        $removed = $decide->approve($leaveRequest, $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Leave approved.'.($removed > 0 ? " {$removed} ".($removed === 1 ? 'shift' : 'shifts').' removed from the roster.' : '')]);

        return back();
    }

    public function decline(Request $request, LeaveRequest $leaveRequest, DecideLeave $decide): RedirectResponse
    {
        $this->authorize('decide', $leaveRequest);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:200']]);
        /** @var User $user */
        $user = $request->user();
        $decide->decline($leaveRequest, $user, $data['note'] ?? null);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Leave declined.']);

        return back();
    }

    /**
     * @param  Builder<LeaveRequest>  $query
     * @return Builder<LeaveRequest>
     */
    private function visibleTo(User $user, Builder $query): Builder
    {
        if ($user->hasRole(Role::CompanyAdmin->value) || $user->is_platform_admin) {
            return $query;
        }

        $managed = $user->managedBranches()->pluck('branches.id');

        return $query->whereHas('employee.branches', fn (Builder $q) => $q->whereIn('branches.id', $managed));
    }

    /** "Tue 29 Dec" or "Tue 29 – Wed 30 Dec" */
    private function dates(LeaveRequest $leave): string
    {
        $from = $leave->starts_on->toDateString();
        $to = $leave->ends_on->toDateString();

        return $from === $to ? Format::day($from) : Format::day($from).' – '.Format::day($to);
    }
}
