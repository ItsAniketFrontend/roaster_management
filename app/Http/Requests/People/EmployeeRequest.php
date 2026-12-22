<?php

declare(strict_types=1);

namespace App\Http\Requests\People;

use App\Enums\EmploymentType;
use App\Enums\Role;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Add or change a team member. Branches must be ones the user may manage. */
class EmployeeRequest extends FormRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['nullable', 'string', 'max:60'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'position' => ['required', 'string', 'max:60'],
            'colour' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'employment_type' => ['required', Rule::enum(EmploymentType::class)],
            'hourly_rate' => ['nullable', 'numeric', 'min:0', 'max:999'],
            'max_hours_per_week' => ['nullable', 'numeric', 'min:0', 'max:80'],
            'branch_ids' => ['required', 'array', 'min:1'],
            'branch_ids.*' => ['integer', Rule::in($this->manageableBranchIds())],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'branch_ids.required' => 'Choose at least one branch.',
            'branch_ids.*.in' => "You can't add people to that branch.",
            'colour.regex' => 'Pick one of the colours.',
        ];
    }

    /** @return list<int> */
    public function manageableBranchIds(): array
    {
        $user = $this->user();

        if (! $user instanceof User) {
            return [];
        }

        $query = Branch::query();

        if (! $user->hasRole(Role::CompanyAdmin->value) && ! $user->is_platform_admin) {
            $query->whereIn('id', $user->managedBranches()->pluck('branches.id'));
        }

        return array_values(array_map(intval(...), $query->pluck('id')->all()));
    }

    /** @return array<string, string> field names in error messages */
    public function attributes(): array
    {
        return [
            'first_name' => 'first name',
            'max_hours_per_week' => 'max hours a week',
        ];
    }

    /** @return array<string, mixed> the employees row */
    public function employee(): array
    {
        $first = $this->string('first_name')->trim()->toString();
        $last = $this->filled('last_name') ? $this->string('last_name')->trim()->toString() : null;

        return [
            'first_name' => $first,
            'last_name' => $last,
            'display_name' => trim($first.' '.($last ?? '')),
            'email' => $this->filled('email') ? $this->string('email')->trim()->lower()->toString() : null,
            'phone' => $this->filled('phone') ? $this->string('phone')->trim()->toString() : null,
            'position' => $this->string('position')->trim()->toString(),
            'colour' => strtolower($this->string('colour')->toString()),
            'employment_type' => $this->string('employment_type')->toString(),
            'hourly_rate' => $this->filled('hourly_rate') ? $this->float('hourly_rate') : null,
            'max_hours_per_week' => $this->filled('max_hours_per_week') && $this->float('max_hours_per_week') > 0 ? $this->float('max_hours_per_week') : null,
        ];
    }

    /** @return list<int> */
    public function branchIds(): array
    {
        return array_values(array_unique(array_map(intval(...), (array) $this->input('branch_ids', []))));
    }
}
