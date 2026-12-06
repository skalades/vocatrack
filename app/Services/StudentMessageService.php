<?php

namespace App\Services;

use App\Models\StudentMessage;
use App\Models\StudentPkl;
use App\Models\Teacher;
use App\Models\User;
use App\Notifications\StudentMessageReceivedNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;

class StudentMessageService
{
    /**
     * Kirim pesan baru pada percakapan StudentPkl (oleh siswa, guru pembimbing, atau admin sekolah).
     */
    public function sendMessage(
        StudentPkl $spkl,
        User $sender,
        string $body,
        ?string $templateKey = null,
        ?UploadedFile $attachment = null
    ): StudentMessage {
        $attachmentPath = null;
        if ($attachment) {
            $attachmentPath = app(SecureFileService::class)->storeUploadedFile(
                $attachment,
                'schools/' . $spkl->school_id . '/messages/' . date('Y')
            );
        }

        $now = now();
        $senderRole = (string) $sender->role;

        $message = StudentMessage::create([
            'school_id' => $spkl->school_id,
            'student_pkl_id' => $spkl->id,
            'sender_id' => $sender->id,
            'sender_role' => $senderRole,
            'template_key' => ($senderRole === 'siswa' && $templateKey && array_key_exists($templateKey, StudentMessage::TEMPLATES))
                ? $templateKey
                : null,
            'body' => trim($body),
            'attachment_path' => $attachmentPath,
            'read_by_student_at' => $senderRole === 'siswa' ? $now : null,
            'read_by_teacher_at' => $senderRole === 'guru-pembimbing' ? $now : null,
            'read_by_admin_at' => $senderRole === 'admin-sekolah' ? $now : null,
        ]);

        $message->load(['sender', 'studentPkl.student.user', 'studentPkl.teacher.user']);

        $this->notifyRecipients($message, $spkl, $sender);

        return $message;
    }

