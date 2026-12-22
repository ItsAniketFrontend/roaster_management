<?php

declare(strict_types=1);

namespace App\Rostering\Data;

final readonly class LeavePeriod
{
    public function __construct(
        public string $from,
        public string $to,
        public string $typeName,
        public bool $approved,
        public int $requestId,
    ) {}

    public function covers(string $date): bool
    {
        return $this->from <= $date && $this->to >= $date;
    }
}
