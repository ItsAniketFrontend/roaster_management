<?php

declare(strict_types=1);

namespace App\Rostering;

use App\Enums\IssueCode;
use App\Enums\Severity;

/** A broken rule on a shift (or, for OVER_MAX_HOURS, on a person's week). */
final readonly class Issue
{
    public Severity $severity;

    public function __construct(
        public IssueCode $code,
        public string $message,
        public ?int $shiftId = null,
        public ?int $employeeId = null,
        public ?string $date = null,
    ) {
        $this->severity = $code->severity();
    }

    public function blocks(): bool
    {
        return $this->severity === Severity::Block;
    }

    /** @return array{code: string, severity: string, label: string, message: string, shiftId: int|null, employeeId: int|null, date: string|null} */
    public function toArray(): array
    {
        return [
            'code' => $this->code->value,
            'severity' => $this->severity->value,
            'label' => $this->code->label(),
            'message' => $this->message,
            'shiftId' => $this->shiftId,
            'employeeId' => $this->employeeId,
            'date' => $this->date,
        ];
    }
}
