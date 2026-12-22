<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EmployeeStatus;
use App\Enums\EmploymentType;
use App\Models\Concerns\BelongsToCompany;
use Carbon\CarbonImmutable;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A person who can be rostered. May have a login (user_id) once invited.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $first_name
 * @property string|null $last_name
 * @property string $display_name
 * @property string|null $email
 * @property string|null $phone
 * @property string $position
 * @property string $colour
 * @property EmploymentType $employment_type
 * @property string|null $hourly_rate
 * @property string|null $max_hours_per_week
 * @property bool $include_in_auto_fill
 * @property CarbonImmutable|null $started_on
 * @property EmployeeStatus $status
 * @property-read User|null $user
 * @property-read Collection<int, Branch> $branches
 */
#[Fillable(['first_name', 'last_name', 'display_name', 'email', 'phone', 'position', 'colour', 'employment_type', 'hourly_rate', 'max_hours_per_week', 'include_in_auto_fill', 'started_on', 'status'])]
class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use BelongsToCompany, HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'employment_type' => EmploymentType::class,
            'status' => EmployeeStatus::class,
            'hourly_rate' => 'decimal:2',
            'max_hours_per_week' => 'decimal:2',
            'include_in_auto_fill' => 'boolean',
            'started_on' => 'date:Y-m-d',
        ];
    }

    public function isArchived(): bool
    {
        return $this->status === EmployeeStatus::Archived;
    }

    /** @param  Builder<Employee>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', EmployeeStatus::Active->value);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Invitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class);
    }

    /** @return BelongsToMany<Branch, $this> */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class)->withPivot('is_primary')->withTimestamps();
    }

    /** @return HasMany<Shift, $this> */
    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class);
    }
}
