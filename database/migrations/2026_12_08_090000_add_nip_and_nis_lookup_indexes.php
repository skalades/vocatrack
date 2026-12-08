<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('teachers')) {
            Schema::table('teachers', function (Blueprint $table) {
                if (! Schema::hasIndex('teachers', 'idx_teachers_nip')) {
                    $table->index('nip', 'idx_teachers_nip');
                }
            });
        }

        if (Schema::hasTable('students')) {
            Schema::table('students', function (Blueprint $table) {
                if (! Schema::hasIndex('students', 'idx_students_nis')) {
                    $table->index('nis', 'idx_students_nis');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('teachers')) {
            Schema::table('teachers', function (Blueprint $table) {
                if (Schema::hasIndex('teachers', 'idx_teachers_nip')) {
                    $table->dropIndex('idx_teachers_nip');
                }
            });
        }

        if (Schema::hasTable('students')) {
            Schema::table('students', function (Blueprint $table) {
                if (Schema::hasIndex('students', 'idx_students_nis')) {
                    $table->dropIndex('idx_students_nis');
                }
            });
        }
    }
};
