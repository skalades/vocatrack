<?php

namespace App\Events;

use App\Models\StaffMessage;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/**
 * Event broadcast real-time melalui Laravel Reverb ketika pesan privat
 * Admin Sekolah <-> Guru Pembimbing dikirim.
 */
class StaffMessageSent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public StaffMessage $staffMessage
    ) {
        $this->staffMessage->loadMissing([
            'sender:id,name,role',
            'teacher.user:id,name',
        ]);
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        $channels = [
            new PrivateChannel('staff-messages.teacher.' . $this->staffMessage->teacher_id),
        ];

        if ($this->staffMessage->school_id) {
            $channels[] = new PrivateChannel('school-inbox.' . $this->staffMessage->school_id);
        }

        if ($this->staffMessage->teacher_id) {
            $channels[] = new PrivateChannel('teacher-inbox.' . $this->staffMessage->teacher_id);
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'staff.message.sent';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $msg = $this->staffMessage;
        $teacherName = $msg->teacher?->user?->name ?? 'Guru Pembimbing';
        $senderName = $msg->sender?->name ?? ($msg->isFromAdmin() ? 'Admin Sekolah' : $teacherName);
        $senderRoleLabel = $msg->isFromAdmin() ? 'Admin Sekolah' : 'Guru Pembimbing';
        $createdAt = $msg->created_at ?? now();

        return [
            'id' => (int) $msg->id,
            'scope' => 'staff',
            'school_id' => (int) $msg->school_id,
            'teacher_id' => (int) $msg->teacher_id,
            'teacher_name' => $teacherName,
            'sender_id' => (int) $msg->sender_id,
            'sender_name' => $senderName,
            'sender_role' => (string) $msg->sender_role,
            'sender_role_label' => $senderRoleLabel,
            'body' => (string) $msg->body,
            'snippet' => Str::limit(trim((string) $msg->body), 120),
            'attachment_url' => $msg->attachment_url,
            'delete_url' => route('adminsekolah.staff-messages.destroy', $msg->id, false),
            'created_at_time' => $createdAt->format('H:i'),
            'created_at_date' => $createdAt->format('Y-m-d'),
            'created_at_date_label' => $createdAt->isToday()
                ? 'Hari ini'
                : ($createdAt->isYesterday() ? 'Kemarin' : $createdAt->isoFormat('D MMM Y')),
            'url_admin' => '/admin-sekolah/pesan?tab=guru&teacher=' . $msg->teacher_id,
            'url_teacher' => '/guru/pesan?tab=admin',
        ];
    }
}
