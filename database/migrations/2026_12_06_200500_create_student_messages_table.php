<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('student_pkl_id')->constrained('student_pkl')->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->string('sender_role', 32);
            $table->string('template_key', 50)->nullable();
            $table->text('body');
            $table->string('attachment_path', 500)->nullable();
            $table->timestamp('read_by_student_at')->nullable();
            $table->timestamp('read_by_teacher_at')->nullable();
            $table->timestamp('read_by_admin_at')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'student_pkl_id', 'created_at'], 'idx_sm_school_spkl_created');
            $table->index(['student_pkl_id', 'read_by_teacher_at'], 'idx_sm_spkl_read_teacher');
            $table->index(['student_pkl_id', 'read_by_student_at'], 'idx_sm_spkl_read_student');
            $table->index(['school_id', 'read_by_admin_at'], 'idx_sm_school_read_admin');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_messages');
    }
};
