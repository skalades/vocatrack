<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class StudentMessageSession extends Model
{
    use BelongsToSchool, HasFactory;

    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    protected $fillable = [
        'school_id',
        'student_pkl_id',
        'category',
        'subject',
        'status',
        'opened_by_id',
        'closed_by_id',
        'closed_by_role',
        'closed_at',
        'last_message_at',
    ];

    protected $casts = [
        'closed_at' => 'datetime',
        'last_message_at' => 'datetime',
    ];

    public function studentPkl(): BelongsTo
    {
        return $this->belongsTo(StudentPkl::class);
    }

    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by_id');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(StudentMessage::class, 'session_id');
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(StudentMessage::class, 'session_id')->latestOfMany('id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_OPEN);
    }

    public function scopeClosed(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_CLOSED);
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    public function isClosed(): bool
    {
        return $this->status === self::STATUS_CLOSED;
    }

    public function getCategoryMetaAttribute(): ?array
    {
        if (! $this->category) {
            return null;
        }

        return StudentMessage::TEMPLATES[$this->category] ?? null;
    }

    public function getCategoryLabelAttribute(): string
    {
        return $this->category_meta['label'] ?? 'Percakapan Umum';
    }

    public function getDisplayTitleAttribute(): string
    {
        $subject = trim((string) ($this->subject ?? ''));

        return $subject !== '' ? $subject : $this->category_label;
    }

    public function getClosedByRoleLabelAttribute(): ?string
    {
        if (! $this->closed_by_role) {
            return null;
        }

        return match ($this->closed_by_role) {
            'siswa' => 'Siswa',
            'guru-pembimbing' => 'Guru Pembimbing',
            'admin-sekolah' => 'Admin Sekolah',
            default => ucfirst((string) $this->closed_by_role),
        };
    }
}
