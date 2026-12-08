<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\AnnouncementRead;
use App\Models\User;
use App\Notifications\AnnouncementPublishedNotification;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AnnouncementService
{
    public const MAX_IMAGES = 5;

    /**
     * Get scoped announcements for the authenticated user with optional filtering.
     */
    public function getAnnouncementsForUser(User $user, array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        $query = Announcement::query()
            ->with(['author.profile', 'major', 'company'])
            ->forUser($user);

        // Siswa & DUDI only see active announcements
        if (! in_array($user->role, ['super-admin', 'admin-sekolah'])) {
            $query->active();
        }

        // Filter by category
        if (! empty($filters['category']) && $filters['category'] !== 'all') {
            $query->where('category', $filters['category']);
        }

        // Filter by major (useful for admin/teacher filters)
        if (! empty($filters['major_id']) && $filters['major_id'] !== 'all') {
            $query->where(function (Builder $q) use ($filters) {
                $q->where('target_major_id', $filters['major_id'])
                    ->orWhereNull('target_major_id');
            });
        }

        // Search in title and content
        if (! empty($filters['search'])) {
            $search = trim($filters['search']);
            $query->where(function (Builder $q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('content', 'like', "%{$search}%");
            });
        }

        return $query->pinnedFirst()->paginate($perPage)->withQueryString();
    }

    /**
     * Get latest announcements for widget/card view. Pass null to return all active scoped announcements.
     */
    public function getLatestForUser(User $user, ?int $limit = 5): Collection
    {
        $query = Announcement::query()
            ->with(['author.profile', 'major', 'company'])
            ->active()
            ->forUser($user)
            ->pinnedFirst();

        if ($limit !== null) {
            $query->limit($limit);
        }

        return $query->get();
    }

    /**
     * Get unread announcements for automatic popup queue on home.
     */
    public function getUnreadForUser(User $user): Collection
    {
        return Announcement::query()
            ->with(['author.profile', 'major', 'company'])
            ->unreadForUser($user)
            ->pinnedFirst()
            ->get();
    }

    /**
     * Format unread announcements into popup modal payloads shared across portals.
     */
    public function getUnreadPopupPayloadsForUser(User $user): Collection
    {
        return $this->getUnreadForUser($user)
            ->map(function (Announcement $ann) {
                $timestamp = $ann->published_at ?? $ann->created_at;

                return [
                    'id' => $ann->id,
                    'title' => $ann->title,
                    'content' => $ann->content,
                    'category' => $ann->category,
                    'category_label' => $ann->category_label,
                    'category_badge' => $ann->category_badge_variant,
                    'target_scope' => $ann->target_scope_description,
                    'major_name' => $ann->major?->name,
                    'company_name' => $ann->company?->name,
                    'image_url' => $ann->image_url,
                    'image_urls' => $ann->image_urls,
                    'author_name' => $ann->author?->name ?? 'Pihak Sekolah',
                    'author_role' => $ann->author?->role ?? '-',
                    'published_at' => $timestamp->isoFormat('dddd, D MMMM Y • HH:mm'),
                    'is_pinned' => (bool) $ann->is_pinned,
                ];
            })
            ->values();
    }

    /**
     * Mark an announcement as read by a user.
     */
    public function markAsRead(Announcement $announcement, User $user): AnnouncementRead
    {
        return AnnouncementRead::firstOrCreate(
            [
                'announcement_id' => $announcement->id,
                'user_id' => $user->id,
            ],
            [
                'read_at' => now(),
            ]
        );
    }

    /**
     * Create a new announcement with optional single or multiple images (max 5).
     *
     * @param  UploadedFile|array<int, UploadedFile>|null  $imageFiles
     */
    public function createAnnouncement(User $author, array $data, UploadedFile|array|null $imageFiles = null): Announcement
    {
        $schoolId = $author->school_id;
        [$storedPaths, $storedBytes] = $this->storeUploadedImages($schoolId, $imageFiles, self::MAX_IMAGES);

        $targets = $this->resolveNormalizedTargets($data);

        try {
            $announcement = Announcement::create([
                'school_id' => $schoolId,
                'author_id' => $author->id,
                'title' => $data['title'],
                'content' => $data['content'],
                'category' => $data['category'] ?? 'umum',
                'image_path' => $storedPaths[0] ?? null,
                'image_paths' => ! empty($storedPaths) ? $storedPaths : null,
                'target_role' => $targets['target_role'],
                'target_major_id' => $targets['target_major_id'],
                'target_company_id' => $targets['target_company_id'],
                'is_pinned' => ! empty($data['is_pinned']),
                'is_active' => isset($data['is_active']) ? (bool) $data['is_active'] : true,
                'published_at' => Carbon::now(),
            ]);
        } catch (\Throwable $e) {
            foreach ($storedPaths as $p) {
                Storage::disk('public')->delete($p);
            }
            throw $e;
        }

        if ($storedBytes > 0 && $author->school_id) {
            $author->loadMissing('school');
            if ($author->school) {
                app(StorageQuotaService::class)->recordUpload($author->school, $storedBytes);
            }
        }

        $this->markAsRead($announcement, $author);
        $this->notifyTargetedUsers($announcement);

        return $announcement;
    }

    /**
     * Kirim notifikasi in-app & Web Push ke seluruh pengguna target sesuai peran, jurusan, dan perusahaan ketika pengumuman aktif diterbitkan.
     */
    protected function notifyTargetedUsers(Announcement $announcement): void
    {
        if (! $announcement->is_active) {
            return;
        }

        $targetRoles = $announcement->target_role === 'all'
            ? ['siswa', 'guru-pembimbing', 'pembimbing-dudi', 'kepala-sekolah']
            : [$announcement->target_role];

        $majorId = $announcement->target_major_id;
        $companyId = $announcement->target_company_id;

        foreach ($targetRoles as $role) {
            if ($companyId && $role === 'kepala-sekolah') {
                continue;
            }

            $query = User::query()
                ->where('school_id', $announcement->school_id)
                ->where('role', $role)
                ->where('is_active', true)
                ->withExists('pushSubscriptions');

            if ($announcement->author_id) {
                $query->where('id', '!=', $announcement->author_id);
            }

            $this->applyMajorScopeToUserQuery($query, $role, $majorId);
            $this->applyCompanyScopeToUserQuery($query, $role, $companyId);

            if ($companyId && $role === 'siswa') {
                $query->with(['student.studentPkls.company', 'student.studentPkls.pklPeriod']);
            }

            $query->chunkById(200, function (Collection $users) use ($announcement, $role, $companyId): void {
                $recipients = ($companyId && $role === 'siswa')
                    ? $users->filter(fn (User $u) => (int) ($u->student?->resolveActivePkl()?->company_id) === (int) $companyId)
                    : $users;

                if ($recipients->isNotEmpty()) {
                    Notification::send($recipients, new AnnouncementPublishedNotification($announcement));
                }
            });
        }
    }

    /**
     * Terapkan filter perusahaan pada query penerima notifikasi sesuai struktur relasi peran masing-masing.
     */
    protected function applyCompanyScopeToUserQuery(Builder $query, string $role, ?int $companyId): void
    {
        if (! $companyId) {
            return;
        }

        if ($role === 'siswa') {
            $query->whereHas('student.studentPkls', function (Builder $pq) use ($companyId): void {
                $pq->where('company_id', $companyId)
                    ->whereIn('status', ['assigned', 'active']);
            });

            return;
        }

        if ($role === 'guru-pembimbing') {
            $query->whereHas('teacher.studentPkls', function (Builder $pq) use ($companyId): void {
                $pq->where('company_id', $companyId)
                    ->whereNotIn('status', ['withdrawn', 'canceled']);
            });

            return;
        }

        if ($role === 'pembimbing-dudi') {
            $query->whereHas('supervisor', fn (Builder $sq) => $sq->where('company_id', $companyId));
        }
    }

    /**
     * Normalisasi target peran, jurusan, dan perusahaan agar tidak menyisakan target perusahaan tanpa jurusan.
     *
     * @return array{target_role: string, target_major_id: ?int, target_company_id: ?int}
     */
    protected function resolveNormalizedTargets(array $data, ?Announcement $existing = null): array
    {
        $targetRole = $data['target_role'] ?? $existing?->target_role ?? 'all';
        $hasMajorKey = array_key_exists('target_major_id', $data);
        $rawMajor = $hasMajorKey ? $data['target_major_id'] : $existing?->target_major_id;
        $targetMajorId = ($targetRole !== 'kepala-sekolah' && ! empty($rawMajor)) ? (int) $rawMajor : null;

        $hasCompanyKey = array_key_exists('target_company_id', $data);
        $rawCompany = $hasCompanyKey ? $data['target_company_id'] : $existing?->target_company_id;
        $targetCompanyId = ($targetMajorId !== null && ! empty($rawCompany)) ? (int) $rawCompany : null;

        return [
            'target_role' => $targetRole,
            'target_major_id' => $targetMajorId,
            'target_company_id' => $targetCompanyId,
        ];
    }

    /**
     * Terapkan filter jurusan pada query penerima notifikasi sesuai struktur relasi peran masing-masing.
     */
    protected function applyMajorScopeToUserQuery(Builder $query, string $role, ?int $majorId): void
    {
        if (! $majorId) {
            return;
        }

        if ($role === 'siswa') {
            $query->whereHas('student.class', fn (Builder $q) => $q->where('major_id', $majorId));

            return;
        }

        if ($role === 'guru-pembimbing') {
            $query->whereHas('teacher', function (Builder $tq) use ($majorId): void {
                $tq->whereHas('majors', fn (Builder $q) => $q->where('majors.id', $majorId))
                    ->orWhereHas('headedMajors', fn (Builder $q) => $q->where('id', $majorId))
                    ->orWhereHas('homeroomClasses', fn (Builder $q) => $q->where('major_id', $majorId))
                    ->orWhereHas('studentPkls.student.class', fn (Builder $q) => $q->where('major_id', $majorId));
            });

            return;
        }

        if ($role === 'pembimbing-dudi') {
            $query->whereHas('supervisor.company', function (Builder $cq) use ($majorId): void {
                $cq->whereHas('majors', fn (Builder $q) => $q->where('majors.id', $majorId))
                    ->orWhereHas('studentPkls.student.class', fn (Builder $q) => $q->where('major_id', $majorId));
            });
        }
    }

    /**
     * Update an existing announcement, supporting selective photo removal and multi-photo additions.
     *
     * @param  UploadedFile|array<int, UploadedFile>|null  $imageFiles
     * @param  array<int, string>  $removedImagePaths
     */
    public function updateAnnouncement(
        Announcement $announcement,
        array $data,
        UploadedFile|array|null $imageFiles = null,
        bool $removeImage = false,
        array $removedImagePaths = []
    ): Announcement {
        $wasActive = (bool) $announcement->is_active;
        $currentPaths = $announcement->all_image_paths;

        if ($removeImage && ! empty($currentPaths)) {
            foreach ($currentPaths as $oldPath) {
                Storage::disk('public')->delete($oldPath);
            }
            $currentPaths = [];
        } elseif (! empty($removedImagePaths)) {
            // Hanya hapus path yang benar-benar milik pengumuman ini (cegah path traversal / penghapusan lintas tenant)
            $removeSet = array_flip(array_map('strval', $removedImagePaths));
            $kept = [];
            foreach ($currentPaths as $existingPath) {
                if (isset($removeSet[$existingPath])) {
                    Storage::disk('public')->delete($existingPath);
                } else {
                    $kept[] = $existingPath;
                }
            }
            $currentPaths = $kept;
        }

        $remainingSlots = max(0, self::MAX_IMAGES - count($currentPaths));
        [$newPaths, $storedBytes] = $this->storeUploadedImages($announcement->school_id, $imageFiles, $remainingSlots);
        $finalPaths = array_values(array_merge($currentPaths, $newPaths));

        $targets = $this->resolveNormalizedTargets($data, $announcement);

        $announcement->update([
            'title' => $data['title'] ?? $announcement->title,
            'content' => $data['content'] ?? $announcement->content,
            'category' => $data['category'] ?? $announcement->category,
            'image_path' => $finalPaths[0] ?? null,
            'image_paths' => ! empty($finalPaths) ? $finalPaths : null,
            'target_role' => $targets['target_role'],
            'target_major_id' => $targets['target_major_id'],
            'target_company_id' => $targets['target_company_id'],
            'is_pinned' => isset($data['is_pinned']) ? (bool) $data['is_pinned'] : $announcement->is_pinned,
            'is_active' => isset($data['is_active']) ? (bool) $data['is_active'] : $announcement->is_active,
        ]);

        if ($storedBytes > 0 && $announcement->school_id) {
            $announcement->loadMissing('school');
            if ($announcement->school) {
                app(StorageQuotaService::class)->recordUpload($announcement->school, $storedBytes);
            }
        }

        if (! $wasActive && $announcement->is_active) {
            $this->notifyTargetedUsers($announcement);
        }

        return $announcement;
    }

    /**
     * Delete an announcement and all of its media files.
     */
    public function deleteAnnouncement(Announcement $announcement): bool
    {
        foreach ($announcement->all_image_paths as $path) {
            Storage::disk('public')->delete($path);
        }

        return (bool) $announcement->delete();
    }

    /**
     * Simpan satu atau beberapa gambar pengumuman dengan kompresi ringan pada disk public.
     *
     * @param  UploadedFile|array<int, UploadedFile>|null  $imageFiles
     * @return array{0: array<int, string>, 1: int}
     */
    protected function storeUploadedImages(?int $schoolId, UploadedFile|array|null $imageFiles, int $maxCount): array
    {
        if ($maxCount <= 0 || $imageFiles === null) {
            return [[], 0];
        }

        $files = $imageFiles instanceof UploadedFile ? [$imageFiles] : array_values(array_filter(
            $imageFiles,
            fn ($f) => $f instanceof UploadedFile && $f->isValid()
        ));

        if (empty($files)) {
            return [[], 0];
        }

        $files = array_slice($files, 0, $maxCount);
        $year = Carbon::now()->format('Y');
        $dir = "schools/{$schoolId}/announcements/{$year}";
        $storedPaths = [];
        $totalBytes = 0;

        foreach ($files as $imageFile) {
            $stored = null;
            try {
                $compressed = app(ImageCompressionService::class)->compressUploadedFile($imageFile, 1600, 82);
                if (! empty($compressed['data'])) {
                    $ext = strtolower($compressed['extension'] ?: 'jpg');
                    $path = "{$dir}/".Str::random(32).'.'.$ext;
                    Storage::disk('public')->put($path, $compressed['data']);
                    $stored = $path;
                    $totalBytes += (int) ($compressed['size'] ?? strlen($compressed['data']));
                }
            } catch (\Throwable $e) {
                Log::warning('[ANNOUNCEMENT] Fallback simpan gambar tanpa kompresi: '.$e->getMessage());
            }

            if ($stored === null) {
                $extension = $imageFile->getClientOriginalExtension() ?: 'jpg';
                $fileName = Str::random(32).'.'.strtolower($extension);
                $stored = $imageFile->storeAs($dir, $fileName, 'public');
                $totalBytes += (int) ($imageFile->getSize() ?: 0);
            }

            if ($stored) {
                $storedPaths[] = $stored;
            }
        }

        return [$storedPaths, $totalBytes];
    }

    /**
     * Toggle pinned status.
     */
    public function togglePin(Announcement $announcement): bool
    {
        $announcement->is_pinned = ! $announcement->is_pinned;
        $announcement->save();

        return $announcement->is_pinned;
    }
}
