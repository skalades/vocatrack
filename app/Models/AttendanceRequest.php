<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceRequest extends Model
{
    use BelongsToSchool, HasFactory;

    public const FIELD_DUTY_TYPES = ['dinas_luar', 'luar_kantor'];

    public const LEAVE_TYPES = ['izin', 'sakit'];

    /**
     * Batas maksimal pemilihan tanggal ke depan dari hari ini (H + 2 hari ke depan).
     */
    public const MAX_ADVANCE_DAYS = 2;

    /**
     * Batas maksimal durasi hari untuk Izin & Sakit (maksimal 3 hari tanggal).
     */
    public const MAX_LEAVE_SPAN_DAYS = 3;

    /**
     * Batas maksimal durasi hari untuk Dinas Luar / Luar Kantor (maksimal 2 hari tanggal).
     */
    public const MAX_FIELD_DUTY_SPAN_DAYS = 2;

    public const MAX_REQUEST_SPAN_DAYS = self::MAX_LEAVE_SPAN_DAYS;

    public static function maxSpanDaysForType(?string $type): int
    {
        return in_array($type, self::FIELD_DUTY_TYPES, true)
            ? self::MAX_FIELD_DUTY_SPAN_DAYS
            : self::MAX_LEAVE_SPAN_DAYS;
    }

    protected $fillable = [
        'school_id',
        'student_pkl_id',
        'type',
        'start_date',
        'end_date',
        'reason',
        'destination_location',
        'attachment_path',
        'status',
        'reviewer_id',
        'reviewer_role',
        'reviewer_notes',
        'reviewed_at',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'reviewed_at' => 'datetime',
    ];

    /**
     * URL terproteksi untuk lampiran permohonan (disajikan dari disk privat).
     */
    public function getAttachmentUrlAttribute(): ?string
    {
        return $this->attachment_path
            ? route('secure.file', ['type' => 'permohonan', 'id' => $this->id])
            : null;
    }

    public function studentPkl(): BelongsTo
    {
        return $this->belongsTo(StudentPkl::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    /**
     * Scope permohonan yang menjadi wewenang Guru Pembimbing:
     * - Izin & Sakit (selalu oleh Guru Pembimbing)
     * - Dinas Luar & Luar Kantor apabila perusahaan tidak mewajibkan validasi pembimbing industri.
     */
    public function scopeForTeacherReview($query)
    {
        return $query->where(function ($q) {
            $q->whereIn('type', ['izin', 'sakit'])
                ->orWhere(function ($sub) {
                    $sub->whereIn('type', self::FIELD_DUTY_TYPES)
                        ->whereHas('studentPkl.company', fn ($c) => $c->where('requires_industry_approval', false));
                });
        });
    }

    /**
     * Cari permohonan Dinas Luar / Luar Kantor yang telah disetujui dan mencakup tanggal tertentu.
     */
    public static function findApprovedFieldDutyForDate(int $studentPklId, string $date): ?self
    {
        return static::where('student_pkl_id', $studentPklId)
            ->whereIn('type', self::FIELD_DUTY_TYPES)
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->latest('reviewed_at')
            ->first();
    }
}
