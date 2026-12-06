<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Event broadcast real-time melalui Laravel Reverb ketika Admin Sekolah
 * menghapus pesan (baik pada thread Siswa maupun thread Guru Pembimbing).
 */
class MessageDeleted implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public string $scope, // 'student' | 'staff'
        public int $messageId,
        public int $schoolId,
        public ?int $studentPklId = null,
        public ?int $teacherId = null,
        public ?int $studentUserId = null,
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        $channels = [];

        if ($this->scope === 'student' && $this->studentPklId) {
            $channels[] = new PrivateChannel('student-messages.spkl.' . $this->studentPklId);
        }

        if ($this->scope === 'staff' && $this->teacherId) {
            $channels[] = new PrivateChannel('staff-messages.teacher.' . $this->teacherId);
        }

        if ($this->schoolId > 0) {
            $channels[] = new PrivateChannel('school-inbox.' . $this->schoolId);
        }

        if ($this->teacherId) {
            $channels[] = new PrivateChannel('teacher-inbox.' . $this->teacherId);
        }

        if ($this->scope === 'student' && $this->studentUserId) {
            $channels[] = new PrivateChannel('student-inbox.' . $this->studentUserId);
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'message.deleted';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'scope' => $this->scope,
            'message_id' => $this->messageId,
            'school_id' => $this->schoolId,
            'student_pkl_id' => $this->studentPklId,
            'teacher_id' => $this->teacherId,
        ];
    }
}
