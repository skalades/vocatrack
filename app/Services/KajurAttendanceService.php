<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\StudentPkl;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class KajurAttendanceService
{
    public function __construct(
        protected HolidayService $holidayService,
        protected StudentScheduleService $scheduleService
    ) {}

    /**
     * Resolusi daftar siswa jurusan yang belum memiliki catatan presensi pada tanggal target
     * namun sudah melewati batas jam masuk (checkin_alfa) atau berada pada hari kerja lampau,
     * sehingga dihitung sebagai alfa virtual secara real-time di tingkat Kajur.
     *
     * Catatan: record Attendance yang dihasilkan bersifat virtual (tidak disimpan ke DB)
     * agar siswa yang datang terlambat tetap dapat melakukan check-in menjadi status 'terlambat'.
     *
     * @param  Collection<int, int>  $spklIds
     * @param  array{class_id?: mixed, search?: mixed}  $filters
     * @return Collection<int, Attendance>
     */
    public function resolveVirtualAlfaAttendances(
        int $schoolId,
        Collection $spklIds,
        Carbon $targetDate,
        array $filters = [],
        ?Carbon $now = null
    ): Collection {
        $now ??= Carbon::now();
        $target = $targetDate->copy()->startOfDay();

        if ($spklIds->isEmpty() || $target->isFuture()) {
            return collect();
        }

        $targetDateString = $target->toDateString();
        $isToday = $target->isToday();

        $placementsQuery = StudentPkl::where('school_id', $schoolId)
            ->whereIn('id', $spklIds)
            ->whereIn('status', ['assigned', 'active'])
            ->with([
                'student.user',
                'student.schoolClass',
                'company.workGroups',
                'teacher.user',
                'faceProfile',
                'pklPeriod',
            ]);

        if (! empty($filters['class_id'])) {
            $classId = (int) $filters['class_id'];
            $placementsQuery->whereHas('student', fn ($q) => $q->where('class_id', $classId));
        }

        if (! empty($filters['search'])) {
            $search = '%'.trim((string) $filters['search']).'%';
            $placementsQuery->where(function ($q) use ($search) {
                $q->whereHas('student.user', fn ($uq) => $uq->where('name', 'like', $search))
                    ->orWhereHas('student', fn ($sq) => $sq->where('nisn', 'like', $search)->orWhere('nis', 'like', $search))
                    ->orWhereHas('company', fn ($cq) => $cq->where('name', 'like', $search));
            });
        }

        $placements = $placementsQuery->get();
        if ($placements->isEmpty()) {
            return collect();
        }

        $candidateIds = $placements->pluck('id');

        $recordedIds = Attendance::where('school_id', $schoolId)
            ->whereIn('student_pkl_id', $candidateIds)
            ->whereDate('date', $targetDateString)
            ->pluck('student_pkl_id')
            ->flip();

        $approvedRequestsBySpkl = AttendanceRequest::whereIn('student_pkl_id', $candidateIds)
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $targetDateString)
            ->whereDate('end_date', '>=', $targetDateString)
            ->get()
            ->groupBy('student_pkl_id');

        $isSchoolHoliday = $this->holidayService->isHoliday($schoolId, $target);
        $schedulePreload = $this->scheduleService->preloadForPlacements($placements, $target);

        $virtualAlfas = collect();

        foreach ($placements as $spkl) {
            if ($recordedIds->has($spkl->id)) {
                continue;
            }

            if (! $spkl->coversDate($target)) {
                continue;
            }

            $company = $spkl->company;
            if (! $company || ! $company->is_pkl_started || $company->shouldSkipAutoAlfa()) {
                continue;
            }

            $approvedRequests = $approvedRequestsBySpkl->get($spkl->id, collect());
            $hasApprovedLeave = $approvedRequests->contains(
                fn (AttendanceRequest $req) => in_array($req->type, AttendanceRequest::LEAVE_TYPES, true)
            );
            if ($hasApprovedLeave) {
                continue;
            }

            $schedule = $this->scheduleService->resolveDaySchedule($spkl, $target, [
                'is_school_holiday' => $isSchoolHoliday,
                'assignments' => $schedulePreload['assignments_by_spkl']->get($spkl->id, collect()),
                'overrides' => $schedulePreload['overrides_by_company']->get($company->id, collect()),
            ]);

            if (! empty($schedule['is_effective_holiday']) || empty($schedule['is_work_day'])) {
                continue;
            }

            if ($isToday) {
                if (! empty($schedule['is_cross_day'])) {
                    continue;
                }

                $window = $this->scheduleService->computeShiftWindow($target, $schedule['work_hours']);
                if ($now->lt($window['alfa'])) {
                    continue;
                }
            }

            $fieldDutyReq = $approvedRequests->first(
                fn (AttendanceRequest $req) => in_array($req->type, AttendanceRequest::FIELD_DUTY_TYPES, true)
            );

            $alfaCutoff = substr((string) ($schedule['work_hours']['checkin_alfa'] ?? '11:00:00'), 0, 5);
            $notes = $fieldDutyReq
                ? 'Belum presensi masuk pada jadwal '.str_replace('_', ' ', $fieldDutyReq->type)." (melewati batas {$alfaCutoff} WIB)"
                : "Belum melakukan presensi masuk (melewati batas {$alfaCutoff} WIB)";

            $virtual = new Attendance([
                'school_id' => $schoolId,
                'student_pkl_id' => $spkl->id,
                'date' => $targetDateString,
                'status' => 'alfa',
                'checkout_notes' => $notes,
            ]);
            $virtual->setRelation('studentPkl', $spkl);
            $virtual->setAttribute('is_virtual_alfa', true);

            $virtualAlfas->push($virtual);
        }

        return $virtualAlfas
            ->sortBy(fn (Attendance $att) => mb_strtolower($att->studentPkl?->student?->user?->name ?? ''))
            ->values();
    }
}
