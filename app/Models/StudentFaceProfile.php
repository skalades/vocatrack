<?php

namespace App\Models;

use App\Services\FaceCalibrationService;
use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentFaceProfile extends Model
{
    use BelongsToSchool, HasFactory;

    public const STATUS_UNCALIBRATED = 'uncalibrated';

    public const STATUS_READY = 'ready';

    public const STATUS_NEEDS_REVIEW = 'needs_review';

    public const STATUS_NO_VALID_SAMPLE = 'no_valid_sample';

    protected $fillable = [
        'school_id',
        'student_pkl_id',
        'status',
        'centroid_embedding',
        'anchor_sample_id',
        'samples_count',
        'outliers_count',
        'consistency_score',
        'model_version',
        'last_calibrated_at',
    ];

    protected $casts = [
        'centroid_embedding' => 'array',
        'samples_count' => 'integer',
        'outliers_count' => 'integer',
        'consistency_score' => 'float',
        'last_calibrated_at' => 'datetime',
    ];

    public function studentPkl(): BelongsTo
    {
        return $this->belongsTo(StudentPkl::class);
    }

    public function anchorSample(): BelongsTo
    {
        return $this->belongsTo(StudentFaceSample::class, 'anchor_sample_id');
    }

    public function samples(): HasMany
    {
        return $this->hasMany(StudentFaceSample::class, 'student_pkl_id', 'student_pkl_id');
    }

    public function isReadyForVerification(): bool
    {
        return in_array($this->status, [self::STATUS_READY, self::STATUS_NEEDS_REVIEW], true)
            && is_array($this->centroid_embedding)
            && count($this->centroid_embedding) >= 64;
    }

    /**
     * Apakah profil siswa sudah memenuhi ambang minimum sampel valid untuk penolakan Strict Mode penuh.
     */
    public function isStrictEnforcementReady(): bool
    {
        return $this->isReadyForVerification()
            && (int) $this->samples_count >= FaceCalibrationService::MIN_STRICT_SAMPLES;
    }

    /**
     * Apakah siswa sedang berada pada fase Warm-up (sudah punya 1-2 sampel, belum mencapai MIN_STRICT_SAMPLES).
     */
    public function isInStrictWarmup(): bool
    {
        return $this->isReadyForVerification() && ! $this->isStrictEnforcementReady();
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_READY => 'Siap / Terkalibrasi',
            self::STATUS_NEEDS_REVIEW => 'Perlu Review (Anomali)',
            self::STATUS_NO_VALID_SAMPLE => 'Belum Ada Sampel Layak',
            default => 'Belum Dikalibrasi',
        };
    }
}
