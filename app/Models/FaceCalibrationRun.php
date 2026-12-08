<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FaceCalibrationRun extends Model
{
    use BelongsToSchool, HasFactory;

    public const TYPE_ANALYZE_NEW = 'analyze_new_photos';

    public const TYPE_RECALCULATE = 'recalculate_centroids';

    public const TYPE_FULL_RESCAN = 'full_rescan_raw';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_RUNNING = 'running';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'school_id',
        'triggered_by',
        'run_type',
        'status',
        'total_photos',
        'processed_photos',
        'valid_samples',
        'ready_students',
        'flagged_students',
        'started_at',
        'finished_at',
        'error_message',
    ];

    protected $casts = [
        'total_photos' => 'integer',
        'processed_photos' => 'integer',
        'valid_samples' => 'integer',
        'ready_students' => 'integer',
        'flagged_students' => 'integer',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }

    public function getProgressPercentAttribute(): int
    {
        if ($this->status === self::STATUS_COMPLETED) {
            return 100;
        }

        if ($this->total_photos <= 0) {
            return $this->status === self::STATUS_RUNNING ? 15 : 0;
        }

        return min(99, max(0, (int) round(($this->processed_photos / $this->total_photos) * 100)));
    }

    public function getRunTypeLabelAttribute(): string
    {
        return match ($this->run_type) {
            self::TYPE_RECALCULATE => 'Hitung Ulang Semua Sampel',
            self::TYPE_FULL_RESCAN => 'Scan Ulang Gambar Mentah',
            default => 'Analisis Foto (Hari 1 – Hari Ini)',
        };
    }
}
