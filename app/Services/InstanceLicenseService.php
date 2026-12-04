<?php

namespace App\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class InstanceLicenseService
{
    /**
     * PENGAMANAN TAMBAHAN UNTUK PRODUKSI (SEBELUM ENCODE IONCUBE):
     * Jika Anda meng-encode berkas ini menggunakan ionCube Encoder sebelum
     * di-upload ke aaPanel sekolah, ubah FORCE_ENFORCE menjadi `true` dan
     * isi EMBEDDED_PUBLIC_KEY dengan Public Key PEM (atau Base64 PEM) dari
     * VPS Anda agar pihak dengan akses root tidak dapat mematikannya via .env.
     */
    private const FORCE_ENFORCE = false;

    private const EMBEDDED_PUBLIC_KEY = '';

    private const CACHE_KEY = 'vokatrack:instance_license:evaluation';

    public function isEnabled(): bool
    {
        return self::FORCE_ENFORCE || (bool) config('license.enabled', false);
    }

    /**
     * Menghasilkan sidik jari unik server yang aman terhadap pembatasan
     * aaPanel (open_basedir & disable_functions seperti exec/shell_exec).
     */
    public function getServerFingerprint(): string
    {
        $parts = [
            'os' => PHP_OS_FAMILY,
            'host' => strtolower(trim((string) php_uname('n'))),
            'domain' => $this->getCurrentDomain(),
            'path' => realpath(base_path()) ?: base_path(),
        ];

        $machineId = $this->readMachineIdSafely();
        if ($machineId !== null) {
            $parts['machine_id'] = $machineId;
        }

        return hash('sha256', json_encode($parts, JSON_UNESCAPED_SLASHES));
    }

    public function getCurrentDomain(): string
    {
        $appUrl = trim((string) config('app.url', ''));
        if ($appUrl === '') {
            return 'localhost';
        }

        $parsed = parse_url(str_contains($appUrl, '://') ? $appUrl : 'https://' . $appUrl);
        $host = strtolower(trim((string) ($parsed['host'] ?? 'localhost')));

        return $host !== '' ? $host : 'localhost';
    }

    /**
     * Membuat pasangan kunci ECDSA P-256 (prime256v1) via OpenSSL.
     * Menangani fallback lokasi openssl.cnf di Windows (XAMPP) secara otomatis.
     *
     * @return array{private_key: string, public_key: string, public_key_base64: string}
     */
    public function generateKeyPair(): array
    {
        $options = [
            'private_key_type' => OPENSSL_KEYTYPE_EC,
            'curve_name' => 'prime256v1',
        ];

        $configPath = $this->resolveOpenSslConfigPath();
        if ($configPath !== null) {
            $options['config'] = $configPath;
        }

        $resource = @openssl_pkey_new($options);
        if ($resource === false) {
            throw new RuntimeException('Gagal membuat pasangan kunci ECDSA OpenSSL: ' . (openssl_error_string() ?: 'unknown error'));
        }

        $privateKey = '';
        if (!@openssl_pkey_export($resource, $privateKey, null, $options)) {
            throw new RuntimeException('Gagal mengekspor Private Key OpenSSL: ' . (openssl_error_string() ?: 'unknown error'));
        }

        $details = openssl_pkey_get_details($resource);
        $publicKey = (string) ($details['key'] ?? '');
        if ($publicKey === '') {
            throw new RuntimeException('Gagal mengekstrak Public Key OpenSSL.');
        }

        return [
            'private_key' => trim($privateKey),
            'public_key' => trim($publicKey),
            'public_key_base64' => base64_encode(trim($publicKey)),
        ];
    }

    public function signPayload(array $payload, string $privateKeyPem): string
    {
        $canonical = $this->canonicalizePayload($payload);
        $signature = '';

        $ok = @openssl_sign($canonical, $signature, $this->normalizePem($privateKeyPem), OPENSSL_ALGO_SHA256);
        if (!$ok) {
            throw new RuntimeException('Gagal menandatangani payload lisensi: ' . (openssl_error_string() ?: 'unknown error'));
        }

        return base64_encode($signature);
    }

