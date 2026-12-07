<?php

namespace App\Services;

use App\Events\MessageDeleted;
use App\Events\StaffMessageSent;
use App\Models\School;
use App\Models\StaffMessage;
use App\Models\Teacher;
use App\Models\User;
use App\Notifications\StaffMessageReceivedNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StaffMessageService
{
    /** @var array<string, int> Memoisasi ringan per-request agar badge sidebar/dock tidak query ganda. */
    protected static array $unreadMemo = [];

    public static function clearUnreadMemo(): void
    {
        self::$unreadMemo = [];
    }

    /**
     * Kirim pesan privat 2-arah antara Admin Sekolah dan Guru Pembimbing.
     */
    public function sendMessage(
        Teacher $teacher,
        User $sender,
        string $body,
        ?UploadedFile $attachment = null
    ): StaffMessage {
        $teacher->loadMissing('user:id,school_id,name');
        $schoolId = (int) ($teacher->user?->school_id ?? $sender->school_id);
        abort_if($schoolId <= 0 || (int) $sender->school_id !== $schoolId, 403, 'Akses ditolak.');

        $senderRole = (string) $sender->role;
        abort_unless(in_array($senderRole, ['admin-sekolah', 'guru-pembimbing'], true), 403, 'Peran tidak diizinkan.');

        $attachmentPath = null;
        $storedBytes = 0;
        $secureFiles = app(SecureFileService::class);
        $school = null;

        if ($attachment) {
            $school = School::find($schoolId);
            if ($school && !app(StorageQuotaService::class)->canUpload($school, (int) $attachment->getSize())) {
                throw ValidationException::withMessages([
                    'attachment' => 'Kuota penyimpanan sekolah sudah penuh. Hapus berkas lama sebelum melampirkan foto.',
                ]);
            }

            [$attachmentPath, $storedBytes] = $this->storeCompressedAttachment($schoolId, $attachment, $secureFiles);
        }

        $now = now();

        try {
            $message = StaffMessage::create([
                'school_id' => $schoolId,
                'teacher_id' => $teacher->id,
                'sender_id' => $sender->id,
                'sender_role' => $senderRole,
                'body' => trim($body),
                'attachment_path' => $attachmentPath,
                'read_by_admin_at' => $senderRole === 'admin-sekolah' ? $now : null,
                'read_by_teacher_at' => $senderRole === 'guru-pembimbing' ? $now : null,
            ]);
        } catch (\Throwable $e) {
            if ($attachmentPath) {
                $secureFiles->delete($attachmentPath);
            }
            throw $e;
        }

        if ($attachmentPath && $storedBytes > 0) {
            $school ??= School::find($schoolId);
            if ($school) {
                app(StorageQuotaService::class)->recordUpload($school, $storedBytes);
            }
        }

        self::clearUnreadMemo();
        $message->load(['sender:id,name,role', 'teacher.user:id,name,school_id']);

        // Broadcast real-time via Laravel Reverb terlebih dahulu agar tidak terhambat HTTP WebPush
        try {
            broadcast(new StaffMessageSent($message))->toOthers();
        } catch (\Throwable $e) {
            Log::warning('[STAFF MESSAGE] Broadcast Reverb gagal untuk pesan #' . $message->id . ': ' . $e->getMessage());
        }

        try {
            $this->notifyRecipients($message, $teacher, $sender);
        } catch (\Throwable $e) {
            Log::warning('[STAFF MESSAGE] Gagal mengirim notifikasi pesan #' . $message->id . ': ' . $e->getMessage());
        }

        return $message;
    }

    /**
     * Hapus pesan Admin <-> Guru (HANYA diizinkan untuk Admin Sekolah di sekolah yang sama).
     */
    public function deleteMessage(StaffMessage $message, User $actor): void
    {
        abort_unless(
            $actor->role === 'admin-sekolah' && (int) $actor->school_id === (int) $message->school_id,
            403,
            'Hanya Admin Sekolah yang berwenang menghapus pesan.'
        );

        $messageId = (int) $message->id;
        $schoolId = (int) $message->school_id;
        $teacherId = (int) $message->teacher_id;
        $attachmentPath = $message->attachment_path;

        $freedBytes = 0;
        if ($attachmentPath) {
            $secureFiles = app(SecureFileService::class);
            $freedBytes = $secureFiles->size($attachmentPath);
            $secureFiles->delete($attachmentPath);
        }

        $message->delete();

        if ($freedBytes > 0 && $schoolId > 0) {
            $school = School::find($schoolId);
            if ($school) {
                app(StorageQuotaService::class)->recordDeletion($school, $freedBytes);
            }
        }

        self::clearUnreadMemo();

        try {
            broadcast(new MessageDeleted(
                scope: 'staff',
                messageId: $messageId,
                schoolId: $schoolId,
                studentPklId: null,
                teacherId: $teacherId,
                studentUserId: null,
            ))->toOthers();
        } catch (\Throwable $e) {
            Log::warning('[STAFF MESSAGE] Broadcast hapus pesan #' . $messageId . ' gagal: ' . $e->getMessage());
        }
    }

    /**
     * Ambil pesan kronologis percakapan privat Admin Sekolah <-> Guru Pembimbing.
     */
    public function getMessagesForTeacher(Teacher $teacher, int $limit = 100): Collection
    {
        return StaffMessage::where('teacher_id', $teacher->id)
            ->with('sender:id,name,role')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(max(1, $limit))
            ->get()
            ->reverse()
            ->values();
    }

    public function markReadByAdmin(Teacher $teacher): int
    {
        $updated = StaffMessage::where('teacher_id', $teacher->id)
            ->where('sender_role', 'guru-pembimbing')
            ->whereNull('read_by_admin_at')
            ->update(['read_by_admin_at' => now()]);

        if ($updated > 0) {
            self::clearUnreadMemo();
        }

        return $updated;
    }

    public function markReadByTeacher(Teacher $teacher): int
    {
        $updated = StaffMessage::where('teacher_id', $teacher->id)
            ->where('sender_role', 'admin-sekolah')
            ->whereNull('read_by_teacher_at')
            ->update(['read_by_teacher_at' => now()]);

        if ($updated > 0) {
            self::clearUnreadMemo();
        }

        return $updated;
    }

    public function markBellNotificationsReadForTeacher(?User $user, Teacher $teacher): void
    {
        if (!$user) {
            return;
        }

        $targetTeacherId = (int) $teacher->id;
        $matchingIds = $user->unreadNotifications()
            ->select(['id', 'data'])
            ->get()
            ->filter(fn ($n) => ($n->data['type'] ?? null) === 'staff_message'
                && (int) ($n->data['teacher_id'] ?? 0) === $targetTeacherId)
            ->pluck('id')
            ->all();

        if ($matchingIds !== []) {
            DB::table('notifications')
                ->whereIn('id', $matchingIds)
                ->whereNull('read_at')
                ->update(['read_at' => now()]);
        }
    }

    public function countUnreadForAdmin(?int $schoolId): int
    {
        if (!$schoolId) {
            return 0;
        }

        $key = 'staff-admin:' . $schoolId;
        if (!array_key_exists($key, self::$unreadMemo)) {
            self::$unreadMemo[$key] = StaffMessage::where('school_id', $schoolId)
                ->where('sender_role', 'guru-pembimbing')
                ->whereNull('read_by_admin_at')
                ->count();
        }

        return self::$unreadMemo[$key];
    }

    public function countUnreadForTeacher(?Teacher $teacher): int
    {
        if (!$teacher) {
            return 0;
        }

        $key = 'staff-teacher:' . $teacher->id;
        if (!array_key_exists($key, self::$unreadMemo)) {
            self::$unreadMemo[$key] = StaffMessage::where('teacher_id', $teacher->id)
                ->where('sender_role', 'admin-sekolah')
                ->whereNull('read_by_teacher_at')
                ->count();
        }

        return self::$unreadMemo[$key];
    }

    /**
     * Total gabungan unread pesan Siswa + pesan Guru untuk badge navigasi Admin Sekolah.
     */
    public function countTotalUnreadForAdmin(?int $schoolId): int
    {
        return app(StudentMessageService::class)->countUnreadForAdmin($schoolId)
            + $this->countUnreadForAdmin($schoolId);
    }

    /**
     * Total gabungan unread pesan Siswa + pesan Admin untuk badge navigasi Guru Pembimbing.
     */
    public function countTotalUnreadForTeacher(?Teacher $teacher): int
    {
        return app(StudentMessageService::class)->countUnreadForTeacher($teacher)
            + $this->countUnreadForTeacher($teacher);
    }

    /**
     * Daftar guru sekolah beserta ringkasan percakapan Admin <-> Guru (agregasi SQL ringan).
     *
     * @return array{threads: Collection, stats: array<string, int>}
     */
    public function getInboxForSchool(int $schoolId, array $filters = []): array
    {
        $teachers = Teacher::whereHas('user', fn ($q) => $q->where('school_id', $schoolId)->where('is_active', true))
            ->with('user:id,name,email')
            ->get();

        if ($teachers->isEmpty()) {
            return [
                'threads' => collect(),
                'stats' => [
                    'total_threads' => 0,
                    'unread_messages' => 0,
                    'waiting_reply' => 0,
                    'total_messages' => 0,
                ],
            ];
        }

        $summaries = StaffMessage::where('school_id', $schoolId)
            ->selectRaw("
                teacher_id,
                MAX(id) as latest_message_id,
                COUNT(*) as total_messages,
                SUM(CASE WHEN sender_role = 'guru-pembimbing' AND read_by_admin_at IS NULL THEN 1 ELSE 0 END) as unread_count,
                MAX(created_at) as last_activity_at
            ")
            ->groupBy('teacher_id')
            ->get()
            ->keyBy('teacher_id');

        $latestIds = $summaries->pluck('latest_message_id')->filter()->values();
        $latestMessages = $latestIds->isNotEmpty()
            ? StaffMessage::whereIn('id', $latestIds)->with('sender:id,name,role')->get()->keyBy('id')
            : collect();

        $stats = [
            'total_threads' => $summaries->count(),
            'unread_messages' => (int) $summaries->sum('unread_count'),
            'waiting_reply' => $summaries->filter(function ($row) use ($latestMessages) {
                $latest = $latestMessages->get($row->latest_message_id);

                return $latest && $latest->sender_role === 'guru-pembimbing';
            })->count(),
            'total_messages' => (int) $summaries->sum('total_messages'),
        ];

        $search = strtolower(trim((string) ($filters['search'] ?? '')));
        $status = (string) ($filters['status'] ?? '');

        $threads = $teachers->map(function (Teacher $teacher) use ($summaries, $latestMessages) {
            $row = $summaries->get($teacher->id);
            $latest = $row ? $latestMessages->get($row->latest_message_id) : null;

            return (object) [
                'teacher_id' => (int) $teacher->id,
                'teacher' => $teacher,
                'latest_message' => $latest,
                'unread_count' => $row ? (int) $row->unread_count : 0,
                'total_messages' => $row ? (int) $row->total_messages : 0,
                'is_waiting_reply' => $latest ? $latest->sender_role === 'guru-pembimbing' : false,
                'last_activity_at' => $latest?->created_at,
            ];
        });

        if ($search !== '') {
            $threads = $threads->filter(function ($item) use ($search) {
                $name = strtolower((string) ($item->teacher->user?->name ?? ''));
                $nip = strtolower((string) ($item->teacher->nip ?? ''));
                $body = strtolower((string) ($item->latest_message?->body ?? ''));

                return str_contains($name, $search) || str_contains($nip, $search) || str_contains($body, $search);
            });
        }

        if ($status === 'unread') {
            $threads = $threads->filter(fn ($item) => $item->unread_count > 0);
        } elseif ($status === 'waiting') {
            $threads = $threads->filter(fn ($item) => $item->is_waiting_reply);
        }

        $threads = $threads->sortByDesc(fn ($item) => [
            $item->unread_count > 0 ? 1 : 0,
            $item->last_activity_at ? $item->last_activity_at->timestamp : 0,
            $item->total_messages > 0 ? 1 : 0,
            -ord(strtolower(substr((string) ($item->teacher->user?->name ?? 'z'), 0, 1)) ?: 'z'),
        ])->values();

        return [
            'threads' => $threads,
            'stats' => $stats,
        ];
    }

    /**
     * @return array{0: string, 1: int}
     */
    protected function storeCompressedAttachment(
        int $schoolId,
        UploadedFile $attachment,
        SecureFileService $secureFiles
    ): array {
        $dir = 'schools/' . $schoolId . '/staff-messages/' . date('Y');

        try {
            $compressed = app(ImageCompressionService::class)->compressUploadedFile($attachment);
            if (!empty($compressed['data'])) {
                $ext = strtolower($compressed['extension'] ?: 'jpg');
                $path = $dir . '/' . Str::random(32) . '.' . $ext;
                $secureFiles->putContents($path, $compressed['data']);

                return [$path, (int) ($compressed['size'] ?? strlen($compressed['data']))];
            }
        } catch (\Throwable $e) {
            Log::warning('[STAFF MESSAGE] Fallback simpan lampiran tanpa kompresi: ' . $e->getMessage());
        }

        $path = $secureFiles->storeUploadedFile($attachment, $dir);

        return [$path, $secureFiles->size($path)];
    }

    protected function notifyRecipients(StaffMessage $message, Teacher $teacher, User $sender): void
    {
        $notification = new StaffMessageReceivedNotification($message);

        $sendSafe = static function (?User $recipient) use ($notification, $sender, $message): void {
            if (!$recipient || (int) $recipient->id === (int) $sender->id) {
                return;
            }
            try {
                $recipient->notify($notification);
            } catch (\Throwable $e) {
                Log::warning("[STAFF MESSAGE] Gagal mengirim notifikasi ke User #{$recipient->id} untuk pesan #{$message->id}: " . $e->getMessage());
            }
        };

        if ($sender->role === 'admin-sekolah') {
            $sendSafe($teacher->user);

            return;
        }

        $admins = User::where('school_id', $message->school_id)
            ->where('role', 'admin-sekolah')
            ->where('is_active', true)
            ->get();

        foreach ($admins as $admin) {
            $sendSafe($admin);
        }
    }
}
