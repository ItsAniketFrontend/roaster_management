<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('browser error tracking is off without a DSN', function () {
    config(['services.sentry_browser.dsn' => null]);

    $this->get(route('login'))->assertOk()->assertDontSee('name="sentry-dsn"', false);
});

test('browser error tracking settings reach the page when a DSN is set', function () {
    config([
        'services.sentry_browser.dsn' => 'https://public@o1.ingest.sentry.io/1',
        'services.sentry_browser.traces_sample_rate' => 0.25,
    ]);

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('<meta name="sentry-dsn" content="https://public@o1.ingest.sentry.io/1">', false)
        ->assertSee('<meta name="sentry-traces-sample-rate" content="0.25">', false);
});
