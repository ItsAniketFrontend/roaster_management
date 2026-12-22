<?php

namespace Database\Factories;

use App\Enums\EmployeeStatus;
use App\Enums\EmploymentType;
use App\Models\Company;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    public function definition(): array
    {
        $first = fake()->firstName();
        $last = fake()->lastName();

        return [
            'company_id' => Company::factory(),
            'first_name' => $first,
            'last_name' => $last,
            'display_name' => "{$first} {$last}",
            'position' => 'Team member',
            'colour' => fake()->randomElement(['#2639e0', '#e0352b', '#d98a00', '#5b3df5', '#0f8a6a']),
            'employment_type' => EmploymentType::Casual,
            'hourly_rate' => '30.00',
            'include_in_auto_fill' => true,
            'status' => EmployeeStatus::Active,
        ];
    }

    public function archived(): static
    {
        return $this->state(['status' => EmployeeStatus::Archived]);
    }
}
