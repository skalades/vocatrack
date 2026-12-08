<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class AttendanceMassOverride extends Model
{
    use BelongsToSchool, HasFactory;

    public const SCOPE_CHECKIN = 'checkin';

    public const SCOPE_CHECKOUT = 'checkout';

    public const SCOPE_FULL = 'full';

    public const SCOPE_LABELS = [
        self::SCOPE_CHECKIN => 'Absen Masuk',
        self::SCOPE_CHECKOUT => 'Absen Pulang',
        self::SCOPE_FULL => 'Kehadiran Seharian (Masuk & Pulang)',
    ];

    protected $fillable = [
        'school_id',
        'date',
        'scope',
        'major_id',
        'company_id',
        'custom_checkin_time',
        'custom_checkout_time',
        'reason',
        'affected_count',
        'skipped_count',
        'summary_meta',
        'snapshots',
        'created_by',
        'revoked_at',
        'revoked_by',
        'revoke_reason',
    ];

    protected $casts = [
        'date' => 'date',
        'affected_count' => 'integer',
        'skipped_count' => 'integer',
        'summary_meta' => 'array',
        'snapshots' => 'array',
        'revoked_at' => 'datetime',
    ];

    public function getScopeLabelAttribute(): string
    {
        return self::SCOPE_LABELS[$this->scope] ?? $this->scope;
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function major(): BelongsTo
    {
        return $this->belongsTo(Major::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    public function scopeForDate($query, string $date)
    {
        return DB::getDriverName() === 'sqlite'
            ? $query->whereDate('date', $date)
            : $query->where('date', $date);
    }
}
