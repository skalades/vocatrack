<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Penugasan & riwayat rotasi grup kerja/shift siswa PKL berdasarkan rentang tanggal berlaku.
 */
class StudentWorkGroupAssignment extends Model
{
    use BelongsToSchool, HasFactory;

    protected $fillable = [
        'school_id',
        'student_pkl_id',
        'work_group_id',
        'start_date',
        'end_date',
        'notes',
        'created_by_user_id',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
    ];

    public function studentPkl(): BelongsTo
    {
        return $this->belongsTo(StudentPkl::class);
    }

    public function workGroup(): BelongsTo
    {
        return $this->belongsTo(CompanyWorkGroup::class, 'work_group_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * Cek apakah penugasan shift ini berlaku pada tanggal tertentu.
     */
    public function coversDate(Carbon $date): bool
    {
        $target = $date->copy()->startOfDay();

        if ($this->start_date && $target->lt($this->start_date->copy()->startOfDay())) {
            return false;
        }

        if ($this->end_date && $target->gt($this->end_date->copy()->startOfDay())) {
            return false;
        }

        return true;
    }

    /**
     * Label ringkas periode berlaku rotasi untuk tampilan UI.
     */
    public function getPeriodLabelAttribute(): string
    {
        $start = $this->start_date ? $this->start_date->format('d M Y') : 'Awal PKL';
        $end = $this->end_date ? $this->end_date->format('d M Y') : 'Seterusnya';

        return "{$start} – {$end}";
    }
}