    /**
     * Ambil seluruh pesan kronologis untuk 1 penugasan PKL siswa.
     */
    public function getMessagesForStudentPkl(StudentPkl $spkl): Collection
    {
        return StudentMessage::where('student_pkl_id', $spkl->id)
            ->with('sender:id,name,role')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    public function markReadByStudent(StudentPkl $spkl): int
    {
        return StudentMessage::where('student_pkl_id', $spkl->id)
            ->where('sender_role', '!=', 'siswa')
            ->whereNull('read_by_student_at')
            ->update(['read_by_student_at' => now()]);
    }

    public function markReadByTeacher(StudentPkl $spkl): int
    {
        return StudentMessage::where('student_pkl_id', $spkl->id)
            ->where('sender_role', '!=', 'guru-pembimbing')
            ->whereNull('read_by_teacher_at')
            ->update(['read_by_teacher_at' => now()]);
    }

    public function markReadByAdmin(StudentPkl $spkl): int
    {
        return StudentMessage::where('student_pkl_id', $spkl->id)
            ->where('sender_role', '!=', 'admin-sekolah')
            ->whereNull('read_by_admin_at')
            ->update(['read_by_admin_at' => now()]);
    }

    public function countUnreadForStudent(?StudentPkl $spkl): int
    {
        if (!$spkl) {
            return 0;
        }

        return StudentMessage::where('student_pkl_id', $spkl->id)
            ->where('sender_role', '!=', 'siswa')
            ->whereNull('read_by_student_at')
            ->count();
    }

    public function countUnreadForTeacher(?Teacher $teacher): int
    {
        if (!$teacher) {
            return 0;
        }

        $spklIds = $teacher->studentPkls()->pluck('id');
        if ($spklIds->isEmpty()) {
            return 0;
        }

        return StudentMessage::whereIn('student_pkl_id', $spklIds)
            ->where('sender_role', 'siswa')
            ->whereNull('read_by_teacher_at')
            ->count();
    }

    public function countUnreadForAdmin(?int $schoolId): int
    {
        if (!$schoolId) {
            return 0;
        }

        return StudentMessage::where('school_id', $schoolId)
            ->where('sender_role', 'siswa')
            ->whereNull('read_by_admin_at')
            ->count();
    }

    /**
     * Daftar thread percakapan untuk Guru Pembimbing beserta statistik ringkas.
     *
     * @return array{threads: Collection, stats: array<string, int>}
     */
    public function getInboxForTeacher(Teacher $teacher, array $filters = []): array
    {
        $spklIds = StudentPkl::where('teacher_id', $teacher->id)->pluck('id');

        if ($spklIds->isEmpty()) {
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

        $allMessages = StudentMessage::whereIn('student_pkl_id', $spklIds)
            ->with('sender:id,name,role')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return $this->buildInboxPayload($allMessages, 'teacher', $filters);
    }

    /**
     * Daftar seluruh thread percakapan siswa di sekolah untuk Admin Sekolah beserta statistik.
     *
     * @return array{threads: Collection, stats: array<string, int>}
     */
    public function getInboxForSchool(int $schoolId, array $filters = []): array
    {
        $query = StudentMessage::where('school_id', $schoolId)
            ->with('sender:id,name,role')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (!empty($filters['teacher_id'])) {
            $teacherSpklIds = StudentPkl::where('school_id', $schoolId)
                ->where('teacher_id', (int) $filters['teacher_id'])
                ->pluck('id');
            $query->whereIn('student_pkl_id', $teacherSpklIds);
        }

        $allMessages = $query->get();

        return $this->buildInboxPayload($allMessages, 'admin', $filters);
    }

    /**
     * Susun ringkasan per thread (student_pkl_id), statistik, dan filter pencarian.
     */
    protected function buildInboxPayload(Collection $allMessages, string $viewerRole, array $filters): array
    {
        $grouped = $allMessages->groupBy('student_pkl_id');
        $readColumn = $viewerRole === 'admin' ? 'read_by_admin_at' : 'read_by_teacher_at';

        $spklMap = StudentPkl::whereIn('id', $grouped->keys())
            ->with(['student.user', 'student.class', 'company', 'teacher.user'])
            ->get()
            ->keyBy('id');

        $rawThreads = collect();
        $totalUnread = 0;
        $waitingReply = 0;

        foreach ($grouped as $spklId => $msgs) {
            $spkl = $spklMap->get($spklId);
            if (!$spkl) {
                continue;
            }

            /** @var StudentMessage $latest */
            $latest = $msgs->first();
            $latestStudentMsg = $msgs->firstWhere('sender_role', 'siswa');
            $unreadCount = $msgs->filter(fn (StudentMessage $m) => $m->sender_role === 'siswa' && $m->{$readColumn} === null)->count();
            $isWaitingReply = $latest && $latest->sender_role === 'siswa';

            $totalUnread += $unreadCount;
            if ($isWaitingReply) {
                $waitingReply++;
            }

            $rawThreads->push((object) [
                'student_pkl_id' => (int) $spklId,
                'spkl' => $spkl,
                'latest_message' => $latest,
                'latest_template_key' => $latestStudentMsg?->template_key,
                'latest_template_meta' => $latestStudentMsg?->template_meta,
                'template_keys' => $msgs->pluck('template_key')->filter()->unique()->values()->all(),
                'unread_count' => $unreadCount,
                'total_messages' => $msgs->count(),
                'is_waiting_reply' => $isWaitingReply,
                'last_activity_at' => $latest->created_at,
                'searchable_text' => strtolower(implode(' ', array_filter([
                    $spkl->student?->user?->name,
                    $spkl->student?->nis,
                    $spkl->student?->class?->name,
                    $spkl->company?->name,
                    $spkl->teacher?->user?->name,
                    $msgs->pluck('body')->implode(' '),
                ]))),
            ]);
        }

        $stats = [
            'total_threads' => $rawThreads->count(),
            'unread_messages' => $totalUnread,
            'waiting_reply' => $waitingReply,
            'total_messages' => $allMessages->count(),
        ];

        $filtered = $rawThreads;

        if (!empty($filters['template'])) {
            $tpl = (string) $filters['template'];
            $filtered = $filtered->filter(fn ($t) => in_array($tpl, $t->template_keys, true));
        }

        if (!empty($filters['status'])) {
            if ($filters['status'] === 'unread') {
                $filtered = $filtered->filter(fn ($t) => $t->unread_count > 0);
            } elseif ($filters['status'] === 'waiting') {
                $filtered = $filtered->filter(fn ($t) => $t->is_waiting_reply);
            }
        }

        if (!empty($filters['search'])) {
            $needle = strtolower(trim((string) $filters['search']));
            $filtered = $filtered->filter(fn ($t) => str_contains($t->searchable_text, $needle));
        }

        $sorted = $filtered->sortByDesc(fn ($t) => [
            $t->unread_count > 0 ? 1 : 0,
            $t->last_activity_at?->timestamp ?? 0,
        ])->values();

        return [
            'threads' => $sorted,
            'stats' => $stats,
        ];
    }

    /**
     * Kirim notifikasi in-app & WebPush ke pihak yang relevan (DU/DI tidak pernah dikirimi).
     */
    protected function notifyRecipients(StudentMessage $message, StudentPkl $spkl, User $sender): void
    {
        $notification = new StudentMessageReceivedNotification($message);

        if ($sender->role === 'siswa') {
            $teacherUser = $spkl->teacher?->user;
            if ($teacherUser && $teacherUser->id !== $sender->id) {
                $teacherUser->notify($notification);
            }

            $admins = User::where('school_id', $spkl->school_id)
                ->where('role', 'admin-sekolah')
                ->where('is_active', true)
                ->get();

            foreach ($admins as $admin) {
                if ($admin->id !== $sender->id) {
                    $admin->notify($notification);
                }
            }

            return;
        }

        // Balasan dari Guru Pembimbing atau Admin Sekolah -> beri tahu siswa
        $studentUser = $spkl->student?->user;
        if ($studentUser && $studentUser->id !== $sender->id) {
            $studentUser->notify($notification);
        }

        // Bila Admin Sekolah ikut membalas, beri tahu Guru Pembimbing terkait agar tetap sinkron
        if ($sender->role === 'admin-sekolah') {
            $teacherUser = $spkl->teacher?->user;
            if ($teacherUser && $teacherUser->id !== $sender->id) {
                $teacherUser->notify($notification);
            }
        }
    }
}
