<?php

declare(strict_types=1);

namespace VokaTrack\LicenseServer;

use PDO;
use RuntimeException;
use Throwable;

final class LicenseDatabase
{
    private PDO $pdo;

    public function __construct(string $sqlitePath)
    {
        $dir = dirname($sqlitePath);
        if (! is_dir($dir) && ! @mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException("Gagal membuat direktori storage: {$dir}");
        }

        $this->pdo = new PDO('sqlite:'.$sqlitePath);
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo->exec('PRAGMA journal_mode = WAL;');
        $this->pdo->exec('PRAGMA busy_timeout = 5000;');
        $this->migrate();
    }

    private function migrate(): void
    {
        $this->pdo->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS instance_licenses (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                license_key TEXT NOT NULL UNIQUE,
                school_name TEXT NOT NULL,
                npsn TEXT NOT NULL DEFAULT '',
                bound_fingerprint TEXT DEFAULT NULL,
                bound_domain TEXT DEFAULT NULL,
                status TEXT NOT NULL DEFAULT 'active',
                expires_at TEXT NOT NULL,
                grace_days INTEGER NOT NULL DEFAULT 7,
                notes TEXT NOT NULL DEFAULT '',
                check_count INTEGER NOT NULL DEFAULT 0,
                last_seen_at TEXT DEFAULT NULL,
                last_ip TEXT DEFAULT NULL,
                last_mismatch_at TEXT DEFAULT NULL,
                last_mismatch_ip TEXT DEFAULT NULL,
                last_mismatch_domain TEXT DEFAULT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            );

            CREATE TABLE IF NOT EXISTS rate_limits (
                bucket TEXT NOT NULL,
                ip TEXT NOT NULL,
                attempts INTEGER NOT NULL DEFAULT 0,
                window_start INTEGER NOT NULL,
                PRIMARY KEY (bucket, ip)
            );
        SQL);
    }

    public function generateLicenseKey(): string
    {
        $chunks = [];
        for ($i = 0; $i < 4; $i++) {
            $chunks[] = strtoupper(bin2hex(random_bytes(4)));
        }

        return 'VKT-'.implode('-', $chunks);
    }

    public function isRateLimited(string $bucket, string $ip, int $maxAttempts, int $windowSeconds): bool
    {
        $stmt = $this->pdo->prepare('SELECT attempts, window_start FROM rate_limits WHERE bucket = :bucket AND ip = :ip LIMIT 1');
        $stmt->execute([':bucket' => $bucket, ':ip' => $ip]);
        $row = $stmt->fetch();
        if (! is_array($row)) {
            return false;
        }

        $now = time();
        if (($now - (int) $row['window_start']) >= $windowSeconds) {
            return false;
        }

        return (int) $row['attempts'] >= $maxAttempts;
    }

    /**
     * Tambah hit rate-limit secara atomik; mengembalikan true bila masih diizinkan, false bila melebihi batas.
     */
    public function consumeRateLimit(string $bucket, string $ip, int $maxAttempts, int $windowSeconds): bool
    {
        $now = time();
        $this->pdo->exec('BEGIN IMMEDIATE');
        try {
            $stmt = $this->pdo->prepare('SELECT attempts, window_start FROM rate_limits WHERE bucket = :bucket AND ip = :ip LIMIT 1');
            $stmt->execute([':bucket' => $bucket, ':ip' => $ip]);
            $row = $stmt->fetch();

            if (! is_array($row) || ($now - (int) $row['window_start']) >= $windowSeconds) {
                $upsert = $this->pdo->prepare(<<<'SQL'
                    INSERT INTO rate_limits (bucket, ip, attempts, window_start)
                    VALUES (:bucket, :ip, 1, :ws)
                    ON CONFLICT(bucket, ip) DO UPDATE SET attempts = 1, window_start = :ws
                SQL);
                $upsert->execute([':bucket' => $bucket, ':ip' => $ip, ':ws' => $now]);
                $this->pdo->exec('COMMIT');

                return true;
            }

            $nextAttempts = (int) $row['attempts'] + 1;
            $update = $this->pdo->prepare('UPDATE rate_limits SET attempts = :attempts WHERE bucket = :bucket AND ip = :ip');
            $update->execute([':attempts' => $nextAttempts, ':bucket' => $bucket, ':ip' => $ip]);
            $this->pdo->exec('COMMIT');

            return $nextAttempts <= $maxAttempts;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->exec('ROLLBACK');
            }
            throw $e;
        }
    }

    public function clearRateLimit(string $bucket, string $ip): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM rate_limits WHERE bucket = :bucket AND ip = :ip');
        $stmt->execute([':bucket' => $bucket, ':ip' => $ip]);
    }

    /** @return array<string, mixed> */
    public function create(
        string $schoolName,
        string $npsn,
        string $expiresAt,
        int $graceDays = 7,
        string $notes = '',
        ?string $customKey = null
    ): array {
        $key = $customKey !== null && trim($customKey) !== ''
            ? strtoupper(trim($customKey))
            : $this->generateLicenseKey();

        $now = gmdate('c');
        $stmt = $this->pdo->prepare(<<<'SQL'
            INSERT INTO instance_licenses (
                license_key, school_name, npsn, status, expires_at, grace_days, notes, created_at, updated_at
            ) VALUES (
                :license_key, :school_name, :npsn, 'active', :expires_at, :grace_days, :notes, :created_at, :updated_at
            )
        SQL);

        $stmt->execute([
            ':license_key' => $key,
            ':school_name' => trim($schoolName),
            ':npsn' => trim($npsn),
            ':expires_at' => $expiresAt,
            ':grace_days' => max(0, $graceDays),
            ':notes' => trim($notes),
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);

        return $this->findByKey($key) ?? [];
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        $stmt = $this->pdo->query('SELECT * FROM instance_licenses ORDER BY id DESC');

        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function findByKey(string $licenseKey): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM instance_licenses WHERE license_key = :key LIMIT 1');
        $stmt->execute([':key' => strtoupper(trim($licenseKey))]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM instance_licenses WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    public function bindServer(int $id, string $fingerprint, string $domain): bool
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            UPDATE instance_licenses
            SET bound_fingerprint = :fp, bound_domain = :domain, updated_at = :now
            WHERE id = :id AND (bound_fingerprint IS NULL OR bound_fingerprint = '')
        SQL);

        $stmt->execute([
            ':fp' => $fingerprint,
            ':domain' => strtolower(trim($domain)),
            ':now' => gmdate('c'),
            ':id' => $id,
        ]);

        return $stmt->rowCount() === 1;
    }

    public function recordCheck(int $id, string $ip): void
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            UPDATE instance_licenses
            SET check_count = check_count + 1, last_seen_at = :now, last_ip = :ip, updated_at = :now
            WHERE id = :id
        SQL);

        $stmt->execute([
            ':now' => gmdate('c'),
            ':ip' => $ip,
            ':id' => $id,
        ]);
    }

    public function recordMismatch(int $id, string $ip, string $domain): void
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            UPDATE instance_licenses
            SET last_mismatch_at = :now, last_mismatch_ip = :ip, last_mismatch_domain = :domain, updated_at = :now
            WHERE id = :id
        SQL);

        $stmt->execute([
            ':now' => gmdate('c'),
            ':ip' => $ip,
            ':domain' => strtolower(trim($domain)),
            ':id' => $id,
        ]);
    }

    public function updateStatus(int $id, string $status): void
    {
        $normalized = $status === 'suspended' ? 'suspended' : 'active';
        $stmt = $this->pdo->prepare('UPDATE instance_licenses SET status = :status, updated_at = :now WHERE id = :id');
        $stmt->execute([':status' => $normalized, ':now' => gmdate('c'), ':id' => $id]);
    }

    public function updateExpiry(int $id, string $expiresAt): void
    {
        $stmt = $this->pdo->prepare('UPDATE instance_licenses SET expires_at = :exp, updated_at = :now WHERE id = :id');
        $stmt->execute([':exp' => $expiresAt, ':now' => gmdate('c'), ':id' => $id]);
    }

    public function resetBinding(int $id): void
    {
        $stmt = $this->pdo->prepare(<<<'SQL'
            UPDATE instance_licenses
            SET bound_fingerprint = NULL, bound_domain = NULL, updated_at = :now
            WHERE id = :id
        SQL);
        $stmt->execute([':now' => gmdate('c'), ':id' => $id]);
    }

    /**
     * Memverifikasi permintaan dari server sekolah dan mengembalikan respons API
     * (dengan payload tertandatangani jika valid/terikat ke server yang sah).
     *
     * @return array{http_status: int, body: array<string, mixed>}
     */
    public function verifyRequest(
        string $licenseKey,
        string $fingerprint,
        string $domain,
        string $clientIp,
        string $privateKeyPem,
        string $nonce = ''
    ): array {
        $key = strtoupper(trim($licenseKey));
        $fp = trim($fingerprint);
        $dom = strtolower(trim($domain));
        $cleanNonce = trim($nonce);

        if ($key === '' || $fp === '' || $dom === '' || preg_match('/^[a-z0-9.-]+$/i', $dom) !== 1) {
            return [
                'http_status' => 422,
                'body' => [
                    'ok' => false,
                    'code' => 'invalid_request',
                    'message' => 'Parameter license_key, fingerprint, dan domain yang valid wajib diisi.',
                ],
            ];
        }

        $row = $this->findByKey($key);
        if ($row === null) {
            return [
                'http_status' => 404,
                'body' => [
                    'ok' => false,
                    'code' => 'not_found',
                    'message' => 'License key tidak terdaftar pada License Server.',
                ],
            ];
        }

        if ($row['status'] !== 'active') {
            return [
                'http_status' => 403,
                'body' => [
                    'ok' => false,
                    'code' => 'suspended',
                    'message' => 'Lisensi sedang dinonaktifkan dan tidak dapat digunakan.',
                ],
            ];
        }

        if (! empty($row['expires_at']) && strtotime((string) $row['expires_at']) < time()) {
            return [
                'http_status' => 403,
                'body' => [
                    'ok' => false,
                    'code' => 'expired',
                    'message' => 'Masa berlaku lisensi telah berakhir.',
                ],
            ];
        }

        $id = (int) $row['id'];
        $boundFp = (string) ($row['bound_fingerprint'] ?? '');
        $boundDomain = strtolower(trim((string) ($row['bound_domain'] ?? '')));

        if ($boundFp === '') {
            $this->pdo->exec('BEGIN IMMEDIATE');
            try {
                $fresh = $this->findById($id);
                $freshFp = (string) ($fresh['bound_fingerprint'] ?? '');
                if ($freshFp === '') {
                    $bound = $this->bindServer($id, $fp, $dom);
                    if (! $bound) {
                        $this->pdo->exec('ROLLBACK');
                        $this->recordMismatch($id, $clientIp, $dom);

                        return [
                            'http_status' => 403,
                            'body' => [
                                'ok' => false,
                                'code' => 'fingerprint_mismatch',
                                'message' => 'Lisensi baru saja terikat ke server lain secara bersamaan.',
                            ],
                        ];
                    }
                    $this->pdo->exec('COMMIT');
                    $boundFp = $fp;
                    $boundDomain = $dom;
                } else {
                    $this->pdo->exec('COMMIT');
                    $boundFp = $freshFp;
                    $boundDomain = strtolower(trim((string) ($fresh['bound_domain'] ?? '')));
                    if (! hash_equals($boundFp, $fp)) {
                        $this->recordMismatch($id, $clientIp, $dom);

                        return [
                            'http_status' => 403,
                            'body' => [
                                'ok' => false,
                                'code' => 'fingerprint_mismatch',
                                'message' => 'Lisensi ini sudah terikat pada server lain. Hubungi developer untuk Reset Binding jika server resmi dipindahkan.',
                            ],
                        ];
                    }
                    if ($boundDomain !== '' && $boundDomain !== $dom) {
                        $this->recordMismatch($id, $clientIp, $dom);

                        return [
                            'http_status' => 403,
                            'body' => [
                                'ok' => false,
                                'code' => 'domain_mismatch',
                                'message' => 'Domain server tidak cocok dengan domain yang terikat pada lisensi ini.',
                            ],
                        ];
                    }
                }
            } catch (Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->exec('ROLLBACK');
                }
                throw $e;
            }
        } else {
            if (! hash_equals($boundFp, $fp)) {
                $this->recordMismatch($id, $clientIp, $dom);

                return [
                    'http_status' => 403,
                    'body' => [
                        'ok' => false,
                        'code' => 'fingerprint_mismatch',
                        'message' => 'Lisensi ini sudah terikat pada server lain. Hubungi developer untuk Reset Binding jika server resmi dipindahkan.',
                    ],
                ];
            }

            if ($boundDomain !== '' && $boundDomain !== $dom) {
                $this->recordMismatch($id, $clientIp, $dom);

                return [
                    'http_status' => 403,
                    'body' => [
                        'ok' => false,
                        'code' => 'domain_mismatch',
                        'message' => 'Domain server tidak cocok dengan domain yang terikat pada lisensi ini.',
                    ],
                ];
            }
        }

        $this->recordCheck($id, $clientIp);

        $payload = [
            'license_key' => (string) $row['license_key'],
            'school_name' => (string) $row['school_name'],
            'npsn' => (string) $row['npsn'],
            'fingerprint' => $boundFp,
            'domain' => $boundDomain,
            'status' => (string) $row['status'],
            'expires_at' => (string) $row['expires_at'],
            'grace_days' => (int) $row['grace_days'],
            'issued_at' => gmdate('c'),
        ];

        if ($cleanNonce !== '') {
            $payload['nonce'] = $cleanNonce;
        }

        $signature = LicenseSigner::sign($payload, $privateKeyPem);

        return [
            'http_status' => 200,
            'body' => [
                'ok' => true,
                'payload' => $payload,
                'signature' => $signature,
            ],
        ];
    }
}
