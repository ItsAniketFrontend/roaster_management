<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Database\Factories\ShiftTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * "Opening", "Midday", "Closing": quick picks when adding a shift, and Auto-fill's options.
 *
 * @property int $id
 * @property int|null $branch_id
 * @property string $name
 * @property string $starts_at
 * @property string|null $ends_at
 * @property bool $ends_relative_to_close
 * @property int $close_offset_minutes
 * @property int $break_minutes
 * @property string $colour
 * @property int $sort_order
 */
#[Fillable(['branch_id', 'name', 'starts_at', 'ends_at', 'ends_relative_to_close', 'close_offset_minutes', 'break_minutes', 'colour', 'sort_order'])]
class ShiftTemplate extends Model
{
    /** @use HasFactory<ShiftTemplateFactory> */
    use BelongsToCompany, HasFactory;

    protected function casts(): array
    {
        return [
            'ends_relative_to_close' => 'boolean',
            'close_offset_minutes' => 'integer',
            'break_minutes' => 'integer',
            'sort_order' => 'integer',
        ];
    }
}
