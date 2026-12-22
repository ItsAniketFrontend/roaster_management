<?php

namespace Database\Factories;

use App\Enums\RequestStatus;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LeaveRequest>
 */
class LeaveRequestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'employee_id' => Employee::factory(),
            'company_id' => fn (array $a) => Employee::withoutGlobalScopes()->whereKey($a['employee_id'])->value('company_id'),
            'leave_type_id' => fn (array $a) => LeaveType::withoutGlobalScopes()->firstOrCreate(
                ['company_id' => $a['company_id'], 'name' => 'Annual'],
                ['is_paid' => true],
            )->id,
            'starts_on' => '2026-12-29',
            'ends_on' => '2026-12-30',
            'status' => RequestStatus::Pending,
        ];
    }
}
