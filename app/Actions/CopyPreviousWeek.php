<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Branch;
use App\Models\Roster;
use App\Models\Shift;
use App\Models\User;
use App\Rostering\Data\ShiftData;
use App\Rostering\Issue;
use App\Rostering\RosterContextLoader;
use App\Rostering\ShiftValidator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Copies last week's shifts at this branch into this week, a week later.
 * Each copy runs the checks against the week as it fills; copies that would
 * break a blocking rule (e.g. overlap) are skipped. Existing shifts stay.
 */
final class CopyPreviousWeek
{
    public function __construct(
        private readonly RosterContextLoader $loader,
        private readonly ShiftValidator $validator,
    ) {}

    /** @return array{copied: int, skipped: int} */
    public function handle(Branch $branch, string $weekStart, ?User $by): array
    {
        return DB::transaction(function () use ($branch, $weekStart, $by): array {
            $previousStart = CarbonImmutable::parse($weekStart)->subWeek()->toDateString();
            $source = Shift::query()
                ->where('branch_id', $branch->id)
                ->whereBetween('roster_date', [$previousStart, CarbonImmutable::parse($previousStart)->addDays(6)->toDateString()])
                ->whereNotNull('employee_id')
                ->orderBy('roster_date')
                ->orderBy('starts_at')
                ->get();

            $context = $this->loader->load($branch, $weekStart);
            $roster = Roster::forWeek($branch, $weekStart);
            $copied = 0;
            $skipped = 0;

            foreach ($source as $shift) {
                $person = $context->employees[(int) $shift->employee_id] ?? null;
                $candidate = new ShiftData(
                    id: null,
                    employeeId: (int) $shift->employee_id,
                    branchId: $branch->id,
                    date: $shift->roster_date->addWeek()->toDateString(),
                    start: $shift->starts_at?->addWeek(),
                    end: $shift->ends_at?->addWeek(),
                    breakMinutes: $shift->break_minutes,
                    isDuty: $shift->isDuty(),
                    dutyLabel: $shift->duty_label,
                    note: $shift->note,
                );

                $blocked = $person === null || array_filter(
                    $this->validator->checkShift($candidate, $context),
                    fn (Issue $issue): bool => $issue->blocks(),
                ) !== [];

                if ($blocked) {
                    $skipped++;

                    continue;
                }

                $copy = $shift->replicate(['roster_id', 'created_by', 'updated_by']);
                $copy->fill([
                    'roster_id' => $roster->id,
                    'roster_date' => $candidate->date,
                    'starts_at' => $candidate->start,
                    'ends_at' => $candidate->end,
                ]);
                $copy->created_by = $by?->id;
                $copy->updated_by = $by?->id;
                $copy->save();

                $person->shifts[] = new ShiftData($copy->id, $candidate->employeeId, $branch->id, $candidate->date, $candidate->start, $candidate->end, $candidate->breakMinutes, $candidate->isDuty);
                $copied++;
            }

            if ($copied > 0) {
                $roster->markChanged();
            }

            return ['copied' => $copied, 'skipped' => $skipped];
        });
    }
}
