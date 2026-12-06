<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_messages', function (Blueprint $table) {
            $table->index(['student_pkl_id', 'sender_role', 'read_by_teacher_at'], 'idx_sm_spkl_role_read_teacher');
            $table->index(['school_id', 'sender_role', 'read_by_admin_at'], 'idx_sm_school_role_read_admin');
            $table->index(['student_pkl_id', 'template_key'], 'idx_sm_spkl_template');
        });
    }

    public function down(): void
    {
        Schema::table('student_messages', function (Blueprint $table) {
            $table->dropIndex('idx_sm_spkl_role_read_teacher');
            $table->dropIndex('idx_sm_school_role_read_admin');
            $table->dropIndex('idx_sm_spkl_template');
        });
    }
};