    public function verifySignature(array $payload, string $signatureBase64, ?string $publicKeyOverride = null): bool
    {
        $publicKey = $this->resolvePublicKey($publicKeyOverride);
        if ($publicKey === '') {
            return false;
        }

        $rawSignature = base64_decode($signatureBase64, true);
        if ($rawSignature === false || $rawSignature === '') {
            return false;
        }

        $canonical = $this->canonicalizePayload($payload);
        $verified = @openssl_verify($canonical, $rawSignature, $publicKey, OPENSSL_ALGO_SHA256);

        return $verified === 1;
    }

    /**
     * Evaluasi status lisensi secara lokal (cepat < 1ms, tidak memanggil VPS).
     *
     * @return array{
     *     valid: bool,
     *     code: string,
     *     message: string,
     *     payload: array<string, mixed>|null,
     *     warning: bool,
     *     warning_message: string|null,
     *     days_remaining: int|null,
     *     in_grace_period: bool,
     *     fingerprint: string,
     *     domain: string,
     *     synced_at: string|null
     * }
     */
    public function evaluate(bool $fresh = false): array
    {
        if (!$this->isEnabled()) {
            return [
                'valid' => true,
                'code' => 'disabled',
                'message' => 'Penguncian lisensi instansi tidak aktif.',
                'payload' => null,
                'warning' => false,
                'warning_message' => null,
                'days_remaining' => null,
                'in_grace_period' => false,
                'fingerprint' => $this->getServerFingerprint(),
                'domain' => $this->getCurrentDomain(),
                'synced_at' => null,
            ];
        }

        $ttl = (int) config('license.cache_ttl_seconds', 300);
        if ($fresh || $ttl <= 0) {
            return $this->evaluateUncached();
        }

        return Cache::remember(self::CACHE_KEY, $ttl, fn () => $this->evaluateUncached());
    }

    /**
     * Sinkronisasi token lisensi terbaru dari VPS License Server Anda.
     * Jika VPS tidak dapat dihubungi, berkas token lokal yang ada TIDAK dihapus
     * agar masa tenggang offline (grace period) tetap melindungi operasional.
     *
     * @return array{ok: bool, code: string, message: string, evaluation?: array<string, mixed>}
     */
    public function syncWithServer(?string $licenseKey = null, ?string $serverUrl = null): array
    {
        $key = trim((string) ($licenseKey ?? config('license.key', '')));
        $url = rtrim(trim((string) ($serverUrl ?? config('license.server_url', ''))), '/');

        if ($key === '') {
            return [
                'ok' => false,
                'code' => 'missing_key',
                'message' => 'INSTANCE_LICENSE_KEY belum dikonfigurasi pada berkas .env.',
            ];
        }

        if ($url === '') {
            return [
                'ok' => false,
                'code' => 'missing_server_url',
                'message' => 'INSTANCE_LICENSE_SERVER_URL belum dikonfigurasi pada berkas .env.',
            ];
        }

        $endpoint = $url . '/api/v1/license/verify';
        $fingerprint = $this->getServerFingerprint();
        $domain = $this->getCurrentDomain();

        try {
            $response = Http::acceptJson()
                ->timeout((int) config('license.timeout_seconds', 8))
                ->post($endpoint, [
                    'license_key' => $key,
                    'fingerprint' => $fingerprint,
                    'domain' => $domain,
                    'app_name' => (string) config('app.name', 'VokaTrack'),
                    'php_version' => PHP_VERSION,
                ]);
        } catch (\Throwable $e) {
            Log::warning('Instance license sync gagal menghubungi VPS License Server.', [
                'endpoint' => $endpoint,
                'error' => $e->getMessage(),
            ]);

            return [
                'ok' => false,
                'code' => 'unreachable',
                'message' => 'Tidak dapat menghubungi License Server. Aplikasi tetap menggunakan token lokal selama masa tenggang.',
            ];
        }

        $body = $response->json();
        if (!is_array($body)) {
            return [
                'ok' => false,
                'code' => 'invalid_response',
                'message' => 'Respons dari License Server tidak valid (HTTP ' . $response->status() . ').',
            ];
        }

        // Jika server mengirimkan token bertanda tangan (baik active maupun suspended/expired),
        // verifikasi tanda tangannya lalu simpan agar status terbaru (misal suspend) segera berlaku.
        if (isset($body['payload'], $body['signature']) && is_array($body['payload']) && is_string($body['signature'])) {
            $install = $this->installSignedToken([
                'payload' => $body['payload'],
                'signature' => $body['signature'],
                'synced_at' => Carbon::now()->toIso8601String(),
            ]);

            if (!$install['ok']) {
                return $install;
            }

            $evaluation = $this->evaluate(fresh: true);

            return [
                'ok' => $evaluation['valid'],
                'code' => $evaluation['code'],
                'message' => $evaluation['valid']
                    ? 'Lisensi berhasil disinkronisasi dan aktif.'
                    : $evaluation['message'],
                'evaluation' => $evaluation,
            ];
        }

        return [
            'ok' => false,
            'code' => (string) ($body['code'] ?? 'server_rejected'),
            'message' => (string) ($body['message'] ?? 'Verifikasi lisensi ditolak oleh License Server.'),
        ];
    }

