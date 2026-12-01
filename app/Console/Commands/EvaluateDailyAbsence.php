<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\StudentPkl;
use App\Services\HolidayService;
use App\Services\StudentScheduleService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class EvaluateDailyAbsence extends Command
{
    protected $signature = 'vokatrack:evaluate-absence';
    protected $description = 'Evaluasi otomatis ketidakhadiran siswa PKL (alfa) pada akhir jam kerja';

    public function handle(HolidayService $holidayService, StudentScheduleService $scheduleService): int
    {
        $today = Carbon::today();
        $todayString = $today->toDateString();

        $this->info("Memulai evaluasi kehadiran untuk tanggal: {$todayString}");

        $alfaCount = 0;
        $holidaySchoolCache = []; // Cache school holiday status: [school_id => bool]

        // Scalable chunking to avoid OOM and batch lookups to prevent N+1 queries
        StudentPkl::with(['company', 'school', 'pklPeriod'])
            ->where('status', 'active')
            ->chunkById(100, function ($activeStudentPkls) use (&$alfaCount, &$holidaySchoolCache, $holidayService, $scheduleService, $today, $todayString) {
                $spklIds = $activeStudentPkls->pluck('id');
                $schedulePreload = $scheduleService->preloadForPlacements($activeStudentPkls, $today);

                // Batch fetch today's attendance and active requests for the whole chunk
                $existingAttendanceIds = Attendance::whereIn('student_pkl_id', $spklIds)
                    ->forDate($todayString)
                    ->pluck('student_pkl_id')
                    ->flip();

                $approvedRequests = AttendanceRequest::whereIn('student_pkl_id', $spklIds)
                    ->where('status', 'approved')
                    ->whereDate('start_date', '<=', $todayString)
                    ->whereDate('end_date', '>=', $todayString)
                    ->get()
                    ->keyBy('student_pkl_id');

                foreach ($activeStudentPkls as $spkl) {
                    // Lewati penempatan yang belum masuk tanggal mulai atau sudah melewati tanggal selesai
                    if (!$spkl->isPklActiveToday()) {
                        continue;
                    }

                    $company = $spkl->company;
                    if (!$company) {
                        continue;
                    }

                    // 0. Check whether company has started PKL
                    // Jika belum mulai, siswa dianulir / belum diwajibkan absen dan tidak dicatat alfa
                    if (!$company->is_pkl_started) {
                        continue;
                    }

                    // 1. Check school holiday status (memoized O(1) lookup per school)
                    if (!array_key_exists($spkl->school_id, $holidaySchoolCache)) {
                        $holidaySchoolCache[$spkl->school_id] = $holidayService->isHoliday($spkl->school_id, $today);
                    }

                    // 2. Resolusi jadwal efektif siswa (shift grup, rotasi periode, override tanggal, & kebijakan libur)
                    $schedule = $scheduleService->resolveDaySchedule($spkl, $today, [
                        'is_school_holiday' => $holidaySchoolCache[$spkl->school_id],
                        'assignments' => $schedulePreload['assignments_by_spkl']->get($spkl->id, collect()),
                        'overrides' => $schedulePreload['overrides_by_company']->get($company->id, collect()),
                    ]);

                    if ($schedule['is_effective_holiday'] || !$schedule['is_work_day']) {
                        continue;
                    }

                    // Check if attendance already logged today (O(1) memory lookup)
                    if (isset($existingAttendanceIds[$spkl->id])) {
                        continue;
                    }

                    // Check if there is an approved attendance request for today (O(1) memory lookup)
                    $hasApprovedRequest = $approvedRequests->get($spkl->id);

                    if ($hasApprovedRequest) {
                        // Record mapped attendance based on request
                        Attendance::create([
                            'school_id' => $spkl->school_id,
                            'student_pkl_id' => $spkl->id,
                            'date' => $todayString,
                            'status' => $hasApprovedRequest->type,
                            'checkout_notes' => 'Otomatis dari pengajuan: ' . $hasApprovedRequest->type,
                        ]);
                        continue;
                    }

                    // Record as ALFA
                    Attendance::create([
                        'school_id' => $spkl->school_id,
                        'student_pkl_id' => $spkl->id,
                        'date' => $todayString,
                        'status' => 'alfa',
                    ]);

                    $alfaCount++;
                }
            });

        $this->info("Evaluasi selesai. Total siswa ditandai alfa: {$alfaCount}");

        return Command::SUCCESS;
    }
}
