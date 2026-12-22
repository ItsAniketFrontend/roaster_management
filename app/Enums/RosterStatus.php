<?php

declare(strict_types=1);

namespace App\Enums;

enum RosterStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case PublishedWithChanges = 'published_with_changes';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Published => 'Published',
            self::PublishedWithChanges => 'Changes not published',
        };
    }
}
