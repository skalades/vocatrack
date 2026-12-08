<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Student extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'class_id',
        'nis',
        'nisn',
        'parent_token',
        'is_parent_portal_active',
        'academic_status',
        'graduation_year',
    ];

    protected $casts = [
        'is_parent_portal_active' => 'boolean',
    ];

    protected $attributes = [
        'is_parent_portal_active' => true,
        'academic_status' => 'active',
    ];

    public function scopeActive($query)
    {
        return $query->where('academic_status', 'active');
    }

    public function scopeGraduated($query)
    {
        return $query->where('academic_status', 'graduated');
    }

    public function isGraduated(): bool
    {
        return $this->academic_status === 'graduated';
    }

    protected static function booted(): void
    {
        static::creating(function (Student $student) {
            if (empty($student->parent_token)) {
                $student->parent_token = Str::random(32);
            }
            if (is_null($student->is_parent_portal_active)) {
                $student->is_parent_portal_active = true;
            }
        });
    }

    public function regenerateParentToken(): string
    {
        $newToken = Str::random(32);
        $this->update(['parent_token' => $newToken]);

        return $newToken;
    }

    public function getParentMonitoringUrlAttribute(): ?string
    {
        if (empty($this->parent_token)) {
            return null;
        }

        return route('parent.monitor', ['token' => $this->parent_token]);
    }

    public function getNameAttribute(): ?string
    {
        return $this->user?->name;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function class(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function studentPkls(): HasMany
    {
        return $this->hasMany(StudentPkl::class);
    }

    public function studentPkl(): HasOne
    {
        return $this->hasOne(StudentPkl::class);
    }

    public function activePkl(): HasOne
    {
        return $this->hasOne(StudentPkl::class)
            ->where('status', 'active')
            ->orderByRaw('CASE WHEN (start_date IS NULL OR start_date <= CURRENT_DATE) AND (end_date IS NULL OR end_date >= CURRENT_DATE) THEN 0 ELSE 1 END ASC')
            ->latest('id');
    }

    /**
     * Mengambil penempatan PKL yang sedang aktif pada tanggal tertentu
     * (mendukung skenario multi-perusahaan dalam satu periode PKL).
     */
    public function resolveActivePkl(?Carbon $date = null, array $relations = []): ?StudentPkl
    {
        $targetDate = $date ?? Carbon::today();
        $query = $this->studentPkls()
            ->whereIn('status', ['assigned', 'active'])
            ->with(array_unique(array_merge(['pklPeriod', 'company'], $relations)))
            ->orderByDesc('start_date')
            ->orderByDesc('id');

        $candidates = $query->get();

        return $candidates->first(fn (StudentPkl $spkl) => $spkl->coversDate($targetDate));
    }
}
