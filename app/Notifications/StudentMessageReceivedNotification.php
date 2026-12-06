<?php

namespace App\Notifications;

use App\Models\StudentMessage;
use App\Notifications\Concerns\SendsWebPush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Notifikasi pesan bimbingan 2-arah (Siswa <-> Guru Pembimbing & Admin Sekolah).
 * Sengaja hanya menggunakan in-app database + WebPush (tanpa WhatsApp) untuk mencegah spam.
 */
class StudentMessageReceivedNotification extends Notification implements ShouldQueue
{
    use Queueable, SendsWebPush;

    public function __construct(
        public StudentMessage $studentMessage
    ) {}

    public function via(object $notifiable): array
    {
        return $this->appendWebPushChannel(['database'], $notifiable, 'student_message');
    }

    public function toWebPush(object $notifiable, object $notification): WebPushMessage
    {
        $payload = $this->toArray($notifiable);

        return $this->buildWebPushMessage(
            title: $payload['title'],
            body: $payload['message'],
            url: $payload['url'],
            tag: 'student-message-' . $this->studentMessage->student_pkl_id,
            actionTitle: 'Buka Pesan',
            requireInteraction: false
        );
    }

    public function toArray(object $notifiable): array
    {
        $role = $notifiable->role ?? null;
        $spkl = $this->studentMessage->studentPkl;
        $senderName = $this->studentMessage->sender?->name ?? 'Pengguna';
        $studentName = $spkl?->student?->user?->name ?? 'Siswa PKL';
        $templateLabel = $this->studentMessage->template_label;
        $snippet = Str::limit(trim($this->studentMessage->body), 120);

        if ($role === 'siswa') {
            $senderBadge = $this->studentMessage->isFromAdmin() ? 'Admin Sekolah' : 'Guru Pembimbing';
            $title = "Balasan dari {$senderBadge}";
            $message = "{$senderName}: {$snippet}";
            $url = route('student.messages');
            $color = 'emerald';
        } elseif ($role === 'admin-sekolah') {
            $prefix = $templateLabel ? "[{$templateLabel}] " : '';
            $title = "Pesan Siswa: {$studentName}";
            $message = "{$prefix}{$snippet}";
            $url = route('adminsekolah.messages', ['spkl' => $this->studentMessage->student_pkl_id]);
            $color = 'indigo';
        } else {
            $prefix = $templateLabel ? "[{$templateLabel}] " : '';
            if ($this->studentMessage->isFromAdmin()) {
                $title = "Balasan Admin pada Pesan {$studentName}";
                $message = "{$senderName}: {$snippet}";
            } else {
                $title = "Pesan Baru dari {$studentName}";
                $message = "{$prefix}{$snippet}";
            }
            $url = route('guru.messages', ['spkl' => $this->studentMessage->student_pkl_id]);
            $color = 'emerald';
        }

        return [
            'type' => 'student_message',
            'title' => $title,
            'message' => $message,
            'student_message_id' => $this->studentMessage->id,
            'student_pkl_id' => $this->studentMessage->student_pkl_id,
            'template_key' => $this->studentMessage->template_key,
            'url' => $url,
            'color' => $color,
            'created_at' => now()->toIso8601String(),
        ];
    }
}
