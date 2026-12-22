<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Database\Factories\TradingHourFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A branch's usual opening hours for one weekday, in branch-local time.
 *
 * @property int $id
 * @property int $branch_id
 * @property int $weekday 1 = Monday ... 7 = Sunday
 * @property string|null $opens_at "HH:MM:SS"
 * @property string|null $closes_at "HH:MM:SS"; earlier than opens_at when trading past midnight
 * @property bool $is_closed
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Branch $branch
 */
#[Fillable(['branch_id', 'weekday', 'opens_at', 'closes_at', 'is_closed'])]
class TradingHour extends Model
{
    /** @use HasFactory<TradingHourFactory> */
    use BelongsToCompany, HasFactory;

    protected function casts(): array
    {
        return [
            'weekday' => 'integer',
            'is_closed' => 'boolean',
        ];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
