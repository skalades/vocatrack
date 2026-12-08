<?php

namespace App\Services;

use App\Events\MessageDeleted;
use App\Events\StudentMessageSent;
use App\Events\StudentMessageSessionClosed;
use App\Models\School;
use App\Models\StudentMessage;
use App\Models\StudentMessageSession;
use App\Models\StudentPkl;
use App\Models\Teacher;
use App\Models\User;
use App\Notifications\StudentMessageReceivedNotification;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator as ConcretePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StudentMessageService
{
    /** @var array<string, int> Memoisasi ringan per-request agar badge di sidebar/dock/sheet tidak query ganda. */
    protected static array $unreadMemo = [];

    public static function clearUnreadMemo(): void
    {
        self::$unreadMemo = [];
    }

    /**
     * Ambil sesi percakapan yang masih aktif (open) untuk 1 penugasan PKL siswa.
     */
    public function getActiveSession(StudentPkl $spkl): ?StudentMessageSession
    {
        return StudentMessageSession::where('student_pkl_id', $spkl->id)
            ->open()
            ->with(['openedBy:id,name,role', 'closedBy:id,name,role'])
            ->latest('id')
            ->first();
    }

    /**
     * Ambil riwayat sesi percakapan (aktif maupun sudah ditutup) untuk 1 penugasan PKL siswa.
     */
    public function getSessionsForStudentPkl(StudentPkl $spkl, int $limit = 30): Collection
    {
        return StudentMessageSession::where('student_pkl_id', $spkl->id)
            ->with(['openedBy:id,name,role', 'closedBy:id,name,role'])
            ->withCount('messages')
            ->orderByRaw("CASE WHEN status = 'open' THEN 0 ELSE 1 END")
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->limit(max(1, $limit))
            ->get();
    }

    /**
     * Temukan sesi aktif yang ada, atau buka sesi baru secara otomatis bila belum ada sesi aktif.
     */
    public function findOrCreateOpenSession(
        StudentPkl $spkl,
        User $actor,
        ?string $category = null,
        ?string $subject = null
    ): StudentMessageSession {
        $existing = $this->getActiveSession($spkl);
        if ($existing) {
            return $existing;
        }

        $validCategory = ($category && array_key_exists($category, StudentMessage::TEMPLATES))
            ? $category
            : null;
        $cleanSubject = $subject !== null ? trim($subject) : null;
        if ($cleanSubject === '') {
            $cleanSubject = null;
        }

        return StudentMessageSession::create([
            'school_id' => $spkl->school_id,
            'student_pkl_id' => $spkl->id,
            'category' => $validCategory,
            'subject' => $cleanSubject ? Str::limit($cleanSubject, 140, '') : null,
            'status' => StudentMessageSession::STATUS_OPEN,
            'opened_by_id' => $actor->id,
            'last_message_at' => now(),
        ]);
    }

    /**
     * Tutup sesi percakapan yang telah terselesaikan (dapat dilakukan oleh Siswa, Guru Pembimbing, atau Admin Sekolah).
     */
    public function closeSession(StudentMessageSession $session, User $actor): StudentMessageSession
    {
        if ($session->isClosed()) {
            return $session->loadMissing(['closedBy:id,name,role', 'openedBy:id,name,role']);
        }

        $now = now();
        $session->forceFill([
            'status' => StudentMessageSession::STATUS_CLOSED,
            'closed_by_id' => $actor->id,
            'closed_by_role' => (string) $actor->role,
            'closed_at' => $now,
        ])->save();

        // Tandai pesan pada sesi ini sudah dibaca oleh pihak yang menutup sesi agar badge unread ikut bersih
        $spkl = $session->studentPkl;
        if ($spkl) {
            if ($actor->role === 'siswa') {
                $this->markReadByStudent($spkl);
                $this->markBellNotificationsReadForThread($actor, $spkl);
            } elseif ($actor->role === 'guru-pembimbing') {
                $this->markReadByTeacher($spkl);
                $this->markBellNotificationsReadForThread($actor, $spkl);
            } elseif ($actor->role === 'admin-sekolah') {
                $this->markReadByAdmin($spkl);
                $this->markBellNotificationsReadForThread($actor, $spkl);
            }
        }

        self::clearUnreadMemo();

        $session->load(['closedBy:id,name,role', 'openedBy:id,name,role', 'studentPkl.student.user:id,name', 'studentPkl.teacher.user:id,name']);

        try {
            broadcast(new StudentMessageSessionClosed($session))->toOthers();
        } catch (\Throwable $e) {
            Log::warning('[STUDENT MESSAGE] Broadcast tutup sesi #' . $session->id . ' gagal: ' . $e->getMessage(), [
                'session_id' => $session->id,
                'student_pkl_id' => $session->student_pkl_id,
            ]);
        }

        return $session;
    }

    /**
     * Kirim pesan baru pada percakapan StudentPkl (oleh siswa, guru pembimbing, atau admin sekolah).
     */
    public function sendMessage(
        StudentPkl $spkl,
        User $sender,
        string $body,
        ?string $templateKey = null,
        ?UploadedFile $attachment = null,
        ?string $subject = null,
        ?StudentMessageSession $session = null
    ): StudentMessage {
        $senderRole = (string) $sender->role;
        $validTemplateKey = ($senderRole === 'siswa' && $templateKey && array_key_exists($templateKey, StudentMessage::TEMPLATES))
            ? $templateKey
            : null;
        $cleanSubject = $subject !== null ? trim($subject) : null;
        if ($cleanSubject === '') {
            $cleanSubject = null;
        }

        if ($session !== null) {
            abort_unless(
                (int) $session->student_pkl_id === (int) $spkl->id,
                403,
                'Sesi percakapan tidak sesuai dengan penugasan PKL siswa.'
            );

            if ($session->isClosed()) {
                throw ValidationException::withMessages([
                    'body' => 'Sesi percakapan ini sudah ditutup. Silakan mulai sesi baru untuk mengirim pesan.',
                ]);
            }
        }

        $attachmentPath = null;
        $storedBytes = 0;
        $secureFiles = app(SecureFileService::class);

        if ($attachment) {
            if ($spkl->school_id) {
                $spkl->loadMissing('school');
                if ($spkl->school && !app(StorageQuotaService::class)->canUpload($spkl->school, (int) $attachment->getSize())) {
                    throw ValidationException::withMessages([
                        'attachment' => 'Kuota penyimpanan sekolah sudah penuh. Hapus berkas lama atau hubungi Admin Sekolah sebelum melampirkan foto.',
                    ]);
                }
            }

            [$attachmentPath, $storedBytes] = $this->storeCompressedAttachment($spkl, $attachment, $secureFiles);
        }

        $now = now();

        if ($session === null) {
            $session = $this->findOrCreateOpenSession($spkl, $sender, $validTemplateKey, $cleanSubject);
        }

        try {
            $message = StudentMessage::create([
                'school_id' => $spkl->school_id,
                'student_pkl_id' => $spkl->id,
                'session_id' => $session->id,
                'sender_id' => $sender->id,
                'sender_role' => $senderRole,
                'template_key' => $validTemplateKey,
                'body' => trim($body),
                'attachment_path' => $attachmentPath,
                'read_by_student_at' => $senderRole === 'siswa' ? $now : null,
                'read_by_teacher_at' => $senderRole === 'guru-pembimbing' ? $now : null,
                'read_by_admin_at' => $senderRole === 'admin-sekolah' ? $now : null,
            ]);

            $sessionUpdates = ['last_message_at' => $now];
            if (!$session->category && $validTemplateKey) {
                $sessionUpdates['category'] = $validTemplateKey;
            }
            if (!$session->subject && $cleanSubject) {
                $sessionUpdates['subject'] = Str::limit($cleanSubject, 140, '');
            }
            $session->forceFill($sessionUpdates)->save();
        } catch (\Throwable $e) {
            if ($attachmentPath) {
                $secureFiles->delete($attachmentPath);
            }
            throw $e;
        }

        if ($attachmentPath && $storedBytes > 0 && $spkl->school_id) {
            $spkl->loadMissing('school');
            if ($spkl->school) {
                app(StorageQuotaService::class)->recordUpload($spkl->school, $storedBytes);
            }
        }

        self::clearUnreadMemo();

        $message->load(['sender', 'session', 'studentPkl.student.user', 'studentPkl.teacher.user']);

        // Broadcast real-time via Laravel Reverb terlebih dahulu agar chat sub-detik tidak terhambat HTTP WebPush
        try {
            broadcast(new StudentMessageSent($message))->toOthers();
        } catch (\Throwable $e) {
            Log::warning('[STUDENT MESSAGE] Broadcast Reverb gagal untuk pesan #' . $message->id . ': ' . $e->getMessage(), [
                'student_message_id' => $message->id,
                'student_pkl_id' => $spkl->id,
            ]);
        }

        try {
            $this->notifyRecipients($message, $spkl, $sender);
        } catch (\Throwable $e) {
            Log::warning('[STUDENT MESSAGE] Gagal mengirim notifikasi pesan #' . $message->id . ': ' . $e->getMessage(), [
                'student_message_id' => $message->id,
                'student_pkl_id' => $spkl->id,
            ]);
        }

        return $message;
    }

    /**
     * Hapus pesan pada percakapan siswa (HANYA diizinkan untuk Admin Sekolah di sekolah yang sama).
     */
    public function deleteMessage(StudentMessage $message, User $actor): void
    {
        abort_unless(
            $actor->role === 'admin-sekolah' && (int) $actor->school_id === (int) $message->school_id,
            403,
            'Hanya Admin Sekolah yang berwenang menghapus pesan.'
        );

        $message->loadMissing('studentPkl.student:id,user_id');

        $messageId = (int) $message->id;
        $schoolId = (int) $message->school_id;
        $spklId = (int) $message->student_pkl_id;
        $teacherId = $message->studentPkl?->teacher_id ? (int) $message->studentPkl->teacher_id : null;
        $studentUserId = $message->studentPkl?->student?->user_id ? (int) $message->studentPkl->student->user_id : null;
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
                scope: 'student',
                messageId: $messageId,
                schoolId: $schoolId,
                studentPklId: $spklId,
                teacherId: $teacherId,
                studentUserId: $studentUserId,
            ))->toOthers();
        } catch (\Throwable $e) {
            Log::warning('[STUDENT MESSAGE] Broadcast hapus pesan #' . $messageId . ' gagal: ' . $e->getMessage());
        }
    }

    /**
     * Kompres lampiran gambar sebelum disimpan ke disk privat agar hemat kuota penyimpanan sekolah.
     *
     * @return array{0: string, 1: int}
     */
    protected function storeCompressedAttachment(
        StudentPkl $spkl,
        UploadedFile $attachment,
        SecureFileService $secureFiles
    ): array {
        $dir = 'schools/' . $spkl->school_id . '/messages/' . date('Y');

        try {
            $compressed = app(ImageCompressionService::class)->compressUploadedFile($attachment);
            if (!empty($compressed['data'])) {
                $ext = strtolower($compressed['extension'] ?: 'jpg');
                $path = $dir . '/' . Str::random(32) . '.' . $ext;
                $secureFiles->putContents($path, $compressed['data']);

                return [$path, (int) ($compressed['size'] ?? strlen($compressed['data']))];
            }
        } catch (\Throwable $e) {
            Log::warning('[STUDENT MESSAGE] Fallback simpan lampiran tanpa kompresi: ' . $e->getMessage());
        }

        $path = $secureFiles->storeUploadedFile($attachment, $dir);

        return [$path, $secureFiles->size($path)];
    }

    /**
     * Ambil pesan kronologis untuk 1 penugasan PKL siswa (opsional difilter per sesi percakapan).
     */
    public function getMessagesForStudentPkl(StudentPkl $spkl, int $limit = 100, ?StudentMessageSession $session = null): Collection
    {
        $query = StudentMessage::where('student_pkl_id', $spkl->id)
            ->with('sender:id,name,role');

        if ($session !== null) {
            $query->where('session_id', $session->id);
        }

        return $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(max(1, $limit))
            ->get()
            ->reverse()
            ->values();
    }

    public function markReadByStudent(StudentPkl $spkl): int
    {
        $updated = StudentMessage::where('student_pkl_id', $spkl->id)
            ->where('sender_role', '!=', 'siswa')
            ->whereNull('read_by_student_at')
            ->update(['read_by_student_at' => now()]);

        if ($updated > 0) {
            self::clearUnreadMemo();
        }

        return $updated;
    }

    public function markReadByTeacher(StudentPkl $spkl): int
    {
        $updated = StudentMessage::where('student_pkl_id', $spkl->id)
            ->where('sender_role', '!=', 'guru-pembimbing')
            ->whereNull('read_by_teacher_at')
            ->update(['read_by_teacher_at' => now()]);

        if ($updated > 0) {
            self::clearUnreadMemo();
        }

        return $updated;
    }

    public function markReadByAdmin(StudentPkl $spkl): int
    {
        $updated = StudentMessage::where('student_pkl_id', $spkl->id)
            ->where('sender_role', '!=', 'admin-sekolah')
            ->whereNull('read_by_admin_at')
            ->update(['read_by_admin_at' => now()]);

        if ($updated > 0) {
            self::clearUnreadMemo();
        }

        return $updated;
    }

    public function countUnreadForStudent(?StudentPkl $spkl): int
    {
        if (!$spkl) {
            return 0;
        }

        $key = 'student:' . $spkl->id;
        if (!array_key_exists($key, self::$unreadMemo)) {
            self::$unreadMemo[$key] = StudentMessage::where('student_pkl_id', $spkl->id)
                ->where('sender_role', '!=', 'siswa')
                ->whereNull('read_by_student_at')
                ->count();
        }

        return self::$unreadMemo[$key];
    }

    public function countUnreadForTeacher(?Teacher $teacher): int
    {
        if (!$teacher) {
            return 0;
        }

        $key = 'teacher:' . $teacher->id;
        if (!array_key_exists($key, self::$unreadMemo)) {
            $spklIds = $teacher->studentPkls()->pluck('id');
            self::$unreadMemo[$key] = $spklIds->isEmpty()
                ? 0
                : StudentMessage::whereIn('student_pkl_id', $spklIds)
                    ->where('sender_role', 'siswa')
                    ->whereNull('read_by_teacher_at')
                    ->count();
        }

        return self::$unreadMemo[$key];
    }

    public function countUnreadForAdmin(?int $schoolId, ?int $teacherId = null): int
    {
        if (!$schoolId) {
            return 0;
        }

        $key = 'admin:' . $schoolId . ':' . ($teacherId ?? 'all');
        if (!array_key_exists($key, self::$unreadMemo)) {
            $query = StudentMessage::where('school_id', $schoolId)
                ->where('sender_role', 'siswa')
                ->whereNull('read_by_admin_at');

            if ($teacherId) {
                $teacherSpklIds = StudentPkl::where('school_id', $schoolId)
                    ->where('teacher_id', $teacherId)
                    ->pluck('id');
                if ($teacherSpklIds->isEmpty()) {
                    return self::$unreadMemo[$key] = 0;
                }
                $query->whereIn('student_pkl_id', $teacherSpklIds);
            }

            self::$unreadMemo[$key] = $query->count();
        }

        return self::$unreadMemo[$key];
    }

    /**
     * Daftar thread percakapan untuk Guru Pembimbing beserta statistik ringkas (agregasi SQL & paginasi).
     *
     * @return array{threads: LengthAwarePaginator, stats: array<string, int>}
     */
    public function getInboxForTeacher(Teacher $teacher, array $filters = [], int $perPage = 20): array
    {
        $spklIds = StudentPkl::where('teacher_id', $teacher->id)->pluck('id');

        if ($spklIds->isEmpty()) {
            return $this->emptyInboxPayload($perPage);
        }

        return $this->buildSqlInboxPayload(
            baseScope: fn (Builder $q) => $q->whereIn('student_pkl_id', $spklIds),
            viewerRole: 'teacher',
            filters: $filters,
            perPage: $perPage
        );
    }

    /**
     * Daftar seluruh thread percakapan siswa di sekolah untuk Admin Sekolah beserta statistik (agregasi SQL & paginasi).
     *
     * @return array{threads: LengthAwarePaginator, stats: array<string, int>}
     */
    public function getInboxForSchool(int $schoolId, array $filters = [], int $perPage = 20): array
    {
        $teacherSpklIds = null;
        if (!empty($filters['teacher_id'])) {
            $teacherSpklIds = StudentPkl::where('school_id', $schoolId)
                ->where('teacher_id', (int) $filters['teacher_id'])
                ->pluck('id');

            if ($teacherSpklIds->isEmpty()) {
                return $this->emptyInboxPayload($perPage);
            }
        }

        return $this->buildSqlInboxPayload(
            baseScope: function (Builder $q) use ($schoolId, $teacherSpklIds): void {
                $q->where('school_id', $schoolId);
                if ($teacherSpklIds !== null) {
                    $q->whereIn('student_pkl_id', $teacherSpklIds);
                }
            },
            viewerRole: 'admin',
            filters: $filters,
            perPage: $perPage
        );
    }

    /**
     * Susun ringkasan thread percakapan berbasis agregasi SQL (tanpa memuat seluruh pesan sekolah ke RAM).
     *
     * @param  callable(Builder): void  $baseScope
     * @return array{threads: LengthAwarePaginator, stats: array<string, int>}
     */
    protected function buildSqlInboxPayload(
        callable $baseScope,
        string $viewerRole,
        array $filters,
        int $perPage
    ): array {
        $readColumn = $viewerRole === 'admin' ? 'read_by_admin_at' : 'read_by_teacher_at';

        // 1. Agregasi per-thread ringan di SQL (hanya ID terbaru, jumlah pesan, & unread count — tanpa narik body)
        $summaryQuery = StudentMessage::query()
            ->tap($baseScope)
            ->selectRaw("
                student_pkl_id,
                MAX(id) as latest_message_id,
                MAX(CASE WHEN sender_role = 'siswa' AND template_key IS NOT NULL THEN id ELSE NULL END) as latest_template_msg_id,
                COUNT(*) as total_messages,
                SUM(CASE WHEN sender_role = 'siswa' AND {$readColumn} IS NULL THEN 1 ELSE 0 END) as unread_count,
                MAX(created_at) as last_activity_at
            ")
            ->groupBy('student_pkl_id');

        $threadSummaries = $summaryQuery->get();

        if ($threadSummaries->isEmpty()) {
            return $this->emptyInboxPayload($perPage);
        }

        // Ambil sender_role pesan terakhir per thread saja (1 query kecil berdasarkan latest_message_id)
        $allLatestIds = $threadSummaries->pluck('latest_message_id')->filter()->values();
        $latestRoleMap = StudentMessage::whereIn('id', $allLatestIds)
            ->pluck('sender_role', 'student_pkl_id');

        // Ambil sesi terbaru per student_pkl_id (1 query agregasi ringan untuk status Aktif vs Selesai)
        $allSpklIds = $threadSummaries->pluck('student_pkl_id')->map(fn ($id) => (int) $id)->values();
        $latestSessionIds = StudentMessageSession::whereIn('student_pkl_id', $allSpklIds)
            ->selectRaw('student_pkl_id, MAX(id) as latest_session_id')
            ->groupBy('student_pkl_id')
            ->pluck('latest_session_id');

        $latestSessionMap = $latestSessionIds->isEmpty()
            ? collect()
            : StudentMessageSession::whereIn('id', $latestSessionIds)
                ->with('closedBy:id,name,role')
                ->get()
                ->keyBy('student_pkl_id');

        $isThreadClosed = static fn (int $spklId): bool => (bool) ($latestSessionMap->get($spklId)?->isClosed() ?? false);

        // Hitung statistik KPI ringkas dari agregasi di atas (konsisten dengan scope guru/sekolah)
        $closedThreadsCount = $threadSummaries->filter(fn ($row) => $isThreadClosed((int) $row->student_pkl_id))->count();
        $stats = [
            'total_threads' => $threadSummaries->count(),
            'unread_messages' => (int) $threadSummaries->sum('unread_count'),
            'waiting_reply' => $threadSummaries->filter(fn ($row) => ($latestRoleMap->get($row->student_pkl_id) ?? null) === 'siswa' && !$isThreadClosed((int) $row->student_pkl_id))->count(),
            'total_messages' => (int) $threadSummaries->sum('total_messages'),
            'active_sessions' => $threadSummaries->count() - $closedThreadsCount,
            'closed_sessions' => $closedThreadsCount,
        ];

        // 2. Terapkan filter di level SQL / ID sebelum menghydrate detail thread
        $candidateIds = $allSpklIds;

        if (!empty($filters['status'])) {
            if ($filters['status'] === 'unread') {
                $candidateIds = $threadSummaries
                    ->filter(fn ($r) => (int) $r->unread_count > 0)
                    ->pluck('student_pkl_id')
                    ->map(fn ($id) => (int) $id)
                    ->values();
            } elseif ($filters['status'] === 'waiting') {
                $candidateIds = $threadSummaries
                    ->filter(fn ($r) => ($latestRoleMap->get($r->student_pkl_id) ?? null) === 'siswa' && !$isThreadClosed((int) $r->student_pkl_id))
                    ->pluck('student_pkl_id')
                    ->map(fn ($id) => (int) $id)
                    ->values();
            } elseif (in_array($filters['status'], ['active', 'open'], true)) {
                $candidateIds = $threadSummaries
                    ->filter(fn ($r) => !$isThreadClosed((int) $r->student_pkl_id))
                    ->pluck('student_pkl_id')
                    ->map(fn ($id) => (int) $id)
                    ->values();
            } elseif ($filters['status'] === 'closed') {
                $candidateIds = $threadSummaries
                    ->filter(fn ($r) => $isThreadClosed((int) $r->student_pkl_id))
                    ->pluck('student_pkl_id')
                    ->map(fn ($id) => (int) $id)
                    ->values();
            }
        }

        if (!empty($filters['template']) && $candidateIds->isNotEmpty()) {
            $tpl = (string) $filters['template'];
            $candidateIds = StudentMessage::whereIn('student_pkl_id', $candidateIds)
                ->where('template_key', $tpl)
                ->distinct()
                ->pluck('student_pkl_id')
                ->map(fn ($id) => (int) $id)
                ->values();
        }

        if (!empty($filters['search']) && $candidateIds->isNotEmpty()) {
            $needle = trim((string) $filters['search']);
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $needle) . '%';

            $matchedBySpkl = StudentPkl::whereIn('id', $candidateIds)
                ->where(function (Builder $q) use ($like) {
                    $q->whereHas('student', function (Builder $sq) use ($like) {
                        $sq->where('nis', 'like', $like)
                            ->orWhereHas('user', fn (Builder $uq) => $uq->where('name', 'like', $like))
                            ->orWhereHas('class', fn (Builder $cq) => $cq->where('name', 'like', $like));
                    })
                    ->orWhereHas('company', fn (Builder $cq) => $cq->where('name', 'like', $like))
                    ->orWhereHas('teacher.user', fn (Builder $tq) => $tq->where('name', 'like', $like));
                })
                ->pluck('id');

            $matchedByBody = StudentMessage::whereIn('student_pkl_id', $candidateIds)
                ->where('body', 'like', $like)
                ->distinct()
                ->pluck('student_pkl_id');

            $matchedBySubject = StudentMessageSession::whereIn('student_pkl_id', $candidateIds)
                ->where('subject', 'like', $like)
                ->distinct()
                ->pluck('student_pkl_id');

            $candidateIds = $matchedBySpkl
                ->merge($matchedByBody)
                ->merge($matchedBySubject)
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();
        }

        // 3. Urutkan kandidat (belum dibaca lebih dulu, lalu aktivitas terbaru) dan paginasi
        $allowedSet = array_flip($candidateIds->all());
        $sortedSummaries = $threadSummaries
            ->filter(fn ($row) => isset($allowedSet[(int) $row->student_pkl_id]))
            ->sortByDesc(fn ($row) => [
                ((int) $row->unread_count) > 0 ? 1 : 0,
                strtotime((string) $row->last_activity_at) ?: 0,
                (int) $row->latest_message_id,
            ])
            ->values();

        $totalFiltered = $sortedSummaries->count();
        $page = max(1, (int) request()->query('page', 1));
        $pageSummaries = $sortedSummaries->slice(($page - 1) * $perPage, $perPage)->values();

        if ($pageSummaries->isEmpty()) {
            return [
                'threads' => new ConcretePaginator(
                    collect(),
                    $totalFiltered,
                    $perPage,
                    $page,
                    ['path' => request()->url(), 'query' => request()->query()]
                ),
                'stats' => $stats,
            ];
        }

        // 4. Hydrate hanya 1 halaman thread (maks $perPage baris) -> hemat memori & bebas N+1
        $pageSpklIds = $pageSummaries->pluck('student_pkl_id')->values();
        $pageLatestMsgIds = $pageSummaries->pluck('latest_message_id')->filter()->values();
        $pageTemplateMsgIds = $pageSummaries->pluck('latest_template_msg_id')->filter()->values();

        $spklMap = StudentPkl::whereIn('id', $pageSpklIds)
            ->with(['student.user:id,name', 'student.class:id,name', 'company:id,name', 'teacher.user:id,name'])
            ->get()
            ->keyBy('id');

        $messageIdsToLoad = $pageLatestMsgIds->merge($pageTemplateMsgIds)->unique()->values();
        $messageMap = StudentMessage::whereIn('id', $messageIdsToLoad)
            ->with('sender:id,name,role')
            ->get()
            ->keyBy('id');

        $items = $pageSummaries->map(function ($row) use ($spklMap, $messageMap, $latestSessionMap) {
            $spkl = $spklMap->get($row->student_pkl_id);
            $latest = $messageMap->get($row->latest_message_id);
            if (!$spkl || !$latest) {
                return null;
            }

            $templateMsg = $row->latest_template_msg_id ? $messageMap->get($row->latest_template_msg_id) : null;
            $latestSession = $latestSessionMap->get($row->student_pkl_id);
            $isClosed = (bool) ($latestSession?->isClosed() ?? false);

            return (object) [
                'student_pkl_id' => (int) $row->student_pkl_id,
                'spkl' => $spkl,
                'latest_message' => $latest,
                'latest_session' => $latestSession,
                'has_open_session' => !$isClosed,
                'latest_template_key' => $latestSession?->category ?? $templateMsg?->template_key,
                'latest_template_meta' => $latestSession?->category_meta ?? $templateMsg?->template_meta,
                'unread_count' => (int) $row->unread_count,
                'total_messages' => (int) $row->total_messages,
                'is_waiting_reply' => $latest->sender_role === 'siswa' && !$isClosed,
                'last_activity_at' => $latest->created_at,
            ];
        })->filter()->values();

        $paginator = new ConcretePaginator(
            $items,
            $totalFiltered,
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );

        return [
            'threads' => $paginator,
            'stats' => $stats,
        ];
    }

    /**
     * @return array{threads: LengthAwarePaginator, stats: array<string, int>}
     */
    protected function emptyInboxPayload(int $perPage): array
    {
        return [
            'threads' => new ConcretePaginator(
                collect(),
                0,
                $perPage,
                1,
                ['path' => request()->url(), 'query' => request()->query()]
            ),
            'stats' => [
                'total_threads' => 0,
                'unread_messages' => 0,
                'waiting_reply' => 0,
                'total_messages' => 0,
                'active_sessions' => 0,
                'closed_sessions' => 0,
            ],
        ];
    }

    /**
     * Tandai notifikasi in-app (lonceng) terkait percakapan StudentPkl ini sebagai dibaca untuk user terkait.
     */
    public function markBellNotificationsReadForThread(?User $user, StudentPkl $spkl): void
    {
        if (!$user) {
            return;
        }

        $targetSpklId = (int) $spkl->id;
        $matchingIds = $user->unreadNotifications()
            ->select(['id', 'data'])
            ->get()
            ->filter(fn ($n) => ($n->data['type'] ?? null) === 'student_message'
                && (int) ($n->data['student_pkl_id'] ?? 0) === $targetSpklId)
            ->pluck('id')
            ->all();

        if ($matchingIds !== []) {
            DB::table('notifications')
                ->whereIn('id', $matchingIds)
                ->whereNull('read_at')
                ->update(['read_at' => now()]);
        }
    }

    /**
     * Kirim notifikasi in-app & WebPush real-time ke pihak yang relevan (DU/DI tidak pernah dikirimi).
     * Setiap penerima dibungkus try/catch terpisah agar kegagalan push 1 perangkat tidak menghambat penerima lain.
     */
    protected function notifyRecipients(StudentMessage $message, StudentPkl $spkl, User $sender): void
    {
        $notification = new StudentMessageReceivedNotification($message);

        $sendSafe = static function (?User $recipient) use ($notification, $sender, $message): void {
            if (!$recipient || (int) $recipient->id === (int) $sender->id) {
                return;
            }
            try {
                $recipient->notify($notification);
            } catch (\Throwable $e) {
                Log::warning("[STUDENT MESSAGE] Gagal mengirim notifikasi ke User #{$recipient->id} untuk pesan #{$message->id}: " . $e->getMessage());
            }
        };

        if ($sender->role === 'siswa') {
            $sendSafe($spkl->teacher?->user);

            $admins = User::where('school_id', $spkl->school_id)
                ->where('role', 'admin-sekolah')
                ->where('is_active', true)
                ->get();

            foreach ($admins as $admin) {
                $sendSafe($admin);
            }

            return;
        }

        // Balasan dari Guru Pembimbing atau Admin Sekolah -> beri tahu siswa
        $sendSafe($spkl->student?->user);

        // Bila Admin Sekolah ikut membalas, beri tahu Guru Pembimbing terkait agar tetap sinkron
        if ($sender->role === 'admin-sekolah') {
            $sendSafe($spkl->teacher?->user);
        }
    }
}
