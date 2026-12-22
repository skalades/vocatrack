<?php

namespace App\Models;

use App\Services\GeolocationGuardService;
use App\Traits\BelongsToSchool;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Attendance extends Model
{
    use BelongsToSchool, HasFactory;

    /**
     * Status presensi yang menandakan siswa aktif bekerja/hadir di hari tersebut
     * sehingga berhak dan berkewajiban mengisi jurnal harian.
     */
    public const PRESENT_STATUSES = ['hadir', 'terlambat', 'dinas_luar', 'luar_kantor'];

    public const NON_WORKING_STATUSES = ['izin', 'sakit', 'alfa'];

    public const SHIFT_VERIFICATION_PENDING = 'pending';

    public const SHIFT_VERIFICATION_VERIFIED = 'verified';

    public const SHIFT_VERIFICATION_CORRECTED = 'corrected';

    public const FACE_STATUS_MATCHED = 'matched';

    public const FACE_STATUS_MISMATCH = 'mismatch';

    public const FACE_STATUS_NO_FACE = 'no_face';

    public const FACE_STATUS_MULTIPLE_FACES = 'multiple_faces';

    public const FACE_STATUS_UNCALIBRATED = 'uncalibrated';

    public const FACE_STATUS_SERVICE_UNAVAILABLE = 'service_unavailable';

    public const FACE_STATUS_INVALID_IMAGE = 'invalid_image';

    public const FACE_STATUS_SKIPPED = 'skipped';

    public const FACE_FLAGGED_STATUSES = [
        self::FACE_STATUS_MISMATCH,
        self::FACE_STATUS_NO_FACE,
        self::FACE_STATUS_MULTIPLE_FACES,
        self::FACE_STATUS_INVALID_IMAGE,
    ];

    public static function isPresentStatus(?string $status): bool
    {
        return $status !== null && in_array($status, self::PRESENT_STATUSES, true);
    }

    public function isPresentForJournal(): bool
    {
        return self::isPresentStatus($this->status);
    }

    public function isFieldDuty(): bool
    {
        return in_array($this->status, AttendanceRequest::FIELD_DUTY_TYPES, true);
    }

    public function isNonWorkingStatus(): bool
    {
        return in_array($this->status, self::NON_WORKING_STATUSES, true);
    }

    protected $fillable = [
        'school_id',
        'student_pkl_id',
        'work_group_id',
        'shift_name_snapshot',
        'shift_work_hours_snapshot',
        'is_flexible_shift',
        'shift_verification_status',
        'shift_verified_by',
        'shift_verified_at',
        'shift_verification_notes',
        'date',
        'status',
        'checkin_time',
        'checkin_photo_path',
        'checkin_lat',
        'checkin_lng',
        'is_within_radius',
        'accuracy_meters',
        'is_mock_detected',
        'checkin_face_status',
        'checkin_face_score',
        'checkin_face_matched_sample_id',
        'checkin_overridden_at',
        'checkin_overridden_by',
        'checkout_time',
        'checkout_photo_path',
        'checkout_lat',
        'checkout_lng',
        'is_checkout_within_radius',
        'checkout_accuracy_meters',
        'is_checkout_mock_detected',
        'checkout_face_status',
        'checkout_face_score',
        'checkout_face_matched_sample_id',
        'checkout_overridden_at',
        'checkout_overridden_by',
        'checkout_notes',
    ];

    protected $casts = [
        'date' => 'date',
        'shift_work_hours_snapshot' => 'array',
        'is_flexible_shift' => 'boolean',
        'shift_verified_at' => 'datetime',
        'is_within_radius' => 'boolean',
        'accuracy_meters' => 'integer',
        'is_mock_detected' => 'boolean',
        'checkin_face_score' => 'float',
        'checkin_face_matched_sample_id' => 'integer',
        'checkin_overridden_at' => 'datetime',
        'checkin_lat' => 'float',
        'checkin_lng' => 'float',
        'is_checkout_within_radius' => 'boolean',
        'checkout_accuracy_meters' => 'integer',
        'is_checkout_mock_detected' => 'boolean',
        'checkout_face_score' => 'float',
        'checkout_face_matched_sample_id' => 'integer',
        'checkout_overridden_at' => 'datetime',
        'checkout_lat' => 'float',
        'checkout_lng' => 'float',
    ];

    public function isCheckinOverridden(): bool
    {
        if ($this->checkin_overridden_at !== null) {
            return true;
        }

        if ($this->checkout_overridden_at === null && is_string($this->checkout_notes)) {
            return str_contains($this->checkout_notes, '[OVERRIDE GURU:')
                || str_contains($this->checkout_notes, '[OVERRIDE KAJUR:')
                || str_contains($this->checkout_notes, '[OVERRIDE ADMIN');
        }

        return false;
    }

    public function isCheckoutOverridden(): bool
    {
        if ($this->checkout_overridden_at !== null) {
            return true;
        }

        if (
            $this->checkin_overridden_at === null
            && ! empty($this->checkout_time)
            && empty($this->checkout_photo_path)
            && is_string($this->checkout_notes)
        ) {
            return str_contains($this->checkout_notes, '[OVERRIDE GURU:')
                || str_contains($this->checkout_notes, '[OVERRIDE KAJUR:')
                || str_contains($this->checkout_notes, '[OVERRIDE ADMIN');
        }

        return false;
    }

    public function canOverrideCheckin(): bool
    {
        return ! $this->isCheckinOverridden();
    }

    public function canOverrideCheckout(): bool
    {
        return $this->isPresentForJournal()
            && ! empty($this->checkin_time)
            && empty($this->checkout_time)
            && ! $this->isCheckoutOverridden();
    }

    public function hasCheckinCoordinates(): bool
    {
        if ($this->checkin_lat === null || $this->checkin_lng === null) {
            return false;
        }

        return app(GeolocationGuardService::class)->hasValidCoordinates(
            (float) $this->checkin_lat,
            (float) $this->checkin_lng
        );
    }

    public function hasCheckoutCoordinates(): bool
    {
        if ($this->checkout_lat === null || $this->checkout_lng === null) {
            return false;
        }

        return app(GeolocationGuardService::class)->hasValidCoordinates(
            (float) $this->checkout_lat,
            (float) $this->checkout_lng
        );
    }

    /**
     * Cek apakah baris presensi ini merupakan jadwal masa depan yang dibuat dari persetujuan permohonan
     * dan belum memiliki rekaman jam check-in aktual.
     */
    public function isFutureScheduled(?Carbon $referenceToday = null): bool
    {
        if (! empty($this->checkin_time) || $this->date === null) {
            return false;
        }

        $today = ($referenceToday ?? Carbon::today())->copy()->startOfDay();

        return Carbon::parse($this->date)->startOfDay()->gt($today);
    }

    /**
     * Siswa hanya terhitung "Belum Pulang" apabila sudah melakukan check-in aktual pada hari kerja tersebut
     * tetapi belum melakukan check-out. Baris Dinas Luar terjadwal yang belum check-in tidak dihitung.
     */
    public function isMissingCheckout(): bool
    {
        return $this->isPresentForJournal()
            && ! empty($this->checkin_time)
            && empty($this->checkout_time);
    }

    /**
     * Deteksi apakah presensi ini berada dalam konteks Dinas Luar / Luar Kantor yang disetujui,
     * termasuk ketika status utama berubah menjadi 'terlambat' akibat check-in melewati batas jam masuk.
     */
    public function hasFieldDutyContext(?bool $hasApprovedFieldDutyRequest = null): bool
    {
        if ($this->isFieldDuty()) {
            return true;
        }

        if ($hasApprovedFieldDutyRequest === true || $this->getAttribute('has_approved_field_duty') === true) {
            return true;
        }

        if (in_array($this->status, ['hadir', 'terlambat'], true) && is_string($this->checkout_notes) && $this->checkout_notes !== '') {
            return str_contains($this->checkout_notes, 'Dinas/Tugas Luar Disetujui:')
                || str_contains($this->checkout_notes, 'Pengajuan disetujui Guru:')
                || str_contains($this->checkout_notes, 'Disetujui Mentor DU/DI:');
        }

        return false;
    }

    /**
     * Resolusi tipe tugas luar ('dinas_luar' atau 'luar_kantor') bila presensi memiliki konteks tugas luar.
     */
    public function resolveFieldDutyType(?bool $hasApprovedFieldDutyRequest = null, ?string $explicitType = null): ?string
    {
        if ($this->isFieldDuty()) {
            return $this->status;
        }

        $attrType = $explicitType ?? $this->getAttribute('field_duty_type');
        if (is_string($attrType) && in_array($attrType, AttendanceRequest::FIELD_DUTY_TYPES, true)) {
            return $attrType;
        }

        if ($this->hasFieldDutyContext($hasApprovedFieldDutyRequest)) {
            return 'dinas_luar';
        }

        return null;
    }

    /**
     * Label badge pendamping konteks tugas luar (hanya muncul bila status utama bukan dinas_luar/luar_kantor,
     * misalnya saat siswa check-in terlambat pada hari Dinas Luar).
     */
    public function resolveCompanionFieldDutyLabel(?bool $hasApprovedFieldDutyRequest = null, ?string $explicitType = null): ?string
    {
        if ($this->isFieldDuty()) {
            return null;
        }

        $type = $this->resolveFieldDutyType($hasApprovedFieldDutyRequest, $explicitType);

        return match ($type) {
            'luar_kantor' => 'WFH / Luar Kantor',
            'dinas_luar' => 'Dinas Luar',
            default => null,
        };
    }

    /**
     * Evaluasi status geofencing check-in secara akurat untuk UI daftar & modal peta
     * agar tidak pernah menampilkan "Dalam Radius" ketika koordinat GPS kosong atau sedang Bebas Radius (Dinas Luar).
     *
     * @return array{
     *     state: string,
     *     label: string,
     *     short_label: string,
     *     variant: string,
     *     show_list_badge: bool,
     *     distance_meters: int|null
     * }
     */
    public function resolveGeofenceMeta(?Company $company = null, ?bool $hasApprovedFieldDutyRequest = null): array
    {
        $company = $company ?? ($this->relationLoaded('studentPkl') ? $this->studentPkl?->company : null);
        $hasCoords = $this->hasCheckinCoordinates();
        $isFieldDuty = $this->hasFieldDutyContext($hasApprovedFieldDutyRequest);
        $fieldDutyType = $this->resolveFieldDutyType($hasApprovedFieldDutyRequest);
        $dutyContextText = $fieldDutyType === 'luar_kantor' ? 'Luar Kantor' : 'Dinas Luar';

        $distanceMeters = null;
        $isPhysicallyWithinEffectiveRadius = null;

        if ($hasCoords && $company && $company->latitude !== null && $company->longitude !== null) {
            $geoGuard = app(GeolocationGuardService::class);
            $compLat = (float) $company->latitude;
            $compLng = (float) $company->longitude;

            if ($geoGuard->hasValidCoordinates($compLat, $compLng)) {
                $dist = $geoGuard->calculateDistance(
                    (float) $this->checkin_lat,
                    (float) $this->checkin_lng,
                    $compLat,
                    $compLng
                );
                $distanceMeters = (int) round($dist);
                $effectiveRadius = $geoGuard->calculateEffectiveRadius(
                    (float) ($company->radius_meters ?? 100),
                    $this->accuracy_meters
                );
                $isPhysicallyWithinEffectiveRadius = ($dist <= $effectiveRadius);
            }
        }

        if ($this->is_mock_detected) {
            return [
                'state' => 'mock_gps',
                'label' => 'Fake GPS Terdeteksi',
                'short_label' => 'Fake GPS Terdeteksi',
                'variant' => 'rose',
                'show_list_badge' => true,
                'distance_meters' => $distanceMeters,
            ];
        }

        if ($this->isNonWorkingStatus()) {
            return [
                'state' => 'non_working',
                'label' => 'Tidak Wajib Presensi',
                'short_label' => '—',
                'variant' => 'slate',
                'show_list_badge' => false,
                'distance_meters' => null,
            ];
        }

        if ($this->is_within_radius === false) {
            return [
                'state' => 'outside_radius',
                'label' => 'Luar Radius',
                'short_label' => 'Luar Radius',
                'variant' => 'rose',
                'show_list_badge' => true,
                'distance_meters' => $distanceMeters,
            ];
        }

        if (! $hasCoords) {
            if ($isFieldDuty) {
                return [
                    'state' => 'field_duty_no_gps',
                    'label' => 'Bebas Radius (Tanpa GPS)',
                    'short_label' => 'Bebas Radius',
                    'variant' => 'teal',
                    'show_list_badge' => ! empty($this->checkin_time),
                    'distance_meters' => null,
                ];
            }

            return [
                'state' => 'no_gps',
                'label' => 'Tanpa Koordinat GPS',
                'short_label' => 'Tanpa GPS',
                'variant' => 'slate',
                'show_list_badge' => false,
                'distance_meters' => null,
            ];
        }

        if ($isFieldDuty) {
            return [
                'state' => 'field_duty',
                'label' => "Bebas Radius ({$dutyContextText})",
                'short_label' => 'Bebas Radius',
                'variant' => 'teal',
                'show_list_badge' => true,
                'distance_meters' => $distanceMeters,
            ];
        }

        if ($company && ! $company->gps_enabled) {
            return [
                'state' => 'gps_disabled',
                'label' => 'Bebas Radius (GPS Nonaktif)',
                'short_label' => 'Bebas Radius',
                'variant' => 'slate',
                'show_list_badge' => true,
                'distance_meters' => $distanceMeters,
            ];
        }

        if ($this->is_within_radius === true) {
            if ($isPhysicallyWithinEffectiveRadius === false) {
                return [
                    'state' => 'gps_disabled',
                    'label' => 'Bebas Radius',
                    'short_label' => 'Bebas Radius',
                    'variant' => 'teal',
                    'show_list_badge' => true,
                    'distance_meters' => $distanceMeters,
                ];
            }

            return [
                'state' => 'within_radius',
                'label' => 'Dalam Radius',
                'short_label' => 'Dalam Radius',
                'variant' => 'emerald',
                'show_list_badge' => true,
                'distance_meters' => $distanceMeters,
            ];
        }

        return [
            'state' => 'no_gps',
            'label' => 'Tidak Terdata',
            'short_label' => '—',
            'variant' => 'slate',
            'show_list_badge' => false,
            'distance_meters' => $distanceMeters,
        ];
    }

    /**
     * Evaluasi status geofencing check-out untuk badge foto pulang & kartu riwayat.
     *
     * @return array{state: string, label: string, variant: string, show_badge: bool}
     */
    public function resolveCheckoutGeofenceMeta(?Company $company = null, ?bool $hasApprovedFieldDutyRequest = null): array
    {
        $company = $company ?? ($this->relationLoaded('studentPkl') ? $this->studentPkl?->company : null);
        $isFieldDuty = $this->hasFieldDutyContext($hasApprovedFieldDutyRequest);

        if ($this->is_checkout_mock_detected) {
            return [
                'state' => 'mock_gps',
                'label' => 'Fake GPS Pulang',
                'variant' => 'rose',
                'show_badge' => true,
            ];
        }

        if ($this->is_checkout_within_radius === false) {
            return [
                'state' => 'outside_radius',
                'label' => 'Luar Radius',
                'variant' => 'rose',
                'show_badge' => true,
            ];
        }

        if ($this->is_checkout_within_radius === true) {
            if ($isFieldDuty) {
                return [
                    'state' => 'field_duty',
                    'label' => 'Bebas Radius',
                    'variant' => 'teal',
                    'show_badge' => true,
                ];
            }

            if (! $this->hasCheckoutCoordinates()) {
                return [
                    'state' => 'no_gps',
                    'label' => 'Tanpa GPS',
                    'variant' => 'slate',
                    'show_badge' => false,
                ];
            }

            if ($company && ! $company->gps_enabled) {
                return [
                    'state' => 'gps_disabled',
                    'label' => 'Bebas Radius',
                    'variant' => 'slate',
                    'show_badge' => true,
                ];
            }

            return [
                'state' => 'within_radius',
                'label' => 'Dalam Radius',
                'variant' => 'emerald',
                'show_badge' => true,
            ];
        }

        return [
            'state' => 'unknown',
            'label' => 'Tidak Terdata',
            'variant' => 'slate',
            'show_badge' => false,
        ];
    }

    /**
     * Evaluasi indikator status jurnal harian yang berpasangan dengan tanggal presensi ini.
     *
     * @return array{
     *     state: string,
     *     has_journal: bool,
     *     journal_id: int|null,
     *     badge_label: string|null,
     *     box_label: string,
     *     pill_class: string,
     *     box_text_class: string,
     *     photos_count: int,
     *     excerpt: string|null
     * }
     */
    public function resolveJournalIndicatorMeta(?Journal $journal = null): array
    {
        if ($journal === null && $this->relationLoaded('matchedJournal')) {
            /** @var Journal|null $loaded */
            $loaded = $this->getRelation('matchedJournal');
            $journal = $loaded;
        }

        if ($journal !== null) {
            $photosCount = $journal->relationLoaded('photos') ? $journal->photos->count() : 0;
            $excerpt = $journal->activity_description
                ? Str::limit(trim(preg_replace('/\s+/', ' ', (string) $journal->activity_description)), 95)
                : null;

            $mapped = match ($journal->status) {
                'approved' => [
                    'state' => 'approved',
                    'badge_label' => 'Jurnal Disetujui',
                    'box_label' => 'Disetujui',
                    'pill_class' => 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100',
                    'box_text_class' => 'text-emerald-700',
                ],
                'review_guru', 'pending_teacher' => [
                    'state' => 'pending_teacher',
                    'badge_label' => 'Jurnal: Menunggu Guru',
                    'box_label' => 'Menunggu Guru',
                    'pill_class' => 'bg-amber-50 text-amber-700 border-amber-200 hover:bg-amber-100',
                    'box_text_class' => 'text-amber-700',
                ],
                'submitted', 'pending_dudi' => [
                    'state' => 'pending_dudi',
                    'badge_label' => 'Jurnal: Menunggu DU/DI',
                    'box_label' => 'Menunggu DU/DI',
                    'pill_class' => 'bg-sky-50 text-sky-700 border-sky-200 hover:bg-sky-100',
                    'box_text_class' => 'text-sky-700',
                ],
                'revision', 'rejected' => [
                    'state' => 'revision',
                    'badge_label' => 'Jurnal: Perlu Revisi',
                    'box_label' => 'Perlu Revisi',
                    'pill_class' => 'bg-rose-50 text-rose-700 border-rose-200 hover:bg-rose-100',
                    'box_text_class' => 'text-rose-700',
                ],
                'draft' => [
                    'state' => 'draft',
                    'badge_label' => 'Jurnal: Draft',
                    'box_label' => 'Masih Draft',
                    'pill_class' => 'bg-slate-100 text-slate-700 border-slate-300 hover:bg-slate-200',
                    'box_text_class' => 'text-slate-700',
                ],
                default => [
                    'state' => (string) $journal->status,
                    'badge_label' => 'Jurnal: '.ucfirst((string) $journal->status),
                    'box_label' => ucfirst((string) $journal->status),
                    'pill_class' => 'bg-slate-100 text-slate-700 border-slate-200 hover:bg-slate-200',
                    'box_text_class' => 'text-slate-700',
                ],
            };

            return array_merge($mapped, [
                'has_journal' => true,
                'journal_id' => (int) $journal->id,
                'photos_count' => $photosCount,
                'excerpt' => $excerpt,
            ]);
        }

        if ($this->isFutureScheduled()) {
            return [
                'state' => 'scheduled',
                'has_journal' => false,
                'journal_id' => null,
                'badge_label' => null,
                'box_label' => 'Terjadwal',
                'pill_class' => 'bg-slate-100 text-slate-500 border-slate-200',
                'box_text_class' => 'text-slate-400',
                'photos_count' => 0,
                'excerpt' => null,
            ];
        }

        if (in_array($this->status, ['izin', 'sakit'], true)) {
            return [
                'state' => 'exempt',
                'has_journal' => false,
                'journal_id' => null,
                'badge_label' => 'Bebas Jurnal',
                'box_label' => 'Tidak Wajib',
                'pill_class' => 'bg-slate-100 text-slate-500 border-slate-200',
                'box_text_class' => 'text-slate-400',
                'photos_count' => 0,
                'excerpt' => null,
            ];
        }

        if ($this->status === 'alfa') {
            return [
                'state' => 'alfa',
                'has_journal' => false,
                'journal_id' => null,
                'badge_label' => 'Tanpa Jurnal',
                'box_label' => '—',
                'pill_class' => 'bg-slate-100 text-slate-500 border-slate-200',
                'box_text_class' => 'text-slate-400',
                'photos_count' => 0,
                'excerpt' => null,
            ];
        }

        return [
            'state' => 'missing',
            'has_journal' => false,
            'journal_id' => null,
            'badge_label' => 'Belum Isi Jurnal',
            'box_label' => 'Belum Mengisi',
            'pill_class' => 'bg-rose-50 text-rose-700 border-rose-200',
            'box_text_class' => 'text-rose-600',
            'photos_count' => 0,
            'excerpt' => null,
        ];
    }

    /**
     * URL terproteksi untuk selfie presensi masuk (disajikan dari disk privat).
     */
    public function getCheckinPhotoUrlAttribute(): ?string
    {
        return $this->checkin_photo_path
            ? route('secure.file', ['type' => 'presensi', 'id' => $this->id])
            : null;
    }

    /**
     * URL terproteksi untuk selfie presensi pulang (disajikan dari disk privat).
     */
    public function getCheckoutPhotoUrlAttribute(): ?string
    {
        return $this->checkout_photo_path
            ? route('secure.file', ['type' => 'presensi-pulang', 'id' => $this->id])
            : null;
    }

    public function studentPkl(): BelongsTo
    {
        return $this->belongsTo(StudentPkl::class);
    }

    public function workGroup(): BelongsTo
    {
        return $this->belongsTo(CompanyWorkGroup::class, 'work_group_id');
    }

    public function shiftVerifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shift_verified_by');
    }

    public function hasShiftSnapshot(): bool
    {
        $hours = $this->shift_work_hours_snapshot;

        return is_array($hours) && isset($hours['checkin_start'], $hours['checkin_late'], $hours['checkout_start']);
    }

    public function isShiftPendingVerification(): bool
    {
        return $this->shift_verification_status === self::SHIFT_VERIFICATION_PENDING;
    }

    public function getEffectiveShiftLabelAttribute(): ?string
    {
        if (! empty($this->shift_name_snapshot)) {
            return $this->shift_name_snapshot;
        }

        if ($this->relationLoaded('workGroup') && $this->workGroup) {
            return $this->workGroup->name;
        }

        return null;
    }

    public function getShiftVerificationLabelAttribute(): ?string
    {
        return match ($this->shift_verification_status) {
            self::SHIFT_VERIFICATION_PENDING => 'Menunggu Konfirmasi Shift',
            self::SHIFT_VERIFICATION_VERIFIED => 'Shift Terverifikasi',
            self::SHIFT_VERIFICATION_CORRECTED => 'Shift Dikoreksi',
            default => null,
        };
    }

    public function checkinOverriddenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checkin_overridden_by');
    }

    public function checkoutOverriddenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checkout_overridden_by');
    }

    public function checkinFaceMatchedSample(): BelongsTo
    {
        return $this->belongsTo(StudentFaceSample::class, 'checkin_face_matched_sample_id');
    }

    public function checkoutFaceMatchedSample(): BelongsTo
    {
        return $this->belongsTo(StudentFaceSample::class, 'checkout_face_matched_sample_id');
    }

    public function isCheckinFaceFlagged(): bool
    {
        return in_array($this->checkin_face_status, self::FACE_FLAGGED_STATUSES, true);
    }

    public function isCheckoutFaceFlagged(): bool
    {
        return in_array($this->checkout_face_status, self::FACE_FLAGGED_STATUSES, true);
    }

    public function isAnyFaceFlagged(): bool
    {
        return $this->isCheckinFaceFlagged() || $this->isCheckoutFaceFlagged();
    }

    public function getCheckinFaceFlagLabelAttribute(): ?string
    {
        return self::formatFaceFlagLabel($this->checkin_face_status, $this->checkin_face_score);
    }

    public function getCheckoutFaceFlagLabelAttribute(): ?string
    {
        return self::formatFaceFlagLabel($this->checkout_face_status, $this->checkout_face_score);
    }

    public static function formatFaceFlagLabel(?string $status, ?float $score): ?string
    {
        return match ($status) {
            self::FACE_STATUS_MISMATCH => '[FLAG] Wajah Tidak Cocok'.($score !== null ? ' - '.round($score).'%' : ''),
            self::FACE_STATUS_NO_FACE => '[FLAG] Wajah Tidak Terdeteksi',
            self::FACE_STATUS_MULTIPLE_FACES => '[FLAG] Terdeteksi Lebih dari 1 Wajah',
            self::FACE_STATUS_INVALID_IMAGE => '[FLAG] Swafoto Tidak Valid',
            default => null,
        };
    }

    public function getCheckinFaceReferenceUrlAttribute(): ?string
    {
        return $this->checkin_face_matched_sample_id
            ? route('secure.file', ['type' => 'wajah-sampel', 'id' => $this->checkin_face_matched_sample_id])
            : null;
    }

    public function getCheckoutFaceReferenceUrlAttribute(): ?string
    {
        return $this->checkout_face_matched_sample_id
            ? route('secure.file', ['type' => 'wajah-sampel', 'id' => $this->checkout_face_matched_sample_id])
            : null;
    }

    public function student(): HasOneThrough
    {
        return $this->hasOneThrough(
            Student::class,
            StudentPkl::class,
            'id',
            'id',
            'student_pkl_id',
            'student_id'
        );
    }

    public function getCheckInAtAttribute(): ?string
    {
        return $this->checkin_time;
    }

    public function getCheckOutAtAttribute(): ?string
    {
        return $this->checkout_time;
    }

    /**
     * Scope query untuk pencocokan tanggal sargable performa tinggi (MySQL/PostgreSQL)
     * sekaligus kompatibel dengan SQLite testing.
     */
    public function scopeForDate($query, string $date)
    {
        return DB::getDriverName() === 'sqlite'
            ? $query->whereDate('date', $date)
            : $query->where('date', $date);
    }
}
