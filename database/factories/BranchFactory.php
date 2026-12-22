<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Company;
use App\Models\TradingHour;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->city();

        return [
            'company_id' => Company::factory(),
            'name' => $name,
            'code' => Str::upper(Str::substr(Str::slug($name, ''), 0, 3)),
            'timezone' => 'Australia/Perth',
            'clock_in_radius_m' => 150,
        ];
    }

    /** Open every day; Friday and Saturday until 11pm, like the prototype. */
    public function withTradingHours(): static
    {
        return $this->afterCreating(function (Branch $branch): void {
            foreach (range(1, 7) as $weekday) {
                TradingHour::factory()->for($branch)->create([
                    'company_id' => $branch->company_id,
                    'weekday' => $weekday,
                    'opens_at' => '09:00:00',
                    'closes_at' => in_array($weekday, [5, 6], true) ? '23:00:00' : '22:00:00',
                ]);
            }
        });
    }
}
