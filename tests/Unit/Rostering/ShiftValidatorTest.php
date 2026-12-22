<?php

use App\Enums\TimeOffKind;
use App\Rostering\Data\EmployeeSchedule;
use App\Rostering\Data\LeavePeriod;
use App\Rostering\Data\ShiftData;
use App\Rostering\Issue;
use App\Rostering\RosterContext;
use App\Rostering\ShiftValidator;
use App\Rostering\TradingHours;

const VALIDATOR_TZ = 'Australia/Perth';
const HERE = 1;
const ELSEWHERE = 2;

/** A shift from local "H:MM" times; an end before the start is the next day. */
function timedShift(?int $id, string $date, string $from, string $to, int $branch = HERE, int $employee = 7, int $break = 0): ShiftData
{
    $start = (int) explode(':', $from)[0] * 60 + (int) explode(':', $from)[1];
    $end = (int) explode(':', $to)[0] * 60 + (int) explode(':', $to)[1];

    return new ShiftData($id, $employee, $branch, $date, ShiftData::instant($date, $start, VALIDATOR_TZ), ShiftData::instant($date, $end <= $start ? $end + 1440 : $end, VALIDATOR_TZ), $break);
}

function dutyShift(int $id, string $date, int $branch = HERE): ShiftData
{
    return new ShiftData($id, 7, $branch, $date, null, null, isDuty: true, dutyLabel: 'Manager on duty');
}

/** @param list<ShiftData> $shifts */
function weekContext(array $shifts = [], ?float $maxHours = null, array $timeOff = [], array $leave = [], bool $archived = false): RosterContext
{
    $person = new EmployeeSchedule(7, 'Inderjit Kaur', $maxHours, 30.0, $archived, $shifts, $timeOff, $leave);
    $open = ['open' => 540, 'close' => 1320];

    return new RosterContext(HERE, VALIDATOR_TZ, '2026-12-21', 2, 10.0, new TradingHours(array_fill(1, 7, $open)), [7 => $person], [HERE => 'Wanneroo', ELSEWHERE => 'SR']);
}

/** @return list<string> */
function issueCodes(array $issues): array
{
    return array_map(fn (Issue $issue): string => $issue->code->value, $issues);
}

test('a shift that ends before it starts, or runs over 16 hours, is refused', function () {
    $validator = new ShiftValidator;
    $backwards = new ShiftData(null, 7, HERE, '2026-12-22', ShiftData::instant('2026-12-22', 900, VALIDATOR_TZ), ShiftData::instant('2026-12-22', 600, VALIDATOR_TZ));

    expect(issueCodes($validator->checkShift($backwards, weekContext())))->toBe(['INVALID_TIMES'])
        ->and(issueCodes($validator->checkShift(timedShift(null, '2026-12-22', '6:00', '22:30'), weekContext())))->toBe(['INVALID_TIMES']);
});

test('overlapping shifts at any branch are refused, naming the other shift', function () {
    $issues = (new ShiftValidator)->checkShift(
        timedShift(null, '2026-12-22', '14:00', '20:00'),
        weekContext([timedShift(5, '2026-12-22', '8:30', '15:30', ELSEWHERE)]),
    );

    expect(issueCodes($issues))->toBe(['OVERLAP', 'DOUBLE_SHIFT'])
        ->and($issues[0]->blocks())->toBeTrue()
        ->and($issues[0]->message)->toBe("Overlaps Inderjit's 8:30am–3:30pm shift at SR");
});

test('two shifts on one day is a warning', function () {
    $issues = (new ShiftValidator)->checkShift(timedShift(null, '2026-12-22', '17:00', '21:00'), weekContext([timedShift(5, '2026-12-22', '8:30', '12:30')]));

    expect(issueCodes($issues))->toBe(['DOUBLE_SHIFT'])
        ->and($issues[0]->message)->toBe('Inderjit Kaur has 2 shifts on Tue 22 Dec');
});

