<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property bool $is_paid
 * @property string $colour
 * @property int $sort_order
 */
#[Fillable(['name', 'is_paid', 'colour', 'sort_order'])]
class LeaveType extends Model
{
    use BelongsToCompany;

    /** Created for every new company. */
    public const array DEFAULTS = [
        ['name' => 'Annual', 'is_paid' => true],
        ['name' => 'Personal', 'is_paid' => true],
        ['name' => 'Sick', 'is_paid' => true],
        ['name' => 'Unpaid', 'is_paid' => false],
    ];

    protected function casts(): array
    {
        return ['is_paid' => 'boolean', 'sort_order' => 'integer'];
    }
}
