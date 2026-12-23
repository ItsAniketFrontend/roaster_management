<?php

namespace Database\Seeders;

use App\Enums\CompanyStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Holiday;
use App\Models\LeaveType;
use App\Models\ShiftTemplate;
use App\Models\TradingHour;
use App\Support\CurrentCompany;
use Illuminate\Database\Seeder;

/**
 * The first client's setup without people or shifts: the company, its
 * branches SR and Wanneroo with trading hours, holidays, leave types and
 * shift templates. Safe in production and safe to run twice:
 *
 *   php artisan db:seed --class=Delhi6CompanySeeder --force
 *
 * Trading hours are the prototype's until PRD.md's open questions 2 and 10
 * are answered; the Super admin can change them on the Company page.
 */
class Delhi6CompanySeeder extends Seeder
{
    public const string SLUG = 'delhi-6';

    public Company $company;

    public Branch $sr;

    public Branch $wanneroo;

    public function run(): void
    {
        $existing = Company::query()->where('slug', self::SLUG)->first();

        if ($existing !== null) {
            $this->company = $existing;
            CurrentCompany::run($existing, function (): void {
                $this->sr = Branch::query()->where('name', 'SR')->firstOrFail();
                $this->wanneroo = Branch::query()->where('name', 'Wanneroo')->firstOrFail();
            });

            return;
        }

        $this->company = Company::query()->create([
            'name' => 'Delhi 6',
            'slug' => self::SLUG,
            'currency' => 'AUD',
            'week_starts_on' => 1,
            'status' => CompanyStatus::Active,
        ]);

        CurrentCompany::run($this->company, function (): void {
            $this->sr = $this->branch('SR', 'SR');
            $this->wanneroo = $this->branch('Wanneroo', null);

            // Labels only, as on the sheet: normal trading hours apply.
            Holiday::query()->create(['date' => '2026-12-25', 'name' => 'Christmas']);
            Holiday::query()->create(['date' => '2026-12-26', 'name' => 'Boxing Day']);

            foreach (LeaveType::DEFAULTS as $order => $type) {
                LeaveType::query()->create([...$type, 'sort_order' => $order]);
            }

            ShiftTemplate::query()->create(['name' => 'Opening', 'starts_at' => '08:30', 'ends_at' => '15:30', 'colour' => '#ffc53d', 'sort_order' => 1]);
            ShiftTemplate::query()->create(['name' => 'Midday', 'starts_at' => '10:30', 'ends_at' => '15:30', 'colour' => '#ff8f6b', 'sort_order' => 2]);
            ShiftTemplate::query()->create(['name' => 'Closing', 'starts_at' => '15:30', 'ends_relative_to_close' => true, 'close_offset_minutes' => 30, 'colour' => '#5b3df5', 'sort_order' => 3]);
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
}
