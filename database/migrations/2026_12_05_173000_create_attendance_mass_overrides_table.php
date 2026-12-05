<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_mass_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->date('date');
            $table->string('scope', 20); // checkin | checkout | full
            $table->foreignId('major_id')->nullable()->constrained('majors')->nullOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->time('custom_checkin_time')->nullable();
            $table->time('custom_checkout_time')->nullable();
            $table->text('reason');
            $table->unsignedInteger('affected_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->json('summary_meta')->nullable();
            $table->longText('snapshots')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('revoke_reason')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'date']);
            $table->index(['school_id', 'date', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_mass_overrides');
    }
};
