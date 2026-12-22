<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\Journal;
use App\Models\JournalApproval;
use App\Models\JournalPhoto;
use App\Models\LearningObjective;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentPkl;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Layanan Export & Import data aktivitas PKL per siswa dalam paket arsip ZIP.
 * Mencakup presensi, foto selfie masuk/pulang, jurnal harian, foto jurnal,
 * riwayat approval jurnal, capaian pembelajaran (CP), serta pengajuan izin/sakit.
 */
class StudentActivityArchiveService
{
    public const FORMAT_VERSION = '1.0';

    public const CONFLICT_OVERWRITE_ALFA = 'overwrite_alfa';

    public const CONFLICT_OVERWRITE_ALL = 'overwrite_all';

    public const CONFLICT_SKIP_EXISTING = 'skip_existing';

    protected const ALLOWED_FILE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf'];

    protected const MAX_SINGLE_FILE_BYTES = 20 * 1024 * 1024; // 20 MB guard against zip bombs

    protected const MAX_TOTAL_EXTRACTED_BYTES = 128 * 1024 * 1024; // 128 MB total extraction budget per ZIP

    public function __construct(
        protected SecureFileService $secureFileService
    ) {}

    /**
     * Ekspor seluruh atau rentang tanggal data PKL milik satu siswa ke file ZIP sementara.
     *
     * @return array{path: string, filename: string, stats: array<string, int>}
     */
    public function exportStudentZip(int $schoolId, Student $student, ?string $startDate = null, ?string $endDate = null): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new \RuntimeException('Ekstensi PHP ZipArchive tidak tersedia pada server.');
        }

        $student->loadMissing(['user', 'class.major']);
        if (! $student->user || (int) $student->user->school_id !== $schoolId) {
            throw new \InvalidArgumentException('Siswa tidak ditemukan pada sekolah ini.');
        }

        $placementIds = StudentPkl::where('school_id', $schoolId)
            ->where('student_id', $student->id)
            ->pluck('id');

        if ($placementIds->isEmpty()) {
            throw new \InvalidArgumentException('Siswa belum memiliki penempatan PKL untuk diekspor.');
        }

        $attendances = Attendance::where('school_id', $schoolId)
            ->whereIn('student_pkl_id', $placementIds)
            ->when($startDate, fn ($q) => $q->whereDate('date', '>=', $startDate))
            ->when($endDate, fn ($q) => $q->whereDate('date', '<=', $endDate))
            ->orderBy('date')
            ->get();

        $journals = Journal::where('school_id', $schoolId)
            ->whereIn('student_pkl_id', $placementIds)
            ->when($startDate, fn ($q) => $q->whereDate('date', '>=', $startDate))
            ->when($endDate, fn ($q) => $q->whereDate('date', '<=', $endDate))
            ->with(['photos', 'approvals.approver:id,email', 'learningObjectives.major:id,code'])
            ->orderBy('date')
            ->get();

        $requests = AttendanceRequest::where('school_id', $schoolId)
            ->whereIn('student_pkl_id', $placementIds)
            ->when($startDate, fn ($q) => $q->whereDate('end_date', '>=', $startDate))
            ->when($endDate, fn ($q) => $q->whereDate('start_date', '<=', $endDate))
            ->with('reviewer:id,email')
            ->orderBy('start_date')
            ->get();

        $tmpZipPath = $this->createTempZipPath();
        $zip = new ZipArchive;
        if ($zip->open($tmpZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Gagal membuat arsip ZIP sementara.');
        }

        $filesPackaged = 0;
        $packagedPaths = [];

        try {
            $attendanceRows = [];
            foreach ($attendances as $att) {
                $checkinPath = $this->packStoredFile($zip, $att->checkin_photo_path, $packagedPaths, $filesPackaged);
                $checkoutPath = $this->packStoredFile($zip, $att->checkout_photo_path, $packagedPaths, $filesPackaged);

                $attendanceRows[] = [
                    'date' => $att->date?->toDateString(),
                    'status' => $att->status,
                    'checkin_time' => $att->checkin_time,
                    'checkin_photo_path' => $checkinPath,
                    'checkin_lat' => $att->checkin_lat,
                    'checkin_lng' => $att->checkin_lng,
                    'is_within_radius' => (bool) $att->is_within_radius,
                    'accuracy_meters' => $att->accuracy_meters,
                    'is_mock_detected' => (bool) $att->is_mock_detected,
                    'checkout_time' => $att->checkout_time,
                    'checkout_photo_path' => $checkoutPath,
                    'checkout_lat' => $att->checkout_lat,
                    'checkout_lng' => $att->checkout_lng,
                    'is_checkout_within_radius' => (bool) $att->is_checkout_within_radius,
                    'checkout_accuracy_meters' => $att->checkout_accuracy_meters,
                    'is_checkout_mock_detected' => (bool) $att->is_checkout_mock_detected,
                    'checkout_notes' => $att->checkout_notes,
                ];
            }

            $journalRows = [];
            foreach ($journals as $journal) {
                $photoRows = [];
                foreach ($journal->photos as $photo) {
                    $packedPhoto = $this->packStoredFile($zip, $photo->photo_path, $packagedPaths, $filesPackaged);
                    if ($packedPhoto) {
                        $photoRows[] = [
                            'photo_path' => $packedPhoto,
                            'caption' => $photo->caption,
                        ];
                    }
                }

                $approvalRows = $journal->approvals->map(fn (JournalApproval $approval) => [
                    'approver_email' => $approval->approver?->email,
                    'role_level' => $approval->role_level,
                    'status' => $approval->status,
                    'notes' => $approval->notes,
                    'created_at' => $approval->created_at?->toIso8601String(),
                ])->values()->all();

                $loRows = $journal->learningObjectives->map(fn (LearningObjective $lo) => [
                    'code' => $lo->code,
                    'title' => $lo->title,
                    'major_code' => $lo->major?->code,
                ])->values()->all();

                $journalRows[] = [
                    'date' => $journal->date?->toDateString(),
                    'activity_description' => $journal->activity_description,
                    'status' => $journal->status,
                    'photos' => $photoRows,
                    'approvals' => $approvalRows,
                    'learning_objectives' => $loRows,
                ];
            }

            $requestRows = [];
            foreach ($requests as $req) {
                $attachmentPath = $this->packStoredFile($zip, $req->attachment_path, $packagedPaths, $filesPackaged);

                $requestRows[] = [
                    'type' => $req->type,
                    'start_date' => $req->start_date?->toDateString(),
                    'end_date' => $req->end_date?->toDateString(),
                    'reason' => $req->reason,
                    'destination_location' => $req->destination_location,
                    'attachment_path' => $attachmentPath,
                    'status' => $req->status,
                    'reviewer_email' => $req->reviewer?->email,
                    'reviewer_role' => $req->reviewer_role,
                    'reviewer_notes' => $req->reviewer_notes,
                    'reviewed_at' => $req->reviewed_at?->toIso8601String(),
                ];
            }

            $stats = [
                'attendances' => count($attendanceRows),
                'journals' => count($journalRows),
                'attendance_requests' => count($requestRows),
                'files' => $filesPackaged,
            ];

            $manifest = [
                'format_version' => self::FORMAT_VERSION,
                'exported_at' => Carbon::now()->toIso8601String(),
                'source_app_url' => config('app.url'),
                'date_range' => [
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                ],
                'student' => [
                    'name' => $student->user->name,
                    'email' => $student->user->email,
                    'nis' => $student->nis,
                    'nisn' => $student->nisn,
                    'class_name' => $student->class?->name,
                    'major_code' => $student->class?->major?->code,
                ],
                'stats' => $stats,
                'attendances' => $attendanceRows,
                'journals' => $journalRows,
                'attendance_requests' => $requestRows,
            ];

            $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $zip->close();
        } catch (\Throwable $e) {
            $zip->close();
            @unlink($tmpZipPath);
            throw $e;
        }

        $safeSlug = Str::slug($student->nis ?: $student->user->name, '-');
        $dateSuffix = Carbon::now()->format('Ymd_His');

        return [
            'path' => $tmpZipPath,
            'filename' => "migrasi-siswa-{$safeSlug}-{$dateSuffix}.zip",
            'stats' => $stats,
        ];
    }

    /**
     * Impor paket arsip ZIP ke satu siswa PKL pada sekolah target.
     * Mendukung auto-match siswa via NIS / email maupun target eksplisit, serta penanganan konflik alfa.
     *
     * @return array<string, mixed>
     */
    public function importStudentZip(
        int $schoolId,
        string $zipPath,
        ?Student $targetStudent = null,
        string $conflictMode = self::CONFLICT_OVERWRITE_ALFA,
        ?int $fallbackApproverId = null
    ): array {
        if (! class_exists(ZipArchive::class)) {
            throw new \RuntimeException('Ekstensi PHP ZipArchive tidak tersedia pada server.');
        }

        if (! in_array($conflictMode, [
            self::CONFLICT_OVERWRITE_ALFA,
            self::CONFLICT_OVERWRITE_ALL,
            self::CONFLICT_SKIP_EXISTING,
        ], true)) {
            $conflictMode = self::CONFLICT_OVERWRITE_ALFA;
        }

        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new \InvalidArgumentException('File ZIP rusak atau tidak dapat dibuka.');
        }

        try {
            $manifestRaw = $zip->getFromName('manifest.json');
            if ($manifestRaw === false) {
                throw new \InvalidArgumentException('Paket ZIP tidak valid: manifest.json tidak ditemukan.');
            }

            $manifest = json_decode($manifestRaw, true);
            if (! is_array($manifest) || empty($manifest['format_version']) || ! isset($manifest['student'])) {
                throw new \InvalidArgumentException('Struktur manifest.json pada file ZIP tidak valid.');
            }

            $school = School::find($schoolId);
            if (! $school) {
                throw new \InvalidArgumentException('Sekolah tidak ditemukan.');
            }

            $student = $this->resolveTargetStudent($schoolId, $targetStudent, $manifest['student']);
            $placement = $this->resolveTargetPlacement($schoolId, $student);

            $summary = [
                'student_name' => $student->user->name,
                'student_nis' => $student->nis,
                'source_student_name' => $manifest['student']['name'] ?? '-',
                'conflict_mode' => $conflictMode,
                'attendances_created' => 0,
                'attendances_updated' => 0,
                'attendances_alfa_replaced' => 0,
                'attendances_skipped' => 0,
                'journals_created' => 0,
                'journals_updated' => 0,
                'journals_skipped' => 0,
                'requests_created' => 0,
                'requests_updated' => 0,
                'requests_skipped' => 0,
                'files_restored' => 0,
                'bytes_restored' => 0,
            ];

            $userEmailCache = [];

            DB::transaction(function () use ($zip, $manifest, $schoolId, $school, $placement, $conflictMode, $fallbackApproverId, &$summary, &$userEmailCache) {
                // 1. Restore Presensi
                foreach ($manifest['attendances'] ?? [] as $row) {
                    $date = $this->normalizeDateString($row['date'] ?? null);
                    if (! $date) {
                        continue;
                    }

                    $existing = Attendance::where('school_id', $schoolId)
                        ->where('student_pkl_id', $placement->id)
                        ->forDate($date)
                        ->first();

                    if ($existing && ! $this->shouldOverwriteRecord($conflictMode, $existing->status === 'alfa')) {
                        $summary['attendances_skipped']++;

                        continue;
                    }

                    $checkinPath = $this->restoreFileFromZip($zip, $row['checkin_photo_path'] ?? null, $school, 'attendances', $summary);
                    $checkoutPath = $this->restoreFileFromZip($zip, $row['checkout_photo_path'] ?? null, $school, 'attendances', $summary);

                    $status = $row['status'] ?? 'hadir';
                    if ($status === 'telat') {
                        $status = 'terlambat';
                    }

                    $payload = [
                        'status' => $status,
                        'checkin_time' => $row['checkin_time'] ?? null,
                        'checkin_photo_path' => $checkinPath ?? $existing?->checkin_photo_path,
                        'checkin_lat' => $row['checkin_lat'] ?? null,
                        'checkin_lng' => $row['checkin_lng'] ?? null,
                        'is_within_radius' => (bool) ($row['is_within_radius'] ?? true),
                        'accuracy_meters' => $row['accuracy_meters'] ?? null,
                        'is_mock_detected' => (bool) ($row['is_mock_detected'] ?? false),
                        'checkout_time' => $row['checkout_time'] ?? null,
                        'checkout_photo_path' => $checkoutPath ?? $existing?->checkout_photo_path,
                        'checkout_lat' => $row['checkout_lat'] ?? null,
                        'checkout_lng' => $row['checkout_lng'] ?? null,
                        'is_checkout_within_radius' => (bool) ($row['is_checkout_within_radius'] ?? true),
                        'checkout_accuracy_meters' => $row['checkout_accuracy_meters'] ?? null,
                        'is_checkout_mock_detected' => (bool) ($row['is_checkout_mock_detected'] ?? false),
                        'checkout_notes' => $row['checkout_notes'] ?? null,
                    ];

                    if ($existing) {
                        $wasAlfa = $existing->status === 'alfa';
                        $existing->update($payload);
                        $summary['attendances_updated']++;
                        if ($wasAlfa && $payload['status'] !== 'alfa') {
                            $summary['attendances_alfa_replaced']++;
                        }
                    } else {
                        Attendance::create(array_merge([
                            'school_id' => $schoolId,
                            'student_pkl_id' => $placement->id,
                            'date' => $date,
                        ], $payload));
                        $summary['attendances_created']++;
                    }
                }

                // 2. Restore Jurnal beserta Foto, Approval, dan CP
                foreach ($manifest['journals'] ?? [] as $row) {
                    $date = $this->normalizeDateString($row['date'] ?? null);
                    if (! $date) {
                        continue;
                    }

                    $existing = Journal::where('school_id', $schoolId)
                        ->where('student_pkl_id', $placement->id)
                        ->forDate($date)
                        ->first();

                    if ($existing && $conflictMode === self::CONFLICT_SKIP_EXISTING) {
                        $summary['journals_skipped']++;

                        continue;
                    }

                    $journalPayload = [
                        'activity_description' => $row['activity_description'] ?? '',
                        'status' => $row['status'] ?? 'submitted',
                    ];

                    if ($existing) {
                        $existing->update($journalPayload);
                        $journal = $existing;
                        $summary['journals_updated']++;
                    } else {
                        $journal = Journal::create(array_merge([
                            'school_id' => $schoolId,
                            'student_pkl_id' => $placement->id,
                            'date' => $date,
                        ], $journalPayload));
                        $summary['journals_created']++;
                    }

                    foreach ($row['photos'] ?? [] as $photoRow) {
                        $restoredPhoto = $this->restoreFileFromZip($zip, $photoRow['photo_path'] ?? null, $school, 'journals', $summary);
                        if ($restoredPhoto) {
                            JournalPhoto::firstOrCreate(
                                ['journal_id' => $journal->id, 'photo_path' => $restoredPhoto],
                                ['caption' => $photoRow['caption'] ?? null]
                            );
                        }
                    }

                    $matchedLoIds = $this->resolveLearningObjectiveIds($schoolId, $placement, $row['learning_objectives'] ?? []);
                    if (! empty($matchedLoIds)) {
                        $journal->learningObjectives()->syncWithoutDetaching($matchedLoIds);
                    }

                    foreach ($row['approvals'] ?? [] as $approvalRow) {
                        $approverId = $this->resolveSchoolUserId($schoolId, $approvalRow['approver_email'] ?? null, $userEmailCache)
                            ?? $fallbackApproverId;
                        if (! $approverId) {
                            continue;
                        }

                        $rawRoleLevel = $approvalRow['role_level'] ?? 'guru-pembimbing';
                        $roleLevel = match ($rawRoleLevel) {
                            'teacher' => 'guru-pembimbing',
                            'industry' => 'pembimbing-dudi',
                            default => $rawRoleLevel,
                        };
                        if (! in_array($roleLevel, ['pembimbing-dudi', 'guru-pembimbing', 'kajur'], true)) {
                            $roleLevel = 'guru-pembimbing';
                        }

                        $rawApprovalStatus = $approvalRow['status'] ?? 'approved';
                        $approvalStatus = in_array($rawApprovalStatus, ['approved', 'revision'], true) ? $rawApprovalStatus : 'approved';
                        $createdAt = ! empty($approvalRow['created_at'])
                            ? Carbon::parse($approvalRow['created_at'])
                            : Carbon::now();

                        $alreadyLogged = JournalApproval::where('journal_id', $journal->id)
                            ->where('role_level', $roleLevel)
                            ->where('status', $approvalStatus)
                            ->exists();

                        if (! $alreadyLogged) {
                            JournalApproval::create([
                                'journal_id' => $journal->id,
                                'approver_id' => $approverId,
                                'role_level' => $roleLevel,
                                'status' => $approvalStatus,
                                'notes' => $approvalRow['notes'] ?? null,
                                'created_at' => $createdAt,
                            ]);
                        }
                    }
                }

                // 3. Restore Pengajuan Izin / Sakit / Dinas
                foreach ($manifest['attendance_requests'] ?? [] as $row) {
                    $start = $this->normalizeDateString($row['start_date'] ?? null);
                    $end = $this->normalizeDateString($row['end_date'] ?? null);
                    $type = $row['type'] ?? null;
                    if (! $start || ! $end || ! $type) {
                        continue;
                    }

                    $existing = AttendanceRequest::where('school_id', $schoolId)
                        ->where('student_pkl_id', $placement->id)
                        ->where('type', $type)
                        ->whereDate('start_date', $start)
                        ->whereDate('end_date', $end)
                        ->first();

                    if ($existing && $conflictMode === self::CONFLICT_SKIP_EXISTING) {
                        $summary['requests_skipped']++;

                        continue;
                    }

                    $attachmentPath = $this->restoreFileFromZip($zip, $row['attachment_path'] ?? null, $school, 'requests', $summary);
                    $reviewerId = $this->resolveSchoolUserId($schoolId, $row['reviewer_email'] ?? null, $userEmailCache);

                    $rawReviewerRole = $row['reviewer_role'] ?? null;
                    $reviewerRole = match ($rawReviewerRole) {
                        'teacher' => 'guru-pembimbing',
                        'industry' => 'pembimbing-dudi',
                        default => $rawReviewerRole,
                    };
                    if (! in_array($reviewerRole, ['guru-pembimbing', 'pembimbing-dudi'], true)) {
                        $reviewerRole = null;
                    }

                    $payload = [
                        'reason' => $row['reason'] ?? '',
                        'destination_location' => $row['destination_location'] ?? null,
                        'attachment_path' => $attachmentPath ?? $existing?->attachment_path,
                        'status' => $row['status'] ?? 'pending',
                        'reviewer_id' => $reviewerId,
                        'reviewer_role' => $reviewerRole,
                        'reviewer_notes' => $row['reviewer_notes'] ?? null,
                        'reviewed_at' => ! empty($row['reviewed_at']) ? Carbon::parse($row['reviewed_at']) : null,
                    ];

                    if ($existing) {
                        $existing->update($payload);
                        $summary['requests_updated']++;
                    } else {
                        AttendanceRequest::create(array_merge([
                            'school_id' => $schoolId,
                            'student_pkl_id' => $placement->id,
                            'type' => $type,
                            'start_date' => $start,
                            'end_date' => $end,
                        ], $payload));
                        $summary['requests_created']++;
                    }
                }
            });

            return $summary;
        } finally {
            $zip->close();
        }
    }

    protected function resolveTargetStudent(int $schoolId, ?Student $explicitStudent, array $manifestStudent): Student
    {
        if ($explicitStudent) {
            $explicitStudent->loadMissing('user', 'class.major');
            if (! $explicitStudent->user || (int) $explicitStudent->user->school_id !== $schoolId) {
                throw new \InvalidArgumentException('Siswa target tidak termasuk dalam sekolah Anda.');
            }

            return $explicitStudent;
        }

        $nis = trim((string) ($manifestStudent['nis'] ?? ''));
        $email = trim((string) ($manifestStudent['email'] ?? ''));

        $student = null;
        if ($nis !== '') {
            $student = Student::where('nis', $nis)
                ->whereHas('user', fn ($q) => $q->where('school_id', $schoolId))
                ->with(['user', 'class.major'])
                ->first();
        }

        if (! $student && $email !== '') {
            $student = Student::whereHas('user', fn ($q) => $q->where('school_id', $schoolId)->where('email', $email))
                ->with(['user', 'class.major'])
                ->first();
        }

        if (! $student) {
            $label = $manifestStudent['name'] ?? ($nis ?: $email ?: 'tidak dikenal');
            throw new \InvalidArgumentException("Siswa dari ZIP ({$label}) tidak ditemukan otomatis lewat NIS/email. Silakan pilih siswa target secara manual.");
        }

        return $student;
    }

    protected function resolveTargetPlacement(int $schoolId, Student $student): StudentPkl
    {
        $placement = StudentPkl::where('school_id', $schoolId)
            ->where('student_id', $student->id)
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->latest('id')
            ->first();

        if (! $placement) {
            throw new \InvalidArgumentException("Siswa {$student->user->name} belum memiliki data penempatan PKL (plotting). Buat plotting terlebih dahulu sebelum mengimpor aktivitas.");
        }

        return $placement;
    }

    protected function shouldOverwriteRecord(string $conflictMode, bool $existingIsAlfa): bool
    {
        return match ($conflictMode) {
            self::CONFLICT_OVERWRITE_ALL => true,
            self::CONFLICT_OVERWRITE_ALFA => $existingIsAlfa,
            default => false,
        };
    }

    protected function packStoredFile(ZipArchive $zip, ?string $rawPath, array &$packagedPaths, int &$filesCount): ?string
    {
        $safePath = $this->sanitizeArchivePath($rawPath);
        if (! $safePath) {
            return null;
        }

        if (isset($packagedPaths[$safePath])) {
            return $safePath;
        }

        $disk = $this->secureFileService->diskFor($safePath);
        if ($disk === null) {
            return null;
        }

        $contents = Storage::disk($disk)->get($safePath);
        if ($contents === null) {
            return null;
        }

        $zip->addFromString('files/'.$safePath, $contents);
        $packagedPaths[$safePath] = true;
        $filesCount++;

        return $safePath;
    }

    protected function restoreFileFromZip(ZipArchive $zip, ?string $rawPath, School $school, string $category, array &$summary): ?string
    {
        $safePath = $this->sanitizeArchivePath($rawPath);
        if (! $safePath) {
            return null;
        }

        $entryName = 'files/'.$safePath;
        $stat = $zip->statName($entryName);
        $entrySize = (int) ($stat['size'] ?? 0);
        if ($stat === false || $entrySize > self::MAX_SINGLE_FILE_BYTES) {
            return null;
        }

        if ((($summary['bytes_restored'] ?? 0) + $entrySize) > self::MAX_TOTAL_EXTRACTED_BYTES) {
            throw new \RuntimeException('Total ukuran berkas dalam paket ZIP melebihi batas keamanan 128 MB.');
        }

        $contents = $zip->getFromName($entryName);
        if ($contents === false || ! $this->isSafeExtractedPayload($contents)) {
            return null;
        }

        $mime = strtolower((string) ((new \finfo(FILEINFO_MIME_TYPE))->buffer($contents) ?: ''));
        $blockedMimes = [
            'text/x-php',
            'application/x-httpd-php',
            'text/html',
            'application/javascript',
            'text/javascript',
            'image/svg+xml',
            'application/x-executable',
            'application/x-dosexec',
            'application/x-sharedlib',
            'application/x-elf',
        ];
        if (in_array($mime, $blockedMimes, true) || str_contains($mime, 'php') || str_contains($mime, 'html') || str_contains($mime, 'script')) {
            return null;
        }

        $mimeToExt = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            'application/pdf' => 'pdf',
        ];

        $bytes = strlen($contents);
        $quota = app(StorageQuotaService::class);
        if (! $quota->canUpload($school, $bytes)) {
            throw new \RuntimeException('Kapasitas penyimpanan sekolah tidak mencukupi untuk memulihkan berkas dari arsip.');
        }

        $ext = $mimeToExt[$mime] ?? strtolower(pathinfo($safePath, PATHINFO_EXTENSION));
        $isOwnTenantPath = str_starts_with($safePath, "schools/{$school->id}/");
        $isCrossTenantOrProtectedPath = str_starts_with($safePath, 'schools/') && ! $isOwnTenantPath;
        $collidesOutsideTenant = ! $isOwnTenantPath && Storage::disk(SecureFileService::DISK)->exists($safePath);

        $destPath = ($isCrossTenantOrProtectedPath || $collidesOutsideTenant)
            ? "schools/{$school->id}/{$category}/".now()->format('Y/m').'/'.Str::random(32).'.'.$ext
            : $safePath;

        Storage::disk(SecureFileService::DISK)->put($destPath, $contents);
        $quota->recordUpload($school, $bytes);
        $summary['files_restored']++;
        $summary['bytes_restored'] = ($summary['bytes_restored'] ?? 0) + $bytes;

        return $destPath;
    }

    /**
     * Tolak payload skrip/eksekutabel yang menyamar sebagai gambar/PDF.
     */
    protected function isSafeExtractedPayload(string $contents): bool
    {
        $head = strtolower(ltrim(substr($contents, 0, 512)));
        foreach (['<?php', '<?=', '<script', '<svg', '<!doctype html', '<html'] as $forbidden) {
            if (str_starts_with($head, $forbidden) || str_contains($head, '<?php')) {
                return false;
            }
        }

        // Tolak header binary executable Windows PE (MZ) & Linux ELF
        $rawHead = substr($contents, 0, 4);
        if (str_starts_with($rawHead, 'MZ') || $rawHead === "\x7FELF") {
            return false;
        }

        return true;
    }

    /**
     * Pastikan path berkas aman (bebas traversal `..`, direktori terlarang, dan ber-ekstensi berkas aman).
     */
    protected function sanitizeArchivePath(?string $rawPath): ?string
    {
        $normalized = ltrim(str_replace('\\', '/', trim((string) $rawPath)), '/');
        if ($normalized === '' || str_contains($normalized, '..') || str_contains($normalized, "\0")) {
            return null;
        }

        $firstSegment = strtolower(explode('/', $normalized)[0] ?? '');
        if ($firstSegment === '' || str_starts_with($firstSegment, '.') || in_array($firstSegment, ['backups', 'livewire-tmp', 'framework'], true)) {
            return null;
        }

        $ext = strtolower(pathinfo($normalized, PATHINFO_EXTENSION));
        if (! in_array($ext, self::ALLOWED_FILE_EXTENSIONS, true)) {
            return null;
        }

        return $normalized;
    }

    protected function normalizeDateString(?string $date): ?string
    {
        if (empty($date)) {
            return null;
        }

        try {
            return Carbon::parse($date)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    protected function resolveSchoolUserId(int $schoolId, ?string $email, array &$cache): ?int
    {
        $normalized = strtolower(trim((string) $email));
        if ($normalized === '') {
            return null;
        }

        if (! array_key_exists($normalized, $cache)) {
            $cache[$normalized] = User::where('school_id', $schoolId)
                ->whereRaw('LOWER(email) = ?', [$normalized])
                ->value('id');
        }

        return $cache[$normalized];
    }

    /**
     * @return array<int, int>
     */
    protected function resolveLearningObjectiveIds(int $schoolId, StudentPkl $placement, array $items): array
    {
        if (empty($items)) {
            return [];
        }

        $majorId = $placement->student?->class?->major_id;
        $codes = collect($items)->pluck('code')->filter()->unique()->values()->all();
        if (empty($codes)) {
            return [];
        }

        $objectives = LearningObjective::where('school_id', $schoolId)
            ->whereIn('code', $codes)
            ->get();

        $matched = [];
        foreach ($codes as $code) {
            $preferred = $objectives->first(fn (LearningObjective $lo) => $lo->code === $code && $majorId && (int) $lo->major_id === (int) $majorId)
                ?? $objectives->first(fn (LearningObjective $lo) => $lo->code === $code);

            if ($preferred) {
                $matched[] = $preferred->id;
            }
        }

        return array_values(array_unique($matched));
    }

    protected function createTempZipPath(): string
    {
        $base = tempnam(sys_get_temp_dir(), 'voka_zip_');
        if ($base === false) {
            throw new \RuntimeException('Tidak dapat mengalokasikan file sementara di sistem.');
        }

        $zipPath = $base.'.zip';
        @unlink($base);

        return $zipPath;
    }
}
