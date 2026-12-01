<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_work_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('color', 20)->default('indigo');
            $table->string('schedule_type', 30)->default('inherit'); // inherit, odd_dates, even_dates, weekly, rolling
            $table->json('custom_work_days')->nullable(); // ISO weekdays [1..7] for weekly
            $table->json('excluded_weekdays')->nullable(); // ISO weekdays always off for odd_dates/even_dates/rolling (e.g. [7] for Sunday)
            $table->unsignedSmallInteger('rolling_work_days')->nullable();
            $table->unsignedSmallInteger('rolling_off_days')->nullable();
            $table->date('anchor_date')->nullable();
            $table->boolean('works_on_holidays')->nullable(); // null = follow company, true/false = override
            $table->boolean('override_hours')->default(false);
            $table->json('custom_work_hours')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['company_id', 'is_active']);
            $table->index(['school_id', 'company_id']);
        });

        Schema::create('student_work_group_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('student_pkl_id')->constrained('student_pkl')->cascadeOnDelete();
            $table->foreignId('work_group_id')->constrained('company_work_groups')->cascadeOnDelete();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('notes', 255)->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['student_pkl_id', 'start_date', 'end_date'], 'swga_spkl_dates_idx');
            $table->index(['work_group_id']);
        });

        Schema::create('company_schedule_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('work_group_id')->nullable()->constrained('company_work_groups')->cascadeOnDelete();
            $table->foreignId('student_pkl_id')->nullable()->constrained('student_pkl')->cascadeOnDelete();
            $table->date('override_date');
            $table->string('override_type', 20); // off, work
            $table->foreignId('target_work_group_id')->nullable()->constrained('company_work_groups')->nullOnDelete();
            $table->json('custom_work_hours')->nullable();
            $table->string('reason', 255)->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'override_date'], 'cso_company_date_idx');
            $table->index(['work_group_id', 'override_date'], 'cso_group_date_idx');
            $table->index(['student_pkl_id', 'override_date'], 'cso_spkl_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_schedule_overrides');
        Schema::dropIfExists('student_work_group_assignments');
        Schema::dropIfExists('company_work_groups');
    }
};