    /**
     * Memasang dokumen lisensi bertanda tangan ke storage lokal (bisa dari hasil sync
     * maupun berkas offline yang ditandatangani dari VPS Anda).
     *
     * @param  array{payload: array<string, mixed>, signature: string, synced_at?: string}  $document
     * @return array{ok: bool, code: string, message: string}
     */
    public function installSignedToken(array $document): array
    {
        if (!isset($document['payload'], $document['signature']) || !is_array($document['payload']) || !is_string($document['signature'])) {
            return [
                'ok' => false,
                'code' => 'invalid_document',
                'message' => 'Format dokumen lisensi tidak lengkap.',
            ];
        }

        if (!$this->verifySignature($document['payload'], $document['signature'])) {
            return [
                'ok' => false,
                'code' => 'invalid_signature',
                'message' => 'Tanda tangan digital lisensi tidak cocok dengan Public Key yang terpasang.',
            ];
        }

        $path = $this->storagePath();
        $directory = dirname($path);
        if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
            return [
                'ok' => false,
                'code' => 'storage_error',
                'message' => 'Gagal membuat direktori penyimpanan lisensi.',
            ];
        }

        $stored = [
            'payload' => $document['payload'],
            'signature' => $document['signature'],
            'synced_at' => (string) ($document['synced_at'] ?? Carbon::now()->toIso8601String()),
        ];

        $written = @file_put_contents(
            $path,
            json_encode($stored, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            LOCK_EX
        );

        if ($written === false) {
            return [
                'ok' => false,
                'code' => 'storage_error',
                'message' => 'Gagal menulis berkas lisensi lokal.',
            ];
        }

        $this->clearCache();

        return [
            'ok' => true,
            'code' => 'installed',
            'message' => 'Berkas lisensi berhasil disimpan.',
        ];
    }

    public function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public function storagePath(): string
    {
        return (string) config('license.storage_path', storage_path('app/license.lic'));
    }

    /**
     * @return array{
     *     valid: bool,
     *     code: string,
     *     message: string,
     *     payload: array<string, mixed>|null,
     *     warning: bool,
     *     warning_message: string|null,
     *     days_remaining: int|null,
     *     in_grace_period: bool,
     *     fingerprint: string,
     *     domain: string,
     *     synced_at: string|null
     * }
     */
    private function evaluateUncached(): array
    {
        $fingerprint = $this->getServerFingerprint();
        $domain = $this->getCurrentDomain();

        $baseFailure = static fn (string $code, string $message, ?array $payload = null, ?string $syncedAt = null): array => [
            'valid' => false,
            'code' => $code,
            'message' => $message,
            'payload' => $payload,
            'warning' => false,
            'warning_message' => null,
            'days_remaining' => null,
            'in_grace_period' => false,
            'fingerprint' => $fingerprint,
            'domain' => $domain,
            'synced_at' => $syncedAt,
        ];

        if ($this->resolvePublicKey() === '') {
            return $baseFailure(
                'missing_public_key',
                'Public Key lisensi belum dikonfigurasi pada server ini.'
            );
        }

        $path = $this->storagePath();
        if (!is_file($path)) {
            return $baseFailure(
                'missing_license',
                'Aplikasi ini belum memiliki berkas lisensi aktif. Jalankan aktivasi lisensi atau hubungi developer.'
            );
        }

        $raw = @file_get_contents($path);
        $document = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($document) || !isset($document['payload'], $document['signature']) || !is_array($document['payload']) || !is_string($document['signature'])) {
            return $baseFailure(
                'corrupted',
                'Berkas lisensi rusak atau tidak dapat dibaca. Silakan lakukan sinkronisasi ulang.'
            );
        }

