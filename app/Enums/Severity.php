<?php

declare(strict_types=1);

namespace App\Enums;

/** Block stops the save; warn saves and lists the issue until it's fixed (BUSINESS_RULES.md). */
enum Severity: string
{
    case Block = 'block';
    case Warn = 'warn';
}
