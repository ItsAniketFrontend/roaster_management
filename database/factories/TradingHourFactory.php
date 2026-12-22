<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\TradingHour;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TradingHour>
 */
class TradingHourFactory extends Factory
{
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'company_id' => fn (array $attributes) => Branch::withoutGlobalScopes()->whereKey($attributes['branch_id'])->value('company_id'),
            'weekday' => 1,
            'opens_at' => '09:00:00',
            'closes_at' => '22:00:00',
            'is_closed' => false,
        ];
    }

    public function closed(): static
    {
        return $this->state(['opens_at' => null, 'closes_at' => null, 'is_closed' => true]);
    }
}
