<?php

namespace App\Services\Attendance;

use App\Models\Attendance;
use App\Models\StudentFaceProfile;
use App\Models\StudentPkl;
use App\Services\FaceCalibrationService;
use App\Services\FaceRecognitionService;
use Illuminate\Validation\ValidationException;

class AttendanceFaceVerificationOrchestrator
{
    public function __construct(
        protected FaceRecognitionService $faceService,
        protected FaceCalibrationService $calibrationService
    ) {}

    /**
     * Evaluasi pencocokan wajah 1:1 sesuai kontrol 2 lapis (SuperAdmin entitlement + kebijakan Admin Sekolah).
     *
     * @return array{
     *     active: bool,
     *     status: ?string,
     *     score: ?float,
     *     matched_sample_id: ?int,
     *     flag_note: ?string,
     *     raw_result: ?array<string, mixed>,
     *     should_bootstrap: bool,
     *     should_warmup_sample: bool
     * }
     */
    public function evaluate(
        StudentPkl $spkl,
        ?string $photoPath,
        string $stage,
        bool $isTestStudent
    ): array {
        $inactive = [
            'active' => false,
            'status' => null,
            'score' => null,
            'matched_sample_id' => null,
            'flag_note' => null,
            'raw_result' => null,
            'should_bootstrap' => false,
            'should_warmup_sample' => false,
        ];

        $school = $spkl->school;
        if ($isTestStudent || ! $school) {
            return $inactive;
        }

        $isActiveForStage = $stage === 'checkout'
            ? $school->isFaceRecognitionActiveForCheckout()
            : $school->isFaceRecognitionActiveForCheckin();

        if (! $isActiveForStage) {
            return $inactive;
        }

        $mode = $school->getFaceRecognitionEffectiveMode();
        $prefix = $stage === 'checkout' ? '[FLAG PULANG]' : '[FLAG]';
        $isSelfieRequiredForStage = $stage === 'checkout'
            ? $school->isFeatureEnabled('feature_checkout_selfie', true)
            : $school->isFeatureEnabled('feature_checkin_selfie', true);

        if (empty($photoPath)) {
            if (! $isSelfieRequiredForStage) {
                return array_merge($inactive, [
                    'active' => true,
                    'status' => Attendance::FACE_STATUS_SKIPPED,
                ]);
            }

            if ($mode === 'strict') {
                $this->throwStrictFaceRejection(
                    'photo_required',
                    'Swafoto kamera wajib disertakan untuk verifikasi wajah presensi.'
                );
            }

            return [
                'active' => true,
                'status' => Attendance::FACE_STATUS_NO_FACE,
                'score' => null,
                'matched_sample_id' => null,
                'flag_note' => "{$prefix} Swafoto Wajah Tidak Dilampirkan",
                'raw_result' => null,
                'should_bootstrap' => false,
                'should_warmup_sample' => false,
            ];
        }

        $minSampleQuality = FaceCalibrationService::MIN_SAMPLE_QUALITY;

        $profile = StudentFaceProfile::withoutGlobalScopes()
            ->where('student_pkl_id', $spkl->id)
            ->first();

        if (! $profile || ! $profile->isReadyForVerification()) {
            $extracted = $this->faceService->extractFromStoredPath($photoPath);
            $extStatus = (string) ($extracted['status'] ?? Attendance::FACE_STATUS_SERVICE_UNAVAILABLE);

            if ($extStatus === Attendance::FACE_STATUS_INVALID_IMAGE) {
                if ($mode === 'strict') {
                    $this->throwStrictFaceRejection(
                        Attendance::FACE_STATUS_INVALID_IMAGE,
                        'Format atau ukuran swafoto tidak valid untuk verifikasi wajah. Silakan ambil ulang swafoto dengan kamera.'
                    );
                }

                return [
                    'active' => true,
                    'status' => Attendance::FACE_STATUS_INVALID_IMAGE,
                    'score' => null,
                    'matched_sample_id' => null,
                    'flag_note' => "{$prefix} Swafoto Tidak Valid",
                    'raw_result' => $extracted,
                    'should_bootstrap' => false,
                    'should_warmup_sample' => false,
                ];
            }

            if (in_array($extStatus, [Attendance::FACE_STATUS_NO_FACE, Attendance::FACE_STATUS_MULTIPLE_FACES], true)) {
                if ($mode === 'strict') {
                    $msg = $extStatus === Attendance::FACE_STATUS_MULTIPLE_FACES
                        ? 'Presensi ditolak karena terdeteksi lebih dari satu wajah pada frame kamera. Silakan ambil swafoto seorang diri.'
                        : 'Wajah tidak terdeteksi pada swafoto. Pastikan wajah menghadap kamera dengan jelas dan pencahayaan cukup.';

                    $this->throwStrictFaceRejection($extStatus, $msg);
                }

                $flagNote = $extStatus === Attendance::FACE_STATUS_MULTIPLE_FACES
                    ? "{$prefix} Terdeteksi Lebih dari 1 Wajah"
                    : "{$prefix} Wajah Tidak Terdeteksi";

                return [
                    'active' => true,
                    'status' => $extStatus,
                    'score' => null,
                    'matched_sample_id' => null,
                    'flag_note' => $flagNote,
                    'raw_result' => $extracted,
                    'should_bootstrap' => false,
                    'should_warmup_sample' => false,
                ];
            }

            if ($extStatus === 'ok') {
                $quality = (float) ($extracted['quality_score'] ?? 0.0);

                if ($mode === 'strict' && $quality < $minSampleQuality) {
                    $this->throwStrictFaceRejection(
                        'low_quality',
                        'Wajah pada swafoto belum terlihat jelas (terlalu buram, gelap, atau terlalu jauh). Pastikan wajah menghadap kamera dengan pencahayaan cukup.'
                    );
                }

                return [
                    'active' => true,
                    'status' => Attendance::FACE_STATUS_UNCALIBRATED,
                    'score' => null,
                    'matched_sample_id' => null,
                    'flag_note' => null,
                    'raw_result' => $extracted,
                    'should_bootstrap' => true,
                    'should_warmup_sample' => false,
                ];
            }

            return [
                'active' => true,
                'status' => Attendance::FACE_STATUS_SERVICE_UNAVAILABLE,
                'score' => null,
                'matched_sample_id' => null,
                'flag_note' => $mode === 'strict' ? "{$prefix} Layanan Verifikasi Wajah Tidak Tersedia" : null,
                'raw_result' => $extracted,
                'should_bootstrap' => false,
                'should_warmup_sample' => false,
            ];
        }

        $isStrictWarmup = $mode === 'strict' && $profile->isInStrictWarmup();
        $threshold = $school->getFaceRecognitionThreshold();
        $result = $this->faceService->verifyStoredPhoto(
            $photoPath,
            $profile->centroid_embedding,
            $threshold
        );

        $status = (string) ($result['status'] ?? Attendance::FACE_STATUS_SERVICE_UNAVAILABLE);
        $score = isset($result['similarity_score']) ? (float) $result['similarity_score'] : null;
        $quality = (float) ($result['quality_score'] ?? 0.0);
        $anchorId = $profile->anchor_sample_id ? (int) $profile->anchor_sample_id : null;

        if ($status === Attendance::FACE_STATUS_INVALID_IMAGE) {
            if ($mode === 'strict') {
                $this->throwStrictFaceRejection(
                    Attendance::FACE_STATUS_INVALID_IMAGE,
                    'Format atau ukuran swafoto tidak valid untuk verifikasi wajah. Silakan ambil ulang swafoto dengan kamera.',
                    $score,
                    $threshold
                );
            }

            return [
                'active' => true,
                'status' => Attendance::FACE_STATUS_INVALID_IMAGE,
                'score' => null,
                'matched_sample_id' => $anchorId,
                'flag_note' => "{$prefix} Swafoto Tidak Valid",
                'raw_result' => $result,
                'should_bootstrap' => false,
                'should_warmup_sample' => false,
            ];
        }

        // Pada Strict Mode (baik fase Warm-up maupun penuh), 0 wajah atau >1 wajah WAJIB langsung ditolak.
        if (in_array($status, [Attendance::FACE_STATUS_NO_FACE, Attendance::FACE_STATUS_MULTIPLE_FACES], true)) {
            if ($mode === 'strict') {
                $message = $status === Attendance::FACE_STATUS_MULTIPLE_FACES
                    ? 'Presensi ditolak karena terdeteksi lebih dari satu wajah pada frame kamera. Silakan ambil swafoto seorang diri.'
                    : 'Wajah tidak terdeteksi pada swafoto. Pastikan wajah menghadap kamera dengan jelas dan pencahayaan cukup.';

                $this->throwStrictFaceRejection($status, $message, $score, $threshold);
            }

            $flagNote = $status === Attendance::FACE_STATUS_MULTIPLE_FACES
                ? "{$prefix} Terdeteksi Lebih dari 1 Wajah"
                : "{$prefix} Wajah Tidak Terdeteksi";

            return [
                'active' => true,
                'status' => $status,
                'score' => $score,
                'matched_sample_id' => $anchorId,
                'flag_note' => $flagNote,
                'raw_result' => $result,
                'should_bootstrap' => false,
                'should_warmup_sample' => false,
            ];
        }

        // Pada fase Warm-up Strict Mode (< 3 sampel valid), pastikan kualitas wajah jelas agar layak dijadikan sampel.
        if (
            $isStrictWarmup
            && in_array($status, [Attendance::FACE_STATUS_MATCHED, Attendance::FACE_STATUS_MISMATCH], true)
            && $quality < $minSampleQuality
        ) {
            $this->throwStrictFaceRejection(
                'low_quality',
                'Wajah pada swafoto belum terlihat jelas (terlalu buram, gelap, atau terlalu jauh). Pastikan wajah menghadap kamera dengan pencahayaan cukup.',
                $score,
                $threshold
            );
        }

        if ($status === Attendance::FACE_STATUS_MATCHED) {
            return [
                'active' => true,
                'status' => Attendance::FACE_STATUS_MATCHED,
                'score' => $score,
                'matched_sample_id' => $anchorId,
                'flag_note' => null,
                'raw_result' => $result,
                'should_bootstrap' => false,
                'should_warmup_sample' => $isStrictWarmup,
            ];
        }

        if ($status === Attendance::FACE_STATUS_MISMATCH) {
            if ($mode === 'strict' && ! $isStrictWarmup) {
                $message = 'Verifikasi wajah tidak cocok dengan profil Anda (kemiripan '.round((float) $score).'%, minimal '.round($threshold).'%). Pastikan swafoto diambil langsung oleh pemilik akun dengan pencahayaan cukup.';

                $this->throwStrictFaceRejection(Attendance::FACE_STATUS_MISMATCH, $message, $score, $threshold);
            }

            // Soft Mode atau fase Warm-up Strict Mode (< 3 sampel): lolos + ditandai [FLAG] tanpa memasukkan sampel mismatch ke profil.
            $flagNote = "{$prefix} Wajah Tidak Cocok".($score !== null ? ' - '.round($score).'%' : '');

            return [
                'active' => true,
                'status' => $status,
                'score' => $score,
                'matched_sample_id' => $anchorId,
                'flag_note' => $flagNote,
                'raw_result' => $result,
                'should_bootstrap' => false,
                'should_warmup_sample' => false,
            ];
        }

        return [
            'active' => true,
            'status' => Attendance::FACE_STATUS_SERVICE_UNAVAILABLE,
            'score' => null,
            'matched_sample_id' => $anchorId,
            'flag_note' => $mode === 'strict' ? "{$prefix} Layanan Verifikasi Wajah Tidak Tersedia" : null,
            'raw_result' => $result,
            'should_bootstrap' => false,
            'should_warmup_sample' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $faceEval
     */
    public function finalizePostAttendanceSample(
        StudentPkl $spkl,
        Attendance $attendance,
        string $photoSource,
        ?string $photoPath,
        array $faceEval
    ): void {
        if (empty($photoPath) || empty($faceEval['active'])) {
            return;
        }

        try {
            $school = $spkl->school;

            if (! empty($faceEval['should_bootstrap'])) {
                if (is_array($faceEval['raw_result'] ?? null) && (($faceEval['raw_result']['status'] ?? '') === 'ok')) {
                    $this->calibrationService->bootstrapFromExtractedData(
                        $spkl,
                        $attendance,
                        $photoSource,
                        $photoPath,
                        $faceEval['raw_result']
                    );
                } else {
                    $this->calibrationService->tryBootstrapUncalibratedStudent($spkl, $attendance, $photoSource, $photoPath);
                }

                return;
            }

            if (
                ! empty($faceEval['should_warmup_sample'])
                && ($faceEval['status'] ?? null) === Attendance::FACE_STATUS_MATCHED
                && is_array($faceEval['raw_result'] ?? null)
            ) {
                $this->calibrationService->ingestWarmupVerifiedSample(
                    $spkl,
                    $attendance,
                    $photoSource,
                    $photoPath,
                    $faceEval['raw_result']
                );

                return;
            }

            if (
                ($faceEval['status'] ?? null) === Attendance::FACE_STATUS_MATCHED
                && is_array($faceEval['raw_result'] ?? null)
                && ($school?->isFaceAutoSampleEnabled() ?? true)
            ) {
                $this->calibrationService->ingestVerifiedLiveSample(
                    $spkl,
                    $attendance,
                    $photoSource,
                    $photoPath,
                    $faceEval['raw_result']
                );
            }
        } catch (\Throwable) {
        }
    }

    /**
     * Lampirkan metadata terstruktur ke request saat Strict Mode menolak swafoto
     * agar UI kamera siswa dapat menampilkan bottom-sheet interaktif tanpa memecah validasi standar.
     */
    private function throwStrictFaceRejection(string $code, string $message, ?float $score = null, ?float $threshold = null): never
    {
        if (app()->bound('request')) {
            request()->attributes->set('face_verification_error', [
                'code' => $code,
                'score' => $score !== null ? (int) round($score) : null,
                'threshold' => $threshold !== null ? (int) round($threshold) : null,
                'message' => $message,
            ]);
        }

        throw ValidationException::withMessages(['photo' => $message]);
    }
}
