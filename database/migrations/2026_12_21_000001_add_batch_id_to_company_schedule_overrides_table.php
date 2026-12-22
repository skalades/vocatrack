<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_schedule_overrides', function (Blueprint $table) {
            $table->uuid('batch_id')->nullable()->after('company_id');
            $table->index(['company_id', 'batch_id'], 'cso_company_batch_idx');
        });
    }

    public function down(): void
    {
        Schema::table('company_schedule_overrides', function (Blueprint $table) {
            $table->dropIndex('cso_company_batch_idx');
            $table->dropColumn('batch_id');
        });
    }
};
