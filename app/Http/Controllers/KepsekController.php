<?php

namespace App\Http\Controllers;

use App\Models\Assessment;
use App\Models\Attendance;
use App\Models\Company;
use App\Models\IncidentReport;
use App\Models\Journal;
use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentPkl;
use App\Models\SupervisionVisit;
use App\Services\AnnouncementService;
use App\Services\StudentScheduleService;
use App\Support\CsvSanitizer;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class KepsekController extends Controller
{
    protected function getSchoolId(): int
    {
        return Auth::user()->school_id;
    }

    public function dashboard(Request $request, AnnouncementService $announcementService)
    {
        $schoolId = $this->getSchoolId();
        $todayStr = Carbon::today()->toDateString();

        $allMajors = Major::where('school_id', $schoolId)
            ->withCount([
                'classes',
                'students' => fn ($q) => $q->where('students.nis', 'not like', 'SIM-PKL-%'),
            ])
            ->orderBy('name')
            ->get();

        $periods = PklPeriod::where('school_id', $schoolId)
            ->orderByDesc('is_active')
            ->orderByDesc('start_date')
            ->get();

        $selectedMajorId = $request->filled('major_id') && $request->get('major_id') !== 'all'
            ? (int) $request->get('major_id')
            : null;
        $selectedPeriodId = $request->filled('period_id') && $request->get('period_id') !== 'all'
            ? (int) $request->get('period_id')
            : null;

        // Scope penempatan PKL berdasarkan filter jurusan & periode (eksklusif dari siswa sandbox simulator)
        $spklScopeQuery = StudentPkl::where('school_id', $schoolId)
            ->whereHas('student', fn ($q) => $q->where('nis', 'not like', 'SIM-PKL-%'))
            ->when($selectedMajorId, fn ($q) => $q->whereHas('student.class', fn ($cq) => $cq->where('major_id', $selectedMajorId)))
            ->when($selectedPeriodId, fn ($q) => $q->where('pkl_period_id', $selectedPeriodId));

        $scopedSpklIds = (clone $spklScopeQuery)->pluck('id');
        $activeSpklIds = (clone $spklScopeQuery)->where('status', 'active')->pluck('id');

        $totalActivePkl = $activeSpklIds->count();
        $totalStudents = Student::where('nis', 'not like', 'SIM-PKL-%')
            ->whereHas('user', fn ($q) => $q->where('school_id', $schoolId))
            ->when($selectedMajorId, fn ($q) => $q->whereHas('class', fn ($cq) => $cq->where('major_id', $selectedMajorId)))
            ->count();

        $totalCompanies = Company::where('school_id', $schoolId)->count();
        $activeCompaniesCount = (clone $spklScopeQuery)->where('status', 'active')->distinct('company_id')->count('company_id');

        // 1. Statistik Kehadiran Agregat & Hari Ini (Real-Time Pulse)
        $scopedAttendancesQuery = Attendance::where('school_id', $schoolId)
            ->whereHas('studentPkl.student', fn ($q) => $q->where('nis', 'not like', 'SIM-PKL-%'))
            ->when($selectedMajorId || $selectedPeriodId, fn ($q) => $q->whereIn('student_pkl_id', $scopedSpklIds->isEmpty() ? [-1] : $scopedSpklIds));

        $totalAttendances = (clone $scopedAttendancesQuery)->count();
        $presentAttendances = (clone $scopedAttendancesQuery)->whereIn('status', Attendance::PRESENT_STATUSES)->count();
        $attendanceRate = $totalAttendances > 0 ? round(($presentAttendances / $totalAttendances) * 100, 1) : 100;

        $todayStatusCounts = Attendance::where('school_id', $schoolId)
            ->forDate($todayStr)
            ->when($activeSpklIds->isNotEmpty(), fn ($q) => $q->whereIn('student_pkl_id', $activeSpklIds), fn ($q) => $q->whereRaw('1 = 0'))
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $todayHadir = (int) ($todayStatusCounts['hadir'] ?? 0);
        $todayTerlambat = (int) ($todayStatusCounts['terlambat'] ?? 0);
        $todayDinas = (int) ($todayStatusCounts['dinas_luar'] ?? 0) + (int) ($todayStatusCounts['luar_kantor'] ?? 0);
        $todayPresent = $todayHadir + $todayTerlambat + $todayDinas;
        $todayIzinSakit = (int) ($todayStatusCounts['izin'] ?? 0) + (int) ($todayStatusCounts['sakit'] ?? 0);
        $todayAlfa = (int) ($todayStatusCounts['alfa'] ?? 0);
        $todayRecorded = (int) $todayStatusCounts->sum();
        $todayUnrecorded = max(0, $totalActivePkl - $todayRecorded);
        $todayRate = $totalActivePkl > 0 ? round(($todayPresent / $totalActivePkl) * 100, 1) : 0;

        $todayJournalsCount = Journal::where('school_id', $schoolId)
            ->forDate($todayStr)
            ->when($activeSpklIds->isNotEmpty(), fn ($q) => $q->whereIn('student_pkl_id', $activeSpklIds), fn ($q) => $q->whereRaw('1 = 0'))
            ->count();

        $todayStats = [
            'active_pkl' => $totalActivePkl,
            'hadir' => $todayHadir,
            'terlambat' => $todayTerlambat,
            'dinas' => $todayDinas,
            'present' => $todayPresent,
            'izin_sakit' => $todayIzinSakit,
            'alfa' => $todayAlfa,
            'unrecorded' => $todayUnrecorded,
            'journals_today' => $todayJournalsCount,
            'rate' => $todayRate,
        ];

        // 2. Jurnal & Penilaian
        $scopedJournalsQuery = Journal::where('school_id', $schoolId)
            ->whereHas('studentPkl.student', fn ($q) => $q->where('nis', 'not like', 'SIM-PKL-%'))
            ->when($selectedMajorId || $selectedPeriodId, fn ($q) => $q->whereIn('student_pkl_id', $scopedSpklIds->isEmpty() ? [-1] : $scopedSpklIds));

        $totalJournals = (clone $scopedJournalsQuery)->count();
        $approvedJournals = (clone $scopedJournalsQuery)->where('status', 'approved')->count();
        $pendingJournals = (clone $scopedJournalsQuery)->whereIn('status', ['submitted', 'review_guru', 'pending_teacher', 'pending_dudi'])->count();
        $journalApprovalRate = $totalJournals > 0 ? round(($approvedJournals / $totalJournals) * 100, 1) : 100;

        $assessmentsQuery = Assessment::where('school_id', $schoolId)
            ->whereNotNull('final_score')
            ->whereHas('studentPkl.student', fn ($q) => $q->where('nis', 'not like', 'SIM-PKL-%'))
            ->when($selectedMajorId || $selectedPeriodId, fn ($q) => $q->whereIn('student_pkl_id', $scopedSpklIds->isEmpty() ? [-1] : $scopedSpklIds));
        $gradedCount = (clone $assessmentsQuery)->count();
        $averageFinalScore = $gradedCount > 0 ? round((float) (clone $assessmentsQuery)->avg('final_score'), 1) : null;

        // 3. Tren Kehadiran 7 Hari Terakhir
        $trendDates = collect();
        for ($i = 6; $i >= 0; $i--) {
            $trendDates->push(Carbon::today()->subDays($i)->toDateString());
        }

        $weeklyCountsByDate = (clone $scopedAttendancesQuery)
            ->whereDate('date', '>=', Carbon::today()->subDays(6)->toDateString())
            ->selectRaw('DATE(date) as raw_date, status, COUNT(*) as total')
            ->groupBy('raw_date', 'status')
            ->get()
            ->groupBy('raw_date');

        $weeklyTrend = $trendDates->map(function ($date) use ($weeklyCountsByDate) {
            $dayRows = $weeklyCountsByDate->get($date, collect());
            $sumStatus = fn (array $statuses) => (int) $dayRows->whereIn('status', $statuses)->sum('total');
            $hadir = $sumStatus(['hadir']);
            $terlambat = $sumStatus(['terlambat']);
            $izin = $sumStatus(['izin', 'sakit', 'dinas_luar', 'luar_kantor']);
            $alfa = $sumStatus(['alfa']);
            $total = (int) $dayRows->sum('total');

            return [
                'raw_date' => $date,
                'date' => Carbon::parse($date)->isoFormat('dd, D MMM'),
                'day_short' => Carbon::parse($date)->isoFormat('dd'),
                'hadir' => $hadir + $terlambat,
                'hadir_tepat' => $hadir,
                'terlambat' => $terlambat,
                'izin' => $izin,
                'alfa' => $alfa,
                'total' => $total,
                'rate' => $total > 0 ? round((($hadir + $terlambat) / $total) * 100) : 0,
            ];
        });

        // 4. Siswa Butuh Perhatian (memiliki catatan alfa)
        $studentsAtRisk = (clone $spklScopeQuery)
            ->where('status', 'active')
            ->whereHas('attendances', fn ($q) => $q->where('status', 'alfa'))
            ->with(['student.user', 'student.class.major', 'company'])
            ->withCount([
                'attendances as alfa_count' => fn ($q) => $q->where('status', 'alfa'),
                'attendances as late_count' => fn ($q) => $q->where('status', 'terlambat'),
            ])
            ->orderByDesc('alfa_count')
            ->orderByDesc('late_count')
            ->take(6)
            ->get();

        // 5. Ringkasan Supervisi Guru
        $supervisionCount = SupervisionVisit::where('school_id', $schoolId)->count();
        $startOfMonth = Carbon::today()->startOfMonth()->toDateString();
        $endOfMonth = Carbon::today()->endOfMonth()->toDateString();
        $supervisionThisMonth = SupervisionVisit::where('school_id', $schoolId)
            ->whereBetween('visit_date', [$startOfMonth, $endOfMonth])
            ->count();

        // 6. Laporan Kendala & SOS Aktif / Terbaru
        $incidentsBase = IncidentReport::where('school_id', $schoolId)
            ->whereHas('studentPkl.student', fn ($q) => $q->where('nis', 'not like', 'SIM-PKL-%'))
            ->when($selectedMajorId || $selectedPeriodId, fn ($q) => $q->whereIn('student_pkl_id', $scopedSpklIds->isEmpty() ? [-1] : $scopedSpklIds));
        $openIncidentsCount = (clone $incidentsBase)->whereIn('status', ['submitted', 'in_progress'])->count();
        $recentIncidents = (clone $incidentsBase)
            ->with(['studentPkl.student.user', 'studentPkl.student.class', 'studentPkl.company'])
            ->orderByRaw("CASE WHEN status IN ('submitted', 'in_progress') THEN 0 ELSE 1 END ASC")
            ->latest('created_at')
            ->take(4)
            ->get();

        // 7. Analitik Perbandingan Per Jurusan (pre-agregasi SQL untuk menghindari query N+1 per jurusan)
        $majorActiveCounts = DB::table('student_pkl')
            ->join('students', 'student_pkl.student_id', '=', 'students.id')
            ->join('classes', 'students.class_id', '=', 'classes.id')
            ->where('student_pkl.school_id', $schoolId)
            ->where('student_pkl.status', 'active')
            ->where('students.nis', 'not like', 'SIM-PKL-%')
            ->when($selectedPeriodId, fn ($q) => $q->where('student_pkl.pkl_period_id', $selectedPeriodId))
            ->selectRaw('classes.major_id, COUNT(*) as total')
            ->groupBy('classes.major_id')
            ->pluck('total', 'major_id');

        $presentList = implode("','", Attendance::PRESENT_STATUSES);
        $majorAttendanceStats = DB::table('attendances')
            ->join('student_pkl', 'attendances.student_pkl_id', '=', 'student_pkl.id')
            ->join('students', 'student_pkl.student_id', '=', 'students.id')
            ->join('classes', 'students.class_id', '=', 'classes.id')
            ->where('student_pkl.school_id', $schoolId)
            ->where('students.nis', 'not like', 'SIM-PKL-%')
            ->when($selectedPeriodId, fn ($q) => $q->where('student_pkl.pkl_period_id', $selectedPeriodId))
            ->selectRaw("classes.major_id, COUNT(*) as att_total, SUM(CASE WHEN attendances.status IN ('{$presentList}') THEN 1 ELSE 0 END) as att_present, SUM(CASE WHEN attendances.status = 'alfa' THEN 1 ELSE 0 END) as alfa_count")
            ->groupBy('classes.major_id')
            ->get()
            ->keyBy('major_id');

        $majorJournalStats = DB::table('journals')
            ->join('student_pkl', 'journals.student_pkl_id', '=', 'student_pkl.id')
            ->join('students', 'student_pkl.student_id', '=', 'students.id')
            ->join('classes', 'students.class_id', '=', 'classes.id')
            ->where('student_pkl.school_id', $schoolId)
            ->where('students.nis', 'not like', 'SIM-PKL-%')
            ->when($selectedPeriodId, fn ($q) => $q->where('student_pkl.pkl_period_id', $selectedPeriodId))
            ->selectRaw("classes.major_id, COUNT(*) as j_total, SUM(CASE WHEN journals.status = 'approved' THEN 1 ELSE 0 END) as j_approved")
            ->groupBy('classes.major_id')
            ->get()
            ->keyBy('major_id');

        $majorAssessmentAvg = DB::table('assessments')
            ->join('student_pkl', 'assessments.student_pkl_id', '=', 'student_pkl.id')
            ->join('students', 'student_pkl.student_id', '=', 'students.id')
            ->join('classes', 'students.class_id', '=', 'classes.id')
            ->where('student_pkl.school_id', $schoolId)
            ->where('students.nis', 'not like', 'SIM-PKL-%')
            ->whereNotNull('assessments.final_score')
            ->when($selectedPeriodId, fn ($q) => $q->where('student_pkl.pkl_period_id', $selectedPeriodId))
            ->selectRaw('classes.major_id, AVG(assessments.final_score) as avg_score')
            ->groupBy('classes.major_id')
            ->pluck('avg_score', 'major_id');

        $majorAnalytics = $allMajors->map(function (Major $major) use ($majorActiveCounts, $majorAttendanceStats, $majorJournalStats, $majorAssessmentAvg) {
            $attRow = $majorAttendanceStats->get($major->id);
            $attTotal = (int) ($attRow->att_total ?? 0);
            $attPresent = (int) ($attRow->att_present ?? 0);
            $alfaCount = (int) ($attRow->alfa_count ?? 0);

            $jRow = $majorJournalStats->get($major->id);
            $jTotal = (int) ($jRow->j_total ?? 0);
            $jApproved = (int) ($jRow->j_approved ?? 0);

            $avgScore = $majorAssessmentAvg->get($major->id);

            return [
                'major' => $major,
                'classes_count' => $major->classes_count,
                'students_count' => $major->students_count,
                'active_pkl_count' => (int) ($majorActiveCounts->get($major->id) ?? 0),
                'attendance_rate' => $attTotal > 0 ? round(($attPresent / $attTotal) * 100, 1) : null,
                'journal_rate' => $jTotal > 0 ? round(($jApproved / $jTotal) * 100, 1) : null,
                'alfa_count' => $alfaCount,
                'avg_score' => $avgScore !== null ? round((float) $avgScore, 1) : null,
            ];
        });

        // 8. DU/DI Rekanan Utama dengan Penempatan Siswa Terbanyak
        $topCompanies = Company::where('school_id', $schoolId)
            ->withCount([
                'studentPkls as active_students_count' => fn ($q) => $q->where('status', 'active')
                    ->whereHas('student', fn ($sq) => $sq->where('nis', 'not like', 'SIM-PKL-%'))
                    ->when($selectedMajorId, fn ($mq) => $mq->whereHas('student.class', fn ($cq) => $cq->where('major_id', $selectedMajorId)))
                    ->when($selectedPeriodId, fn ($pq) => $pq->where('pkl_period_id', $selectedPeriodId)),
            ])
            ->orderByDesc('active_students_count')
            ->take(5)
            ->get();

        $majors = $allMajors;
        $recentAnnouncements = $announcementService->getLatestForUser(Auth::user(), 3);

        return view('kepsek.dashboard', compact(
            'totalActivePkl',
            'totalStudents',
            'totalCompanies',
            'activeCompaniesCount',
            'attendanceRate',
            'journalApprovalRate',
            'totalJournals',
            'approvedJournals',
            'pendingJournals',
            'gradedCount',
            'averageFinalScore',
            'todayStats',
            'majors',
            'allMajors',
            'periods',
            'selectedMajorId',
            'selectedPeriodId',
            'majorAnalytics',
            'weeklyTrend',
            'studentsAtRisk',
            'supervisionCount',
            'supervisionThisMonth',
            'openIncidentsCount',
            'recentIncidents',
            'topCompanies',
            'recentAnnouncements'
        ));
    }

    /**
     * Direktori & Monitoring Siswa PKL untuk Kepala Sekolah (lengkap dengan filter & drill-down ke Profil 360°).
     */
    public function students(Request $request)
    {
        $schoolId = $this->getSchoolId();
        $todayStr = Carbon::today()->toDateString();

        $majors = Major::where('school_id', $schoolId)->orderBy('name')->get();
        $classes = SchoolClass::where('school_id', $schoolId)
            ->with('major')
            ->when($request->filled('major_id') && $request->get('major_id') !== 'all', fn ($q) => $q->where('major_id', (int) $request->get('major_id')))
            ->orderBy('name')
            ->get();
        $companies = Company::where('school_id', $schoolId)->orderBy('name')->get();

        $search = trim((string) $request->get('search', ''));
        $majorId = $request->get('major_id', 'all');
        $classId = $request->get('class_id', 'all');
        $companyId = $request->get('company_id', 'all');
        $status = $request->get('status', 'all');
        $risk = $request->get('risk', 'all');

        $query = Student::where('nis', 'not like', 'SIM-PKL-%')
            ->whereHas('user', fn ($q) => $q->where('school_id', $schoolId))
            ->with([
                'user.profile',
                'class.major',
                'activePkl.company',
                'activePkl.teacher.user',
                'activePkl.assessment',
                'activePkl.attendances' => fn ($q) => $q->select('id', 'student_pkl_id', 'date', 'status', 'checkin_time', 'checkout_time'),
                'activePkl.journals' => fn ($q) => $q->select('id', 'student_pkl_id', 'status'),
            ]);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->whereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                    ->orWhere('nisn', 'like', "%{$search}%")
                    ->orWhere('nis', 'like', "%{$search}%")
                    ->orWhereHas('activePkl.company', fn ($cq) => $cq->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('activePkl.teacher.user', fn ($tq) => $tq->where('name', 'like', "%{$search}%"));
            });
        }

        if ($majorId !== '' && $majorId !== 'all') {
            $query->whereHas('class', fn ($q) => $q->where('major_id', (int) $majorId));
        }

        if ($classId !== '' && $classId !== 'all') {
            $query->where('class_id', (int) $classId);
        }

        if ($companyId !== '' && $companyId !== 'all') {
            if ($companyId === 'unassigned') {
                $query->whereDoesntHave('activePkl');
            } else {
                $query->whereHas('activePkl', fn ($q) => $q->where('company_id', (int) $companyId));
            }
        }

        if ($status === 'active') {
            $query->whereHas('activePkl');
        } elseif ($status === 'unplotted') {
            $query->whereDoesntHave('activePkl');
        }

        if ($risk === 'alfa') {
            $query->whereHas('activePkl.attendances', fn ($q) => $q->where('status', 'alfa'));
        } elseif ($risk === 'missing_today') {
            $query->whereHas('activePkl')
                ->whereDoesntHave('activePkl.attendances', fn ($q) => $q->forDate($todayStr));
        } elseif ($risk === 'has_incident') {
            $query->whereHas('studentPkls', function ($q) {
                $q->whereIn('id', IncidentReport::whereIn('status', ['submitted', 'in_progress'])->select('student_pkl_id'));
            });
        }

        $totalFiltered = (clone $query)->count();
        $activeInFilter = (clone $query)->whereHas('activePkl')->count();
        $alfaRiskInFilter = (clone $query)->whereHas('activePkl.attendances', fn ($q) => $q->where('status', 'alfa'))->count();
        $presentTodayInFilter = (clone $query)->whereHas('activePkl.attendances', fn ($q) => $q->forDate($todayStr)->whereIn('status', Attendance::PRESENT_STATUSES))->count();

        $students = $query
            ->join('users', 'students.user_id', '=', 'users.id')
            ->orderBy('users.name')
            ->select('students.*')
            ->paginate(20)
            ->withQueryString();

        $dirStats = [
            'total' => $totalFiltered,
            'active_pkl' => $activeInFilter,
            'present_today' => $presentTodayInFilter,
            'alfa_risk' => $alfaRiskInFilter,
        ];

        return view('kepsek.students', compact(
            'students',
            'majors',
            'classes',
            'companies',
            'dirStats',
            'todayStr'
        ));
    }

    public function rekap(Request $request)
    {
        $schoolId = $this->getSchoolId();
        $month = $request->get('month', Carbon::today()->format('Y-m'));

        $classes = SchoolClass::where('school_id', $schoolId)->with('major')->orderBy('name')->get();
        $selectedClassId = $request->get('class_id', $classes->first()?->id);

        $rekap = $this->buildRekapMatrix($schoolId, $selectedClassId ? (int) $selectedClassId : null, $month);

        $rows = $rekap['rows'];
        $rates = $rows->pluck('attendance_rate')->filter(fn ($v) => $v !== null);
        $classSummary = [
            'avg_rate' => $rates->isNotEmpty() ? round((float) $rates->avg(), 1) : 0,
            'total_hadir' => $rows->sum(fn ($r) => $r['counts']['H'] + $r['counts']['T'] + $r['counts']['DL'] + $r['counts']['LK']),
            'total_terlambat' => $rows->sum(fn ($r) => $r['counts']['T']),
            'total_izin_sakit' => $rows->sum(fn ($r) => $r['counts']['I'] + $r['counts']['S']),
            'total_alfa' => $rows->sum(fn ($r) => $r['counts']['A']),
        ];

        return view('kepsek.rekap', [
            'classes' => $classes,
            'selectedClassId' => $selectedClassId,
            'month' => $month,
            'daysInMonth' => $rekap['daysInMonth'],
            'studentPkls' => $rekap['studentPkls'],
            'rekapRows' => $rows,
            'startOfMonth' => $rekap['startOfMonth'],
            'classSummary' => $classSummary,
        ]);
    }

    public function exportRekap(Request $request)
    {
        $schoolId = $this->getSchoolId();
        $month = $request->get('month', Carbon::today()->format('Y-m'));
        $selectedClassId = $request->get('class_id');

        $schoolClass = SchoolClass::where('school_id', $schoolId)->findOrFail($selectedClassId);
        $rekap = $this->buildRekapMatrix($schoolId, $schoolClass->id, $month);
        $daysInMonth = $rekap['daysInMonth'];
        $rows = $rekap['rows'];

        $safeClassName = Str::slug($schoolClass->name, '_');
        $safeMonth = preg_replace('/[^0-9A-Za-z_-]/', '', (string) $month);
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"Rekap_Presensi_{$safeClassName}_{$safeMonth}.csv\"",
        ];

        $callback = function () use ($rows, $daysInMonth) {
            $file = fopen('php://output', 'w');
            // UTF-8 BOM
            fwrite($file, "\xEF\xBB\xBF");

            $header = ['NISN', 'Nama Siswa', 'Grup Shift'];
            for ($d = 1; $d <= $daysInMonth; $d++) {
                $header[] = (string) $d;
            }
            $header = array_merge($header, ['Total Hadir', 'Terlambat', 'Izin', 'Sakit', 'Dinas Luar', 'Luar Kantor', 'Alfa', 'Hari Kerja Efektif', 'Persentase Kehadiran (%)']);
            fputcsv($file, $header);

            foreach ($rows as $item) {
                $spkl = $item['spkl'];
                $row = [
                    $spkl->student->nisn,
                    $spkl->student->user->name,
                    $item['group_name'],
                ];

                for ($d = 1; $d <= $daysInMonth; $d++) {
                    $row[] = $item['cells'][$d]['code'] ?? '-';
                }

                $c = $item['counts'];
                $row[] = $c['H'];
                $row[] = $c['T'];
                $row[] = $c['I'];
                $row[] = $c['S'];
                $row[] = $c['DL'];
                $row[] = $c['LK'];
                $row[] = $c['A'];
                $row[] = $item['scheduled_days'];
                $row[] = $item['attendance_rate'] !== null ? ($item['attendance_rate'].'%') : '-';

                fputcsv($file, CsvSanitizer::escapeRow($row));
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Bangun matriks rekap bulanan berbasis jadwal efektif masing-masing siswa (termasuk shift ganjil-genap & override).
     *
     * @return array<string, mixed>
     */
    protected function buildRekapMatrix(int $schoolId, ?int $classId, string $month): array
    {
        $startOfMonth = Carbon::parse($month)->startOfMonth();
        $endOfMonth = Carbon::parse($month)->endOfMonth();
        $daysInMonth = $startOfMonth->daysInMonth;

        $studentPkls = $classId
            ? StudentPkl::where('school_id', $schoolId)
                ->whereHas('student', fn ($q) => $q->where('class_id', $classId)->where('nis', 'not like', 'SIM-PKL-%'))
                ->with([
                    'student.user',
                    'company',
                    'pklPeriod',
                    'attendances' => function ($q) use ($startOfMonth, $endOfMonth) {
                        $q->whereDate('date', '>=', $startOfMonth->toDateString())
                            ->whereDate('date', '<=', $endOfMonth->toDateString());
                    },
                ])
                ->get()
            : collect();

        $scheduleService = app(StudentScheduleService::class);
        $rangePreload = $scheduleService->preloadForRange($studentPkls, $startOfMonth, $endOfMonth);
        $today = Carbon::today();

        $rows = $studentPkls->map(function (StudentPkl $spkl) use ($startOfMonth, $endOfMonth, $daysInMonth, $scheduleService, $rangePreload, $today) {
            $attMap = $spkl->attendances->keyBy(fn ($a) => Carbon::parse($a->date)->day);
            $counts = ['H' => 0, 'T' => 0, 'I' => 0, 'S' => 0, 'DL' => 0, 'LK' => 0, 'A' => 0];
            $cells = [];

            for ($d = 1; $d <= $daysInMonth; $d++) {
                $dateObj = $startOfMonth->copy()->day($d);
                $dateStr = $dateObj->toDateString();
                $record = $attMap[$d] ?? null;

                $holiday = $rangePreload['holidays_by_school_date']->get($spkl->school_id.':'.$dateStr);
                $daySchedule = $scheduleService->resolveDaySchedule($spkl, $dateObj, [
                    'is_school_holiday' => $holiday !== null,
                    'holiday_title' => $holiday?->title,
                    'assignments' => $rangePreload['assignments_by_spkl']->get($spkl->id, collect()),
                    'overrides' => $spkl->company_id
                        ? $rangePreload['overrides_by_company_date']->get($spkl->company_id.':'.$dateStr, collect())
                        : collect(),
                ]);

                $isOffDay = ! $spkl->coversDate($dateObj) || ! $daySchedule['is_work_day'] || $daySchedule['is_effective_holiday'];
                $code = '-';
                if ($record) {
                    $code = match ($record->status) {
                        'hadir' => 'H',
                        'terlambat' => 'T',
                        'izin' => 'I',
                        'sakit' => 'S',
                        'dinas_luar' => 'DL',
                        'luar_kantor' => 'LK',
                        'alfa' => 'A',
                        default => '-',
                    };
                    if (isset($counts[$code])) {
                        $counts[$code]++;
                    }
                } elseif ($isOffDay) {
                    $code = 'OFF';
                }

                $cells[$d] = [
                    'code' => $code,
                    'is_off' => $isOffDay && ! $record,
                    'attendance' => $record,
                ];
            }

            $summary = $scheduleService->computeAttendanceSummary(
                $spkl,
                $spkl->attendances,
                $startOfMonth,
                $endOfMonth,
                $rangePreload
            );

            $activeAssignment = $scheduleService->resolveActiveAssignment(
                $spkl,
                $today->between($startOfMonth, $endOfMonth) ? $today : $startOfMonth,
                $rangePreload['assignments_by_spkl']->get($spkl->id, collect())
            );

            return [
                'spkl' => $spkl,
                'group_name' => $activeAssignment?->workGroup?->name ?? 'Default DU/DI',
                'cells' => $cells,
                'counts' => $counts,
                'scheduled_days' => $summary['scheduled_total_days'],
                'denominator_days' => $summary['denominator_days'],
                'attendance_rate' => $summary['attendance_rate'],
            ];
        });

        return compact('startOfMonth', 'endOfMonth', 'daysInMonth', 'studentPkls', 'rows');
    }
}
