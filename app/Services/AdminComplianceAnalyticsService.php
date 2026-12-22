<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceEscalation;
use App\Models\AttendanceRequest;
use App\Models\Company;
use App\Models\IncidentReport;
use App\Models\Journal;
use App\Models\JournalApproval;
use App\Models\PklPeriod;
use App\Models\SchoolClass;
use App\Models\StudentPkl;
use App\Models\SupervisionAssignmentStudent;
use App\Models\SupervisionVisit;
use App\Models\Teacher;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class AdminComplianceAnalyticsService
{
    protected const PRESENT_STATUSES = ['hadir', 'terlambat', 'dinas_luar', 'luar_kantor'];

    protected const PHYSICAL_STATUSES = ['hadir', 'terlambat'];

    protected const LEAVE_STATUSES = ['izin', 'sakit'];

    public function __construct(
        protected StudentScheduleService $scheduleService
    ) {}

    /**
     * Bangun seluruh dataset analitik kepatuhan kelas, jadwal efektif perusahaan,
     * kinerja guru pembimbing (patuh vs pasif), tren harian, dan siswa berisiko.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getAnalytics(int $schoolId, array $filters = []): array
    {
        $fpParts = [
            Attendance::where('school_id', $schoolId)->max('updated_at'),
            Attendance::where('school_id', $schoolId)->count(),
            Journal::where('school_id', $schoolId)->max('updated_at'),
            Journal::where('school_id', $schoolId)->count(),
            StudentPkl::where('school_id', $schoolId)->max('updated_at'),
            AttendanceRequest::where('school_id', $schoolId)->max('updated_at'),
            SupervisionVisit::where('school_id', $schoolId)->max('updated_at'),
            IncidentReport::where('school_id', $schoolId)->max('updated_at'),
        ];
        $cacheKey = 'admin_compliance_analytics_'.$schoolId.'_'.md5(json_encode([$fpParts, $filters]));

        return Cache::remember($cacheKey, 120, function () use ($schoolId, $filters) {
            return $this->computeAnalytics($schoolId, $filters);
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    protected function computeAnalytics(int $schoolId, array $filters = []): array
    {
        $periods = PklPeriod::where('school_id', $schoolId)
            ->orderByDesc('is_active')
            ->orderByDesc('start_date')
            ->get();

        $selectedPeriod = $this->resolveSelectedPeriod($periods, $filters['pkl_period_id'] ?? null);
        $window = $this->resolveDateWindow($filters, $selectedPeriod);

        $majorId = (! empty($filters['major_id']) && $filters['major_id'] !== 'all')
            ? (int) $filters['major_id']
            : null;
        $teacherStatusFilter = (string) ($filters['teacher_status'] ?? 'all');

        $placements = $this->loadPlacements($schoolId, $selectedPeriod?->id, $filters['pkl_period_id'] ?? null, $majorId);
        $evaluated = $this->evaluatePlacements($placements, $window['start'], $window['end']);

        $classes = $this->buildClassAnalytics($schoolId, $majorId, $evaluated['placements']);
        $companies = $this->buildCompanyAnalytics($schoolId, $evaluated['placements'], $selectedPeriod?->id);
        $teachers = $this->buildTeacherAnalytics(
            $schoolId,
            $evaluated['placements'],
            $window['start'],
            $window['end'],
            $selectedPeriod?->id,
            $filters['pkl_period_id'] ?? null,
            $majorId
        );

        $filteredTeachers = $teacherStatusFilter !== 'all'
            ? $teachers->where('status', $teacherStatusFilter)->values()
            : $teachers;

        $summary = $this->buildHeadlineSummary($evaluated['placements'], $classes, $companies, $teachers);

        return [
            'periods' => $periods,
            'selected_period' => $selectedPeriod,
            'selected_period_param' => ($filters['pkl_period_id'] ?? null) === 'all'
                ? 'all'
                : ($selectedPeriod?->id ?? 'all'),
            'major_id' => $majorId,
            'teacher_status' => $teacherStatusFilter,
            'window' => $window,
            'summary' => $summary,
            'classes' => $classes,
            'companies' => $companies,
            'teachers' => $filteredTeachers,
            'all_teachers' => $teachers,
            'top_compliant_teachers' => $teachers->where('status', 'patuh')->take(5)->values(),
            'passive_teachers' => $teachers->whereIn('status', ['pasif', 'cukup'])
                ->sortBy([
                    fn (array $a, array $b) => ($a['status'] === 'pasif' ? 0 : 1) <=> ($b['status'] === 'pasif' ? 0 : 1),
                    fn (array $a, array $b) => $a['score'] <=> $b['score'],
                ])
                ->take(5)
                ->values(),
            'daily_trend' => $evaluated['daily_trend'],
            'students_at_risk' => $evaluated['placements']
                ->filter(fn (array $row) => $row['is_started'] && $row['effective_work_days'] > 0 && ($row['alfa_count'] > 0 || ($row['compliance_score'] ?? 100) < 75))
                ->sortBy([
                    fn (array $a, array $b) => $b['alfa_count'] <=> $a['alfa_count'],
                    fn (array $a, array $b) => ($a['compliance_score'] ?? 100) <=> ($b['compliance_score'] ?? 100),
                ])
                ->take(10)
                ->values(),
        ];
    }

    protected function resolveSelectedPeriod(Collection $periods, mixed $periodParam): ?PklPeriod
    {
        if ($periodParam === 'all') {
            return null;
        }

        if (! empty($periodParam) && is_numeric($periodParam)) {
            return $periods->firstWhere('id', (int) $periodParam);
        }

        return $periods->firstWhere('is_active', true) ?? $periods->first();
    }

    /**
     * Tentukan rentang tanggal evaluasi yang dibatasi maksimal sampai hari ini.
     *
     * @param  array<string, mixed>  $filters
     * @return array{preset: string, start: Carbon, end: Carbon, start_str: string, end_str: string, total_days: int}
     */
    protected function resolveDateWindow(array $filters, ?PklPeriod $selectedPeriod): array
    {
        $today = Carbon::today();
        $preset = (string) ($filters['range_preset'] ?? '30d');

        if (! empty($filters['start_date']) && ! empty($filters['end_date']) && $preset === 'custom') {
            $start = Carbon::parse($filters['start_date'])->startOfDay();
            $end = Carbon::parse($filters['end_date'])->startOfDay();
        } else {
            $end = $today->copy();
            if ($selectedPeriod?->end_date && $selectedPeriod->end_date->lt($end)) {
                $end = $selectedPeriod->end_date->copy()->startOfDay();
            }

            $start = match ($preset) {
                '7d' => $end->copy()->subDays(6),
                '14d' => $end->copy()->subDays(13),
                'month' => $end->copy()->startOfMonth(),
                'period' => $selectedPeriod?->start_date
                    ? $selectedPeriod->start_date->copy()->startOfDay()
                    : $end->copy()->subDays(29),
                default => $end->copy()->subDays(29),
            };

            if ($selectedPeriod?->start_date && $start->lt($selectedPeriod->start_date) && $preset !== 'custom') {
                $start = $selectedPeriod->start_date->copy()->startOfDay();
            }
        }

        if ($end->gt($today)) {
            $end = $today->copy();
        }

        if ($start->gt($end)) {
            $start = $end->copy();
        }

        return [
            'preset' => $preset,
            'start' => $start,
            'end' => $end,
            'start_str' => $start->toDateString(),
            'end_str' => $end->toDateString(),
            'total_days' => $start->diffInDays($end) + 1,
        ];
    }

    protected function loadPlacements(int $schoolId, ?int $selectedPeriodId, mixed $rawPeriodParam, ?int $majorId): Collection
    {
        $query = StudentPkl::where('school_id', $schoolId)
            ->whereIn('status', ['active', 'completed'])
            ->whereHas('student', fn ($q) => $q->where('nis', 'not like', 'SIM-PKL-%'))
            ->with([
                'student.user',
                'student.class.major',
                'student.class.homeroomTeacher.user',
                'company',
                'teacher.user.profile',
                'pklPeriod',
            ]);

        if ($rawPeriodParam !== 'all' && $selectedPeriodId !== null) {
            $query->where('pkl_period_id', $selectedPeriodId);
        }

        if ($majorId !== null) {
            $query->whereHas('student.class', fn ($q) => $q->where('major_id', $majorId));
        }

        return $query->get();
    }

    /**
     * Evaluasi setiap penempatan siswa berdasarkan jadwal mulai PKL efektif perusahaan,
     * shift kerja, override jadwal, dan hari libur sekolah.
     *
     * @return array{placements: Collection<int, array<string, mixed>>, daily_trend: Collection<int, array<string, mixed>>}
     */
    protected function evaluatePlacements(Collection $placements, Carbon $rangeStart, Carbon $rangeEnd): array
    {
        $spklIds = $placements->pluck('id')->all();
        $startStr = $rangeStart->toDateString();
        $endStr = $rangeEnd->toDateString();

        $attendancesBySpkl = empty($spklIds)
            ? collect()
            : Attendance::whereIn('student_pkl_id', $spklIds)
                ->whereDate('date', '>=', $startStr)
                ->whereDate('date', '<=', $endStr)
                ->get()
                ->groupBy('student_pkl_id')
                ->map(fn (Collection $items) => $items->keyBy(fn (Attendance $a) => $a->date->toDateString()));

        $journalsBySpkl = empty($spklIds)
            ? collect()
            : Journal::whereIn('student_pkl_id', $spklIds)
                ->where('status', '!=', 'draft')
                ->whereDate('date', '>=', $startStr)
                ->whereDate('date', '<=', $endStr)
                ->select(['id', 'student_pkl_id', 'date', 'status'])
                ->get()
                ->groupBy('student_pkl_id')
                ->map(fn (Collection $items) => $items->keyBy(fn (Journal $j) => $j->date->toDateString()));

        $approvedLeavesBySpkl = empty($spklIds)
            ? collect()
            : AttendanceRequest::whereIn('student_pkl_id', $spklIds)
                ->where('status', 'approved')
                ->whereIn('type', self::LEAVE_STATUSES)
                ->whereDate('start_date', '<=', $endStr)
                ->whereDate('end_date', '>=', $startStr)
                ->get()
                ->groupBy('student_pkl_id');

        $rangePreload = $this->scheduleService->preloadForRange($placements, $rangeStart, $rangeEnd);
        $now = Carbon::now();
        $today = $now->copy()->startOfDay();

        $dailyBuckets = [];
        $cursorDay = $rangeStart->copy();
        while ($cursorDay->lte($rangeEnd)) {
            $dStr = $cursorDay->toDateString();
            $dailyBuckets[$dStr] = [
                'date' => $dStr,
                'label' => $cursorDay->isoFormat('dd, D MMM'),
                'expected' => 0,
                'present' => 0,
                'hadir' => 0,
                'terlambat' => 0,
                'alfa' => 0,
                'journal' => 0,
            ];
            $cursorDay->addDay();
        }

        $evaluated = $placements->map(function (StudentPkl $spkl) use (
            $rangeStart,
            $rangeEnd,
            $today,
            $now,
            $attendancesBySpkl,
            $journalsBySpkl,
            $approvedLeavesBySpkl,
            $rangePreload,
            &$dailyBuckets
        ) {
            $company = $spkl->company;
            $student = $spkl->student;
            $class = $student?->class;
            $isCompanyStarted = (bool) ($company?->is_pkl_started ?? false);
            $effectiveStart = $spkl->effective_start_date?->copy()->startOfDay();
            $effectiveEnd = $spkl->effective_end_date?->copy()->startOfDay();
            $isStarted = $isCompanyStarted
                && (! $effectiveStart || $effectiveStart->lte($rangeEnd))
                && (! $effectiveEnd || $effectiveEnd->gte($rangeStart));

            $attMap = $attendancesBySpkl->get($spkl->id, collect());
            $journalMap = $journalsBySpkl->get($spkl->id, collect());
            $leaveRequests = $approvedLeavesBySpkl->get($spkl->id, collect());
            $assignments = $rangePreload['assignments_by_spkl']->get($spkl->id, collect());

            $effectiveWorkDays = 0;
            $leaveDays = 0;
            $presentCount = 0;
            $hadirCount = 0;
            $terlambatCount = 0;
            $dinasCount = 0;
            $alfaCount = 0;
            $physicalPresentCount = 0;
            $checkoutDoneCount = 0;
            $journalFilledCount = 0;

            if ($isStarted) {
                $evalStart = ($effectiveStart && $effectiveStart->gt($rangeStart)) ? $effectiveStart->copy() : $rangeStart->copy();
                $evalEnd = ($effectiveEnd && $effectiveEnd->lt($rangeEnd)) ? $effectiveEnd->copy() : $rangeEnd->copy();

                if ($evalStart->lte($evalEnd)) {
                    $cursor = $evalStart->copy();
                    while ($cursor->lte($evalEnd)) {
                        $dateStr = $cursor->toDateString();
                        $holiday = $rangePreload['holidays_by_school_date']->get($spkl->school_id.':'.$dateStr);
                        $overrides = $spkl->company_id
                            ? $rangePreload['overrides_by_company_date']->get($spkl->company_id.':'.$dateStr, collect())
                            : collect();

                        $daySchedule = $this->scheduleService->resolveDaySchedule($spkl, $cursor, [
                            'is_school_holiday' => $holiday !== null,
                            'holiday_title' => $holiday?->title,
                            'assignments' => $assignments,
                            'overrides' => $overrides,
                        ]);

                        /** @var Attendance|null $att */
                        $att = $attMap->get($dateStr);
                        /** @var Journal|null $journal */
                        $journal = $journalMap->get($dateStr);
                        $skipAutoAlfa = (bool) ($company?->shouldSkipAutoAlfa() ?? false);

                        if ($daySchedule['is_work_day'] || $att !== null) {
                            $isCountableDay = $cursor->lt($today) || (
                                $cursor->equalTo($today) && (
                                    $att !== null
                                    || $journal !== null
                                    || (! $skipAutoAlfa && ! $daySchedule['is_cross_day'] && $now->gte(
                                        $this->scheduleService->computeShiftWindow($cursor, $daySchedule['work_hours'])['alfa']
                                    ))
                                )
                            );

                            if ($isCountableDay) {
                                $hasApprovedLeave = $this->hasApprovedLeaveOnDate($att, $leaveRequests, $cursor);
                                if ($hasApprovedLeave) {
                                    $leaveDays++;
                                } elseif ($att === null && $skipAutoAlfa) {
                                    // Mode Shift Fleksibel + Tunda Auto-Alfa: hari tanpa catatan presensi dianggap libur acak
                                } else {
                                    $effectiveWorkDays++;
                                    $dailyBuckets[$dateStr]['expected']++;

                                    if ($att && in_array($att->status, self::PRESENT_STATUSES, true)) {
                                        $presentCount++;
                                        $dailyBuckets[$dateStr]['present']++;

                                        if ($att->status === 'hadir') {
                                            $hadirCount++;
                                            $physicalPresentCount++;
                                            $dailyBuckets[$dateStr]['hadir']++;
                                        } elseif ($att->status === 'terlambat') {
                                            $terlambatCount++;
                                            $physicalPresentCount++;
                                            $dailyBuckets[$dateStr]['terlambat']++;
                                        } else {
                                            $dinasCount++;
                                            if (! empty($att->checkin_time)) {
                                                $physicalPresentCount++;
                                            }
                                        }

                                        if ((in_array($att->status, self::PHYSICAL_STATUSES, true) || ! empty($att->checkin_time))
                                            && ! empty($att->checkout_time)
                                            && $att->checkout_time !== '00:00:00') {
                                            $checkoutDoneCount++;
                                        }
                                    } else {
                                        $alfaCount++;
                                        $dailyBuckets[$dateStr]['alfa']++;
                                    }

                                    if ($journal !== null) {
                                        $journalFilledCount++;
                                        $dailyBuckets[$dateStr]['journal']++;
                                    }
                                }
                            }
                        }

                        $cursor->addDay();
                    }
                }
            }

            $attendanceRate = $effectiveWorkDays > 0 ? round(($presentCount / $effectiveWorkDays) * 100, 1) : null;
            $punctualityRate = $physicalPresentCount > 0 ? round(($hadirCount / $physicalPresentCount) * 100, 1) : null;
            $checkoutRate = $physicalPresentCount > 0 ? round(($checkoutDoneCount / $physicalPresentCount) * 100, 1) : null;
            $journalRate = $effectiveWorkDays > 0 ? round(($journalFilledCount / $effectiveWorkDays) * 100, 1) : null;

            $complianceScore = $this->computeComplianceScore($attendanceRate, $punctualityRate, $journalRate, $checkoutRate);

            return [
                'spkl_id' => $spkl->id,
                'student_id' => $spkl->student_id,
                'student_name' => $student?->user?->name ?? 'Siswa',
                'student_nisn' => $student?->nisn ?? '-',
                'class_id' => $class?->id,
                'class_name' => $class?->name ?? 'Tanpa Kelas',
                'major_id' => $class?->major_id,
                'major_name' => $class?->major?->name ?? '-',
                'major_code' => $class?->major?->code ?? '-',
                'company_id' => $company?->id,
                'company_name' => $company?->name ?? '-',
                'company_work_days' => $company?->work_days_label ?? '-',
                'company_requires_industry_approval' => (bool) ($company?->requires_industry_approval ?? true),
                'teacher_id' => $spkl->teacher_id,
                'teacher_name' => $spkl->teacher?->user?->name ?? 'Belum Ditugaskan',
                'is_started' => $isStarted,
                'effective_start_date' => $effectiveStart?->toDateString(),
                'effective_end_date' => $effectiveEnd?->toDateString(),
                'effective_work_days' => $effectiveWorkDays,
                'leave_days' => $leaveDays,
                'present_count' => $presentCount,
                'hadir_count' => $hadirCount,
                'terlambat_count' => $terlambatCount,
                'dinas_count' => $dinasCount,
                'alfa_count' => $alfaCount,
                'physical_present_count' => $physicalPresentCount,
                'checkout_done_count' => $checkoutDoneCount,
                'journal_filled_count' => $journalFilledCount,
                'attendance_rate' => $attendanceRate,
                'punctuality_rate' => $punctualityRate,
                'checkout_rate' => $checkoutRate,
                'journal_rate' => $journalRate,
                'compliance_score' => $complianceScore,
            ];
        });

        $dailyTrend = collect(array_values($dailyBuckets))->map(function (array $day) {
            $expected = $day['expected'];
            $day['attendance_rate'] = $expected > 0 ? round(($day['present'] / $expected) * 100, 1) : null;
            $day['journal_rate'] = $expected > 0 ? round(($day['journal'] / $expected) * 100, 1) : null;

            return $day;
        });

        return [
            'placements' => $evaluated,
            'daily_trend' => $dailyTrend,
        ];
    }

    protected function hasApprovedLeaveOnDate(?Attendance $att, Collection $leaveRequests, Carbon $cursor): bool
    {
        if ($att && in_array($att->status, self::LEAVE_STATUSES, true)) {
            return true;
        }

        if ($att !== null) {
            return false;
        }

        return $leaveRequests->contains(function (AttendanceRequest $req) use ($cursor) {
            $start = $req->start_date?->copy()->startOfDay();
            $end = $req->end_date?->copy()->startOfDay();

            return $start && $end && $cursor->betweenIncluded($start, $end);
        });
    }

    /**
     * Hitung skor kepatuhan komposit (0-100):
     * 40% Kehadiran Efektif + 25% Ketepatan Waktu + 25% Jurnal Harian + 10% Absen Pulang.
     */
    protected function computeComplianceScore(
        ?float $attendanceRate,
        ?float $punctualityRate,
        ?float $journalRate,
        ?float $checkoutRate
    ): ?float {
        if ($attendanceRate === null || $journalRate === null) {
            return null;
        }

        $effectivePunctuality = $punctualityRate ?? $attendanceRate;
        $effectiveCheckout = $checkoutRate ?? $attendanceRate;

        return round(
            (0.40 * $attendanceRate)
            + (0.25 * $effectivePunctuality)
            + (0.25 * $journalRate)
            + (0.10 * $effectiveCheckout),
            1
        );
    }

    /**
     * Agregasi peringkat kepatuhan per kelas (mempertimbangkan mulai efektif PKL per perusahaan).
     *
     * @return Collection<int, array<string, mixed>>
     */
    protected function buildClassAnalytics(int $schoolId, ?int $majorId, Collection $evaluatedPlacements): Collection
    {
        $classes = SchoolClass::where('school_id', $schoolId)
            ->when($majorId !== null, fn ($q) => $q->where('major_id', $majorId))
            ->with(['major', 'homeroomTeacher.user'])
            ->orderBy('name')
            ->get();

        $grouped = $evaluatedPlacements->groupBy('class_id');

        return $classes->map(function (SchoolClass $schoolClass) use ($grouped) {
            $rows = $grouped->get($schoolClass->id, collect());
            $startedRows = $rows->where('is_started', true);

            $effectiveWorkDays = (int) $startedRows->sum('effective_work_days');
            $presentCount = (int) $startedRows->sum('present_count');
            $hadirCount = (int) $startedRows->sum('hadir_count');
            $terlambatCount = (int) $startedRows->sum('terlambat_count');
            $alfaCount = (int) $startedRows->sum('alfa_count');
            $leaveCount = (int) $startedRows->sum('leave_days');
            $physicalPresentCount = (int) $startedRows->sum('physical_present_count');
            $checkoutDoneCount = (int) $startedRows->sum('checkout_done_count');
            $journalFilledCount = (int) $startedRows->sum('journal_filled_count');

            $attendanceRate = $effectiveWorkDays > 0 ? round(($presentCount / $effectiveWorkDays) * 100, 1) : null;
            $punctualityRate = $physicalPresentCount > 0 ? round(($hadirCount / $physicalPresentCount) * 100, 1) : null;
            $checkoutRate = $physicalPresentCount > 0 ? round(($checkoutDoneCount / $physicalPresentCount) * 100, 1) : null;
            $journalRate = $effectiveWorkDays > 0 ? round(($journalFilledCount / $effectiveWorkDays) * 100, 1) : null;
            $complianceScore = $this->computeComplianceScore($attendanceRate, $punctualityRate, $journalRate, $checkoutRate);

            $effectiveDates = $rows->pluck('effective_start_date')->filter()->sort()->values();
            $companyCount = $rows->pluck('company_id')->filter()->unique()->count();
            $startedCompanyCount = $startedRows->pluck('company_id')->filter()->unique()->count();

            $tier = match (true) {
                $complianceScore === null => 'not_started',
                $complianceScore >= 85 => 'patuh',
                $complianceScore >= 70 => 'cukup',
                default => 'perlu_perhatian',
            };

            return [
                'class_id' => $schoolClass->id,
                'class_name' => $schoolClass->name,
                'grade_level' => $schoolClass->grade_level,
                'major_id' => $schoolClass->major_id,
                'major_name' => $schoolClass->major?->name ?? '-',
                'major_code' => $schoolClass->major?->code ?? '-',
                'homeroom_teacher_name' => $schoolClass->homeroomTeacher?->user?->name ?? 'Belum Ditentukan',
                'total_placed' => $rows->count(),
                'started_students_count' => $startedRows->count(),
                'not_started_students_count' => $rows->where('is_started', false)->count(),
                'companies_count' => $companyCount,
                'started_companies_count' => $startedCompanyCount,
                'earliest_effective_start' => $effectiveDates->first(),
                'latest_effective_start' => $effectiveDates->last(),
                'effective_work_days' => $effectiveWorkDays,
                'present_count' => $presentCount,
                'hadir_count' => $hadirCount,
                'terlambat_count' => $terlambatCount,
                'alfa_count' => $alfaCount,
                'leave_count' => $leaveCount,
                'physical_present_count' => $physicalPresentCount,
                'checkout_done_count' => $checkoutDoneCount,
                'journal_filled_count' => $journalFilledCount,
                'attendance_rate' => $attendanceRate,
                'punctuality_rate' => $punctualityRate,
                'checkout_rate' => $checkoutRate,
                'journal_rate' => $journalRate,
                'compliance_score' => $complianceScore,
                'tier' => $tier,
            ];
        })->sortBy([
            fn (array $a, array $b) => ($b['compliance_score'] ?? -1) <=> ($a['compliance_score'] ?? -1),
            fn (array $a, array $b) => $b['effective_work_days'] <=> $a['effective_work_days'],
            fn (array $a, array $b) => strcmp($a['class_name'], $b['class_name']),
        ])->values();
    }

    /**
     * Agregasi kepatuhan & status jadwal mulai PKL efektif per perusahaan (DU/DI).
     *
     * @return Collection<int, array<string, mixed>>
     */
    protected function buildCompanyAnalytics(int $schoolId, Collection $evaluatedPlacements, ?int $selectedPeriodId): Collection
    {
        $grouped = $evaluatedPlacements->filter(fn (array $r) => ! empty($r['company_id']))->groupBy('company_id');
        if ($grouped->isEmpty()) {
            return collect();
        }

        $companyIds = $grouped->keys()->map(fn ($id) => (int) $id)->all();
        $spklIds = $evaluatedPlacements->pluck('spkl_id')->all();

        $pendingDudiByCompany = empty($spklIds)
            ? collect()
            : Journal::where('school_id', $schoolId)
                ->whereIn('student_pkl_id', $spklIds)
                ->where('status', 'submitted')
                ->with('studentPkl:id,company_id')
                ->get()
                ->groupBy(fn (Journal $j) => (int) ($j->studentPkl?->company_id ?? 0))
                ->map->count();

        $companies = Company::whereIn('id', $companyIds)->get()->keyBy('id');

        return $grouped->map(function (Collection $rows, int|string $companyId) use ($companies, $pendingDudiByCompany) {
            $company = $companies->get((int) $companyId);
            $isStarted = (bool) ($company?->is_pkl_started ?? false);
            $effectiveWorkDays = (int) $rows->sum('effective_work_days');
            $presentCount = (int) $rows->sum('present_count');
            $hadirCount = (int) $rows->sum('hadir_count');
            $terlambatCount = (int) $rows->sum('terlambat_count');
            $alfaCount = (int) $rows->sum('alfa_count');
            $physicalPresentCount = (int) $rows->sum('physical_present_count');
            $checkoutDoneCount = (int) $rows->sum('checkout_done_count');
            $journalFilledCount = (int) $rows->sum('journal_filled_count');

            $attendanceRate = $effectiveWorkDays > 0 ? round(($presentCount / $effectiveWorkDays) * 100, 1) : null;
            $punctualityRate = $physicalPresentCount > 0 ? round(($hadirCount / $physicalPresentCount) * 100, 1) : null;
            $checkoutRate = $physicalPresentCount > 0 ? round(($checkoutDoneCount / $physicalPresentCount) * 100, 1) : null;
            $journalRate = $effectiveWorkDays > 0 ? round(($journalFilledCount / $effectiveWorkDays) * 100, 1) : null;
            $complianceScore = $this->computeComplianceScore($attendanceRate, $punctualityRate, $journalRate, $checkoutRate);

            $effectiveStartDates = $rows->pluck('effective_start_date')->filter()->sort()->values();
            $requiresIndustry = (bool) ($company?->requires_industry_approval ?? true);

            return [
                'company_id' => (int) $companyId,
                'company_name' => $company?->name ?? 'Perusahaan',
                'is_pkl_started' => $isStarted,
                'work_days_label' => $company?->work_days_label ?? '-',
                'requires_industry_approval' => $requiresIndustry,
                'default_start_date' => $company?->default_start_date?->toDateString(),
                'effective_start_date' => $effectiveStartDates->first(),
                'students_count' => $rows->count(),
                'classes_list' => $rows->pluck('class_name')->unique()->values()->implode(', '),
                'effective_work_days' => $effectiveWorkDays,
                'present_count' => $presentCount,
                'terlambat_count' => $terlambatCount,
                'alfa_count' => $alfaCount,
                'attendance_rate' => $attendanceRate,
                'punctuality_rate' => $punctualityRate,
                'journal_rate' => $journalRate,
                'compliance_score' => $complianceScore,
                'pending_dudi_journals' => $requiresIndustry ? (int) $pendingDudiByCompany->get((int) $companyId, 0) : 0,
            ];
        })->sortBy([
            fn (array $a, array $b) => ($b['is_pkl_started'] ? 1 : 0) <=> ($a['is_pkl_started'] ? 1 : 0),
            fn (array $a, array $b) => ($b['compliance_score'] ?? -1) <=> ($a['compliance_score'] ?? -1),
            fn (array $a, array $b) => strcmp($a['company_name'], $b['company_name']),
        ])->values();
    }

    /**
     * Evaluasi kepatuhan & keaktifan vs kepasifan Guru Pembimbing secara menyeluruh:
     * review jurnal, persetujuan izin/sakit, realisasi supervisi, tindak lanjut kendala,
     * eskalasi yang diterima, dan kepatuhan siswa bimbingan.
     *
     * @return Collection<int, array<string, mixed>>
     */
    protected function buildTeacherAnalytics(
        int $schoolId,
        Collection $evaluatedPlacements,
        Carbon $rangeStart,
        Carbon $rangeEnd,
        ?int $selectedPeriodId,
        mixed $rawPeriodParam,
        ?int $majorId = null
    ): Collection {
        $teachers = Teacher::whereHas('user', fn ($q) => $q->where('school_id', $schoolId)->where('is_active', true))
            ->with(['user.profile', 'majors', 'headedMajors'])
            ->get();

        if ($teachers->isEmpty()) {
            return collect();
        }

        $teacherIds = $teachers->pluck('id')->all();
        $teacherUserIds = $teachers->pluck('user_id')->filter()->all();
        $placementsByTeacher = $evaluatedPlacements->filter(fn (array $r) => ! empty($r['teacher_id']))->groupBy('teacher_id');

        // Ambil semua StudentPkl milik guru-guru ini pada periode (& jurusan jika difilter) untuk hitung backlog aksi guru
        $spklQuery = StudentPkl::where('school_id', $schoolId)
            ->whereIn('status', ['active', 'completed'])
            ->whereIn('teacher_id', $teacherIds)
            ->when($rawPeriodParam !== 'all' && $selectedPeriodId !== null, fn ($q) => $q->where('pkl_period_id', $selectedPeriodId))
            ->when($majorId !== null, fn ($q) => $q->whereHas('student.class', fn ($cq) => $cq->where('major_id', $majorId)))
            ->with('company:id,requires_industry_approval');

        $allTeacherSpkls = $spklQuery->get(['id', 'teacher_id', 'company_id']);
        $spklToTeacherMap = $allTeacherSpkls->pluck('teacher_id', 'id');
        $spklRequiresIndustryMap = $allTeacherSpkls->mapWithKeys(fn (StudentPkl $s) => [
            $s->id => (bool) ($s->company?->requires_industry_approval ?? true),
        ]);
        $allSpklIds = $allTeacherSpkls->pluck('id')->all();

        $pendingJournalsByTeacher = array_fill_keys($teacherIds, 0);
        if (! empty($allSpklIds)) {
            $candidatePendingJournals = Journal::whereIn('student_pkl_id', $allSpklIds)
                ->whereIn('status', ['submitted', 'review_guru'])
                ->get(['id', 'student_pkl_id', 'status']);

            foreach ($candidatePendingJournals as $journal) {
                $requiresIndustry = $spklRequiresIndustryMap->get($journal->student_pkl_id, true);
                $isReadyForTeacher = $journal->status === 'review_guru'
                    || ($journal->status === 'submitted' && ! $requiresIndustry);

                if ($isReadyForTeacher) {
                    $tid = (int) ($spklToTeacherMap->get($journal->student_pkl_id) ?? 0);
                    if (isset($pendingJournalsByTeacher[$tid])) {
                        $pendingJournalsByTeacher[$tid]++;
                    }
                }
            }
        }

        $reviewedJournalsTotalByUser = empty($allSpklIds)
            ? collect()
            : JournalApproval::whereIn('approver_id', $teacherUserIds)
                ->where('role_level', 'guru-pembimbing')
                ->whereHas('journal', fn ($jq) => $jq->whereIn('student_pkl_id', $allSpklIds))
                ->selectRaw('approver_id, count(*) as total')
                ->groupBy('approver_id')
                ->pluck('total', 'approver_id');

        $reviewedJournalsInWindowByUser = empty($allSpklIds)
            ? collect()
            : JournalApproval::whereIn('approver_id', $teacherUserIds)
                ->where('role_level', 'guru-pembimbing')
                ->whereHas('journal', fn ($jq) => $jq->whereIn('student_pkl_id', $allSpklIds))
                ->whereBetween('created_at', [$rangeStart->copy()->startOfDay(), $rangeEnd->copy()->endOfDay()])
                ->selectRaw('approver_id, count(*) as total')
                ->groupBy('approver_id')
                ->pluck('total', 'approver_id');

        $pendingRequestsByTeacher = array_fill_keys($teacherIds, 0);
        $processedRequestsByTeacher = array_fill_keys($teacherIds, 0);
        if (! empty($allSpklIds)) {
            $requests = AttendanceRequest::whereIn('student_pkl_id', $allSpklIds)
                ->whereIn('type', self::LEAVE_STATUSES)
                ->get(['student_pkl_id', 'status']);

            foreach ($requests as $req) {
                $tid = (int) ($spklToTeacherMap->get($req->student_pkl_id) ?? 0);
                if (! isset($pendingJournalsByTeacher[$tid])) {
                    continue;
                }
                if ($req->status === 'pending') {
                    $pendingRequestsByTeacher[$tid]++;
                } else {
                    $processedRequestsByTeacher[$tid]++;
                }
            }
        }

        $assignmentItems = SupervisionAssignmentStudent::whereHas('assignment', function ($q) use ($schoolId, $teacherIds, $selectedPeriodId, $rawPeriodParam) {
            $q->where('school_id', $schoolId)
                ->whereIn('teacher_id', $teacherIds)
                ->when($rawPeriodParam !== 'all' && $selectedPeriodId !== null, fn ($pq) => $pq->where('pkl_period_id', $selectedPeriodId));
        })
            ->when($majorId !== null, fn ($q) => $q->whereHas('studentPkl.student.class', fn ($cq) => $cq->where('major_id', $majorId)))
            ->with('assignment:id,teacher_id')
            ->get(['id', 'supervision_assignment_id', 'completed_at']);

        $assignedTargetsByTeacher = array_fill_keys($teacherIds, 0);
        $completedTargetsByTeacher = array_fill_keys($teacherIds, 0);
        foreach ($assignmentItems as $item) {
            $tid = (int) ($item->assignment?->teacher_id ?? 0);
            if (! isset($assignedTargetsByTeacher[$tid])) {
                continue;
            }
            $assignedTargetsByTeacher[$tid]++;
            if ($item->completed_at !== null) {
                $completedTargetsByTeacher[$tid]++;
            }
        }

        $visitsByTeacher = SupervisionVisit::where('school_id', $schoolId)
            ->whereIn('teacher_id', $teacherIds)
            ->when($rawPeriodParam !== 'all' && $selectedPeriodId !== null, fn ($q) => $q->where('pkl_period_id', $selectedPeriodId))
            ->when($majorId !== null, function ($q) use ($majorId, $allTeacherSpkls) {
                $majorAdvisorTeacherIds = $allTeacherSpkls->pluck('teacher_id')->filter()->unique()->all();
                $q->where(function ($vq) use ($majorId, $majorAdvisorTeacherIds) {
                    $vq->whereHas('studentPkls.student.class', fn ($cq) => $cq->where('major_id', $majorId));
                    if (! empty($majorAdvisorTeacherIds)) {
                        $vq->orWhere(function ($legacyQ) use ($majorAdvisorTeacherIds) {
                            $legacyQ->doesntHave('studentPkls')->whereIn('teacher_id', $majorAdvisorTeacherIds);
                        });
                    }
                });
            })
            ->selectRaw('teacher_id, count(*) as total')
            ->groupBy('teacher_id')
            ->pluck('total', 'teacher_id');

        $openIncidentsByTeacher = array_fill_keys($teacherIds, 0);
        $resolvedIncidentsByTeacher = array_fill_keys($teacherIds, 0);
        if (! empty($allSpklIds)) {
            $incidents = IncidentReport::whereIn('student_pkl_id', $allSpklIds)
                ->get(['student_pkl_id', 'status']);
            foreach ($incidents as $inc) {
                $tid = (int) ($spklToTeacherMap->get($inc->student_pkl_id) ?? 0);
                if (! isset($openIncidentsByTeacher[$tid])) {
                    continue;
                }
                if (in_array($inc->status, ['submitted', 'in_progress'], true)) {
                    $openIncidentsByTeacher[$tid]++;
                } elseif ($inc->status === 'resolved') {
                    $resolvedIncidentsByTeacher[$tid]++;
                }
            }
        }

        $escalationsByTeacher = ($majorId !== null && empty($allSpklIds))
            ? collect()
            : AttendanceEscalation::where('school_id', $schoolId)
                ->whereIn('teacher_id', $teacherIds)
                ->when($majorId !== null, fn ($q) => $q->whereIn('student_pkl_id', $allSpklIds))
                ->whereDate('date', '>=', $rangeStart->toDateString())
                ->whereDate('date', '<=', $rangeEnd->toDateString())
                ->selectRaw('teacher_id, count(*) as total')
                ->groupBy('teacher_id')
                ->pluck('total', 'teacher_id');

        return $teachers->map(function (Teacher $teacher) use (
            $majorId,
            $placementsByTeacher,
            $pendingJournalsByTeacher,
            $reviewedJournalsTotalByUser,
            $reviewedJournalsInWindowByUser,
            $pendingRequestsByTeacher,
            $processedRequestsByTeacher,
            $assignedTargetsByTeacher,
            $completedTargetsByTeacher,
            $visitsByTeacher,
            $openIncidentsByTeacher,
            $resolvedIncidentsByTeacher,
            $escalationsByTeacher
        ) {
            $rows = $placementsByTeacher->get($teacher->id, collect());
            $startedRows = $rows->where('is_started', true);

            $studentsCount = $rows->count();
            $startedStudentsCount = $startedRows->count();
            $effectiveWorkDays = (int) $startedRows->sum('effective_work_days');
            $presentCount = (int) $startedRows->sum('present_count');
            $hadirCount = (int) $startedRows->sum('hadir_count');
            $physicalPresent = (int) $startedRows->sum('physical_present_count');
            $checkoutDone = (int) $startedRows->sum('checkout_done_count');
            $journalFilled = (int) $startedRows->sum('journal_filled_count');

            $studentAttendanceRate = $effectiveWorkDays > 0 ? round(($presentCount / $effectiveWorkDays) * 100, 1) : null;
            $studentPunctualityRate = $physicalPresent > 0 ? round(($hadirCount / $physicalPresent) * 100, 1) : null;
            $studentCheckoutRate = $physicalPresent > 0 ? round(($checkoutDone / $physicalPresent) * 100, 1) : null;
            $studentJournalRate = $effectiveWorkDays > 0 ? round(($journalFilled / $effectiveWorkDays) * 100, 1) : null;
            $studentComplianceScore = $this->computeComplianceScore($studentAttendanceRate, $studentPunctualityRate, $studentJournalRate, $studentCheckoutRate);

            $pendingJournals = $pendingJournalsByTeacher[$teacher->id] ?? 0;
            $reviewedTotal = (int) ($reviewedJournalsTotalByUser[$teacher->user_id] ?? 0);
            $reviewedInWindow = (int) ($reviewedJournalsInWindowByUser[$teacher->user_id] ?? 0);
            $totalWindowJournals = $reviewedInWindow + $pendingJournals;
            $journalReviewRate = $totalWindowJournals > 0 ? round(($reviewedInWindow / $totalWindowJournals) * 100, 1) : null;

            $pendingRequests = $pendingRequestsByTeacher[$teacher->id] ?? 0;
            $processedRequests = $processedRequestsByTeacher[$teacher->id] ?? 0;
            $totalRequests = $pendingRequests + $processedRequests;
            $requestResponseRate = $totalRequests > 0 ? round(($processedRequests / $totalRequests) * 100, 1) : null;

            $assignedTargets = $assignedTargetsByTeacher[$teacher->id] ?? 0;
            $completedTargets = $completedTargetsByTeacher[$teacher->id] ?? 0;
            $visitsCount = (int) ($visitsByTeacher[$teacher->id] ?? 0);
            $supervisionRate = $assignedTargets > 0
                ? round(($completedTargets / $assignedTargets) * 100, 1)
                : ($visitsCount > 0 ? 100.0 : null);

            if ($majorId !== null) {
                $isAffiliatedWithMajor = $teacher->majors->contains('id', $majorId)
                    || $teacher->headedMajors->contains('id', $majorId);
                $hasMajorActivity = $studentsCount > 0 || $assignedTargets > 0 || $visitsCount > 0;

                if (! $isAffiliatedWithMajor && ! $hasMajorActivity) {
                    return null;
                }
            }

            $openIncidents = $openIncidentsByTeacher[$teacher->id] ?? 0;
            $resolvedIncidents = $resolvedIncidentsByTeacher[$teacher->id] ?? 0;
            $escalationsCount = (int) ($escalationsByTeacher[$teacher->id] ?? 0);

            $isLeadershipRole = $teacher->headedMajors->isNotEmpty() || (bool) $teacher->is_wakasek;
            $hasNoCurrentGuidanceLoad = $studentsCount === 0
                && $assignedTargets === 0
                && $pendingJournals === 0
                && $pendingRequests === 0;

            if ($isLeadershipRole && $hasNoCurrentGuidanceLoad) {
                return null;
            }

            $scoreResult = $this->computeTeacherComplianceScore([
                'has_active_workload' => $startedStudentsCount > 0
                    || $assignedTargets > 0
                    || $pendingJournals > 0
                    || $pendingRequests > 0
                    || $reviewedInWindow > 0,
                'journal_review_rate' => $journalReviewRate,
                'pending_journals' => $pendingJournals,
                'reviewed_in_window' => $reviewedInWindow,
                'supervision_rate' => $supervisionRate,
                'pending_requests' => $pendingRequests,
                'request_response_rate' => $requestResponseRate,
                'student_compliance_score' => $studentComplianceScore,
                'open_incidents' => $openIncidents,
                'escalations_count' => $escalationsCount,
            ]);

            $phone = $teacher->user?->wa_number ?: ($teacher->user?->profile?->phone ?? null);
            $normalizedWa = WhatsAppGatewayService::normalizePhoneNumber($phone);

            return [
                'teacher_id' => $teacher->id,
                'teacher_name' => $teacher->user?->name ?? 'Guru Pembimbing',
                'teacher_nip' => $teacher->nip ?? '-',
                'teacher_phone' => $phone ?? '-',
                'teacher_wa_url' => $normalizedWa ? 'https://wa.me/'.$normalizedWa : null,
                'majors_label' => $teacher->majors->pluck('code')->filter()->implode(', ') ?: '-',
                'students_count' => $studentsCount,
                'started_students_count' => $startedStudentsCount,
                'companies_count' => $rows->pluck('company_id')->filter()->unique()->count(),
                'effective_work_days' => $effectiveWorkDays,
                'student_attendance_rate' => $studentAttendanceRate,
                'student_journal_rate' => $studentJournalRate,
                'student_compliance_score' => $studentComplianceScore,
                'pending_journals' => $pendingJournals,
                'reviewed_journals_total' => $reviewedTotal,
                'reviewed_journals_window' => $reviewedInWindow,
                'journal_review_rate' => $journalReviewRate,
                'pending_requests' => $pendingRequests,
                'processed_requests' => $processedRequests,
                'request_response_rate' => $requestResponseRate,
                'assigned_supervision_targets' => $assignedTargets,
                'completed_supervision_targets' => $completedTargets,
                'supervision_visits_count' => $visitsCount,
                'supervision_rate' => $supervisionRate,
                'open_incidents' => $openIncidents,
                'resolved_incidents' => $resolvedIncidents,
                'escalations_count' => $escalationsCount,
                'score' => $scoreResult['score'],
                'status' => $scoreResult['status'],
                'status_label' => $scoreResult['status_label'],
                'passivity_reasons' => $scoreResult['reasons'],
            ];
        })->filter()->sortBy([
            fn (array $a, array $b) => ($b['score'] ?? -1) <=> ($a['score'] ?? -1),
            fn (array $a, array $b) => $b['reviewed_journals_window'] <=> $a['reviewed_journals_window'],
            fn (array $a, array $b) => strcmp($a['teacher_name'], $b['teacher_name']),
        ])->values();
    }

    /**
     * Hitung skor keaktifan & kepatuhan guru pembimbing beserta alasan deteksi kepasifan.
     *
     * @param  array<string, mixed>  $metrics
     * @return array{score: ?float, status: string, status_label: string, reasons: array<int, string>}
     */
    protected function computeTeacherComplianceScore(array $metrics): array
    {
        if (! $metrics['has_active_workload']) {
            return [
                'score' => null,
                'status' => 'belum_aktif',
                'status_label' => 'Belum Ada Beban Aktif',
                'reasons' => ['Siswa bimbingan belum memasuki tanggal mulai PKL perusahaan / belum ada target supervisi.'],
            ];
        }

        $components = [];
        if ($metrics['journal_review_rate'] !== null) {
            $components[] = ['weight' => 35, 'value' => $metrics['journal_review_rate']];
        }
        if ($metrics['supervision_rate'] !== null) {
            $components[] = ['weight' => 25, 'value' => $metrics['supervision_rate']];
        }
        if ($metrics['request_response_rate'] !== null) {
            $components[] = ['weight' => 15, 'value' => $metrics['request_response_rate']];
        }
        if ($metrics['student_compliance_score'] !== null) {
            $components[] = ['weight' => 25, 'value' => $metrics['student_compliance_score']];
        }

        $totalWeight = array_sum(array_column($components, 'weight'));
        $baseScore = $totalWeight > 0
            ? array_reduce($components, fn (float $carry, array $c) => $carry + ($c['value'] * $c['weight']), 0.0) / $totalWeight
            : 100.0;

        $penalty = 0.0;
        $reasons = [];

        if ($metrics['pending_journals'] > 0 && $metrics['reviewed_in_window'] === 0) {
            $penalty += 15;
            $reasons[] = "{$metrics['pending_journals']} jurnal menunggu review tanpa aksi pada periode ini";
        } elseif ($metrics['pending_journals'] >= 10) {
            $penalty += 8;
            $reasons[] = "Penumpukan {$metrics['pending_journals']} jurnal belum direview";
        }

        if ($metrics['supervision_rate'] !== null && $metrics['supervision_rate'] < 50) {
            $reasons[] = 'Realisasi kunjungan supervisi masih di bawah 50%';
        }

        if ($metrics['open_incidents'] > 0) {
            $penalty += min(10, $metrics['open_incidents'] * 4);
            $reasons[] = "{$metrics['open_incidents']} kendala siswa belum tuntas";
        }

        if ($metrics['escalations_count'] >= 3) {
            $penalty += min(10, $metrics['escalations_count'] * 2);
            $reasons[] = "Menerima {$metrics['escalations_count']}x eskalasi keterlambatan/alfa siswa";
        }

        if ($metrics['pending_requests'] > 0) {
            $reasons[] = "{$metrics['pending_requests']} permohonan izin/sakit belum diproses";
        }

        if ($metrics['student_compliance_score'] !== null && $metrics['student_compliance_score'] < 70) {
            $reasons[] = "Rata-rata kepatuhan siswa bimbingan rendah ({$metrics['student_compliance_score']}%)";
        }

        $finalScore = round(max(0, min(100, $baseScore - $penalty)), 1);

        if ($finalScore >= 80) {
            $status = 'patuh';
            $statusLabel = 'Patuh & Aktif';
        } elseif ($finalScore >= 55) {
            $status = 'cukup';
            $statusLabel = 'Cukup Aktif';
        } else {
            $status = 'pasif';
            $statusLabel = 'Pasif / Perlu Perhatian';
        }

        return [
            'score' => $finalScore,
            'status' => $status,
            'status_label' => $statusLabel,
            'reasons' => $reasons,
        ];
    }

    /**
     * Ringkasan KPI utama pada bagian atas halaman analitik.
     *
     * @return array<string, mixed>
     */
    protected function buildHeadlineSummary(
        Collection $placements,
        Collection $classes,
        Collection $companies,
        Collection $teachers
    ): array {
        $startedPlacements = $placements->where('is_started', true);
        $totalEffectiveWorkDays = (int) $startedPlacements->sum('effective_work_days');
        $totalPresent = (int) $startedPlacements->sum('present_count');
        $totalJournals = (int) $startedPlacements->sum('journal_filled_count');
        $totalHadir = (int) $startedPlacements->sum('hadir_count');
        $totalPhysical = (int) $startedPlacements->sum('physical_present_count');

        $scoredClasses = $classes->filter(fn (array $c) => $c['compliance_score'] !== null)->values();
        $scoredTeachers = $teachers->filter(fn (array $t) => $t['score'] !== null)->values();

        return [
            'total_placed_students' => $placements->count(),
            'started_students_count' => $startedPlacements->count(),
            'not_started_students_count' => $placements->where('is_started', false)->count(),
            'started_companies_count' => $companies->where('is_pkl_started', true)->count(),
            'total_companies_count' => $companies->count(),
            'overall_attendance_rate' => $totalEffectiveWorkDays > 0 ? round(($totalPresent / $totalEffectiveWorkDays) * 100, 1) : null,
            'overall_journal_rate' => $totalEffectiveWorkDays > 0 ? round(($totalJournals / $totalEffectiveWorkDays) * 100, 1) : null,
            'overall_punctuality_rate' => $totalPhysical > 0 ? round(($totalHadir / $totalPhysical) * 100, 1) : null,
            'top_class' => $scoredClasses->first(),
            'lowest_class' => $scoredClasses->last(),
            'scored_classes_count' => $scoredClasses->count(),
            'compliant_teachers_count' => $teachers->where('status', 'patuh')->count(),
            'passive_teachers_count' => $teachers->where('status', 'pasif')->count(),
            'active_workload_teachers_count' => $scoredTeachers->count(),
            'top_teacher' => $scoredTeachers->first(),
            'most_passive_teacher' => $scoredTeachers->sortBy('score')->first(),
        ];
    }

    /**
     * Bangun dataset lengkap untuk Ekspor PDF Rekapitulasi & Breakdown Histori Per Siswa:
     * - Ringkasan per siswa (Perusahaan, Siswa, Pembimbing, Jumlah Absen Masuk, Jumlah Absen Pulang,
     *   Jumlah Izin/Sakit, Jumlah Jurnal, Hari Wajib, Alfa).
     * - Breakdown lengkap histori harian per siswa pada rentang evaluasi tanpa N+1 query.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getStudentRecapAndHistoryPdfData(int $schoolId, array $filters = []): array
    {
        $periods = PklPeriod::where('school_id', $schoolId)
            ->orderByDesc('is_active')
            ->orderByDesc('start_date')
            ->get();

        $selectedPeriod = $this->resolveSelectedPeriod($periods, $filters['pkl_period_id'] ?? null);
        $window = $this->resolveDateWindow($filters, $selectedPeriod);

        $majorId = (! empty($filters['major_id']) && $filters['major_id'] !== 'all')
            ? (int) $filters['major_id']
            : null;
        $teacherStatusFilter = (string) ($filters['teacher_status'] ?? 'all');

        $placements = $this->loadPlacements($schoolId, $selectedPeriod?->id, $filters['pkl_period_id'] ?? null, $majorId);
        $placements->loadMissing(['supervisor.user']);

        if (! empty($filters['company_id']) && $filters['company_id'] !== 'all') {
            $targetCompId = (int) $filters['company_id'];
            $placements = $placements->filter(fn (StudentPkl $p) => (int) $p->company_id === $targetCompId)->values();
        }
        if (! empty($filters['class_id']) && $filters['class_id'] !== 'all') {
            $targetClassId = (int) $filters['class_id'];
            $placements = $placements->filter(fn (StudentPkl $p) => (int) ($p->student?->class_id ?? 0) === $targetClassId)->values();
        }
        if (! empty($filters['teacher_id']) && $filters['teacher_id'] !== 'all') {
            $targetTeacherId = (int) $filters['teacher_id'];
            $placements = $placements->filter(fn (StudentPkl $p) => (int) $p->teacher_id === $targetTeacherId)->values();
        }

        if ($teacherStatusFilter !== '' && $teacherStatusFilter !== 'all') {
            $evaluatedForTeachers = $this->evaluatePlacements($placements, $window['start'], $window['end']);
            $matchedTeacherIds = $this->buildTeacherAnalytics(
                $schoolId,
                $evaluatedForTeachers['placements'],
                $window['start'],
                $window['end'],
                $selectedPeriod?->id,
                $filters['pkl_period_id'] ?? null,
                $majorId
            )
                ->where('status', $teacherStatusFilter)
                ->pluck('teacher_id')
                ->all();

            $placements = $placements
                ->filter(fn (StudentPkl $p) => in_array((int) $p->teacher_id, $matchedTeacherIds, true))
                ->values();
        }

        // Urutkan rapi berdasarkan Perusahaan -> Guru Pembimbing -> Kelas -> Nama Siswa
        // (Siswa yang belum ditempatkan diletakkan paling akhir)
        $placements = $placements->sort(function (StudentPkl $a, StudentPkl $b): int {
            $hasCompA = $a->company_id !== null && $a->company !== null;
            $hasCompB = $b->company_id !== null && $b->company !== null;
            if ($hasCompA !== $hasCompB) {
                return $hasCompA ? -1 : 1;
            }

            $compCmp = strnatcasecmp(
                trim((string) ($a->company?->name ?? '')),
                trim((string) ($b->company?->name ?? ''))
            );
            if ($compCmp !== 0) {
                return $compCmp;
            }

            $compIdCmp = ((int) ($a->company_id ?? 0)) <=> ((int) ($b->company_id ?? 0));
            if ($compIdCmp !== 0) {
                return $compIdCmp;
            }

            $teacherCmp = strnatcasecmp(
                trim((string) ($a->teacher?->user?->name ?? '')),
                trim((string) ($b->teacher?->user?->name ?? ''))
            );
            if ($teacherCmp !== 0) {
                return $teacherCmp;
            }

            $classCmp = strnatcasecmp(
                trim((string) ($a->student?->class?->name ?? '')),
                trim((string) ($b->student?->class?->name ?? ''))
            );
            if ($classCmp !== 0) {
                return $classCmp;
            }

            return strnatcasecmp(
                trim((string) ($a->student?->user?->name ?? '')),
                trim((string) ($b->student?->user?->name ?? ''))
            );
        })->values();

        $spklIds = $placements->pluck('id')->all();
        $rangeStart = $window['start'];
        $rangeEnd = $window['end'];
        $startStr = $window['start_str'];
        $endStr = $window['end_str'];

        $attendancesBySpkl = empty($spklIds)
            ? collect()
            : Attendance::whereIn('student_pkl_id', $spklIds)
                ->whereDate('date', '>=', $startStr)
                ->whereDate('date', '<=', $endStr)
                ->orderBy('date')
                ->get()
                ->groupBy('student_pkl_id')
                ->map(fn (Collection $items) => $items->keyBy(fn (Attendance $a) => Carbon::parse($a->date)->toDateString()));

        $allJournalsBySpkl = empty($spklIds)
            ? collect()
            : Journal::whereIn('student_pkl_id', $spklIds)
                ->withCount('photos')
                ->whereDate('date', '>=', $startStr)
                ->whereDate('date', '<=', $endStr)
                ->orderBy('date')
                ->get()
                ->groupBy('student_pkl_id')
                ->map(fn (Collection $items) => $items->keyBy(fn (Journal $j) => Carbon::parse($j->date)->toDateString()));

        $approvedRequestsBySpkl = empty($spklIds)
            ? collect()
            : AttendanceRequest::whereIn('student_pkl_id', $spklIds)
                ->where('status', 'approved')
                ->whereDate('start_date', '<=', $endStr)
                ->whereDate('end_date', '>=', $startStr)
                ->get()
                ->groupBy('student_pkl_id');

        $rangePreload = $this->scheduleService->preloadForRange($placements, $rangeStart, $rangeEnd);
        $now = Carbon::now();
        $today = $now->copy()->startOfDay();

        $studentRecords = $placements->map(function (StudentPkl $spkl) use (
            $rangeStart,
            $rangeEnd,
            $today,
            $now,
            $attendancesBySpkl,
            $allJournalsBySpkl,
            $approvedRequestsBySpkl,
            $rangePreload
        ) {
            $company = $spkl->company;
            $student = $spkl->student;
            $class = $student?->class;
            $major = $class?->major;
            $isCompanyStarted = (bool) ($company?->is_pkl_started ?? false);
            $skipAutoAlfa = (bool) ($company?->shouldSkipAutoAlfa() ?? false);

            $effectiveStart = $spkl->effective_start_date?->copy()->startOfDay();
            $effectiveEnd = $spkl->effective_end_date?->copy()->startOfDay();
            $isStarted = $isCompanyStarted
                && (! $effectiveStart || $effectiveStart->lte($rangeEnd))
                && (! $effectiveEnd || $effectiveEnd->gte($rangeStart));

            /** @var Collection<string, Attendance> $attMap */
            $attMap = $attendancesBySpkl->get($spkl->id, collect());
            /** @var Collection<string, Journal> $journalMap */
            $journalMap = $allJournalsBySpkl->get($spkl->id, collect());
            /** @var Collection<int, AttendanceRequest> $approvedReqs */
            $approvedReqs = $approvedRequestsBySpkl->get($spkl->id, collect());
            $approvedLeaveReqs = $approvedReqs->filter(fn (AttendanceRequest $r) => in_array($r->type, self::LEAVE_STATUSES, true))->values();
            $approvedFieldDutyReqs = $approvedReqs->filter(fn (AttendanceRequest $r) => in_array($r->type, AttendanceRequest::FIELD_DUTY_TYPES, true))->values();
            $assignments = $rangePreload['assignments_by_spkl']->get($spkl->id, collect());

            $effectiveWorkDays = 0;
            $checkinCount = 0;
            $hadirCount = 0;
            $terlambatCount = 0;
            $dinasCount = 0;
            $checkoutCount = 0;
            $izinSakitCount = 0;
            $izinCount = 0;
            $sakitCount = 0;
            $alfaCount = 0;
            $belumAbsenCount = 0;
            $journalCount = 0;
            $journalApprovedCount = 0;
            $historyRows = [];

            $evalStart = ($effectiveStart && $effectiveStart->gt($rangeStart)) ? $effectiveStart->copy() : $rangeStart->copy();
            $evalEnd = ($effectiveEnd && $effectiveEnd->lt($rangeEnd)) ? $effectiveEnd->copy() : $rangeEnd->copy();

            if ($evalStart->lte($evalEnd)) {
                $cursor = $evalStart->copy();
                while ($cursor->lte($evalEnd)) {
                    $dateStr = $cursor->toDateString();
                    /** @var Attendance|null $att */
                    $att = $attMap->get($dateStr);
                    /** @var Journal|null $journal */
                    $journal = $journalMap->get($dateStr);

                    $holiday = $rangePreload['holidays_by_school_date']->get($spkl->school_id.':'.$dateStr);
                    $overrides = $spkl->company_id
                        ? $rangePreload['overrides_by_company_date']->get($spkl->company_id.':'.$dateStr, collect())
                        : collect();

                    $daySchedule = $this->scheduleService->resolveDaySchedule($spkl, $cursor, [
                        'is_school_holiday' => $holiday !== null,
                        'holiday_title' => $holiday?->title,
                        'assignments' => $assignments,
                        'overrides' => $overrides,
                    ]);

                    $matchedLeaveReq = $approvedLeaveReqs->first(function (AttendanceRequest $r) use ($cursor) {
                        $s = $r->start_date?->copy()->startOfDay();
                        $e = $r->end_date?->copy()->startOfDay();

                        return $s && $e && $cursor->betweenIncluded($s, $e);
                    });

                    $matchedFieldDutyReq = $approvedFieldDutyReqs->first(function (AttendanceRequest $r) use ($cursor) {
                        $s = $r->start_date?->copy()->startOfDay();
                        $e = $r->end_date?->copy()->startOfDay();

                        return $s && $e && $cursor->betweenIncluded($s, $e);
                    });

                    if ($att && $matchedFieldDutyReq) {
                        $att->setAttribute('has_approved_field_duty', true);
                        $att->setAttribute('field_duty_type', $matchedFieldDutyReq->type);
                    }

                    $hasNonDraftJournal = $journal !== null && $journal->status !== 'draft';
                    $isFutureUnrecorded = $cursor->gt($today) && ($att === null || $att->isFutureScheduled()) && ! $hasNonDraftJournal;

                    if (! $isStarted) {
                        // Jika perusahaan belum mulai PKL, hanya tampilkan jika ada catatan aktual
                        if ($att === null && $journal === null) {
                            $cursor->addDay();

                            continue;
                        }
                    }

                    if ($isFutureUnrecorded) {
                        $cursor->addDay();

                        continue;
                    }

                    $isWorkOrRecorded = $daySchedule['is_work_day']
                        || $att !== null
                        || $journal !== null
                        || $matchedLeaveReq !== null
                        || $matchedFieldDutyReq !== null;
                    if (! $isWorkOrRecorded) {
                        $cursor->addDay();

                        continue;
                    }

                    $isToday = $cursor->equalTo($today);
                    $isLeaveDay = ($att && in_array($att->status, self::LEAVE_STATUSES, true))
                        || ($att === null && $matchedLeaveReq !== null);

                    if (! $isToday && ! $isLeaveDay && $att === null && $journal === null && $skipAutoAlfa) {
                        // Hari libur acak di hari lampau pada Mode Shift Fleksibel (skip auto-alfa)
                        $cursor->addDay();

                        continue;
                    }

                    $isPendingTodayCheckin = false;
                    if ($isToday && ! $isLeaveDay && ($att === null || $att->isFutureScheduled())) {
                        $isPastTodayAlfaCutoff = ! $skipAutoAlfa
                            && ! $daySchedule['is_cross_day']
                            && $now->gte($this->scheduleService->computeShiftWindow($cursor, $daySchedule['work_hours'])['alfa']);

                        if (! $isPastTodayAlfaCutoff) {
                            $isPendingTodayCheckin = true;
                        }
                    }

                    $statusLabel = 'Alfa';
                    $statusVariant = 'danger';
                    $checkinTimeStr = '-';
                    $checkoutTimeStr = '-';
                    $geofenceLabel = '-';

                    if ($isLeaveDay) {
                        $leaveType = ($att && in_array($att->status, self::LEAVE_STATUSES, true))
                            ? $att->status
                            : ($matchedLeaveReq?->type ?? 'izin');
                        $izinSakitCount++;
                        if ($leaveType === 'sakit') {
                            $sakitCount++;
                            $statusLabel = 'Sakit';
                            $statusVariant = 'warning';
                        } else {
                            $izinCount++;
                            $statusLabel = 'Izin';
                            $statusVariant = 'info';
                        }
                    } elseif ($isPendingTodayCheckin) {
                        $belumAbsenCount++;
                        $dutySuffix = $matchedFieldDutyReq !== null
                            ? ($matchedFieldDutyReq->type === 'luar_kantor' ? ' (Luar Kantor)' : ' (Dinas Luar)')
                            : '';
                        $statusLabel = 'Belum Absen'.$dutySuffix;
                        $statusVariant = 'warning';
                        $checkinTimeStr = 'Belum Masuk';
                        $checkoutTimeStr = '-';
                        $geofenceLabel = $matchedFieldDutyReq !== null ? 'Bebas Radius' : '-';
                    } else {
                        $effectiveWorkDays++;

                        if ($att && in_array($att->status, self::PRESENT_STATUSES, true)) {
                            $checkinCount++;
                            $checkinTimeStr = $att->checkin_time ? substr((string) $att->checkin_time, 0, 5) : ($att->isCheckinOverridden() ? 'Override' : '-');

                            $hasValidOut = ! empty($att->checkout_time) && $att->checkout_time !== '00:00:00';
                            if ($hasValidOut) {
                                $checkoutCount++;
                                $checkoutTimeStr = substr((string) $att->checkout_time, 0, 5);
                            } elseif ($att->isMissingCheckout()) {
                                $checkoutTimeStr = 'Belum Pulang';
                            }

                            $companionDuty = $att->resolveCompanionFieldDutyLabel($matchedFieldDutyReq !== null);
                            if ($att->status === 'hadir') {
                                $hadirCount++;
                                $statusLabel = $companionDuty ? "Hadir ({$companionDuty})" : 'Hadir';
                                $statusVariant = 'success';
                            } elseif ($att->status === 'terlambat') {
                                $terlambatCount++;
                                $statusLabel = $companionDuty ? "Terlambat ({$companionDuty})" : 'Terlambat';
                                $statusVariant = 'warning';
                            } elseif ($att->status === 'luar_kantor') {
                                $dinasCount++;
                                $statusLabel = 'Luar Kantor';
                                $statusVariant = 'teal';
                            } else {
                                $dinasCount++;
                                $statusLabel = 'Dinas Luar';
                                $statusVariant = 'teal';
                            }

                            $geoMeta = $att->resolveGeofenceMeta($company, $matchedFieldDutyReq !== null);
                            $geofenceLabel = match ($geoMeta['state']) {
                                'within_radius' => 'Dalam Radius',
                                'field_duty', 'field_duty_no_gps', 'gps_disabled' => 'Bebas Radius',
                                'outside_radius' => 'Luar Radius',
                                'mock_gps' => 'Fake GPS',
                                default => '-',
                            };
                        } else {
                            $alfaCount++;
                            $dutySuffix = $matchedFieldDutyReq !== null
                                ? ($matchedFieldDutyReq->type === 'luar_kantor' ? ' (Luar Kantor)' : ' (Dinas Luar)')
                                : '';
                            $statusLabel = 'Alfa'.$dutySuffix;
                            $statusVariant = 'danger';
                        }
                    }

                    if ($hasNonDraftJournal) {
                        $journalCount++;
                        if ($journal->status === 'approved') {
                            $journalApprovedCount++;
                        }
                    }

                    if ($journal !== null) {
                        [$jLabel, $jVariant] = match ($journal->status) {
                            'approved' => ['Disetujui', 'success'],
                            'review_guru', 'pending_teacher' => ['Menunggu Guru', 'warning'],
                            'submitted', 'pending_dudi' => ['Menunggu DU/DI', 'info'],
                            'revision', 'rejected' => ['Perlu Revisi', 'danger'],
                            'draft' => ['Draft', 'neutral'],
                            default => [ucfirst((string) $journal->status), 'neutral'],
                        };
                    } elseif ($isLeaveDay) {
                        [$jLabel, $jVariant] = ['Tidak Wajib', 'neutral'];
                    } elseif ($isPendingTodayCheckin) {
                        [$jLabel, $jVariant] = ['Belum Isi', 'warning'];
                    } elseif ($statusVariant === 'danger') {
                        [$jLabel, $jVariant] = ['Tanpa Jurnal', 'neutral'];
                    } else {
                        [$jLabel, $jVariant] = ['Belum Isi', 'danger'];
                    }

                    $detailParts = [];
                    if ($journal && $journal->activity_description) {
                        $cleanAct = trim((string) preg_replace('/\s+/', ' ', (string) $journal->activity_description));
                        $photoSuffix = ($journal->photos_count ?? 0) > 0 ? " ({$journal->photos_count} foto)" : '';
                        $detailParts[] = 'Jurnal'.$photoSuffix.': '.Str::limit($cleanAct, 95);
                    }
                    $rawNote = $att?->checkout_notes ?: ($isLeaveDay && $matchedLeaveReq ? $matchedLeaveReq->reason : null);
                    if ($rawNote) {
                        $cleanNote = trim((string) preg_replace('/\s+/', ' ', (string) $rawNote));
                        $detailParts[] = 'Ket: '.Str::limit($cleanNote, 85);
                    }
                    if (empty($detailParts) && $isPendingTodayCheckin) {
                        if ($skipAutoAlfa) {
                            $detailParts[] = 'Hari ini (Shift Fleksibel): belum melakukan presensi masuk saat laporan diunduh.';
                        } else {
                            $alfaCutoffLabel = substr((string) ($daySchedule['work_hours']['checkin_alfa'] ?? '11:00:00'), 0, 5);
                            $detailParts[] = "Hari ini (batas masuk {$alfaCutoffLabel}): belum melakukan presensi masuk saat laporan diunduh.";
                        }
                    }

                    $historyRows[] = [
                        'date_str' => $dateStr,
                        'date_label' => $cursor->isoFormat('dd, DD/MM/YY'),
                        'status_label' => $statusLabel,
                        'status_variant' => $statusVariant,
                        'checkin_time' => $checkinTimeStr,
                        'checkout_time' => $checkoutTimeStr,
                        'geofence_label' => $geofenceLabel,
                        'journal_label' => $jLabel,
                        'journal_variant' => $jVariant,
                        'detail_text' => ! empty($detailParts) ? implode(' | ', $detailParts) : '-',
                    ];

                    $cursor->addDay();
                }
            }

            $supervisorName = $spkl->supervisor?->user?->name
                ?: ($company?->contact_person ?: null);

            return [
                'spkl_id' => $spkl->id,
                'company_id' => $company?->id,
                'company_group_key' => $company ? 'company_'.$company->id : 'unplaced',
                'company_name' => $company?->name ?? 'Belum Ditempatkan',
                'company_is_started' => $isCompanyStarted,
                'is_started' => $isStarted,
                'student_id' => $student?->id,
                'student_name' => $student?->user?->name ?? 'Siswa',
                'student_nisn' => $student?->nisn ?? '-',
                'student_nis' => $student?->nis ?? '-',
                'class_name' => $class?->name ?? '-',
                'major_code' => $major?->code ?? '-',
                'major_name' => $major?->name ?? '-',
                'teacher_name' => $spkl->teacher?->user?->name ?? 'Belum Ditugaskan',
                'teacher_nip' => $spkl->teacher?->nip ?? '-',
                'supervisor_name' => $supervisorName,
                'effective_work_days' => $effectiveWorkDays,
                'checkin_count' => $checkinCount,
                'hadir_count' => $hadirCount,
                'terlambat_count' => $terlambatCount,
                'dinas_count' => $dinasCount,
                'checkout_count' => $checkoutCount,
                'izin_sakit_count' => $izinSakitCount,
                'izin_count' => $izinCount,
                'sakit_count' => $sakitCount,
                'alfa_count' => $alfaCount,
                'belum_absen_count' => $belumAbsenCount,
                'journal_count' => $journalCount,
                'journal_approved_count' => $journalApprovedCount,
                'history_rows' => $historyRows,
            ];
        });

        $groupCounts = $studentRecords
            ->groupBy('company_group_key')
            ->map(fn (Collection $group) => $group->count());

        $seenInGroup = [];
        $companyOrderMap = [];
        $nextCompanyOrder = 1;

        $studentRecords = $studentRecords->map(function (array $record) use (
            $groupCounts,
            &$seenInGroup,
            &$companyOrderMap,
            &$nextCompanyOrder
        ): array {
            $key = $record['company_group_key'];
            $idx = $seenInGroup[$key] ?? 0;
            $seenInGroup[$key] = $idx + 1;
            $size = (int) $groupCounts->get($key, 1);

            if (! isset($companyOrderMap[$key])) {
                $companyOrderMap[$key] = $nextCompanyOrder++;
            }

            $record['company_order'] = $companyOrderMap[$key];
            $record['company_group_index'] = $idx;
            $record['company_group_size'] = $size;
            $record['is_company_group_first'] = $idx === 0;
            $record['is_company_group_last'] = $idx === ($size - 1);

            return $record;
        })->values();

        $totals = [
            'companies_count' => $studentRecords->pluck('company_id')->filter()->unique()->count(),
            'students_count' => $studentRecords->count(),
            'started_students_count' => $studentRecords->where('is_started', true)->count(),
            'teachers_count' => $placements->pluck('teacher_id')->filter()->unique()->count(),
            'effective_work_days' => (int) $studentRecords->sum('effective_work_days'),
            'checkin_count' => (int) $studentRecords->sum('checkin_count'),
            'checkout_count' => (int) $studentRecords->sum('checkout_count'),
            'izin_sakit_count' => (int) $studentRecords->sum('izin_sakit_count'),
            'alfa_count' => (int) $studentRecords->sum('alfa_count'),
            'belum_absen_count' => (int) $studentRecords->sum('belum_absen_count'),
            'journal_count' => (int) $studentRecords->sum('journal_count'),
            'journal_approved_count' => (int) $studentRecords->sum('journal_approved_count'),
        ];

        return [
            'selected_period' => $selectedPeriod,
            'major_id' => $majorId,
            'teacher_status' => $teacherStatusFilter,
            'window' => $window,
            'students' => $studentRecords,
            'totals' => $totals,
        ];
    }
}
