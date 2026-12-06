<?php

namespace App\Notifications;

use App\Models\StaffMessage;
use App\Notifications\Concerns\SendsWebPush;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Notifikasi pesan privat 2-arah Admin Sekolah <-> Guru Pembimbing.
 * Dikirim secara real-time (tanpa ShouldQueue) via database + WebPush PWA.
 */
class StaffMessageReceivedNotification extends Notification
{
    use SendsWebPush;

    public function __construct(
        public StaffMessage $staffMessage
    ) {}

    public function via(object $notifiable): array
    {
        return $this->appendWebPushChannel(['database'], $notifiable, 'staff_message');
    }

    public function toWebPush(object $notifiable, object $notification): WebPushMessage
    {
        $payload = $this->toArray($notifiable);

        return $this->buildWebPushMessage(
            title: $payload['title'],
            body: $payload['message'],
            url: $payload['relative_url'] ?? $payload['url'],
            tag: 'staff-message-' . $this->staffMessage->teacher_id,
            actionTitle: 'Buka Pesan',
            requireInteraction: false
        );
    }

    public function toArray(object $notifiable): array
    {
        $this->staffMessage->loadMissing([
            'sender:id,name,role',
            'teacher.user:id,name',
        ]);

        $role = $notifiable->role ?? null;
        $teacherId = (int) $this->staffMessage->teacher_id;
        $senderName = $this->staffMessage->sender?->name ?? 'Pengguna';
        $teacherName = $this->staffMessage->teacher?->user?->name ?? 'Guru Pembimbing';
        $snippet = Str::limit(trim((string) $this->staffMessage->body), 120);

        if ($role === 'admin-sekolah') {
            $title = "Pesan Guru: {$teacherName}";
            $message = $snippet;
            $url = route('adminsekolah.messages', ['tab' => 'guru', 'teacher' => $teacherId]);
            $relativeUrl = '/admin-sekolah/pesan?tab=guru&teacher=' . $teacherId;
            $color = 'indigo';
        } else {
            $title = 'Pesan dari Admin Sekolah';
            $message = "{$senderName}: {$snippet}";
            $url = route('guru.messages', ['tab' => 'admin']);
            $relativeUrl = '/guru/pesan?tab=admin';
            $color = 'emerald';
        }

        return [
            'type' => 'staff_message',
            'title' => $title,
            'message' => $message,
            'staff_message_id' => (int) $this->staffMessage->id,
            'teacher_id' => $teacherId,
            'url' => $url,
            'relative_url' => $relativeUrl,
            'color' => $color,
            'created_at' => now()->toIso8601String(),
        ];
    }
}
