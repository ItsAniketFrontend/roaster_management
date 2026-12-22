<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\Queue;
use RuntimeException;

/** Reported (not thrown) when jobs wait longer than their queue allows. */
class QueueWaitTooLong extends RuntimeException
{
    public function __construct(public readonly Queue $queue, public readonly int $waitSeconds)
    {
        parent::__construct(sprintf(
            'The oldest job on the "%s" queue has waited %d seconds (limit %d).',
            $queue->value,
            $waitSeconds,
            $queue->maxWaitSeconds(),
        ));
    }

    /** @return array<string, mixed> */
    public function context(): array
    {
        return ['queue' => $this->queue->value, 'wait_seconds' => $this->waitSeconds];
    }
}
