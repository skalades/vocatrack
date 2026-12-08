<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffMessage extends Model
{
    use BelongsToSchool, HasFactory;

    protected $fillable = [
        'school_id',
        'teacher_id',
        'sender_id',
        'sender_role',
        'body',
        'attachment_path',
        'read_by_admin_at',
        'read_by_teacher_at',
    ];

    protected $casts = [
        'read_by_admin_at' => 'datetime',
        'read_by_teacher_at' => 'datetime',
    ];

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function getAttachmentUrlAttribute(): ?string
    {
        return $this->attachment_path
            ? route('secure.file', ['type' => 'pesan-guru', 'id' => $this->id])
            : null;
    }

    public function isFromAdmin(): bool
    {
        return $this->sender_role === 'admin-sekolah';
    }

    public function isFromTeacher(): bool
    {
        return $this->sender_role === 'guru-pembimbing';
    }
}
