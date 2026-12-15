<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\IncidentReport;
use App\Models\Journal;
use App\Models\Student;
use App\Models\StudentPkl;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class StudentDetailService
{
    public function __construct(
        protected StudentScheduleService $scheduleService
    ) {}

    /**
     * Validasi apakah pengguna berwenang melihat halaman detail lengkap siswa ini
     * sesuai konteks portal (admin-sekolah, guru-pembimbing, kajur, wali-kelas, kepala-sekolah).
     */
    public function canViewStudent(User $user, Student $student, string $context): bool
    {
        if (! $user->school_id || ! $student->user || (int) $student->user->school_id !== (int) $user->school_id) {
            return false;
        }

        return match ($context) {
            'admin-sekolah' => $user->hasRole('admin-sekolah'),
            'kepala-sekolah' => $user->hasRole('kepala-sekolah'),
            'guru-pembimbing' => $user->hasRole('guru-pembimbing')
                && $user->teacher !== null
                && $student->studentPkls()->where('teacher_id', $user->teacher->id)->exists(),
            'kajur' => $user->isKajur()
                && in_array(
                    (int) $student->class?->major_id,
                    array_map('intval', $user->headed_major_ids),
                    true
                ),
            'wali-kelas' => $user->isWaliKelas()
                && in_array((int) $student->class_id, $user->homeroom_class_ids, true),
            default => false,
        };
    }

    /**
     * Bangun paket data lengkap 360° siswa: biodata, seluruh penempatan PKL,
     * statistik & histori presensi (termasuk foto masuk/pulang & koordinat GPS),
     * histori jurnal & foto dokumentasi, permohonan izin/dinas, kendala/SOS,
     * supervisi, penilaian, dan sertifikat.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function buildDetailData(Student $student, array $filters = []): array
    {
        $student->load([
            'user.profile',
            'user.school',
            'class.major.headTeacher.user',
            'class.homeroomTeacher.user',
        ]);

        $placements = $student->studentPkls()
            ->with([
                'company',
                'pklPeriod',
                'teacher.user.profile',
                'supervisor.user.profile',
                'assessment',
                'certificate',
                'workGroupAssignments.workGroup',
                'supervisionVisits.teacher.user',
                'supervisionVisits.company',
            ])
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 WHEN status = 'assigned' THEN 1 ELSE 2 END ASC")
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();

        $activePlacement = $student->resolveActivePkl(Carbon::today(), [
            'company',
            'pklPeriod',
            'teacher.user.profile',
            'supervisor.user.profile',
            'assessment',
            'certificate',
        ]) ?? $placements->first();

        $placementFilter = $filters['placement_id'] ?? 'all';
        $selectedPlacement = null;
        if ($placementFilter !== 'all' && $placementFilter !== '' && $placementFilter !== null) {
            $selectedPlacement = $placements->firstWhere('id', (int) $placementFilter);
        }

        $targetPlacementIds = $selectedPlacement
            ? [$selectedPlacement->id]
            : $placements->pluck('id')->all();

        $monthFilter = trim((string) ($filters['month'] ?? ''));
        if ($monthFilter !== '' && ! preg_match('/^\d{4}-\d{2}$/', $monthFilter)) {
            $monthFilter = '';
        }

        $statusFilter = trim((string) ($filters['status'] ?? ''));
        $journalStatusFilter = trim((string) ($filters['journal_status'] ?? ''));
        $activeTab = trim((string) ($filters['tab'] ?? 'presensi'));
        if (! in_array($activeTab, ['presensi', 'jurnal', 'penempatan', 'lainnya'], true)) {
            $activeTab = 'presensi';
        }

        // 1. Seluruh presensi untuk statistik agregat & daftar bulan tersedia
        $allAttendances = empty($targetPlacementIds)
            ? collect()
            : Attendance::whereIn('student_pkl_id', $targetPlacementIds)
                ->with(['studentPkl.company', 'studentPkl.faceProfile:id,student_pkl_id,anchor_sample_id'])
                ->orderByDesc('date')
                ->orderByDesc('id')
                ->get();

        // 1b. Permohonan Izin / Sakit / Dinas Luar (dimuat lebih awal agar konteks Dinas Luar tersemat ke presensi)
        $attendanceRequests = empty($targetPlacementIds)
            ? collect()
            : AttendanceRequest::whereIn('student_pkl_id', $targetPlacementIds)
                ->with(['reviewer', 'studentPkl.company'])
                ->orderByDesc('start_date')
                ->orderByDesc('id')
                ->get();

        $approvedFieldDutiesByPlacement = $attendanceRequests
            ->filter(fn (AttendanceRequest $r) => $r->status === 'approved' && in_array($r->type, AttendanceRequest::FIELD_DUTY_TYPES, true))
            ->groupBy('student_pkl_id');

        // 1c. Jurnal & Foto Dokumentasi (dimuat lebih awal agar terhubung O(1) ke masing-masing kartu presensi)
        $allJournals = empty($targetPlacementIds)
            ? collect()
            : Journal::whereIn('student_pkl_id', $targetPlacementIds)
                ->with([
                    'photos',
                    'learningObjectives',
                    'approvals.approver',
                    'studentPkl.company',
                ])
                ->orderByDesc('date')
                ->orderByDesc('id')
                ->get();

        $journalsByPlacementDate = $allJournals->keyBy(
            fn (Journal $j) => $j->student_pkl_id.':'.Carbon::parse($j->date)->toDateString()
        );

        foreach ($allAttendances as $attItem) {
            $attDateStr = Carbon::parse($attItem->date)->toDateString();
            $matchedDuty = $approvedFieldDutiesByPlacement
                ->get($attItem->student_pkl_id, collect())
                ->first(function (AttendanceRequest $req) use ($attDateStr) {
                    $s = Carbon::parse($req->start_date)->toDateString();
                    $e = Carbon::parse($req->end_date)->toDateString();

                    return $attDateStr >= $s && $attDateStr <= $e;
                });

            if ($matchedDuty) {
                $attItem->setAttribute('has_approved_field_duty', true);
                $attItem->setAttribute('field_duty_type', $matchedDuty->type);
            }

            $attItem->setRelation(
                'matchedJournal',
                $journalsByPlacementDate->get($attItem->student_pkl_id.':'.$attDateStr)
            );
        }

        $availableMonths = $allAttendances
            ->toBase()
            ->map(fn (Attendance $a) => Carbon::parse($a->date)->format('Y-m'))
            ->unique()
            ->sortDesc()
            ->values();

        // 2. Presensi terfilter (untuk daftar histori, termasuk dukungan filter Status Jurnal)
        $filteredAttendances = $allAttendances->filter(function (Attendance $att) use ($monthFilter, $statusFilter, $journalStatusFilter) {
            if ($monthFilter !== '' && Carbon::parse($att->date)->format('Y-m') !== $monthFilter) {
                return false;
            }
            if ($statusFilter !== '' && $statusFilter !== 'all') {
                if ($statusFilter === 'with_photo') {
                    $passesStatus = ! empty($att->checkin_photo_path) || ! empty($att->checkout_photo_path);
                } elseif ($statusFilter === 'outside_radius') {
                    $passesStatus = $att->is_within_radius === false || $att->is_checkout_within_radius === false;
                } elseif ($statusFilter === 'izin_sakit') {
                    $passesStatus = in_array($att->status, ['izin', 'sakit', 'dinas_luar', 'luar_kantor'], true)
                        || $att->hasFieldDutyContext();
                } else {
                    $passesStatus = $att->status === $statusFilter;
                }

                if (! $passesStatus) {
                    return false;
                }
            }

            if ($journalStatusFilter !== '' && $journalStatusFilter !== 'all') {
                /** @var Journal|null $matchedJ */
                $matchedJ = $att->relationLoaded('matchedJournal') ? $att->getRelation('matchedJournal') : null;
                if ($journalStatusFilter === 'missing') {
                    return $att->resolveJournalIndicatorMeta($matchedJ)['state'] === 'missing';
                }
                if (! $matchedJ) {
                    return false;
                }
                if ($journalStatusFilter === 'pending') {
                    return in_array($matchedJ->status, ['submitted', 'review_guru', 'pending_teacher', 'pending_dudi'], true);
                }
                if ($journalStatusFilter === 'revision') {
                    return in_array($matchedJ->status, ['revision', 'rejected'], true);
                }

                return $matchedJ->status === $journalStatusFilter;
            }

            return true;
        })->values();

        $elapsedAttendances = $filteredAttendances
            ->reject(fn (Attendance $att) => $att->isFutureScheduled())
            ->values();

        $scheduledFutureAttendances = $filteredAttendances
            ->filter(fn (Attendance $att) => $att->isFutureScheduled())
            ->sortBy(fn (Attendance $att) => Carbon::parse($att->date)->toDateString())
            ->values();

        // 3. Resolusi status virtual untuk hari kerja lampau yang belum memiliki catatan presensi DB
        $targetPlacements = $selectedPlacement ? collect([$selectedPlacement]) : $placements;
        $virtualStatusesByDate = $this->resolveVirtualUnrecordedStatuses(
            $targetPlacements,
            $allAttendances,
            $attendanceRequests
        );

        // 4. Ringkasan Presensi + Hari Kerja Efektif (menggunakan StudentScheduleService jika ada penempatan aktif)
        $attendanceStats = $this->computeAttendanceStats(
            $allAttendances,
            $selectedPlacement ?? $activePlacement,
            $virtualStatusesByDate
        );

        // 4. Presensi Hari Ini
        $todayStr = Carbon::today()->toDateString();
        $todayAttendance = $allAttendances->first(
            fn (Attendance $a) => Carbon::parse($a->date)->toDateString() === $todayStr
        );

        // 5. Tambah bulan dari jurnal ke daftar bulan jika belum ada
        $journalMonths = $allJournals->toBase()->map(fn (Journal $j) => Carbon::parse($j->date)->format('Y-m'));
        $availableMonths = $availableMonths->merge($journalMonths)->unique()->sortDesc()->values();

        $filteredJournals = $allJournals->filter(function (Journal $j) use ($monthFilter, $journalStatusFilter) {
            if ($monthFilter !== '' && Carbon::parse($j->date)->format('Y-m') !== $monthFilter) {
                return false;
            }
            if ($journalStatusFilter !== '' && $journalStatusFilter !== 'all') {
                if ($journalStatusFilter === 'missing') {
                    return false;
                }
                if ($journalStatusFilter === 'pending') {
                    return in_array($j->status, ['submitted', 'review_guru', 'pending_teacher', 'pending_dudi'], true);
                }
                if ($journalStatusFilter === 'revision') {
                    return in_array($j->status, ['revision', 'rejected'], true);
                }

                return $j->status === $journalStatusFilter;
            }

            return true;
        })->values();

        $journalStats = [
            'total' => $allJournals->count(),
            'approved' => $allJournals->where('status', 'approved')->count(),
            'pending' => $allJournals->whereIn('status', ['submitted', 'review_guru', 'pending_teacher', 'pending_dudi'])->count(),
            'revision' => $allJournals->whereIn('status', ['revision', 'rejected'])->count(),
            'draft' => $allJournals->where('status', 'draft')->count(),
            'photos_count' => $allJournals->sum(fn (Journal $j) => $j->photos->count()),
            'approval_rate' => $allJournals->count() > 0
                ? round(($allJournals->where('status', 'approved')->count() / $allJournals->count()) * 100, 1)
                : 0,
        ];

        // 7. Laporan Kendala & SOS
        $incidents = empty($targetPlacementIds)
            ? collect()
            : IncidentReport::whereIn('student_pkl_id', $targetPlacementIds)
                ->with(['handler', 'followups.user', 'studentPkl.company'])
                ->orderByDesc('created_at')
                ->get();

        // 8. Kunjungan Supervisi yang mencakup siswa ini
        $supervisionVisits = $placements
            ->flatMap(fn (StudentPkl $sp) => $sp->supervisionVisits)
            ->unique('id')
            ->sortByDesc('visit_date')
            ->values();

        // 9. Penilaian & Sertifikat utama
        $primaryAssessment = $placements->first(fn (StudentPkl $sp) => $sp->assessment !== null)?->assessment;
        $primaryCertificate = $placements->first(fn (StudentPkl $sp) => $sp->certificate !== null)?->certificate;

        // 10. Grup Shift Aktif
        $activeWorkGroupName = 'Default DU/DI';
        if ($activePlacement) {
            $activeAssign = $this->scheduleService->resolveActiveAssignment($activePlacement, Carbon::today());
            $activeWorkGroupName = $activeAssign?->workGroup?->name ?? 'Default DU/DI';
        }

        // 11. Strip 14 Hari Terakhir (untuk gambaran visual cepat)
        $recentStrip = $this->buildRecentStrip($allAttendances, 14, $virtualStatusesByDate);

        return [
            'student' => $student,
            'placements' => $placements,
            'activePlacement' => $activePlacement,
            'selectedPlacement' => $selectedPlacement,
            'activeWorkGroupName' => $activeWorkGroupName,
            'todayAttendance' => $todayAttendance,
            'attendanceStats' => $attendanceStats,
            'attendances' => $filteredAttendances,
            'elapsedAttendances' => $elapsedAttendances,
            'scheduledFutureAttendances' => $scheduledFutureAttendances,
            'allAttendancesCount' => $allAttendances->reject(fn (Attendance $a) => $a->isFutureScheduled())->count(),
            'journalStats' => $journalStats,
            'journals' => $filteredJournals,
            'allJournalsCount' => $allJournals->count(),
            'attendanceRequests' => $attendanceRequests,
            'incidents' => $incidents,
            'openIncidentsCount' => $incidents->whereIn('status', ['submitted', 'in_progress'])->count(),
            'supervisionVisits' => $supervisionVisits,
            'primaryAssessment' => $primaryAssessment,
            'primaryCertificate' => $primaryCertificate,
            'availableMonths' => $availableMonths,
            'recentStrip' => $recentStrip,
            'filters' => [
                'placement_id' => $selectedPlacement ? (string) $selectedPlacement->id : 'all',
                'month' => $monthFilter,
                'status' => $statusFilter,
                'journal_status' => $journalStatusFilter,
                'tab' => $activeTab,
            ],
        ];
    }

    /**
     * Hitung statistik kehadiran lengkap termasuk kelengkapan foto, pelanggaran radius,
     * dan Alfa virtual untuk hari kerja lampau yang belum tercatat di tabel attendances.
     *
     * @param  array<string, string>  $virtualStatusesByDate
     * @return array<string, int|float|null>
     */
    protected function computeAttendanceStats(
        Collection $attendances,
        ?StudentPkl $referencePlacement,
        array $virtualStatusesByDate = []
    ): array {
        $scheduledFuture = $attendances->filter(fn (Attendance $a) => $a->isFutureScheduled())->count();
        $elapsed = $attendances->reject(fn (Attendance $a) => $a->isFutureScheduled());

        $virtualCounts = array_count_values($virtualStatusesByDate);

        $hadir = $elapsed->where('status', 'hadir')->count();
        $terlambat = $elapsed->where('status', 'terlambat')->count();
        $dinasLuar = $elapsed->where('status', 'dinas_luar')->count();
        $luarKantor = $elapsed->where('status', 'luar_kantor')->count();
        $izin = $elapsed->where('status', 'izin')->count() + ($virtualCounts['izin'] ?? 0);
        $sakit = $elapsed->where('status', 'sakit')->count() + ($virtualCounts['sakit'] ?? 0);
        $alfa = $elapsed->where('status', 'alfa')->count() + ($virtualCounts['alfa'] ?? 0);
        $total = $elapsed->count();

        $presentTotal = $hadir + $terlambat + $dinasLuar + $luarKantor;
        $checkinPhotos = $elapsed->filter(fn (Attendance $a) => ! empty($a->checkin_photo_path))->count();
        $checkoutPhotos = $elapsed->filter(fn (Attendance $a) => ! empty($a->checkout_photo_path))->count();
        $missingCheckout = $elapsed->filter(fn (Attendance $a) => $a->isMissingCheckout())->count();
        $outsideRadius = $elapsed->filter(
            fn (Attendance $a) => $a->is_within_radius === false || $a->is_checkout_within_radius === false
        )->count();

        $rate = $total > 0 ? round(($presentTotal / $total) * 100, 1) : 0;
        $scheduledDays = null;

        if ($referencePlacement) {
            $start = $referencePlacement->effective_start_date?->copy()->startOfDay();
            $end = $referencePlacement->effective_end_date?->copy()->startOfDay();
            $today = Carbon::today();
            if ($start && $start->lte($today)) {
                $rangeEnd = ($end && $end->lt($today)) ? $end : $today;
                $placementAtts = $elapsed->where('student_pkl_id', $referencePlacement->id);
                $summary = $this->scheduleService->computeAttendanceSummary(
                    $referencePlacement,
                    $placementAtts,
                    $start,
                    $rangeEnd
                );
                $scheduledDays = $summary['denominator_days'] ?? null;
                if (($summary['attendance_rate'] ?? null) !== null && $elapsed->pluck('student_pkl_id')->unique()->count() <= 1) {
                    $rate = (float) $summary['attendance_rate'];
                }
            }
        }

        return [
            'hadir' => $hadir,
            'terlambat' => $terlambat,
            'dinas_luar' => $dinasLuar,
            'luar_kantor' => $luarKantor,
            'izin' => $izin,
            'sakit' => $sakit,
            'alfa' => $alfa,
            'present_total' => $presentTotal,
            'total_recorded' => $total,
            'scheduled_future' => $scheduledFuture,
            'scheduled_days' => $scheduledDays,
            'rate' => $rate,
            'checkin_photos' => $checkinPhotos,
            'checkout_photos' => $checkoutPhotos,
            'missing_checkout' => $missingCheckout,
            'outside_radius' => $outsideRadius,
        ];
    }

    /**
     * Petakan status virtual ('alfa', 'izin', 'sakit') per tanggal (Y-m-d) untuk hari kerja
     * yang sudah lewat batas presensi tetapi belum memiliki catatan Attendance di database.
     *
     * @param  Collection<int, StudentPkl>  $placements
     * @param  Collection<int, Attendance>  $attendances
     * @param  Collection<int, AttendanceRequest>  $attendanceRequests
     * @return array<string, string>
     */
    protected function resolveVirtualUnrecordedStatuses(
        Collection $placements,
        Collection $attendances,
        Collection $attendanceRequests
    ): array {
        if ($placements->isEmpty()) {
            return [];
        }

        $now = Carbon::now();
        $today = $now->copy()->startOfDay();

        $recordedDates = $attendances
            ->toBase()
            ->reject(fn (Attendance $a) => $a->isFutureScheduled())
            ->map(fn (Attendance $a) => Carbon::parse($a->date)->toDateString())
            ->flip();

        $approvedLeavesBySpkl = $attendanceRequests
            ->filter(fn (AttendanceRequest $r) => $r->status === 'approved' && in_array($r->type, ['izin', 'sakit'], true))
            ->groupBy('student_pkl_id');

        $globalStart = null;
        $globalEnd = null;
        $placementRanges = [];

        foreach ($placements as $spkl) {
            $start = $spkl->effective_start_date?->copy()->startOfDay();
            $end = $spkl->effective_end_date?->copy()->startOfDay();
            if (! $start || $start->gt($today)) {
                continue;
            }
            $rangeEnd = ($end && $end->lt($today)) ? $end->copy() : $today->copy();
            if ($start->gt($rangeEnd)) {
                continue;
            }

            $placementRanges[] = [$spkl, $start, $rangeEnd];
            if ($globalStart === null || $start->lt($globalStart)) {
                $globalStart = $start->copy();
            }
            if ($globalEnd === null || $rangeEnd->gt($globalEnd)) {
                $globalEnd = $rangeEnd->copy();
            }
        }

        if (empty($placementRanges) || $globalStart === null || $globalEnd === null) {
            return [];
        }

        $rangePreload = $this->scheduleService->preloadForRange($placements, $globalStart, $globalEnd);
        $virtualByDate = [];

        foreach ($placementRanges as [$spkl, $start, $rangeEnd]) {
            $isPklStarted = (bool) ($spkl->company?->is_pkl_started ?? true);
            if (! $isPklStarted) {
                continue;
            }

            $skipAutoAlfa = (bool) ($spkl->company?->shouldSkipAutoAlfa() ?? false);
            $assignments = $rangePreload['assignments_by_spkl']->get($spkl->id, collect());
            $spklLeaves = $approvedLeavesBySpkl->get($spkl->id, collect());

            $cursor = $start->copy();
            while ($cursor->lte($rangeEnd)) {
                $dateStr = $cursor->toDateString();

                if ($recordedDates->has($dateStr) || isset($virtualByDate[$dateStr]) || ! $spkl->coversDate($cursor)) {
                    $cursor->addDay();

                    continue;
                }

                $ctx = ['assignments' => $assignments];
                if ($spkl->company_id) {
                    $ctx['overrides'] = $rangePreload['overrides_by_company_date']->get($spkl->company_id.':'.$dateStr, collect());
                }
                $holiday = $rangePreload['holidays_by_school_date']->get($spkl->school_id.':'.$dateStr);
                $ctx['is_school_holiday'] = $holiday !== null;
                $ctx['holiday_title'] = $holiday?->title;

                $daySchedule = $this->scheduleService->resolveDaySchedule($spkl, $cursor, $ctx);
                if (! $daySchedule['is_work_day']) {
                    $cursor->addDay();

                    continue;
                }

                $matchedLeave = $spklLeaves->first(function (AttendanceRequest $req) use ($dateStr) {
                    $s = Carbon::parse($req->start_date)->toDateString();
                    $e = Carbon::parse($req->end_date)->toDateString();

                    return $dateStr >= $s && $dateStr <= $e;
                });

                if ($matchedLeave) {
                    $virtualByDate[$dateStr] = $matchedLeave->type;
                    $cursor->addDay();

                    continue;
                }

                if (! $skipAutoAlfa) {
                    $isPastDay = $cursor->lt($today);
                    $isCountedToday = $cursor->equalTo($today)
                        && ! $daySchedule['is_cross_day']
                        && $now->gte($this->scheduleService->computeShiftWindow($cursor, $daySchedule['work_hours'])['alfa']);

                    if ($isPastDay || $isCountedToday) {
                        $virtualByDate[$dateStr] = 'alfa';
                    }
                }

                $cursor->addDay();
            }
        }

        return $virtualByDate;
    }

    /**
     * Strip 14 hari terakhir untuk indikator visual cepat kedisiplinan siswa.
     *
     * @param  array<string, string>  $virtualStatusesByDate
     * @return Collection<int, array<string, mixed>>
     */
    protected function buildRecentStrip(Collection $attendances, int $days = 14, array $virtualStatusesByDate = []): Collection
    {
        $byDate = $attendances
            ->reject(fn (Attendance $a) => $a->isFutureScheduled())
            ->keyBy(fn (Attendance $a) => Carbon::parse($a->date)->toDateString());
        $strip = collect();

        for ($i = $days - 1; $i >= 0; $i--) {
            $date = Carbon::today()->subDays($i);
            $dateStr = $date->toDateString();
            /** @var Attendance|null $att */
            $att = $byDate->get($dateStr);

            $strip->push([
                'date' => $dateStr,
                'day_short' => $date->isoFormat('dd'),
                'day_num' => $date->format('d'),
                'month_short' => $date->isoFormat('MMM'),
                'is_weekend' => $date->isWeekend(),
                'status' => $att?->status ?? ($virtualStatusesByDate[$dateStr] ?? null),
                'attendance' => $att,
            ]);
        }

        return $strip;
    }

    /**
     * Bangun payload JSON standar terpusat untuk komponen x-attendance-detail-modal di seluruh portal.
     *
     * @return array<string, mixed>
     */
    public static function buildAttendanceModalPayload(Attendance $att, ?Student $student = null): array
    {
        $spkl = $att->studentPkl;
        $student = $student ?? $spkl?->student;
        $company = $spkl?->company;

        $geoMeta = $att->resolveGeofenceMeta($company);
        $checkoutGeoMeta = $att->resolveCheckoutGeofenceMeta($company);

        $faceRefUrl = $att->checkin_face_reference_url ?? $att->checkout_face_reference_url;
        if (! $faceRefUrl && $spkl && $spkl->relationLoaded('faceProfile') && $spkl->faceProfile?->anchor_sample_id) {
            $faceRefUrl = route('secure.file', ['type' => 'wajah-sampel', 'id' => $spkl->faceProfile->anchor_sample_id]);
        }

        return [
            'studentName' => $student?->user?->name ?? 'Siswa',
            'studentNisn' => $student?->nisn ?? '-',
            'companyName' => $company?->name ?? '-',
            'date' => Carbon::parse($att->date)->isoFormat('dddd, D MMMM Y'),
            'checkinTime' => $att->checkin_time ? substr((string) $att->checkin_time, 0, 5) : null,
            'checkoutTime' => $att->checkout_time ? substr((string) $att->checkout_time, 0, 5) : null,
            'status' => $att->status,
            'companionFieldDutyLabel' => $att->resolveCompanionFieldDutyLabel(),
            'hasFieldDutyContext' => $att->hasFieldDutyContext(),
            'isFutureScheduled' => $att->isFutureScheduled(),
            'photoUrl' => $att->checkin_photo_path ? $att->checkin_photo_url : null,
            'checkoutPhotoUrl' => $att->checkout_photo_path ? $att->checkout_photo_url : null,
            'isWithinRadius' => $att->is_within_radius,
            'isCheckoutWithinRadius' => $att->is_checkout_within_radius,
            'geofenceState' => $geoMeta['state'],
            'geofenceLabel' => $geoMeta['label'],
            'geofenceVariant' => $geoMeta['variant'],
            'distanceMeters' => $geoMeta['distance_meters'],
            'checkoutGeofenceState' => $checkoutGeoMeta['state'],
            'checkoutGeofenceLabel' => $checkoutGeoMeta['label'],
            'checkoutGeofenceVariant' => $checkoutGeoMeta['variant'],
            'showCheckoutGeofenceBadge' => $checkoutGeoMeta['show_badge'],
            'studentLat' => $att->hasCheckinCoordinates() ? (float) $att->checkin_lat : null,
            'studentLng' => $att->hasCheckinCoordinates() ? (float) $att->checkin_lng : null,
            'checkoutLat' => $att->hasCheckoutCoordinates() ? (float) $att->checkout_lat : null,
            'checkoutLng' => $att->hasCheckoutCoordinates() ? (float) $att->checkout_lng : null,
            'companyLat' => $company?->latitude !== null ? (float) $company->latitude : null,
            'companyLng' => $company?->longitude !== null ? (float) $company->longitude : null,
            'radiusMeters' => $company?->radius_meters ?? null,
            'companyGpsEnabled' => (bool) ($company?->gps_enabled ?? false),
            'notes' => $att->checkout_notes ?? '',
            'faceStatus' => $att->checkin_face_status ?? $att->checkout_face_status,
            'faceScore' => $att->checkin_face_score ?? $att->checkout_face_score,
            'faceFlagLabel' => $att->checkin_face_flag_label ?? $att->checkout_face_flag_label,
            'faceReferenceUrl' => $faceRefUrl,
        ];
    }
}
