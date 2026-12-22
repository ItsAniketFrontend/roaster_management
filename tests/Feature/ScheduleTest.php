<?php

use App\Enums\Queue;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;

function scheduledEvent(string $needle): ?Event
{
    Artisan::call('schedule:list');

    return collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, $needle));
}

test('the scheduler runs a short-lived queue worker every minute', function () {
    $event = scheduledEvent('queue:work');

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('* * * * *')
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->command)
        ->toContain('--queue=critical,notifications,default,heavy')
        ->toContain('--stop-when-empty')
        ->toContain('--max-time=50');
});

test('failed jobs older than 30 days are pruned daily', function () {
    $event = scheduledEvent('queue:prune-failed');

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 0 * * *');
});

test('the worker takes the queues in priority order', function () {
    expect(Queue::workerOrder())->toBe('critical,notifications,default,heavy');
});

test('queue wait times are checked every five minutes', function () {
    $event = scheduledEvent('queue:check-wait');

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('*/5 * * * *');
});
