<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * The three company roles exist in every environment, including production,
 * so they are created here rather than in a seeder. They have no company
 * (company_id null), which makes them usable in every company.
 * Names must match App\Enums\Role; literals keep this migration stable.
 */
return new class extends Migration
{
    private const ROLES = ['company_admin', 'branch_manager', 'employee'];

    public function up(): void
    {
        $now = now();

        foreach (self::ROLES as $name) {
            DB::table(config('permission.table_names.roles'))->insertOrIgnore([
                'company_id' => null,
                'name' => $name,
                'guard_name' => 'web',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table(config('permission.table_names.roles'))
            ->whereNull('company_id')
            ->whereIn('name', self::ROLES)
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
