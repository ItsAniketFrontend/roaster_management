<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ShiftKind;
use App\Models\Concerns\BelongsToCompany;
use Carbon\CarbonImmutable;
use Database\Factories\ShiftFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A timed shift (UTC start and end) or an all-day duty, on one branch's roster.
 *
 * @property int $id
 * @property int $branch_id
 * @property int $roster_id
 * @property int|null $employee_id
 * @property ShiftKind $kind
 * @property CarbonImmutable $roster_date
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property int $break_minutes
 * @property string|null $duty_label
 * @property string|null $note
 * @property int|null $shift_template_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property-read Employee|null $employee
 * @property-read Branch $branch
 * @property-read Roster $roster
 */
#[Fillable(['branch_id', 'roster_id', 'employee_id', 'kind', 'roster_date', 'starts_at', 'ends_at', 'break_minutes', 'duty_label', 'note', 'shift_template_id'])]
class Shift extends Model
{
    /** @use HasFactory<ShiftFactory> */
    use BelongsToCompany, HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'kind' => ShiftKind::class,
            'roster_date' => 'date:Y-m-d',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'break_minutes' => 'integer',
        ];
    }

    public function isDuty(): bool
    {
        return $this->kind === ShiftKind::Duty;
    }

    /** Paid hours: end − start − unpaid break; duties count 0 (BUSINESS_RULES.md). */
    public function paidHours(): float
    {
        if ($this->isDuty() || $this->starts_at === null || $this->ends_at === null) {
            return 0.0;
        }

        $minutes = $this->starts_at->diffInMinutes($this->ends_at) - $this->break_minutes;

        return max(0, $minutes) / 60;
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Roster, $this> */
    public function roster(): BelongsTo
    {
        return $this->belongsTo(Roster::class);
    }
}
