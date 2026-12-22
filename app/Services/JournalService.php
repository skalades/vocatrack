<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Journal;
use App\Models\JournalApproval;
use App\Models\StudentPkl;
use App\Models\User;
use App\Notifications\JournalStatusUpdatedNotification;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class JournalService
{
    public function approve(Journal $journal, User $approver, ?string $notes = null): Journal
    {
        return DB::transaction(function () use ($journal, $approver, $notes) {
            // Pessimistic lock row to prevent race conditions & double approval
            $lockedJournal = Journal::where('id', $journal->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($approver->hasRole('pembimbing-dudi')) {
                if ($lockedJournal->status !== 'submitted') {
                    throw ValidationException::withMessages([
                        'status' => 'Status jurnal saat ini tidak valid untuk review DU/DI (mungkin sudah disetujui atau sedang direvisi).',
                    ]);
                }
                $nextStatus = 'review_guru';
                $roleLevel = 'pembimbing-dudi';
            } elseif ($approver->hasRole('guru-pembimbing')) {
                $requiresIndustry = $lockedJournal->studentPkl?->company?->requires_industry_approval ?? true;
                $allowedStatuses = $requiresIndustry ? ['review_guru'] : ['submitted', 'review_guru'];

                if (! in_array($lockedJournal->status, $allowedStatuses)) {
                    throw ValidationException::withMessages([
                        'status' => $requiresIndustry
                            ? 'Jurnal harus disetujui Pembimbing DU/DI terlebih dahulu sebelum dapat disetujui Guru.'
                            : 'Status jurnal saat ini tidak valid untuk disetujui Guru (status saat ini: '.$lockedJournal->status.').',
                    ]);
                }
                $nextStatus = 'approved';
                $roleLevel = 'guru-pembimbing';
            } else {
                throw ValidationException::withMessages(['role' => 'Pengguna tidak memiliki wewenang approval.']);
            }

            $lockedJournal->update(['status' => $nextStatus]);

            JournalApproval::create([
                'journal_id' => $lockedJournal->id,
                'approver_id' => $approver->id,
                'role_level' => $roleLevel,
                'status' => 'approved',
                'notes' => $notes,
                'created_at' => now(),
            ]);

            // Notify student
            $studentUser = $lockedJournal->studentPkl?->student?->user;
            if ($studentUser) {
                $studentUser->notify(new JournalStatusUpdatedNotification($lockedJournal, $nextStatus, $notes));
            }

            return $lockedJournal;
        });
    }

    public function requestRevision(Journal $journal, User $reviewer, string $notes): Journal
    {
        if (! $reviewer->hasRole(['pembimbing-dudi', 'guru-pembimbing'])) {
            throw ValidationException::withMessages(['role' => 'Pengguna tidak memiliki wewenang meminta revisi jurnal.']);
        }

        $roleLevel = $reviewer->hasRole('pembimbing-dudi') ? 'pembimbing-dudi' : 'guru-pembimbing';

        return DB::transaction(function () use ($journal, $reviewer, $roleLevel, $notes) {
            // Pessimistic lock row to avoid concurrent status mutation
            $lockedJournal = Journal::where('id', $journal->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($lockedJournal->status, ['submitted', 'review_guru'])) {
                throw ValidationException::withMessages([
                    'status' => 'Jurnal dengan status ini tidak dapat diminta revisi (status saat ini: '.$lockedJournal->status.').',
                ]);
            }

            $lockedJournal->update(['status' => 'revision']);

            JournalApproval::create([
                'journal_id' => $lockedJournal->id,
                'approver_id' => $reviewer->id,
                'role_level' => $roleLevel,
                'status' => 'revision',
                'notes' => $notes,
                'created_at' => now(),
            ]);

            // Notify student
            $studentUser = $lockedJournal->studentPkl?->student?->user;
            if ($studentUser) {
                $studentUser->notify(new JournalStatusUpdatedNotification($lockedJournal, 'revision', $notes));
            }

            return $lockedJournal;
        });
    }

    /**
     * Bulk process journals (bulk approve or bulk revision) with pessimistic locking and validation.
     */
    public function bulkProcess(array $journalIds, string $action, ?string $notes, User $user): array
    {
        if (! in_array($action, ['approve', 'revision'])) {
            throw ValidationException::withMessages(['action' => 'Aksi bulk tidak valid.']);
        }

        if ($action === 'revision' && empty($notes)) {
            throw ValidationException::withMessages(['notes' => 'Catatan revisi wajib diisi untuk revisi massal.']);
        }

        $isDudi = $user->hasRole('pembimbing-dudi');
        $isGuru = $user->hasRole('guru-pembimbing');

        if (! $isDudi && ! $isGuru) {
            throw ValidationException::withMessages(['role' => 'Pengguna tidak memiliki wewenang approval jurnal.']);
        }

        $processed = 0;
        $skipped = 0;

        DB::transaction(function () use ($journalIds, $action, $notes, $user, $isDudi, &$processed, &$skipped) {
            $journals = Journal::whereIn('id', $journalIds)
                ->with(['studentPkl.company', 'studentPkl.student.user'])
                ->lockForUpdate()
                ->get();

            foreach ($journals as $journal) {
                // Verify ownership / tenant assignment
                if ($isDudi) {
                    $supervisor = $user->supervisor;
                    if (! $supervisor || $journal->studentPkl->company_id !== $supervisor->company_id) {
                        $skipped++;

                        continue;
                    }
                    if ($journal->status !== 'submitted') {
                        $skipped++;

                        continue;
                    }
                    $nextStatus = ($action === 'approve') ? 'review_guru' : 'revision';
                    $roleLevel = 'pembimbing-dudi';
                } else { // Guru
                    $teacher = $user->teacher;
                    if (! $teacher || $journal->studentPkl->teacher_id !== $teacher->id) {
                        $skipped++;

                        continue;
                    }
                    $requiresIndustry = $journal->studentPkl?->company?->requires_industry_approval ?? true;
                    $allowedStatuses = $requiresIndustry ? ['review_guru'] : ['submitted', 'review_guru'];

                    if (! in_array($journal->status, $allowedStatuses)) {
                        $skipped++;

                        continue;
                    }
                    $nextStatus = ($action === 'approve') ? 'approved' : 'revision';
                    $roleLevel = 'guru-pembimbing';
                }

                $journal->update(['status' => $nextStatus]);

                JournalApproval::create([
                    'journal_id' => $journal->id,
                    'approver_id' => $user->id,
                    'role_level' => $roleLevel,
                    'status' => $action === 'approve' ? 'approved' : 'revision',
                    'notes' => $notes,
                    'created_at' => now(),
                ]);

                // Notify student
                $studentUser = $journal->studentPkl?->student?->user;
                if ($studentUser) {
                    $studentUser->notify(new JournalStatusUpdatedNotification($journal, $nextStatus, $notes));
                }

                $processed++;
            }
        });

        return [
            'processed' => $processed,
            'skipped' => $skipped,
        ];
    }

    /**
     * Override approval jurnal oleh Kepala Jurusan (Kajur) untuk siswa di jurusannya.
     * Memungkinkan persetujuan langsung ketika Pembimbing DU/DI atau Guru Pembimbing berhalangan.
     */
    public function overrideApproveByKajur(Journal $journal, User $kajur, string $reason): Journal
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages([
                'reason' => 'Alasan override minimal 5 karakter.',
            ]);
        }

        if (! $kajur->isKajur()) {
            throw ValidationException::withMessages([
                'role' => 'Hanya Kepala Jurusan yang dapat melakukan override persetujuan jurnal.',
            ]);
        }

        return DB::transaction(function () use ($journal, $kajur, $reason) {
            $lockedJournal = Journal::where('id', $journal->id)
                ->with(['studentPkl.student.schoolClass', 'studentPkl.student.user'])
                ->lockForUpdate()
                ->firstOrFail();

            $studentMajorId = (int) ($lockedJournal->studentPkl?->student?->schoolClass?->major_id ?? 0);
            if ((int) $lockedJournal->school_id !== (int) $kajur->school_id || ! $kajur->teacher?->isMajorHead($studentMajorId)) {
                throw ValidationException::withMessages([
                    'role' => 'Akses ditolak: jurnal bukan milik siswa dari jurusan yang Anda kepalai.',
                ]);
            }

            if ($lockedJournal->status === 'approved') {
                throw ValidationException::withMessages([
                    'status' => 'Jurnal ini sudah berstatus disetujui final.',
                ]);
            }

            if ($lockedJournal->status === 'draft') {
                throw ValidationException::withMessages([
                    'status' => 'Jurnal masih berstatus draft dan belum dikirimkan oleh siswa.',
                ]);
            }

            $formattedNote = '[Override Kajur] '.$reason;
            $this->applyKajurOverrideApproval($lockedJournal, $kajur, $reason, $formattedNote, false);

            return $lockedJournal;
        });
    }

    /**
     * Bulk override approval jurnal oleh Kepala Jurusan (Kajur) untuk siswa di jurusannya.
     */
    public function bulkOverrideApproveByKajur(array $journalIds, User $kajur, string $reason): array
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages([
                'reason' => 'Alasan override minimal 5 karakter.',
            ]);
        }

        if (! $kajur->isKajur()) {
            throw ValidationException::withMessages([
                'role' => 'Hanya Kepala Jurusan yang dapat melakukan override persetujuan jurnal.',
            ]);
        }

        $processed = 0;
        $skipped = 0;
        $formattedNote = '[Override Kajur] '.$reason;

        DB::transaction(function () use ($journalIds, $kajur, $reason, $formattedNote, &$processed, &$skipped) {
            $journals = Journal::whereIn('id', $journalIds)
                ->with(['studentPkl.student.schoolClass', 'studentPkl.student.user'])
                ->lockForUpdate()
                ->get();

            foreach ($journals as $journal) {
                $studentMajorId = (int) ($journal->studentPkl?->student?->schoolClass?->major_id ?? 0);
                if (
                    (int) $journal->school_id !== (int) $kajur->school_id
                    || ! $kajur->teacher?->isMajorHead($studentMajorId)
                    || ! in_array($journal->status, ['submitted', 'review_guru', 'revision'], true)
                ) {
                    $skipped++;

                    continue;
                }

                $this->applyKajurOverrideApproval($journal, $kajur, $reason, $formattedNote, true);
                $processed++;
            }
        });

        return [
            'processed' => $processed,
            'skipped' => $skipped,
        ];
    }

    /**
     * Terapkan perubahan status approved, catat riwayat approval, audit log, dan kirim notifikasi siswa.
     */
    protected function applyKajurOverrideApproval(
        Journal $journal,
        User $kajur,
        string $reason,
        string $formattedNote,
        bool $isBulk
    ): void {
        $previousStatus = $journal->status;
        $journal->update(['status' => 'approved']);

        JournalApproval::create([
            'journal_id' => $journal->id,
            'approver_id' => $kajur->id,
            'role_level' => 'kajur',
            'status' => 'approved',
            'notes' => $formattedNote,
            'created_at' => now(),
        ]);

        $modeLabel = $isBulk ? 'bulk override approve' : 'override approve';
        AuditLogService::log(
            'kajur_override_approve_journal',
            'journals',
            "Kajur {$kajur->name} melakukan {$modeLabel} jurnal #{$journal->id} ({$journal->studentPkl?->student?->user?->name}) dari status {$previousStatus} ke approved.",
            $kajur->school,
            $kajur,
            ['journal_id' => $journal->id, 'status' => $previousStatus],
            ['journal_id' => $journal->id, 'status' => 'approved', 'reason' => $reason]
        );

        $studentUser = $journal->studentPkl?->student?->user;
        if ($studentUser) {
            $studentUser->notify(new JournalStatusUpdatedNotification($journal, 'approved', $formattedNote));
        }
    }

    /**
     * Masa tenggang (jam) setelah jam pulang shift lintas hari agar siswa yang baru check-out subuh
     * masih dapat mengisi jurnal untuk tanggal mulai shift malam tersebut.
     */
    public const CROSS_DAY_JOURNAL_GRACE_HOURS = 12;

    /**
     * Resolusi konteks tanggal jurnal aktif siswa (mendukung shift malam lintas hari,
     * baik saat shift masih berlangsung lewat tengah malam maupun masa tenggang setelah check-out subuh).
     *
     * @return array{
     *     target_date: string,
     *     is_cross_day_session: bool,
     *     is_post_checkout_grace: bool,
     *     attendance: ?Attendance,
     *     shift_name: ?string,
     *     shift_hours_label: ?string
     * }
     */
    public function resolveActiveJournalContext(
        StudentPkl $spkl,
        ?AttendanceService $attendanceService = null,
        ?Carbon $now = null
    ): array {
        $now = ($now ?? Carbon::now())->copy();
        $todayStr = $now->toDateString();

        $todayAttendance = Attendance::where('student_pkl_id', $spkl->id)
            ->forDate($todayStr)
            ->first();

        if ($todayAttendance) {
            return [
                'target_date' => $todayStr,
                'is_cross_day_session' => false,
                'is_post_checkout_grace' => false,
                'attendance' => $todayAttendance,
                'shift_name' => $todayAttendance->effective_shift_label,
                'shift_hours_label' => $this->formatAttendanceShiftHoursLabel($todayAttendance),
            ];
        }

        $attendanceService ??= app(AttendanceService::class);
        $scheduleService = app(StudentScheduleService::class);

        $yesterday = $now->copy()->subDay()->startOfDay();
        $yesterdayStr = $yesterday->toDateString();
        $yesterdayAtt = Attendance::where('student_pkl_id', $spkl->id)
            ->forDate($yesterdayStr)
            ->first();

        if ($yesterdayAtt && $yesterdayAtt->isPresentForJournal()) {
            $yesterdayWorkHours = $yesterdayAtt->hasShiftSnapshot()
                ? $yesterdayAtt->shift_work_hours_snapshot
                : $scheduleService->resolveDaySchedule($spkl, $yesterday)['work_hours'];

            $isYesterdayCrossDay = $scheduleService->isCrossDayWorkHours($yesterdayWorkHours);

            if ($isYesterdayCrossDay) {
                $yesterdayWindow = $scheduleService->computeShiftWindow($yesterday, $yesterdayWorkHours);
                $hoursLabel = str_replace(':', '.', substr((string) ($yesterdayWorkHours['checkin_late'] ?? $yesterdayWorkHours['checkin_start'] ?? ''), 0, 5))
                    .'–'
                    .str_replace(':', '.', substr((string) ($yesterdayWorkHours['checkout_start'] ?? ''), 0, 5));

                // Kasus 1: Shift malam kemarin masih aktif (belum check-out)
                $activeDisplay = $attendanceService->findActiveAttendanceForDisplay($spkl, $now);
                if ($activeDisplay && (int) $activeDisplay->id === (int) $yesterdayAtt->id) {
                    return [
                        'target_date' => $yesterdayStr,
                        'is_cross_day_session' => true,
                        'is_post_checkout_grace' => false,
                        'attendance' => $yesterdayAtt,
                        'shift_name' => $yesterdayAtt->effective_shift_label ?? 'Shift Malam',
                        'shift_hours_label' => $hoursLabel,
                    ];
                }

                // Kasus 2: Sudah check-out subuh tadi, jurnal shift malam kemarin belum terkirim (kosong/draft),
                // dan masih dalam masa tenggang (12 jam setelah checkout_start shift kemarin)
                $graceDeadline = $yesterdayWindow['checkout_start']->copy()->addHours(self::CROSS_DAY_JOURNAL_GRACE_HOURS);
                if ($now->lessThanOrEqualTo($graceDeadline)) {
                    $hasSubmittedYesterdayJournal = Journal::where('student_pkl_id', $spkl->id)
                        ->forDate($yesterdayStr)
                        ->where('status', '!=', 'draft')
                        ->exists();

                    if (! $hasSubmittedYesterdayJournal) {
                        return [
                            'target_date' => $yesterdayStr,
                            'is_cross_day_session' => true,
                            'is_post_checkout_grace' => ! empty($yesterdayAtt->checkout_time),
                            'attendance' => $yesterdayAtt,
                            'shift_name' => $yesterdayAtt->effective_shift_label ?? 'Shift Malam',
                            'shift_hours_label' => $hoursLabel,
                        ];
                    }
                }
            }
        }

        return [
            'target_date' => $todayStr,
            'is_cross_day_session' => false,
            'is_post_checkout_grace' => false,
            'attendance' => null,
            'shift_name' => null,
            'shift_hours_label' => null,
        ];
    }

    protected function formatAttendanceShiftHoursLabel(?Attendance $attendance): ?string
    {
        if (! $attendance || ! $attendance->hasShiftSnapshot()) {
            return null;
        }

        $h = $attendance->shift_work_hours_snapshot;

        return str_replace(':', '.', substr((string) ($h['checkin_late'] ?? $h['checkin_start'] ?? ''), 0, 5))
            .'–'
            .str_replace(':', '.', substr((string) ($h['checkout_start'] ?? ''), 0, 5));
    }

    /**
     * Evaluasi apakah siswa berhak mengisi/mengirim jurnal pada tanggal tertentu
     * berdasarkan catatan presensi masuknya.
     *
     * @return array{allowed: bool, attendance: ?Attendance, reason_code: ?string, message: ?string}
     */
    public function evaluateStudentJournalEligibility(
        StudentPkl $spkl,
        string $targetDate,
        ?AttendanceService $attendanceService = null
    ): array {
        $todayStr = Carbon::today()->toDateString();
        $attendance = Attendance::where('student_pkl_id', $spkl->id)
            ->forDate($targetDate)
            ->first();

        // Mendukung shift lintas hari yang check-in-nya dimulai kemarin dan masih aktif/dalam masa tenggang hari ini
        if (! $attendance && $targetDate === $todayStr) {
            $context = $this->resolveActiveJournalContext($spkl, $attendanceService);
            if ($context['is_cross_day_session'] && $context['attendance'] && $context['attendance']->isPresentForJournal()) {
                $attendance = $context['attendance'];
            }
        }

        if (! $attendance) {
            $message = $targetDate === $todayStr
                ? 'Anda belum melakukan presensi masuk hari ini. Silakan lakukan presensi masuk terlebih dahulu sebelum mengisi jurnal.'
                : 'Anda tidak memiliki catatan presensi masuk pada tanggal tersebut, sehingga tidak dapat mengisi jurnal harian.';

            return [
                'allowed' => false,
                'attendance' => null,
                'reason_code' => 'no_attendance',
                'message' => $message,
            ];
        }

        if (! $attendance->isPresentForJournal()) {
            $message = match ($attendance->status) {
                'izin' => 'Anda tercatat Izin pada tanggal tersebut, sehingga tidak perlu mengisi jurnal harian.',
                'sakit' => 'Anda tercatat Sakit pada tanggal tersebut, sehingga tidak perlu mengisi jurnal harian.',
                'alfa' => 'Anda tercatat Alfa (tidak hadir) pada tanggal tersebut, sehingga tidak dapat mengisi jurnal harian.',
                default => 'Status presensi Anda pada tanggal tersebut tidak memenuhi syarat untuk mengisi jurnal harian.',
            };

            return [
                'allowed' => false,
                'attendance' => $attendance,
                'reason_code' => $attendance->status,
                'message' => $message,
            ];
        }

        if ($attendance->isFieldDuty() && empty($attendance->checkin_time) && ! $attendance->isCheckinOverridden()) {
            return [
                'allowed' => false,
                'attendance' => $attendance,
                'reason_code' => 'no_checkin_on_field_duty',
                'message' => 'Meskipun sedang Dinas Luar / Luar Kantor, Anda tetap wajib melakukan presensi masuk terlebih dahulu sebelum mengisi jurnal harian.',
            ];
        }

        return [
            'allowed' => true,
            'attendance' => $attendance,
            'reason_code' => null,
            'message' => null,
        ];
    }

    /**
     * Ringkasan siswa yang sudah tercatat hadir/bekerja pada tanggal tertentu namun belum mengirimkan jurnal harian.
     * Digunakan secara seragam pada Dashboard Guru Pembimbing dan Kepala Jurusan (Desktop & Mobile).
     *
     * @param  Collection<int, int|string>|array<int, int|string>  $spklIds
     * @return array{
     *     date: string,
     *     present_count: int,
     *     filled_count: int,
     *     missing_count: int,
     *     draft_count: int,
     *     completion_pct: int,
     *     missing_students: Collection<int, array<string, mixed>>,
     *     total_missing_listed: int,
     *     has_more: bool
     * }
     */
    public function getTodayMissingJournalSummary(
        Collection|array $spklIds,
        ?Carbon $date = null,
        ?int $schoolId = null,
        int $limit = 8
    ): array {
        $targetDate = ($date ?? Carbon::today())->toDateString();
        $ids = collect($spklIds)
            ->filter(fn ($id) => is_numeric($id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return [
                'date' => $targetDate,
                'present_count' => 0,
                'filled_count' => 0,
                'missing_count' => 0,
                'draft_count' => 0,
                'completion_pct' => 0,
                'missing_students' => collect(),
                'total_missing_listed' => 0,
                'has_more' => false,
            ];
        }

        $attendanceQuery = Attendance::query()
            ->whereIn('student_pkl_id', $ids)
            ->forDate($targetDate)
            ->whereIn('status', Attendance::PRESENT_STATUSES)
            ->with([
                'studentPkl.student.user:id,name',
                'studentPkl.student.class:id,name',
                'studentPkl.company:id,name',
                'studentPkl.teacher.user:id,name',
            ]);

        if ($schoolId !== null) {
            $attendanceQuery->where('school_id', $schoolId);
        }

        $presentAttendances = $attendanceQuery
            ->get()
            ->filter(fn (Attendance $attendance) => $attendance->studentPkl !== null)
            ->unique('student_pkl_id')
            ->values();

        if ($presentAttendances->isEmpty()) {
            return [
                'date' => $targetDate,
                'present_count' => 0,
                'filled_count' => 0,
                'missing_count' => 0,
                'draft_count' => 0,
                'completion_pct' => 0,
                'missing_students' => collect(),
                'total_missing_listed' => 0,
                'has_more' => false,
            ];
        }

        $presentSpklIds = $presentAttendances->pluck('student_pkl_id')->values();

        $journalQuery = Journal::query()
            ->whereIn('student_pkl_id', $presentSpklIds)
            ->forDate($targetDate)
            ->select(['id', 'student_pkl_id', 'status']);

        if ($schoolId !== null) {
            $journalQuery->where('school_id', $schoolId);
        }

        $journalsBySpkl = $journalQuery->get()->groupBy('student_pkl_id');

        $filledCount = 0;
        $draftCount = 0;
        $missingAll = collect();

        foreach ($presentAttendances as $attendance) {
            $spkl = $attendance->studentPkl;
            $dayJournals = $journalsBySpkl->get($attendance->student_pkl_id, collect());
            $hasSubmitted = $dayJournals->contains(fn (Journal $journal) => $journal->status !== 'draft');

            if ($hasSubmitted) {
                $filledCount++;

                continue;
            }

            $hasDraft = $dayJournals->contains(fn (Journal $journal) => $journal->status === 'draft');
            if ($hasDraft) {
                $draftCount++;
            }

            $missingAll->push([
                'student_pkl_id' => $spkl->id,
                'student_id' => $spkl->student_id,
                'student_name' => $spkl->student?->user?->name ?? 'Siswa',
                'class_name' => $spkl->student?->class?->name ?? '-',
                'company_name' => $spkl->company?->name ?? 'DU/DI',
                'teacher_name' => $spkl->teacher?->user?->name ?? 'Belum ada pembimbing',
                'attendance_status' => $attendance->status,
                'checkin_time' => $attendance->checkin_time ? substr((string) $attendance->checkin_time, 0, 5) : null,
                'checkout_time' => $attendance->checkout_time ? substr((string) $attendance->checkout_time, 0, 5) : null,
                'has_checked_out' => ! empty($attendance->checkout_time),
                'has_draft' => $hasDraft,
            ]);
        }

        // Prioritaskan siswa yang sudah absen pulang namun belum kirim jurnal, lalu berdasarkan jam masuk paling awal.
        $sortedMissing = $missingAll->sortBy([
            fn (array $a, array $b) => ($b['has_checked_out'] <=> $a['has_checked_out']),
            fn (array $a, array $b) => ($a['checkin_time'] ?? '99:99') <=> ($b['checkin_time'] ?? '99:99'),
            fn (array $a, array $b) => strcasecmp($a['student_name'], $b['student_name']),
        ])->values();

        $presentCount = $presentAttendances->count();
        $missingCount = $sortedMissing->count();
        $listed = $sortedMissing->take(max(1, $limit))->values();

        return [
            'date' => $targetDate,
            'present_count' => $presentCount,
            'filled_count' => $filledCount,
            'missing_count' => $missingCount,
            'draft_count' => $draftCount,
            'completion_pct' => $presentCount > 0 ? (int) round(($filledCount / $presentCount) * 100) : 0,
            'missing_students' => $listed,
            'total_missing_listed' => $listed->count(),
            'has_more' => $missingCount > $listed->count(),
        ];
    }
}
