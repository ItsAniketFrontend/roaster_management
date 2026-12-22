<?php

namespace Database\Factories;

use App\Enums\RosterStatus;
use App\Models\Branch;
use App\Models\Roster;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Roster>
 */
class RosterFactory extends Factory
{
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'company_id' => fn (array $attributes) => Branch::withoutGlobalScopes()->whereKey($attributes['branch_id'])->value('company_id'),
            'week_start' => '2026-12-21',
            'status' => RosterStatus::Draft,
        ];
    }
}
