<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceMassOverride;
use App\Models\AttendanceRequest;
use App\Models\School;
use App\Models\StudentPkl;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Service modular untuk Override Presensi Massal (Darurat Gangguan) oleh Admin Sekolah.
 *
 * Prinsip utama:
 * - Hanya memproses siswa PKL aktif yang benar-benar dijadwalkan bekerja pada tanggal tersebut
 *   (memverifikasi periode PKL, status mulai DU/DI, hari libur sekolah, pola shift grup kerja,
 *   dan override jadwal perusahaan/grup/siswa melalui StudentScheduleService).
 * - Siswa yang sedang izin/sakit/dinas luar yang disetujui otomatis dilewati.
 * - Tidak menimpa data presensi valid siswa yang sudah tercatat normal.
 * - Status hasil override adalah 'hadir' sehingga siswa tetap dapat dan wajib mengisi jurnal harian.
 * - Setiap eksekusi tersimpan di attendance_mass_overrides lengkap dengan snapshot untuk rollback aman.
 */
class MassAttendanceOverrideService
{
    private const CHUNK_SIZE = 200;

    public function __construct(
        protected HolidayService $holidayService,
        protected StudentScheduleService $scheduleService
    ) {}

    /**
     * Hitung pratinjau dampak override massal tanpa menulis ke database.
     *
     * @param  array{date?: ?string, scope?: ?string, major_id?: mixed, company_id?: mixed}  $params
     * @return array{
     *     date: string,
     *     scope: string,
     *     scope_label: string,
     *     is_school_holiday: bool,
     *     total_active: int,
     *     affected_count: int,
     *     skipped_count: int,
     *     breakdown: array<string, int>,
     *     action_breakdown: array<string, int>,
     *     sample_students: array<int, array{name: string, class: string, company: string, shift: string, action_label: string}>
     * }
     */
    public function preview(int $schoolId, array $params): array
    {
        [$carbonDate, $dateString] = $this->resolveValidatedDate($params['date'] ?? null);
        $scope = $this->resolveValidatedScope($params['scope'] ?? AttendanceMassOverride::SCOPE_CHECKIN);
        $majorId = $this->normalizeOptionalId($params['major_id'] ?? null);
        $companyId = $this->normalizeOptionalId($params['company_id'] ?? null);

        $isSchoolHoliday = $this->holidayService->isHoliday($schoolId, $carbonDate);

        $totalActive = 0;
        $affectedCount = 0;
        $skippedCount = 0;
        $breakdown = $this->emptySkipBreakdown();
        $actionBreakdown = [
            'override_checkin' => 0,
            'override_checkout' => 0,
            'override_full' => 0,
        ];
        $sampleStudents = [];

        $this->buildBasePlacementQuery($schoolId, $majorId, $companyId)
            ->chunkById(self::CHUNK_SIZE, function (Collection $placements) use (
                $carbonDate,
                $dateString,
                $isSchoolHoliday,
                $scope,
                &$totalActive,
                &$affectedCount,
                &$skippedCount,
                &$breakdown,
                &$actionBreakdown,
                &$sampleStudents
            ) {
                $context = $this->preloadChunkContext($placements, $carbonDate, $dateString);

                foreach ($placements as $spkl) {
                    $totalActive++;

                    $evaluation = $this->evaluateCandidate(
                        $spkl,
                        $carbonDate,
                        $isSchoolHoliday,
                        $scope,
                        $context['attendances']->get($spkl->id),
                        $context['approved_requests']->get($spkl->id),
                        $context['schedule_preload']
                    );

                    if ($evaluation['eligible']) {
                        $affectedCount++;
                        $action = $evaluation['action'];
                        $actionBreakdown[$action] = ($actionBreakdown[$action] ?? 0) + 1;

                        if (count($sampleStudents) < 8) {
                            $workHours = $evaluation['schedule']['work_hours'] ?? null;
                            $shiftText = ($evaluation['schedule']['work_group']?->name)
                                ? $evaluation['schedule']['work_group']->name
                                : 'Reguler';
                            if ($workHours) {
                                $shiftText .= ' ('.substr((string) ($workHours['checkin_start'] ?? '07:30'), 0, 5)
                                    .'-'.substr((string) ($workHours['checkout_start'] ?? '16:00'), 0, 5).')';
                            }

                            $sampleStudents[] = [
                                'name' => $spkl->student?->user?->name ?? 'Siswa',
                                'class' => $spkl->student?->class?->name ?? '-',
                                'company' => $spkl->company?->name ?? '-',
                                'shift' => $shiftText,
                                'action_label' => match ($action) {
                                    'override_checkin' => 'Override Masuk',
                                    'override_checkout' => 'Override Pulang',
                                    'override_full' => 'Override Masuk & Pulang',
                                    default => 'Override',
                                },
                            ];
                        }
                    } else {
                        $skippedCount++;
                        $reasonKey = $evaluation['skip_reason'];
                        $breakdown[$reasonKey] = ($breakdown[$reasonKey] ?? 0) + 1;
                    }
                }
            });

        return [
            'date' => $dateString,
            'scope' => $scope,
            'scope_label' => AttendanceMassOverride::SCOPE_LABELS[$scope],
            'is_school_holiday' => $isSchoolHoliday,
            'total_active' => $totalActive,
            'affected_count' => $affectedCount,
            'skipped_count' => $skippedCount,
            'breakdown' => $breakdown,
            'action_breakdown' => $actionBreakdown,
            'sample_students' => $sampleStudents,
        ];
    }

