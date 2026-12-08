<?php

namespace App\Events;

use App\Models\StudentMessage;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/**
 * Event broadcast real-time (sub-detik) melalui Laravel Reverb ketika pesan baru dikirim
 * dalam percakapan 2-arah (Siswa <-> Guru Pembimbing & Admin Sekolah).
 */
class StudentMessageSent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public StudentMessage $studentMessage
    ) {
        $this->studentMessage->loadMissing([
            'sender:id,name,role',
            'session:id,status,category,subject',
            'studentPkl.student.user:id,name',
            'studentPkl.teacher.user:id,name',
        ]);
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        $spkl = $this->studentMessage->studentPkl;
        $channels = [
            new PrivateChannel('student-messages.spkl.' . $this->studentMessage->student_pkl_id),
        ];

        if ($this->studentMessage->school_id) {
            $channels[] = new PrivateChannel('school-inbox.' . $this->studentMessage->school_id);
        }

        if ($spkl?->teacher_id) {
            $channels[] = new PrivateChannel('teacher-inbox.' . $spkl->teacher_id);
        }

        if ($spkl?->student?->user_id) {
            $channels[] = new PrivateChannel('student-inbox.' . $spkl->student->user_id);
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'student.message.sent';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $msg = $this->studentMessage;
        $spkl = $msg->studentPkl;
        $templateMeta = $msg->template_meta;
        $studentName = $spkl?->student?->user?->name ?? 'Siswa PKL';
        $senderName = $msg->sender?->name ?? 'Pengguna';
        $senderRoleLabel = match ($msg->sender_role) {
            'admin-sekolah' => 'Admin Sekolah',
            'guru-pembimbing' => 'Guru Pembimbing',
            default => 'Siswa',
        };

        $createdAt = $msg->created_at ?? now();

        return [
            'id' => (int) $msg->id,
            'student_pkl_id' => (int) $msg->student_pkl_id,
            'session_id' => $msg->session_id ? (int) $msg->session_id : null,
            'session_status' => $msg->session?->status,
            'session_subject' => $msg->session?->subject,
            'session_title' => $msg->session?->display_title,
            'school_id' => (int) $msg->school_id,
            'sender_id' => (int) $msg->sender_id,
            'sender_name' => $senderName,
            'sender_role' => (string) $msg->sender_role,
            'sender_role_label' => $senderRoleLabel,
            'student_name' => $studentName,
            'body' => (string) $msg->body,
            'snippet' => Str::limit(trim((string) $msg->body), 120),
            'template_key' => $msg->template_key,
            'template_label' => $templateMeta['label'] ?? null,
            'template_badge_class' => $templateMeta['badge_class'] ?? null,
            'attachment_url' => $msg->attachment_url,
            'created_at_time' => $createdAt->format('H:i'),
            'created_at_date' => $createdAt->format('Y-m-d'),
            'created_at_date_label' => $createdAt->isToday()
                ? 'Hari ini'
                : ($createdAt->isYesterday() ? 'Kemarin' : $createdAt->isoFormat('D MMM Y')),
            'url_admin' => '/admin-sekolah/pesan?spkl=' . $msg->student_pkl_id,
            'url_teacher' => '/guru/pesan?spkl=' . $msg->student_pkl_id,
            'url_student' => '/siswa/pesan',
        ];
    }
}
