<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\FaceCalibrationRun;
use App\Models\StudentFaceProfile;
use App\Models\StudentFaceSample;
use App\Models\StudentPkl;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class FaceCalibrationService
{
    public const MIN_SAMPLE_QUALITY = 22.0;

    public const MIN_STRICT_SAMPLES = 3;

    public const OUTLIER_SIMILARITY_THRESHOLD = 55.0;

    public const CONSENSUS_PEER_THRESHOLD = 58.0;

    public const MAX_ACTIVE_SAMPLES = 20;

    public const AUTO_EVOLUTION_MIN_SIMILARITY = 80.0;

    public const AUTO_EVOLUTION_MIN_QUALITY = 45.0;

    public function __construct(
        protected FaceRecognitionService $faceService
    ) {}

    /**
     * Eksekusi batch analisis / kalibrasi wajah satu sekolah dari hari pertama sampai hari ini.
     */
    public function executeCalibrationRun(FaceCalibrationRun $run): FaceCalibrationRun
    {
        $schoolId = (int) $run->school_id;

        $run->update([
            'status' => FaceCalibrationRun::STATUS_RUNNING,
            'started_at' => now(),
            'error_message' => null,
        ]);

        try {
            if (in_array($run->run_type, [FaceCalibrationRun::TYPE_ANALYZE_NEW, FaceCalibrationRun::TYPE_FULL_RESCAN], true)) {
                $forceRescan = $run->run_type === FaceCalibrationRun::TYPE_FULL_RESCAN;
                $this->scanSchoolHistoricalPhotos($run, $schoolId, $forceRescan);
            }

            $summary = $this->recalculateSchoolProfiles($schoolId);

            if ($run->run_type === FaceCalibrationRun::TYPE_RECALCULATE) {
                $totalSamples = StudentFaceSample::withoutGlobalScopes()
                    ->where('school_id', $schoolId)
                    ->count();
                $validSamples = StudentFaceSample::withoutGlobalScopes()
                    ->where('school_id', $schoolId)
                    ->where('is_included', true)
                    ->count();

                $run->total_photos = $totalSamples;
                $run->processed_photos = $totalSamples;
                $run->valid_samples = $validSamples;
            }

            $run->status = FaceCalibrationRun::STATUS_COMPLETED;
            $run->ready_students = $summary['ready_count'];
            $run->flagged_students = $summary['review_count'];
            $run->finished_at = now();
            $run->save();

            return $run;
        } catch (\Throwable $e) {
            $run->update([
                'status' => FaceCalibrationRun::STATUS_FAILED,
                'finished_at' => now(),
                'error_message' => mb_substr($e->getMessage(), 0, 1000),
            ]);

            throw $e;
        }
    }

    /**
     * Scan seluruh foto presensi historis sekolah (hari pertama s/d hari ini) ke student_face_samples.
     */
    protected function scanSchoolHistoricalPhotos(FaceCalibrationRun $run, int $schoolId, bool $forceRescan): void
    {
        $existingPathsBySpkl = [];
        if (! $forceRescan) {
            StudentFaceSample::withoutGlobalScopes()
                ->where('school_id', $schoolId)
                ->select(['student_pkl_id', 'photo_path'])
                ->chunk(1000, function ($rows) use (&$existingPathsBySpkl) {
                    foreach ($rows as $row) {
                        $existingPathsBySpkl[(int) $row->student_pkl_id.'|'.$row->photo_path] = true;
                    }
                });
        }

        $tasks = [];
        Attendance::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->where(function ($q) {
                $q->whereNull('checkout_notes')
                    ->orWhere('checkout_notes', 'not like', '[SIMULASI]%');
            })
            ->where(function ($q) {
                $q->whereNotNull('checkin_photo_path')
                    ->orWhereNotNull('checkout_photo_path');
            })
            ->orderBy('date', 'asc')
            ->orderBy('id', 'asc')
            ->select(['id', 'school_id', 'student_pkl_id', 'date', 'checkin_photo_path', 'checkout_photo_path'])
            ->chunk(500, function ($attendances) use (&$tasks, $existingPathsBySpkl, $forceRescan) {
                foreach ($attendances as $att) {
                    $dateStr = $att->date instanceof Carbon ? $att->date->toDateString() : (string) $att->date;

                    foreach ([
                        StudentFaceSample::SOURCE_CHECKIN => $att->checkin_photo_path,
                        StudentFaceSample::SOURCE_CHECKOUT => $att->checkout_photo_path,
                    ] as $source => $path) {
                        if (empty($path)) {
                            continue;
                        }
                        $lookupKey = (int) $att->student_pkl_id.'|'.$path;
                        if (! $forceRescan && isset($existingPathsBySpkl[$lookupKey])) {
                            continue;
                        }

                        $tasks[] = [
                            'attendance_id' => (int) $att->id,
                            'student_pkl_id' => (int) $att->student_pkl_id,
                            'photo_source' => $source,
                            'photo_path' => (string) $path,
                            'captured_date' => $dateStr,
                        ];
                        $existingPathsBySpkl[$lookupKey] = true;
                    }
                }
            });

        $total = count($tasks);
        $processed = 0;
        $validCount = 0;

        $run->update([
            'total_photos' => $total,
            'processed_photos' => 0,
            'valid_samples' => 0,
        ]);

        foreach ($tasks as $index => $task) {
            $sample = $this->extractAndUpsertSample(
                schoolId: $schoolId,
                studentPklId: $task['student_pkl_id'],
                attendanceId: $task['attendance_id'],
                photoPath: $task['photo_path'],
                photoSource: $task['photo_source'],
                capturedDate: $task['captured_date'],
            );

            $processed++;
            if ($sample && $sample->face_count === 1 && is_array($sample->embedding) && $sample->quality_score >= self::MIN_SAMPLE_QUALITY) {
                $validCount++;
            }

            if ($processed % 10 === 0 || $index === $total - 1) {
                $run->update([
                    'processed_photos' => $processed,
                    'valid_samples' => $validCount,
                ]);
            }
        }
    }

    /**
     * Ekstrak 1 foto via FaceRecognitionService dan simpan ke tabel student_face_samples.
     */
    public function extractAndUpsertSample(
        int $schoolId,
        int $studentPklId,
        ?int $attendanceId,
        string $photoPath,
        string $photoSource = StudentFaceSample::SOURCE_CHECKIN,
        ?string $capturedDate = null,
    ): ?StudentFaceSample {
        $extracted = $this->faceService->extractFromStoredPath($photoPath);
        if (in_array($extracted['status'], ['service_unavailable', 'file_missing'], true)) {
            return null;
        }

        return $this->upsertSampleFromExtraction(
            schoolId: $schoolId,
            studentPklId: $studentPklId,
            attendanceId: $attendanceId,
            photoPath: $photoPath,
            extracted: $extracted,
            photoSource: $photoSource,
            capturedDate: $capturedDate,
        );
    }

    /**
     * Simpan hasil ekstraksi yang sudah ada ke tabel student_face_samples tanpa memanggil ulang AI.
     *
     * @param  array<string, mixed>  $extracted
     */
    public function upsertSampleFromExtraction(
        int $schoolId,
        int $studentPklId,
        ?int $attendanceId,
        string $photoPath,
        array $extracted,
        string $photoSource = StudentFaceSample::SOURCE_CHECKIN,
        ?string $capturedDate = null,
    ): StudentFaceSample {
        $existing = StudentFaceSample::withoutGlobalScopes()
            ->where('student_pkl_id', $studentPklId)
            ->where('photo_path', $photoPath)
            ->first();

        $preserveAdminExclusion = $existing
            && $existing->excluded_reason === StudentFaceSample::REASON_EXCLUDED_BY_ADMIN;
        $preserveAnchor = $existing ? (bool) $existing->is_anchor : false;

        $faceCount = (int) ($extracted['face_count'] ?? 0);
        $quality = (float) ($extracted['quality_score'] ?? 0.0);
        $embedding = $extracted['embedding'] ?? null;

        $excludedReason = null;
        if ($preserveAdminExclusion) {
            $excludedReason = StudentFaceSample::REASON_EXCLUDED_BY_ADMIN;
        } elseif ($faceCount === 0) {
            $excludedReason = StudentFaceSample::REASON_NO_FACE;
        } elseif ($faceCount > 1) {
            $excludedReason = StudentFaceSample::REASON_MULTIPLE_FACES;
        } elseif (! is_array($embedding) || $quality < self::MIN_SAMPLE_QUALITY) {
            $excludedReason = StudentFaceSample::REASON_LOW_QUALITY;
        }

        $attributes = [
            'school_id' => $schoolId,
            'attendance_id' => $attendanceId,
            'photo_source' => $photoSource,
            'captured_date' => $capturedDate ?: now()->toDateString(),
            'embedding' => $embedding,
            'face_count' => $faceCount,
            'quality_score' => $quality,
            'is_anchor' => $preserveAnchor && $faceCount === 1 && is_array($embedding),
            'is_included' => $excludedReason === null,
            'excluded_reason' => $excludedReason,
            'model_version' => $extracted['model_version'] ?? null,
        ];

        if ($existing) {
            $existing->update($attributes);

            return $existing->fresh();
        }

        return StudentFaceSample::withoutGlobalScopes()->create(array_merge($attributes, [
            'student_pkl_id' => $studentPklId,
            'photo_path' => $photoPath,
        ]));
    }

    /**
     * Hitung ulang profil wajah seluruh penempatan siswa pada satu sekolah tanpa scan ulang file JPG.
     *
     * @return array{total_students: int, ready_count: int, review_count: int, no_sample_count: int}
     */
    public function recalculateSchoolProfiles(int $schoolId): array
    {
        $totalStudents = 0;
        $readyCount = 0;
        $reviewCount = 0;
        $noSampleCount = 0;

        StudentPkl::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->select(['id', 'school_id'])
            ->chunkById(200, function ($placements) use (&$totalStudents, &$readyCount, &$reviewCount, &$noSampleCount) {
                foreach ($placements as $spkl) {
                    $totalStudents++;
                    $profile = $this->recalculateStudentProfile($spkl);
                    if ($profile->status === StudentFaceProfile::STATUS_READY) {
                        $readyCount++;
                    } elseif ($profile->status === StudentFaceProfile::STATUS_NEEDS_REVIEW) {
                        $reviewCount++;
                    } else {
                        $noSampleCount++;
                    }
                }
            });

        return [
            'total_students' => $totalStudents,
            'ready_count' => $readyCount,
            'review_count' => $reviewCount,
            'no_sample_count' => $noSampleCount,
        ];
    }

    /**
     * Hitung ulang centroid, buang outlier, dan pilih Top-K sampel terbaik untuk 1 siswa PKL.
     */
    public function recalculateStudentProfile(StudentPkl $spkl): StudentFaceProfile
    {
        $schoolId = (int) $spkl->school_id;
        $spklId = (int) $spkl->id;

        /** @var Collection<int, StudentFaceSample> $allSamples */
        $allSamples = StudentFaceSample::withoutGlobalScopes()
            ->where('school_id', $schoolId)
            ->where('student_pkl_id', $spklId)
            ->orderByDesc('captured_date')
            ->orderByDesc('id')
            ->get();

        if ($allSamples->isEmpty()) {
            return $this->upsertEmptyProfile($schoolId, $spklId, StudentFaceProfile::STATUS_UNCALIBRATED);
        }

        $candidates = collect();
        $adminExcludedIds = [];
        $excludedIdsByReason = [];

        foreach ($allSamples as $sample) {
            if ($sample->excluded_reason === StudentFaceSample::REASON_EXCLUDED_BY_ADMIN) {
                if ($sample->is_included || $sample->is_anchor) {
                    $adminExcludedIds[] = (int) $sample->id;
                }

                continue;
            }

            $hasValidVector = is_array($sample->embedding) && count($sample->embedding) >= 64;

            if ($sample->face_count === 0) {
                if ($sample->is_included || $sample->is_anchor || $sample->excluded_reason !== StudentFaceSample::REASON_NO_FACE) {
                    $excludedIdsByReason[StudentFaceSample::REASON_NO_FACE][] = (int) $sample->id;
                }

                continue;
            }

            if ($sample->face_count > 1) {
                if ($sample->is_included || $sample->is_anchor || $sample->excluded_reason !== StudentFaceSample::REASON_MULTIPLE_FACES) {
                    $excludedIdsByReason[StudentFaceSample::REASON_MULTIPLE_FACES][] = (int) $sample->id;
                }

                continue;
            }

            if (! $hasValidVector || (! $sample->is_anchor && $sample->quality_score < self::MIN_SAMPLE_QUALITY)) {
                if ($sample->is_included || $sample->is_anchor || $sample->excluded_reason !== StudentFaceSample::REASON_LOW_QUALITY) {
                    $excludedIdsByReason[StudentFaceSample::REASON_LOW_QUALITY][] = (int) $sample->id;
                }

                continue;
            }

            $candidates->push($sample);
        }

        if (! empty($adminExcludedIds)) {
            StudentFaceSample::withoutGlobalScopes()
                ->whereIn('id', $adminExcludedIds)
                ->update(['is_included' => false, 'is_anchor' => false]);
        }

        foreach ($excludedIdsByReason as $reason => $ids) {
            StudentFaceSample::withoutGlobalScopes()
                ->whereIn('id', $ids)
                ->update([
                    'is_included' => false,
                    'is_anchor' => false,
                    'excluded_reason' => $reason,
                ]);
        }

        if ($candidates->isEmpty()) {
            return $this->upsertEmptyProfile($schoolId, $spklId, StudentFaceProfile::STATUS_NO_VALID_SAMPLE);
        }

        // 1. Tentukan seed referensi: utamakan sampel anchor yang dikunci Admin, atau medoid konsensus mayoritas.
        /** @var StudentFaceSample $seedSample */
        $seedSample = $candidates->firstWhere('is_anchor', true) ?? $this->findConsensusSeedSample($candidates);

        // 2. Klaster awal terhadap seed untuk membentuk provisional centroid.
        $initialCluster = $candidates->filter(function (StudentFaceSample $s) use ($seedSample): bool {
            if ($s->id === $seedSample->id || $s->is_anchor) {
                return true;
            }

            return FaceRecognitionService::similarityPercentage($s->embedding, $seedSample->embedding) >= self::OUTLIER_SIMILARITY_THRESHOLD;
        });

        $provisionalCentroid = $this->computeWeightedCentroid($initialCluster);

        // 3. Evaluasi outlier terhadap provisional centroid.
        $inliers = collect();
        $outliersCount = 0;
        $outlierIds = [];

        foreach ($candidates as $sample) {
            $sim = FaceRecognitionService::similarityPercentage($sample->embedding, $provisionalCentroid);
            if (! $sample->is_anchor && $sim < self::OUTLIER_SIMILARITY_THRESHOLD) {
                $outliersCount++;
                $outlierIds[] = (int) $sample->id;
            } else {
                $inliers->push($sample);
            }
        }

        if (! empty($outlierIds)) {
            StudentFaceSample::withoutGlobalScopes()
                ->whereIn('id', $outlierIds)
                ->update([
                    'is_included' => false,
                    'excluded_reason' => StudentFaceSample::REASON_OUTLIER,
                ]);
        }

        if ($inliers->isEmpty()) {
            $inliers->push($seedSample);
        }

        // 4. Batasi sampel aktif (Top-K kualitas + terbaru + anchor) untuk mencegah profile drift.
        $selectedIds = $this->selectTopKActiveSampleIds($inliers, self::MAX_ACTIVE_SAMPLES);
        $activeSamples = $inliers->filter(fn (StudentFaceSample $s) => isset($selectedIds[$s->id]))->values();

        // 5. Hitung centroid akhir dari sampel aktif.
        $finalCentroid = $this->computeWeightedCentroid($activeSamples);

        // 6. Perbarui similarity_to_centroid dan status aktif secara batch untuk mengurangi round-trip database.
        $includedSimilarities = [];
        $modelVersion = null;
        $activeSampleIds = [];
        $windowLimitSampleIds = [];
        $similarityUpdates = [];

        foreach ($allSamples as $sample) {
            $hasValidVector = is_array($sample->embedding) && count($sample->embedding) >= 64;
            $sim = $hasValidVector
                ? FaceRecognitionService::similarityPercentage($sample->embedding, $finalCentroid)
                : null;

            if (isset($selectedIds[$sample->id])) {
                $includedSimilarities[] = $sim ?? 100.0;
                $modelVersion = $modelVersion ?? $sample->model_version;
                $activeSampleIds[] = (int) $sample->id;
                if ($sim !== null && $sample->similarity_to_centroid !== $sim) {
                    $similarityUpdates[(int) $sample->id] = $sim;
                }
            } elseif ($inliers->contains('id', $sample->id)) {
                $windowLimitSampleIds[] = (int) $sample->id;
                if ($sim !== null && $sample->similarity_to_centroid !== $sim) {
                    $similarityUpdates[(int) $sample->id] = $sim;
                }
            } elseif ($sim !== null && $sample->similarity_to_centroid !== $sim) {
                $similarityUpdates[(int) $sample->id] = $sim;
            }
        }

        if (! empty($activeSampleIds)) {
            StudentFaceSample::withoutGlobalScopes()
                ->whereIn('id', $activeSampleIds)
                ->update([
                    'is_included' => true,
                    'excluded_reason' => null,
                ]);
        }

        if (! empty($windowLimitSampleIds)) {
            StudentFaceSample::withoutGlobalScopes()
                ->whereIn('id', $windowLimitSampleIds)
                ->update([
                    'is_included' => false,
                    'excluded_reason' => StudentFaceSample::REASON_WINDOW_LIMIT,
                ]);
        }

        $this->batchUpdateSimilarities($similarityUpdates);

        // 7. Tentukan sampel anchor terbaik untuk foto referensi perbandingan di monitoring.
        $lockedAnchor = $activeSamples->firstWhere('is_anchor', true);
        $bestSample = $lockedAnchor ?? $activeSamples->sortByDesc(function (StudentFaceSample $s) {
            return ($s->quality_score * 0.55) + (($s->similarity_to_centroid ?? 80.0) * 0.45);
        })->first();

        $consistencyScore = count($includedSimilarities) > 0
            ? round(array_sum($includedSimilarities) / count($includedSimilarities), 2)
            : null;

        $status = ($outliersCount > 0 || ($consistencyScore !== null && $consistencyScore < 65.0))
            ? StudentFaceProfile::STATUS_NEEDS_REVIEW
            : StudentFaceProfile::STATUS_READY;

        return StudentFaceProfile::withoutGlobalScopes()->updateOrCreate(
            ['student_pkl_id' => $spklId],
            [
                'school_id' => $schoolId,
                'status' => $status,
                'centroid_embedding' => $finalCentroid,
                'anchor_sample_id' => $bestSample?->id,
                'samples_count' => $activeSamples->count(),
                'outliers_count' => $outliersCount,
                'consistency_score' => $consistencyScore,
                'model_version' => $modelVersion,
                'last_calibrated_at' => now(),
            ]
        );
    }

    /**
     * Auto-Evolution: tambahkan sampel presensi baru yang lolos verifikasi tinggi tanpa memanggil AI dua kali.
     *
     * @param  array<string, mixed>  $verificationResult
     */
    public function ingestVerifiedLiveSample(
        StudentPkl $spkl,
        Attendance $attendance,
        string $photoSource,
        string $photoPath,
        array $verificationResult
    ): void {
        $embedding = $verificationResult['embedding'] ?? null;
        $similarity = (float) ($verificationResult['similarity_score'] ?? 0.0);
        $quality = (float) ($verificationResult['quality_score'] ?? 0.0);
        $faceCount = (int) ($verificationResult['face_count'] ?? 0);

        if (
            $faceCount !== 1
            || ! is_array($embedding)
            || $similarity < self::AUTO_EVOLUTION_MIN_SIMILARITY
            || $quality < self::AUTO_EVOLUTION_MIN_QUALITY
        ) {
            return;
        }

        $dateStr = $attendance->date instanceof Carbon
            ? $attendance->date->toDateString()
            : (string) $attendance->date;

        StudentFaceSample::withoutGlobalScopes()->updateOrCreate(
            [
                'student_pkl_id' => (int) $spkl->id,
                'photo_path' => $photoPath,
            ],
            [
                'school_id' => (int) $spkl->school_id,
                'attendance_id' => (int) $attendance->id,
                'photo_source' => $photoSource,
                'captured_date' => $dateStr,
                'embedding' => FaceRecognitionService::normalizeVector($embedding),
                'face_count' => 1,
                'quality_score' => $quality,
                'is_included' => true,
                'excluded_reason' => null,
                'model_version' => $verificationResult['model_version'] ?? null,
            ]
        );

        $this->recalculateStudentProfile($spkl);
    }

    /**
     * Warm-up Hybrid Strict: simpan sampel presensi yang cocok & jelas pada siswa dengan sampel < MIN_STRICT_SAMPLES
     * memakai ulang embedding dari hasil /verify tanpa memanggil sidecar AI dua kali.
     *
     * @param  array<string, mixed>  $verificationResult
     */
    public function ingestWarmupVerifiedSample(
        StudentPkl $spkl,
        Attendance $attendance,
        string $photoSource,
        string $photoPath,
        array $verificationResult
    ): void {
        $embedding = $verificationResult['embedding'] ?? null;
        $quality = (float) ($verificationResult['quality_score'] ?? 0.0);
        $faceCount = (int) ($verificationResult['face_count'] ?? 0);

        if (
            $faceCount !== 1
            || ! is_array($embedding)
            || count($embedding) < 64
            || $quality < self::MIN_SAMPLE_QUALITY
        ) {
            return;
        }

        $dateStr = $attendance->date instanceof Carbon
            ? $attendance->date->toDateString()
            : (string) $attendance->date;

        StudentFaceSample::withoutGlobalScopes()->updateOrCreate(
            [
                'student_pkl_id' => (int) $spkl->id,
                'photo_path' => $photoPath,
            ],
            [
                'school_id' => (int) $spkl->school_id,
                'attendance_id' => (int) $attendance->id,
                'photo_source' => $photoSource,
                'captured_date' => $dateStr,
                'embedding' => FaceRecognitionService::normalizeVector($embedding),
                'face_count' => 1,
                'quality_score' => $quality,
                'is_included' => true,
                'excluded_reason' => null,
                'model_version' => $verificationResult['model_version'] ?? null,
            ]
        );

        $this->recalculateStudentProfile($spkl);
    }

    /**
     * Bila siswa belum punya profil wajah sama sekali saat absen di Soft Mode, coba jadikan swafoto jelas pertamanya sebagai sampel awal.
     */
    public function tryBootstrapUncalibratedStudent(
        StudentPkl $spkl,
        Attendance $attendance,
        string $photoSource,
        string $photoPath
    ): ?StudentFaceProfile {
        $dateStr = $attendance->date instanceof Carbon
            ? $attendance->date->toDateString()
            : (string) $attendance->date;

        $sample = $this->extractAndUpsertSample(
            schoolId: (int) $spkl->school_id,
            studentPklId: (int) $spkl->id,
            attendanceId: (int) $attendance->id,
            photoPath: $photoPath,
            photoSource: $photoSource,
            capturedDate: $dateStr,
        );

        if (! $sample) {
            return null;
        }

        return $this->recalculateStudentProfile($spkl);
    }

    /**
     * Bootstrap profil wajah siswa baru dari payload ekstraksi yang sudah berhasil diambil pada saat check-in/out.
     *
     * @param  array<string, mixed>  $extracted
     */
    public function bootstrapFromExtractedData(
        StudentPkl $spkl,
        Attendance $attendance,
        string $photoSource,
        string $photoPath,
        array $extracted
    ): StudentFaceProfile {
        $dateStr = $attendance->date instanceof Carbon
            ? $attendance->date->toDateString()
            : (string) $attendance->date;

        $this->upsertSampleFromExtraction(
            schoolId: (int) $spkl->school_id,
            studentPklId: (int) $spkl->id,
            attendanceId: (int) $attendance->id,
            photoPath: $photoPath,
            extracted: $extracted,
            photoSource: $photoSource,
            capturedDate: $dateStr,
        );

        return $this->recalculateStudentProfile($spkl);
    }

    /**
     * @param  Collection<int, StudentFaceSample>  $candidates
     */
    protected function findConsensusSeedSample(Collection $candidates): StudentFaceSample
    {
        if ($candidates->count() === 1) {
            return $candidates->first();
        }

        $bestSample = $candidates->first();
        $bestSupport = -1.0;

        foreach ($candidates as $candidate) {
            $support = ($candidate->quality_score / 100.0) * 0.5;
            foreach ($candidates as $peer) {
                if ($candidate->id === $peer->id) {
                    continue;
                }
                $sim = FaceRecognitionService::similarityPercentage($candidate->embedding, $peer->embedding);
                if ($sim >= self::CONSENSUS_PEER_THRESHOLD) {
                    $support += 1.0 + ($sim / 1000.0);
                }
            }

            if ($support > $bestSupport) {
                $bestSupport = $support;
                $bestSample = $candidate;
            }
        }

        return $bestSample;
    }

    /**
     * @param  Collection<int, StudentFaceSample>  $samples
     * @return array<int, float>
     */
    protected function computeWeightedCentroid(Collection $samples): array
    {
        $first = $samples->first();
        $dim = count($first->embedding);
        $accum = array_fill(0, $dim, 0.0);

        foreach ($samples as $sample) {
            if (! is_array($sample->embedding) || count($sample->embedding) !== $dim) {
                continue;
            }

            $weight = max(0.30, min(1.0, ((float) $sample->quality_score) / 100.0));
            if ($sample->is_anchor) {
                $weight += 0.35;
            }

            $normed = FaceRecognitionService::normalizeVector($sample->embedding);
            for ($i = 0; $i < $dim; $i++) {
                $accum[$i] += $normed[$i] * $weight;
            }
        }

        return FaceRecognitionService::normalizeVector($accum);
    }

    /**
     * @param  Collection<int, StudentFaceSample>  $inliers
     * @return array<int, bool>
     */
    protected function selectTopKActiveSampleIds(Collection $inliers, int $limit): array
    {
        if ($inliers->count() <= $limit) {
            return $inliers->pluck('id')->mapWithKeys(fn ($id) => [(int) $id => true])->all();
        }

        $selected = [];
        foreach ($inliers as $sample) {
            if ($sample->is_anchor) {
                $selected[(int) $sample->id] = true;
            }
        }

        $total = max(1, $inliers->count());
        $ranked = $inliers->values()->map(function (StudentFaceSample $sample, int $idx) use ($total) {
            // $inliers sudah diurutkan captured_date DESC, jadi idx 0 adalah paling baru
            $recencyScore = (($total - $idx) / $total) * 100.0;
            $composite = ($sample->quality_score * 0.65) + ($recencyScore * 0.35);

            return ['id' => (int) $sample->id, 'score' => $composite];
        })->sortByDesc('score');

        foreach ($ranked as $row) {
            if (count($selected) >= $limit) {
                break;
            }
            $selected[$row['id']] = true;
        }

        return $selected;
    }

    /**
     * @param  array<int, float>  $updates
     */
    protected function batchUpdateSimilarities(array $updates): void
    {
        if (empty($updates)) {
            return;
        }

        $cases = [];
        $bindings = [];
        $ids = array_keys($updates);
        foreach ($updates as $id => $sim) {
            $cases[] = 'WHEN ? THEN ?';
            $bindings[] = $id;
            $bindings[] = $sim;
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $bindings = array_merge($bindings, $ids);

        DB::update(
            'UPDATE student_face_samples SET similarity_to_centroid = CASE id '.implode(' ', $cases).' END WHERE id IN ('.$placeholders.')',
            $bindings
        );
    }

    protected function markSampleExcluded(StudentFaceSample $sample, string $reason): void
    {
        if ($sample->is_included || $sample->excluded_reason !== $reason) {
            $sample->update([
                'is_included' => false,
                'is_anchor' => false,
                'excluded_reason' => $reason,
            ]);
        }
    }

    protected function upsertEmptyProfile(int $schoolId, int $spklId, string $status): StudentFaceProfile
    {
        return StudentFaceProfile::withoutGlobalScopes()->updateOrCreate(
            ['student_pkl_id' => $spklId],
            [
                'school_id' => $schoolId,
                'status' => $status,
                'centroid_embedding' => null,
                'anchor_sample_id' => null,
                'samples_count' => 0,
                'outliers_count' => 0,
                'consistency_score' => null,
                'last_calibrated_at' => now(),
            ]
        );
    }
}
