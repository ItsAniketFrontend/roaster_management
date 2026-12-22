<?php

declare(strict_types=1);

namespace App\Http\Requests\Roster;

use App\Models\Branch;
use App\Rostering\Week;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class WeekRequest extends FormRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return ['week' => ['required', 'date_format:Y-m-d']];
    }

    /** The first day of the requested week, by the company's week start. */
    public function weekStart(Branch $branch): string
    {
        $branch->loadMissing('company');

        return Week::start((string) $this->validated('week'), $branch->company->week_starts_on);
    }
}
