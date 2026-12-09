<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\Company;
use App\Models\CompanyWorkGroup;
use App\Models\Journal;
use App\Models\School;
use App\Models\SchoolSetting;
use App\Models\StudentFaceProfile;
use App\Models\StudentFaceSample;
use App\Models\StudentPkl;
use App\Models\Teacher;
use App\Models\User;
use App\Notifications\RequestStatusUpdatedNotification;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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
        if ($effectiveGps && ! $isWithinRadius && (empty($data['reason']) || strlen(trim($data['reason'])) < 5)) {
            $distFormatted = number_format((int) round($geoEval['distance_meters'] ?? 0), 0, ',', '.');
            $radiusFormatted = number_format((int) ($company?->radius_meters ?? 100), 0, ',', '.');

            throw ValidationException::withMessages([
                'reason' => "Anda terdeteksi berada di luar radius lokasi DU/DI ({$distFormatted} m dari kantor, batas radius {$radiusFormatted} m). Presensi kamera selfie hanya berlaku di dalam area kantor penugasan. Silakan ajukan izin melalui menu \"Dinas Luar\" di Beranda jika sedang bertugas di luar.",
            ]);
        }

        // Cegah check-in baru lewat tengah malam apabila sesi shift malam kemarin masih belum di-check-out
        $activeUnclosed = $this->findActiveAttendanceForDisplay($spkl, $now);
        if ($activeUnclosed && Carbon::parse($activeUnclosed->date)->toDateString() !== $today && ! empty($activeUnclosed->checkin_time)) {
            throw ValidationException::withMessages([
                'attendance' => 'Sesi shift malam sebelumnya belum selesai. Silakan lakukan presensi pulang (check-out) terlebih dahulu.',
            ]);
        }

        // 2. Resolve Work Hours & Check Late Status (mendukung Mode Shift Fleksibel, grup shift, override, & shift lintas hari)
        $scheduleService = app(StudentScheduleService::class);
        $selectedWorkGroup = null;
        $isFlexibleShiftUsed = false;
        $shiftVerificationStatus = null;
        $shiftAnchorDate = $now->copy()->startOfDay();

        $isFlexibleCompany = (bool) ($company?->isFlexibleShiftEnabled() ?? false);
        $hasActiveWorkGroups = $isFlexibleCompany && $company
            ? CompanyWorkGroup::withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->where('is_active', true)
                ->exists()
            : false;

        if ($isFlexibleCompany && $hasActiveWorkGroups) {
            $requestedWorkGroupId = ! empty($data['work_group_id']) ? (int) $data['work_group_id'] : null;
            if (! $requestedWorkGroupId) {
                throw ValidationException::withMessages([
                    'work_group_id' => 'Silakan pilih shift kerja Anda hari ini terlebih dahulu sebelum melakukan presensi.',
                ]);
            }

            $flexShift = $scheduleService->resolveFlexibleShiftOption($spkl, $requestedWorkGroupId, $now);
            $selectedWorkGroup = $flexShift['work_group'];
            $workHours = $flexShift['work_hours'];
            $isFlexibleShiftUsed = true;
            $shiftVerificationStatus = Attendance::SHIFT_VERIFICATION_PENDING;
        } else {
            $daySchedule = $scheduleService->resolveDaySchedule($spkl, $now);
            $workHours = $daySchedule['work_hours'];
            $selectedWorkGroup = $daySchedule['work_group'] ?? null;
        }

        $shiftWindow = $scheduleService->computeShiftWindow($shiftAnchorDate, $workHours);

        // Dukungan check-in lewat tengah malam (00:00 - sebelum jam pulang subuh) untuk shift malam lintas hari yang dimulai kemarin
        if ($now->lessThan($shiftWindow['start'])) {
            $yesterday = $now->copy()->subDay()->startOfDay();
            $yesterdayStr = $yesterday->toDateString();
            $candidateYesterdayHours = null;
            $candidateYesterdayGroup = $selectedWorkGroup;

            if ($isFlexibleShiftUsed && $shiftWindow['is_cross_day']) {
                $candidateYesterdayHours = $workHours;
            } elseif (! $isFlexibleShiftUsed) {
                $ySchedule = $scheduleService->resolveDaySchedule($spkl, $yesterday);
                if (! empty($ySchedule['is_cross_day']) && $ySchedule['is_work_day'] && ! $ySchedule['is_effective_holiday']) {
                    $candidateYesterdayHours = $ySchedule['work_hours'];
                    $candidateYesterdayGroup = $ySchedule['work_group'] ?? null;
                }
            }

            if ($candidateYesterdayHours && $spkl->coversDate($yesterday)) {
                $yesterdayWindow = $scheduleService->computeShiftWindow($yesterday, $candidateYesterdayHours);
                if ($now->greaterThanOrEqualTo($yesterdayWindow['start']) && $now->lessThan($yesterdayWindow['checkout_start'])) {
                    $existingYesterday = Attendance::where('student_pkl_id', $spkl->id)->forDate($yesterdayStr)->first();
                    if (! $existingYesterday || ($existingYesterday->isFieldDuty() && empty($existingYesterday->checkin_time))) {
                        $shiftAnchorDate = $yesterday;
                        $today = $yesterdayStr;
                        $workHours = $candidateYesterdayHours;
                        $selectedWorkGroup = $candidateYesterdayGroup;
                        $shiftWindow = $yesterdayWindow;
                        $existingToday = $existingYesterday;
                        $approvedFieldDuty = AttendanceRequest::findApprovedFieldDutyForDate($spkl->id, $today);
                    }
                }
            }
        }

        if (! $isTestStudent && ! $isFieldDuty && $now->lessThan($shiftWindow['start'])) {
            throw ValidationException::withMessages(['time' => 'Tombol presensi baru dapat ditekan mulai pukul '.substr($workHours['checkin_start'], 0, 5).' WIB.']);
        }

        $status = $this->resolveCheckInStatus($now, $shiftWindow, $approvedFieldDuty, $existingToday);

        $checkoutNotes = null;
        if ($isTestStudent) {
            $checkoutNotes = '[SIMULASI] Uji Coba Sistem';
            if (! empty($data['reason'])) {
                $checkoutNotes .= ' | '.$data['reason'];
            }
        } elseif ($approvedFieldDuty) {
            $checkoutNotes = 'Dinas/Tugas Luar Disetujui: '.$approvedFieldDuty->reason;
        } elseif (! $isWithinRadius && ! empty($data['reason'])) {
            $checkoutNotes = 'Alasan Luar Radius: '.$data['reason'];
        }
        if ($isMockDetected) {
            $checkoutNotes = ($checkoutNotes ? $checkoutNotes.' | ' : '').'[FLAG] Indikasi Fake GPS / Mock Location Terdeteksi';
        }

        // Fast-fail duplikasi check-in sebelum memanggil layanan AI agar tidak membuang inferensi CPU
        if ($existingToday && ! ($existingToday->isFieldDuty() && empty($existingToday->checkin_time))) {
            throw ValidationException::withMessages(['attendance' => 'Presensi hari ini sudah tercatat.']);
        }

        // 2b. Evaluasi Verifikasi Wajah 1:1 (sebelum transaksi DB agar tidak menahan row lock selama HTTP call AI)
        $faceEval = $this->evaluateFaceVerification($spkl, $data['photo_path'] ?? null, 'checkin', $isTestStudent);
        if (! empty($faceEval['flag_note'])) {
            $checkoutNotes = ($checkoutNotes ? $checkoutNotes.' | ' : '').$faceEval['flag_note'];
        }

        // 3. Atomic check and insert with transaction & duplicate constraint protection
        $attendance = DB::transaction(function () use ($spkl, $today, $status, $now, $data, $isWithinRadius, $accuracyMeters, $isMockDetected, $checkoutNotes, $approvedFieldDuty, $faceEval, $selectedWorkGroup, $workHours, $isFlexibleShiftUsed, $shiftVerificationStatus) {
            $existing = Attendance::where('student_pkl_id', $spkl->id)
                ->forDate($today)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($existing->isFieldDuty() && empty($existing->checkin_time)) {
                    $mergedNotes = $existing->checkout_notes;
                    if (empty($mergedNotes) && $approvedFieldDuty) {
                        $mergedNotes = 'Dinas/Tugas Luar Disetujui: '.$approvedFieldDuty->reason;
                    }
                    if ($isMockDetected && (! is_string($mergedNotes) || ! str_contains($mergedNotes, '[FLAG]'))) {
                        $mergedNotes = ($mergedNotes ? $mergedNotes.' | ' : '').'[FLAG] Indikasi Fake GPS / Mock Location Terdeteksi';
                    }
                    if (! empty($faceEval['flag_note']) && (! is_string($mergedNotes) || ! str_contains($mergedNotes, $faceEval['flag_note']))) {
                        $mergedNotes = ($mergedNotes ? $mergedNotes.' | ' : '').$faceEval['flag_note'];
                    }

                    $existing->update([
                        'work_group_id' => $isFlexibleShiftUsed ? $selectedWorkGroup?->id : null,
                        'shift_name_snapshot' => $isFlexibleShiftUsed ? $selectedWorkGroup?->name : null,
                        'shift_work_hours_snapshot' => $isFlexibleShiftUsed ? $workHours : null,
                        'is_flexible_shift' => $isFlexibleShiftUsed,
                        'shift_verification_status' => $shiftVerificationStatus,
                        'status' => $status,
                        'checkin_time' => $now->toTimeString(),
                        'checkin_photo_path' => $data['photo_path'] ?? null,
                        'checkin_lat' => $data['latitude'] ?? null,
                        'checkin_lng' => $data['longitude'] ?? null,
                        'is_within_radius' => true,
                        'accuracy_meters' => $accuracyMeters,
                        'is_mock_detected' => $isMockDetected,
                        'checkin_face_status' => $faceEval['status'],
                        'checkin_face_score' => $faceEval['score'],
                        'checkin_face_matched_sample_id' => $faceEval['matched_sample_id'],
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
                    'work_group_id' => $isFlexibleShiftUsed ? $selectedWorkGroup?->id : null,
                    'shift_name_snapshot' => $isFlexibleShiftUsed ? $selectedWorkGroup?->name : null,
                    'shift_work_hours_snapshot' => $isFlexibleShiftUsed ? $workHours : null,
                    'is_flexible_shift' => $isFlexibleShiftUsed,
                    'shift_verification_status' => $shiftVerificationStatus,
                    'date' => $today,
                    'status' => $status,
                    'checkin_time' => $now->toTimeString(),
                    'checkin_photo_path' => $data['photo_path'] ?? null,
                    'checkin_lat' => $data['latitude'] ?? null,
                    'checkin_lng' => $data['longitude'] ?? null,
                    'is_within_radius' => $isWithinRadius,
                    'accuracy_meters' => $accuracyMeters,
                    'is_mock_detected' => $isMockDetected,
                    'checkin_face_status' => $faceEval['status'],
                    'checkin_face_score' => $faceEval['score'],
                    'checkin_face_matched_sample_id' => $faceEval['matched_sample_id'],
                    'checkout_notes' => $checkoutNotes,
                ]);
            } catch (QueryException $e) {
                if (str_contains($e->getMessage(), 'UNIQUE') || str_contains($e->getMessage(), 'Integrity constraint violation')) {
                    throw ValidationException::withMessages(['attendance' => 'Presensi hari ini sudah tercatat.']);
                }
                throw $e;
            }
        });

        $this->finalizePostAttendanceFaceSample(
            $spkl,
            $attendance,
            StudentFaceSample::SOURCE_CHECKIN,
            $data['photo_path'] ?? null,
            $faceEval
        );

        return $attendance;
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

        // Prasyarat non-locking sebelum memanggil layanan AI agar urutan pesan validasi akurat & hemat CPU
        $scheduleService = app(StudentScheduleService::class);
        $preAttendance = Attendance::where('student_pkl_id', $spkl->id)->forDate($today)->first();
        $preShiftDate = $now->copy()->startOfDay();

        if (! $preAttendance) {
            $yesterday = $now->copy()->subDay()->startOfDay();
            $yesterdayAtt = Attendance::where('student_pkl_id', $spkl->id)->forDate($yesterday->toDateString())->first();
            if ($yesterdayAtt && ! $yesterdayAtt->checkout_time && in_array($yesterdayAtt->status, ['hadir', 'terlambat'], true)) {
                $isYesterdayCrossDay = $yesterdayAtt->hasShiftSnapshot()
                    ? $scheduleService->isCrossDayWorkHours($yesterdayAtt->shift_work_hours_snapshot)
                    : ! empty($scheduleService->resolveDaySchedule($spkl, $yesterday)['is_cross_day']);
                if ($isYesterdayCrossDay) {
                    $preAttendance = $yesterdayAtt;
                    $preShiftDate = $yesterday;
                }
            }
        }

        if (! $preAttendance) {
            throw ValidationException::withMessages(['checkout' => 'Anda belum melakukan check-in hari ini.']);
        }
        if ($preAttendance->isNonWorkingStatus()) {
            throw ValidationException::withMessages([
                'checkout' => 'Status presensi hari ini ('.ucfirst($preAttendance->status).') tidak memerlukan presensi pulang.',
            ]);
        }
        if ($preAttendance->checkout_time) {
            throw ValidationException::withMessages(['checkout' => 'Check-out untuk hari ini sudah selesai dilakukan.']);
        }

        $preWorkHours = $this->resolveEffectiveWorkHoursForAttendance($spkl, $preAttendance, $preShiftDate, $scheduleService);
        $preShiftWindow = $scheduleService->computeShiftWindow($preShiftDate, $preWorkHours);
        if ($now->lessThan($preShiftWindow['checkout_start'])) {
            throw ValidationException::withMessages(['checkout' => 'Check-out baru dapat dilakukan mulai pukul '.substr($preWorkHours['checkout_start'], 0, 5).' WIB.']);
        }

        $preIsFieldDuty = $preAttendance->isFieldDuty()
            || (AttendanceRequest::findApprovedFieldDutyForDate($spkl->id, $preShiftDate->toDateString()) !== null);
        $preEffectiveGps = $isSchoolGeofenceCheckout && (bool) ($company?->gps_enabled ?? false) && ! $preIsFieldDuty;
        if ($preEffectiveGps) {
            $preGeoEval = $geoGuard->evaluateCheckinLocation($company, $data, request()?->userAgent(), true);
            if (! $preGeoEval['is_within_radius'] && (empty($data['reason']) || strlen(trim($data['reason'])) < 5)) {
                $distFormatted = number_format((int) round($preGeoEval['distance_meters'] ?? 0), 0, ',', '.');
                $radiusFormatted = number_format((int) ($company?->radius_meters ?? 100), 0, ',', '.');

                throw ValidationException::withMessages([
                    'reason' => "Anda berada di luar radius lokasi DU/DI saat absen pulang ({$distFormatted} m dari kantor, batas radius {$radiusFormatted} m). Silakan sertakan alasan penugasan luar radius.",
                ]);
            }
        }

        $faceEval = $this->evaluateFaceVerification($spkl, $data['photo_path'] ?? null, 'checkout', $isTestStudent);

        // Atomic check-out with pessimistic lock (mendukung shift lintas hari dari check-in kemarin & bebas radius dinas luar)
        $attendance = DB::transaction(function () use ($spkl, $today, $now, $data, $company, $geoGuard, $isSchoolGeofenceCheckout, $faceEval) {
            $scheduleService = app(StudentScheduleService::class);

            $attendance = Attendance::where('student_pkl_id', $spkl->id)
                ->forDate($today)
                ->lockForUpdate()
                ->first();

            $shiftDate = $now->copy()->startOfDay();

            if (! $attendance) {
                $yesterday = $now->copy()->subDay()->startOfDay();
                $yesterdayAttendance = Attendance::where('student_pkl_id', $spkl->id)
                    ->forDate($yesterday->toDateString())
                    ->lockForUpdate()
                    ->first();

                if ($yesterdayAttendance && ! $yesterdayAttendance->checkout_time && in_array($yesterdayAttendance->status, ['hadir', 'terlambat'], true)) {
                    $isYesterdayCrossDay = $yesterdayAttendance->hasShiftSnapshot()
                        ? $scheduleService->isCrossDayWorkHours($yesterdayAttendance->shift_work_hours_snapshot)
                        : ! empty($scheduleService->resolveDaySchedule($spkl, $yesterday)['is_cross_day']);
                    if ($isYesterdayCrossDay) {
                        $attendance = $yesterdayAttendance;
                        $shiftDate = $yesterday;
                    }
                }
            }

            if (! $attendance) {
                throw ValidationException::withMessages(['checkout' => 'Anda belum melakukan check-in hari ini.']);
            }

            if ($attendance->isNonWorkingStatus()) {
                throw ValidationException::withMessages([
                    'checkout' => 'Status presensi hari ini ('.ucfirst($attendance->status).') tidak memerlukan presensi pulang.',
                ]);
            }

            if ($attendance->checkout_time) {
                throw ValidationException::withMessages(['checkout' => 'Check-out untuk hari ini sudah selesai dilakukan.']);
            }

            $workHours = $this->resolveEffectiveWorkHoursForAttendance($spkl, $attendance, $shiftDate, $scheduleService);
            $shiftWindow = $scheduleService->computeShiftWindow($shiftDate, $workHours);

            $isFieldDuty = $attendance->isFieldDuty()
                || (AttendanceRequest::findApprovedFieldDutyForDate($spkl->id, $shiftDate->toDateString()) !== null);

            if ($now->lessThan($shiftWindow['checkout_start'])) {
                throw ValidationException::withMessages(['checkout' => 'Check-out baru dapat dilakukan mulai pukul '.substr($workHours['checkout_start'], 0, 5).' WIB.']);
            }

            $effectiveGpsCheckout = $isSchoolGeofenceCheckout && (bool) ($company?->gps_enabled ?? false) && ! $isFieldDuty;

            if ($effectiveGpsCheckout) {
                $geoEval = $geoGuard->evaluateCheckinLocation($company, $data, request()?->userAgent(), true);
                $isWithinRadius = $geoEval['is_within_radius'];
                $accuracyMeters = $geoEval['accuracy_meters'];
                $isMockDetected = $geoEval['is_mock_detected'];

                // Enforce reason when outside radius
                if (! $isWithinRadius && (empty($data['reason']) || strlen(trim($data['reason'])) < 5)) {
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
            if ($isWithinRadius === false && ! empty($data['reason'])) {
                $notes = ($notes ? $notes.' | ' : '').'Alasan Pulang Luar Radius: '.$data['reason'];
            }
            if ($isMockDetected) {
                $notes = ($notes ? $notes.' | ' : '').'[FLAG PULANG] Indikasi Fake GPS Terdeteksi';
            }
            if (! empty($faceEval['flag_note'])) {
                $notes = ($notes ? $notes.' | ' : '').$faceEval['flag_note'];
            }
            $studentNote = trim((string) ($data['checkout_notes'] ?? ''));
            if ($studentNote !== '') {
                $notes = ($notes ? $notes.' | ' : '').'Catatan Pulang: '.$studentNote;
            }

            $attendance->update([
                'checkout_time' => $now->toTimeString(),
                'checkout_photo_path' => $data['photo_path'] ?? null,
                'checkout_lat' => $data['latitude'] ?? null,
                'checkout_lng' => $data['longitude'] ?? null,
                'is_checkout_within_radius' => $isWithinRadius,
                'checkout_accuracy_meters' => $accuracyMeters,
                'is_checkout_mock_detected' => $isMockDetected,
                'checkout_face_status' => $faceEval['status'],
                'checkout_face_score' => $faceEval['score'],
                'checkout_face_matched_sample_id' => $faceEval['matched_sample_id'],
                'checkout_notes' => $notes,
            ]);

            return $attendance;
        });

        $this->finalizePostAttendanceFaceSample(
            $spkl,
            $attendance,
            StudentFaceSample::SOURCE_CHECKOUT,
            $data['photo_path'] ?? null,
            $faceEval
        );

        return $attendance;
    }

    /**
     * Evaluasi pencocokan wajah 1:1 sesuai kontrol 2 lapis (SuperAdmin entitlement + kebijakan Admin Sekolah).
     *
     * @return array{
     *     active: bool,
     *     status: ?string,
     *     score: ?float,
     *     matched_sample_id: ?int,
     *     flag_note: ?string,
     *     raw_result: ?array<string, mixed>,
     *     should_bootstrap: bool
     * }
     */
    protected function evaluateFaceVerification(
        StudentPkl $spkl,
        ?string $photoPath,
        string $stage,
        bool $isTestStudent
    ): array {
        $inactive = [
            'active' => false,
            'status' => null,
            'score' => null,
            'matched_sample_id' => null,
            'flag_note' => null,
            'raw_result' => null,
            'should_bootstrap' => false,
            'should_warmup_sample' => false,
        ];

        $school = $spkl->school;
        if ($isTestStudent || ! $school) {
            return $inactive;
        }

        $isActiveForStage = $stage === 'checkout'
            ? $school->isFaceRecognitionActiveForCheckout()
            : $school->isFaceRecognitionActiveForCheckin();

        if (! $isActiveForStage) {
            return $inactive;
        }

        $mode = $school->getFaceRecognitionEffectiveMode();
        $prefix = $stage === 'checkout' ? '[FLAG PULANG]' : '[FLAG]';
        $isSelfieRequiredForStage = $stage === 'checkout'
            ? $school->isFeatureEnabled('feature_checkout_selfie', true)
            : $school->isFeatureEnabled('feature_checkin_selfie', true);

        if (empty($photoPath)) {
            if (! $isSelfieRequiredForStage) {
                return array_merge($inactive, [
                    'active' => true,
                    'status' => Attendance::FACE_STATUS_SKIPPED,
                ]);
            }

            if ($mode === 'strict') {
                $this->throwStrictFaceRejection(
                    'photo_required',
                    'Swafoto kamera wajib disertakan untuk verifikasi wajah presensi.'
                );
            }

            return [
                'active' => true,
                'status' => Attendance::FACE_STATUS_NO_FACE,
                'score' => null,
                'matched_sample_id' => null,
                'flag_note' => "{$prefix} Swafoto Wajah Tidak Dilampirkan",
                'raw_result' => null,
                'should_bootstrap' => false,
                'should_warmup_sample' => false,
            ];
        }

        $minSampleQuality = FaceCalibrationService::MIN_SAMPLE_QUALITY;

        $profile = StudentFaceProfile::withoutGlobalScopes()
            ->where('student_pkl_id', $spkl->id)
            ->first();

        if (! $profile || ! $profile->isReadyForVerification()) {
            $extracted = app(FaceRecognitionService::class)->extractFromStoredPath($photoPath);
            $extStatus = (string) ($extracted['status'] ?? 'service_unavailable');

            if (in_array($extStatus, [Attendance::FACE_STATUS_NO_FACE, Attendance::FACE_STATUS_MULTIPLE_FACES], true)) {
                if ($mode === 'strict') {
                    $msg = $extStatus === Attendance::FACE_STATUS_MULTIPLE_FACES
                        ? 'Presensi ditolak karena terdeteksi lebih dari satu wajah pada frame kamera. Silakan ambil swafoto seorang diri.'
                        : 'Wajah tidak terdeteksi pada swafoto. Pastikan wajah menghadap kamera dengan jelas dan pencahayaan cukup.';

                    $this->throwStrictFaceRejection($extStatus, $msg);
                }

                $flagNote = $extStatus === Attendance::FACE_STATUS_MULTIPLE_FACES
                    ? "{$prefix} Terdeteksi Lebih dari 1 Wajah"
                    : "{$prefix} Wajah Tidak Terdeteksi";

                return [
                    'active' => true,
                    'status' => $extStatus,
                    'score' => null,
                    'matched_sample_id' => null,
                    'flag_note' => $flagNote,
                    'raw_result' => $extracted,
                    'should_bootstrap' => false,
                    'should_warmup_sample' => false,
                ];
            }

            if ($extStatus === 'ok') {
                $quality = (float) ($extracted['quality_score'] ?? 0.0);

                if ($mode === 'strict' && $quality < $minSampleQuality) {
                    $this->throwStrictFaceRejection(
                        'low_quality',
                        'Wajah pada swafoto belum terlihat jelas (terlalu buram, gelap, atau terlalu jauh). Pastikan wajah menghadap kamera dengan pencahayaan cukup.'
                    );
                }

                return [
                    'active' => true,
                    'status' => Attendance::FACE_STATUS_UNCALIBRATED,
                    'score' => null,
                    'matched_sample_id' => null,
                    'flag_note' => null,
                    'raw_result' => $extracted,
                    'should_bootstrap' => true,
                    'should_warmup_sample' => false,
                ];
            }

            return [
                'active' => true,
                'status' => Attendance::FACE_STATUS_SERVICE_UNAVAILABLE,
                'score' => null,
                'matched_sample_id' => null,
                'flag_note' => null,
                'raw_result' => $extracted,
                'should_bootstrap' => false,
                'should_warmup_sample' => false,
            ];
        }

        $isStrictWarmup = $mode === 'strict' && $profile->isInStrictWarmup();
        $threshold = $school->getFaceRecognitionThreshold();
        $result = app(FaceRecognitionService::class)->verifyStoredPhoto(
            $photoPath,
            $profile->centroid_embedding,
            $threshold
        );

        $status = (string) ($result['status'] ?? Attendance::FACE_STATUS_SERVICE_UNAVAILABLE);
        $score = isset($result['similarity_score']) ? (float) $result['similarity_score'] : null;
        $quality = (float) ($result['quality_score'] ?? 0.0);
        $anchorId = $profile->anchor_sample_id ? (int) $profile->anchor_sample_id : null;

        // Pada Strict Mode (baik fase Warm-up maupun penuh), 0 wajah atau >1 wajah WAJIB langsung ditolak.
        if (in_array($status, [Attendance::FACE_STATUS_NO_FACE, Attendance::FACE_STATUS_MULTIPLE_FACES], true)) {
            if ($mode === 'strict') {
                $message = $status === Attendance::FACE_STATUS_MULTIPLE_FACES
                    ? 'Presensi ditolak karena terdeteksi lebih dari satu wajah pada frame kamera. Silakan ambil swafoto seorang diri.'
                    : 'Wajah tidak terdeteksi pada swafoto. Pastikan wajah menghadap kamera dengan jelas dan pencahayaan cukup.';

                $this->throwStrictFaceRejection($status, $message, $score, $threshold);
            }

            $flagNote = $status === Attendance::FACE_STATUS_MULTIPLE_FACES
                ? "{$prefix} Terdeteksi Lebih dari 1 Wajah"
                : "{$prefix} Wajah Tidak Terdeteksi";

            return [
                'active' => true,
                'status' => $status,
                'score' => $score,
                'matched_sample_id' => $anchorId,
                'flag_note' => $flagNote,
                'raw_result' => $result,
                'should_bootstrap' => false,
                'should_warmup_sample' => false,
            ];
        }

        // Pada fase Warm-up Strict Mode (< 3 sampel valid), pastikan kualitas wajah jelas agar layak dijadikan sampel.
        if (
            $isStrictWarmup
            && in_array($status, [Attendance::FACE_STATUS_MATCHED, Attendance::FACE_STATUS_MISMATCH], true)
            && $quality < $minSampleQuality
        ) {
            $this->throwStrictFaceRejection(
                'low_quality',
                'Wajah pada swafoto belum terlihat jelas (terlalu buram, gelap, atau terlalu jauh). Pastikan wajah menghadap kamera dengan pencahayaan cukup.',
                $score,
                $threshold
            );
        }

        if ($status === Attendance::FACE_STATUS_MATCHED) {
            return [
                'active' => true,
                'status' => Attendance::FACE_STATUS_MATCHED,
                'score' => $score,
                'matched_sample_id' => $anchorId,
                'flag_note' => null,
                'raw_result' => $result,
                'should_bootstrap' => false,
                'should_warmup_sample' => $isStrictWarmup,
            ];
        }

        if ($status === Attendance::FACE_STATUS_MISMATCH) {
            if ($mode === 'strict' && ! $isStrictWarmup) {
                $message = 'Verifikasi wajah tidak cocok dengan profil Anda (kemiripan '.round((float) $score).'%, minimal '.round($threshold).'%). Pastikan swafoto diambil langsung oleh pemilik akun dengan pencahayaan cukup.';

                $this->throwStrictFaceRejection(Attendance::FACE_STATUS_MISMATCH, $message, $score, $threshold);
            }

            // Soft Mode atau fase Warm-up Strict Mode (< 3 sampel): lolos + ditandai [FLAG] tanpa memasukkan sampel mismatch ke profil.
            $flagNote = "{$prefix} Wajah Tidak Cocok".($score !== null ? ' - '.round($score).'%' : '');

            return [
                'active' => true,
                'status' => $status,
                'score' => $score,
                'matched_sample_id' => $anchorId,
                'flag_note' => $flagNote,
                'raw_result' => $result,
                'should_bootstrap' => false,
                'should_warmup_sample' => false,
            ];
        }

        return [
            'active' => true,
            'status' => Attendance::FACE_STATUS_SERVICE_UNAVAILABLE,
            'score' => null,
            'matched_sample_id' => $anchorId,
            'flag_note' => null,
            'raw_result' => $result,
            'should_bootstrap' => false,
            'should_warmup_sample' => false,
        ];
    }

    /**
     * Lampirkan metadata terstruktur ke request saat Strict Mode menolak swafoto
     * agar UI kamera siswa dapat menampilkan bottom-sheet interaktif tanpa memecah validasi standar.
     */
    private function throwStrictFaceRejection(string $code, string $message, ?float $score = null, ?float $threshold = null): never
    {
        if (app()->bound('request')) {
            request()->attributes->set('face_verification_error', [
                'code' => $code,
                'score' => $score !== null ? (int) round($score) : null,
                'threshold' => $threshold !== null ? (int) round($threshold) : null,
                'message' => $message,
            ]);
        }

        throw ValidationException::withMessages(['photo' => $message]);
    }

    /**
     * @param  array<string, mixed>  $faceEval
     */
    protected function finalizePostAttendanceFaceSample(
        StudentPkl $spkl,
        Attendance $attendance,
        string $photoSource,
        ?string $photoPath,
        array $faceEval
    ): void {
        if (empty($photoPath) || empty($faceEval['active'])) {
            return;
        }

        try {
            $school = $spkl->school;
            $calibration = app(FaceCalibrationService::class);

            if (! empty($faceEval['should_bootstrap'])) {
                if (is_array($faceEval['raw_result'] ?? null) && (($faceEval['raw_result']['status'] ?? '') === 'ok')) {
                    $calibration->bootstrapFromExtractedData(
                        $spkl,
                        $attendance,
                        $photoSource,
                        $photoPath,
                        $faceEval['raw_result']
                    );
                } else {
                    $calibration->tryBootstrapUncalibratedStudent($spkl, $attendance, $photoSource, $photoPath);
                }

                return;
            }

            if (
                ! empty($faceEval['should_warmup_sample'])
                && ($faceEval['status'] ?? null) === Attendance::FACE_STATUS_MATCHED
                && is_array($faceEval['raw_result'] ?? null)
            ) {
                $calibration->ingestWarmupVerifiedSample(
                    $spkl,
                    $attendance,
                    $photoSource,
                    $photoPath,
                    $faceEval['raw_result']
                );

                return;
            }

            if (
                ($faceEval['status'] ?? null) === Attendance::FACE_STATUS_MATCHED
                && is_array($faceEval['raw_result'] ?? null)
                && ($school?->isFaceAutoSampleEnabled() ?? true)
            ) {
                $calibration->ingestVerifiedLiveSample(
                    $spkl,
                    $attendance,
                    $photoSource,
                    $photoPath,
                    $faceEval['raw_result']
                );
            }
        } catch (\Throwable) {
        }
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
     * - Untuk Dinas Luar / Luar Kantor: TIDAK membuat baris Attendance kosong di muka karena siswa tetap
     *   wajib melakukan Presensi Masuk, Presensi Pulang, dan mengisi Jurnal Harian (hanya diberikan Bebas Radius
     *   selama tanggal start_date s.d. end_date, lalu otomatis kembali ke radius kantor setelahnya).
     *   Jika persetujuan Dinas Luar dilakukan menyusul setelah siswa check-in hari itu, baris check-in tersebut diperbarui.
     * - Untuk Izin / Sakit: Membuat baris Attendance berstatus izin/sakit pada hari kerja efektif dalam periode PKL.
     */
    protected function syncApprovedRequestAttendances(AttendanceRequest $locked, bool $isGuru): void
    {
        $startDate = Carbon::parse($locked->start_date)->startOfDay();
        $endDate = Carbon::parse($locked->end_date)->startOfDay();
        $isSingleDay = $startDate->isSameDay($endDate);
        $currentDate = $startDate->copy();

        $notePrefix = $isGuru ? 'Pengajuan disetujui Guru: ' : 'Disetujui Mentor DU/DI: ';
        $approvalNote = $notePrefix.$locked->reason;
        $isFieldDutyRequest = in_array($locked->type, AttendanceRequest::FIELD_DUTY_TYPES, true);

        $spkl = $locked->relationLoaded('studentPkl') && $locked->studentPkl
            ? $locked->studentPkl
            : $locked->studentPkl()->first();
        $spkl?->loadMissing(['company', 'pklPeriod']);

        // Dinas Luar / Luar Kantor tidak membebaskan siswa dari kewajiban check-in/check-out/jurnal.
        // Hanya perbarui baris yang memang SUDAH check-in (persetujuan retroaktif), jangan buat baris kosong.
        if ($isFieldDutyRequest) {
            while ($currentDate->lessThanOrEqualTo($endDate)) {
                if ($spkl && ! $spkl->coversDate($currentDate)) {
                    $currentDate->addDay();

                    continue;
                }

                $dateStr = $currentDate->toDateString();
                $existing = Attendance::where('student_pkl_id', $locked->student_pkl_id)
                    ->forDate($dateStr)
                    ->lockForUpdate()
                    ->first();

                if ($existing && ! empty($existing->checkin_time)) {
                    $resolvedStatus = $existing->status === 'terlambat' ? 'terlambat' : $locked->type;
                    $resolvedNotes = $approvalNote;
                    if (! empty($existing->checkout_notes) && ! str_contains($existing->checkout_notes, $approvalNote)) {
                        $resolvedNotes = $existing->checkout_notes.' | '.$approvalNote;
                    }

                    $existing->update([
                        'status' => $resolvedStatus,
                        'is_within_radius' => true,
                        'checkout_notes' => $resolvedNotes,
                    ]);
                }

                $currentDate->addDay();
            }

            return;
        }

        $scheduleService = app(StudentScheduleService::class);
        $rangePreload = ($spkl && ! $isSingleDay)
            ? $scheduleService->preloadForRange(collect([$spkl]), $startDate, $endDate)
            : [];

        while ($currentDate->lessThanOrEqualTo($endDate)) {
            if ($spkl && ! $spkl->coversDate($currentDate)) {
                $currentDate->addDay();

                continue;
            }

            $dateStr = $currentDate->toDateString();
            $existing = Attendance::where('student_pkl_id', $locked->student_pkl_id)
                ->forDate($dateStr)
                ->lockForUpdate()
                ->first();

            if (! $existing && $spkl && ! $isSingleDay) {
                $ctx = [];
                if (isset($rangePreload['assignments_by_spkl'])) {
                    $ctx['assignments'] = $rangePreload['assignments_by_spkl']->get($spkl->id, collect());
                }
                if (isset($rangePreload['overrides_by_company_date']) && $spkl->company_id) {
                    $ctx['overrides'] = $rangePreload['overrides_by_company_date']->get($spkl->company_id.':'.$dateStr, collect());
                }
                if (isset($rangePreload['holidays_by_school_date'])) {
                    $holiday = $rangePreload['holidays_by_school_date']->get($spkl->school_id.':'.$dateStr);
                    $ctx['is_school_holiday'] = $holiday !== null;
                    $ctx['holiday_title'] = $holiday?->title;
                }

                $daySchedule = $scheduleService->resolveDaySchedule($spkl, $currentDate, $ctx);
                if (! $daySchedule['is_work_day'] || $daySchedule['is_effective_holiday']) {
                    $currentDate->addDay();

                    continue;
                }
            }

            $attendanceData = [
                'school_id' => $locked->school_id,
                'status' => $locked->type,
                'is_within_radius' => null,
                'checkout_notes' => $approvalNote,
            ];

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
            'checkin_late' => $settings['checkin_late'] ?? '08:00:00',
            'checkin_alfa' => $settings['checkin_alfa'] ?? '11:00:00',
            'checkout_start' => $settings['checkout_start'] ?? '16:00:00',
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

        if ($yesterdayAtt && ! $yesterdayAtt->checkout_time && in_array($yesterdayAtt->status, ['hadir', 'terlambat'], true)) {
            $scheduleService = app(StudentScheduleService::class);
            $isYesterdayCrossDay = $yesterdayAtt->hasShiftSnapshot()
                ? $scheduleService->isCrossDayWorkHours($yesterdayAtt->shift_work_hours_snapshot)
                : ! empty($scheduleService->resolveDaySchedule($spkl, $yesterday)['is_cross_day']);

            if ($isYesterdayCrossDay) {
                $todaySchedule = $scheduleService->resolveDaySchedule($spkl, $now->copy()->startOfDay());
                $todayStart = $scheduleService->computeShiftWindow($now->copy()->startOfDay(), $todaySchedule['work_hours'])['start'];
                $yesterdayWindow = $scheduleService->computeShiftWindow(
                    $yesterday,
                    $this->resolveEffectiveWorkHoursForAttendance($spkl, $yesterdayAtt, $yesterday, $scheduleService)
                );

                $isFlexible = (bool) ($spkl->company?->isFlexibleShiftEnabled() ?? false);
                $withinCrossDayGrace = $isFlexible
                    ? $now->lessThan($yesterdayWindow['checkout_start']->copy()->addHours(4))
                    : (! $todaySchedule['is_work_day'] || $now->lessThan($todayStart));

                if ($withinCrossDayGrace) {
                    return $yesterdayAtt;
                }
            }
        }

        return null;
    }

    /**
     * Resolusi jam kerja efektif untuk record presensi tertentu (prioritaskan snapshot shift saat check-in).
     *
     * @return array<string, string>
     */
    protected function resolveEffectiveWorkHoursForAttendance(
        StudentPkl $spkl,
        Attendance $attendance,
        Carbon $shiftDate,
        StudentScheduleService $scheduleService
    ): array {
        if ($attendance->hasShiftSnapshot()) {
            return $attendance->shift_work_hours_snapshot;
        }

        return $scheduleService->resolveDaySchedule($spkl, $shiftDate)['work_hours'];
    }

    /**
     * Verifikasi atau koreksi shift fleksibel yang dipilih siswa oleh Pembimbing DU/DI, Guru, Kajur, atau Admin Sekolah.
     * Jika dikoreksi ke shift lain, status hadir/terlambat otomatis dihitung ulang berdasarkan jam masuk riil siswa.
     */
    public function verifyOrCorrectFlexibleShift(
        Attendance $attendance,
        string $action,
        User $actor,
        ?int $correctedWorkGroupId = null,
        ?string $notes = null
    ): Attendance {
        if (! in_array($action, ['verify', 'correct'], true)) {
            throw ValidationException::withMessages([
                'action' => 'Tindakan verifikasi shift tidak valid.',
            ]);
        }

        return DB::transaction(function () use ($attendance, $action, $actor, $correctedWorkGroupId, $notes) {
            $locked = Attendance::withoutGlobalScopes()
                ->where('id', $attendance->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isPresentForJournal()) {
                throw ValidationException::withMessages([
                    'attendance' => 'Verifikasi atau koreksi shift hanya berlaku untuk catatan presensi hadir/bekerja.',
                ]);
            }

            $spkl = $locked->studentPkl()->withoutGlobalScopes()->with(['company', 'school'])->firstOrFail();
            $cleanNotes = is_string($notes) && trim($notes) !== '' ? trim($notes) : null;

            if ($action === 'verify') {
                $locked->update([
                    'shift_verification_status' => Attendance::SHIFT_VERIFICATION_VERIFIED,
                    'shift_verified_by' => $actor->id,
                    'shift_verified_at' => Carbon::now(),
                    'shift_verification_notes' => $cleanNotes,
                ]);

                return $locked->fresh();
            }

            if (! $correctedWorkGroupId) {
                throw ValidationException::withMessages([
                    'work_group_id' => 'Pilih shift tujuan koreksi terlebih dahulu.',
                ]);
            }

            $scheduleService = app(StudentScheduleService::class);
            $shiftDate = Carbon::parse($locked->date)->startOfDay();
            $resolved = $scheduleService->resolveFlexibleShiftOption($spkl, $correctedWorkGroupId, $shiftDate);
            $targetGroup = $resolved['work_group'];
            $newHours = $resolved['work_hours'];

            $newStatus = $locked->status;
            if (! empty($locked->checkin_time) && in_array($locked->status, Attendance::PRESENT_STATUSES, true)) {
                $newWindow = $scheduleService->computeShiftWindow($shiftDate, $newHours);
                $checkinTimeStr = substr((string) $locked->checkin_time, 0, 8);
                $checkinAt = Carbon::parse($shiftDate->toDateString().' '.$checkinTimeStr);

                // Deteksi bila jam masuk asli terjadi setelah tengah malam (+1 hari dari tanggal shift)
                $oldHours = $locked->hasShiftSnapshot() ? $locked->shift_work_hours_snapshot : null;
                $wasPostMidnightOnOldShift = $oldHours
                    && $scheduleService->isCrossDayWorkHours($oldHours)
                    && $checkinTimeStr < substr((string) $oldHours['checkin_start'], 0, 8);
                $isPostMidnightOnNewShift = $newWindow['is_cross_day']
                    && $checkinTimeStr < substr((string) $newHours['checkin_start'], 0, 8);

                if ($wasPostMidnightOnOldShift || $isPostMidnightOnNewShift) {
                    $checkinAt->addDay();
                }

                $approvedFieldDuty = AttendanceRequest::findApprovedFieldDutyForDate($spkl->id, $shiftDate->toDateString());
                if ($approvedFieldDuty === null && in_array($locked->status, AttendanceRequest::FIELD_DUTY_TYPES, true)) {
                    // Pertahankan tipe dinas luar/WFH bila berasal dari override/status sebelumnya jika tepat waktu
                    $newStatus = $checkinAt->greaterThan($newWindow['late']) ? 'terlambat' : $locked->status;
                } else {
                    $newStatus = $this->resolveCheckInStatus($checkinAt, $newWindow, $approvedFieldDuty, null);
                }
            }

            $locked->update([
                'work_group_id' => $targetGroup->id,
                'shift_name_snapshot' => $targetGroup->name,
                'shift_work_hours_snapshot' => $newHours,
                'status' => $newStatus,
                'is_flexible_shift' => true,
                'shift_verification_status' => Attendance::SHIFT_VERIFICATION_CORRECTED,
                'shift_verified_by' => $actor->id,
                'shift_verified_at' => Carbon::now(),
                'shift_verification_notes' => $cleanNotes,
            ]);

            return $locked->fresh();
        });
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
        $hasSnapshot = $activeAttendance !== null && $activeAttendance->hasShiftSnapshot();
        $workHours = $hasSnapshot ? $activeAttendance->shift_work_hours_snapshot : ($schedule['work_hours'] ?? null);
        $now = Carbon::now();
        $canCheckout = false;
        $checkoutStartTime = null;
        $isCrossDay = $hasSnapshot
            ? $scheduleService->isCrossDayWorkHours($workHours)
            : (bool) ($schedule['is_cross_day'] ?? false);

        if ($workHours && isset($workHours['checkout_start'])) {
            $checkoutStartTime = substr($workHours['checkout_start'], 0, 5);
            $shiftWindow = $scheduleService->computeShiftWindow($shiftDate, $workHours);
            $canCheckout = $now->greaterThanOrEqualTo($shiftWindow['checkout_start']);
        }

        $company = $spkl->company;
        $isFlexibleEnabled = (bool) ($company?->isFlexibleShiftEnabled() ?? false);
        $flexibleData = ($isFlexibleEnabled && $company)
            ? $scheduleService->getAvailableFlexibleShifts($company, (int) $spkl->school_id, $now)
            : ['shifts' => [], 'recommended_work_group_id' => null];

        $group = $schedule['work_group'];
        $effectiveWorkGroup = null;
        if ($activeAttendance && ! empty($activeAttendance->shift_name_snapshot)) {
            $effectiveWorkGroup = [
                'id' => $activeAttendance->work_group_id,
                'name' => $activeAttendance->shift_name_snapshot,
                'color' => $activeAttendance->workGroup?->color ?? $group?->color ?? 'indigo',
                'schedule_type' => $activeAttendance->workGroup?->schedule_type ?? $group?->schedule_type ?? 'inherit',
                'schedule_label' => $activeAttendance->is_flexible_shift ? 'Shift Fleksibel' : ($group?->schedule_label ?? 'Shift Tercatat'),
            ];
        } elseif ($group) {
            $effectiveWorkGroup = [
                'id' => $group->id,
                'name' => $group->name,
                'color' => $group->color,
                'schedule_type' => $group->schedule_type,
                'schedule_label' => $group->schedule_label,
            ];
        }

        return [
            'is_holiday' => $schedule['is_effective_holiday'],
            'is_calendar_holiday' => $schedule['is_calendar_holiday'],
            'holiday_title' => $schedule['holiday_title'],
            'is_work_day' => $schedule['is_work_day'],
            'is_cross_day' => $isCrossDay,
            'is_flexible_shift_enabled' => $isFlexibleEnabled,
            'flexible_skip_auto_alfa' => (bool) ($company?->shouldSkipAutoAlfa() ?? false),
            'can_checkin_on_off_day' => $isFlexibleEnabled,
            'flexible_shifts' => $flexibleData['shifts'],
            'recommended_work_group_id' => $flexibleData['recommended_work_group_id'],
            'day_name' => $date->locale('id')->isoFormat('dddd'),
            'work_hours' => $workHours,
            'can_checkout' => $canCheckout,
            'checkout_start_time' => $checkoutStartTime,
            'schedule_source' => $hasSnapshot && $activeAttendance->is_flexible_shift ? 'flexible_shift' : $schedule['schedule_source'],
            'schedule_reason' => $schedule['schedule_reason'],
            'is_override' => $schedule['is_override'],
            'work_group' => $effectiveWorkGroup,
        ];
    }

    /**
     * Process single attendance request with locking and attendance record creation.
     */
    public function processRequest(AttendanceRequest $attRequest, string $action, ?string $notes, User $user): AttendanceRequest
    {
        if (! in_array($action, ['approve', 'reject'])) {
            throw ValidationException::withMessages(['action' => 'Aksi permohonan tidak valid.']);
        }

        $isGuru = $user->hasRole('guru-pembimbing');
        $isDudi = $user->hasRole('pembimbing-dudi');

        if (! $isGuru && ! $isDudi) {
            throw ValidationException::withMessages(['role' => 'Pengguna tidak memiliki wewenang memproses permohonan.']);
        }

        $reviewerRole = $isGuru ? 'guru-pembimbing' : 'pembimbing-dudi';
        $status = ($action === 'approve') ? 'approved' : 'rejected';

        return DB::transaction(function () use ($attRequest, $notes, $user, $reviewerRole, $status, $isGuru) {
            $locked = AttendanceRequest::where('id', $attRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages([
                    'status' => 'Permohonan presensi ini sudah diproses sebelumnya (Status: '.$locked->status.').',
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
        if (! in_array($action, ['approve', 'reject'])) {
            throw ValidationException::withMessages(['action' => 'Aksi permohonan tidak valid.']);
        }

        $isGuru = $user->hasRole('guru-pembimbing');
        $isDudi = $user->hasRole('pembimbing-dudi');

        if (! $isGuru && ! $isDudi) {
            throw ValidationException::withMessages(['role' => 'Pengguna tidak memiliki wewenang memproses permohonan.']);
        }

        $reviewerRole = $isGuru ? 'guru-pembimbing' : 'pembimbing-dudi';
        $status = ($action === 'approve') ? 'approved' : 'rejected';

        $processed = 0;
        $skipped = 0;

        DB::transaction(function () use ($requestIds, $notes, $user, $reviewerRole, $status, $isGuru, $isDudi, &$processed, &$skipped) {
            $requests = AttendanceRequest::whereIn('id', $requestIds)
                ->with('studentPkl')
                ->lockForUpdate()
                ->get();

            foreach ($requests as $locked) {
                // Verify ownership / tenant assignment
                if ($isGuru) {
                    $teacher = $user->teacher;
                    if (! $teacher || $locked->studentPkl->teacher_id !== $teacher->id) {
                        $skipped++;

                        continue;
                    }
                } elseif ($isDudi) {
                    $supervisor = $user->supervisor;
                    if (! $supervisor || $locked->studentPkl->company_id !== $supervisor->company_id) {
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

        if (! $headedMajor || (int) $spkl->school_id !== (int) $kajurUser->school_id || $studentMajorId !== (int) $headedMajor->id) {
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
        if (! in_array($scope, ['checkin', 'checkout', 'full'], true)) {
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

                if (! $existing) {
                    throw ValidationException::withMessages([
                        'student_pkl_id' => 'Siswa belum memiliki presensi masuk pada tanggal tersebut. Lakukan Override Masuk terlebih dahulu.',
                    ]);
                }

                if (! $existing->isPresentForJournal()) {
                    throw ValidationException::withMessages([
                        'student_pkl_id' => 'Status presensi ('.strtoupper(str_replace('_', ' ', $existing->status)).') tidak memerlukan absen pulang.',
                    ]);
                }

                if ($existing->isCheckoutOverridden()) {
                    throw ValidationException::withMessages([
                        'checkout_time' => 'Presensi pulang siswa pada tanggal ini sudah pernah di-override.',
                    ]);
                }

                if (! empty($existing->checkout_time)) {
                    throw ValidationException::withMessages([
                        'checkout_time' => 'Presensi pulang siswa pada tanggal ini sudah tercatat.',
                    ]);
                }

                if ($existing->checkin_time !== null && ! $isCrossDay && $explicitCheckout < $existing->checkin_time) {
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
        if (! in_array($status, $validStatuses, true)) {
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

            if ($checkinTime !== null && $checkoutTime !== null && ! $isCrossDay && $checkoutTime < $checkinTime) {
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

            if (! $isNonWorking) {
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
                    && ! $isCrossDay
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

            if (! $isNonWorking && $effectiveCheckoutTime !== null) {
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
     * Hapus satu catatan presensi oleh Admin Sekolah secara atomik,
     * termasuk pembersihan berkas swafoto privat, pengembalian kuota penyimpanan,
     * pembersihan sampel wajah AI terkait (+ rekalkulasi profil), dan pencatatan Audit Log.
     *
     * Catatan: Jurnal harian & pengajuan izin pada tanggal tersebut tidak ikut dihapus.
     *
     * @return array{student_name: string, date: string, date_label: string, status: string, freed_bytes: int, removed_face_samples: int}
     */
    public function deleteAttendanceByAdmin(Attendance $attendance, User $actor, ?string $reason = null): array
    {
        $attendance->loadMissing(['studentPkl.student.user']);

        $spkl = $attendance->studentPkl;
        $school = School::find($attendance->school_id);
        $studentName = $spkl?->student?->user?->name ?? 'Siswa';
        $dateObj = $attendance->date instanceof Carbon
            ? $attendance->date
            : Carbon::parse((string) $attendance->date);
        $dateString = $dateObj->toDateString();
        $dateLabel = $dateObj->format('d/m/Y');
        $cleanReason = is_string($reason) && trim($reason) !== '' ? trim($reason) : null;

        $beforeSnapshot = [
            'id' => $attendance->id,
            'school_id' => $attendance->school_id,
            'student_pkl_id' => $attendance->student_pkl_id,
            'student_name' => $studentName,
            'date' => $dateString,
            'status' => $attendance->status,
            'checkin_time' => $attendance->checkin_time,
            'checkout_time' => $attendance->checkout_time,
            'checkin_photo_path' => $attendance->checkin_photo_path,
            'checkout_photo_path' => $attendance->checkout_photo_path,
            'checkin_face_status' => $attendance->checkin_face_status,
            'checkin_face_score' => $attendance->checkin_face_score,
            'checkout_face_status' => $attendance->checkout_face_status,
            'checkout_face_score' => $attendance->checkout_face_score,
            'checkout_notes' => $attendance->checkout_notes,
        ];

        $photoPaths = array_values(array_unique(array_filter([
            $attendance->checkin_photo_path,
            $attendance->checkout_photo_path,
        ], fn ($p) => is_string($p) && trim($p) !== '')));

        $removedFaceSamples = 0;

        DB::transaction(function () use ($attendance, $photoPaths, &$removedFaceSamples): void {
            // Hapus sampel wajah AI yang berasal dari presensi ini agar tidak tersisa referensi foto 404
            $samplesQuery = StudentFaceSample::withoutGlobalScopes()
                ->where('school_id', $attendance->school_id)
                ->where('student_pkl_id', $attendance->student_pkl_id)
                ->where(function ($q) use ($attendance, $photoPaths) {
                    $q->where('attendance_id', $attendance->id);
                    if (! empty($photoPaths)) {
                        $q->orWhereIn('photo_path', $photoPaths);
                    }
                });

            $sampleIds = $samplesQuery->pluck('id')->all();
            if (! empty($sampleIds)) {
                StudentFaceProfile::withoutGlobalScopes()
                    ->where('school_id', $attendance->school_id)
                    ->where('student_pkl_id', $attendance->student_pkl_id)
                    ->whereIn('anchor_sample_id', $sampleIds)
                    ->update(['anchor_sample_id' => null]);

                $removedFaceSamples = StudentFaceSample::withoutGlobalScopes()
                    ->whereIn('id', $sampleIds)
                    ->delete();
            }

            $attendance->delete();
        });

        // Hapus berkas swafoto di disk privat & kembalikan kuota penyimpanan sekolah
        $secureFiles = app(SecureFileService::class);
        $freedBytes = 0;
        foreach ($photoPaths as $path) {
            try {
                $freedBytes += $secureFiles->size($path);
                $secureFiles->delete($path);
            } catch (\Throwable $e) {
                Log::warning('Gagal menghapus berkas foto presensi saat hapus presensi admin', [
                    'attendance_id' => $beforeSnapshot['id'],
                    'path' => $path,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if ($school && $freedBytes > 0) {
            app(StorageQuotaService::class)->recordDeletion($school, $freedBytes);
        }

        // Rekalkulasi centroid profil wajah siswa bila ada sampel yang ikut terhapus
        if ($removedFaceSamples > 0 && $spkl) {
            try {
                app(FaceCalibrationService::class)->recalculateStudentProfile($spkl);
            } catch (\Throwable $e) {
                Log::warning('Gagal rekalkulasi profil wajah setelah penghapusan presensi admin', [
                    'attendance_id' => $beforeSnapshot['id'],
                    'student_pkl_id' => $spkl->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $reasonSuffix = $cleanReason ? " | Alasan: {$cleanReason}" : '';
        AuditLogService::log(
            'delete',
            'attendance',
            "Menghapus presensi {$studentName} tanggal {$dateLabel} (status sebelumnya: {$beforeSnapshot['status']}){$reasonSuffix}",
            $school,
            $actor,
            $beforeSnapshot,
            [
                'deleted_reason' => $cleanReason,
                'freed_bytes' => $freedBytes,
                'removed_face_samples' => $removedFaceSamples,
            ]
        );

        return [
            'student_name' => $studentName,
            'date' => $dateString,
            'date_label' => $dateLabel,
            'status' => (string) $beforeSnapshot['status'],
            'freed_bytes' => $freedBytes,
            'removed_face_samples' => $removedFaceSamples,
        ];
    }

    /**
     * Gabungkan tag override resmi dengan jejak audit penting yang sudah ada (misal flag Fake GPS / alasan luar radius / override sisi lain).
     */
    private function buildOverrideCheckoutNotes(?string $existingNotes, string $overrideTag, string $scope = 'full'): string
    {
        $base = trim($overrideTag);
        if (! is_string($existingNotes) || trim($existingNotes) === '') {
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
            return implode(' | ', $preservedSegments).' | '.$base;
        }

        return $base.' | '.implode(' | ', $preservedSegments);
    }

    /**
     * Reset pengajuan Dinas Luar / Luar Kantor lama yang terlanjur berdurasi panjang (melewati hari ini)
     * menjadi maksimal 1 hari (berakhir hari ini bila sedang berjalan, atau 1 hari pada start_date bila di masa depan <= H+2),
     * sekaligus menghapus baris presensi masa depan yang belum memiliki check-in aktual agar siswa bisa mengajukan ulang esok hari.
     *
     * @return array{
     *     requests_truncated: int,
     *     requests_cancelled: int,
     *     future_attendances_deleted: int,
     *     today_placeholder_attendances_deleted: int
     * }
     */
    public function resetLegacyFieldDutyAndFutureAttendances(
        bool $dryRun = false,
        ?int $schoolId = null,
        ?int $studentPklId = null
    ): array {
        $today = Carbon::today()->startOfDay();
        $todayStr = $today->toDateString();
        $maxAdvanceDate = $today->copy()->addDays(AttendanceRequest::MAX_ADVANCE_DAYS);

        return DB::transaction(function () use ($dryRun, $schoolId, $studentPklId, $today, $todayStr, $maxAdvanceDate) {
            $requestsTruncated = 0;
            $requestsCancelled = 0;

            $reqQuery = AttendanceRequest::withoutGlobalScopes()
                ->whereIn('type', AttendanceRequest::FIELD_DUTY_TYPES)
                ->whereIn('status', ['pending', 'approved'])
                ->whereDate('end_date', '>', $todayStr);

            if ($schoolId !== null) {
                $reqQuery->where('school_id', $schoolId);
            }
            if ($studentPklId !== null) {
                $reqQuery->where('student_pkl_id', $studentPklId);
            }

            $requests = $reqQuery->lockForUpdate()->get();

            foreach ($requests as $req) {
                $start = Carbon::parse($req->start_date)->startOfDay();
                $end = Carbon::parse($req->end_date)->startOfDay();

                if ($start->lte($today)) {
                    $requestsTruncated++;
                    if (! $dryRun) {
                        $tag = '[Direset ke 1 hari s.d. '.$today->format('d/m/Y').' agar dapat diajukan ulang esok hari]';
                        $notes = trim((string) ($req->reviewer_notes ?? ''));
                        if (! str_contains($notes, $tag)) {
                            $notes = $notes !== '' ? $notes.' '.$tag : $tag;
                        }
                        $req->update([
                            'end_date' => $todayStr,
                            'reviewer_notes' => mb_substr($notes, 0, 255),
                        ]);
                    }
                } elseif ($start->gt($maxAdvanceDate)) {
                    $requestsCancelled++;
                    if (! $dryRun) {
                        $tag = '[Dibatalkan otomatis: tanggal melebihi batas maksimal 2 hari ke depan]';
                        $notes = trim((string) ($req->reviewer_notes ?? ''));
                        if (! str_contains($notes, $tag)) {
                            $notes = $notes !== '' ? $notes.' '.$tag : $tag;
                        }
                        $req->update([
                            'status' => 'rejected',
                            'end_date' => $start->toDateString(),
                            'reviewer_notes' => mb_substr($notes, 0, 255),
                        ]);
                    }
                } elseif ($end->gt($start)) {
                    $requestsTruncated++;
                    if (! $dryRun) {
                        $tag = '[Direset ke maksimal 1 hari ('.$start->format('d/m/Y').')]';
                        $notes = trim((string) ($req->reviewer_notes ?? ''));
                        if (! str_contains($notes, $tag)) {
                            $notes = $notes !== '' ? $notes.' '.$tag : $tag;
                        }
                        $req->update([
                            'end_date' => $start->toDateString(),
                            'reviewer_notes' => mb_substr($notes, 0, 255),
                        ]);
                    }
                }
            }

            // 1. Bersihkan seluruh baris presensi Dinas Luar masa depan (> hari ini) yang belum check-in & tanpa foto
            $futureAttQuery = Attendance::withoutGlobalScopes()
                ->whereIn('status', AttendanceRequest::FIELD_DUTY_TYPES)
                ->whereDate('date', '>', $todayStr)
                ->whereNull('checkin_time')
                ->whereNull('checkin_photo_path');

            if ($schoolId !== null) {
                $futureAttQuery->where('school_id', $schoolId);
            }
            if ($studentPklId !== null) {
                $futureAttQuery->where('student_pkl_id', $studentPklId);
            }

            $futureAttendancesDeleted = $dryRun
                ? (clone $futureAttQuery)->count()
                : $futureAttQuery->delete();

            // 2. Bersihkan baris placeholder Dinas Luar hari ini yang belum check-in, bukan override, dan belum punya jurnal
            $todayCandidatesQuery = Attendance::withoutGlobalScopes()
                ->whereIn('status', AttendanceRequest::FIELD_DUTY_TYPES)
                ->whereDate('date', '=', $todayStr)
                ->whereNull('checkin_time')
                ->whereNull('checkin_photo_path')
                ->whereNull('checkin_overridden_at');

            if ($schoolId !== null) {
                $todayCandidatesQuery->where('school_id', $schoolId);
            }
            if ($studentPklId !== null) {
                $todayCandidatesQuery->where('student_pkl_id', $studentPklId);
            }

            $todayCandidates = $todayCandidatesQuery->get(['id', 'student_pkl_id']);
            $todayDeleted = 0;

            if ($todayCandidates->isNotEmpty()) {
                $spklIdsWithJournalToday = Journal::withoutGlobalScopes()
                    ->whereIn('student_pkl_id', $todayCandidates->pluck('student_pkl_id')->unique()->all())
                    ->whereDate('date', '=', $todayStr)
                    ->pluck('student_pkl_id')
                    ->flip();

                $deletableTodayIds = $todayCandidates
                    ->reject(fn ($row) => isset($spklIdsWithJournalToday[$row->student_pkl_id]))
                    ->pluck('id')
                    ->all();

                if (! empty($deletableTodayIds)) {
                    $todayDeleted = $dryRun
                        ? count($deletableTodayIds)
                        : Attendance::withoutGlobalScopes()->whereIn('id', $deletableTodayIds)->delete();
                }
            }

            return [
                'requests_truncated' => $requestsTruncated,
                'requests_cancelled' => $requestsCancelled,
                'future_attendances_deleted' => $futureAttendancesDeleted,
                'today_placeholder_attendances_deleted' => $todayDeleted,
            ];
        });
    }

    /**
     * Potong durasi satu permohonan aktif/pending menjadi 1 hari (berakhir hari ini bila sudah mulai,
     * atau berakhir pada start_date bila mulai di masa depan) oleh Admin Sekolah atau Guru Pembimbing.
     *
     * @return array{new_end_date: string, deleted_attendances: int}
     */
    public function resetRequestToSingleDay(AttendanceRequest $attRequest, User $actor): array
    {
        $attRequest->loadMissing('studentPkl.student.user');
        $spkl = $attRequest->studentPkl;

        $isAdmin = $actor->hasRole('admin-sekolah') && (int) $attRequest->school_id === (int) $actor->school_id;
        $isAssignedGuru = $actor->hasRole('guru-pembimbing')
            && $actor->teacher
            && $spkl
            && (int) $spkl->teacher_id === (int) $actor->teacher->id;

        if (! $isAdmin && ! $isAssignedGuru) {
            abort(403, 'Anda tidak memiliki hak akses untuk mereset durasi permohonan siswa ini.');
        }

        if (! in_array($attRequest->status, ['pending', 'approved'], true)) {
            throw ValidationException::withMessages([
                'request' => 'Hanya permohonan berstatus pending atau disetujui yang dapat direset durasinya.',
            ]);
        }

        $today = Carbon::today()->startOfDay();
        $start = Carbon::parse($attRequest->start_date)->startOfDay();
        $oldEnd = Carbon::parse($attRequest->end_date)->startOfDay();

        if ($start->lte($today) && $oldEnd->gt($today)) {
            $newEnd = $today;
        } elseif ($oldEnd->gt($start)) {
            $newEnd = $start;
        } else {
            throw ValidationException::withMessages([
                'request' => 'Permohonan ini sudah berdurasi 1 hari atau sudah berakhir.',
            ]);
        }

        return DB::transaction(function () use ($attRequest, $actor, $newEnd) {
            $locked = AttendanceRequest::withoutGlobalScopes()
                ->where('id', $attRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            $newEndStr = $newEnd->toDateString();
            $actorName = $actor->name ?? 'Pembimbing';
            $tag = "[Direset ke s.d. {$newEnd->format('d/m/Y')} oleh {$actorName}]";
            $notes = trim((string) ($locked->reviewer_notes ?? ''));
            $notes = $notes !== '' ? $notes.' '.$tag : $tag;

            $locked->update([
                'end_date' => $newEndStr,
                'reviewer_notes' => mb_substr($notes, 0, 255),
            ]);

            // Hapus baris presensi kosong (belum check-in & tanpa foto) setelah tanggal selesai baru
            $deletedAttendances = Attendance::withoutGlobalScopes()
                ->where('student_pkl_id', $locked->student_pkl_id)
                ->whereDate('date', '>', $newEndStr)
                ->whereNull('checkin_time')
                ->whereNull('checkin_photo_path')
                ->delete();

            return [
                'new_end_date' => $newEndStr,
                'deleted_attendances' => $deletedAttendances,
            ];
        });
    }
}
