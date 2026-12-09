<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\StudentPasswordResetRequest;
use App\Models\StudentPkl;
use App\Models\Teacher;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class TeacherMonitoringService
{
    public function __construct(
        protected HolidayService $holidayService,
        protected StudentScheduleService $scheduleService
    ) {}

    /**
     * Kumpulkan seluruh data halaman monitoring guru pembimbing beserta daftar siswa yang belum absen.
     *
     * @param  array{date?: mixed, status?: mixed}  $filters
     * @return array{
     *     attendances: LengthAwarePaginator,
     *     stats: array<string, int>,
     *     pendingResetRequests: Collection,
     *     myStudents: Collection,
     *     unrecordedStudents: Collection,
     *     unrecordedTargetDate: string,
     *     unrecordedDateIsToday: bool,
     *     unrecordedDateIsFuture: bool
     * }
     */
    public function getMonitoringData(Teacher $teacher, array $filters = []): array
    {
        $selectedDate = $this->parseFilterDate($filters['date'] ?? null);
        $selectedStatus = is_string($filters['status'] ?? null) ? trim($filters['status']) : '';

        $allSpklIds = StudentPkl::where('teacher_id', $teacher->id)->pluck('id');

        $myStudents = StudentPkl::where('teacher_id', $teacher->id)
            ->whereIn('status', ['assigned', 'active'])
            ->with(['student.user.profile', 'student.class', 'company', 'pklPeriod'])
            ->get();

        $targetDate = $selectedDate ? Carbon::parse($selectedDate)->startOfDay() : Carbon::today();
        $unrecordedTargetDate = $targetDate->toDateString();
        $unrecordedDateIsToday = $targetDate->isToday();
        $unrecordedDateIsFuture = $targetDate->isFuture();

        $schoolId = $teacher->user?->school_id;

        $unrecordedStudents = $this->resolveUnrecordedStudents(
            $myStudents,
            $targetDate,
            $schoolId
        );

        $baseStatsQuery = Attendance::whereIn('student_pkl_id', $allSpklIds);
        if ($selectedDate) {
            $baseStatsQuery->whereDate('date', $selectedDate);
        }

        $stats = [
            'total' => (clone $baseStatsQuery)->count(),
            'hadir' => (clone $baseStatsQuery)->where('status', 'hadir')->count(),
            'late' => (clone $baseStatsQuery)->where('status', 'terlambat')->count(),
            'leave' => (clone $baseStatsQuery)->whereIn('status', ['izin', 'sakit', 'dinas_luar', 'luar_kantor'])->count(),
            'unrecorded' => $unrecordedStudents->count(),
        ];

        $attendances = $this->paginateAttendances($allSpklIds, $selectedDate, $selectedStatus);

        $pendingResetRequests = StudentPasswordResetRequest::where('teacher_id', $teacher->id)
            ->where('status', 'pending')
            ->with('student.user')
            ->latest()
            ->get();

        return [
            'attendances' => $attendances,
            'stats' => $stats,
            'pendingResetRequests' => $pendingResetRequests,
            'myStudents' => $myStudents,
            'unrecordedStudents' => $unrecordedStudents,
            'unrecordedTargetDate' => $unrecordedTargetDate,
            'unrecordedDateIsToday' => $unrecordedDateIsToday,
            'unrecordedDateIsFuture' => $unrecordedDateIsFuture,
        ];
    }

    /**
     * Identifikasi siswa bimbingan aktif yang terjadwal masuk pada tanggal target
     * namun belum memiliki catatan presensi maupun permohonan izin/sakit yang disetujui.
     */
    public function resolveUnrecordedStudents(Collection $placements, Carbon $targetDate, ?int $schoolId): Collection
    {
        if ($placements->isEmpty() || $targetDate->isFuture()) {
            return collect();
        }

        $targetDateString = $targetDate->toDateString();
        $spklIds = $placements->pluck('id');

        $recordedIds = Attendance::whereIn('student_pkl_id', $spklIds)
            ->whereDate('date', $targetDateString)
            ->pluck('student_pkl_id')
            ->flip();

        $requestsBySpkl = AttendanceRequest::whereIn('student_pkl_id', $spklIds)
            ->whereIn('status', ['pending', 'approved'])
            ->whereDate('start_date', '<=', $targetDateString)
            ->whereDate('end_date', '>=', $targetDateString)
            ->get()
            ->groupBy('student_pkl_id');

        $isSchoolHoliday = $schoolId ? $this->holidayService->isHoliday($schoolId, $targetDate) : false;
        $schedulePreload = $this->scheduleService->preloadForPlacements($placements, $targetDate);
        $now = Carbon::now();
        $isToday = $targetDate->isToday();
        $isPast = $targetDate->isPast() && ! $isToday;

        $unrecorded = collect();

        foreach ($placements as $spkl) {
            if ($recordedIds->has($spkl->id)) {
                continue;
            }

            if (! $spkl->coversDate($targetDate)) {
                continue;
            }

            $company = $spkl->company;
            if (! $company || ! $company->is_pkl_started) {
                continue;
            }

            if ($company->shouldSkipAutoAlfa()) {
                continue;
            }

            $schedule = $this->scheduleService->resolveDaySchedule($spkl, $targetDate, [
                'is_school_holiday' => $isSchoolHoliday,
                'assignments' => $schedulePreload['assignments_by_spkl']->get($spkl->id, collect()),
                'overrides' => $schedulePreload['overrides_by_company']->get($company->id, collect()),
            ]);

            if (! empty($schedule['is_effective_holiday']) || empty($schedule['is_work_day'])) {
                continue;
            }

            $reqs = $requestsBySpkl->get($spkl->id, collect());
            if ($reqs->contains(fn ($r) => $r->status === 'approved')) {
                continue;
            }

            $pendingRequest = $reqs->firstWhere('status', 'pending');
            $workHours = $schedule['work_hours'] ?? null;
            $checkinStart = $workHours['checkin_start'] ?? '07:30:00';
            $checkinLate = $workHours['checkin_late'] ?? '08:00:00';
            $isPastLateCutoff = $isPast || ($isToday && $now->format('H:i:s') > $checkinLate);

            $subState = match (true) {
                $pendingRequest !== null => 'pending_request',
                $isPastLateCutoff => 'overdue',
                default => 'waiting',
            };

            $student = $spkl->student;
            $studentUser = $student?->user;

            $unrecorded->push([
                'spkl' => $spkl,
                'student_pkl_id' => $spkl->id,
                'student_name' => $studentUser?->name ?? 'Siswa',
                'student_nisn' => $student?->nisn ?? '-',
                'student_phone' => $studentUser?->wa_number ?: ($studentUser?->profile?->phone ?? null),
                'class_name' => $student?->class?->name ?? '-',
                'company_name' => $company->name ?? 'Mitra DU/DI',
                'date' => $targetDateString,
                'checkin_start' => substr((string) $checkinStart, 0, 5),
                'checkin_late' => substr((string) $checkinLate, 0, 5),
                'sub_state' => $subState,
                'pending_request_type' => $pendingRequest?->type,
                'is_past_late_cutoff' => $isPastLateCutoff,
            ]);
        }

        $priorityOrder = [
            'overdue' => 0,
            'waiting' => 1,
            'pending_request' => 2,
        ];

        return $unrecorded->sortBy([
            fn (array $a, array $b) => ($priorityOrder[$a['sub_state']] ?? 9) <=> ($priorityOrder[$b['sub_state']] ?? 9),
            fn (array $a, array $b) => strcmp(mb_strtolower($a['student_name']), mb_strtolower($b['student_name'])),
        ])->values();
    }

    protected function paginateAttendances(Collection $spklIds, ?string $selectedDate, string $selectedStatus): LengthAwarePaginator
    {
        if ($selectedStatus === 'belum_absen') {
            return Attendance::whereRaw('1 = 0')->paginate(20)->withQueryString();
        }

        $query = Attendance::whereIn('student_pkl_id', $spklIds)
            ->with(['studentPkl.student.user', 'studentPkl.company.workGroups', 'studentPkl.faceProfile', 'workGroup', 'shiftVerifiedBy'])
            ->orderBy('date', 'desc');

        if ($selectedDate) {
            $query->whereDate('date', $selectedDate);
        }

        if ($selectedStatus !== '') {
            $query->where('status', $selectedStatus);
        }

        return $query->paginate(20)->withQueryString();
    }

    protected function parseFilterDate(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', trim($value))->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
