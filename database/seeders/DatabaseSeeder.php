<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use App\Support\CurrentCompany;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Local data: the prototype's Delhi 6 roster plus one login per role, all
 * with the password "password". Never run in production.
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        User::factory()->platformAdmin()->create(['name' => 'Platform admin', 'email' => 'platform@shiftgrid.test']);

        $delhi6 = new Delhi6Seeder;
        $delhi6->setContainer($this->container)->run();
        $company = $delhi6->company;

        CurrentCompany::run($company, function () use ($company, $delhi6): void {
            User::factory()->forCompany($company)->create(['name' => 'Super admin', 'email' => 'admin@delhi6.test'])
                ->assignRole(Role::CompanyAdmin->value);

            $garima = User::factory()->forCompany($company)->create(['name' => 'Garima', 'email' => 'garima@delhi6.test']);
            $garima->assignRole(Role::BranchManager->value);
            $garima->managedBranches()->attach($delhi6->employees['Garima']->branches()->pluck('branches.id'));
            $delhi6->employees['Garima']->user()->associate($garima)->save();

            $gajalpreet = User::factory()->forCompany($company)->create(['name' => 'Gajalpreet', 'email' => 'gajalpreet@delhi6.test']);
            $gajalpreet->assignRole(Role::Employee->value);
            $delhi6->employees['Gajalpreet']->user()->associate($gajalpreet)->save();
        });
    }
}
