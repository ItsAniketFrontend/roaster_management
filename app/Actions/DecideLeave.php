<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\RequestStatus;
use App\Models\LeaveRequest;
use App\Models\Roster;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A manager approves or declines leave (BUSINESS_RULES.md, "Leave requests").
 * Approving removes the person's shifts in the period at every branch and
 * marks those weeks as changed.
 */
final class DecideLeave
{
    /** @return int how many shifts were removed */
    public function approve(LeaveRequest $request, User $by): int
    {
        return DB::transaction(function () use ($request, $by): int {
            $request = $this->lockPending($request);

            $shifts = Shift::query()
                ->where('employee_id', $request->employee_id)
                ->whereBetween('roster_date', [$request->starts_on->toDateString(), $request->ends_on->toDateString()])
                ->get(['id', 'roster_id']);

            if ($shifts->isNotEmpty()) {
                Shift::query()->whereKey($shifts->pluck('id'))->delete();
                Roster::query()->whereKey($shifts->pluck('roster_id')->unique())->get()->each(fn (Roster $roster) => $roster->markChanged());
            }

            $request->forceFill(['status' => RequestStatus::Approved, 'decided_by' => $by->id, 'decided_at' => now()])->save();

            return $shifts->count();
        });
    }

    public function decline(LeaveRequest $request, User $by, ?string $note): void
    {
        DB::transaction(function () use ($request, $by, $note): void {
            $this->lockPending($request)
                ->forceFill(['status' => RequestStatus::Declined, 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note])
                ->save();
        });
    }

    private function lockPending(LeaveRequest $request): LeaveRequest
    {
        $locked = LeaveRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

        if ($locked->status !== RequestStatus::Pending) {
            throw ValidationException::withMessages(['request' => 'This request was already '.strtolower($locked->status->label()).'.']);
        }

        return $locked;
    }
}