    /**
     * Eksekusi override presensi massal secara transaksional, idempotent, dan tercatat di audit log.
     *
     * @param  array{
     *     date: string,
     *     scope: string,
     *     major_id?: mixed,
     *     company_id?: mixed,
     *     custom_checkin_time?: ?string,
     *     custom_checkout_time?: ?string,
     *     reason: string
     * }  $data
     */
    public function execute(int $schoolId, User $admin, array $data): AttendanceMassOverride
    {
        [$carbonDate, $dateString] = $this->resolveValidatedDate($data['date'] ?? null);
        $scope = $this->resolveValidatedScope($data['scope'] ?? '');
        $majorId = $this->normalizeOptionalId($data['major_id'] ?? null);
        $companyId = $this->normalizeOptionalId($data['company_id'] ?? null);

        $reason = trim((string) ($data['reason'] ?? ''));
        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages([
                'reason' => 'Alasan gangguan wajib diisi minimal 5 karakter.',
            ]);
        }

        $customCheckin = $this->parseOptionalTime($data['custom_checkin_time'] ?? null, 'custom_checkin_time');
        $customCheckout = $this->parseOptionalTime($data['custom_checkout_time'] ?? null, 'custom_checkout_time');

        if ($scope === AttendanceMassOverride::SCOPE_CHECKIN) {
            $customCheckout = null;
        } elseif ($scope === AttendanceMassOverride::SCOPE_CHECKOUT) {
            $customCheckin = null;
        }

        $isSchoolHoliday = $this->holidayService->isHoliday($schoolId, $carbonDate);
        $adminName = $admin->name ?? 'Admin Sekolah';
        $now = now();

