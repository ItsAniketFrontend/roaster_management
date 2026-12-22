<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The four queues (SCALABILITY.md, "Queues"), in the order a worker takes them.
 * Dispatch every job onto one of these: `->onQueue(Queue::Notifications->value)`.
 */
enum Queue: string
{
    case Critical = 'critical';
    case Notifications = 'notifications';
    case Default = 'default';
    case Heavy = 'heavy';

    /** The `--queue` option for a worker: every queue, highest priority first. */
    public static function workerOrder(): string
    {
        return implode(',', array_map(fn (self $queue): string => $queue->value, self::cases()));
    }

    /** How long a job may wait before it is reported (SCALABILITY.md, "Observability"). */
    public function maxWaitSeconds(): int
    {
        return match ($this) {
            self::Critical => 60,
            default => 120,
        };
    }
}
