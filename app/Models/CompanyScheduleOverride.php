<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pengecualian jadwal pada tanggal tertentu (libur mendadak, masuk pengganti, atau tukar shift).
 */
class CompanyScheduleOverride extends Model
{
    use BelongsToSchool, HasFactory;

    protected $fillable = [
        'school_id',
        'company_id',
        'batch_id',
        'work_group_id',
        'student_pkl_id',
        'override_date',
        'override_type',
        'target_work_group_id',
        'custom_work_hours',
        'reason',
        'created_by_user_id',
    ];

    protected $casts = [
        'override_date' => 'date',
        'custom_work_hours' => 'array',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function workGroup(): BelongsTo
    {
        return $this->belongsTo(CompanyWorkGroup::class, 'work_group_id');
    }

    public function targetWorkGroup(): BelongsTo
    {
        return $this->belongsTo(CompanyWorkGroup::class, 'target_work_group_id');
    }

    public function studentPkl(): BelongsTo
    {
        return $this->belongsTo(StudentPkl::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * Ringkasan cakupan target override (Siswa tertentu, Grup tertentu, atau Seluruh DU/DI).
     */
    public function getTargetLabelAttribute(): string
    {
        if ($this->student_pkl_id) {
            return $this->studentPkl?->student?->user?->name ?? 'Siswa #'.$this->student_pkl_id;
        }

        if ($this->work_group_id) {
            return 'Grup: '.($this->workGroup?->name ?? 'Grup #'.$this->work_group_id);
        }

        return 'Semua Siswa DU/DI';
    }
}
