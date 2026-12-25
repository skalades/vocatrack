<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceEscalation;
use App\Models\AttendanceRequest;
use App\Models\Journal;
use App\Models\SchoolSetting;
use App\Models\StudentPkl;
use App\Models\User;
use App\Notifications\AttendanceEscalationNotification;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdminAttendanceMonitoringService
{
    public const SORT_LATEST_TIME = 'latest_time';

    public const SORT_CHECKIN_DESC = 'checkin_desc';

    public const SORT_CHECKOUT_DESC = 'checkout_desc';

    public const SORT_ATTENTION = 'attention';

    public const SORT_NAME_ASC = 'name_asc';

    /**
     * Daftar opsi pengurutan tabel monitoring harian (single source of truth untuk service & UI).
     *
     * @var array<string, string>
     */
    public const SORT_OPTIONS = [
        self::SORT_LATEST_TIME => 'Jam Terbaru',
        self::SORT_CHECKIN_DESC => 'Absen Masuk Terbaru',
        self::SORT_CHECKOUT_DESC => 'Absen Pulang Terbaru',
        self::SORT_ATTENTION => 'Prioritas Kepatuhan',
        self::SORT_NAME_ASC => 'Nama Siswa (A–Z)',
    ];

    public function __construct(
        protected HolidayService $holidayService,
        protected AttendanceService $attendanceService,
        protected NotificationService $notificationService,
        protected StudentScheduleService $scheduleService
    ) {}

    public static function normalizeSort(?string $sort): string
    {
        $key = trim((string) $sort);

        return array_key_exists($key, self::SORT_OPTIONS)
            ? $key
            : self::SORT_LATEST_TIME;
    }

    /**
     * Kumpulkan data monitoring kepatuhan harian (absen masuk, absen pulang, dan jurnal)
     * beserta filter per jurusan, perusahaan, guru pembimbing, serta status kepatuhan.
     *
     * @return array{
     *     date: string,
     *     is_school_holiday: bool,
     *     rows: LengthAwarePaginator,
     *     stats: array<string, int>,
     *     compliance: string,
     *     sort: string
     * }
     */
    public function getDailyMonitoringData(int $schoolId, array $filters = [], int $perPage = 25): array
    {
        $sort = self::normalizeSort($filters['sort'] ?? null);
        $collected = $this->collectEvaluatedMonitoring($schoolId, $filters);
        $sortedRows = $this->filterAndSortRows($collected['evaluated_rows'], $collected['compliance'], false, $sort);

        $page = LengthAwarePaginator::resolveCurrentPage();
        $paginator = new LengthAwarePaginator(
            $sortedRows->forPage($page, $perPage)->values(),
            $sortedRows->count(),
            $perPage,
            $page,
            [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'query' => request()->query(),
            ]
        );

        return [
            'date' => $collected['date'],
            'is_school_holiday' => $collected['is_school_holiday'],
            'rows' => $paginator,
            'stats' => $collected['stats'],
            'compliance' => $collected['compliance'],
            'sort' => $sort,
        ];
    }

    /**
     * Siapkan data laporan PDF monitoring harian yang dikelompokkan & dipisahkan per jurusan.
     *
     * @return array{
     *     date: string,
     *     date_carbon: Carbon,
     *     is_school_holiday: bool,
     *     compliance: string,
     *     stats: array<string, int>,
     *     major_summary: Collection,
     *     major_groups: Collection,
     *     total_exported: int
     * }
     */
    public function getDailyMonitoringPdfData(int $schoolId, array $filters = []): array
    {
        if (! isset($filters['compliance']) || $filters['compliance'] === '') {
            $filters['compliance'] = 'needs_attention';
        }

        $collected = $this->collectEvaluatedMonitoring($schoolId, $filters);
        $evaluatedRows = $collected['evaluated_rows'];
        $filteredRows = $this->filterAndSortRows($evaluatedRows, $collected['compliance'], true);

        $allByMajor = $evaluatedRows->groupBy(fn (array $row) => $row['major_id'] ? (string) $row['major_id'] : 'none');
        $filteredByMajor = $filteredRows->groupBy(fn (array $row) => $row['major_id'] ? (string) $row['major_id'] : 'none');

        $sortedMajorKeys = $allByMajor->keys()->sort(function (string $a, string $b) use ($allByMajor) {
            if ($a === 'none') {
                return 1;
            }
            if ($b === 'none') {
                return -1;
            }
            $nameA = mb_strtolower($allByMajor->get($a)->first()['major_name'] ?? '');
            $nameB = mb_strtolower($allByMajor->get($b)->first()['major_name'] ?? '');

            return strcmp($nameA, $nameB);
        })->values();

        $hasSpecificMajor = ! empty($filters['major_id']) && $filters['major_id'] !== 'all';

        $majorSummary = collect();
        $majorGroups = collect();

        foreach ($sortedMajorKeys as $majorKey) {
            $majorAllRows = $allByMajor->get($majorKey, collect());
            $majorFilteredRows = $filteredByMajor->get($majorKey, collect())->values();
            $sample = $majorAllRows->first();

            $majorName = ($sample['major_name'] ?? '-') !== '-' ? $sample['major_name'] : 'Tanpa Jurusan';
            $majorCode = ($sample['major_code'] ?? '-') !== '-' ? $sample['major_code'] : null;
            $majorLabel = $majorCode ? "{$majorCode} — {$majorName}" : $majorName;

            $majorStats = [
                'total' => $majorAllRows->count(),
                'expected' => $majorAllRows->where('is_exempt', false)->count(),
                'missing_checkin' => $majorAllRows->where('missing_checkin', true)->count(),
                'missing_checkout' => $majorAllRows->where('missing_checkout', true)->count(),
                'missing_journal' => $majorAllRows->where('missing_journal', true)->count(),
                'needs_attention' => $majorAllRows->where('needs_attention', true)->count(),
                'complete' => $majorAllRows->where('is_complete', true)->count(),
                'exempt' => $majorAllRows->where('is_exempt', true)->count(),
                'pending_leave' => $majorAllRows->where('is_pending_leave', true)->count(),
                'overridden_staff' => $majorAllRows->where('is_staff_overridden', true)->count(),
                'pending_shift' => $majorAllRows->where('is_shift_pending_verification', true)->count(),
                'face_flagged' => $majorAllRows->where('is_face_flagged', true)->count(),
                'exported_count' => $majorFilteredRows->count(),
            ];

            $groupPayload = [
                'major_key' => $majorKey,
                'major_id' => $sample['major_id'] ?? null,
                'major_code' => $majorCode,
                'major_name' => $majorName,
                'major_label' => $majorLabel,
                'stats' => $majorStats,
                'rows' => $majorFilteredRows,
            ];

            $majorSummary->push($groupPayload);

            if ($majorFilteredRows->isNotEmpty() || $hasSpecificMajor) {
                $majorGroups->push($groupPayload);
            }
        }

        return [
            'date' => $collected['date'],
            'date_carbon' => $collected['date_carbon'],
            'is_school_holiday' => $collected['is_school_holiday'],
            'compliance' => $collected['compliance'],
            'stats' => $collected['stats'],
            'major_summary' => $majorSummary,
            'major_groups' => $majorGroups,
            'total_exported' => $filteredRows->count(),
        ];
    }

    /**
     * Ambil dan evaluasi seluruh penempatan aktif pada tanggal pantau sesuai filter relasi.
     */
    protected function collectEvaluatedMonitoring(int $schoolId, array $filters = []): array
    {
        $date = ! empty($filters['date']) ? Carbon::parse($filters['date']) : Carbon::today();
        $dateString = $date->toDateString();
        $isSchoolHoliday = $this->holidayService->isHoliday($schoolId, $date);
        $compliance = (string) ($filters['compliance'] ?? 'all');

        $query = StudentPkl::where('school_id', $schoolId)
            ->where('status', 'active')
            ->whereHas('student', fn ($q) => $q->where('nis', 'not like', 'SIM-PKL-%'))
            ->with([
                'student.user.profile',
                'student.class.major',
                'company.workGroups',
                'teacher.user.profile',
                'pklPeriod',
                'faceProfile:id,student_pkl_id,anchor_sample_id',
            ]);

        if (! empty($filters['major_id']) && $filters['major_id'] !== 'all') {
            $majorId = (int) $filters['major_id'];
            $query->whereHas('student.class', fn ($q) => $q->where('major_id', $majorId));
        }

        if (! empty($filters['company_id']) && $filters['company_id'] !== 'all') {
            $query->where('company_id', (int) $filters['company_id']);
        }

        if (! empty($filters['teacher_id']) && $filters['teacher_id'] !== 'all') {
            $query->where('teacher_id', (int) $filters['teacher_id']);
        }

        if (! empty($filters['search'])) {
            $search = '%'.trim((string) $filters['search']).'%';
            $query->where(function ($q) use ($search) {
                $q->whereHas('student.user', fn ($sq) => $sq->where('name', 'like', $search))
                    ->orWhereHas('student', fn ($sq) => $sq->where('nisn', 'like', $search)->orWhere('nis', 'like', $search))
                    ->orWhereHas('company', fn ($cq) => $cq->where('name', 'like', $search))
                    ->orWhereHas('teacher.user', fn ($tq) => $tq->where('name', 'like', $search));
            });
        }

        $activePlacements = $query->get()
            ->filter(fn (StudentPkl $spkl) => $spkl->coversDate($date))
            ->values();

        $spklIds = $activePlacements->pluck('id')->all();

        $attendances = empty($spklIds)
            ? collect()
            : Attendance::whereIn('student_pkl_id', $spklIds)
                ->whereDate('date', $dateString)
                ->with(['checkinOverriddenBy', 'checkoutOverriddenBy', 'workGroup', 'shiftVerifiedBy'])
                ->get()
                ->keyBy('student_pkl_id');

        $journals = empty($spklIds)
            ? collect()
            : Journal::whereIn('student_pkl_id', $spklIds)
                ->whereDate('date', $dateString)
                ->get()
                ->keyBy('student_pkl_id');

        $activeRequests = empty($spklIds)
            ? collect()
            : AttendanceRequest::whereIn('student_pkl_id', $spklIds)
                ->whereIn('status', ['approved', 'pending'])
                ->whereDate('start_date', '<=', $dateString)
                ->whereDate('end_date', '>=', $dateString)
                ->latest('id')
                ->get()
                ->groupBy('student_pkl_id');

        $escalationsBySpkl = empty($spklIds)
            ? collect()
            : AttendanceEscalation::whereIn('student_pkl_id', $spklIds)
                ->whereDate('date', $dateString)
                ->with('escalatedBy')
                ->latest('created_at')
                ->get()
                ->groupBy('student_pkl_id');

        $schedulePreload = $this->scheduleService->preloadForPlacements($activePlacements, $date);

        $evaluatedRows = $activePlacements->map(function (StudentPkl $spkl) use (
            $date,
            $dateString,
            $schoolId,
            $isSchoolHoliday,
            $attendances,
            $journals,
            $activeRequests,
            $escalationsBySpkl,
            $schedulePreload
        ) {
            $spklRequests = $activeRequests->get($spkl->id, collect());
            $approvedRequest = $spklRequests->firstWhere('status', 'approved');
            $pendingLeaveRequest = $spklRequests->first(
                fn (AttendanceRequest $req) => $req->status === 'pending' && in_array($req->type, ['sakit', 'izin'], true)
            );

            return $this->evaluatePlacementRow(
                $spkl,
                $date,
                $dateString,
                $schoolId,
                $isSchoolHoliday,
                $attendances->get($spkl->id),
                $journals->get($spkl->id),
                $approvedRequest,
                $pendingLeaveRequest,
                $escalationsBySpkl->get($spkl->id, collect()),
                $schedulePreload
            );
        });

        $stats = [
            'total' => $evaluatedRows->count(),
            'expected' => $evaluatedRows->where('is_exempt', false)->count(),
            'missing_checkin' => $evaluatedRows->where('missing_checkin', true)->count(),
            'missing_checkout' => $evaluatedRows->where('missing_checkout', true)->count(),
            'missing_journal' => $evaluatedRows->where('missing_journal', true)->count(),
            'needs_attention' => $evaluatedRows->where('needs_attention', true)->count(),
            'complete' => $evaluatedRows->where('is_complete', true)->count(),
            'exempt' => $evaluatedRows->where('is_exempt', true)->count(),
            'pending_leave' => $evaluatedRows->where('is_pending_leave', true)->count(),
            'overridden_staff' => $evaluatedRows->where('is_staff_overridden', true)->count(),
            'pending_shift' => $evaluatedRows->where('is_shift_pending_verification', true)->count(),
            'face_flagged' => $evaluatedRows->where('is_face_flagged', true)->count(),
        ];

        return [
            'date' => $dateString,
            'date_carbon' => $date,
            'is_school_holiday' => $isSchoolHoliday,
            'evaluated_rows' => $evaluatedRows,
            'stats' => $stats,
            'compliance' => $compliance,
        ];
    }

    /**
     * Filter baris monitoring berdasarkan status kepatuhan dan urutkan secara konsisten.
     */
    protected function filterAndSortRows(
        Collection $evaluatedRows,
        string $compliance,
        bool $sortByClassFirst = false,
        string $sort = self::SORT_LATEST_TIME
    ): Collection {
        $filteredRows = match ($compliance) {
            'missing_checkin' => $evaluatedRows->where('missing_checkin', true),
            'missing_checkout' => $evaluatedRows->where('missing_checkout', true),
            'missing_journal' => $evaluatedRows->where('missing_journal', true),
            'needs_attention' => $evaluatedRows->where('needs_attention', true),
            'complete' => $evaluatedRows->where('is_complete', true),
            'exempt' => $evaluatedRows->where('is_exempt', true),
            'pending_leave' => $evaluatedRows->where('is_pending_leave', true),
            'overridden_staff' => $evaluatedRows->where('is_staff_overridden', true),
            'pending_shift' => $evaluatedRows->where('is_shift_pending_verification', true),
            'face_flagged' => $evaluatedRows->where('is_face_flagged', true),
            default => $evaluatedRows,
        };

        $sortKey = self::normalizeSort($sort);
        $nameAsc = fn (array $a, array $b) => strcmp(mb_strtolower($a['student_name']), mb_strtolower($b['student_name']));
        $attentionDesc = fn (array $a, array $b) => $b['attention_score'] <=> $a['attention_score'];
        $latestDesc = fn (array $a, array $b) => $this->compareTimeDesc($a['latest_activity_time'] ?? null, $b['latest_activity_time'] ?? null);
        $checkoutDesc = fn (array $a, array $b) => $this->compareTimeDesc($a['checkout_sort_time'] ?? null, $b['checkout_sort_time'] ?? null);
        $checkinDesc = fn (array $a, array $b) => $this->compareTimeDesc($a['checkin_sort_time'] ?? null, $b['checkin_sort_time'] ?? null);
        $updatedDesc = fn (array $a, array $b) => ($b['attendance_updated_ts'] ?? 0) <=> ($a['attendance_updated_ts'] ?? 0);

        if ($sortByClassFirst) {
            $comparators = [
                fn (array $a, array $b) => strnatcasecmp($a['class_name'], $b['class_name']),
                $attentionDesc,
                $latestDesc,
                $nameAsc,
            ];
        } else {
            $comparators = match ($sortKey) {
                self::SORT_CHECKIN_DESC => [$checkinDesc, $checkoutDesc, $updatedDesc, $attentionDesc, $nameAsc],
                self::SORT_CHECKOUT_DESC => [$checkoutDesc, $checkinDesc, $updatedDesc, $attentionDesc, $nameAsc],
                self::SORT_ATTENTION => [$attentionDesc, $latestDesc, $nameAsc],
                self::SORT_NAME_ASC => [$nameAsc],
                default => [$latestDesc, $checkoutDesc, $checkinDesc, $updatedDesc, $attentionDesc, $nameAsc],
            };
        }

        return $filteredRows->sortBy($comparators)->values();
    }

    /**
     * Normalisasi string waktu presensi ke format HH:MM:SS agar perbandingan akurat hingga detik.
     */
    protected function normalizeTimeForSort(?string $time): ?string
    {
        $trimmed = trim((string) $time);
        if ($trimmed === '' || $trimmed === '00:00:00' || $trimmed === '00:00') {
            return null;
        }

        if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?/', $trimmed, $m)) {
            return sprintf('%02d:%02d:%02d', (int) $m[1], (int) $m[2], (int) ($m[3] ?? 0));
        }

        return null;
    }

    /**
     * Komparator descending untuk string waktu HH:MM:SS (nilai null selalu ditempatkan di bawah).
     */
    protected function compareTimeDesc(?string $timeA, ?string $timeB): int
    {
        if ($timeA === $timeB) {
            return 0;
        }
        if ($timeA === null) {
            return 1;
        }
        if ($timeB === null) {
            return -1;
        }

        return strcmp($timeB, $timeA);
    }

    /**
     * Kirim eskalasi dari Admin Sekolah kepada Guru Pembimbing untuk mengingatkan siswa.
     *
     * @param  array<int, string>  $missingTypes
     */
    public function escalateToTeacher(
        int $schoolId,
        int $adminUserId,
        StudentPkl $spkl,
        string $date,
        array $missingTypes,
        ?string $note = null
    ): AttendanceEscalation {
        if ($spkl->school_id !== $schoolId) {
            abort(403, 'Akses ditolak.');
        }

        $spkl->loadMissing([
            'student.user.profile',
            'student.class.major',
            'company',
            'teacher.user.profile',
        ]);

        $teacherUser = $spkl->teacher?->user;
        if (! $teacherUser) {
            throw ValidationException::withMessages([
                'student_pkl_id' => 'Siswa ini belum memiliki Guru Pembimbing yang ditugaskan.',
            ]);
        }

        $normalizedTypes = array_values(array_unique(array_intersect(
            $missingTypes,
            array_keys(AttendanceEscalation::TYPE_LABELS)
        )));

        if (empty($normalizedTypes)) {
            throw ValidationException::withMessages([
                'missing_types' => 'Pilih minimal satu poin pengingat (belum masuk, belum pulang, atau belum jurnal).',
            ]);
        }

        $teacherPhone = $teacherUser->wa_number ?: ($teacherUser->profile?->phone ?? null);
        $settings = SchoolSetting::allForSchool($schoolId);
        $isWaEnabled = isset($settings['feature_whatsapp'])
            ? filter_var($settings['feature_whatsapp'], FILTER_VALIDATE_BOOLEAN)
            : true;
        $willAttemptWa = $isWaEnabled && WhatsAppGatewayService::isValidIndonesianNumber($teacherPhone);

        $escalation = AttendanceEscalation::create([
            'school_id' => $schoolId,
            'student_pkl_id' => $spkl->id,
            'teacher_id' => $spkl->teacher_id,
            'escalated_by_user_id' => $adminUserId,
            'date' => Carbon::parse($date)->toDateString(),
            'missing_types' => $normalizedTypes,
            'note' => $note ? trim($note) : null,
            'sent_in_app' => true,
            'sent_whatsapp' => $willAttemptWa,
        ]);

        $this->notificationService->sendToUser(
            $teacherUser,
            new AttendanceEscalationNotification($escalation)
        );

        return $escalation;
    }

    /**
     * Evaluasi satu penempatan siswa untuk tanggal tertentu menjadi payload baris UI & modal.
     */
    protected function evaluatePlacementRow(
        StudentPkl $spkl,
        Carbon $date,
        string $dateString,
        int $schoolId,
        bool $isSchoolHoliday,
        ?Attendance $attendance,
        ?Journal $journal,
        ?AttendanceRequest $approvedRequest,
        ?AttendanceRequest $pendingLeaveRequest,
        Collection $escalations,
        array $schedulePreload = []
    ): array {
        $student = $spkl->student;
        $studentUser = $student?->user;
        $company = $spkl->company;
        $teacherUser = $spkl->teacher?->user;
        $class = $student?->class;
        $major = $class?->major;

        $isCompanyStarted = (bool) ($company?->is_pkl_started ?? false);
        $schedule = $company
            ? $this->scheduleService->resolveDaySchedule($spkl, $date, [
                'is_school_holiday' => $isSchoolHoliday,
                'assignments' => isset($schedulePreload['assignments_by_spkl'])
                    ? $schedulePreload['assignments_by_spkl']->get($spkl->id, collect())
                    : null,
                'overrides' => isset($schedulePreload['overrides_by_company'])
                    ? $schedulePreload['overrides_by_company']->get($company->id, collect())
                    : null,
            ])
            : null;

        $isWorkDay = $schedule['is_work_day'] ?? true;
        $isEffectiveHoliday = $schedule['is_effective_holiday'] ?? $isSchoolHoliday;
        $workHours = ($attendance && $attendance->hasShiftSnapshot())
            ? $attendance->shift_work_hours_snapshot
            : ($schedule['work_hours'] ?? null);

        $isLeaveStatus = $attendance && in_array($attendance->status, AttendanceRequest::LEAVE_TYPES, true);
        $hasNoWorkingAttendance = ! $attendance || $attendance->status === 'alfa';
        $isApprovedLeave = $isLeaveStatus || (
            $hasNoWorkingAttendance
            && $approvedRequest !== null
            && in_array($approvedRequest->type, AttendanceRequest::LEAVE_TYPES, true)
        );
        $isPendingLeave = ! $isApprovedLeave && $hasNoWorkingAttendance && $pendingLeaveRequest !== null;
        $isFlexibleRandomOff = ! $attendance && ! $isApprovedLeave && ! $isPendingLeave && (bool) ($company?->shouldSkipAutoAlfa() ?? false);

        $exemptReason = null;
        if (! $isCompanyStarted) {
            $exemptReason = 'PKL Belum Mulai';
        } elseif ($isEffectiveHoliday && ! $attendance) {
            $exemptReason = 'Libur Sekolah';
        } elseif (! $isWorkDay && ! $attendance) {
            $exemptReason = $schedule['work_group'] ? 'Off Shift ('.$schedule['work_group']->name.')' : 'Hari Off DU/DI';
        } elseif ($isApprovedLeave) {
            $leaveType = $isLeaveStatus ? $attendance->status : ($approvedRequest?->type ?? 'izin');
            $exemptReason = match ($leaveType) {
                'sakit' => 'Sakit',
                'izin' => 'Izin',
                default => 'Izin / '.Str::title(str_replace('_', ' ', $leaveType)),
            };
        } elseif ($isPendingLeave) {
            $pendingTypeLabel = $pendingLeaveRequest->type === 'sakit' ? 'Sakit' : 'Izin';
            $exemptReason = "{$pendingTypeLabel} (Menunggu ACC Guru)";
        } elseif ($isFlexibleRandomOff) {
            $exemptReason = 'Shift Fleksibel (Libur Acak)';
        }

        $isExempt = $exemptReason !== null;

        $hasValidCheckin = $attendance && (
            ! empty($attendance->checkin_time)
            || $attendance->isCheckinOverridden()
            || in_array($attendance->status, ['hadir', 'terlambat'], true)
        );
        $missingCheckin = ! $isExempt && (! $attendance || $attendance->status === 'alfa' || ! $hasValidCheckin);
        $hasValidCheckout = $attendance && ! empty($attendance->checkout_time) && $attendance->checkout_time !== '00:00:00';
        $missingCheckout = ! $isExempt
            && $attendance
            && $hasValidCheckin
            && $attendance->isPresentForJournal()
            && ! $hasValidCheckout;
        $missingJournal = ! $isExempt && ! $journal;

        $missingTypes = [];
        if ($missingCheckin) {
            $missingTypes[] = 'checkin';
        }
        if ($missingCheckout) {
            $missingTypes[] = 'checkout';
        }
        if ($missingJournal) {
            $missingTypes[] = 'journal';
        }

        $needsAttention = ! $isExempt && ! empty($missingTypes);
        $isComplete = ! $isExempt && empty($missingTypes);

        $attentionScore = ($missingCheckin ? 4 : 0) + ($missingCheckout ? 2 : 0) + ($missingJournal ? 1 : 0);

        $studentPhone = $studentUser?->wa_number ?: ($studentUser?->profile?->phone ?? null);
        $teacherPhone = $teacherUser?->wa_number ?: ($teacherUser?->profile?->phone ?? null);
        $normalizedTeacherWa = WhatsAppGatewayService::normalizePhoneNumber($teacherPhone);

        $missingLabels = array_map(
            fn (string $t) => AttendanceEscalation::TYPE_LABELS[$t] ?? $t,
            $missingTypes
        );

        $waStatusLine = ! empty($missingLabels)
            ? implode(', ', $missingLabels)
            : ($isPendingLeave ? "{$exemptReason} — mohon verifikasi di menu Pengajuan" : 'Perlu pengecekan kepatuhan');

        $waMessage = 'Yth. Bapak/Ibu '.($teacherUser?->name ?? 'Guru Pembimbing').", mohon bantuannya mengingatkan siswa bimbingan:\n"
            .'- Nama: '.($studentUser?->name ?? '-').' ('.($class?->name ?? '-').' / '.($major?->name ?? '-').")\n"
            .'- DU/DI: '.($company?->name ?? '-')."\n"
            ."- Tanggal: {$dateString}\n"
            .'- Status: '.$waStatusLine."\n"
            .($studentPhone ? "- Kontak Siswa: {$studentPhone}" : '');

        $teacherWaUrl = $normalizedTeacherWa
            ? 'https://wa.me/'.$normalizedTeacherWa.'?text='.rawurlencode($waMessage)
            : null;

        $hasFieldDutyApproval = $approvedRequest && in_array($approvedRequest->type, AttendanceRequest::FIELD_DUTY_TYPES, true);

        $checkinStatusLabel = match (true) {
            $attendance && $attendance->status === 'hadir' => 'Hadir ('.substr((string) $attendance->checkin_time, 0, 5).')',
            $attendance && $attendance->status === 'terlambat' => 'Terlambat ('.substr((string) $attendance->checkin_time, 0, 5).')',
            $attendance && $attendance->status === 'dinas_luar' && $hasValidCheckin => 'Dinas Luar ('.($attendance->checkin_time ? substr((string) $attendance->checkin_time, 0, 5) : 'Override').')',
            $attendance && $attendance->status === 'luar_kantor' && $hasValidCheckin => 'Luar Kantor ('.($attendance->checkin_time ? substr((string) $attendance->checkin_time, 0, 5) : 'Override').')',
            $isApprovedLeave => $exemptReason,
            $isPendingLeave => $exemptReason,
            $isExempt => $exemptReason,
            $attendance && $attendance->status === 'alfa' => 'Alfa',
            $hasFieldDutyApproval => 'Belum Absen Masuk (Dinas Luar Aktif)',
            default => 'Belum Absen Masuk',
        };

        $checkoutStatusLabel = match (true) {
            $hasValidCheckout => 'Sudah Pulang ('.substr((string) $attendance->checkout_time, 0, 5).')',
            $missingCheckout => 'Belum Absen Pulang',
            $missingCheckin => 'Menunggu Masuk',
            $isExempt => $exemptReason,
            default => '-',
        };

        $journalStatusLabel = match (true) {
            $journal !== null => 'Sudah Isi ('.Str::title(str_replace('_', ' ', $journal->status)).')',
            $isExempt => $exemptReason,
            default => 'Belum Isi Jurnal',
        };

        $latestEscalation = $escalations->first();
        $staffOverrideInfo = $this->resolveStaffOverrideInfo($attendance);
        if ($attendance && $hasFieldDutyApproval) {
            $attendance->setAttribute('has_approved_field_duty', true);
            $attendance->setAttribute('field_duty_type', $approvedRequest->type);
        }
        $geofenceMeta = $attendance
            ? $attendance->resolveGeofenceMeta($company, $hasFieldDutyApproval)
            : null;

        $checkinSortTime = $hasValidCheckin
            ? $this->normalizeTimeForSort($attendance?->checkin_time)
            : null;
        $checkoutSortTime = $hasValidCheckout
            ? $this->normalizeTimeForSort($attendance?->checkout_time)
            : null;
        $latestActivityTime = match (true) {
            $checkoutSortTime !== null && $checkinSortTime !== null => strcmp($checkoutSortTime, $checkinSortTime) >= 0 ? $checkoutSortTime : $checkinSortTime,
            $checkoutSortTime !== null => $checkoutSortTime,
            $checkinSortTime !== null => $checkinSortTime,
            default => null,
        };

        return [
            'spkl_id' => $spkl->id,
            'student_id' => $student?->id,
            'student_detail_url' => $student ? route('adminsekolah.students.show', $student) : null,
            'student_name' => $studentUser?->name ?? 'Siswa',
            'student_nis' => $student?->nis ?? '-',
            'student_nisn' => $student?->nisn ?? '-',
            'student_phone' => $studentPhone ?? '-',
            'class_name' => $class?->name ?? '-',
            'major_id' => $major?->id,
            'major_name' => $major?->name ?? '-',
            'major_code' => $major?->code ?? '-',
            'company_id' => $company?->id,
            'company_name' => $company?->name ?? '-',
            'company_address' => $company?->address ?? '-',
            'company_pic' => $company?->contact_person ?? '-',
            'company_phone' => $company?->phone ?? '-',
            'company_work_days' => $company?->work_days_label ?? '-',
            'company_work_hours' => $workHours
                ? substr((string) ($workHours['checkin_start'] ?? '06:00'), 0, 5).' - '.substr((string) ($workHours['checkout_start'] ?? '16:00'), 0, 5)
                : '-',
            'teacher_id' => $spkl->teacher_id,
            'teacher_name' => $teacherUser?->name ?? 'Belum Ditugaskan',
            'teacher_nip' => $spkl->teacher?->nip ?? '-',
            'teacher_phone' => $teacherPhone ?? '-',
            'teacher_wa_url' => $teacherWaUrl,
            'date' => $dateString,
            'is_exempt' => $isExempt,
            'is_pending_leave' => $isPendingLeave,
            'pending_request_type' => $isPendingLeave ? $pendingLeaveRequest->type : null,
            'pending_request_reason' => $isPendingLeave ? $pendingLeaveRequest->reason : null,
            'exempt_reason' => $exemptReason,
            'missing_checkin' => $missingCheckin,
            'missing_checkout' => $missingCheckout,
            'missing_journal' => $missingJournal,
            'missing_types' => $missingTypes,
            'needs_attention' => $needsAttention,
            'is_complete' => $isComplete,
            'is_staff_overridden' => $staffOverrideInfo['is_staff_overridden'],
            'override_actor_role' => $staffOverrideInfo['actor_role'],
            'override_actor_name' => $staffOverrideInfo['actor_name'],
            'override_scope_label' => $staffOverrideInfo['scope_label'],
            'override_notes' => $staffOverrideInfo['notes'],
            'attention_score' => $attentionScore,
            'checkin_status_label' => $checkinStatusLabel,
            'checkout_status_label' => $checkoutStatusLabel,
            'journal_status_label' => $journalStatusLabel,
            'attendance_id' => $attendance?->id,
            'attendance_delete_url' => $attendance ? route('adminsekolah.attendance-monitoring.destroy', $attendance) : null,
            'attendance_verify_shift_url' => $attendance ? route('adminsekolah.attendance-monitoring.verify-shift', $attendance) : null,
            'attendance_status' => $attendance?->status,
            'is_flexible_shift' => (bool) ($attendance?->is_flexible_shift ?? false),
            'is_shift_pending_verification' => (bool) ($attendance?->isShiftPendingVerification() ?? false),
            'shift_work_group_id' => $attendance?->work_group_id,
            'shift_name' => $attendance?->effective_shift_label ?? $schedule['work_group']?->name,
            'shift_verification_status' => $attendance?->shift_verification_status,
            'shift_verification_label' => $attendance?->shift_verification_label,
            'shift_verification_notes' => $attendance?->shift_verification_notes,
            'company_flexible_shift_enabled' => (bool) ($company?->isFlexibleShiftEnabled() ?? false),
            'company_shift_options' => $company
                ? $company->workGroups
                    ->where('is_active', true)
                    ->values()
                    ->map(fn ($g) => [
                        'id' => (int) $g->id,
                        'name' => $g->name,
                        'hours_label' => $g->override_hours && is_array($g->custom_work_hours)
                            ? substr((string) ($g->custom_work_hours['checkin_late'] ?? ''), 0, 5).'–'.substr((string) ($g->custom_work_hours['checkout_start'] ?? ''), 0, 5)
                            : 'Default DU/DI',
                    ])
                    ->all()
                : [],
            'checkin_time' => $attendance?->checkin_time ? substr((string) $attendance->checkin_time, 0, 5) : null,
            'checkout_time' => $hasValidCheckout ? substr((string) $attendance->checkout_time, 0, 5) : null,
            'checkin_sort_time' => $checkinSortTime,
            'checkout_sort_time' => $checkoutSortTime,
            'latest_activity_time' => $latestActivityTime,
            'attendance_updated_ts' => $attendance?->updated_at?->getTimestamp() ?? 0,
            'checkin_photo_url' => $attendance?->checkin_photo_url,
            'checkout_photo_url' => $hasValidCheckout ? $attendance?->checkout_photo_url : null,
            'checkin_lat' => ($attendance && $attendance->hasCheckinCoordinates()) ? (float) $attendance->checkin_lat : null,
            'checkin_lng' => ($attendance && $attendance->hasCheckinCoordinates()) ? (float) $attendance->checkin_lng : null,
            'checkout_lat' => ($hasValidCheckout && $attendance?->hasCheckoutCoordinates()) ? (float) $attendance->checkout_lat : null,
            'checkout_lng' => ($hasValidCheckout && $attendance?->hasCheckoutCoordinates()) ? (float) $attendance->checkout_lng : null,
            'is_within_radius' => $attendance?->is_within_radius,
            'is_checkout_within_radius' => $hasValidCheckout ? $attendance?->is_checkout_within_radius : null,
            'geofence_state' => $geofenceMeta['state'] ?? null,
            'geofence_label' => $geofenceMeta['label'] ?? null,
            'geofence_variant' => $geofenceMeta['variant'] ?? null,
            'companion_field_duty_label' => $attendance?->resolveCompanionFieldDutyLabel($hasFieldDutyApproval),
            'is_mock_detected' => (bool) ($attendance?->is_mock_detected ?? false),
            'is_face_flagged' => (bool) ($attendance?->isAnyFaceFlagged() ?? false),
            'checkin_face_status' => $attendance?->checkin_face_status,
            'checkin_face_score' => $attendance?->checkin_face_score,
            'checkin_face_flag_label' => $attendance?->checkin_face_flag_label,
            'checkout_face_status' => $hasValidCheckout ? $attendance?->checkout_face_status : null,
            'checkout_face_score' => $hasValidCheckout ? $attendance?->checkout_face_score : null,
            'checkout_face_flag_label' => $hasValidCheckout ? $attendance?->checkout_face_flag_label : null,
            'face_reference_photo_url' => $attendance?->checkin_face_reference_url
                ?? ($attendance?->checkout_face_reference_url)
                ?? ($spkl->faceProfile?->anchor_sample_id
                    ? route('secure.file', ['type' => 'wajah-sampel', 'id' => $spkl->faceProfile->anchor_sample_id])
                    : null),
            'accuracy_meters' => $attendance?->accuracy_meters,
            'company_lat' => $company?->latitude ? (float) $company->latitude : null,
            'company_lng' => $company?->longitude ? (float) $company->longitude : null,
            'company_radius_meters' => (int) ($company?->radius_meters ?? 100),
            'company_gps_enabled' => (bool) ($company?->gps_enabled ?? false),
            'journal_summary' => $journal ? Str::limit((string) $journal->activity_description, 160) : null,
            'journal_status' => $journal?->status,
            'escalation_count' => $escalations->count(),
            'latest_escalation' => $latestEscalation ? [
                'time' => $latestEscalation->created_at?->format('H:i'),
                'by' => $latestEscalation->escalatedBy?->name ?? 'Admin',
                'missing_labels' => $latestEscalation->missing_labels,
                'note' => $latestEscalation->note,
                'sent_whatsapp' => $latestEscalation->sent_whatsapp,
            ] : null,
            'escalations' => $escalations->map(fn (AttendanceEscalation $esc) => [
                'time' => $esc->created_at?->format('d M Y H:i'),
                'by' => $esc->escalatedBy?->name ?? 'Admin',
                'missing_labels' => $esc->missing_labels,
                'note' => $esc->note,
                'sent_whatsapp' => $esc->sent_whatsapp,
            ])->values()->all(),
        ];
    }

    /**
     * Deteksi apakah presensi di-override oleh Kajur atau Guru Pembimbing (bukan override massal Admin Sekolah),
     * beserta ringkasan pelaku, peran, cakupan (Masuk/Pulang), dan catatan alasannya.
     *
     * @return array{
     *     is_staff_overridden: bool,
     *     actor_role: ?string,
     *     actor_name: ?string,
     *     scope_label: ?string,
     *     notes: ?string
     * }
     */
    protected function resolveStaffOverrideInfo(?Attendance $attendance): array
    {
        if (! $attendance) {
            return [
                'is_staff_overridden' => false,
                'actor_role' => null,
                'actor_name' => null,
                'scope_label' => null,
                'notes' => null,
            ];
        }

        $rawNotes = is_string($attendance->checkout_notes) ? trim($attendance->checkout_notes) : '';
        $staffSegments = [];
        $hasKajurTag = false;
        $hasGuruTag = false;
        $parsedActorNames = [];
        $scopes = [];

        if ($rawNotes !== '') {
            $segments = array_values(array_filter(array_map('trim', explode('|', $rawNotes))));
            foreach ($segments as $segment) {
                $isKajurSeg = str_starts_with($segment, '[OVERRIDE KAJUR');
                $isGuruSeg = str_starts_with($segment, '[OVERRIDE GURU');
                if (! $isKajurSeg && ! $isGuruSeg) {
                    continue;
                }

                $staffSegments[] = $segment;
                if ($isKajurSeg) {
                    $hasKajurTag = true;
                }
                if ($isGuruSeg) {
                    $hasGuruTag = true;
                }

                if (preg_match('/^\[OVERRIDE (?:KAJUR|GURU)(?:\s*-\s*(MASUK|PULANG))?:\s*([^\]]+)\]/i', $segment, $m)) {
                    if (! empty($m[1])) {
                        $scopes[] = strtoupper($m[1]) === 'PULANG' ? 'Pulang' : 'Masuk';
                    }
                    $parsedName = trim($m[2]);
                    if ($parsedName !== '') {
                        $parsedActorNames[] = $parsedName;
                    }
                }
            }
        }

        $checkinActor = $attendance->checkinOverriddenBy;
        $checkoutActor = $attendance->checkoutOverriddenBy;
        $checkinByStaff = $attendance->checkin_overridden_at !== null
            && $checkinActor !== null
            && $checkinActor->role === 'guru-pembimbing';
        $checkoutByStaff = $attendance->checkout_overridden_at !== null
            && $checkoutActor !== null
            && $checkoutActor->role === 'guru-pembimbing';

        if ($checkinByStaff) {
            $scopes[] = 'Masuk';
            if ($checkinActor->name) {
                $parsedActorNames[] = $checkinActor->name;
            }
        }
        if ($checkoutByStaff) {
            $scopes[] = 'Pulang';
            if ($checkoutActor->name) {
                $parsedActorNames[] = $checkoutActor->name;
            }
        }

        $isStaffOverridden = $hasKajurTag || $hasGuruTag || $checkinByStaff || $checkoutByStaff;
        if (! $isStaffOverridden) {
            return [
                'is_staff_overridden' => false,
                'actor_role' => null,
                'actor_name' => null,
                'scope_label' => null,
                'notes' => null,
            ];
        }

        if ($hasKajurTag && $hasGuruTag) {
            $actorRole = 'Kajur & Guru Pembimbing';
        } elseif ($hasKajurTag) {
            $actorRole = 'Kajur';
        } else {
            $actorRole = 'Guru Pembimbing';
        }

        $uniqueNames = array_values(array_unique(array_filter($parsedActorNames)));
        $actorName = ! empty($uniqueNames) ? implode(', ', $uniqueNames) : $actorRole;

        $uniqueScopes = array_values(array_unique($scopes));
        if (in_array('Masuk', $uniqueScopes, true) && in_array('Pulang', $uniqueScopes, true)) {
            $scopeLabel = 'Masuk & Pulang';
        } elseif (in_array('Pulang', $uniqueScopes, true)) {
            $scopeLabel = 'Pulang';
        } else {
            $scopeLabel = 'Masuk / Status';
        }

        return [
            'is_staff_overridden' => true,
            'actor_role' => $actorRole,
            'actor_name' => $actorName,
            'scope_label' => $scopeLabel,
            'notes' => ! empty($staffSegments) ? implode(' | ', $staffSegments) : null,
        ];
    }

    /**
     * Eksekusi aksi massal (ACC shift, eskalasi guru, atau hapus presensi) untuk baris siswa terpilih.
     *
     * @param  array<int, int|string>  $spklIds
     * @return array{processed: int, skipped: int, wa_sent: int}
     */
    public function executeBulkAction(
        int $schoolId,
        User $actor,
        string $action,
        string $date,
        array $spklIds,
        ?string $notes = null
    ): array {
        $normalizedIds = array_values(array_unique(array_filter(
            array_map('intval', $spklIds),
            fn (int $id) => $id > 0
        )));

        $targetDate = Carbon::parse($date)->toDateString();
        $cleanNotes = is_string($notes) && trim($notes) !== '' ? trim($notes) : null;

        if (empty($normalizedIds)) {
            return ['processed' => 0, 'skipped' => 0, 'wa_sent' => 0];
        }

        if ($action === 'verify_shift') {
            return $this->bulkVerifyShift($schoolId, $actor, $targetDate, $normalizedIds, $cleanNotes);
        }

        if ($action === 'escalate') {
            return $this->bulkEscalate($schoolId, $actor, $targetDate, $normalizedIds, $cleanNotes);
        }

        if ($action === 'delete') {
            return $this->bulkDeleteAttendances($schoolId, $actor, $targetDate, $normalizedIds, $cleanNotes);
        }

        throw ValidationException::withMessages([
            'action' => 'Aksi massal tidak valid.',
        ]);
    }

    /**
     * @param  array<int, int>  $spklIds
     * @return array{processed: int, skipped: int, wa_sent: int}
     */
    protected function bulkVerifyShift(
        int $schoolId,
        User $actor,
        string $date,
        array $spklIds,
        ?string $notes
    ): array {
        $attendances = Attendance::where('school_id', $schoolId)
            ->whereDate('date', $date)
            ->whereIn('student_pkl_id', $spklIds)
            ->get()
            ->keyBy('student_pkl_id');

        $processed = 0;
        $skipped = 0;

        foreach ($spklIds as $spklId) {
            /** @var Attendance|null $attendance */
            $attendance = $attendances->get($spklId);

            if (! $attendance || ! $attendance->isPresentForJournal()) {
                $skipped++;

                continue;
            }

            $isEligible = $attendance->shift_verification_status === Attendance::SHIFT_VERIFICATION_PENDING
                || ! empty($attendance->shift_work_group_id)
                || ! empty($attendance->shift_name);

            if (! $isEligible) {
                $skipped++;

                continue;
            }

            try {
                $this->attendanceService->verifyOrCorrectFlexibleShift(
                    $attendance,
                    'verify',
                    $actor,
                    null,
                    $notes
                );
                $processed++;
            } catch (ValidationException) {
                $skipped++;
            }
        }

        return ['processed' => $processed, 'skipped' => $skipped, 'wa_sent' => 0];
    }

    /**
     * @param  array<int, int>  $spklIds
     * @return array{processed: int, skipped: int, wa_sent: int}
     */
    protected function bulkEscalate(
        int $schoolId,
        User $actor,
        string $date,
        array $spklIds,
        ?string $notes
    ): array {
        $collected = $this->collectEvaluatedMonitoring($schoolId, [
            'date' => $date,
            'compliance' => 'all',
        ]);

        $rowsBySpkl = $collected['evaluated_rows']->keyBy('spkl_id');
        $spkls = StudentPkl::where('school_id', $schoolId)
            ->whereIn('id', $spklIds)
            ->with(['student.user.profile', 'student.class.major', 'company', 'teacher.user.profile'])
            ->get()
            ->keyBy('id');

        $processed = 0;
        $skipped = 0;
        $waSent = 0;

        foreach ($spklIds as $spklId) {
            $row = $rowsBySpkl->get($spklId);
            /** @var StudentPkl|null $spkl */
            $spkl = $spkls->get($spklId);

            if (! $row || ! $spkl || ! empty($row['is_exempt']) || empty($row['needs_attention'])) {
                $skipped++;

                continue;
            }

            $missingTypes = $row['missing_types'] ?? [];
            if (empty($missingTypes) || ! $spkl->teacher?->user) {
                $skipped++;

                continue;
            }

            try {
                $escalation = $this->escalateToTeacher(
                    $schoolId,
                    (int) $actor->id,
                    $spkl,
                    $date,
                    $missingTypes,
                    $notes
                );
                $processed++;
                if ($escalation->sent_whatsapp) {
                    $waSent++;
                }
            } catch (ValidationException) {
                $skipped++;
            }
        }

        return ['processed' => $processed, 'skipped' => $skipped, 'wa_sent' => $waSent];
    }

    /**
     * @param  array<int, int>  $spklIds
     * @return array{processed: int, skipped: int, wa_sent: int}
     */
    protected function bulkDeleteAttendances(
        int $schoolId,
        User $actor,
        string $date,
        array $spklIds,
        ?string $notes
    ): array {
        $attendances = Attendance::where('school_id', $schoolId)
            ->whereDate('date', $date)
            ->whereIn('student_pkl_id', $spklIds)
            ->get()
            ->keyBy('student_pkl_id');

        $processed = 0;
        $skipped = 0;

        foreach ($spklIds as $spklId) {
            /** @var Attendance|null $attendance */
            $attendance = $attendances->get($spklId);

            if (! $attendance) {
                $skipped++;

                continue;
            }

            $this->attendanceService->deleteAttendanceByAdmin($attendance, $actor, $notes);
            $processed++;
        }

        return ['processed' => $processed, 'skipped' => $skipped, 'wa_sent' => 0];
    }
}
