<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\Certificate;
use App\Models\Company;
use App\Models\IncidentReport;
use App\Models\JournalPhoto;
use App\Models\School;
use App\Models\StaffMessage;
use App\Models\Student;
use App\Models\StudentMessage;
use App\Models\SupervisionVisit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class StorageQuotaService
{
    /**
     * Calculate total bytes consumed by a single school tenant.
     * Uses chunking to prevent memory overload on large datasets.
     */
    public function calculateSchoolStorage(School $school): int
    {
        $totalBytes = 0;
        $disk = Storage::disk('public');

        // 1. School Logo & Stamp
        $totalBytes += $this->getFileSizeSafe($disk, $school->logo_path);
        $totalBytes += $this->getFileSizeSafe($disk, $school->stamp_path);

        // 2. Student attendance photos (checkin + checkout, chunked query)
        Attendance::where('school_id', $school->id)
            ->where(function ($q) {
                $q->whereNotNull('checkin_photo_path')
                    ->orWhereNotNull('checkout_photo_path');
            })
            ->select('id', 'checkin_photo_path', 'checkout_photo_path')
            ->chunk(250, function ($attendances) use (&$totalBytes) {
                foreach ($attendances as $att) {
                    $totalBytes += $this->sensitiveFileSize($att->checkin_photo_path);
                    $totalBytes += $this->sensitiveFileSize($att->checkout_photo_path);
                }
            });

        // 3. Attendance Request attachments (chunked query)
        AttendanceRequest::where('school_id', $school->id)
            ->whereNotNull('attachment_path')
            ->select('id', 'attachment_path')
            ->chunk(250, function ($requests) use (&$totalBytes) {
                foreach ($requests as $req) {
                    $totalBytes += $this->sensitiveFileSize($req->attachment_path);
                }
            });

        // 4. Journal photos (chunked query)
        JournalPhoto::whereHas('journal', function ($q) use ($school) {
            $q->where('school_id', $school->id);
        })
            ->select('id', 'photo_path')
            ->chunk(250, function ($photos) use (&$totalBytes) {
                foreach ($photos as $photo) {
                    $totalBytes += $this->sensitiveFileSize($photo->photo_path);
                }
            });

        // 4b. Student & Staff message attachments (chunked query)
        StudentMessage::where('school_id', $school->id)
            ->whereNotNull('attachment_path')
            ->select('id', 'attachment_path')
            ->chunk(250, function ($messages) use (&$totalBytes) {
                foreach ($messages as $msg) {
                    $totalBytes += $this->sensitiveFileSize($msg->attachment_path);
                }
            });

        if (Schema::hasTable('staff_messages')) {
            StaffMessage::where('school_id', $school->id)
                ->whereNotNull('attachment_path')
                ->select('id', 'attachment_path')
                ->chunk(250, function ($messages) use (&$totalBytes) {
                    foreach ($messages as $msg) {
                        $totalBytes += $this->sensitiveFileSize($msg->attachment_path);
                    }
                });
        }

        // 4c. Announcement images (single & multi-photo)
        Announcement::where('school_id', $school->id)
            ->where(function ($q) {
                $q->whereNotNull('image_path')->orWhereNotNull('image_paths');
            })
            ->select('id', 'image_path', 'image_paths')
            ->chunk(250, function ($announcements) use ($disk, &$totalBytes) {
                foreach ($announcements as $ann) {
                    foreach ($ann->all_image_paths as $imgPath) {
                        $totalBytes += $this->getFileSizeSafe($disk, $imgPath);
                    }
                }
            });

        // 4d. Partner company logos (public disk)
        Company::withoutGlobalScopes()
            ->where('school_id', $school->id)
            ->whereNotNull('logo_path')
            ->select('id', 'logo_path')
            ->chunk(250, function ($companies) use ($disk, &$totalBytes) {
                foreach ($companies as $company) {
                    $totalBytes += $this->getFileSizeSafe($disk, $company->logo_path);
                }
            });

        // 4e. Incident report attachments (private disk)
        IncidentReport::where('school_id', $school->id)
            ->whereNotNull('attachment_path')
            ->select('id', 'attachment_path')
            ->chunk(250, function ($reports) use (&$totalBytes) {
                foreach ($reports as $report) {
                    $totalBytes += $this->sensitiveFileSize($report->attachment_path);
                }
            });

        // 4f. Supervision visit photos (private disk)
        SupervisionVisit::where('school_id', $school->id)
            ->where(function ($q) {
                $q->whereNotNull('photo_with_students_path')
                    ->orWhereNotNull('photo_with_supervisor_path');
            })
            ->select('id', 'photo_with_students_path', 'photo_with_supervisor_path')
            ->chunk(250, function ($visits) use (&$totalBytes) {
                foreach ($visits as $visit) {
                    $totalBytes += $this->sensitiveFileSize($visit->photo_with_students_path);
                    $totalBytes += $this->sensitiveFileSize($visit->photo_with_supervisor_path);
                }
            });

        // 4g. Compiled student certificates (private disk)
        $localDisk = Storage::disk(SecureFileService::DISK);
        Certificate::where('school_id', $school->id)
            ->whereNotNull('pdf_path')
            ->select('id', 'pdf_path')
            ->chunk(250, function ($certificates) use ($localDisk, &$totalBytes) {
                foreach ($certificates as $certificate) {
                    $totalBytes += $this->getFileSizeSafe($localDisk, $certificate->pdf_path);
                }
            });

        // 5. Update school storage_used_bytes cache & database safely
        try {
            DB::table('schools')->where('id', $school->id)->update(['storage_used_bytes' => $totalBytes]);
            $school->storage_used_bytes = $totalBytes;
        } catch (\Throwable $e) {
            Log::warning("[STORAGE QUOTA] Could not persist storage_used_bytes column for school {$school->id}: ".$e->getMessage());
        }

        Cache::put("school_storage_bytes_{$school->id}", $totalBytes, now()->addHours(6));

        return $totalBytes;
    }

    /**
     * Increment school storage usage in real-time when new media is uploaded.
     * Uses direct query and cached byte tracking to eliminate information_schema reflection.
     */
    public function recordUpload(School $school, int $fileSizeBytes): void
    {
        if ($fileSizeBytes <= 0) {
            return;
        }

        try {
            DB::table('schools')
                ->where('id', $school->id)
                ->increment('storage_used_bytes', $fileSizeBytes);

            // Fetch atomic post-increment DB value to eliminate cache drift under concurrent uploads
            $freshBytes = (int) DB::table('schools')->where('id', $school->id)->value('storage_used_bytes');
            $school->storage_used_bytes = $freshBytes;
            Cache::put("school_storage_bytes_{$school->id}", $freshBytes, now()->addHours(6));
        } catch (\Throwable $e) {
            Log::warning("[STORAGE QUOTA] Could not increment storage_used_bytes for school {$school->id}: ".$e->getMessage());
        }
    }

    /**
     * Decrement school storage usage in real-time when media is deleted.
     */
    public function recordDeletion(School $school, int $fileSizeBytes): void
    {
        if ($fileSizeBytes <= 0) {
            return;
        }

        try {
            // Atomic decrement at database layer
            DB::table('schools')
                ->where('id', $school->id)
                ->decrement('storage_used_bytes', $fileSizeBytes);

            // Safeguard: ensure storage does not underflow below zero
            DB::table('schools')
                ->where('id', $school->id)
                ->where('storage_used_bytes', '<', 0)
                ->update(['storage_used_bytes' => 0]);

            $freshBytes = (int) DB::table('schools')->where('id', $school->id)->value('storage_used_bytes');
            $school->storage_used_bytes = $freshBytes;
            Cache::put("school_storage_bytes_{$school->id}", $freshBytes, now()->addHours(6));
        } catch (\Throwable $e) {
            Log::warning("[STORAGE QUOTA] Could not decrement storage_used_bytes for school {$school->id}: ".$e->getMessage());
        }
    }

    /**
     * Safely get file size from disk without crashing on missing or unreadable files.
     */
    /**
     * Ukuran berkas pribadi siswa (disk privat, fallback disk lama sebelum migrasi).
     */
    protected function sensitiveFileSize(?string $path): int
    {
        try {
            return app(SecureFileService::class)->size($path);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    protected function getFileSizeSafe($disk, ?string $path): int
    {
        if (empty($path)) {
            return 0;
        }

        try {
            if ($disk->exists($path)) {
                return (int) $disk->size($path);
            }
        } catch (\Throwable $e) {
            // Silently skip if file is missing, corrupted, or has permission restriction
        }

        return 0;
    }

    /**
     * Recalculate storage for all active schools.
     */
    public function recalculateAllSchools(): array
    {
        $schools = School::all();
        $totalPlatformBytes = 0;

        foreach ($schools as $school) {
            $totalPlatformBytes += $this->calculateSchoolStorage($school);
        }

        return [
            'total_schools' => $schools->count(),
            'total_platform_bytes' => $totalPlatformBytes,
            'total_platform_mb' => round($totalPlatformBytes / (1024 * 1024), 2),
        ];
    }

    /**
     * Check if a school can upload media of given size.
     */
    public function canUpload(School $school, int $newFileSizeBytes = 0): bool
    {
        $currentBytes = (int) ($school->storage_used_bytes ?? Cache::get("school_storage_bytes_{$school->id}") ?? DB::table('schools')->where('id', $school->id)->value('storage_used_bytes') ?: 0);
        $maxBytes = $school->storage_quota_mb * 1024 * 1024;

        return ($currentBytes + $newFileSizeBytes) <= $maxBytes;
    }

    /**
     * Get platform-wide storage statistics.
     */
    public function getPlatformStorageStats(): array
    {
        $totalBytes = (int) School::sum('storage_used_bytes');
        $totalMb = round($totalBytes / (1024 * 1024), 2);
        $totalGb = round($totalMb / 1024, 2);

        $topSchools = School::orderByDesc('storage_used_bytes')
            ->take(5)
            ->get();

        return [
            'total_bytes' => $totalBytes,
            'total_mb' => $totalMb,
            'total_gb' => $totalGb,
            'top_schools' => $topSchools,
        ];
    }
}
