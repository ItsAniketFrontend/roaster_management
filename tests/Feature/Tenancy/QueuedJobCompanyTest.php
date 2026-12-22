<?php

use App\Models\Branch;
use App\Models\Company;
use App\Support\CurrentCompany;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;

class RecordCompanyBranchesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function handle(): void
    {
        Cache::put('job-company', CurrentCompany::id());
        Cache::put('job-team', getPermissionsTeamId());
        Cache::put('job-branches', Branch::pluck('name')->all());
    }
}

test('a queued job runs for the company it was dispatched for', function () {
    config(['queue.default' => 'database']);

    $company = Company::factory()->create();
    Branch::factory()->for($company)->create(['name' => 'Wanneroo']);
    Branch::factory()->create(['name' => 'Someone else\'s']);

    CurrentCompany::run($company, fn () => RecordCompanyBranchesJob::dispatch());

    expect(CurrentCompany::id())->toBeNull();

    $this->artisan('queue:work', ['--once' => true, '--stop-when-empty' => true])->assertSuccessful();

    expect(Cache::get('job-company'))->toBe($company->id)
        ->and(Cache::get('job-team'))->toBe($company->id)
        ->and(Cache::get('job-branches'))->toBe(['Wanneroo']);
});
