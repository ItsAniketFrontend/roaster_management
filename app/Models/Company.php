<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CompanyStatus;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A client business, e.g. Delhi 6. Everything else belongs to one.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $logo_path
 * @property string $currency
 * @property int $week_starts_on
 * @property array<string, mixed>|null $settings
 * @property CompanyStatus $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['name', 'slug', 'logo_path', 'currency', 'week_starts_on', 'settings', 'status'])]
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory, SoftDeletes;

    /** Rule settings used when the company hasn't changed them (BUSINESS_RULES.md). */
    public const array DEFAULT_SETTINGS = [
        'min_rest_hours' => 10,
        'min_staff' => 2,
        'reminder_minutes_before' => 120,
        'notification_channels' => ['email', 'push'],
    ];

    protected function casts(): array
    {
        return [
            'week_starts_on' => 'integer',
            'settings' => 'array',
            'status' => CompanyStatus::class,
        ];
    }

    /** A rule setting, falling back to the default. */
    public function setting(string $key): mixed
    {
        return $this->settings[$key] ?? self::DEFAULT_SETTINGS[$key] ?? null;
    }

    /** @return HasMany<Branch, $this> */
    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
