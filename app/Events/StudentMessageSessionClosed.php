<?php

namespace App\Events;

use App\Models\StudentMessageSession;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Event broadcast real-time melalui Laravel Reverb ketika sesi percakapan siswa ditutup/terselesaikan.
 */
class StudentMessageSessionClosed implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public StudentMessageSession $session
    ) {
        $this->session->loadMissing([
            'closedBy:id,name,role',
            'studentPkl.student.user:id,name',
            'studentPkl.teacher.user:id,name',
        ]);
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        $spkl = $this->session->studentPkl;
        $channels = [
            new PrivateChannel('student-messages.spkl.' . $this->session->student_pkl_id),
        ];

        if ($this->session->school_id) {
            $channels[] = new PrivateChannel('school-inbox.' . $this->session->school_id);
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
        return 'student.session.closed';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $session = $this->session;
        $closedAt = $session->closed_at ?? now();

        return [
            'session_id' => (int) $session->id,
            'student_pkl_id' => (int) $session->student_pkl_id,
            'school_id' => (int) $session->school_id,
            'status' => (string) $session->status,
            'category' => $session->category,
            'category_label' => $session->category_label,
            'subject' => $session->subject,
            'display_title' => $session->display_title,
            'closed_by_id' => $session->closed_by_id ? (int) $session->closed_by_id : null,
            'closed_by_name' => $session->closedBy?->name ?? $session->closed_by_role_label ?? 'Pengguna',
            'closed_by_role' => $session->closed_by_role,
            'closed_by_role_label' => $session->closed_by_role_label ?? 'Pengguna',
            'closed_at_label' => $closedAt->isoFormat('D MMM Y, HH:mm'),
            'url_admin' => '/admin-sekolah/pesan?spkl=' . $session->student_pkl_id . '&session=' . $session->id,
            'url_teacher' => '/guru/pesan?spkl=' . $session->student_pkl_id . '&session=' . $session->id,
            'url_student' => '/siswa/pesan?session=' . $session->id,
        ];
    }
}