        $payload = $document['payload'];
        $syncedAtRaw = isset($document['synced_at']) && is_string($document['synced_at']) ? $document['synced_at'] : null;

        if (!$this->verifySignature($payload, $document['signature'])) {
            return $baseFailure(
                'invalid_signature',
                'Tanda tangan digital lisensi tidak valid atau berkas telah dimodifikasi.',
                $payload,
                $syncedAtRaw
            );
        }

        $status = strtolower((string) ($payload['status'] ?? ''));
        if ($status !== 'active') {
            return $baseFailure(
                $status === 'suspended' ? 'suspended' : 'inactive',
                'Lisensi aplikasi untuk instansi ini sedang dinonaktifkan oleh penyedia layanan.',
                $payload,
                $syncedAtRaw
            );
        }

        $boundFingerprint = (string) ($payload['fingerprint'] ?? '');
        if ($boundFingerprint === '' || !hash_equals($boundFingerprint, $fingerprint)) {
            return $baseFailure(
                'fingerprint_mismatch',
                'Aplikasi terdeteksi berjalan pada server yang berbeda dari server berlisensi. Hubungi developer untuk verifikasi atau pemindahan server.',
                $payload,
                $syncedAtRaw
            );
        }

        if ((bool) config('license.bind_domain', true)) {
            $boundDomain = strtolower(trim((string) ($payload['domain'] ?? '')));
            if ($boundDomain !== '' && $boundDomain !== $domain) {
                return $baseFailure(
                    'domain_mismatch',
                    'Domain aplikasi (' . $domain . ') tidak cocok dengan domain berlisensi (' . $boundDomain . ').',
                    $payload,
                    $syncedAtRaw
                );
            }
        }

        $now = Carbon::now();
        $expiresAt = $this->parseDate($payload['expires_at'] ?? null);
        if ($expiresAt === null) {
            return $baseFailure(
                'corrupted',
                'Tanggal berakhir lisensi tidak valid.',
                $payload,
                $syncedAtRaw
            );
        }

        $graceDays = isset($payload['grace_days'])
            ? max(0, (int) $payload['grace_days'])
            : (int) config('license.grace_days', 7);

        $warningDays = (int) config('license.warning_days', 7);

        // Cek batas offline sync (berdasarkan issued_at dari server yang tertandatangani,
        // sehingga mengubah synced_at secara manual di disk tidak bisa mengakali offline limit).
        $issuedAt = $this->parseDate($payload['issued_at'] ?? null);
        if ($issuedAt !== null && $graceDays > 0) {
            $maxOfflineUntil = $issuedAt->copy()->addDays($graceDays + 1);
            if ($now->greaterThan($maxOfflineUntil)) {
                return $baseFailure(
                    'sync_expired',
                    'Masa tenggang sinkronisasi offline telah habis. Sambungkan server ke internet lalu klik "Cek Ulang Lisensi".',
                    $payload,
                    $syncedAtRaw
                );
            }
        }

        // Hitung sisa hari terhadap expires_at
        $daysRemaining = (int) $now->copy()->startOfDay()->diffInDays($expiresAt->copy()->startOfDay(), false);

