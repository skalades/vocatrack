<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Announcement extends Model
{
    use HasFactory, BelongsToSchool;

    protected $fillable = [
        'school_id',
        'author_id',
        'title',
        'content',
        'category',
        'image_path',
        'image_paths',
        'target_role',
        'target_major_id',
        'target_company_id',
        'is_pinned',
        'is_active',
        'published_at',
    ];

    protected $appends = [
        'image_url',
        'image_urls',
        'all_image_paths',
    ];

    protected function casts(): array
    {
        return [
            'image_paths' => 'array',
            'is_pinned' => 'boolean',
            'is_active' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function major(): BelongsTo
    {
        return $this->belongsTo(Major::class, 'target_major_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'target_company_id');
    }

    public function reads(): HasMany
    {
        return $this->hasMany(AnnouncementRead::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeUnreadForUser(Builder $query, User $user): Builder
    {
        return $query->active()
            ->forUser($user)
            ->whereDoesntHave('reads', function (Builder $q) use ($user) {
                $q->where('user_id', $user->id);
            });
    }

    public function scopePinnedFirst(Builder $query): Builder
    {
        return $query->orderByDesc('is_pinned')
            ->orderByDesc('published_at')
            ->orderByDesc('created_at');
    }

    /**
     * Scoping announcements specifically for a user based on role, major, and company.
     */
    public function scopeForUser(Builder $query, User $user): Builder
    {
        $role = $user->role;

        // Super-admin & Admin Sekolah see all announcements within the school
        if (in_array($role, ['super-admin', 'admin-sekolah'])) {
            return $query;
        }

        if ($role === 'siswa') {
            $majorId = $user->student?->class?->major_id;
            $companyId = $user->student?->resolveActivePkl()?->company_id
                ?? $user->student?->activePkl?->company_id;

            return $query->whereIn('target_role', ['all', 'siswa'])
                ->tap(fn (Builder $q) => $this->applyNullableColumnFilter($q, 'target_major_id', $majorId ? [$majorId] : []))
                ->tap(fn (Builder $q) => $this->applyNullableColumnFilter($q, 'target_company_id', $companyId ? [$companyId] : []));
        }

        if ($role === 'guru-pembimbing') {
            $majorIds = $user->teacher ? $user->teacher->accessibleMajorIds() : [];
            $companyIds = $user->teacher
                ? $user->teacher->studentPkls()
                    ->whereNotIn('status', ['withdrawn', 'canceled'])
                    ->pluck('company_id')
                    ->filter()
                    ->unique()
                    ->values()
                    ->all()
                : [];

            return $query->where(function (Builder $roleQuery) use ($user, $majorIds, $companyIds) {
                $roleQuery->where(function (Builder $targeted) use ($majorIds, $companyIds) {
                    $targeted->whereIn('target_role', ['all', 'guru-pembimbing'])
                        ->tap(fn (Builder $q) => $this->applyNullableColumnFilter($q, 'target_major_id', $majorIds))
                        ->tap(fn (Builder $q) => $this->applyNullableColumnFilter($q, 'target_company_id', $companyIds));
                })->orWhere('author_id', $user->id);
            });
        }

        if ($role === 'pembimbing-dudi') {
            $majorIds = $user->supervisor ? $user->supervisor->accessibleMajorIds() : [];
            $companyId = $user->supervisor?->company_id;

            return $query->whereIn('target_role', ['all', 'pembimbing-dudi'])
                ->tap(fn (Builder $q) => $this->applyNullableColumnFilter($q, 'target_major_id', $majorIds))
                ->tap(fn (Builder $q) => $this->applyNullableColumnFilter($q, 'target_company_id', $companyId ? [$companyId] : []));
        }

        if ($role === 'kepala-sekolah') {
            return $query->whereIn('target_role', ['all', 'kepala-sekolah'])
                ->whereNull('target_company_id');
        }

        return $query->where('target_role', 'all')
            ->whereNull('target_company_id');
    }

    /**
     * Cocokkan kolom target nullable (null berarti terbuka untuk semua).
     */
    protected function applyNullableColumnFilter(Builder $query, string $column, array $allowedIds): void
    {
        $query->where(function (Builder $sub) use ($column, $allowedIds) {
            $sub->whereNull($column);
            if (!empty($allowedIds)) {
                $sub->orWhereIn($column, $allowedIds);
            }
        });
    }

    /**
     * Daftar seluruh path gambar pengumuman yang dinormalisasi (kompatibel penuh dengan data lama image_path tunggal).
     *
     * @return array<int, string>
     */
    public function getAllImagePathsAttribute(): array
    {
        $paths = is_array($this->image_paths) ? $this->image_paths : [];
        if (empty($paths) && !empty($this->image_path)) {
            $paths = [$this->image_path];
        }

        return array_values(array_unique(array_filter(array_map(
            fn ($p) => is_string($p) ? trim($p) : '',
            $paths
        ))));
    }

    /**
     * Daftar URL publik seluruh gambar pengumuman.
     *
     * @return array<int, string>
     */
    public function getImageUrlsAttribute(): array
    {
        return array_map(
            fn (string $path) => asset('storage/' . $path),
            $this->all_image_paths
        );
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image_urls[0] ?? null;
    }

    public function getCategoryLabelAttribute(): string
    {
        return match ($this->category) {
            'penting' => 'Penting & Mendesak',
            'kegiatan' => 'Kegiatan PKL',
            'akademik' => 'Akademik & Kurikulum',
            'libur' => 'Hari Libur & Jadwal',
            'dudi' => 'Mitra Industri / DU-DI',
            default => 'Informasi Umum',
        };
    }

    public function getCategoryBadgeVariantAttribute(): string
    {
        return match ($this->category) {
            'penting' => 'danger',
            'kegiatan' => 'indigo',
            'akademik' => 'teal',
            'libur' => 'purple',
            'dudi' => 'warning',
            default => 'info',
        };
    }

    public function getTargetRoleLabelAttribute(): string
    {
        return match ($this->target_role) {
            'all' => 'Semua Civitas (Seluruh User)',
            'siswa' => 'Khusus Siswa PKL',
            'guru-pembimbing' => 'Guru Pembimbing',
            'pembimbing-dudi' => 'Mentor DU/DI',
            'kepala-sekolah' => 'Kepala Sekolah',
            default => ucfirst(str_replace('-', ' ', $this->target_role)),
        };
    }

    public function getTargetScopeDescriptionAttribute(): string
    {
        $parts = [
            $this->target_role_label,
            $this->major ? "Jurusan {$this->major->name}" : 'Semua Jurusan',
        ];

        if ($this->company) {
            $parts[] = "DU/DI {$this->company->name}";
        }

        return implode(' • ', $parts);
    }
}
