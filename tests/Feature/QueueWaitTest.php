<?php

use App\Enums\Queue;
use App\Exceptions\QueueWaitTooLong;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['queue.default' => 'database']);
    Exceptions::fake();
});

function waitingJob(Queue $queue, int $secondsAgo, bool $reserved = false): void
{
    $at = now()->getTimestamp() - $secondsAgo;

    DB::table('jobs')->insert([
        'queue' => $queue->value,
        'payload' => '{}',
        'attempts' => 0,
        'reserved_at' => $reserved ? $at : null,
        'available_at' => $at,
        'created_at' => $at,
    ]);
}

test('nothing is reported when jobs are on time', function () {
    waitingJob(Queue::Critical, 30);
    waitingJob(Queue::Notifications, 100);

    $this->artisan('queue:check-wait')->assertSuccessful();

    Exceptions::assertNothingReported();
});

test('a queue that falls behind is reported', function () {
    waitingJob(Queue::Critical, 90);
    waitingJob(Queue::Heavy, 100);

    $this->artisan('queue:check-wait')->assertSuccessful();

    Exceptions::assertReported(fn (QueueWaitTooLong $e): bool => $e->queue === Queue::Critical && $e->waitSeconds >= 90);
    Exceptions::assertReportedCount(1);
});

test('jobs a worker is running, or delayed jobs, are not counted as waiting', function () {
    waitingJob(Queue::Notifications, 600, reserved: true);
    waitingJob(Queue::Notifications, -600);

    $this->artisan('queue:check-wait')->assertSuccessful();

    Exceptions::assertNothingReported();
});

test('other queue drivers are skipped', function () {
    config(['queue.default' => 'sync']);
    waitingJob(Queue::Critical, 600);

    $this->artisan('queue:check-wait')->assertSuccessful();

    Exceptions::assertNothingReported();
});