        if ($now->greaterThan($expiresAt)) {
            $graceUntil = $expiresAt->copy()->addDays($graceDays);
            if ($graceDays > 0 && $now->lessThanOrEqualTo($graceUntil)) {
                $graceLeft = max(1, (int) ceil($now->diffInSeconds($graceUntil) / 86400));

                return [
                    'valid' => true,
                    'code' => 'grace_period',
                    'message' => 'Lisensi telah berakhir dan sedang berada dalam masa tenggang.',
                    'payload' => $payload,
                    'warning' => true,
                    'warning_message' => "Masa aktif lisensi telah berakhir pada {$expiresAt->format('d M Y')}. Aplikasi masih dapat beroperasi dalam masa tenggang ({$graceLeft} hari tersisa). Segera hubungi developer untuk perpanjangan.",
                    'days_remaining' => 0,
                    'in_grace_period' => true,
                    'fingerprint' => $fingerprint,
                    'domain' => $domain,
                    'synced_at' => $syncedAtRaw,
                ];
            }

            return $baseFailure(
                'expired',
                "Masa aktif lisensi berakhir pada {$expiresAt->format('d M Y')}. Silakan hubungi developer untuk perpanjangan lisensi.",
                $payload,
                $syncedAtRaw
            );
        }

        $warning = $daysRemaining <= $warningDays;
        $warningMessage = null;
        if ($warning) {
            $sisaLabel = $daysRemaining <= 0 ? 'hari ini' : "dalam {$daysRemaining} hari ({$expiresAt->format('d M Y')})";
            $warningMessage = "Masa aktif lisensi aplikasi akan berakhir {$sisaLabel}. Segera hubungi developer untuk perpanjangan agar operasional tidak terhenti.";
        }

        return [
            'valid' => true,
            'code' => 'active',
            'message' => 'Lisensi aktif.',
            'payload' => $payload,
            'warning' => $warning,
            'warning_message' => $warningMessage,
            'days_remaining' => max(0, $daysRemaining),
            'in_grace_period' => false,
            'fingerprint' => $fingerprint,
            'domain' => $domain,
            'synced_at' => $syncedAtRaw,
        ];
    }

    private function canonicalizePayload(array $payload): string
    {
        $sorted = $this->recursiveKeySort($payload);

        return (string) json_encode($sorted, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function recursiveKeySort(array $data): array
    {
        if (!array_is_list($data)) {
            ksort($data);
        }

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->recursiveKeySort($value);
            }
        }

        return $data;
    }

    private function resolvePublicKey(?string $override = null): string
    {
        if ($override !== null && trim($override) !== '') {
            return $this->normalizePem($override);
        }

        if (self::EMBEDDED_PUBLIC_KEY !== '') {
            return $this->normalizePem(self::EMBEDDED_PUBLIC_KEY);
        }

        $configured = trim((string) config('license.public_key', ''));
        if ($configured === '') {
            return '';
        }

        return $this->normalizePem($configured);
    }

    private function normalizePem(string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return '';
        }

        // Jika format PEM menggunakan literal "\n" dari .env
        if (str_contains($trimmed, '-----BEGIN')) {
            return str_replace('\n', "\n", $trimmed);
        }

        // Jika disimpan sebagai Base64 dari PEM di .env (satu baris rapi)
        $decoded = base64_decode($trimmed, true);
        if ($decoded !== false && str_contains($decoded, '-----BEGIN')) {
            return trim($decoded);
        }

        return $trimmed;
    }

    private function readMachineIdSafely(): ?string
    {
        foreach (['/etc/machine-id', '/var/lib/dbus/machine-id'] as $path) {
            if (@is_readable($path)) {
                $content = @file_get_contents($path);
                if (is_string($content) && trim($content) !== '') {
                    return trim($content);
                }
            }
        }

        return null;
    }

    private function resolveOpenSslConfigPath(): ?string
    {
        $candidates = array_filter([
            getenv('OPENSSL_CONF') ?: null,
            'C:/xampp/apache/conf/openssl.cnf',
            'C:/xampp/php/extras/ssl/openssl.cnf',
            'C:/laragon/bin/apache/conf/openssl.cnf',
            '/etc/ssl/openssl.cnf',
            '/usr/lib/ssl/openssl.cnf',
        ]);

        foreach ($candidates as $path) {
            if (is_string($path) && @is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    private function parseDate(mixed $value): ?CarbonInterface
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
