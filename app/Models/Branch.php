<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Database\Factories\BranchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * One restaurant or site, e.g. Wanneroo. Every shift belongs to one branch.
 *
 * @property int $id
 * @property string $name
 * @property string|null $code
 * @property string $timezone
 * @property string|null $address
 * @property string|null $latitude
 * @property string|null $longitude
 * @property int $clock_in_radius_m
 * @property int|null $min_staff
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['name', 'code', 'timezone', 'address', 'latitude', 'longitude', 'clock_in_radius_m', 'min_staff'])]
class Branch extends Model
{
    /** @use HasFactory<BranchFactory> */
    use BelongsToCompany, HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
            'clock_in_radius_m' => 'integer',
            'min_staff' => 'integer',
        ];
    }

    /** Staff needed on the floor: the branch's own number, else the company's. */
    public function minStaff(): int
    {
        return $this->min_staff ?? (int) $this->company->setting('min_staff');
    }

    /** @return BelongsToMany<Employee, $this> */
    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class)->withPivot('is_primary')->withTimestamps();
    }

    /** @return HasMany<Shift, $this> */
    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class);
    }

    /** @return HasMany<TradingHour, $this> */
    public function tradingHours(): HasMany
    {
        return $this->hasMany(TradingHour::class)->orderBy('weekday');
    }

    /**
     * Holidays for this branch only; company-wide holidays have no branch.
     *
     * @return HasMany<Holiday, $this>
     */
    public function holidays(): HasMany
    {
        return $this->hasMany(Holiday::class);
    }
}
