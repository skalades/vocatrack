<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_message_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('student_pkl_id')->constrained('student_pkl')->cascadeOnDelete();
            $table->string('category', 50)->nullable();
            $table->string('subject', 140)->nullable();
            $table->string('status', 20)->default('open');
            $table->foreignId('opened_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('closed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('closed_by_role', 32)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->index(['student_pkl_id', 'status', 'last_message_at'], 'idx_sms_spkl_status_last');
            $table->index(['school_id', 'status', 'last_message_at'], 'idx_sms_school_status_last');
        });

        Schema::table('student_messages', function (Blueprint $table) {
            $table->foreignId('session_id')
                ->nullable()
                ->after('student_pkl_id')
                ->constrained('student_message_sessions')
                ->nullOnDelete();

            $table->index(['student_pkl_id', 'session_id', 'created_at'], 'idx_sm_spkl_session_created');
        });

        // Backfill otomatis: hubungkan pesan siswa lama (tanpa session_id) ke 1 sesi aktif per student_pkl_id
        $existingThreads = DB::table('student_messages')
            ->whereNull('session_id')
            ->selectRaw('student_pkl_id, MAX(school_id) as school_id, MIN(created_at) as first_at, MAX(created_at) as last_at')
            ->groupBy('student_pkl_id')
            ->get();

        foreach ($existingThreads as $thread) {
            $firstMessage = DB::table('student_messages')
                ->where('student_pkl_id', $thread->student_pkl_id)
                ->whereNull('session_id')
                ->orderBy('created_at')
                ->orderBy('id')
                ->first();

            $latestTemplateMsg = DB::table('student_messages')
                ->where('student_pkl_id', $thread->student_pkl_id)
                ->whereNull('session_id')
                ->whereNotNull('template_key')
                ->orderByDesc('id')
                ->first();

            $sessionId = DB::table('student_message_sessions')->insertGetId([
                'school_id' => $thread->school_id,
                'student_pkl_id' => $thread->student_pkl_id,
                'category' => $latestTemplateMsg->template_key ?? null,
                'subject' => null,
                'status' => 'open',
                'opened_by_id' => $firstMessage->sender_id ?? null,
                'closed_by_id' => null,
                'closed_by_role' => null,
                'closed_at' => null,
                'last_message_at' => $thread->last_at,
                'created_at' => $thread->first_at ?? now(),
                'updated_at' => $thread->last_at ?? now(),
            ]);

            DB::table('student_messages')
                ->where('student_pkl_id', $thread->student_pkl_id)
                ->whereNull('session_id')
                ->update(['session_id' => $sessionId]);
        }
    }

    public function down(): void
    {
        Schema::table('student_messages', function (Blueprint $table) {
            $table->dropIndex('idx_sm_spkl_session_created');
            $table->dropConstrainedForeignId('session_id');
        });

        Schema::dropIfExists('student_message_sessions');
    }
};
