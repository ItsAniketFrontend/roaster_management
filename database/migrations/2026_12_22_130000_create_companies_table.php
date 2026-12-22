<?php

use App\Enums\CompanyStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('logo_path')->nullable();
            $table->char('currency', 3)->default('AUD');
            $table->unsignedTinyInteger('week_starts_on')->default(1);
            // Rule settings (min_rest_hours, min_staff, ...); defaults in Company::DEFAULT_SETTINGS.
            $table->json('settings')->nullable();
            $table->string('status')->default(CompanyStatus::Trial->value)->index();
            $table->datetimes();
            $table->softDeletesDatetime();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
