<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Holiday;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Holiday>
 */
class HolidayFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'branch_id' => null,
            'date' => '2026-12-25',
            'name' => 'Christmas Day',
            'opens_at' => null,
            'closes_at' => null,
            'is_closed' => true,
        ];
    }

    public function forBranch(Branch $branch): static
    {
        return $this->state(['company_id' => $branch->company_id, 'branch_id' => $branch->id]);
    }
}
