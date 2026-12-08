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
                ->with(['studentPkl.company'])
                ->orderByDesc('date')
                ->orderByDesc('id')
                ->get();

        $availableMonths = $allAttendances
            ->map(fn (Attendance $a) => Carbon::parse($a->date)->format('Y-m'))
            ->unique()
            ->sortDesc()
            ->values();

        // 2. Presensi terfilter (untuk daftar histori)
        $filteredAttendances = $allAttendances->filter(function (Attendance $att) use ($monthFilter, $statusFilter) {
            if ($monthFilter !== '' && Carbon::parse($att->date)->format('Y-m') !== $monthFilter) {
                return false;
            }
            if ($statusFilter !== '' && $statusFilter !== 'all') {
                if ($statusFilter === 'with_photo') {
                    return ! empty($att->checkin_photo_path) || ! empty($att->checkout_photo_path);
                }
                if ($statusFilter === 'outside_radius') {
                    return $att->is_within_radius === false || $att->is_checkout_within_radius === false;
                }
                if ($statusFilter === 'izin_sakit') {
                    return in_array($att->status, ['izin', 'sakit', 'dinas_luar', 'luar_kantor'], true);
                }

                return $att->status === $statusFilter;
            }

            return true;
        })->values();

        // 3. Ringkasan Presensi + Hari Kerja Efektif (menggunakan StudentScheduleService jika ada penempatan aktif)
        $attendanceStats = $this->computeAttendanceStats($allAttendances, $selectedPlacement ?? $activePlacement);

        // 4. Presensi Hari Ini
        $todayStr = Carbon::today()->toDateString();
        $todayAttendance = $allAttendances->first(
            fn (Attendance $a) => Carbon::parse($a->date)->toDateString() === $todayStr
        );

        // 5. Jurnal & Foto Dokumentasi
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

        // Tambah bulan dari jurnal ke daftar bulan jika belum ada
        $journalMonths = $allJournals->map(fn (Journal $j) => Carbon::parse($j->date)->format('Y-m'));
        $availableMonths = $availableMonths->merge($journalMonths)->unique()->sortDesc()->values();

        $filteredJournals = $allJournals->filter(function (Journal $j) use ($monthFilter, $journalStatusFilter) {
            if ($monthFilter !== '' && Carbon::parse($j->date)->format('Y-m') !== $monthFilter) {
                return false;
            }
            if ($journalStatusFilter !== '' && $journalStatusFilter !== 'all') {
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

        // 6. Permohonan Izin / Sakit / Dinas Luar
        $attendanceRequests = empty($targetPlacementIds)
            ? collect()
            : AttendanceRequest::whereIn('student_pkl_id', $targetPlacementIds)
                ->with(['reviewer', 'studentPkl.company'])
                ->orderByDesc('start_date')
                ->orderByDesc('id')
                ->get();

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
        $recentStrip = $this->buildRecentStrip($allAttendances, 14);

        return [
            'student' => $student,
            'placements' => $placements,
            'activePlacement' => $activePlacement,
            'selectedPlacement' => $selectedPlacement,
            'activeWorkGroupName' => $activeWorkGroupName,
            'todayAttendance' => $todayAttendance,
            'attendanceStats' => $attendanceStats,
            'attendances' => $filteredAttendances,
            'allAttendancesCount' => $allAttendances->count(),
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
     * Hitung statistik kehadiran lengkap termasuk kelengkapan foto dan pelanggaran radius.
     *
     * @return array<string, int|float|null>
     */
    protected function computeAttendanceStats(Collection $attendances, ?StudentPkl $referencePlacement): array
    {
        $hadir = $attendances->where('status', 'hadir')->count();
        $terlambat = $attendances->where('status', 'terlambat')->count();
        $dinasLuar = $attendances->where('status', 'dinas_luar')->count();
        $luarKantor = $attendances->where('status', 'luar_kantor')->count();
        $izin = $attendances->where('status', 'izin')->count();
        $sakit = $attendances->where('status', 'sakit')->count();
        $alfa = $attendances->where('status', 'alfa')->count();
        $total = $attendances->count();

        $presentTotal = $hadir + $terlambat + $dinasLuar + $luarKantor;
        $checkinPhotos = $attendances->filter(fn (Attendance $a) => ! empty($a->checkin_photo_path))->count();
        $checkoutPhotos = $attendances->filter(fn (Attendance $a) => ! empty($a->checkout_photo_path))->count();
        $missingCheckout = $attendances->filter(
            fn (Attendance $a) => $a->isPresentForJournal() && empty($a->checkout_time)
        )->count();
        $outsideRadius = $attendances->filter(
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
                $placementAtts = $attendances->where('student_pkl_id', $referencePlacement->id);
                $summary = $this->scheduleService->computeAttendanceSummary(
                    $referencePlacement,
                    $placementAtts,
                    $start,
                    $rangeEnd
                );
                $scheduledDays = $summary['denominator_days'] ?? null;
                if (($summary['attendance_rate'] ?? null) !== null && $attendances->pluck('student_pkl_id')->unique()->count() <= 1) {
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
            'scheduled_days' => $scheduledDays,
            'rate' => $rate,
            'checkin_photos' => $checkinPhotos,
            'checkout_photos' => $checkoutPhotos,
            'missing_checkout' => $missingCheckout,
            'outside_radius' => $outsideRadius,
        ];
    }

    /**
     * Strip 14 hari terakhir untuk indikator visual cepat kedisiplinan siswa.
     *
     * @return Collection<int, array<string, mixed>>
     */
    protected function buildRecentStrip(Collection $attendances, int $days = 14): Collection
    {
        $byDate = $attendances->keyBy(fn (Attendance $a) => Carbon::parse($a->date)->toDateString());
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
                'status' => $att?->status,
                'attendance' => $att,
            ]);
        }

        return $strip;
    }

    /**
     * Bangun payload JSON standar untuk komponen x-attendance-detail-modal.
     *
     * @return array<string, mixed>
     */
    public static function buildAttendanceModalPayload(Attendance $att, Student $student): array
    {
        $company = $att->studentPkl?->company;

        return [
            'studentName' => $student->user?->name ?? 'Siswa',
            'studentNisn' => $student->nisn ?? '-',
            'companyName' => $company?->name ?? '-',
            'date' => Carbon::parse($att->date)->isoFormat('dddd, D MMMM Y'),
            'checkinTime' => $att->checkin_time ? substr((string) $att->checkin_time, 0, 5) : null,
            'checkoutTime' => $att->checkout_time ? substr((string) $att->checkout_time, 0, 5) : null,
            'status' => $att->status,
            'photoUrl' => $att->checkin_photo_path ? $att->checkin_photo_url : null,
            'checkoutPhotoUrl' => $att->checkout_photo_path ? $att->checkout_photo_url : null,
            'isWithinRadius' => $att->is_within_radius,
            'isCheckoutWithinRadius' => $att->is_checkout_within_radius,
            'studentLat' => $att->checkin_lat !== null ? (float) $att->checkin_lat : null,
            'studentLng' => $att->checkin_lng !== null ? (float) $att->checkin_lng : null,
            'companyLat' => $company?->latitude !== null ? (float) $company->latitude : null,
            'companyLng' => $company?->longitude !== null ? (float) $company->longitude : null,
            'radiusMeters' => $company?->radius_meters ?? null,
            'notes' => $att->checkout_notes ?? '',
        ];
    }
}
