<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\Queue;
use App\Exceptions\QueueWaitTooLong;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Reports to the error tracker (Sentry) when a queue falls behind, so slow
 * notifications are noticed before users do. Only the database queue (stage 1)
 * needs this; on a VPS Horizon watches wait times.
 */
#[Signature('queue:check-wait')]
#[Description('Report queues whose oldest waiting job is older than its limit')]
class CheckQueueWait extends Command
{
    public function handle(): int
    {
        $connection = config('queue.default');

        if (config("queue.connections.{$connection}.driver") !== 'database') {
            $this->components->info('Not a database queue; nothing to check.');

            return self::SUCCESS;
        }

        // One row per queue; uses the index on `queue`.
        $oldest = DB::connection(config("queue.connections.{$connection}.connection"))
            ->table(config("queue.connections.{$connection}.table", 'jobs'))
            ->whereNull('reserved_at')
            ->where('available_at', '<=', now()->getTimestamp())
            ->groupBy('queue')
            ->pluck(DB::raw('min(available_at)'), 'queue');

        $late = 0;

        foreach (Queue::cases() as $queue) {
            if (! isset($oldest[$queue->value])) {
                continue;
            }

            $wait = now()->getTimestamp() - (int) $oldest[$queue->value];

            if ($wait > $queue->maxWaitSeconds()) {
                report(new QueueWaitTooLong($queue, $wait));
                $this->components->warn("{$queue->value}: oldest job waited {$wait}s.");
                $late++;
            }
        }

        if ($late === 0) {
            $this->components->info('All queues are on time.');
        }

        return self::SUCCESS;
    }
}
