<?php

namespace Database\Seeders;

use App\Actions\PublishRoster;
use App\Enums\CompanyStatus;
use App\Enums\RequestStatus;
use App\Enums\ShiftKind;
use App\Enums\TimeOffKind;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Roster;
use App\Models\Shift;
use App\Models\ShiftTemplate;
use App\Models\TimeOff;
use App\Models\TradingHour;
use App\Rostering\Data\ShiftData;
use App\Support\CurrentCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * The first client's roster for 21–27 Dec 2026, as in the prototype
 * (prototype/script.js, seed()). Assumptions until PRD.md's open questions
 * are answered: the sheet is Wanneroo's roster (question 9), both branches
 * are in Perth and open 9am–10pm, Fri–Sat to 11pm (questions 2 and 10), and
 * Garima's SR/Wanneroo cells are "Manager on duty" duties at that branch
 * (question 11).
 */
class Delhi6Seeder extends Seeder
{
    public const string WEEK = '2026-12-21';

    /** Name, position, included in auto-fill. */
    private const array PEOPLE = [
        ['Garima', 'Manager', false], ['Gajalpreet'], ['Amarpreet'], ['Amandeep Kaur'], ['Manpreet Kaur'],
        ['Inderjit Kaur'], ['Aqsa Usman'], ['Jaspreet Kaur'], ['Gurmilan Kaur'], ['Bhavi Chaudhari'],
        ['Jagroop'], ['Harleen'], ['Gagandeep', 'New staff'],
    ];

    private const array COLOURS = ['#2639e0', '#e0352b', '#d98a00', '#5b3df5', '#0f8a6a', '#c2357a', '#3f7fd6', '#8a5a1f'];

    /**
     * Mon–Sun as written on the sheet: "start-end|break minutes|note", X = unavailable.
     * Starts from 7 to 11 are morning; everything else is afternoon or evening.
     */
    private const array SHEET = [
        'Gajalpreet' => [null, '10:30-3:30', '8:30-3:30', '8:30-3:30', '8:30-11:30|60', '4:00-11:30', '8:30-3:30'],
        'Amarpreet' => ['3:30-10:30', '3:30-10:30', '3:30-10:30', '3:30-10:30', '8:30-11:30|60', '4:00-11:30', '3:30-10:30'],
        'Amandeep Kaur' => ['8:30-3:30', 'X', 'X', 'X', 'X', 'X', 'X'],
        'Inderjit Kaur' => ['3:30-10:30', '8:30-3:30', null, '8:30-3:30', '10:30-11:30|60', '8:30-4:00', '8:30-3:30'],
        'Aqsa Usman' => [null, '3:30-10:30', null, '3:30-10:30', '3:30-11:30', '5:00-11:00', '3:30-10:30'],
        'Jaspreet Kaur' => ['5:30-10:00', null, '3:30-10:30', 'X', '6:00-10:00||eve', null, '5:00-10:00||eve'],
        'Gurmilan Kaur' => [null, '5:30-10:30||kitchen', '8:30-3:30', null, '3:30-11:30', '8:30-4:00', '9:30-5:00'],
        'Bhavi Chaudhari' => [null, '5:30-10:00', '5:30-10:00', '5:30-10:00', null, null, null],
        'Jagroop' => ['8:30-2:30||Chat section', '8:30-2:30||Chat section', null, '10:30-2:30', '9:30-3:30', '9:30-5:00', null],
        'Harleen' => [null, null, null, '6:00-9:00', null, '6:00-9:00', '6:00-9:00'],
        'Gagandeep' => ['10:30-3:30', 'X', 'X', 'X', 'X', '11:00-3:00', '10:30-3:30'],
    ];

    /** Garima's cells: the branch she manages that day (Tuesday is her day off). */
    private const array GARIMA = ['SR', null, 'SR', 'Wanneroo', 'SR', 'SR', 'SR'];

    public Company $company;

    /** @var array<string, Employee> */
    public array $employees = [];

