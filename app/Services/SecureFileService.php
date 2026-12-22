<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\IncidentReport;
use App\Models\JournalPhoto;
use App\Models\StaffMessage;
use App\Models\StudentFaceSample;
use App\Models\StudentMessage;
use App\Models\StudentPkl;
use App\Models\SupervisionVisit;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Penyimpanan & penyajian berkas pribadi siswa (selfie presensi, foto jurnal,
 * lampiran izin/sakit, lampiran laporan kendala).
 *
 * Berkas disimpan di disk privat (tidak dapat diakses lewat /storage) dan hanya
 * disajikan melalui route yang memeriksa hak akses per siswa PKL.
 */
class SecureFileService
{
    /** Disk privat untuk berkas sensitif (root: storage/app/private). */
    public const DISK = 'local';

    /** Disk lama tempat berkas sebelum migrasi; hanya dipakai sebagai fallback baca. */
    public const LEGACY_DISK = 'public';

    /** Tipe berkas yang dapat disajikan => [model, kolom path]. */
    public const TYPES = [
        'presensi' => [Attendance::class, 'checkin_photo_path'],
        'presensi-pulang' => [Attendance::class, 'checkout_photo_path'],
        'jurnal' => [JournalPhoto::class, 'photo_path'],
        'permohonan' => [AttendanceRequest::class, 'attachment_path'],
        'kendala' => [IncidentReport::class, 'attachment_path'],
        'pesan' => [StudentMessage::class, 'attachment_path'],
        'pesan-guru' => [StaffMessage::class, 'attachment_path'],
        'wajah-sampel' => [StudentFaceSample::class, 'photo_path'],
        'supervisi-siswa' => [SupervisionVisit::class, 'photo_with_students_path'],
        'supervisi-pembimbing' => [SupervisionVisit::class, 'photo_with_supervisor_path'],
    ];

