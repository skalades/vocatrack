<?php

namespace App\Services;

use App\Models\Company;
use App\Models\StudentPkl;
use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\SchoolSetting;
use App\Models\Teacher;
use App\Models\User;
use App\Notifications\RequestStatusUpdatedNotification;
use App\Services\AuditLogService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AttendanceService
{
    public function recordCheckIn(StudentPkl $spkl, array $data, ?GeolocationGuardService $geoGuard = null): Attendance
    {
        $today = Carbon::today()->toDateString();
        $now = Carbon::now();

        $company = $spkl->company;
        $geoGuard = $geoGuard ?? app(GeolocationGuardService::class);

        // Periksa apakah fitur geofencing tenant aktif untuk presensi masuk
        $school = $spkl->school;
        $isTestStudent = $spkl->isTestStudent();
        $approvedFieldDuty = AttendanceRequest::findApprovedFieldDutyForDate($spkl->id, $today);
        $existingToday = Attendance::where('student_pkl_id', $spkl->id)->forDate($today)->first();
        $isFieldDuty = ($approvedFieldDuty !== null) || ($existingToday && $existingToday->isFieldDuty());

        $isSchoolGeofence = $school ? $school->isFeatureEnabled('feature_checkin_geofence', true) : true;
        if ($isTestStudent || $isFieldDuty) {
            $isSchoolGeofence = false;
        }
        $effectiveGps = $isSchoolGeofence && (bool) ($company?->gps_enabled ?? false);

        // 1. Evaluate GPS, accuracy & anti-fake GPS guard
        $geoEval = $geoGuard->evaluateCheckinLocation($company, $data, request()?->userAgent(), $effectiveGps);
        $isWithinRadius = ($isTestStudent || $isFieldDuty) ? true : $geoEval['is_within_radius'];
        $accuracyMeters = $geoEval['accuracy_meters'];
        $isMockDetected = $isTestStudent ? false : $geoEval['is_mock_detected'];

        // Enforce reason when outside radius (or guide to Dinas Luar request)
        if ($effectiveGps && !$isWithinRadius && (empty($data['reason']) || strlen(trim($data['reason'])) < 5)) {
            $distFormatted = number_format((int) round($geoEval['distance_meters'] ?? 0), 0, ',', '.');
            $radiusFormatted = number_format((int) ($company?->radius_meters ?? 100), 0, ',', '.');

            throw ValidationException::withMessages([
                'reason' => "Anda terdeteksi berada di luar radius lokasi DU/DI ({$distFormatted} m dari kantor, batas radius {$radiusFormatted} m). Presensi kamera selfie hanya berlaku di dalam area kantor penugasan. Silakan ajukan izin melalui menu \"Dinas Luar\" di Beranda jika sedang bertugas di luar.",
            ]);
        }

        // 2. Resolve Work Hours & Check Late Status (mempertimbangkan grup shift, override, & shift lintas hari)
        $scheduleService = app(StudentScheduleService::class);
        $daySchedule = $scheduleService->resolveDaySchedule($spkl, $now);
        $workHours = $daySchedule['work_hours'];
        $shiftWindow = $scheduleService->computeShiftWindow($now->copy()->startOfDay(), $workHours);

        if (!$isTestStudent && !$isFieldDuty && $now->lessThan($shiftWindow['start'])) {
            throw ValidationException::withMessages(['time' => 'Tombol presensi baru dapat ditekan mulai pukul ' . substr($workHours['checkin_start'], 0, 5) . ' WIB.']);
        }

        $status = $this->resolveCheckInStatus($now, $shiftWindow, $approvedFieldDuty, $existingToday);

        $checkoutNotes = null;
        if ($isTestStudent) {
            $checkoutNotes = '[SIMULASI] Uji Coba Sistem';
            if (!empty($data['reason'])) {
                $checkoutNotes .= ' | ' . $data['reason'];
            }
        } elseif ($approvedFieldDuty) {
            $checkoutNotes = 'Dinas/Tugas Luar Disetujui: ' . $approvedFieldDuty->reason;
        } elseif (!$isWithinRadius && !empty($data['reason'])) {
            $checkoutNotes = 'Alasan Luar Radius: ' . $data['reason'];
        }
        if ($isMockDetected) {
            $checkoutNotes = ($checkoutNotes ? $checkoutNotes . ' | ' : '') . '[FLAG] Indikasi Fake GPS / Mock Location Terdeteksi';
        }

        // 3. Atomic check and insert with transaction & duplicate constraint protection
        return DB::transaction(function () use ($spkl, $today, $status, $now, $data, $isWithinRadius, $accuracyMeters, $isMockDetected, $checkoutNotes, $approvedFieldDuty) {
            $existing = Attendance::where('student_pkl_id', $spkl->id)
                ->forDate($today)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($existing->isFieldDuty() && empty($existing->checkin_time)) {
                    $mergedNotes = $existing->checkout_notes;
                    if (empty($mergedNotes) && $approvedFieldDuty) {
                        $mergedNotes = 'Dinas/Tugas Luar Disetujui: ' . $approvedFieldDuty->reason;
                    }
                    if ($isMockDetected && (!is_string($mergedNotes) || !str_contains($mergedNotes, '[FLAG]'))) {
                        $mergedNotes = ($mergedNotes ? $mergedNotes . ' | ' : '') . '[FLAG] Indikasi Fake GPS / Mock Location Terdeteksi';
                    }

                    $existing->update([
                        'status' => $status,
                        'checkin_time' => $now->toTimeString(),
                        'checkin_photo_path' => $data['photo_path'] ?? null,
                        'checkin_lat' => $data['latitude'] ?? null,
                        'checkin_lng' => $data['longitude'] ?? null,
                        'is_within_radius' => true,
                        'accuracy_meters' => $accuracyMeters,
                        'is_mock_detected' => $isMockDetected,
                        'checkout_notes' => $mergedNotes,
                    ]);

                    return $existing->fresh();
                }

                throw ValidationException::withMessages(['attendance' => 'Presensi hari ini sudah tercatat.']);
            }

            try {
                return Attendance::create([
                    'school_id' => $spkl->school_id,
                    'student_pkl_id' => $spkl->id,
                    'date' => $today,
                    'status' => $status,
                    'checkin_time' => $now->toTimeString(),
                    'checkin_photo_path' => $data['photo_path'] ?? null,
                    'checkin_lat' => $data['latitude'] ?? null,
                    'checkin_lng' => $data['longitude'] ?? null,
                    'is_within_radius' => $isWithinRadius,
                    'accuracy_meters' => $accuracyMeters,
                    'is_mock_detected' => $isMockDetected,
                    'checkout_notes' => $checkoutNotes,
                ]);
            } catch (\Illuminate\Database\QueryException $e) {
                if (str_contains($e->getMessage(), 'UNIQUE') || str_contains($e->getMessage(), 'Integrity constraint violation')) {
                    throw ValidationException::withMessages(['attendance' => 'Presensi hari ini sudah tercatat.']);
                }
                throw $e;
            }
        });
    }

    public function recordCheckOut(StudentPkl $spkl, array $data, ?GeolocationGuardService $geoGuard = null): Attendance
    {
        $today = Carbon::today()->toDateString();
        $now = Carbon::now();

        $company = $spkl->company;
        $geoGuard = $geoGuard ?? app(GeolocationGuardService::class);

        $school = $spkl->school;
        $isTestStudent = $spkl->isTestStudent();
        $isSchoolGeofenceCheckout = $school ? $school->isFeatureEnabled('feature_checkout_geofence', true) : true;
        if ($isTestStudent) {
            $isSchoolGeofenceCheckout = false;
        }

        // Atomic check-out with pessimistic lock (mendukung shift lintas hari dari check-in kemarin & bebas radius dinas luar)
        return DB::transaction(function () use ($spkl, $today, $now, $data, $company, $geoGuard, $isSchoolGeofenceCheckout) {
            $scheduleService = app(StudentScheduleService::class);

            $attendance = Attendance::where('student_pkl_id', $spkl->id)
                ->forDate($today)
                ->lockForUpdate()
                ->first();

            $shiftDate = $now->copy()->startOfDay();

            if (!$attendance) {
                $yesterday = $now->copy()->subDay()->startOfDay();
                $yesterdayAttendance = Attendance::where('student_pkl_id', $spkl->id)
                    ->forDate($yesterday->toDateString())
                    ->lockForUpdate()
                    ->first();

                if ($yesterdayAttendance && !$yesterdayAttendance->checkout_time && in_array($yesterdayAttendance->status, ['hadir', 'terlambat'], true)) {
                    $yesterdaySchedule = $scheduleService->resolveDaySchedule($spkl, $yesterday);
                    if (!empty($yesterdaySchedule['is_cross_day'])) {
                        $attendance = $yesterdayAttendance;
                        $shiftDate = $yesterday;
                    }
                }
            }

            if (!$attendance) {
                throw ValidationException::withMessages(['checkout' => 'Anda belum melakukan check-in hari ini.']);
            }

            if ($attendance->isNonWorkingStatus()) {
                throw ValidationException::withMessages([
                    'checkout' => 'Status presensi hari ini (' . ucfirst($attendance->status) . ') tidak memerlukan presensi pulang.',
                ]);
            }

            if ($attendance->checkout_time) {
                throw ValidationException::withMessages(['checkout' => 'Check-out untuk hari ini sudah selesai dilakukan.']);
            }

            $shiftSchedule = $scheduleService->resolveDaySchedule($spkl, $shiftDate);
            $workHours = $shiftSchedule['work_hours'];
            $shiftWindow = $scheduleService->computeShiftWindow($shiftDate, $workHours);

            $isFieldDuty = $attendance->isFieldDuty()
                || (AttendanceRequest::findApprovedFieldDutyForDate($spkl->id, $shiftDate->toDateString()) !== null);

            if ($now->lessThan($shiftWindow['checkout_start'])) {
                throw ValidationException::withMessages(['checkout' => 'Check-out baru dapat dilakukan mulai pukul ' . substr($workHours['checkout_start'], 0, 5) . ' WIB.']);
            }

            $effectiveGpsCheckout = $isSchoolGeofenceCheckout && (bool) ($company?->gps_enabled ?? false) && !$isFieldDuty;

            if ($effectiveGpsCheckout) {
                $geoEval = $geoGuard->evaluateCheckinLocation($company, $data, request()?->userAgent(), true);
                $isWithinRadius = $geoEval['is_within_radius'];
                $accuracyMeters = $geoEval['accuracy_meters'];
                $isMockDetected = $geoEval['is_mock_detected'];

                // Enforce reason when outside radius
                if (!$isWithinRadius && (empty($data['reason']) || strlen(trim($data['reason'])) < 5)) {
                    $distFormatted = number_format((int) round($geoEval['distance_meters'] ?? 0), 0, ',', '.');
                    $radiusFormatted = number_format((int) ($company?->radius_meters ?? 100), 0, ',', '.');

                    throw ValidationException::withMessages([
                        'reason' => "Anda berada di luar radius lokasi DU/DI saat absen pulang ({$distFormatted} m dari kantor, batas radius {$radiusFormatted} m). Silakan sertakan alasan penugasan luar radius.",
                    ]);
                }
            } else {
                $geoEval = $geoGuard->evaluateCheckinLocation($company, $data, request()?->userAgent(), false);
                $isWithinRadius = true;
                $accuracyMeters = $geoEval['accuracy_meters'];
                $isMockDetected = $isFieldDuty ? $geoEval['is_mock_detected'] : false;
            }

            // Jangan timpa catatan check-in (alasan luar radius & flag Fake GPS) — itu bukti audit.
            $notes = $attendance->checkout_notes;
            if ($isWithinRadius === false && !empty($data['reason'])) {
                $notes = ($notes ? $notes . ' | ' : '') . 'Alasan Pulang Luar Radius: ' . $data['reason'];
            }
            if ($isMockDetected) {
                $notes = ($notes ? $notes . ' | ' : '') . '[FLAG PULANG] Indikasi Fake GPS Terdeteksi';
            }
            $studentNote = trim((string) ($data['checkout_notes'] ?? ''));
            if ($studentNote !== '') {
                $notes = ($notes ? $notes . ' | ' : '') . 'Catatan Pulang: ' . $studentNote;
            }

            $attendance->update([
                'checkout_time' => $now->toTimeString(),
                'checkout_photo_path' => $data['photo_path'] ?? null,
                'checkout_lat' => $data['latitude'] ?? null,
                'checkout_lng' => $data['longitude'] ?? null,
                'is_checkout_within_radius' => $isWithinRadius,
                'checkout_accuracy_meters' => $accuracyMeters,
                'is_checkout_mock_detected' => $isMockDetected,
                'checkout_notes' => $notes,
            ]);

            return $attendance;
        });
    }

    /**
     * Tentukan status check-in berdasarkan batas jam keterlambatan shift.
     * Jam keterlambatan berlaku seragam baik untuk presensi di kantor maupun Dinas Luar / Luar Kantor.
     */
    protected function resolveCheckInStatus(
        Carbon $now,
        array $shiftWindow,
        ?AttendanceRequest $approvedFieldDuty,
        ?Attendance $existingToday
    ): string {
        if ($now->greaterThan($shiftWindow['late'])) {
            return 'terlambat';
        }

        if ($approvedFieldDuty !== null) {
            return $approvedFieldDuty->type;
        }

        if ($existingToday && $existingToday->isFieldDuty()) {
            return $existingToday->status;
        }

        return 'hadir';
    }

    /**
     * Sinkronkan catatan presensi harian ketika pengajuan izin/sakit/dinas luar disetujui.
     * Jika siswa sudah check-in terlambat pada tanggal dinas luar, status 'terlambat' tetap dipertahankan.
     */
    protected function syncApprovedRequestAttendances(AttendanceRequest $locked, bool $isGuru): void
    {
        $currentDate = Carbon::parse($locked->start_date);
        $endDate = Carbon::parse($locked->end_date);
        $notePrefix = $isGuru ? 'Pengajuan disetujui Guru: ' : 'Disetujui Mentor DU/DI: ';
        $approvalNote = $notePrefix . $locked->reason;
        $isFieldDutyRequest = in_array($locked->type, AttendanceRequest::FIELD_DUTY_TYPES, true);

        while ($currentDate->lessThanOrEqualTo($endDate)) {
            $dateStr = $currentDate->toDateString();
            $existing = Attendance::where('student_pkl_id', $locked->student_pkl_id)
                ->forDate($dateStr)
                ->lockForUpdate()
                ->first();

            $resolvedStatus = $locked->type;
            $resolvedNotes = $approvalNote;

            if ($existing && $isFieldDutyRequest && !empty($existing->checkin_time)) {
                // Pertahankan status terlambat bila siswa sudah terlanjur check-in melewati batas jam masuk
                if ($existing->status === 'terlambat') {
                    $resolvedStatus = 'terlambat';
                }
                if (!empty($existing->checkout_notes) && !str_contains($existing->checkout_notes, $approvalNote)) {
                    $resolvedNotes = $existing->checkout_notes . ' | ' . $approvalNote;
                }
            }

            $attendanceData = [
                'school_id' => $locked->school_id,
                'status' => $resolvedStatus,
                'checkout_notes' => $resolvedNotes,
            ];
            if (!$isGuru || $isFieldDutyRequest) {
                $attendanceData['is_within_radius'] = true;
            }

            if ($existing) {
                $existing->update($attendanceData);
            } else {
                Attendance::create(array_merge([
                    'student_pkl_id' => $locked->student_pkl_id,
                    'date' => $dateStr,
                ], $attendanceData));
            }

            $currentDate->addDay();
        }
    }

    public function calculateHaversineDistance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371000; // Earth's radius in meters
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) ** 2 +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * (sin($dLon / 2) ** 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        return $earthRadius * $c;
    }

    public function resolveWorkHours(Company $company, int $schoolId, ?Carbon $date = null): array
    {
        if ($company->override_hours) {
            $hours = $company->resolveCustomWorkHoursForDate($date);
            if (is_array($hours) && isset($hours['checkin_start'], $hours['checkin_late'], $hours['checkout_start'])) {
                return $hours;
            }
        }

        // Get school custom settings or fallback to defaults
        $settings = SchoolSetting::allForSchool($schoolId);

        return [
            'checkin_start' => $settings['checkin_start'] ?? '06:00:00',
            'checkin_late'  => $settings['checkin_late'] ?? '08:00:00',
            'checkin_alfa'  => $settings['checkin_alfa'] ?? '11:00:00',
            'checkout_start'=> $settings['checkout_start'] ?? '16:00:00',
        ];
    }

    /**
     * Temukan record presensi aktif untuk ditampilkan di UI siswa (termasuk sesi shift malam dari kemarin yang belum pulang).
     */
    public function findActiveAttendanceForDisplay(StudentPkl $spkl, ?Carbon $now = null): ?Attendance
    {
        $now ??= Carbon::now();
        $todayStr = $now->toDateString();

        $todayAtt = Attendance::where('student_pkl_id', $spkl->id)
            ->forDate($todayStr)
            ->first();

        if ($todayAtt) {
            return $todayAtt;
        }

        $yesterday = $now->copy()->subDay()->startOfDay();
        $yesterdayAtt = Attendance::where('student_pkl_id', $spkl->id)
            ->forDate($yesterday->toDateString())
            ->first();

        if ($yesterdayAtt && !$yesterdayAtt->checkout_time && in_array($yesterdayAtt->status, ['hadir', 'terlambat'], true)) {
            $scheduleService = app(StudentScheduleService::class);
            $yesterdaySchedule = $scheduleService->resolveDaySchedule($spkl, $yesterday);

            if (!empty($yesterdaySchedule['is_cross_day'])) {
                $todaySchedule = $scheduleService->resolveDaySchedule($spkl, $now->copy()->startOfDay());
                $todayStart = $scheduleService->computeShiftWindow($now->copy()->startOfDay(), $todaySchedule['work_hours'])['start'];

                if (!$todaySchedule['is_work_day'] || $now->lessThan($todayStart)) {
                    return $yesterdayAtt;
                }
            }
        }

        return null;
    }

    /**
     * Resolve comprehensive day status (holidays, weekends, work groups, overrides, work hours, checkout status) for student UI.
     */
    public function getDayAttendanceStatus(StudentPkl $spkl, ?Carbon $date = null, ?Attendance $activeAttendance = null): array
    {
        $date = $date ?? Carbon::today();
        $scheduleService = app(StudentScheduleService::class);
        $shiftDate = $activeAttendance?->date ? Carbon::parse($activeAttendance->date)->startOfDay() : $date->copy()->startOfDay();

        $schedule = $scheduleService->resolveDaySchedule($spkl, $shiftDate);
        $workHours = $schedule['work_hours'] ?? null;
        $now = Carbon::now();
        $canCheckout = false;
        $checkoutStartTime = null;
        $isCrossDay = (bool) ($schedule['is_cross_day'] ?? false);

        if ($workHours && isset($workHours['checkout_start'])) {
            $checkoutStartTime = substr($workHours['checkout_start'], 0, 5);
            $shiftWindow = $scheduleService->computeShiftWindow($shiftDate, $workHours);
            $canCheckout = $now->greaterThanOrEqualTo($shiftWindow['checkout_start']);
        }

        $group = $schedule['work_group'];

        return [
            'is_holiday' => $schedule['is_effective_holiday'],
            'is_calendar_holiday' => $schedule['is_calendar_holiday'],
            'holiday_title' => $schedule['holiday_title'],
            'is_work_day' => $schedule['is_work_day'],
            'is_cross_day' => $isCrossDay,
            'day_name' => $date->locale('id')->isoFormat('dddd'),
            'work_hours' => $workHours,
            'can_checkout' => $canCheckout,
            'checkout_start_time' => $checkoutStartTime,
            'schedule_source' => $schedule['schedule_source'],
            'schedule_reason' => $schedule['schedule_reason'],
            'is_override' => $schedule['is_override'],
            'work_group' => $group ? [
                'id' => $group->id,
                'name' => $group->name,
                'color' => $group->color,
                'schedule_type' => $group->schedule_type,
                'schedule_label' => $group->schedule_label,
            ] : null,
        ];
    }

    /**
     * Process single attendance request with locking and attendance record creation.
     */
    public function processRequest(AttendanceRequest $attRequest, string $action, ?string $notes, User $user): AttendanceRequest
    {
        if (!in_array($action, ['approve', 'reject'])) {
            throw ValidationException::withMessages(['action' => 'Aksi permohonan tidak valid.']);
        }

        $isGuru = $user->hasRole('guru-pembimbing');
        $isDudi = $user->hasRole('pembimbing-dudi');

        if (!$isGuru && !$isDudi) {
            throw ValidationException::withMessages(['role' => 'Pengguna tidak memiliki wewenang memproses permohonan.']);
        }

        $reviewerRole = $isGuru ? 'guru-pembimbing' : 'pembimbing-dudi';
        $status = ($action === 'approve') ? 'approved' : 'rejected';

        return DB::transaction(function () use ($attRequest, $action, $notes, $user, $reviewerRole, $status, $isGuru) {
            $locked = AttendanceRequest::where('id', $attRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages([
                    'status' => 'Permohonan presensi ini sudah diproses sebelumnya (Status: ' . $locked->status . ').'
                ]);
            }

            $locked->update([
                'status' => $status,
                'reviewer_id' => $user->id,
                'reviewer_role' => $reviewerRole,
                'reviewer_notes' => $notes,
                'reviewed_at' => now(),
            ]);

            if ($status === 'approved') {
                $this->syncApprovedRequestAttendances($locked, $isGuru);
            }

            // Notify student
            $studentUser = $locked->studentPkl?->student?->user;
            if ($studentUser) {
                $studentUser->notify(new RequestStatusUpdatedNotification($locked, $status, $notes));
            }

            return $locked;
        });
    }

    /**
     * Bulk process attendance requests with pessimistic lock and batch attendance updates.
     */
    public function bulkProcessRequests(array $requestIds, string $action, ?string $notes, User $user): array
    {
        if (!in_array($action, ['approve', 'reject'])) {
            throw ValidationException::withMessages(['action' => 'Aksi permohonan tidak valid.']);
        }

        $isGuru = $user->hasRole('guru-pembimbing');
        $isDudi = $user->hasRole('pembimbing-dudi');

        if (!$isGuru && !$isDudi) {
            throw ValidationException::withMessages(['role' => 'Pengguna tidak memiliki wewenang memproses permohonan.']);
        }

        $reviewerRole = $isGuru ? 'guru-pembimbing' : 'pembimbing-dudi';
        $status = ($action === 'approve') ? 'approved' : 'rejected';

        $processed = 0;
        $skipped = 0;

        DB::transaction(function () use ($requestIds, $action, $notes, $user, $reviewerRole, $status, $isGuru, $isDudi, &$processed, &$skipped) {
            $requests = AttendanceRequest::whereIn('id', $requestIds)
                ->with('studentPkl')
                ->lockForUpdate()
                ->get();

            foreach ($requests as $locked) {
                // Verify ownership / tenant assignment
                if ($isGuru) {
                    $teacher = $user->teacher;
                    if (!$teacher || $locked->studentPkl->teacher_id !== $teacher->id) {
                        $skipped++;
                        continue;
                    }
                } elseif ($isDudi) {
                    $supervisor = $user->supervisor;
                    if (!$supervisor || $locked->studentPkl->company_id !== $supervisor->company_id) {
                        $skipped++;
                        continue;
                    }
                }

                if ($locked->status !== 'pending') {
                    $skipped++;
                    continue;
                }

                $locked->update([
                    'status' => $status,
                    'reviewer_id' => $user->id,
                    'reviewer_role' => $reviewerRole,
                    'reviewer_notes' => $notes,
                    'reviewed_at' => now(),
                ]);

                if ($status === 'approved') {
                    $this->syncApprovedRequestAttendances($locked, $isGuru);
                }

                // Notify student
                $studentUser = $locked->studentPkl?->student?->user;
                if ($studentUser) {
                    $studentUser->notify(new RequestStatusUpdatedNotification($locked, $status, $notes));
                }

                $processed++;
            }
        });

        return [
            'processed' => $processed,
            'skipped' => $skipped,
        ];
    }

    /**
     * Override or manually record attendance for a supervised student by Teacher.
     * Useful when student cannot check-in (e.g. broken phone, dead battery, emergency).
     */
    public function overrideAttendanceByTeacher(StudentPkl $spkl, Teacher $teacher, array $data): Attendance
    {
        // 1. Authorize: Ensure student is assigned to this teacher
        if ((int) $spkl->teacher_id !== (int) $teacher->id) {
            throw ValidationException::withMessages([
                'student_pkl_id' => 'Siswa ini bukan merupakan siswa bimbingan Anda.',
            ]);
        }

        $actor = $teacher->user ?? Auth::user();
        return $this->performAttendanceOverride($spkl, $actor, 'Guru Pembimbing', 'OVERRIDE GURU', $data);
    }

    /**
     * Override or manually record attendance for a student in the Kajur's headed major.
     */
    public function overrideAttendanceByKajur(StudentPkl $spkl, User $kajurUser, array $data): Attendance
    {
        $headedMajor = $kajurUser->headedMajor();
        $studentMajorId = (int) ($spkl->student?->schoolClass?->major_id ?? 0);

        if (!$headedMajor || (int) $spkl->school_id !== (int) $kajurUser->school_id || $studentMajorId !== (int) $headedMajor->id) {
            throw ValidationException::withMessages([
                'student_pkl_id' => 'Siswa ini tidak berada pada jurusan yang Anda kepalai.',
            ]);
        }

        return $this->performAttendanceOverride($spkl, $kajurUser, 'Kajur', 'OVERRIDE KAJUR', $data);
    }

    private function performAttendanceOverride(
        StudentPkl $spkl,
        User $actor,
        string $actorRoleLabel,
        string $notePrefix,
        array $data
    ): Attendance {
        if ($spkl->status === 'cancelled') {
            throw ValidationException::withMessages([
                'student_pkl_id' => 'Penempatan PKL siswa ini telah dibatalkan dan tidak dapat di-override.',
            ]);
        }

        // 2. Validate date (cannot be future date)
        $date = $data['date'] ?? Carbon::today()->toDateString();
        $carbonDate = Carbon::parse($date);
        if ($carbonDate->isFuture()) {
            throw ValidationException::withMessages([
                'date' => 'Tanggal presensi tidak boleh melebihi hari ini.',
            ]);
        }

        $scope = $data['override_scope'] ?? 'full';
        if (!in_array($scope, ['checkin', 'checkout', 'full'], true)) {
            throw ValidationException::withMessages([
                'override_scope' => 'Mode override presensi tidak valid.',
            ]);
        }

        $reason = trim($data['reason'] ?? '');
        if (strlen($reason) < 5) {
            throw ValidationException::withMessages([
                'reason' => 'Alasan override wajib diisi minimal 5 karakter (misal: kendala HP siswa rusak).',
            ]);
        }

        $actorName = $actor->name ?? $actorRoleLabel;
        $explicitCheckin = $this->parseNormalizedOverrideTime($data['checkin_time'] ?? null, 'checkin_time');
        $explicitCheckout = $this->parseNormalizedOverrideTime($data['checkout_time'] ?? null, 'checkout_time');

        $schedule = app(StudentScheduleService::class)->resolveDaySchedule($spkl, $carbonDate);
        $isCrossDay = (bool) ($schedule['is_cross_day'] ?? false);

        if ($scope === 'checkout') {
            if ($explicitCheckout === null) {
                throw ValidationException::withMessages([
                    'checkout_time' => 'Jam pulang wajib diisi untuk override absen pulang.',
                ]);
            }

            $overrideTag = "[{$notePrefix} - PULANG: {$actorName}] {$reason}";

            return DB::transaction(function () use (
                $spkl,
                $actor,
                $actorRoleLabel,
                $actorName,
                $date,
                $isCrossDay,
                $explicitCheckout,
                $overrideTag,
                $reason
            ) {
                $existing = Attendance::where('student_pkl_id', $spkl->id)
                    ->forDate($date)
                    ->lockForUpdate()
                    ->first();

                if (!$existing) {
                    throw ValidationException::withMessages([
                        'student_pkl_id' => 'Siswa belum memiliki presensi masuk pada tanggal tersebut. Lakukan Override Masuk terlebih dahulu.',
                    ]);
                }

                if (!$existing->isPresentForJournal()) {
                    throw ValidationException::withMessages([
                        'student_pkl_id' => 'Status presensi (' . strtoupper(str_replace('_', ' ', $existing->status)) . ') tidak memerlukan absen pulang.',
                    ]);
                }

                if ($existing->isCheckoutOverridden()) {
                    throw ValidationException::withMessages([
                        'checkout_time' => 'Presensi pulang siswa pada tanggal ini sudah pernah di-override.',
                    ]);
                }

                if (!empty($existing->checkout_time)) {
                    throw ValidationException::withMessages([
                        'checkout_time' => 'Presensi pulang siswa pada tanggal ini sudah tercatat.',
                    ]);
                }

                if ($existing->checkin_time !== null && !$isCrossDay && $explicitCheckout < $existing->checkin_time) {
                    throw ValidationException::withMessages([
                        'checkout_time' => 'Jam pulang tidak boleh lebih awal dari jam masuk (kecuali shift lintas hari).',
                    ]);
                }

                $beforeState = [
                    'status' => $existing->status,
                    'checkin_time' => $existing->checkin_time,
                    'checkout_time' => $existing->checkout_time,
                    'checkout_notes' => $existing->checkout_notes,
                    'is_checkout_within_radius' => $existing->is_checkout_within_radius,
                    'is_checkout_mock_detected' => $existing->is_checkout_mock_detected,
                    'checkout_overridden_at' => $existing->checkout_overridden_at?->toIso8601String(),
                ];

                $mergedNotes = $this->buildOverrideCheckoutNotes($existing->checkout_notes, $overrideTag, 'checkout');

                $existing->update([
                    'checkout_time' => $explicitCheckout,
                    'is_checkout_within_radius' => true,
                    'is_checkout_mock_detected' => false,
                    'checkout_overridden_at' => now(),
                    'checkout_overridden_by' => $actor->id,
                    'checkout_notes' => $mergedNotes,
                ]);

                AuditLogService::log(
                    'attendance_override_checkout',
                    'attendance',
                    "{$actorRoleLabel} {$actorName} melakukan override absen pulang pukul {$explicitCheckout} untuk siswa {$spkl->student->user->name} tanggal {$date}. Alasan: {$reason}",
                    $spkl->school,
                    $actor,
                    $beforeState,
                    [
                        'override_scope' => 'checkout',
                        'status' => $existing->status,
                        'checkin_time' => $existing->checkin_time,
                        'checkout_time' => $existing->checkout_time,
                        'checkout_notes' => $existing->checkout_notes,
                        'is_checkout_within_radius' => $existing->is_checkout_within_radius,
                        'is_checkout_mock_detected' => $existing->is_checkout_mock_detected,
                        'reason' => $reason,
                    ]
                );

                return $existing;
            });
        }

        $status = $data['status'] ?? 'hadir';
        $validStatuses = ['hadir', 'terlambat', 'izin', 'sakit', 'dinas_luar', 'luar_kantor', 'alfa'];
        if (!in_array($status, $validStatuses, true)) {
            throw ValidationException::withMessages([
                'status' => 'Status kehadiran tidak valid.',
            ]);
        }

        $tagLabel = $scope === 'checkin' ? "{$notePrefix} - MASUK" : $notePrefix;
        $overrideTag = "[{$tagLabel}: {$actorName}] {$reason}";

        $isNonWorking = in_array($status, Attendance::NON_WORKING_STATUSES, true);
        $clearCheckout = filter_var($data['clear_checkout'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($isNonWorking) {
            $checkinTime = null;
            $checkoutTime = null;
        } else {
            $checkinTime = $explicitCheckin;
            $checkoutTime = ($scope === 'checkin' || $clearCheckout) ? null : $explicitCheckout;

            if ($checkinTime !== null && $checkoutTime !== null && !$isCrossDay && $checkoutTime < $checkinTime) {
                throw ValidationException::withMessages([
                    'checkout_time' => 'Jam pulang tidak boleh lebih awal dari jam masuk (kecuali shift lintas hari).',
                ]);
            }
        }

        return DB::transaction(function () use (
            $spkl,
            $actor,
            $actorRoleLabel,
            $actorName,
            $scope,
            $date,
            $status,
            $isNonWorking,
            $isCrossDay,
            $schedule,
            $checkinTime,
            $checkoutTime,
            $clearCheckout,
            $overrideTag,
            $reason
        ) {
            $existing = Attendance::where('student_pkl_id', $spkl->id)
                ->forDate($date)
                ->lockForUpdate()
                ->first();

            if ($existing && $existing->isCheckinOverridden()) {
                throw ValidationException::withMessages([
                    'student_pkl_id' => 'Presensi masuk/status siswa pada tanggal ini sudah pernah di-override.',
                ]);
            }

            if ($scope === 'full' && $checkoutTime !== null && $existing && $existing->isCheckoutOverridden()) {
                throw ValidationException::withMessages([
                    'checkout_time' => 'Presensi pulang siswa pada tanggal ini sudah pernah di-override.',
                ]);
            }

            $effectiveCheckinTime = null;
            $effectiveCheckoutTime = null;

            if (!$isNonWorking) {
                $effectiveCheckinTime = $checkinTime ?? $existing?->checkin_time;
                if (empty($effectiveCheckinTime)) {
                    $workHours = $schedule['work_hours'] ?? null;
                    $effectiveCheckinTime = $workHours['checkin_start'] ?? '07:30:00';
                }

                if ($scope === 'checkin') {
                    $effectiveCheckoutTime = $existing?->checkout_time;
                } else {
                    $effectiveCheckoutTime = $clearCheckout ? null : ($checkoutTime ?? $existing?->checkout_time);
                }

                if (
                    $effectiveCheckinTime !== null
                    && $effectiveCheckoutTime !== null
                    && !$isCrossDay
                    && $effectiveCheckoutTime < $effectiveCheckinTime
                ) {
                    throw ValidationException::withMessages([
                        'checkout_time' => 'Jam pulang tidak boleh lebih awal dari jam masuk (kecuali shift lintas hari).',
                    ]);
                }
            }

            $mergedNotes = $this->buildOverrideCheckoutNotes($existing?->checkout_notes, $overrideTag, $scope);

            $isCheckoutWithinRadius = null;
            $isCheckoutMockDetected = false;
            $checkoutOverriddenAt = null;
            $checkoutOverriddenBy = null;

            if (!$isNonWorking && $effectiveCheckoutTime !== null) {
                if ($checkoutTime !== null) {
                    $isCheckoutWithinRadius = true;
                    $isCheckoutMockDetected = false;
                    $checkoutOverriddenAt = now();
                    $checkoutOverriddenBy = $actor->id;
                } else {
                    $isCheckoutWithinRadius = $existing?->is_checkout_within_radius ?? true;
                    $isCheckoutMockDetected = (bool) ($existing?->is_checkout_mock_detected ?? false);
                    $checkoutOverriddenAt = $existing?->checkout_overridden_at;
                    $checkoutOverriddenBy = $existing?->checkout_overridden_by;
                }
            }

            $isMockDetected = $isNonWorking
                ? false
                : ($checkinTime !== null ? false : (bool) ($existing?->is_mock_detected ?? false));

            $beforeState = $existing ? [
                'status' => $existing->status,
                'checkin_time' => $existing->checkin_time,
                'checkout_time' => $existing->checkout_time,
                'checkout_notes' => $existing->checkout_notes,
                'is_within_radius' => $existing->is_within_radius,
                'is_checkout_within_radius' => $existing->is_checkout_within_radius,
                'is_mock_detected' => $existing->is_mock_detected,
                'is_checkout_mock_detected' => $existing->is_checkout_mock_detected,
                'checkin_overridden_at' => $existing->checkin_overridden_at?->toIso8601String(),
                'checkout_overridden_at' => $existing->checkout_overridden_at?->toIso8601String(),
            ] : null;

            $payload = [
                'status' => $status,
                'checkin_time' => $effectiveCheckinTime,
                'checkout_time' => $effectiveCheckoutTime,
                'checkout_notes' => $mergedNotes,
                'is_within_radius' => true,
                'is_mock_detected' => $isMockDetected,
                'checkin_overridden_at' => now(),
                'checkin_overridden_by' => $actor->id,
                'is_checkout_within_radius' => $isCheckoutWithinRadius,
                'is_checkout_mock_detected' => $isCheckoutMockDetected,
                'checkout_overridden_at' => $checkoutOverriddenAt,
                'checkout_overridden_by' => $checkoutOverriddenBy,
            ];

            if ($existing) {
                $existing->update($payload);
                $attendance = $existing;
            } else {
                $attendance = Attendance::create(array_merge([
                    'school_id' => $spkl->school_id,
                    'student_pkl_id' => $spkl->id,
                    'date' => $date,
                ], $payload));
            }

            $auditAction = $scope === 'checkin' ? 'attendance_override_checkin' : 'attendance_override';
            AuditLogService::log(
                $auditAction,
                'attendance',
                "{$actorRoleLabel} {$actorName} melakukan override presensi {$status} untuk siswa {$spkl->student->user->name} tanggal {$date}. Alasan: {$reason}",
                $spkl->school,
                $actor,
                $beforeState,
                [
                    'override_scope' => $scope,
                    'status' => $status,
                    'checkin_time' => $attendance->checkin_time,
                    'checkout_time' => $attendance->checkout_time,
                    'checkout_notes' => $attendance->checkout_notes,
                    'is_within_radius' => $attendance->is_within_radius,
                    'is_checkout_within_radius' => $attendance->is_checkout_within_radius,
                    'is_mock_detected' => $attendance->is_mock_detected,
                    'is_checkout_mock_detected' => $attendance->is_checkout_mock_detected,
                    'reason' => $reason,
                ]
            );

            return $attendance;
        });
    }

    /**
     * Parse and normalize override HH:MM or HH:MM:SS time input into HH:MM:SS.
     */
    private function parseNormalizedOverrideTime(mixed $value, string $field): ?string
    {
        if ($value === null) {
            return null;
        }

        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }

        foreach (['H:i', 'H:i:s'] as $format) {
            try {
                $parsed = Carbon::createFromFormat($format, $raw);
                if ($parsed !== false && $parsed->format($format) === $raw) {
                    return $parsed->format('H:i:s');
                }
            } catch (\Throwable) {
                // Continue trying other supported formats
            }
        }

        throw ValidationException::withMessages([
            $field => 'Format waktu tidak valid. Gunakan format jam 24-jam (HH:MM).',
        ]);
    }

    /**
     * Gabungkan tag override resmi dengan jejak audit penting yang sudah ada (misal flag Fake GPS / alasan luar radius / override sisi lain).
     */
    private function buildOverrideCheckoutNotes(?string $existingNotes, string $overrideTag, string $scope = 'full'): string
    {
        $base = trim($overrideTag);
        if (!is_string($existingNotes) || trim($existingNotes) === '') {
            return $base;
        }

        $auditMarkers = [
            '[FLAG',
            'Alasan Luar Radius:',
            'Alasan Pulang Luar Radius:',
            'Dinas/Tugas Luar Disetujui:',
            'Catatan Pulang:',
            '[SIMULASI]',
        ];

        if ($scope === 'checkout') {
            $auditMarkers[] = '- MASUK:';
        } elseif ($scope === 'checkin') {
            $auditMarkers[] = '- PULANG:';
        }

        $preservedSegments = [];
        foreach (explode(' | ', $existingNotes) as $segment) {
            $segment = trim($segment);
            if ($segment === '') {
                continue;
            }
            if ($scope === 'full' && str_starts_with($segment, '[OVERRIDE ')) {
                continue;
            }
            foreach ($auditMarkers as $marker) {
                if (str_contains($segment, $marker)) {
                    $preservedSegments[] = $segment;
                    break;
                }
            }
        }

        if (empty($preservedSegments)) {
            return $base;
        }

        if ($scope === 'checkout') {
            return implode(' | ', $preservedSegments) . ' | ' . $base;
        }

        return $base . ' | ' . implode(' | ', $preservedSegments);
    }
}
