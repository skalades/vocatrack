<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\AnnouncementRead;
use App\Models\Company;
use App\Models\Major;
use App\Services\AnnouncementService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AnnouncementController extends Controller
{
    public function __construct(
        protected AnnouncementService $announcementService
    ) {}

    /**
     * Admin Sekolah: List all announcements.
     */
    public function adminIndex(Request $request)
    {
        $schoolId = Auth::user()->school_id;
        $majors = Major::where('school_id', $schoolId)->orderBy('name')->get();
        $companies = Company::where('school_id', $schoolId)->with('majors')->orderBy('name')->get();

        $filters = [
            'category' => $request->get('category', 'all'),
            'major_id' => $request->get('major_id', 'all'),
            'search' => $request->get('search'),
        ];

        $announcements = $this->announcementService->getAnnouncementsForUser(Auth::user(), $filters, 10);

        // Stats for admin dashboard cards
        $baseQuery = Announcement::where('school_id', $schoolId);
        $stats = [
            'total' => (clone $baseQuery)->count(),
            'active' => (clone $baseQuery)->where('is_active', true)->count(),
            'pinned' => (clone $baseQuery)->where('is_pinned', true)->count(),
            'important' => (clone $baseQuery)->where('category', 'penting')->count(),
        ];

        return view('adminsekolah.announcements', compact('announcements', 'majors', 'companies', 'stats', 'filters'));
    }

    /**
     * Admin Sekolah: Store new announcement.
     */
    public function adminStore(Request $request)
    {
        $schoolId = Auth::user()->school_id;

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', 'in:umum,penting,kegiatan,akademik,libur,dudi'],
            'target_role' => ['required', 'in:all,siswa,guru-pembimbing,pembimbing-dudi,kepala-sekolah'],
            'target_major_id' => ['nullable', 'exists:majors,id'],
            'target_company_id' => ['nullable', 'exists:companies,id'],
            'content' => ['required', 'string'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'images' => ['nullable', 'array', 'max:'.AnnouncementService::MAX_IMAGES],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'is_pinned' => ['nullable', 'boolean'],
        ], [
            'title.required' => 'Judul pengumuman wajib diisi.',
            'content.required' => 'Isi teks pengumuman wajib ditulis.',
            'image.max' => 'Ukuran gambar maksimal 2MB.',
            'image.mimes' => 'Format gambar harus berupa JPG, PNG, atau WEBP.',
            'images.max' => 'Maksimal '.AnnouncementService::MAX_IMAGES.' gambar per pengumuman.',
            'images.*.max' => 'Ukuran setiap gambar maksimal 2MB.',
            'images.*.mimes' => 'Format setiap gambar harus berupa JPG, PNG, atau WEBP.',
        ]);

        $this->validateTargetScope($request, $schoolId);
        $uploadedImages = $this->extractUploadedImages($request);

        $this->announcementService->createAnnouncement(
            Auth::user(),
            $validated,
            $uploadedImages
        );

        return redirect()->route('adminsekolah.announcements')
            ->with('success', 'Pengumuman baru berhasil diterbitkan dan disiarkan ke pengguna target!');
    }

    /**
     * Admin Sekolah: Update announcement.
     */
    public function adminUpdate(Request $request, Announcement $announcement)
    {
        $schoolId = Auth::user()->school_id;
        if ($announcement->school_id !== $schoolId) {
            abort(403, 'Aksi tidak diizinkan untuk sekolah lain.');
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', 'in:umum,penting,kegiatan,akademik,libur,dudi'],
            'target_role' => ['required', 'in:all,siswa,guru-pembimbing,pembimbing-dudi,kepala-sekolah'],
            'target_major_id' => ['nullable', 'exists:majors,id'],
            'target_company_id' => ['nullable', 'exists:companies,id'],
            'content' => ['required', 'string'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'images' => ['nullable', 'array', 'max:'.AnnouncementService::MAX_IMAGES],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'removed_images' => ['nullable', 'array'],
            'removed_images.*' => ['string'],
            'remove_image' => ['nullable', 'boolean'],
            'is_pinned' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'images.max' => 'Maksimal '.AnnouncementService::MAX_IMAGES.' gambar per pengumuman.',
            'images.*.max' => 'Ukuran setiap gambar maksimal 2MB.',
            'images.*.mimes' => 'Format setiap gambar harus berupa JPG, PNG, atau WEBP.',
        ]);

        $this->validateTargetScope($request, $schoolId);
        $uploadedImages = $this->extractUploadedImages($request);
        $removedImages = array_values(array_filter((array) $request->input('removed_images', []), 'is_string'));
        $this->validateTotalImageLimit($announcement, $uploadedImages, $request->boolean('remove_image'), $removedImages);

        $this->announcementService->updateAnnouncement(
            $announcement,
            $validated,
            $uploadedImages,
            $request->boolean('remove_image'),
            $removedImages
        );

        return redirect()->route('adminsekolah.announcements')
            ->with('success', 'Pengumuman berhasil diperbarui.');
    }

    /**
     * Admin Sekolah: Delete announcement.
     */
    public function adminDestroy(Announcement $announcement)
    {
        $schoolId = Auth::user()->school_id;
        if ($announcement->school_id !== $schoolId) {
            abort(403);
        }

        $this->announcementService->deleteAnnouncement($announcement);

        return redirect()->route('adminsekolah.announcements')
            ->with('success', 'Pengumuman berhasil dihapus.');
    }

    /**
     * Admin Sekolah: Toggle pin status.
     */
    public function adminTogglePin(Announcement $announcement)
    {
        $schoolId = Auth::user()->school_id;
        if ($announcement->school_id !== $schoolId) {
            abort(403);
        }

        $pinned = $this->announcementService->togglePin($announcement);
        $msg = $pinned ? 'Pengumuman berhasil disematkan ke posisi teratas!' : 'Sematkan pengumuman dinonaktifkan.';

        return back()->with('success', $msg);
    }

    /**
     * Guru Pembimbing: List and manage announcements.
     */
    public function guruIndex(Request $request)
    {
        $schoolId = Auth::user()->school_id;
        $majors = Major::where('school_id', $schoolId)->orderBy('name')->get();
        $companies = Company::where('school_id', $schoolId)->with('majors')->orderBy('name')->get();

        $filters = [
            'category' => $request->get('category', 'all'),
            'major_id' => $request->get('major_id', 'all'),
            'search' => $request->get('search'),
        ];

        $announcements = $this->announcementService->getAnnouncementsForUser(Auth::user(), $filters, 10);

        // Check how many announcements authored by this guru
        $myAnnouncementsCount = Announcement::where('school_id', $schoolId)
            ->where('author_id', Auth::id())
            ->count();

        return view('teacher.announcements', compact('announcements', 'majors', 'companies', 'filters', 'myAnnouncementsCount'));
    }

    /**
     * Guru Pembimbing: Store announcement.
     */
    public function guruStore(Request $request)
    {
        $user = Auth::user();
        $schoolId = $user->school_id;
        $canBroadcastAll = (bool) $user->teacher?->is_wakasek || $user->isKajur();

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', 'in:umum,penting,kegiatan,akademik,libur,dudi'],
            'target_role' => ['required', $canBroadcastAll ? 'in:all,siswa,guru-pembimbing' : 'in:siswa,guru-pembimbing'],
            'target_major_id' => ['nullable', 'exists:majors,id'],
            'target_company_id' => ['nullable', 'exists:companies,id'],
            'content' => ['required', 'string'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'images' => ['nullable', 'array', 'max:'.AnnouncementService::MAX_IMAGES],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'is_pinned' => ['nullable', 'boolean'],
        ], [
            'images.max' => 'Maksimal '.AnnouncementService::MAX_IMAGES.' gambar per pengumuman.',
            'images.*.max' => 'Ukuran setiap gambar maksimal 2MB.',
            'images.*.mimes' => 'Format setiap gambar harus berupa JPG, PNG, atau WEBP.',
        ]);

        if (! $canBroadcastAll) {
            $validated['is_pinned'] = false;
        }

        $this->validateTargetScope($request, $schoolId);
        $uploadedImages = $this->extractUploadedImages($request);

        $this->announcementService->createAnnouncement(
            $user,
            $validated,
            $uploadedImages
        );

        return redirect()->route('guru.announcements')
            ->with('success', 'Pengumuman dari guru berhasil dipublikasikan!');
    }

    /**
     * Guru Pembimbing: Update announcement (only own announcements).
     */
    public function guruUpdate(Request $request, Announcement $announcement)
    {
        $user = Auth::user();
        if (! $user->can('update', $announcement)) {
            abort(403, 'Anda hanya dapat mengedit pengumuman yang Anda buat sendiri.');
        }

        $canBroadcastAll = (bool) $user->teacher?->is_wakasek || $user->isKajur();

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', 'in:umum,penting,kegiatan,akademik,libur,dudi'],
            'target_role' => ['required', $canBroadcastAll ? 'in:all,siswa,guru-pembimbing' : 'in:siswa,guru-pembimbing'],
            'target_major_id' => ['nullable', 'exists:majors,id'],
            'target_company_id' => ['nullable', 'exists:companies,id'],
            'content' => ['required', 'string'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'images' => ['nullable', 'array', 'max:'.AnnouncementService::MAX_IMAGES],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'removed_images' => ['nullable', 'array'],
            'removed_images.*' => ['string'],
            'remove_image' => ['nullable', 'boolean'],
            'is_pinned' => ['nullable', 'boolean'],
        ], [
            'images.max' => 'Maksimal '.AnnouncementService::MAX_IMAGES.' gambar per pengumuman.',
            'images.*.max' => 'Ukuran setiap gambar maksimal 2MB.',
            'images.*.mimes' => 'Format setiap gambar harus berupa JPG, PNG, atau WEBP.',
        ]);

        if (! $canBroadcastAll) {
            $validated['is_pinned'] = false;
        }

        $this->validateTargetScope($request, $user->school_id);
        $uploadedImages = $this->extractUploadedImages($request);
        $removedImages = array_values(array_filter((array) $request->input('removed_images', []), 'is_string'));
        $this->validateTotalImageLimit($announcement, $uploadedImages, $request->boolean('remove_image'), $removedImages);

        $this->announcementService->updateAnnouncement(
            $announcement,
            $validated,
            $uploadedImages,
            $request->boolean('remove_image'),
            $removedImages
        );

        return redirect()->route('guru.announcements')
            ->with('success', 'Pengumuman berhasil diperbarui.');
    }

    /**
     * Guru Pembimbing: Delete announcement (only own announcements).
     */
    public function guruDestroy(Announcement $announcement)
    {
        if (! Auth::user()->can('delete', $announcement)) {
            abort(403, 'Anda hanya dapat menghapus pengumuman yang Anda buat sendiri.');
        }

        $this->announcementService->deleteAnnouncement($announcement);

        return redirect()->route('guru.announcements')
            ->with('success', 'Pengumuman berhasil dihapus.');
    }

    /**
     * Pembimbing DU/DI: List announcements targeted to DU/DI.
     */
    public function dudiIndex(Request $request)
    {
        return $this->renderRoleFeed(
            $request,
            'PEMBIMBING INDUSTRI',
            'Pengumuman & Siaran Sekolah',
            'Informasi resmi, jadwal monitoring, dan arahan PKL dari pihak sekolah untuk mitra DU/DI.',
            'dudi.announcements'
        );
    }

    /**
     * Kepala Sekolah: List announcements targeted to Kepala Sekolah.
     */
    public function kepsekIndex(Request $request)
    {
        return $this->renderRoleFeed(
            $request,
            'KEPALA SEKOLAH',
            'Pengumuman & Siaran Sekolah',
            'Siaran informasi resmi dan pengumuman sekolah terkait pelaksanaan PKL.',
            'kepsek.announcements'
        );
    }

    /**
     * Render feed pengumuman read-only yang konsisten untuk peran non-penulis (DU/DI & Kepala Sekolah).
     */
    protected function renderRoleFeed(Request $request, string $badge, string $title, string $subtitle, string $routeName)
    {
        $user = Auth::user();
        $schoolId = $user->school_id;
        $majors = Major::where('school_id', $schoolId)->orderBy('name')->get();

        $filters = [
            'category' => $request->get('category', 'all'),
            'major_id' => $request->get('major_id', 'all'),
            'search' => $request->get('search'),
        ];

        $announcements = $this->announcementService->getAnnouncementsForUser($user, $filters, 9);

        return view('announcements.feed', compact(
            'announcements',
            'majors',
            'filters',
            'badge',
            'title',
            'subtitle',
            'routeName'
        ));
    }

    /**
     * Siswa: List all announcements targeted to this student.
     */
    public function studentIndex(Request $request)
    {
        $student = Auth::user()->student;
        if (! $student) {
            abort(403, 'Profil siswa tidak ditemukan.');
        }

        $spkl = $student->studentPkls()
            ->with(['company', 'pklPeriod'])
            ->whereIn('status', ['assigned', 'active'])
            ->latest()
            ->first();

        $filters = [
            'category' => $request->get('category', 'all'),
            'search' => $request->get('search'),
        ];

        $announcements = $this->announcementService->getAnnouncementsForUser(Auth::user(), $filters, 6);

        // Category counts for quick filter pills
        $user = Auth::user();
        $baseQuery = Announcement::query()->active()->forUser($user);
        $categoryCounts = [
            'all' => (clone $baseQuery)->count(),
            'penting' => (clone $baseQuery)->where('category', 'penting')->count(),
            'kegiatan' => (clone $baseQuery)->where('category', 'kegiatan')->count(),
            'akademik' => (clone $baseQuery)->where('category', 'akademik')->count(),
            'libur' => (clone $baseQuery)->where('category', 'libur')->count(),
            'umum' => (clone $baseQuery)->where('category', 'umum')->count(),
        ];

        $readAnnouncementIds = AnnouncementRead::where('user_id', $user->id)
            ->pluck('announcement_id')
            ->toArray();

        return view('student.announcements', compact('announcements', 'filters', 'categoryCounts', 'spkl', 'readAnnouncementIds'));
    }

    /**
     * Get announcement details (for modal or AJAX).
     */
    public function show(Announcement $announcement)
    {
        $user = Auth::user();
        if (! $user->can('view', $announcement)) {
            abort(404);
        }

        if ($user->role === 'siswa') {
            $this->announcementService->markAsRead($announcement, $user);
        }

        $announcement->load(['author.profile', 'major', 'company']);

        if (request()->wantsJson()) {
            return response()->json([
                'id' => $announcement->id,
                'title' => $announcement->title,
                'content' => $announcement->content,
                'category' => $announcement->category,
                'category_label' => $announcement->category_label,
                'category_badge' => $announcement->category_badge_variant,
                'target_role_label' => $announcement->target_role_label,
                'target_scope' => $announcement->target_scope_description,
                'major_name' => $announcement->major?->name ?? 'Semua Jurusan',
                'company_name' => $announcement->company?->name,
                'image_url' => $announcement->image_url,
                'image_urls' => $announcement->image_urls,
                'author_name' => $announcement->author?->name ?? 'Pihak Sekolah',
                'author_role' => $announcement->author?->role ?? '-',
                'published_at' => $announcement->published_at ? $announcement->published_at->isoFormat('dddd, D MMMM Y • HH:mm') : $announcement->created_at->isoFormat('dddd, D MMMM Y • HH:mm'),
                'is_pinned' => $announcement->is_pinned,
            ]);
        }

        return view('components.announcement-detail', compact('announcement'));
    }

    /**
     * Mark announcement as read for the authenticated student.
     */
    public function markAsRead(Announcement $announcement)
    {
        $user = Auth::user();
        if (! $user->can('view', $announcement)) {
            abort(403, 'Aksi tidak diizinkan.');
        }

        $this->announcementService->markAsRead($announcement, $user);

        return response()->json([
            'success' => true,
            'message' => 'Pengumuman telah ditandai sebagai dibaca.',
            'announcement_id' => $announcement->id,
        ]);
    }

    /**
     * Get the latest active announcement for the authenticated student (for real-time popup & polling).
     */
    public function latestForStudent(Request $request)
    {
        $user = Auth::user();
        $latest = Announcement::query()
            ->active()
            ->forUser($user)
            ->pinnedFirst()
            ->first();

        if (! $latest) {
            return response()->json(['has_announcement' => false]);
        }

        $latest->load(['author.profile', 'major', 'company']);

        return response()->json([
            'has_announcement' => true,
            'id' => $latest->id,
            'title' => $latest->title,
            'content' => $latest->content,
            'category' => $latest->category,
            'category_label' => $latest->category_label,
            'category_badge' => $latest->category_badge_variant,
            'target_role_label' => $latest->target_role_label,
            'target_scope' => $latest->target_scope_description,
            'major_name' => $latest->major?->name ?? 'Semua Jurusan',
            'company_name' => $latest->company?->name,
            'image_url' => $latest->image_url,
            'image_urls' => $latest->image_urls,
            'author_name' => $latest->author?->name ?? 'Pihak Sekolah',
            'author_role' => $latest->author?->role ?? '-',
            'published_at' => $latest->published_at ? $latest->published_at->isoFormat('dddd, D MMMM Y • HH:mm') : $latest->created_at->isoFormat('dddd, D MMMM Y • HH:mm'),
            'is_pinned' => $latest->is_pinned,
        ]);
    }

    /**
     * Gabungkan input single legacy (`image`) dan multi-upload (`images[]`) menjadi array UploadedFile tervalidasi.
     *
     * @return array<int, UploadedFile>
     */
    protected function extractUploadedImages(Request $request): array
    {
        $files = [];
        $multi = $request->file('images');
        if (is_array($multi)) {
            foreach ($multi as $file) {
                if ($file instanceof UploadedFile) {
                    $files[] = $file;
                }
            }
        }
        $single = $request->file('image');
        if ($single instanceof UploadedFile) {
            $files[] = $single;
        }

        if (count($files) > AnnouncementService::MAX_IMAGES) {
            throw ValidationException::withMessages([
                'images' => 'Maksimal '.AnnouncementService::MAX_IMAGES.' gambar per pengumuman.',
            ]);
        }

        return $files;
    }

    /**
     * Pastikan total gambar yang dipertahankan + gambar baru tidak melebihi batas maksimal.
     *
     * @param  array<int, UploadedFile>  $uploadedImages
     * @param  array<int, string>  $removedImages
     */
    protected function validateTotalImageLimit(
        Announcement $announcement,
        array $uploadedImages,
        bool $removeAll,
        array $removedImages
    ): void {
        if (empty($uploadedImages)) {
            return;
        }

        $keptCount = $removeAll
            ? 0
            : count(array_diff($announcement->all_image_paths, $removedImages));

        if (($keptCount + count($uploadedImages)) > AnnouncementService::MAX_IMAGES) {
            throw ValidationException::withMessages([
                'images' => 'Total gambar pengumuman maksimal '.AnnouncementService::MAX_IMAGES.' foto. Hapus beberapa gambar lama terlebih dahulu.',
            ]);
        }
    }

    /**
     * Validasi bahwa target jurusan & target perusahaan milik sekolah yang sama serta konsisten.
     */
    protected function validateTargetScope(Request $request, int $schoolId): void
    {
        if ($request->filled('target_major_id')) {
            Major::where('id', $request->target_major_id)
                ->where('school_id', $schoolId)
                ->firstOrFail();
        }

        if ($request->filled('target_company_id')) {
            if (! $request->filled('target_major_id')) {
                throw ValidationException::withMessages([
                    'target_company_id' => 'Pilih target jurusan terlebih dahulu sebelum memilih target perusahaan.',
                ]);
            }

            $company = Company::where('id', $request->target_company_id)
                ->where('school_id', $schoolId)
                ->with('majors')
                ->firstOrFail();

            if (! $company->matchesMajorOrCrossMajor($request->target_major_id)) {
                throw ValidationException::withMessages([
                    'target_company_id' => 'Perusahaan yang dipilih tidak sesuai dengan target jurusan tersebut.',
                ]);
            }
        }
    }
}