    public function run(): void
    {
        $this->company = Company::query()->create([
            'name' => 'Delhi 6',
            'slug' => 'delhi-6',
            'currency' => 'AUD',
            'week_starts_on' => 1,
            'status' => CompanyStatus::Active,
        ]);

        CurrentCompany::run($this->company, function (): void {
            $sr = $this->branch('SR', 'SR');
            $wanneroo = $this->branch('Wanneroo', null);

            // Labels only, as on the sheet: normal trading hours apply.
            Holiday::query()->create(['date' => '2026-12-25', 'name' => 'Christmas']);
            Holiday::query()->create(['date' => '2026-12-26', 'name' => 'Boxing Day']);

            foreach (LeaveType::DEFAULTS as $order => $type) {
                LeaveType::query()->create([...$type, 'sort_order' => $order]);
            }

            ShiftTemplate::query()->create(['name' => 'Opening', 'starts_at' => '08:30', 'ends_at' => '15:30', 'colour' => '#ffc53d', 'sort_order' => 1]);
            ShiftTemplate::query()->create(['name' => 'Midday', 'starts_at' => '10:30', 'ends_at' => '15:30', 'colour' => '#ff8f6b', 'sort_order' => 2]);
            ShiftTemplate::query()->create(['name' => 'Closing', 'starts_at' => '15:30', 'ends_relative_to_close' => true, 'close_offset_minutes' => 30, 'colour' => '#5b3df5', 'sort_order' => 3]);

            foreach (self::PEOPLE as $index => $person) {
                [$first, $last] = array_pad(explode(' ', $person[0], 2), 2, null);
                $employee = Employee::query()->create([
                    'first_name' => $first,
                    'last_name' => $last,
                    'display_name' => $person[0],
                    'position' => $person[1] ?? 'Team member',
                    'colour' => self::COLOURS[$index % count(self::COLOURS)],
                    'hourly_rate' => 30,
                    'include_in_auto_fill' => $person[2] ?? true,
                ]);
                $employee->branches()->attach($wanneroo->id, ['is_primary' => true]);
                $this->employees[$person[0]] = $employee;
            }

            $this->employees['Garima']->branches()->attach($sr->id);

            $wanneroosWeek = Roster::forWeek($wanneroo, self::WEEK);
            $srWeek = Roster::forWeek($sr, self::WEEK);

            foreach (self::SHEET as $name => $days) {
                foreach ($days as $day => $cell) {
                    $date = $this->date($day);

                    if ($cell === null) {
                        continue;
                    }

                    if ($cell === 'X') {
                        TimeOff::query()->create(['employee_id' => $this->employees[$name]->id, 'date' => $date, 'kind' => TimeOffKind::Unavailable]);

                        continue;
                    }

                    [$times, $break, $note] = array_pad(explode('|', $cell), 3, '');
                    [$start, $end] = explode('-', $times);

                    Shift::query()->create([
                        'branch_id' => $wanneroo->id,
                        'roster_id' => $wanneroosWeek->id,
                        'employee_id' => $this->employees[$name]->id,
                        'kind' => ShiftKind::Timed,
                        'roster_date' => $date,
                        'starts_at' => ShiftData::instant($date, $this->minutes($start, false), $wanneroo->timezone),
                        'ends_at' => ShiftData::instant($date, $this->minutes($end, true), $wanneroo->timezone),
                        'break_minutes' => (int) $break,
                        'note' => $note !== '' ? $note : null,
                    ]);
                }
            }

            foreach (self::GARIMA as $day => $where) {
                if ($where === null) {
                    continue;
                }

                $branch = $where === 'SR' ? $sr : $wanneroo;
                Shift::query()->create([
                    'branch_id' => $branch->id,
                    'roster_id' => ($where === 'SR' ? $srWeek : $wanneroosWeek)->id,
                    'employee_id' => $this->employees['Garima']->id,
                    'kind' => ShiftKind::Duty,
                    'roster_date' => $this->date($day),
                    'duty_label' => 'Manager on duty',
                ]);
            }

            TimeOff::query()->create(['employee_id' => $this->employees['Garima']->id, 'date' => $this->date(1), 'kind' => TimeOffKind::DayOff]);

            LeaveRequest::query()->create([
                'employee_id' => $this->employees['Manpreet Kaur']->id,
                'leave_type_id' => LeaveType::query()->where('name', 'Annual')->value('id'),
                'starts_on' => '2026-12-29',
                'ends_on' => '2026-12-30',
                'status' => RequestStatus::Pending,
            ]);

            app(PublishRoster::class)->handle($wanneroosWeek, null);
            app(PublishRoster::class)->handle($srWeek, null);
        });
    }

    private function branch(string $name, ?string $code): Branch
    {
        $branch = Branch::query()->create(['name' => $name, 'code' => $code, 'timezone' => 'Australia/Perth']);

        foreach (range(1, 7) as $weekday) {
            TradingHour::query()->create([
                'branch_id' => $branch->id,
                'weekday' => $weekday,
                'opens_at' => '09:00',
                'closes_at' => in_array($weekday, [5, 6], true) ? '23:00' : '22:00',
            ]);
        }

        return $branch;
    }

    private function date(int $day): string
    {
        return CarbonImmutable::parse(self::WEEK)->addDays($day)->toDateString();
    }

    /** The sheet's 12-hour times, read as the prototype does. */
    private function minutes(string $time, bool $isEnd): int
    {
        [$hour, $minute] = array_map('intval', explode(':', $time) + [1 => 0]);
        $value = $hour * 60 + $minute;

        if ($hour === 12) {
            return $value;
        }

        return $isEnd || $hour < 7 ? $value + 720 : $value;
    }
}
