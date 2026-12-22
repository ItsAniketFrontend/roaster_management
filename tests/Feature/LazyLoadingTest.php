<?php

use App\Models\User;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('lazy loading a relation on a list of models fails outside production', function () {
    User::factory()->count(2)->create();

    expect(fn () => User::all()->first()->roles)->toThrow(LazyLoadingViolationException::class);
});

test('eager loading the same relation works', function () {
    User::factory()->count(2)->create();

    expect(User::with('roles')->get()->first()->roles)->toBeEmpty();
});
