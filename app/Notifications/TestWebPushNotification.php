<?php

namespace App\Notifications;

use App\Notifications\Concerns\SendsWebPush;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class TestWebPushNotification extends Notification
{
    use SendsWebPush;

    public function via(object $notifiable): array
    {
        if (blank(config('webpush.vapid.public_key')) || blank(config('webpush.vapid.private_key'))) {
            return [];
        }

        if (! method_exists($notifiable, 'pushSubscriptions') || ! $notifiable->pushSubscriptions()->exists()) {
            return [];
        }

        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, object $notification): WebPushMessage
    {
        $url = match ($notifiable->role ?? null) {
            'guru-pembimbing' => '/guru/dashboard',
            'admin-sekolah' => '/admin-sekolah/dashboard',
            default => '/siswa/beranda',
        };

        return $this->buildWebPushMessage(
            title: 'Notifikasi VokaTrack Aktif',
            body: 'Perangkat Anda siap menerima pembaruan penting secara langsung meski aplikasi ditutup.',
            url: $url,
            tag: 'vokatrack-push-test',
            actionTitle: 'Buka Aplikasi'
        );
    }
}
