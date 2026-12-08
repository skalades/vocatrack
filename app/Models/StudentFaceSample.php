<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentFaceSample extends Model
{
    use BelongsToSchool, HasFactory;

    public const SOURCE_CHECKIN = 'checkin';

    public const SOURCE_CHECKOUT = 'checkout';

    public const SOURCE_MANUAL = 'manual_enrollment';

    public const REASON_NO_FACE = 'no_face';

    public const REASON_MULTIPLE_FACES = 'multiple_faces';

    public const REASON_LOW_QUALITY = 'low_quality';

    public const REASON_OUTLIER = 'outlier_mismatch';

    public const REASON_EXCLUDED_BY_ADMIN = 'excluded_by_admin';

    public const REASON_WINDOW_LIMIT = 'window_limit';

    protected $fillable = [
        'school_id',
        'student_pkl_id',
        'attendance_id',
        'photo_source',
        'photo_path',
        'captured_date',
        'embedding',
        'face_count',
        'quality_score',
        'similarity_to_centroid',
        'is_included',
        'is_anchor',
        'excluded_reason',
        'model_version',
    ];

    protected $casts = [
        'captured_date' => 'date',
        'embedding' => 'array',
        'face_count' => 'integer',
        'quality_score' => 'float',
        'similarity_to_centroid' => 'float',
        'is_included' => 'boolean',
        'is_anchor' => 'boolean',
    ];

    public function studentPkl(): BelongsTo
    {
        return $this->belongsTo(StudentPkl::class);
    }

    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo_path
            ? route('secure.file', ['type' => 'wajah-sampel', 'id' => $this->id])
            : null;
    }

    public function getExcludedReasonLabelAttribute(): ?string
    {
        return match ($this->excluded_reason) {
            self::REASON_NO_FACE => 'Wajah Tidak Terdeteksi',
            self::REASON_MULTIPLE_FACES => 'Lebih dari 1 Wajah',
            self::REASON_LOW_QUALITY => 'Kualitas Foto Rendah / Buram',
            self::REASON_OUTLIER => 'Anomali (Wajah Berbeda dari Mayoritas)',
            self::REASON_EXCLUDED_BY_ADMIN => 'Dikecualikan Manual oleh Admin',
            self::REASON_WINDOW_LIMIT => 'Cadangan (Di Luar Top-K Sampel Terbaik)',
            default => $this->excluded_reason,
        };
    }
}
