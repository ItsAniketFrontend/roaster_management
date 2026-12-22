<?php

use App\Enums\Queue;
use Illuminate\Support\Facades\Schedule;

/*
| On Hostinger Cloud hosting nothing runs continuously, so a cron job calls
| `schedule:run` every minute and the scheduler starts a short-lived queue
| worker that empties the queues in priority order (see SCALABILITY.md).
| On a VPS, Horizon replaces this entry.
*/
Schedule::command('queue:work --queue='.Queue::workerOrder().' --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->runInBackground();

Schedule::command('queue:prune-failed --hours=720')->daily();

// Reports to Sentry when jobs wait too long (SCALABILITY.md, "Observability").
Schedule::command('queue:check-wait')->everyFiveMinutes();
