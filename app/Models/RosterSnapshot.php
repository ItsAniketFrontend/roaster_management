<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The shifts staff saw for one published version of a roster.
 *
 * @property int $id
 * @property int $roster_id
 * @property int $version
 * @property list<array<string, mixed>> $shifts
 * @property int|null $published_by
 * @property CarbonImmutable $published_at
 */
class RosterSnapshot extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'shifts' => 'array',
            'version' => 'integer',
            'published_at' => 'datetime',
        ];
    }
}
