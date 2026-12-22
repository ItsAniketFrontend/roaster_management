<?php

namespace Database\Factories;

use App\Enums\ShiftKind;
use App\Models\Roster;
use App\Models\Shift;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Times are UTC; 00:30 UTC is 8:30am in Perth.
 *
 * @extends Factory<Shift>
 */
class ShiftFactory extends Factory
{
    public function definition(): array
    {
        return [
            'roster_id' => Roster::factory(),
            'branch_id' => fn (array $a) => Roster::withoutGlobalScopes()->whereKey($a['roster_id'])->value('branch_id'),
            'company_id' => fn (array $a) => Roster::withoutGlobalScopes()->whereKey($a['roster_id'])->value('company_id'),
            'kind' => ShiftKind::Timed,
            'roster_date' => '2026-12-21',
            'starts_at' => '2026-12-21 00:30:00',
            'ends_at' => '2026-12-21 07:30:00',
            'break_minutes' => 0,
        ];
    }
}
