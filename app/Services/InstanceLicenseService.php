<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Verifikasi lisensi instance opsional (opt-in) terhadap License Server eksternal.
 * Nonaktif secara default (config('services.instance_license.enabled', false)).
 */
class InstanceLicenseService
{
    public function isEnabled(): bool
    {
        return (bool) config('services.instance_license.enabled', false);
    }

    /**
     * Periksa status lisensi instance aktif (hasil di-cache selama 300 detik).
     *
     * @return array{valid: bool, enabled: bool, status: string, reason: ?string, payload: ?array<string, mixed>}
     */
    public function verify(bool $forceRefresh = false): array
    {
        if (! $this->isEnabled()) {
            return [
                'valid' => true,
                'enabled' => false,
                'status' => 'disabled',
                'reason' => null,
                'payload' => null,
            ];
        }

        $cacheKey = 'vokatrack_instance_license_status';
        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, 300, function (): array {
            $serverUrl = rtrim((string) config('services.instance_license.server_url', ''), '/');
            $licenseKey = trim((string) config('services.instance_license.license_key', ''));

            if ($serverUrl === '' || $licenseKey === '') {
                return [
                    'valid' => false,
                    'enabled' => true,
                    'status' => 'misconfigured',
                    'reason' => 'Konfigurasi server atau kunci lisensi instance belum lengkap.',
                    'payload' => null,
                ];
            }

            try {
                $response = Http::connectTimeout(2)
                    ->timeout(6)
                    ->acceptJson()
                    ->post("{$serverUrl}/api/verify", [
                        'license_key' => $licenseKey,
                        'app_url' => config('app.url'),
                    ]);

                if (! $response->successful()) {
                    Log::warning('InstanceLicenseService: Verifikasi gagal dengan HTTP '.$response->status());

                    return [
                        'valid' => false,
                        'enabled' => true,
                        'status' => 'rejected',
                        'reason' => 'Server lisensi menolak verifikasi (HTTP '.$response->status().').',
                        'payload' => null,
                    ];
                }

                $data = $response->json() ?? [];
                $isValid = (bool) ($data['valid'] ?? false);

                return [
                    'valid' => $isValid,
                    'enabled' => true,
                    'status' => (string) ($data['status'] ?? ($isValid ? 'active' : 'invalid')),
                    'reason' => $data['message'] ?? null,
                    'payload' => is_array($data) ? $data : null,
                ];
            } catch (\Throwable $e) {
                Log::warning('InstanceLicenseService: Tidak dapat menghubungi server lisensi: '.$e->getMessage());

                return [
                    'valid' => false,
                    'enabled' => true,
                    'status' => 'unreachable',
                    'reason' => 'Server lisensi tidak dapat dijangkau.',
                    'payload' => null,
                ];
            }
        });
    }
}
