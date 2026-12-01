<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Company;
use App\Models\Journal;
use App\Models\Major;
use App\Models\SchoolClass;
use App\Models\StudentPkl;
use App\Models\SupervisionVisit;
use App\Services\AnnouncementService;
use App\Services\StudentScheduleService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class KepsekController extends Controller
{
    protected function getSchoolId(): int
    {
        return Auth::user()->school_id;
    }

    public function dashboard(AnnouncementService $announcementService)
    {
        $schoolId = $this->getSchoolId();

        $totalActivePkl = StudentPkl::where('school_id', $schoolId)->where('status', 'active')->count();
        $totalCompanies = Company::where('school_id', $schoolId)->count();

        $totalAttendances = Attendance::where('school_id', $schoolId)->count();
        $presentAttendances = Attendance::where('school_id', $schoolId)->whereIn('status', ['hadir', 'terlambat'])->count();
        $attendanceRate = $totalAttendances > 0 ? round(($presentAttendances / $totalAttendances) * 100, 1) : 100;

        $totalJournals = Journal::where('school_id', $schoolId)->count();
        $approvedJournals = Journal::where('school_id', $schoolId)->where('status', 'approved')->count();
        $journalApprovalRate = $totalJournals > 0 ? round(($approvedJournals / $totalJournals) * 100, 1) : 100;

        $majors = Major::where('school_id', $schoolId)->withCount('classes')->get();

        // 1. Tren kehadiran 7 hari terakhir
        $trendDates = collect();
        for ($i = 6; $i >= 0; $i--) {
            $trendDates->push(Carbon::today()->subDays($i)->toDateString());
        }

        $weeklyAttendances = Attendance::where('school_id', $schoolId)
            ->where('date', '>=', Carbon::today()->subDays(6)->toDateString())
            ->get();

        $weeklyTrend = $trendDates->map(function ($date) use ($weeklyAttendances) {
            $dayRecords = $weeklyAttendances->where('date', $date);
            return [
                'date' => Carbon::parse($date)->isoFormat('dd, D MMM'),
                'hadir' => $dayRecords->whereIn('status', ['hadir', 'terlambat'])->count(),
                'izin' => $dayRecords->whereIn('status', ['izin', 'sakit', 'dinas_luar', 'luar_kantor'])->count(),
                'alfa' => $dayRecords->where('status', 'alfa')->count(),
                'total' => $dayRecords->count(),
            ];
        });

        // 2. Siswa Berisiko (memiliki catatan alfa atau keterlambatan tinggi)
        $studentsAtRisk = StudentPkl::where('school_id', $schoolId)
            ->where('status', 'active')
            ->whereHas('attendances', fn($q) => $q->where('status', 'alfa'))
            ->with(['student.user', 'company'])
            ->withCount([
                'attendances as alfa_count' => fn($q) => $q->where('status', 'alfa'),
                'attendances as late_count' => fn($q) => $q->where('status', 'terlambat'),
            ])
            ->orderByDesc('alfa_count')
            ->take(5)
            ->get();

        // 3. Ringkasan Supervisi Guru
        $supervisionCount = SupervisionVisit::where('school_id', $schoolId)->count();
        $startOfMonth = Carbon::today()->startOfMonth()->toDateString();
        $endOfMonth = Carbon::today()->endOfMonth()->toDateString();
        $supervisionThisMonth = SupervisionVisit::where('school_id', $schoolId)
            ->whereBetween('visit_date', [$startOfMonth, $endOfMonth])
            ->count();

        // 4. DU/DI Rekanan Utama dengan Penempatan Siswa Terbanyak
        $topCompanies = Company::where('school_id', $schoolId)
            ->withCount(['studentPkls as active_students_count' => fn($q) => $q->where('status', 'active')])
            ->orderByDesc('active_students_count')
            ->take(4)
            ->get();

        $recentAnnouncements = $announcementService->getLatestForUser(Auth::user(), 3);

        return view('kepsek.dashboard', compact(
            'totalActivePkl',
            'totalCompanies',
            'attendanceRate',
            'journalApprovalRate',
            'majors',
            'weeklyTrend',
            'studentsAtRisk',
            'supervisionCount',
            'supervisionThisMonth',
            'topCompanies',
            'recentAnnouncements'
        ));
    }

    public function rekap(Request $request)
    {
        $schoolId = $this->getSchoolId();
        $month = $request->get('month', Carbon::today()->format('Y-m'));

        $classes = SchoolClass::where('school_id', $schoolId)->with('major')->get();
        $selectedClassId = $request->get('class_id', $classes->first()?->id);

        $rekap = $this->buildRekapMatrix($schoolId, $selectedClassId ? (int) $selectedClassId : null, $month);

        return view('kepsek.rekap', [
            'classes' => $classes,
            'selectedClassId' => $selectedClassId,
            'month' => $month,
            'daysInMonth' => $rekap['daysInMonth'],
            'studentPkls' => $rekap['studentPkls'],
            'rekapRows' => $rekap['rows'],
            'startOfMonth' => $rekap['startOfMonth'],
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

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=Rekap_Presensi_{$schoolClass->name}_{$month}.csv",
        ];

        $callback = function () use ($rows, $daysInMonth) {
            $file = fopen('php://output', 'w');
            // UTF-8 BOM
            fputs($file, "\xEF\xBB\xBF");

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
                $row[] = $item['attendance_rate'] !== null ? ($item['attendance_rate'] . '%') : '-';

                fputcsv($file, $row);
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
                ->whereHas('student', fn ($q) => $q->where('class_id', $classId))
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

                $holiday = $rangePreload['holidays_by_school_date']->get($spkl->school_id . ':' . $dateStr);
                $daySchedule = $scheduleService->resolveDaySchedule($spkl, $dateObj, [
                    'is_school_holiday' => $holiday !== null,
                    'holiday_title' => $holiday?->title,
                    'assignments' => $rangePreload['assignments_by_spkl']->get($spkl->id, collect()),
                    'overrides' => $spkl->company_id
                        ? $rangePreload['overrides_by_company_date']->get($spkl->company_id . ':' . $dateStr, collect())
                        : collect(),
                ]);

                $isOffDay = !$spkl->coversDate($dateObj) || !$daySchedule['is_work_day'] || $daySchedule['is_effective_holiday'];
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
                    'is_off' => $isOffDay && !$record,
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
