<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\ShiftKind;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Roster;
use App\Models\Shift;
use App\Models\User;
use App\Rostering\Data\ShiftData;
use App\Rostering\Format;
use App\Rostering\Issue;
use App\Rostering\RosterContextLoader;
use App\Rostering\ShiftValidator;
use App\Rostering\Week;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates or changes a shift after running every check. Blocking issues
 * refuse the save; warnings are returned so the page can show them.
 * The person's row is locked while checking, so two managers can't
 * double-book them at the same moment.
 */
final class SaveShift
{
    public function __construct(
        private readonly RosterContextLoader $loader,
        private readonly ShiftValidator $validator,
    ) {}

    /**
     * @param  array{employee_id: int, date: string, kind?: string, start?: string|null, end?: string|null, break_minutes?: int|null, duty_label?: string|null, note?: string|null, shift_template_id?: int|null}  $input  local date and "HH:MM" times
     * @return array{shift: Shift, issues: list<Issue>}
     *
     * @throws ValidationException when a blocking rule is broken
     */
    public function handle(Branch $branch, array $input, ?Shift $shift, ?User $by): array
    {
        return DB::transaction(function () use ($branch, $input, $shift, $by): array {
            $branch->loadMissing('company');
            Employee::query()->whereKey($input['employee_id'])->lockForUpdate()->firstOrFail();

            $kind = ShiftKind::from($input['kind'] ?? ShiftKind::Timed->value);
            $date = $input['date'];
            [$start, $end] = $kind === ShiftKind::Duty ? [null, null] : $this->times($date, $input['start'] ?? null, $input['end'] ?? null, $branch->timezone);

            $candidate = new ShiftData(
                id: $shift?->id,
                employeeId: (int) $input['employee_id'],
                branchId: $branch->id,
                date: $date,
                start: $start,
                end: $end,
                breakMinutes: (int) ($input['break_minutes'] ?? 0),
                isDuty: $kind === ShiftKind::Duty,
            );

            $weekStart = Week::start($date, $branch->company->week_starts_on);
            $context = $this->loader->load($branch, $weekStart, [$candidate->employeeId]);
            $issues = $this->validator->checkShift($candidate, $context);
            $blocking = array_values(array_filter($issues, fn (Issue $issue): bool => $issue->blocks()));

            if ($blocking !== []) {
                throw ValidationException::withMessages([
                    'shift' => array_map(fn (Issue $issue): string => $issue->message, $blocking),
                ]);
            }

            $previousRoster = $shift?->roster;
            $roster = Roster::forWeek($branch, $weekStart);
            $shift ??= new Shift;

            $shift->fill([
                'branch_id' => $branch->id,
                'roster_id' => $roster->id,
                'employee_id' => $candidate->employeeId,
                'kind' => $kind,
                'roster_date' => $date,
                'starts_at' => $start,
                'ends_at' => $end,
                'break_minutes' => $candidate->breakMinutes,
                'duty_label' => $kind === ShiftKind::Duty ? ($input['duty_label'] ?? 'Duty') : null,
                'note' => $input['note'] ?? null,
                'shift_template_id' => $input['shift_template_id'] ?? null,
            ]);

            if (! $shift->exists) {
                $shift->created_by = $by?->id;
            }

            $shift->updated_by = $by?->id;
            $shift->save();

            $roster->markChanged();

            if ($previousRoster !== null && $previousRoster->id !== $roster->id) {
                $previousRoster->markChanged();
            }

            return ['shift' => $shift, 'issues' => $issues];
        });
    }

    /**
     * UTC start and end for local "HH:MM" times; an end at or before the
     * start is on the next day (an overnight shift).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function times(string $date, ?string $start, ?string $end, string $timezone): array
    {
        if ($start === null || $end === null) {
            throw ValidationException::withMessages(['start' => 'A shift needs a start and an end time.']);
        }

        $from = Format::toMinutes($start);
        $to = Format::toMinutes($end);

        if ($to <= $from) {
            $to += 1440;
        }

        return [ShiftData::instant($date, $from, $timezone), ShiftData::instant($date, $to, $timezone)];
    }
}
