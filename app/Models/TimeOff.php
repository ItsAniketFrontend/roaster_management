<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TimeOffKind;
use App\Models\Concerns\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A day off or unavailable day a manager marked on the roster.
 *
 * @property int $id
 * @property int $employee_id
 * @property CarbonImmutable $date
 * @property TimeOffKind $kind
 * @property string|null $note
 * @property-read Employee $employee
 */
#[Fillable(['employee_id', 'date', 'kind', 'note', 'created_by'])]
class TimeOff extends Model
{
    use BelongsToCompany;

    protected $table = 'time_off';

    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'kind' => TimeOffKind::class,
        ];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
