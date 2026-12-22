<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RosterStatus;
use App\Models\Concerns\BelongsToCompany;
use Carbon\CarbonImmutable;
use Database\Factories\RosterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One branch's roster for one week.
 *
 * @property int $id
 * @property int $branch_id
 * @property CarbonImmutable $week_start
 * @property RosterStatus $status
 * @property CarbonImmutable|null $published_at
 * @property int|null $published_by
 * @property int $version
 * @property int $revision
 * @property-read Branch $branch
 * @property-read RosterSnapshot|null $latestSnapshot
 */
#[Fillable(['branch_id', 'week_start', 'status'])]
class Roster extends Model
{
    /** @use HasFactory<RosterFactory> */
    use BelongsToCompany, HasFactory;

    protected function casts(): array
    {
        return [
            'week_start' => 'date:Y-m-d',
            'status' => RosterStatus::class,
            'published_at' => 'datetime',
            'version' => 'integer',
            'revision' => 'integer',
        ];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasMany<Shift, $this> */
    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class);
    }

    /** @return HasMany<RosterSnapshot, $this> */
    public function snapshots(): HasMany
    {
        return $this->hasMany(RosterSnapshot::class);
    }

    /** @return HasOne<RosterSnapshot, $this> */
    public function latestSnapshot(): HasOne
    {
        return $this->hasOne(RosterSnapshot::class)->latestOfMany('version');
    }

    /** The branch's roster for the week starting on $weekStart, created as a draft when missing. */
    public static function forWeek(Branch $branch, string $weekStart): self
    {
        return self::query()->firstOrCreate(
            ['branch_id' => $branch->id, 'week_start' => $weekStart],
            ['status' => RosterStatus::Draft],
        );
    }

    /**
     * Record a change: open pages see a new revision, and a published week
     * becomes "published with changes" until it's published again.
     */
    public function markChanged(): void
    {
        $this->revision++;

        if ($this->status === RosterStatus::Published) {
            $this->status = RosterStatus::PublishedWithChanges;
        }

        $this->save();
    }

    public function isPublished(): bool
    {
        return $this->status !== RosterStatus::Draft;
    }
}
