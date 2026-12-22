<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class FaceRecognitionService
{
    public function __construct(
        protected SecureFileService $secureFiles
    ) {}

    public function isConfiguredAndEnabled(): bool
    {
        return (bool) config('services.face_recognition.enabled', true)
            && trim((string) config('services.face_recognition.url', '')) !== '';
    }

    /**
     * Periksa status kesehatan sidecar Python FastAPI.
     *
     * @return array{online: bool, ready: bool, model: ?string, model_version: ?string, error: ?string}
     */
    public function checkHealth(): array
    {
        if (! $this->isConfiguredAndEnabled()) {
            return [
                'online' => false,
                'ready' => false,
                'model' => null,
                'model_version' => null,
                'error' => 'Layanan Face Recognition dinonaktifkan di konfigurasi environment.',
            ];
        }

        try {
            $response = $this->httpClient(2, 2)->get($this->endpoint('/health'));

            if (! $response->successful()) {
                return [
                    'online' => false,
                    'ready' => false,
                    'model' => null,
                    'model_version' => null,
                    'error' => 'HTTP '.$response->status(),
                ];
            }

            $json = $response->json() ?? [];

            return [
                'online' => true,
                'ready' => (bool) ($json['ready'] ?? false),
                'model' => $json['model'] ?? null,
                'model_version' => $json['model_version'] ?? null,
                'error' => $json['error'] ?? null,
            ];
        } catch (\Throwable $e) {
            return [
                'online' => false,
                'ready' => false,
                'model' => null,
                'model_version' => null,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Ekstrak embedding 1 wajah utama dari berkas foto di penyimpanan SecureFileService.
     *
     * @return array{
     *     status: string,
     *     face_count: int,
     *     quality_score: float,
     *     embedding: ?array<int, float>,
     *     model_version: ?string,
     *     error: ?string
     * }
     */
    public function extractFromStoredPath(string $photoPath): array
    {
        if (! $this->isConfiguredAndEnabled()) {
            return [
                'status' => 'service_unavailable',
                'face_count' => 0,
                'quality_score' => 0.0,
                'embedding' => null,
                'model_version' => null,
                'error' => 'Face service disabled.',
            ];
        }

        $imagePayload = $this->buildImagePayload($photoPath);
        if ($imagePayload === null) {
            return [
                'status' => 'file_missing',
                'face_count' => 0,
                'quality_score' => 0.0,
                'embedding' => null,
                'model_version' => null,
                'error' => 'Berkas foto tidak ditemukan di disk penyimpanan.',
            ];
        }

        try {
            $response = $this->httpClient()->post($this->endpoint('/extract'), $imagePayload);

            if (! $response->successful()) {
                $status = in_array($response->status(), [413, 422], true)
                    ? 'invalid_image'
                    : 'service_unavailable';

                return [
                    'status' => $status,
                    'face_count' => 0,
                    'quality_score' => 0.0,
                    'embedding' => null,
                    'model_version' => null,
                    'error' => 'HTTP '.$response->status().': '.$response->body(),
                ];
            }

            $data = $response->json() ?? [];
            $embedding = is_array($data['embedding'] ?? null) ? self::normalizeVector($data['embedding']) : null;

            return [
                'status' => (string) ($data['status'] ?? 'service_unavailable'),
                'face_count' => (int) ($data['face_count'] ?? 0),
                'quality_score' => round((float) ($data['quality_score'] ?? 0.0), 2),
                'embedding' => $embedding,
                'model_version' => $data['model_version'] ?? null,
                'error' => null,
            ];
        } catch (\Throwable $e) {
            Log::warning('FaceRecognitionService::extractFromStoredPath gagal', [
                'path' => $photoPath,
                'error' => $e->getMessage(),
            ]);

            return [
                'status' => 'service_unavailable',
                'face_count' => 0,
                'quality_score' => 0.0,
                'embedding' => null,
                'model_version' => null,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Verifikasi 1:1 foto presensi terhadap centroid embedding profil wajah siswa.
     *
     * @param  array<int, float>  $referenceEmbedding
     * @return array{
     *     status: string,
     *     matched: bool,
     *     face_count: int,
     *     similarity_score: ?float,
     *     quality_score: float,
     *     embedding: ?array<int, float>,
     *     model_version: ?string,
     *     error: ?string
     * }
     */
    public function verifyStoredPhoto(string $photoPath, array $referenceEmbedding, float $threshold = 60.0): array
    {
        if (! $this->isConfiguredAndEnabled()) {
            return [
                'status' => 'service_unavailable',
                'matched' => false,
                'face_count' => 0,
                'similarity_score' => null,
                'quality_score' => 0.0,
                'embedding' => null,
                'model_version' => null,
                'error' => 'Face service disabled.',
            ];
        }

        $imagePayload = $this->buildImagePayload($photoPath);
        if ($imagePayload === null) {
            return [
                'status' => 'service_unavailable',
                'matched' => false,
                'face_count' => 0,
                'similarity_score' => null,
                'quality_score' => 0.0,
                'embedding' => null,
                'model_version' => null,
                'error' => 'Berkas swafoto tidak ditemukan.',
            ];
        }

        $payload = array_merge($imagePayload, [
            'reference_embedding' => array_values(array_map('floatval', $referenceEmbedding)),
            'threshold' => round($threshold, 2),
        ]);

        try {
            $response = $this->httpClient()->post($this->endpoint('/verify'), $payload);

            if (! $response->successful()) {
                $status = in_array($response->status(), [413, 422], true)
                    ? 'invalid_image'
                    : 'service_unavailable';

                return [
                    'status' => $status,
                    'matched' => false,
                    'face_count' => 0,
                    'similarity_score' => null,
                    'quality_score' => 0.0,
                    'embedding' => null,
                    'model_version' => null,
                    'error' => 'HTTP '.$response->status(),
                ];
            }

            $data = $response->json() ?? [];
            $status = (string) ($data['status'] ?? 'service_unavailable');
            $score = isset($data['similarity_score']) ? round((float) $data['similarity_score'], 2) : null;
            $embedding = is_array($data['embedding'] ?? null) ? self::normalizeVector($data['embedding']) : null;

            return [
                'status' => $status,
                'matched' => (bool) ($data['matched'] ?? false),
                'face_count' => (int) ($data['face_count'] ?? 0),
                'similarity_score' => $score,
                'quality_score' => round((float) ($data['quality_score'] ?? 0.0), 2),
                'embedding' => $embedding,
                'model_version' => $data['model_version'] ?? null,
                'error' => null,
            ];
        } catch (\Throwable $e) {
            Log::warning('FaceRecognitionService::verifyStoredPhoto gagal', [
                'path' => $photoPath,
                'error' => $e->getMessage(),
            ]);

            return [
                'status' => 'service_unavailable',
                'matched' => false,
                'face_count' => 0,
                'similarity_score' => null,
                'quality_score' => 0.0,
                'embedding' => null,
                'model_version' => null,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Normalisasi L2 vektor embedding menjadi unit vector.
     *
     * @param  array<int, float|int>  $vector
     * @return array<int, float>
     */
    public static function normalizeVector(array $vector): array
    {
        $floats = array_values(array_map('floatval', $vector));
        $sumSq = 0.0;
        foreach ($floats as $val) {
            $sumSq += $val * $val;
        }

        $norm = sqrt($sumSq);
        if ($norm <= 1e-12) {
            return $floats;
        }

        return array_map(static fn (float $v): float => round($v / $norm, 6), $floats);
    }

    /**
     * Hitung cosine similarity (-1..1) antara dua vektor berdimensi sama.
     *
     * @param  array<int, float>  $vecA
     * @param  array<int, float>  $vecB
     */
    public static function cosineSimilarity(array $vecA, array $vecB): float
    {
        $n = count($vecA);
        if ($n === 0 || $n !== count($vecB)) {
            return 0.0;
        }

        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;

        for ($i = 0; $i < $n; $i++) {
            $a = (float) $vecA[$i];
            $b = (float) $vecB[$i];
            $dot += $a * $b;
            $normA += $a * $a;
            $normB += $b * $b;
        }

        $denom = sqrt($normA) * sqrt($normB);
        if ($denom <= 1e-12) {
            return 0.0;
        }

        return max(-1.0, min(1.0, $dot / $denom));
    }

    /**
     * Pemetaan terkalibrasi cosine similarity ArcFace ke persentase 0..100%.
     * Ambang keputusan standar ArcFace (cosine = 0.36) dipetakan ke 60.0%.
     */
    public static function cosineToPercentage(float $cosine): float
    {
        if (is_nan($cosine) || $cosine <= 0.0) {
            return 0.0;
        }

        if ($cosine <= 0.36) {
            $score = ($cosine / 0.36) * 60.0;
        } elseif ($cosine <= 0.80) {
            $score = 60.0 + (($cosine - 0.36) / 0.44) * 38.0;
        } else {
            $score = min(100.0, 98.0 + (($cosine - 0.80) / 0.20) * 2.0);
        }

        return round(max(0.0, min(100.0, $score)), 2);
    }

    public static function similarityPercentage(array $vecA, array $vecB): float
    {
        return self::cosineToPercentage(self::cosineSimilarity($vecA, $vecB));
    }

    /**
     * @return array{file_path?: string, image_base64?: string}|null
     */
    protected function buildImagePayload(string $photoPath): ?array
    {
        $disk = $this->secureFiles->diskFor($photoPath);
        if ($disk === null) {
            return null;
        }

        $useLocalPath = (bool) config('services.face_recognition.use_local_path', true);
        $driver = config("filesystems.disks.{$disk}.driver", 'local');

        if ($useLocalPath && $driver === 'local') {
            $absolutePath = Storage::disk($disk)->path($photoPath);
            if (is_file($absolutePath)) {
                return ['file_path' => $absolutePath];
            }
        }

        $contents = Storage::disk($disk)->get($photoPath);
        if (! is_string($contents) || $contents === '') {
            return null;
        }

        return ['image_base64' => base64_encode($contents)];
    }

    protected function httpClient(?int $timeout = null, ?int $connectTimeout = null): PendingRequest
    {
        $timeout = $timeout ?? (int) config('services.face_recognition.timeout', 6);
        $connectTimeout = $connectTimeout ?? (int) config('services.face_recognition.connect_timeout', 2);
        $token = trim((string) config('services.face_recognition.token', ''));

        $client = Http::timeout(max(1, $timeout))
            ->connectTimeout(max(1, $connectTimeout))
            ->acceptJson();

        if ($token !== '') {
            $client = $client->withHeaders(['X-Internal-Token' => $token]);
        }

        return $client;
    }

    protected function endpoint(string $path): string
    {
        $base = rtrim((string) config('services.face_recognition.url', 'http://127.0.0.1:8001'), '/');

        return $base.'/'.ltrim($path, '/');
    }
}
