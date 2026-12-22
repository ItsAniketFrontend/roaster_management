<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\RosterStatus;
use App\Models\Roster;
use App\Models\RosterSnapshot;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Makes a week visible to staff: bumps the version and keeps a snapshot of
 * the shifts, which is what employees see until the next publish
 * (BUSINESS_RULES.md, "Publishing").
 */
final class PublishRoster
{
    public function handle(Roster $roster, ?User $by): RosterSnapshot
    {
        return DB::transaction(function () use ($roster, $by): RosterSnapshot {
            $roster = Roster::query()->whereKey($roster->id)->lockForUpdate()->firstOrFail();

            $shifts = Shift::query()
                ->where('roster_id', $roster->id)
                ->orderBy('roster_date')
                ->orderBy('starts_at')
                ->get()
                ->map(fn (Shift $shift): array => [
                    'id' => $shift->id,
                    'employee_id' => $shift->employee_id,
                    'branch_id' => $shift->branch_id,
                    'kind' => $shift->kind->value,
                    'roster_date' => $shift->roster_date->toDateString(),
                    'starts_at' => $shift->starts_at?->toIso8601ZuluString(),
                    'ends_at' => $shift->ends_at?->toIso8601ZuluString(),
                    'break_minutes' => $shift->break_minutes,
                    'duty_label' => $shift->duty_label,
                    'note' => $shift->note,
                ])
                ->values()
                ->all();

            $roster->version++;
            $roster->revision++;
            $roster->status = RosterStatus::Published;
            $roster->published_at = now()->toImmutable();
            $roster->published_by = $by?->id;
            $roster->save();

            return RosterSnapshot::query()->create([
                'company_id' => $roster->company_id,
                'roster_id' => $roster->id,
                'version' => $roster->version,
                'shifts' => $shifts,
                'published_by' => $by?->id,
                'published_at' => $roster->published_at,
            ]);
        });
    }
}
