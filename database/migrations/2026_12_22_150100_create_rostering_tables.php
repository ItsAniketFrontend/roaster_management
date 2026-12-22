<?php

use App\Enums\RequestStatus;
use App\Enums\RosterStatus;
use App\Enums\ShiftKind;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->cascadeOnDelete(); // null = all branches
            $table->string('name');
            $table->time('starts_at');
            $table->time('ends_at')->nullable(); // null when ends_relative_to_close
            $table->boolean('ends_relative_to_close')->default(false);
            $table->smallInteger('close_offset_minutes')->default(0);
            $table->unsignedSmallInteger('break_minutes')->default(0);
            $table->char('colour', 7)->default('#ffc53d');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->datetimes();
        });

        Schema::create('rosters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->date('week_start');
            $table->string('status')->default(RosterStatus::Draft->value);
            $table->dateTime('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            // Publish count; a published week's snapshot has this version.
            $table->unsignedInteger('version')->default(0);
            // Bumped on every change, so open pages can poll for updates cheaply.
            $table->unsignedInteger('revision')->default(0);
            $table->datetimes();

            $table->unique(['branch_id', 'week_start']);
            $table->index(['company_id', 'week_start']);
        });

        Schema::create('roster_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('roster_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            // The shifts staff saw for this version (what employees read until the next publish).
            $table->json('shifts');
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('published_at');
            $table->datetimes();

            $table->unique(['roster_id', 'version']);
        });

        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('roster_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind')->default(ShiftKind::Timed->value);
            $table->date('roster_date'); // branch-local day the shift belongs to
            $table->dateTime('starts_at')->nullable(); // UTC; null for duties
            $table->dateTime('ends_at')->nullable();
            $table->unsignedSmallInteger('break_minutes')->default(0);
            $table->string('duty_label')->nullable();
            $table->string('note')->nullable();
            $table->foreignId('shift_template_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->datetimes();
            $table->softDeletesDatetime();

            $table->index(['employee_id', 'roster_date']);
            $table->index(['branch_id', 'roster_date']);
        });

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE shifts ADD CONSTRAINT shifts_times_check CHECK (starts_at IS NULL OR ends_at IS NULL OR ends_at > starts_at)');
        }

        Schema::create('time_off', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('kind');
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->datetimes();

            $table->unique(['employee_id', 'date']);
            $table->index(['company_id', 'date']);
        });

        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_paid')->default(true);
            $table->char('colour', 7)->default('#dfe3ff');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->datetimes();
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained()->restrictOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->text('reason')->nullable();
            $table->string('status')->default(RequestStatus::Pending->value);
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->string('decision_note')->nullable();
            $table->datetimes();

            $table->index(['company_id', 'status']);
            $table->index(['employee_id', 'starts_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('leave_types');
        Schema::dropIfExists('time_off');
        Schema::dropIfExists('shifts');
        Schema::dropIfExists('roster_snapshots');
        Schema::dropIfExists('rosters');
        Schema::dropIfExists('shift_templates');
    }
};
