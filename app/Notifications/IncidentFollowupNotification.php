<?php

namespace App\Notifications;

use App\Models\IncidentFollowup;
use App\Models\IncidentReport;
use App\Notifications\Concerns\SendsWebPush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushMessage;

class IncidentFollowupNotification extends Notification implements ShouldQueue
{
    use Queueable, SendsWebPush;

    public function __construct(
        public IncidentReport $report,
        public IncidentFollowup $followup,
        public ?string $newStatus = null
    ) {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return $this->appendWebPushChannel(['database'], $notifiable, 'incident_followup');
    }

    public function toWebPush(object $notifiable, object $notification): WebPushMessage
    {
        $payload = $this->toArray($notifiable);

        return $this->buildWebPushMessage(
            title: $payload['title'],
            body: $payload['message'],
            url: $this->resolveUrlForUser($notifiable, true),
            tag: 'incident-' . $this->report->id,
            actionTitle: 'Lihat Tindak Lanjut',
            requireInteraction: true
        );
    }

    public function toArray(object $notifiable): array
    {
        $statusLabels = [
            'submitted' => 'Menunggu Tindak Lanjut',
            'in_progress' => 'Sedang Ditangani',
            'resolved' => 'Telah Diselesaikan',
            'dismissed' => 'Ditutup',
        ];

        $statusStr = $statusLabels[$this->report->status] ?? ucfirst($this->report->status);
        $isStaff = in_array($notifiable->role ?? null, ['guru-pembimbing', 'admin-sekolah'], true);
        $title = $isStaff
            ? "Update Siswa: Laporan {$this->report->subject}"
            : "Tindak Lanjut Laporan Kendala: {$statusStr}";
        $message = "Catatan: \"{$this->followup->action_note}\"";

        return [
            'type' => 'incident_followup',
            'title' => $title,
            'message' => $message,
            'incident_report_id' => $this->report->id,
            'status' => $this->report->status,
            'url' => $this->resolveUrlForUser($notifiable),
            'color' => $this->report->status === 'resolved' ? 'emerald' : 'indigo',
            'created_at' => now()->toIso8601String(),
        ];
    }

    protected function resolveUrlForUser(object $notifiable, bool $relative = false): string
    {
        return match ($notifiable->role ?? null) {
            'admin-sekolah' => $relative ? '/admin-sekolah/incidents' : route('adminsekolah.incidents'),
            'guru-pembimbing' => $relative ? '/guru/incidents' : route('guru.incidents'),
            default => $relative ? '/siswa/kendala' : route('student.incidents'),
        };
    }
}
