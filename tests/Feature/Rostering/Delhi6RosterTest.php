<?php

use App\Enums\IssueCode;
use App\Enums\RosterStatus;
use App\Models\Branch;
use App\Models\Roster;
use App\Rostering\CoverageCalculator;
use App\Rostering\Issue;
use App\Rostering\RosterContextLoader;
use App\Rostering\ShiftValidator;
use App\Support\CurrentCompany;
use Database\Seeders\Delhi6Seeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $seeder = new Delhi6Seeder;
    $seeder->run();
    CurrentCompany::set($seeder->company);

    $this->wanneroo = Branch::query()->where('name', 'Wanneroo')->firstOrFail();
    $this->sr = Branch::query()->where('name', 'SR')->firstOrFail();
});

test('the seeded week gives the same 3 short-rest issues as the prototype', function () {
    $context = app(RosterContextLoader::class)->load($this->wanneroo, Delhi6Seeder::WEEK);
    $issues = app(ShiftValidator::class)->checkWeek($context);

    expect(array_map(fn (Issue $issue): string => $issue->code->value.': '.$issue->message, $issues))->toBe([
        'SHORT_REST: Inderjit Kaur gets only 9h rest before Sat 26 Dec',
        'SHORT_REST: Gurmilan Kaur gets only 9h rest before Sat 26 Dec',
        'SHORT_REST: Gajalpreet gets only 9h rest before Sun 27 Dec',
    ]);
});

test('the seeded Wanneroo week is fully covered', function () {
    $context = app(RosterContextLoader::class)->load($this->wanneroo, Delhi6Seeder::WEEK);
    $coverage = app(CoverageCalculator::class)->forWeek($context);

    expect(collect($coverage)->flatMap(fn (array $day) => $day['periods'])->all())->toBe([])
        ->and($coverage['2026-12-21']['slots'][0])->toBe(['start' => 540, 'count' => 2]);
});

test('duties add no staff: SR, with only Garima\'s duties, is short all day', function () {
    $context = app(RosterContextLoader::class)->load($this->sr, Delhi6Seeder::WEEK);
    $coverage = app(CoverageCalculator::class)->forWeek($context);

    expect($coverage['2026-12-21']['periods'])->toBe([['date' => '2026-12-21', 'from' => 540, 'to' => 1320, 'short' => 2]])
        ->and($coverage['2026-12-25']['periods'][0]['to'])->toBe(1380);
});

test('Garima\'s shifts at SR show on Wanneroo\'s roster context, so checks count both branches', function () {
    $context = app(RosterContextLoader::class)->load($this->wanneroo, Delhi6Seeder::WEEK);
    $garima = collect($context->employees)->firstOrFail(fn ($person) => $person->name === 'Garima');

    expect(collect($garima->shifts)->pluck('branchId')->unique()->sort()->values()->all())
        ->toBe(collect([$this->sr->id, $this->wanneroo->id])->sort()->values()->all());
});

test('both seeded weeks are published with a snapshot', function () {
    $rosters = Roster::with('latestSnapshot')->get();

    expect($rosters)->toHaveCount(2)
        ->and($rosters->every(fn (Roster $roster) => $roster->status === RosterStatus::Published && $roster->version === 1))->toBeTrue()
        ->and($rosters->firstWhere('branch_id', $this->wanneroo->id)->latestSnapshot->shifts)->toHaveCount(49); // 48 timed shifts + Garima's Wanneroo duty
});

test('loading a week runs a fixed number of queries', function () {
    $loader = app(RosterContextLoader::class);
    DB::enableQueryLog();
    $loader->load($this->wanneroo, Delhi6Seeder::WEEK);

    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(10);
})->group('performance');

test('issue codes carry their severity', function () {
    expect(IssueCode::Overlap->severity()->value)->toBe('block')
        ->and(IssueCode::ShortRest->severity()->value)->toBe('warn');
});