        return DB::transaction(function () use (
            $schoolId,
            $admin,
            $adminName,
            $carbonDate,
            $dateString,
            $scope,
            $majorId,
            $companyId,
            $customCheckin,
            $customCheckout,
            $reason,
            $isSchoolHoliday,
            $now
        ) {
            $affectedCount = 0;
            $skippedCount = 0;
            $breakdown = $this->emptySkipBreakdown();
            $actionBreakdown = [
                'override_checkin' => 0,
                'override_checkout' => 0,
                'override_full' => 0,
            ];
            $snapshots = [];

            $this->buildBasePlacementQuery($schoolId, $majorId, $companyId)
                ->chunkById(self::CHUNK_SIZE, function (Collection $placements) use (
                    $schoolId,
                    $admin,
                    $adminName,
                    $carbonDate,
                    $dateString,
                    $isSchoolHoliday,
                    $scope,
                    $customCheckin,
                    $customCheckout,
                    $reason,
                    $now,
                    &$affectedCount,
                    &$skippedCount,
                    &$breakdown,
                    &$actionBreakdown,
                    &$snapshots
                ) {
                    $context = $this->preloadChunkContext($placements, $carbonDate, $dateString, true);

                    foreach ($placements as $spkl) {
                        /** @var ?Attendance $existing */
                        $existing = $context['attendances']->get($spkl->id);
                        $evaluation = $this->evaluateCandidate(
                            $spkl,
                            $carbonDate,
                            $isSchoolHoliday,
                            $scope,
                            $existing,
                            $context['approved_requests']->get($spkl->id),
                            $context['schedule_preload']
                        );

                        if (! $evaluation['eligible']) {
                            $skippedCount++;
                            $reasonKey = $evaluation['skip_reason'];
                            $breakdown[$reasonKey] = ($breakdown[$reasonKey] ?? 0) + 1;

                            continue;
                        }

                        $action = $evaluation['action'];
                        $schedule = $evaluation['schedule'];
                        $workHours = $schedule['work_hours'] ?? null;
                        $isCrossDay = (bool) ($schedule['is_cross_day'] ?? false);

                        $defaultCheckin = $this->normalizeScheduleTime($workHours['checkin_start'] ?? null, '07:30:00');
                        $defaultCheckout = $this->normalizeScheduleTime($workHours['checkout_start'] ?? null, '16:00:00');

                        $beforeState = $existing ? $this->captureAttendanceState($existing) : null;
                        $wasCreated = $existing === null;

                        if ($action === 'override_checkin') {
                            $effectiveCheckin = $customCheckin ?? $defaultCheckin;
                            $tag = "[OVERRIDE ADMIN MASSAL - MASUK: {$adminName}] {$reason}";
                            $mergedNotes = $this->mergeOverrideNotes($existing?->checkout_notes, $tag, 'checkin');

                            $payload = [
                                'status' => 'hadir',
                                'checkin_time' => $effectiveCheckin,
                                'is_within_radius' => true,
                                'is_mock_detected' => false,
                                'checkin_overridden_at' => $now,
                                'checkin_overridden_by' => $admin->id,
                                'checkout_notes' => $mergedNotes,
                            ];

                            if ($existing) {
                                $existing->update($payload);
                                $attendance = $existing;
                            } else {
                                $attendance = Attendance::create(array_merge([
                                    'school_id' => $schoolId,
                                    'student_pkl_id' => $spkl->id,
                                    'date' => $dateString,
                                ], $payload));
                            }
                        } elseif ($action === 'override_checkout') {
                            $effectiveCheckout = $customCheckout ?? $defaultCheckout;
                            if (
                                ! $isCrossDay
                                && $existing?->checkin_time !== null
                                && $effectiveCheckout < $existing->checkin_time
                            ) {
                                $effectiveCheckout = $existing->checkin_time;
                            }

                            $tag = "[OVERRIDE ADMIN MASSAL - PULANG: {$adminName}] {$reason}";
                            $mergedNotes = $this->mergeOverrideNotes($existing?->checkout_notes, $tag, 'checkout');

                            $existing->update([
                                'checkout_time' => $effectiveCheckout,
                                'is_checkout_within_radius' => true,
                                'is_checkout_mock_detected' => false,
                                'checkout_overridden_at' => $now,
                                'checkout_overridden_by' => $admin->id,
                                'checkout_notes' => $mergedNotes,
                            ]);
                            $attendance = $existing;
                        } else {
                            // override_full (belum absen / alfa -> masuk + pulang sekaligus)
                            $effectiveCheckin = $customCheckin ?? $defaultCheckin;
                            $effectiveCheckout = $customCheckout ?? $defaultCheckout;
                            if (! $isCrossDay && $effectiveCheckout < $effectiveCheckin) {
                                $effectiveCheckout = $effectiveCheckin;
                            }

                            $tag = "[OVERRIDE ADMIN MASSAL: {$adminName}] {$reason}";
                            $mergedNotes = $this->mergeOverrideNotes($existing?->checkout_notes, $tag, 'full');

                            $payload = [
                                'status' => 'hadir',
                                'checkin_time' => $effectiveCheckin,
                                'is_within_radius' => true,
                                'is_mock_detected' => false,
                                'checkin_overridden_at' => $now,
                                'checkin_overridden_by' => $admin->id,
                                'checkout_time' => $effectiveCheckout,
                                'is_checkout_within_radius' => true,
                                'is_checkout_mock_detected' => false,
                                'checkout_overridden_at' => $now,
                                'checkout_overridden_by' => $admin->id,
                                'checkout_notes' => $mergedNotes,
                            ];

                            if ($existing) {
                                $existing->update($payload);
                                $attendance = $existing;
                            } else {
                                $attendance = Attendance::create(array_merge([
                                    'school_id' => $schoolId,
                                    'student_pkl_id' => $spkl->id,
                                    'date' => $dateString,
                                ], $payload));
                            }
                        }

                        $affectedCount++;
                        $actionBreakdown[$action] = ($actionBreakdown[$action] ?? 0) + 1;

                        $snapshots[] = [
                            'attendance_id' => $attendance->id,
                            'student_pkl_id' => $spkl->id,
                            'action' => $action,
                            'was_created' => $wasCreated,
                            'before' => $beforeState,
                        ];
                    }
                });

            if ($affectedCount === 0) {
                throw ValidationException::withMessages([
                    'scope' => 'Tidak ada siswa wajib kerja yang memenuhi syarat untuk di-override pada tanggal dan filter tersebut.',
                ]);
            }

            $batch = AttendanceMassOverride::create([
                'school_id' => $schoolId,
                'date' => $dateString,
                'scope' => $scope,
                'major_id' => $majorId,
                'company_id' => $companyId,
                'custom_checkin_time' => $customCheckin,
                'custom_checkout_time' => $customCheckout,
                'reason' => $reason,
                'affected_count' => $affectedCount,
                'skipped_count' => $skippedCount,
                'summary_meta' => [
                    'skip_breakdown' => $breakdown,
                    'action_breakdown' => $actionBreakdown,
                ],
                'snapshots' => $snapshots,
                'created_by' => $admin->id,
            ]);

            $school = School::find($schoolId);
            $scopeLabel = AttendanceMassOverride::SCOPE_LABELS[$scope];

            AuditLogService::log(
                'attendance_mass_override',
                'attendance',
                "Admin Sekolah {$adminName} melakukan override massal ({$scopeLabel}) tanggal {$dateString} untuk {$affectedCount} siswa wajib kerja (dilewati: {$skippedCount}). Alasan: {$reason}",
                $school,
                $admin,
                null,
                [
                    'mass_override_id' => $batch->id,
                    'date' => $dateString,
                    'scope' => $scope,
                    'major_id' => $majorId,
                    'company_id' => $companyId,
                    'affected_count' => $affectedCount,
                    'skipped_count' => $skippedCount,
                    'summary_meta' => $batch->summary_meta,
                    'reason' => $reason,
                ]
            );

            return $batch;
        });
    }

    /**
     * Batalkan (rollback) satu batch override massal secara aman tanpa menghapus bukti foto selfie siswa.
     *
     * @return array{restored: int, deleted: int, preserved: int}
     */
    public function revoke(AttendanceMassOverride $batch, User $admin, ?string $revokeReason = null): array
    {
        if ((int) $batch->school_id !== (int) $admin->school_id) {
            throw ValidationException::withMessages([
                'mass_override' => 'Data override massal tidak ditemukan pada sekolah Anda.',
            ]);
        }

        if ($batch->isRevoked()) {
            throw ValidationException::withMessages([
                'mass_override' => 'Batch override massal ini sudah pernah dibatalkan.',
            ]);
        }

        $cleanReason = trim((string) ($revokeReason ?? ''));
        $adminName = $admin->name ?? 'Admin Sekolah';

        return DB::transaction(function () use ($batch, $admin, $adminName, $cleanReason) {
            $lockedBatch = AttendanceMassOverride::where('id', $batch->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedBatch->isRevoked()) {
                throw ValidationException::withMessages([
                    'mass_override' => 'Batch override massal ini sudah pernah dibatalkan.',
                ]);
            }

            $snapshots = is_array($lockedBatch->snapshots) ? $lockedBatch->snapshots : [];
            $attendanceIds = collect($snapshots)->pluck('attendance_id')->filter()->unique()->values()->all();

            $attendances = empty($attendanceIds)
                ? collect()
                : Attendance::whereIn('id', $attendanceIds)
                    ->where('school_id', $lockedBatch->school_id)
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

            $restored = 0;
            $deleted = 0;
            $preserved = 0;

            foreach ($snapshots as $item) {
                $attId = $item['attendance_id'] ?? null;
                /** @var ?Attendance $attendance */
                $attendance = $attId ? $attendances->get($attId) : null;
                if (! $attendance) {
                    continue;
                }

                $wasCreated = (bool) ($item['was_created'] ?? false);
                $before = is_array($item['before'] ?? null) ? $item['before'] : null;

                if ($wasCreated) {
                    // Jangan hapus jika siswa sudah sempat merekam foto selfie (misal checkout asli) setelah override masuk
                    if (! empty($attendance->checkin_photo_path) || ! empty($attendance->checkout_photo_path)) {
                        $preserved++;

                        continue;
                    }
                    $attendance->delete();
                    $deleted++;

                    continue;
                }

                if ($before !== null) {
                    $restorePayload = [
                        'status' => $before['status'] ?? $attendance->status,
                        'checkin_time' => $before['checkin_time'] ?? null,
                        'checkout_time' => $before['checkout_time'] ?? null,
                        'checkout_notes' => $before['checkout_notes'] ?? null,
                        'is_within_radius' => $before['is_within_radius'] ?? false,
                        'is_checkout_within_radius' => $before['is_checkout_within_radius'] ?? null,
                        'is_mock_detected' => $before['is_mock_detected'] ?? false,
                        'is_checkout_mock_detected' => $before['is_checkout_mock_detected'] ?? false,
                        'checkin_overridden_at' => $before['checkin_overridden_at'] ?? null,
                        'checkin_overridden_by' => $before['checkin_overridden_by'] ?? null,
                        'checkout_overridden_at' => $before['checkout_overridden_at'] ?? null,
                        'checkout_overridden_by' => $before['checkout_overridden_by'] ?? null,
                    ];

                    // Jika setelah override masuk siswa melakukan checkout mandiri dengan foto, pertahankan data checkoutnya
                    if (($item['action'] ?? null) === 'override_checkin' && ! empty($attendance->checkout_photo_path)) {
                        unset(
                            $restorePayload['checkout_time'],
                            $restorePayload['is_checkout_within_radius'],
                            $restorePayload['is_checkout_mock_detected'],
                            $restorePayload['checkout_overridden_at'],
                            $restorePayload['checkout_overridden_by']
                        );
                    }

                    $attendance->update($restorePayload);
                    $restored++;
                }
            }

            $lockedBatch->update([
                'revoked_at' => now(),
                'revoked_by' => $admin->id,
                'revoke_reason' => $cleanReason !== '' ? $cleanReason : null,
            ]);

            $school = School::find($lockedBatch->school_id);
            $dateString = $lockedBatch->date->toDateString();

            AuditLogService::log(
                'attendance_mass_override_revoke',
                'attendance',
                "Admin Sekolah {$adminName} membatalkan override massal ({$lockedBatch->scope_label}) tanggal {$dateString}. Dihapus: {$deleted}, Dipulihkan: {$restored}, Dipertahankan: {$preserved}.".($cleanReason !== '' ? " Alasan: {$cleanReason}" : ''),
                $school,
                $admin,
                ['mass_override_id' => $lockedBatch->id, 'affected_count' => $lockedBatch->affected_count],
                [
                    'deleted' => $deleted,
                    'restored' => $restored,
                    'preserved' => $preserved,
                    'revoke_reason' => $cleanReason !== '' ? $cleanReason : null,
                ]
            );

            return [
                'restored' => $restored,
                'deleted' => $deleted,
                'preserved' => $preserved,
            ];
        });
    }

    /**
     * Ambil daftar riwayat override massal untuk tanggal tertentu pada sebuah sekolah.
     *
     * @return Collection<int, AttendanceMassOverride>
     */
    public function getHistoryForDate(int $schoolId, string $date): Collection
    {
        return AttendanceMassOverride::where('school_id', $schoolId)
            ->forDate($date)
            ->with(['createdBy', 'revokedBy', 'major', 'company'])
            ->latest('created_at')
            ->get();
    }

    /**
     * Evaluasi satu penempatan siswa untuk menentukan apakah siswa wajib bekerja hari ini
     * dan berhak menerima override pada cakupan yang dipilih.
     *
     * @param  array<string, mixed>  $schedulePreload
     * @return array{eligible: bool, action: ?string, skip_reason: ?string, schedule: ?array<string, mixed>}
     */
    protected function evaluateCandidate(
        StudentPkl $spkl,
        Carbon $carbonDate,
        bool $isSchoolHoliday,
        string $scope,
        ?Attendance $attendance,
        ?AttendanceRequest $approvedRequest,
        array $schedulePreload
    ): array {
        if (! $spkl->coversDate($carbonDate)) {
            return ['eligible' => false, 'action' => null, 'skip_reason' => 'outside_period', 'schedule' => null];
        }

        $company = $spkl->company;
        if (! $company || ! $company->is_pkl_started) {
            return ['eligible' => false, 'action' => null, 'skip_reason' => 'pkl_not_started', 'schedule' => null];
        }

        $schedule = $this->scheduleService->resolveDaySchedule($spkl, $carbonDate, [
            'is_school_holiday' => $isSchoolHoliday,
            'assignments' => $schedulePreload['assignments_by_spkl']->get($spkl->id, collect()),
            'overrides' => $schedulePreload['overrides_by_company']->get($company->id, collect()),
        ]);

        if (! empty($schedule['is_effective_holiday'])) {
            return ['eligible' => false, 'action' => null, 'skip_reason' => 'holiday', 'schedule' => $schedule];
        }

        if (empty($schedule['is_work_day'])) {
            return ['eligible' => false, 'action' => null, 'skip_reason' => 'off_schedule', 'schedule' => $schedule];
        }

        // Hormati siswa yang memang sedang izin, sakit, atau dinas luar/luar kantor
        $isLeaveOrFieldDuty = $attendance && in_array($attendance->status, ['izin', 'sakit', 'dinas_luar', 'luar_kantor'], true);
        if ($isLeaveOrFieldDuty || (! $attendance && $approvedRequest !== null)) {
            return ['eligible' => false, 'action' => null, 'skip_reason' => 'on_leave', 'schedule' => $schedule];
        }

        $hasValidCheckout = $attendance
            && ! empty($attendance->checkout_time)
            && $attendance->checkout_time !== '00:00:00';
        $isCheckedIn = $attendance && in_array($attendance->status, ['hadir', 'terlambat'], true);

        if ($scope === AttendanceMassOverride::SCOPE_CHECKIN) {
            if ($isCheckedIn) {
                return ['eligible' => false, 'action' => null, 'skip_reason' => 'already_recorded', 'schedule' => $schedule];
            }

            return ['eligible' => true, 'action' => 'override_checkin', 'skip_reason' => null, 'schedule' => $schedule];
        }

        if ($scope === AttendanceMassOverride::SCOPE_CHECKOUT) {
            if (! $isCheckedIn) {
                return ['eligible' => false, 'action' => null, 'skip_reason' => 'missing_checkin', 'schedule' => $schedule];
            }
            if ($hasValidCheckout) {
                return ['eligible' => false, 'action' => null, 'skip_reason' => 'already_recorded', 'schedule' => $schedule];
            }

            return ['eligible' => true, 'action' => 'override_checkout', 'skip_reason' => null, 'schedule' => $schedule];
        }

        // Scope FULL (Kehadiran Seharian: Masuk & Pulang)
        if ($isCheckedIn && $hasValidCheckout) {
            return ['eligible' => false, 'action' => null, 'skip_reason' => 'already_recorded', 'schedule' => $schedule];
        }

        if ($isCheckedIn && ! $hasValidCheckout) {
            // Sudah absen masuk normal -> lengkapi pulangnya saja tanpa merusak jam/foto masuk asli
            return ['eligible' => true, 'action' => 'override_checkout', 'skip_reason' => null, 'schedule' => $schedule];
        }

        return ['eligible' => true, 'action' => 'override_full', 'skip_reason' => null, 'schedule' => $schedule];
    }

    protected function buildBasePlacementQuery(int $schoolId, ?int $majorId, ?int $companyId): Builder
    {
        $query = StudentPkl::where('school_id', $schoolId)
            ->where('status', 'active')
            ->with([
                'company',
                'pklPeriod',
                'student.user',
                'student.class.major',
            ]);

        if ($majorId !== null) {
            $query->whereHas('student.class', fn ($q) => $q->where('major_id', $majorId));
        }

        if ($companyId !== null) {
            $query->where('company_id', $companyId);
        }

        return $query;
    }

    /**
     * @param  Collection<int, StudentPkl>  $placements
     * @return array{attendances: Collection, approved_requests: Collection, schedule_preload: array<string, mixed>}
     */
    protected function preloadChunkContext(
        Collection $placements,
        Carbon $carbonDate,
        string $dateString,
        bool $lockAttendances = false
    ): array {
        $spklIds = $placements->pluck('id')->all();

        $attendanceQuery = Attendance::whereIn('student_pkl_id', $spklIds)->forDate($dateString);
        if ($lockAttendances) {
            $attendanceQuery->lockForUpdate();
        }

        $attendances = empty($spklIds)
            ? collect()
            : $attendanceQuery->get()->keyBy('student_pkl_id');

        $approvedRequests = empty($spklIds)
            ? collect()
            : AttendanceRequest::whereIn('student_pkl_id', $spklIds)
                ->where('status', 'approved')
                ->whereDate('start_date', '<=', $dateString)
                ->whereDate('end_date', '>=', $dateString)
                ->get()
                ->keyBy('student_pkl_id');

        $schedulePreload = $this->scheduleService->preloadForPlacements($placements, $carbonDate);

        return [
            'attendances' => $attendances,
            'approved_requests' => $approvedRequests,
            'schedule_preload' => $schedulePreload,
        ];
    }

    /**
     * @return array{0: Carbon, 1: string}
     */
    protected function resolveValidatedDate(?string $date): array
    {
        try {
            $carbonDate = $date ? Carbon::parse($date)->startOfDay() : Carbon::today();
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'date' => 'Format tanggal tidak valid.',
            ]);
        }

        if ($carbonDate->isFuture()) {
            throw ValidationException::withMessages([
                'date' => 'Tanggal override massal tidak boleh melebihi hari ini.',
            ]);
        }

        return [$carbonDate, $carbonDate->toDateString()];
    }

    protected function resolveValidatedScope(?string $scope): string
    {
        $valid = array_keys(AttendanceMassOverride::SCOPE_LABELS);
        if (! $scope || ! in_array($scope, $valid, true)) {
            throw ValidationException::withMessages([
                'scope' => 'Cakupan override massal tidak valid.',
            ]);
        }

        return $scope;
    }

    protected function normalizeOptionalId(mixed $value): ?int
    {
        if ($value === null || $value === '' || $value === 'all') {
            return null;
        }

        $intVal = (int) $value;

        return $intVal > 0 ? $intVal : null;
    }

    protected function parseOptionalTime(mixed $value, string $field): ?string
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
                // Coba format berikutnya
            }
        }

        throw ValidationException::withMessages([
            $field => 'Format jam tidak valid. Gunakan format 24-jam (HH:MM).',
        ]);
    }

    protected function normalizeScheduleTime(?string $value, string $fallback): string
    {
        if (! $value) {
            return $fallback;
        }

        $trimmed = trim($value);
        if (strlen($trimmed) === 5) {
            return $trimmed.':00';
        }

        return strlen($trimmed) >= 8 ? substr($trimmed, 0, 8) : $fallback;
    }

    /**
     * @return array<string, int>
     */
    protected function emptySkipBreakdown(): array
    {
        return [
            'off_schedule' => 0,
            'holiday' => 0,
            'on_leave' => 0,
            'already_recorded' => 0,
            'missing_checkin' => 0,
            'pkl_not_started' => 0,
            'outside_period' => 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function captureAttendanceState(Attendance $attendance): array
    {
        return [
            'status' => $attendance->status,
            'checkin_time' => $attendance->checkin_time,
            'checkout_time' => $attendance->checkout_time,
            'checkout_notes' => $attendance->checkout_notes,
            'is_within_radius' => $attendance->is_within_radius,
            'is_checkout_within_radius' => $attendance->is_checkout_within_radius,
            'is_mock_detected' => $attendance->is_mock_detected,
            'is_checkout_mock_detected' => $attendance->is_checkout_mock_detected,
            'checkin_overridden_at' => $attendance->checkin_overridden_at?->toDateTimeString(),
            'checkin_overridden_by' => $attendance->checkin_overridden_by,
            'checkout_overridden_at' => $attendance->checkout_overridden_at?->toDateTimeString(),
            'checkout_overridden_by' => $attendance->checkout_overridden_by,
        ];
    }

    protected function mergeOverrideNotes(?string $existingNotes, string $overrideTag, string $scope): string
    {
        $base = trim($overrideTag);
        if (! is_string($existingNotes) || trim($existingNotes) === '') {
            return $base;
        }

        $segments = array_values(array_filter(
            array_map('trim', explode(' | ', $existingNotes)),
            fn (string $seg) => $seg !== '' && $seg !== $base
        ));

        if (empty($segments)) {
            return $base;
        }

        if ($scope === 'checkout') {
            return implode(' | ', $segments).' | '.$base;
        }

        return $base.' | '.implode(' | ', $segments);
    }
}
