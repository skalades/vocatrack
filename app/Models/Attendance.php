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
        'date',
        'status',
        'checkin_time',
        'checkin_photo_path',
        'checkin_lat',
        'checkin_lng',
        'is_within_radius',
        'accuracy_meters',
        'is_mock_detected',
        'checkin_overridden_at',
        'checkin_overridden_by',
        'checkout_time',
        'checkout_photo_path',
        'checkout_lat',
        'checkout_lng',
        'is_checkout_within_radius',
        'checkout_accuracy_meters',
        'is_checkout_mock_detected',
        'checkout_overridden_at',
        'checkout_overridden_by',
        'checkout_notes',
    ];

    protected $casts = [
        'date' => 'date',
        'is_within_radius' => 'boolean',
        'accuracy_meters' => 'integer',
        'is_mock_detected' => 'boolean',
        'checkin_overridden_at' => 'datetime',
        'checkin_lat' => 'float',
        'checkin_lng' => 'float',
        'is_checkout_within_radius' => 'boolean',
        'checkout_accuracy_meters' => 'integer',
        'is_checkout_mock_detected' => 'boolean',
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

    public function checkinOverriddenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checkin_overridden_by');
    }

    public function checkoutOverriddenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checkout_overridden_by');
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
