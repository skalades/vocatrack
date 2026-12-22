<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\StudentPkl;
use App\Services\HolidayService;
use App\Services\StudentScheduleService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class EvaluateDailyAbsence extends Command
{
    protected $signature = 'vokatrack:evaluate-absence';

    protected $description = 'Evaluasi otomatis ketidakhadiran siswa PKL (alfa) pada akhir jam kerja';

    public function handle(HolidayService $holidayService, StudentScheduleService $scheduleService): int
    {
        $now = Carbon::now();
        $today = $now->copy()->startOfDay();
        $todayString = $today->toDateString();
        $yesterday = $today->copy()->subDay();
        $yesterdayString = $yesterday->toDateString();

        $this->info("Memulai evaluasi kehadiran untuk tanggal: {$todayString}");

        $alfaCount = 0;
        $holidaySchoolCache = []; // Cache school holiday status: [school_id:date => bool]

        // Scalable chunking to avoid OOM and batch lookups to prevent N+1 queries
        StudentPkl::with(['company', 'school', 'pklPeriod'])
            ->whereIn('status', ['assigned', 'active'])
            ->whereHas('student', fn ($q) => $q->where('nis', 'not like', 'SIM-PKL-%'))
            ->chunkById(100, function ($activeStudentPkls) use (&$alfaCount, &$holidaySchoolCache, $holidayService, $scheduleService, $now, $today, $todayString, $yesterday, $yesterdayString) {
                $spklIds = $activeStudentPkls->pluck('id');
                $todayPreload = $scheduleService->preloadForPlacements($activeStudentPkls, $today);
                $yesterdayPreload = $scheduleService->preloadForPlacements($activeStudentPkls, $yesterday);

                $existingTodayIds = Attendance::whereIn('student_pkl_id', $spklIds)
                    ->forDate($todayString)
                    ->pluck('student_pkl_id')
                    ->flip();

                $existingYesterdayIds = Attendance::whereIn('student_pkl_id', $spklIds)
                    ->forDate($yesterdayString)
                    ->pluck('student_pkl_id')
                    ->flip();

                $approvedTodayRequests = AttendanceRequest::whereIn('student_pkl_id', $spklIds)
                    ->where('status', 'approved')
                    ->whereDate('start_date', '<=', $todayString)
                    ->whereDate('end_date', '>=', $todayString)
                    ->get()
                    ->groupBy('student_pkl_id');

                $approvedYesterdayRequests = AttendanceRequest::whereIn('student_pkl_id', $spklIds)
                    ->where('status', 'approved')
                    ->whereDate('start_date', '<=', $yesterdayString)
                    ->whereDate('end_date', '>=', $yesterdayString)
                    ->get()
                    ->groupBy('student_pkl_id');

                foreach ($activeStudentPkls as $spkl) {
                    $company = $spkl->company;
                    if (! $company || ! $company->is_pkl_started) {
                        continue;
                    }

                    // A. Evaluasi shift lintas hari (kemarin) yang baru selesai pagi ini
                    if ($spkl->coversDate($yesterday) && ! isset($existingYesterdayIds[$spkl->id])) {
                        $yHolidayKey = $spkl->school_id.':'.$yesterdayString;
                        if (! array_key_exists($yHolidayKey, $holidaySchoolCache)) {
                            $holidaySchoolCache[$yHolidayKey] = $holidayService->isHoliday($spkl->school_id, $yesterday);
                        }

                        $ySchedule = $scheduleService->resolveDaySchedule($spkl, $yesterday, [
                            'is_school_holiday' => $holidaySchoolCache[$yHolidayKey],
                            'assignments' => $yesterdayPreload['assignments_by_spkl']->get($spkl->id, collect()),
                            'overrides' => $yesterdayPreload['overrides_by_company']->get($company->id, collect()),
                        ]);

                        if (! empty($ySchedule['is_cross_day']) && ! $ySchedule['is_effective_holiday'] && $ySchedule['is_work_day']) {
                            $yWindow = $scheduleService->computeShiftWindow($yesterday, $ySchedule['work_hours']);
                            if ($now->greaterThanOrEqualTo($yWindow['checkout_start'])) {
                                $alfaCount += $this->recordAbsenceOrLeave(
                                    $spkl,
                                    $yesterdayString,
                                    $this->resolvePrioritizedApprovedRequest($approvedYesterdayRequests->get($spkl->id, collect()))
                                );
                            }
                        }
                    }

                    // B. Evaluasi hari ini (khusus shift non-lintas-hari)
                    if (! $spkl->coversDate($today) || isset($existingTodayIds[$spkl->id])) {
                        continue;
                    }

                    $tHolidayKey = $spkl->school_id.':'.$todayString;
                    if (! array_key_exists($tHolidayKey, $holidaySchoolCache)) {
                        $holidaySchoolCache[$tHolidayKey] = $holidayService->isHoliday($spkl->school_id, $today);
                    }

                    $schedule = $scheduleService->resolveDaySchedule($spkl, $today, [
                        'is_school_holiday' => $holidaySchoolCache[$tHolidayKey],
                        'assignments' => $todayPreload['assignments_by_spkl']->get($spkl->id, collect()),
                        'overrides' => $todayPreload['overrides_by_company']->get($company->id, collect()),
                    ]);

                    // Shift lintas hari hari ini belum selesai sampai besok pagi -> tunda evaluasi ke besok
                    if (! empty($schedule['is_cross_day'])) {
                        continue;
                    }

                    if ($schedule['is_effective_holiday'] || ! $schedule['is_work_day']) {
                        continue;
                    }

                    $alfaCount += $this->recordAbsenceOrLeave(
                        $spkl,
                        $todayString,
                        $this->resolvePrioritizedApprovedRequest($approvedTodayRequests->get($spkl->id, collect()))
                    );
                }
            });

        $this->info("Evaluasi selesai. Total siswa ditandai alfa: {$alfaCount}");

        return Command::SUCCESS;
    }

    /**
     * Prioritaskan pengajuan izin/sakit (LEAVE_TYPES) dibanding tugas luar jika ada beberapa pengajuan di tanggal yang sama.
     *
     * @param  Collection<int, AttendanceRequest>  $requests
     */
    protected function resolvePrioritizedApprovedRequest(Collection $requests): ?AttendanceRequest
    {
        if ($requests->isEmpty()) {
            return null;
        }

        return $requests->first(fn (AttendanceRequest $req) => in_array($req->type, AttendanceRequest::LEAVE_TYPES, true))
            ?? $requests->first();
    }

    /**
     * Catat izin/sakit dari pengajuan yang disetujui atau tandai alfa.
     * Dinas Luar / Luar Kantor TIDAK membebaskan siswa dari presensi masuk: jika tidak check-in sampai akhir hari, tetap tercatat Alfa.
     */
    protected function recordAbsenceOrLeave(StudentPkl $spkl, string $dateString, ?AttendanceRequest $approvedRequest): int
    {
        if ($approvedRequest && in_array($approvedRequest->type, AttendanceRequest::LEAVE_TYPES, true)) {
            Attendance::create([
                'school_id' => $spkl->school_id,
                'student_pkl_id' => $spkl->id,
                'date' => $dateString,
                'status' => $approvedRequest->type,
                'checkout_notes' => 'Otomatis dari pengajuan: '.$approvedRequest->type,
            ]);

            return 0;
        }

        // Jika perusahaan memakai Mode Shift Fleksibel dengan opsi tunda auto-alfa (libur acak), jangan catat alfa otomatis
        if ($spkl->company?->shouldSkipAutoAlfa()) {
            return 0;
        }

        $alfaNotes = ($approvedRequest && in_array($approvedRequest->type, AttendanceRequest::FIELD_DUTY_TYPES, true))
            ? 'Alfa: Tidak melakukan presensi masuk pada jadwal '.str_replace('_', ' ', $approvedRequest->type)
            : null;

        Attendance::create([
            'school_id' => $spkl->school_id,
            'student_pkl_id' => $spkl->id,
            'date' => $dateString,
            'status' => 'alfa',
            'checkout_notes' => $alfaNotes,
        ]);

        return 1;
    }
}
