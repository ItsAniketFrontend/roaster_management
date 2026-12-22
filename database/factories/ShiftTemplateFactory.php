<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\ShiftTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShiftTemplate>
 */
class ShiftTemplateFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => 'Opening',
            'starts_at' => '08:30:00',
            'ends_at' => '15:30:00',
        ];
    }
}
