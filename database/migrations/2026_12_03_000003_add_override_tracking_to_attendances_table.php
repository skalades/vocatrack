<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->timestamp('checkin_overridden_at')->nullable()->after('is_mock_detected');
            $table->foreignId('checkin_overridden_by')->nullable()->after('checkin_overridden_at')->constrained('users')->nullOnDelete();
            $table->timestamp('checkout_overridden_at')->nullable()->after('is_checkout_mock_detected');
            $table->foreignId('checkout_overridden_by')->nullable()->after('checkout_overridden_at')->constrained('users')->nullOnDelete();
            $table->text('checkout_notes')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropConstrainedForeignId('checkin_overridden_by');
            $table->dropConstrainedForeignId('checkout_overridden_by');
            $table->dropColumn(['checkin_overridden_at', 'checkout_overridden_at']);
            $table->string('checkout_notes', 255)->nullable()->change();
        });
    }
};
