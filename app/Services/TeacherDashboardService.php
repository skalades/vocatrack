<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\IncidentReport;
use App\Models\Journal;
use App\Models\StudentPasswordResetRequest;
use App\Models\StudentPkl;
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;

class TeacherDashboardService
{
    public function __construct(
        protected AnnouncementService $announcementService,
        protected HolidayService $holidayService,
        protected SupervisionService $supervisionService,
        protected JournalService $journalService,
        protected StudentScheduleService $scheduleService
    ) {}

    /**
     * Bangun seluruh metrik analitik & antrean kerja untuk Dashboard Guru Pembimbing
     * menggunakan agregasi SQL teroptimasi (tanpa menghidrasi seluruh baris jurnal ke memori).
     *
     * @return array<string, mixed>
     */
    public function buildDashboardData(Teacher $teacher, User $user): array
    {
        $now = Carbon::now();
        $today = Carbon::today();
        $todayString = $today->toDateString();

        $studentPkls = StudentPkl::where('teacher_id', $teacher->id)
            ->with(['student.user', 'student.class.major', 'company', 'supervisor.user', 'assessment', 'pklPeriod'])
            ->get();

        $spklIds = $studentPkls->pluck('id');
        $totalStudents = $studentPkls->count();
        $companies = $studentPkls->pluck('company')->filter()->unique('id')->values();
        $totalCompanies = $companies->count();

        // ---------- Periode PKL aktif & progres waktu ----------
        $activePeriod = $studentPkls->pluck('pklPeriod')->filter()->unique('id')
            ->sortByDesc(fn ($p) => $p->is_active)->first();
        $periodProgress = null;
        if ($activePeriod && $activePeriod->start_date && $activePeriod->end_date) {
            $totalDays = max(1, $activePeriod->start_date->diffInDays($activePeriod->end_date) + 1);
            $elapsed = $today->lt($activePeriod->start_date) ? 0
                : min($totalDays, $activePeriod->start_date->diffInDays($today) + 1);
            $periodProgress = [
                'name' => $activePeriod->name,
                'start' => $activePeriod->start_date,
                'end' => $activePeriod->end_date,
                'day' => $elapsed,
                'total' => $totalDays,
                'percent' => (int) round($elapsed / $totalDays * 100),
                'remaining' => max(0, $totalDays - $elapsed),
            ];
        }

        // ---------- Presensi hari ini (status per siswa) ----------
        $todayAttendances = Attendance::whereIn('student_pkl_id', $spklIds)
            ->whereDate('date', $todayString)
            ->get()
            ->keyBy('student_pkl_id');

        $todayApprovedRequests = AttendanceRequest::whereIn('student_pkl_id', $spklIds)
            ->whereIn('status', ['pending', 'approved'])
            ->whereDate('start_date', '<=', $todayString)
            ->whereDate('end_date', '>=', $todayString)
            ->get()
            ->groupBy('student_pkl_id');

        $isSchoolHoliday = $user->school_id ? $this->holidayService->isHoliday($user->school_id, $today) : false;
        $schedulePreload = $this->scheduleService->preloadForPlacements($studentPkls, $today);
        $todayRows = collect();

        foreach ($studentPkls as $sp) {
            $att = $todayAttendances->get($sp->id);
            $company = $sp->company;
            $schedule = $company
                ? $this->scheduleService->resolveDaySchedule($sp, $today, [
                    'is_school_holiday' => $isSchoolHoliday,
                    'assignments' => $schedulePreload['assignments_by_spkl']->get($sp->id, collect()),
                    'overrides' => $schedulePreload['overrides_by_company']->get($company->id, collect()),
                ])
                : null;
            $isWorkDay = $schedule['is_work_day'] ?? true;
            $isEffectiveHoliday = $schedule['is_effective_holiday'] ?? $isSchoolHoliday;
            $hours = ($att && $att->hasShiftSnapshot())
                ? $att->shift_work_hours_snapshot
                : ($schedule['work_hours'] ?? null);
            $isFlexibleCompany = (bool) ($company?->isFlexibleShiftEnabled() ?? false);
            $skipAutoAlfa = (bool) ($company?->shouldSkipAutoAlfa() ?? false);

            $leaveReq = optional($todayApprovedRequests->get($sp->id))->first(
                fn (AttendanceRequest $r) => in_array($r->type, AttendanceRequest::LEAVE_TYPES, true)
            );

            $state = 'belum';
            if ($att && (! $att->isFieldDuty() || ! empty($att->checkin_time) || $att->isCheckinOverridden())) {
                $state = $att->status;
            } elseif ($sp->status !== 'active' || ! $sp->coversDate($today) || ($company && ! $company->is_pkl_started)) {
                $state = 'belum_mulai';
            } elseif ($isEffectiveHoliday) {
                $state = 'libur';
            } elseif (! $isWorkDay) {
                $state = 'libur_dudi';
            } elseif ($leaveReq) {
                $state = $leaveReq->status === 'approved' ? $leaveReq->type : 'pengajuan';
            } elseif ($skipAutoAlfa || $isFlexibleCompany) {
                $state = 'belum';
            } elseif ($hours && empty($schedule['is_cross_day']) && $now->format('H:i:s') > ($hours['checkin_late'] ?? '08:00:00')) {
                $state = 'belum_telat';
            }

            $todayRows->push([
                'spkl' => $sp,
                'attendance' => $att,
                'state' => $state,
                'hours' => $hours,
                'flagged' => $att && ($att->is_mock_detected || $att->is_within_radius === false),
            ]);
        }

        $presentStates = ['hadir', 'terlambat', 'dinas_luar', 'luar_kantor'];
        $todaySummary = [
            'hadir' => $todayRows->where('state', 'hadir')->count(),
            'terlambat' => $todayRows->where('state', 'terlambat')->count(),
            'tugas' => $todayRows->whereIn('state', ['dinas_luar', 'luar_kantor'])->count(),
            'izin_sakit' => $todayRows->whereIn('state', ['izin', 'sakit', 'pengajuan'])->count(),
            'alfa' => $todayRows->where('state', 'alfa')->count(),
            'belum' => $todayRows->whereIn('state', ['belum', 'belum_telat'])->count(),
            'belum_telat' => $todayRows->where('state', 'belum_telat')->count(),
            'libur' => $todayRows->whereIn('state', ['libur', 'libur_dudi'])->count(),
            'belum_mulai' => $todayRows->where('state', 'belum_mulai')->count(),
        ];
        $todayPresentCount = $todayRows->whereIn('state', $presentStates)->count();
        $todayLateCount = $todaySummary['terlambat'];
        $exemptCount = $todaySummary['libur'] + $todaySummary['belum_mulai'];
        $expectedToday = max(0, $totalStudents - $exemptCount);

        $checkedOutCount = $todayRows->filter(function ($r) use ($presentStates) {
            if (! in_array($r['state'], $presentStates, true)) {
                return false;
            }
            $t = $r['attendance']?->checkout_time;

            return ! empty($t) && $t !== '00:00:00';
        })->count();
        $stillAtOfficeCount = max(0, $todayPresentCount - $checkedOutCount);
        $belumMasukCount = $todaySummary['belum'];
        $belumMulaiCount = $todaySummary['belum_mulai'];

        $stateOrder = ['belum_telat' => 0, 'alfa' => 1, 'pengajuan' => 2, 'terlambat' => 3, 'belum' => 4, 'belum_mulai' => 7];
        $todayRows = $todayRows->sortBy(fn ($r) => ($r['flagged'] ? -1 : ($stateOrder[$r['state']] ?? 5)))->values();

        // ---------- Peringatan lokasi (7 hari terakhir) ----------
        $flaggedAttendances = Attendance::whereIn('student_pkl_id', $spklIds)
            ->whereDate('date', '>=', $today->copy()->subDays(6)->toDateString())
            ->where(fn ($q) => $q->where('is_mock_detected', true)->orWhere('is_within_radius', false))
            ->with(['studentPkl.student.user', 'studentPkl.company'])
            ->orderByDesc('date')
            ->take(5)
            ->get();
        $flaggedTodayCount = $todayRows->where('flagged', true)->count();

        // ---------- Tren kehadiran 7 hari ----------
        $trendRaw = Attendance::whereIn('student_pkl_id', $spklIds)
            ->whereDate('date', '>=', $today->copy()->subDays(6)->toDateString())
            ->selectRaw('DATE(date) as d, status, COUNT(*) as c')
            ->groupBy('d', 'status')
            ->get()
            ->groupBy('d');
        $attendanceTrend = collect(range(6, 0))->map(function ($i) use ($today, $trendRaw) {
            $date = $today->copy()->subDays($i);
            $rows = $trendRaw->get($date->toDateString(), collect());
            $sum = fn (array $st) => (int) $rows->whereIn('status', $st)->sum('c');

            return [
                'date' => $date,
                'hadir' => $sum(['hadir', 'dinas_luar', 'luar_kantor']),
                'terlambat' => $sum(['terlambat']),
                'izin' => $sum(['izin', 'sakit']),
                'alfa' => $sum(['alfa']),
            ];
        });

        // ---------- Statistik per siswa ----------
        $allStudentAttendances = Attendance::whereIn('student_pkl_id', $spklIds)
            ->select(['student_pkl_id', 'date', 'status'])
            ->get()
            ->groupBy('student_pkl_id');
        $minStartDate = $studentPkls->map(fn ($sp) => $sp->effective_start_date)->filter()->min() ?? $today->copy()->startOfMonth();
        $rangePreload = $this->scheduleService->preloadForRange($studentPkls, $minStartDate->copy()->startOfDay(), $today->copy()->startOfDay());

        $journalStats = Journal::whereIn('student_pkl_id', $spklIds)
            ->selectRaw('student_pkl_id, status, COUNT(*) as c, MAX(date) as last_date')
            ->groupBy('student_pkl_id', 'status')
            ->get()
            ->groupBy('student_pkl_id');
        $lastCheckins = Attendance::whereIn('student_pkl_id', $spklIds)
            ->whereNotNull('checkin_time')
            ->selectRaw('student_pkl_id, MAX(date) as last_date')
            ->groupBy('student_pkl_id')
            ->pluck('last_date', 'student_pkl_id');
        $openIncidentsBySpkl = IncidentReport::whereIn('student_pkl_id', $spklIds)
            ->whereIn('status', ['submitted', 'in_progress'])
            ->selectRaw('student_pkl_id, COUNT(*) as c')
            ->groupBy('student_pkl_id')
            ->pluck('c', 'student_pkl_id');

        $studentInsights = $studentPkls->map(function ($sp) use ($allStudentAttendances, $rangePreload, $journalStats, $lastCheckins, $openIncidentsBySpkl, $presentStates, $today, $todayRows) {
            $attRecords = $allStudentAttendances->get($sp->id, collect());
            $jr = $journalStats->get($sp->id, collect());
            $attCount = fn (array $st) => (int) $attRecords->whereIn('status', $st)->count();
            $jrCount = fn (array $st) => (int) $jr->whereIn('status', $st)->sum('c');

            $rangeStart = ($sp->effective_start_date ?? $today->copy()->startOfMonth())->copy()->startOfDay();
            $summary = $this->scheduleService->computeAttendanceSummary(
                $sp,
                $attRecords,
                $rangeStart->gt($today) ? $today->copy()->startOfDay() : $rangeStart,
                $today->copy()->startOfDay(),
                $rangePreload
            );
            $present = $attCount($presentStates);
            $lastJournal = $jr->max('last_date');
            $daysSinceJournal = $lastJournal ? Carbon::parse($lastJournal)->diffInDays($today) : null;
            $journalTotal = $jrCount(['draft', 'submitted', 'review_guru', 'revision', 'approved']);
            $assessment = $sp->assessment;

            $isPklStarted = (bool) ($sp->company?->is_pkl_started ?? false);
            $warnings = [];
            if ($attCount(['alfa']) >= 3) {
                $warnings[] = $attCount(['alfa']).'x alfa';
            }
            if ($isPklStarted) {
                if ($journalTotal === 0) {
                    $warnings[] = 'belum ada jurnal';
                } elseif ($daysSinceJournal !== null && $daysSinceJournal > 3) {
                    $warnings[] = 'jurnal '.$daysSinceJournal.' hari kosong';
                }
            }
            if ($openIncidentsBySpkl->get($sp->id)) {
                $warnings[] = 'kendala terbuka';
            }

            $requiresIndustryApproval = (bool) ($sp->company?->requires_industry_approval ?? false);

            return [
                'spkl' => $sp,
                'today' => $todayRows->firstWhere('spkl.id', $sp->id),
                'attendance_rate' => $summary['attendance_rate'],
                'scheduled_days' => $summary['denominator_days'],
                'present' => $present,
                'late' => $attCount(['terlambat']),
                'leave' => $attCount(['izin', 'sakit']),
                'alfa' => $attCount(['alfa']),
                'last_checkin' => $lastCheckins->get($sp->id) ? Carbon::parse($lastCheckins->get($sp->id)) : null,
                'journal_total' => $journalTotal,
                'journal_approved' => $jrCount(['approved']),
                'journal_review_guru' => $jrCount(['review_guru']) + (! $requiresIndustryApproval ? $jrCount(['submitted']) : 0),
                'journal_at_dudi' => $requiresIndustryApproval ? $jrCount(['submitted']) : 0,
                'journal_revision' => $jrCount(['revision']),
                'days_since_journal' => $daysSinceJournal,
                'teacher_scored' => $assessment && $assessment->score_teacher_report !== null,
                'dudi_scored' => $assessment && $assessment->score_dudi_technical !== null,
                'final_score' => $assessment?->final_score,
                'open_incidents' => (int) $openIncidentsBySpkl->get($sp->id, 0),
                'warnings' => $warnings,
            ];
        })->sortByDesc(fn ($s) => count($s['warnings']))->values();

        $ratedStudents = $studentInsights->whereNotNull('attendance_rate');
        $avgAttendanceRate = $ratedStudents->count() ? (int) round($ratedStudents->avg('attendance_rate')) : null;
        $studentsNeedAttention = $studentInsights->filter(fn ($s) => count($s['warnings']) > 0)->count();

        // ---------- Antrean verifikasi ----------
        $pendingRequestsList = AttendanceRequest::whereIn('student_pkl_id', $spklIds)
            ->forTeacherReview()
            ->where('status', 'pending')
            ->with(['studentPkl.student.user', 'studentPkl.company'])
            ->oldest()
            ->take(4)
            ->get();
        $pendingRequests = AttendanceRequest::whereIn('student_pkl_id', $spklIds)
            ->forTeacherReview()
            ->where('status', 'pending')
            ->count();

        $pendingJournalsBase = Journal::whereIn('student_pkl_id', $spklIds)
            ->where(function ($q) {
                $q->where('status', 'review_guru')
                    ->orWhere(function ($sub) {
                        $sub->where('status', 'submitted')
                            ->whereHas('studentPkl.company', fn ($c) => $c->where('requires_industry_approval', false));
                    });
            });

        $pendingJournalsList = (clone $pendingJournalsBase)
            ->with(['studentPkl.student.user', 'studentPkl.company'])
            ->oldest('date')
            ->take(4)
            ->get();
        $pendingJournals = (clone $pendingJournalsBase)->count();

        // Jurnal tertahan di DU/DI > 2 hari
        $stuckAtDudi = Journal::whereIn('student_pkl_id', $spklIds)
            ->where('status', 'submitted')
            ->whereHas('studentPkl.company', fn ($c) => $c->where('requires_industry_approval', true))
            ->where('updated_at', '<', $now->copy()->subDays(2))
            ->with(['studentPkl.company', 'studentPkl.supervisor.user'])
            ->get()
            ->groupBy(fn ($j) => $j->studentPkl->company_id)
            ->map(fn ($group) => [
                'company' => $group->first()->studentPkl->company,
                'supervisor' => $group->first()->studentPkl->supervisor?->user?->name,
                'count' => $group->count(),
                'oldest' => $group->min('date'),
            ])
            ->values();

        // ---------- Kendala & SOS ----------
        $openIncidentsBase = IncidentReport::whereIn('student_pkl_id', $spklIds)
            ->whereIn('status', ['submitted', 'in_progress']);

        $openIncidents = (clone $openIncidentsBase)
            ->with(['studentPkl.student.user', 'studentPkl.company'])
            ->orderByRaw("CASE WHEN urgency = 'critical' THEN 1 WHEN urgency = 'high' THEN 2 WHEN urgency = 'medium' THEN 3 ELSE 4 END")
            ->latest()
            ->take(4)
            ->get();
        $openIncidentsCount = (clone $openIncidentsBase)->count();
        $criticalIncidentsCount = (clone $openIncidentsBase)->where('urgency', 'critical')->count();

        // ---------- Supervisi 2x Monitoring per DU/DI ----------
        $supervisionData = $this->supervisionService->getDashboardProgressForTeacher($teacher, $companies, $studentPkls);
        $supervisionStages = $supervisionData['supervisionStages'];
        $supervisionProgress = $supervisionData['supervisionProgress'];
        $supervisionDone = $supervisionData['supervisionDone'];
        $supervisionTarget = $supervisionData['supervisionTarget'];

        // ---------- Penilaian ----------
        $teacherScoredCount = $studentInsights->where('teacher_scored', true)->count();
        $finalScores = $studentInsights->pluck('final_score')->filter();
        $avgFinalScore = $finalScores->count() ? round($finalScores->avg(), 1) : null;

        $recentAnnouncements = $this->announcementService->getLatestForUser($user, null);
        $unreadAnnouncements = $this->announcementService->getUnreadPopupPayloadsForUser($user);

        $pendingResetRequests = StudentPasswordResetRequest::where('teacher_id', $teacher->id)
            ->where('status', 'pending')
            ->with('student.user')
            ->latest()
            ->get();

        $missingJournalToday = $this->journalService->getTodayMissingJournalSummary(
            $spklIds,
            $today,
            $user->school_id ? (int) $user->school_id : null,
            8
        );

        return compact(
            'teacher',
            'totalStudents',
            'totalCompanies',
            'periodProgress',
            'isSchoolHoliday',
            'todayRows',
            'todaySummary',
            'todayPresentCount',
            'todayLateCount',
            'expectedToday',
            'checkedOutCount',
            'stillAtOfficeCount',
            'belumMasukCount',
            'belumMulaiCount',
            'flaggedAttendances',
            'flaggedTodayCount',
            'attendanceTrend',
            'studentInsights',
            'avgAttendanceRate',
            'studentsNeedAttention',
            'pendingRequests',
            'pendingRequestsList',
            'pendingJournals',
            'pendingJournalsList',
            'stuckAtDudi',
            'openIncidents',
            'openIncidentsCount',
            'criticalIncidentsCount',
            'supervisionStages',
            'supervisionProgress',
            'supervisionDone',
            'supervisionTarget',
            'teacherScoredCount',
            'avgFinalScore',
            'studentPkls',
            'recentAnnouncements',
            'unreadAnnouncements',
            'pendingResetRequests',
            'missingJournalToday'
        );
    }
}
