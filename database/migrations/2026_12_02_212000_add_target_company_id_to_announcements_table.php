<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->foreignId('target_company_id')
                ->nullable()
                ->after('target_major_id')
                ->constrained('companies')
                ->nullOnDelete();

            $table->index(['school_id', 'target_company_id']);
        });
    }

    public function down(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->dropIndex(['school_id', 'target_company_id']);
            $table->dropConstrainedForeignId('target_company_id');
        });
    }
};
