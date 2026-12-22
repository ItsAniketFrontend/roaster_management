<?php

use App\Enums\EmployeeStatus;
use App\Enums\EmploymentType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            // Set once the employee accepts their invite.
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('first_name');
            $table->string('last_name')->nullable();
            $table->string('display_name');
            $table->string('email')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('position')->default('Team member');
            $table->char('colour', 7)->default('#2639e0');
            $table->string('employment_type')->default(EmploymentType::Casual->value);
            $table->decimal('hourly_rate', 8, 2)->nullable();
            $table->decimal('max_hours_per_week', 5, 2)->nullable();
            $table->boolean('include_in_auto_fill')->default(true);
            $table->date('started_on')->nullable();
            $table->string('status')->default(EmployeeStatus::Active->value);
            $table->datetimes();
            $table->softDeletesDatetime();

            $table->index(['company_id', 'status', 'display_name']);
        });

        Schema::create('branch_employee', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->datetimes();

            $table->unique(['employee_id', 'branch_id']);
            $table->index('branch_id');
        });

        Schema::create('invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('email')->nullable();
            $table->string('role');
            // SHA-256 of the token in the link; the token itself is never stored.
            $table->char('token_hash', 64)->unique();
            $table->dateTime('expires_at');
            $table->dateTime('accepted_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->datetimes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invitations');
        Schema::dropIfExists('branch_employee');
        Schema::dropIfExists('employees');
    }
};
