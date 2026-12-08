<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentMessage extends Model
{
    use BelongsToSchool, HasFactory;

    /**
     * Template pesan khusus yang dapat dipilih siswa saat mengirim pesan.
     * Single source of truth untuk validasi, filter, dan tampilan UI lintas role.
     */
    public const TEMPLATES = [
        'kendala_tempat_kerja' => [
            'label' => 'Kendala di Tempat Kerja',
            'short' => 'Tempat Kerja',
            'description' => 'Tugas, lingkungan kerja, atau koordinasi di DU/DI',
            'prefill' => 'Halo Pak/Bu, saya ingin menyampaikan kendala di tempat kerja terkait ',
            'badge_class' => 'bg-amber-50 text-amber-800 border-amber-200/80',
            'pill_active_class' => 'bg-amber-600 text-white border-amber-600',
        ],
        'kendala_aplikasi' => [
            'label' => 'Kendala Aplikasi',
            'short' => 'Aplikasi',
            'description' => 'Error presensi, GPS, jurnal, atau akun VokaTrack',
            'prefill' => 'Halo Pak/Bu, saya mengalami kendala aplikasi VokaTrack saat ',
            'badge_class' => 'bg-sky-50 text-sky-800 border-sky-200/80',
            'pill_active_class' => 'bg-sky-600 text-white border-sky-600',
        ],
        'kendala_jadwal' => [
            'label' => 'Kendala Jadwal',
            'short' => 'Jadwal',
            'description' => 'Perubahan shift, hari libur, atau jam masuk/pulang',
            'prefill' => 'Halo Pak/Bu, saya ingin berkoordinasi mengenai kendala jadwal PKL karena ',
            'badge_class' => 'bg-indigo-50 text-indigo-800 border-indigo-200/80',
            'pill_active_class' => 'bg-indigo-600 text-white border-indigo-600',
        ],
        'konsultasi_umum' => [
            'label' => 'Konsultasi / Lainnya',
            'short' => 'Lainnya',
            'description' => 'Pertanyaan umum bimbingan PKL',
            'prefill' => 'Halo Pak/Bu, saya ingin berkonsultasi mengenai ',
            'badge_class' => 'bg-emerald-50 text-emerald-800 border-emerald-200/80',
            'pill_active_class' => 'bg-emerald-700 text-white border-emerald-700',
        ],
    ];

    protected $fillable = [
        'school_id',
        'student_pkl_id',
        'session_id',
        'sender_id',
        'sender_role',
        'template_key',
        'body',
        'attachment_path',
        'read_by_student_at',
        'read_by_teacher_at',
        'read_by_admin_at',
    ];

    protected $casts = [
        'read_by_student_at' => 'datetime',
        'read_by_teacher_at' => 'datetime',
        'read_by_admin_at' => 'datetime',
    ];

    public static function templateKeys(): array
    {
        return array_keys(self::TEMPLATES);
    }

    public function studentPkl(): BelongsTo
    {
        return $this->belongsTo(StudentPkl::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(StudentMessageSession::class, 'session_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function getAttachmentUrlAttribute(): ?string
    {
        return $this->attachment_path
            ? route('secure.file', ['type' => 'pesan', 'id' => $this->id])
            : null;
    }

    public function getTemplateMetaAttribute(): ?array
    {
        if (! $this->template_key) {
            return null;
        }

        return self::TEMPLATES[$this->template_key] ?? null;
    }

    public function getTemplateLabelAttribute(): ?string
    {
        return $this->template_meta['label'] ?? null;
    }

    public function isFromStudent(): bool
    {
        return $this->sender_role === 'siswa';
    }

    public function isFromTeacher(): bool
    {
        return $this->sender_role === 'guru-pembimbing';
    }

    public function isFromAdmin(): bool
    {
        return $this->sender_role === 'admin-sekolah';
    }
}
