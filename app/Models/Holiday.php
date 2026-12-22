<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Carbon\CarbonImmutable;
use Database\Factories\HolidayFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A date with special trading hours, or closed, for one branch or all of them.
 * Its hours replace the weekday's (BUSINESS_RULES.md, "Trading hours").
 *
 * @property int $id
 * @property int|null $branch_id Null = every branch
 * @property CarbonImmutable $date Branch-local date
 * @property string $name
 * @property string|null $opens_at
 * @property string|null $closes_at
 * @property bool $is_closed
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Branch|null $branch
 */
#[Fillable(['branch_id', 'date', 'name', 'opens_at', 'closes_at', 'is_closed'])]
class Holiday extends Model
{
    /** @use HasFactory<HolidayFactory> */
    use BelongsToCompany, HasFactory;

    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'is_closed' => 'boolean',
        ];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