    protected const INLINE_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/gif',
        'image/heic',
        'image/heif',
        'image/heic-sequence',
        'image/heif-sequence',
        'image/avif',
    ];

    public function putContents(string $path, string $contents): string
    {
        Storage::disk(self::DISK)->put($path, $contents);

        return $path;
    }

    public function storeUploadedFile(UploadedFile $file, string $directory): string
    {
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin');
        $path = trim($directory, '/').'/'.Str::random(32).'.'.$extension;
        Storage::disk(self::DISK)->putFileAs(dirname($path), $file, basename($path));

        return $path;
    }

    public function delete(?string $path): void
    {
        if (! $path) {
            return;
        }

        Storage::disk(self::DISK)->delete($path);
        Storage::disk(self::LEGACY_DISK)->delete($path);
    }

    public function exists(?string $path): bool
    {
        return $path && ($this->diskFor($path) !== null);
    }

    public function size(?string $path): int
    {
        $disk = $path ? $this->diskFor($path) : null;

        return $disk ? (int) Storage::disk($disk)->size($path) : 0;
    }

    /**
     * Disk tempat berkas berada (privat diutamakan, lalu disk lama), atau null.
     */
    public function diskFor(string $path): ?string
    {
        if (Storage::disk(self::DISK)->exists($path)) {
            return self::DISK;
        }

        if (Storage::disk(self::LEGACY_DISK)->exists($path)) {
            return self::LEGACY_DISK;
        }

        return null;
    }

    /**
     * Resolusi model + path berkas berdasarkan tipe & id. Global scope tenant tetap berlaku.
     *
     * @return array{0: Model, 1: string, 2: StudentPkl}|null
     */
    public function resolve(string $type, int|string $id): ?array
    {
        if (! isset(self::TYPES[$type])) {
            return null;
        }

        [$modelClass, $column] = self::TYPES[$type];
        $model = $modelClass::query()->find($id);
        if (! $model || empty($model->{$column})) {
            return null;
        }

        if ($type === 'pesan-guru' || in_array($type, ['supervisi-siswa', 'supervisi-pembimbing'], true)) {
            return [$model, $model->{$column}, null];
        }

        $spkl = $type === 'jurnal'
            ? $model->journal?->studentPkl
            : $model->studentPkl;

        if (! $spkl) {
            return null;
        }

        return [$model, $model->{$column}, $spkl];
    }

    /**
     * Apakah pengguna berhak melihat dokumentasi foto kunjungan supervisi.
     */
    public function canAccessSupervisionVisit(User $user, SupervisionVisit $visit): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        if (! $user->school_id || (int) $user->school_id !== (int) $visit->school_id) {
            return false;
        }

        return app(SupervisionService::class)->canViewVisit($user, $visit);
    }

    /**
     * Apakah pengguna berhak melihat lampiran pesan privat Admin Sekolah <-> Guru Pembimbing.
     */
    public function canAccessStaffMessage(User $user, StaffMessage $message): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        if (! $user->school_id || (int) $user->school_id !== (int) $message->school_id) {
            return false;
        }

        return match ($user->role) {
            'admin-sekolah' => true,
            'guru-pembimbing' => (function () use ($user, $message): bool {
                $user->loadMissing('teacher');

                return $user->teacher && (int) $user->teacher->id === (int) $message->teacher_id;
            })(),
            default => false,
        };
    }

    /**
     * Apakah pengguna berhak melihat berkas milik siswa PKL ini.
     */
    public function canAccess(User $user, StudentPkl $spkl, string $type): bool
    {
        if ($user->hasRole('super-admin')) {
            return true;
        }

        if (! $user->school_id || (int) $user->school_id !== (int) $spkl->school_id) {
            return false;
        }

        return match ($user->role) {
            'admin-sekolah' => true,
            // Kepala sekolah dapat melihat berkas operasional PKL, namun percakapan pesan siswa bersifat privat (siswa <-> guru pembimbing & admin sekolah)
            'kepala-sekolah' => $type !== 'pesan',
            'siswa' => $type !== 'wajah-sampel'
                && $user->student
                && (int) $user->student->id === (int) $spkl->student_id,
            'guru-pembimbing' => ($user->teacher && (int) $user->teacher->id === (int) $spkl->teacher_id)
                || ($type !== 'pesan' && $user->isKajur() && in_array((int) $spkl->student?->class?->major_id, array_map('intval', $user->headed_major_ids), true))
                || ($type !== 'pesan' && $user->isWaliKelas() && in_array((int) $spkl->student?->class_id, $user->homeroom_class_ids, true)),
            // Laporan kendala/SOS, pesan bimbingan, dan sampel kalibrasi wajah internal sekolah tidak terlihat oleh pihak DU/DI.
            'pembimbing-dudi' => ! in_array($type, ['kendala', 'pesan', 'wajah-sampel'], true)
                && $user->supervisor
                && (int) $user->supervisor->company_id === (int) $spkl->company_id,
            default => false,
        };
    }

    /**
     * Sajikan berkas dengan header aman. Gambar ditampilkan inline, selain itu diunduh.
     */
    public function respond(string $path): Response
    {
        $disk = $this->diskFor($path);
        abort_if($disk === null, 404, 'Berkas tidak ditemukan.');

        $absolute = Storage::disk($disk)->path($path);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($absolute) ?: 'application/octet-stream';

        $compressor = app(ImageCompressionService::class);
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $headerPreview = @file_get_contents($absolute, false, null, 0, 16) ?: '';

        if ($compressor->isHeic($headerPreview, $ext, $mime)) {
            $convertedPath = $this->resolveCachedHeicJpeg($absolute, $compressor);
            if ($convertedPath !== null) {
                $absolute = $convertedPath;
                $mime = 'image/jpeg';
            } else {
                $mime = 'image/heic';
            }
        }

        $headers = [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ];

        if (in_array($mime, self::INLINE_MIME_TYPES, true)) {
            return response()->file($absolute, $headers);
        }

        return response()->download($absolute, basename($path), $headers);
    }

    /**
     * Konversi berkas HEIC/HEIF ke JPEG dan simpan salinan sementara agar hemat CPU.
     */
    protected function resolveCachedHeicJpeg(string $absolutePath, ImageCompressionService $compressor): ?string
    {
        $mtime = @filemtime($absolutePath) ?: 0;
        $cacheDir = storage_path('framework/cache/heic_jpeg');
        $cachePath = $cacheDir.DIRECTORY_SEPARATOR.sha1($absolutePath.'|'.$mtime).'.jpg';

        if (is_file($cachePath) && filesize($cachePath) > 0) {
            return $cachePath;
        }

        $raw = @file_get_contents($absolutePath);
        if (! is_string($raw) || $raw === '') {
            return null;
        }

        $jpeg = $compressor->decodeHeicToJpeg($raw);
        if ($jpeg === null) {
            return null;
        }

        if (! is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }

        if (@file_put_contents($cachePath, $jpeg) !== false) {
            return $cachePath;
        }

        return null;
    }
}
