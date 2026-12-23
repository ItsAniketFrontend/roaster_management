<?php

declare(strict_types=1);

namespace App\Http\Requests\Roster;

use App\Enums\ShiftKind;
use App\Models\Branch;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Local date and "HH:MM" times; an end before the start means the next day. */
class SaveShiftRequest extends FormRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $branch = $this->route('branch');
        abort_unless($branch instanceof Branch, 404);

        return [
            'employee_id' => ['required', 'integer', function (string $attribute, mixed $value, Closure $fail) use ($branch): void {
                // Must work at this branch (assigned to it), which also keeps it in the same company.
                if (! DB::table('branch_employee')->where('branch_id', $branch->id)->where('employee_id', $value)->exists()) {
                    $fail("This person doesn't work at {$branch->name}.");
                }
            }],
            'date' => ['required', 'date_format:Y-m-d'],
            'kind' => ['required', Rule::enum(ShiftKind::class)],
            'start' => ['required_if:kind,timed', 'nullable', 'date_format:H:i'],
            'end' => ['required_if:kind,timed', 'nullable', 'date_format:H:i'],
            'break_minutes' => ['nullable', 'integer', 'min:0', 'max:240'],
            'duty_label' => ['required_if:kind,duty', 'nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:120'],
            'shift_template_id' => ['nullable', 'integer', Rule::exists('shift_templates', 'id')->where('company_id', $branch->company_id)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'start.required_if' => 'Enter a start time.',
            'end.required_if' => 'Enter an end time.',
            'duty_label.required_if' => 'Name the duty, e.g. "Training".',
        ];
    }

    /**
     * The validated shift, typed for SaveShift.
     *
     * @return array{employee_id: int, date: string, kind: string, start: string|null, end: string|null, break_minutes: int, duty_label: string|null, note: string|null, shift_template_id: int|null}
     */
    public function shiftInput(): array
    {
        return [
            'employee_id' => $this->integer('employee_id'),
            'date' => $this->string('date')->toString(),
            'kind' => $this->string('kind')->toString(),
            'start' => $this->filled('start') ? $this->string('start')->toString() : null,
            'end' => $this->filled('end') ? $this->string('end')->toString() : null,
            'break_minutes' => $this->integer('break_minutes'),
            'duty_label' => $this->filled('duty_label') ? $this->string('duty_label')->trim()->toString() : null,
            'note' => $this->filled('note') ? $this->string('note')->trim()->toString() : null,
            'shift_template_id' => $this->filled('shift_template_id') ? $this->integer('shift_template_id') : null,
        ];
    }
}
