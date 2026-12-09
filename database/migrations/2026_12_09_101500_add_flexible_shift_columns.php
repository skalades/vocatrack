<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            if (! Schema::hasColumn('companies', 'flexible_shift_enabled')) {
                $table->boolean('flexible_shift_enabled')->default(false)->after('override_hours');
            }
            if (! Schema::hasColumn('companies', 'flexible_skip_auto_alfa')) {
                $table->boolean('flexible_skip_auto_alfa')->default(false)->after('flexible_shift_enabled');
            }
        });

        Schema::table('attendances', function (Blueprint $table) {
            if (! Schema::hasColumn('attendances', 'work_group_id')) {
                $table->foreignId('work_group_id')
                    ->nullable()
                    ->after('student_pkl_id')
                    ->constrained('company_work_groups')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('attendances', 'shift_name_snapshot')) {
                $table->string('shift_name_snapshot', 120)->nullable()->after('work_group_id');
            }
            if (! Schema::hasColumn('attendances', 'shift_work_hours_snapshot')) {
                $table->json('shift_work_hours_snapshot')->nullable()->after('shift_name_snapshot');
            }
            if (! Schema::hasColumn('attendances', 'is_flexible_shift')) {
                $table->boolean('is_flexible_shift')->default(false)->after('shift_work_hours_snapshot');
            }
            if (! Schema::hasColumn('attendances', 'shift_verification_status')) {
                $table->string('shift_verification_status', 20)->nullable()->after('is_flexible_shift')->index();
            }
            if (! Schema::hasColumn('attendances', 'shift_verified_by')) {
                $table->foreignId('shift_verified_by')
                    ->nullable()
                    ->after('shift_verification_status')
                    ->constrained('users')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('attendances', 'shift_verified_at')) {
                $table->timestamp('shift_verified_at')->nullable()->after('shift_verified_by');
            }
            if (! Schema::hasColumn('attendances', 'shift_verification_notes')) {
                $table->string('shift_verification_notes', 255)->nullable()->after('shift_verified_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            if (Schema::hasColumn('attendances', 'shift_verified_by')) {
                $table->dropConstrainedForeignId('shift_verified_by');
            }
            if (Schema::hasColumn('attendances', 'work_group_id')) {
                $table->dropConstrainedForeignId('work_group_id');
            }
            $dropCols = array_values(array_filter([
                'shift_name_snapshot',
                'shift_work_hours_snapshot',
                'is_flexible_shift',
                'shift_verification_status',
                'shift_verified_at',
                'shift_verification_notes',
            ], fn (string $col) => Schema::hasColumn('attendances', $col)));

            if (! empty($dropCols)) {
                $table->dropColumn($dropCols);
            }
        });

        Schema::table('companies', function (Blueprint $table) {
            $dropCols = array_values(array_filter([
                'flexible_shift_enabled',
                'flexible_skip_auto_alfa',
            ], fn (string $col) => Schema::hasColumn('companies', $col)));

            if (! empty($dropCols)) {
                $table->dropColumn($dropCols);
            }
        });
    }
};
