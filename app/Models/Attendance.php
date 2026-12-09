<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Support\Facades\DB;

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

    public const FACE_STATUS_SKIPPED = 'skipped';

    public const FACE_FLAGGED_STATUSES = [
        self::FACE_STATUS_MISMATCH,
        self::FACE_STATUS_NO_FACE,
        self::FACE_STATUS_MULTIPLE_FACES,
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
            && empty($this->checkout_time)
            && ! $this->isCheckoutOverridden();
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
