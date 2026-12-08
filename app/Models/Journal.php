<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Support\Facades\DB;

class Journal extends Model
{
    use BelongsToSchool, HasFactory;

    protected $fillable = [
        'school_id',
        'student_pkl_id',
        'date',
        'activity_description',
        'description',
        'status',
    ];

    public function setDescriptionAttribute($value): void
    {
        $this->attributes['activity_description'] = $value;
    }

    public function getDescriptionAttribute(): ?string
    {
        return $this->attributes['activity_description'] ?? null;
    }

    protected $casts = [
        'date' => 'date',
    ];

    public function studentPkl(): BelongsTo
    {
        return $this->belongsTo(StudentPkl::class);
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

    public function getActivityAttribute(): ?string
    {
        return $this->activity_description;
    }

    public function getContentAttribute(): ?string
    {
        return $this->activity_description;
    }

    public function photos(): HasMany
    {
        return $this->hasMany(JournalPhoto::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(JournalApproval::class)->orderBy('created_at', 'desc');
    }

    public function learningObjectives(): BelongsToMany
    {
        return $this->belongsToMany(LearningObjective::class, 'journal_learning_objective');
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
