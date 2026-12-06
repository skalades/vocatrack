<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->string('sender_role', 32); // admin-sekolah | guru-pembimbing
            $table->text('body');
            $table->string('attachment_path')->nullable();
            $table->timestamp('read_by_admin_at')->nullable();
            $table->timestamp('read_by_teacher_at')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'teacher_id', 'created_at'], 'staff_msg_school_teacher_created_idx');
            $table->index(['school_id', 'sender_role', 'read_by_admin_at'], 'staff_msg_admin_unread_idx');
            $table->index(['teacher_id', 'sender_role', 'read_by_teacher_at'], 'staff_msg_teacher_unread_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_messages');
    }
};