test('short rest is checked before and after the shift, overnight included', function () {
    $validator = new ShiftValidator;
    $context = weekContext([timedShift(5, '2026-12-25', '10:30', '23:30'), timedShift(6, '2026-12-27', '6:00', '12:00')]);

    $issues = $validator->checkShift(timedShift(null, '2026-12-26', '8:30', '22:00'), $context);

    expect(array_map(fn (Issue $issue) => $issue->message, $issues))->toBe([
        'Inderjit Kaur gets only 9h rest before Sat 26 Dec',
        'Inderjit Kaur gets only 8h rest before Sun 27 Dec',
    ]);
});

test('exactly the minimum rest is fine', function () {
    $issues = (new ShiftValidator)->checkShift(timedShift(null, '2026-12-22', '8:30', '15:30'), weekContext([timedShift(5, '2026-12-21', '15:30', '22:30')]));

    expect($issues)->toBe([]);
});

test('approved leave and marked days off are warnings', function () {
    $validator = new ShiftValidator;
    $leave = [new LeavePeriod('2026-12-22', '2026-12-23', 'Annual', true, 1)];
    $pending = [new LeavePeriod('2026-12-22', '2026-12-23', 'Annual', false, 1)];

    expect(array_map(fn (Issue $i) => $i->message, $validator->checkShift(timedShift(null, '2026-12-22', '9:00', '15:00'), weekContext(leave: $leave))))
        ->toBe(['Inderjit Kaur is on annual leave but rostered on Tue 22 Dec'])
        ->and(issueCodes($validator->checkShift(timedShift(null, '2026-12-22', '9:00', '15:00'), weekContext(leave: $pending))))->toBe([])
        ->and(array_map(fn (Issue $i) => $i->message, $validator->checkShift(timedShift(null, '2026-12-24', '9:00', '15:00'), weekContext(timeOff: ['2026-12-24' => TimeOffKind::Unavailable]))))
        ->toBe(['Inderjit Kaur is marked unavailable but rostered on Thu 24 Dec']);
});

test('hours over the weekly maximum count every branch', function () {
    $shifts = [timedShift(1, '2026-12-21', '9:00', '19:00'), timedShift(2, '2026-12-22', '9:00', '19:00', ELSEWHERE), timedShift(3, '2026-12-23', '9:00', '19:00')];
    $issues = (new ShiftValidator)->checkShift(timedShift(null, '2026-12-24', '9:00', '19:00'), weekContext($shifts, maxHours: 38));

    expect(array_map(fn (Issue $i) => $i->message, $issues))->toBe(['Inderjit Kaur: 40h in week of 21 Dec, 2h over the 38h limit']);
});

test('shifts more than 2 hours outside trading hours are warnings', function () {
    $issues = (new ShiftValidator)->checkShift(timedShift(null, '2026-12-22', '6:30', '12:00'), weekContext());

    expect(array_map(fn (Issue $i) => $i->message, $issues))->toBe(['Shift starts 2.5h before opening']);
});

test('archived people cannot be rostered', function () {
    expect(issueCodes((new ShiftValidator)->checkShift(timedShift(null, '2026-12-22', '9:00', '15:00'), weekContext(archived: true))))->toBe(['ARCHIVED_EMPLOYEE']);
});

test('duties need no times and add no hours', function () {
    $validator = new ShiftValidator;

    expect($validator->checkShift(dutyShift(9, '2026-12-22'), weekContext()))->toBe([])
        ->and(dutyShift(9, '2026-12-22')->paidHours())->toBe(0.0)
        ->and(timedShift(1, '2026-12-22', '8:30', '15:30', break: 30)->paidHours())->toBe(6.5);
});

test('the week list reports a double shift once, on this branch\'s shift', function () {
    $issues = (new ShiftValidator)->checkWeek(weekContext([dutyShift(1, '2026-12-23', ELSEWHERE), timedShift(2, '2026-12-23', '17:00', '21:00')]));

    expect(issueCodes($issues))->toBe(['DOUBLE_SHIFT'])->and($issues[0]->shiftId)->toBe(2);
});

test('the week list ignores issues that belong to other branches\' shifts', function () {
    // Short rest falls on the SR shift, so it shows on SR's roster, not this one.
    $issues = (new ShiftValidator)->checkWeek(weekContext([timedShift(1, '2026-12-22', '15:30', '23:00'), timedShift(2, '2026-12-23', '6:00', '12:00', ELSEWHERE)]));

    expect($issues)->toBe([]);
});
