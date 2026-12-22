<?php

declare(strict_types=1);

require_once __DIR__.'/../src/EnvLoader.php';
require_once __DIR__.'/../src/LicenseSigner.php';
require_once __DIR__.'/../src/LicenseDatabase.php';

use VokaTrack\LicenseServer\EnvLoader;
use VokaTrack\LicenseServer\LicenseDatabase;

$baseDir = dirname(__DIR__);
$env = EnvLoader::load($baseDir.'/.env');

$sqlitePath = EnvLoader::resolvePath($baseDir, EnvLoader::get($env, 'SQLITE_PATH', 'storage/licenses.sqlite'));
$privateKeyPath = EnvLoader::resolvePath($baseDir, EnvLoader::get($env, 'PRIVATE_KEY_PATH', 'storage/private.pem'));
$adminUser = EnvLoader::get($env, 'ADMIN_USER', 'admin');
$adminPassword = EnvLoader::get($env, 'ADMIN_PASSWORD', '');

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = rtrim($path, '/') ?: '/';

function jsonResponse(int $status, array $data): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function e(mixed $val): string
{
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
}

function resolveClientIp(array $env): string
{
    $remoteAddr = trim((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'));
    $trustedProxy = trim(EnvLoader::get($env, 'TRUSTED_PROXY_IP', ''));

    if ($trustedProxy !== '' && $remoteAddr !== '' && hash_equals($trustedProxy, $remoteAddr)) {
        $forwarded = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
        if ($forwarded !== '') {
            $first = trim(explode(',', $forwarded)[0]);
            if (filter_var($first, FILTER_VALIDATE_IP) !== false) {
                return $first;
            }
        }
    }

    return filter_var($remoteAddr, FILTER_VALIDATE_IP) !== false ? $remoteAddr : '0.0.0.0';
}

function parseStrictExpiryDate(string $value): ?string
{
    $trimmed = trim($value);
    if ($trimmed === '') {
        return null;
    }

    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed);
    if ($dt === false || $dt->format('Y-m-d') !== $trimmed) {
        return null;
    }

    return $trimmed.'T23:59:59+07:00';
}

// 1. Health check
if ($method === 'GET' && $path === '/health') {
    jsonResponse(200, ['status' => 'ok', 'service' => 'vokatrack-license-server', 'time' => gmdate('c')]);
}

$clientIp = resolveClientIp($env);

// 2. API Verifikasi Lisensi (dipanggil oleh VokaTrack di server sekolah)
if ($method === 'POST' && $path === '/api/v1/license/verify') {
    if (! is_file($privateKeyPath)) {
        jsonResponse(500, [
            'ok' => false,
            'code' => 'server_not_initialized',
            'message' => 'Private Key belum dibuat di License Server (jalankan: php cli.php keygen).',
        ]);
    }

    try {
        $db = new LicenseDatabase($sqlitePath);
        if (! $db->consumeRateLimit('api_verify', $clientIp, 60, 60)) {
            header('Retry-After: 60');
            jsonResponse(429, [
                'ok' => false,
                'code' => 'rate_limited',
                'message' => 'Terlalu banyak permintaan verifikasi lisensi. Coba lagi dalam 1 menit.',
            ]);
        }

        $rawBody = file_get_contents('php://input') ?: '';
        $input = json_decode($rawBody, true);
        if (! is_array($input)) {
            $input = $_POST;
        }

        $privateKeyPem = (string) file_get_contents($privateKeyPath);
        $result = $db->verifyRequest(
            (string) ($input['license_key'] ?? ''),
            (string) ($input['fingerprint'] ?? ''),
            (string) ($input['domain'] ?? ''),
            $clientIp,
            $privateKeyPem,
            (string) ($input['nonce'] ?? '')
        );
        jsonResponse($result['http_status'], $result['body']);
    } catch (Throwable $ex) {
        jsonResponse(500, [
            'ok' => false,
            'code' => 'server_error',
            'message' => 'Terjadi kesalahan internal pada License Server.',
        ]);
    }
}

// 3. Panel Admin Sederhana (HTTP Basic Auth)
if ($path === '/' || str_starts_with($path, '/admin')) {
    if ($adminPassword === '') {
        http_response_code(503);
        echo '<h3>ADMIN_PASSWORD belum diatur pada berkas .env License Server.</h3>';
        exit;
    }

    $db = new LicenseDatabase($sqlitePath);

    if ($db->isRateLimited('admin_auth_fail', $clientIp, 10, 900)) {
        header('Retry-After: 900');
        http_response_code(429);
        echo 'Terlalu banyak percobaan login gagal. Silakan coba lagi setelah 15 menit.';
        exit;
    }

    $providedUser = (string) ($_SERVER['PHP_AUTH_USER'] ?? '');
    $providedPass = (string) ($_SERVER['PHP_AUTH_PW'] ?? '');

    if ($providedUser === '' && $providedPass === '') {
        $authHeader = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if (stripos($authHeader, 'Basic ') === 0) {
            $decoded = base64_decode(substr($authHeader, 6), true);
            if (is_string($decoded) && str_contains($decoded, ':')) {
                [$providedUser, $providedPass] = explode(':', $decoded, 2);
            }
        }
    }

    if (! hash_equals($adminUser, $providedUser) || ! hash_equals($adminPassword, $providedPass)) {
        if ($providedUser !== '' || $providedPass !== '') {
            $db->consumeRateLimit('admin_auth_fail', $clientIp, 10, 900);
        }
        header('WWW-Authenticate: Basic realm="VokaTrack License Server Admin"');
        http_response_code(401);
        echo 'Akses ditolak. Silakan masukkan kredensial Admin License Server.';
        exit;
    }

    $db->clearRateLimit('admin_auth_fail', $clientIp);

    $isHttps = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Strict',
        'cookie_secure' => $isHttps,
        'use_strict_mode' => true,
    ]);
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
    }
    $csrf = (string) $_SESSION['csrf_token'];

    $flash = null;
    $flashError = null;

    if ($method === 'POST') {
        $token = (string) ($_POST['_csrf'] ?? '');
        if (! hash_equals($csrf, $token)) {
            http_response_code(419);
            echo 'CSRF token tidak valid. Muat ulang halaman.';
            exit;
        }

        $action = (string) ($_POST['action'] ?? '');
        $id = (int) ($_POST['id'] ?? 0);

        if ($action === 'create') {
            $schoolName = trim((string) ($_POST['school_name'] ?? ''));
            $npsn = trim((string) ($_POST['npsn'] ?? ''));
            $expiresDate = trim((string) ($_POST['expires_at'] ?? ''));
            $graceDays = max(0, (int) ($_POST['grace_days'] ?? 7));
            $notes = trim((string) ($_POST['notes'] ?? ''));

            $isoExpiry = parseStrictExpiryDate($expiresDate);
            if ($schoolName === '') {
                $flashError = 'Nama sekolah wajib diisi.';
            } elseif ($isoExpiry === null) {
                $flashError = 'Format tanggal masa berlaku tidak valid (gunakan YYYY-MM-DD).';
            } else {
                $created = $db->create($schoolName, $npsn, $isoExpiry, $graceDays, $notes);
                $flash = 'Lisensi baru berhasil dibuat: '.($created['license_key'] ?? '');
            }
        } elseif ($action === 'toggle_status' && $id > 0) {
            $row = $db->findById($id);
            if ($row) {
                $next = $row['status'] === 'active' ? 'suspended' : 'active';
                $db->updateStatus($id, $next);
                $flash = "Status lisensi {$row['license_key']} diubah menjadi ".strtoupper($next).'.';
            }
        } elseif ($action === 'extend' && $id > 0) {
            $row = $db->findById($id);
            $newExpiry = trim((string) ($_POST['new_expires_at'] ?? ''));
            $isoExpiry = parseStrictExpiryDate($newExpiry);
            if ($row && $isoExpiry === null) {
                $flashError = 'Format tanggal perpanjangan tidak valid (gunakan YYYY-MM-DD).';
            } elseif ($row && $isoExpiry !== null) {
                $db->updateExpiry($id, $isoExpiry);
                $flash = "Masa berlaku {$row['license_key']} diperbarui hingga {$newExpiry}.";
            }
        } elseif ($action === 'reset_binding' && $id > 0) {
            $row = $db->findById($id);
            if ($row) {
                $db->resetBinding($id);
                $flash = "Binding server untuk {$row['license_key']} telah di-reset. Server baru kini dapat melakukan aktivasi.";
            }
        }
    }

    $licenses = $db->all();
    $hasPrivateKey = is_file($privateKeyPath);
    $defaultExpiry = date('Y-m-d', strtotime('+1 year'));

    header('Content-Type: text/html; charset=utf-8');
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>VokaTrack License Server</title>
        <style>
            * { box-sizing: border-box; }
            body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #0b2b25; color: #e2e8f0; margin: 0; padding: 24px; }
            .wrap { max-width: 1180px; margin: 0 auto; }
            .header { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px; }
            h1 { margin: 0; font-size: 22px; color: #fff; }
            .pill { padding: 5px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; }
            .pill-ok { background: rgba(198,242,107,0.18); color: #c6f26b; border: 1px solid rgba(198,242,107,0.4); }
            .pill-err { background: rgba(244,63,94,0.2); color: #fda4af; border: 1px solid rgba(244,63,94,0.4); }
            .card { background: rgba(15,23,42,0.85); border: 1px solid rgba(148,163,184,0.2); border-radius: 16px; padding: 20px; margin-bottom: 20px; }
            .flash { background: rgba(16,185,129,0.2); border: 1px solid rgba(16,185,129,0.5); color: #a7f3d0; padding: 12px 16px; border-radius: 12px; margin-bottom: 16px; font-size: 13px; }
            .flash-err { background: rgba(244,63,94,0.2); border: 1px solid rgba(244,63,94,0.5); color: #fecdd3; padding: 12px 16px; border-radius: 12px; margin-bottom: 16px; font-size: 13px; }
            .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; align-items: end; }
            label { display: block; font-size: 11px; text-transform: uppercase; letter-spacing: 0.05em; color: #94a3b8; margin-bottom: 5px; font-weight: 700; }
            input { width: 100%; padding: 9px 11px; border-radius: 8px; border: 1px solid rgba(148,163,184,0.3); background: #020617; color: #f8fafc; font-size: 13px; }
            button { cursor: pointer; border: none; border-radius: 8px; padding: 9px 14px; font-weight: 700; font-size: 12px; }
            .btn-lime { background: #c6f26b; color: #0b2b25; }
            .btn-warn { background: #f59e0b; color: #0f172a; }
            .btn-danger { background: #e11d48; color: #fff; }
            .btn-ghost { background: rgba(148,163,184,0.18); color: #e2e8f0; }
            table { width: 100%; border-collapse: collapse; font-size: 12px; }
            th, td { padding: 10px; border-bottom: 1px solid rgba(148,163,184,0.15); text-align: left; vertical-align: top; }
            th { color: #94a3b8; font-size: 11px; text-transform: uppercase; }
            code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; background: rgba(2,6,23,0.7); padding: 2px 6px; border-radius: 5px; color: #c6f26b; }
            .mismatch { color: #fda4af; font-size: 11px; margin-top: 4px; }
            .inline-form { display: inline-flex; gap: 6px; align-items: center; margin: 2px 0; }
            .table-wrap { overflow-x: auto; }
        </style>
    </head>
    <body>
    <div class="wrap">
        <div class="header">
            <h1>VokaTrack License Server</h1>
            <span class="pill <?= $hasPrivateKey ? 'pill-ok' : 'pill-err' ?>">
                <?= $hasPrivateKey ? 'ECDSA Private Key Siap' : 'Private Key Belum Dibuat (Jalankan: php cli.php keygen)' ?>
            </span>
        </div>

        <?php if ($flash) { ?>
            <div class="flash"><?= e($flash) ?></div>
        <?php } ?>
        <?php if ($flashError) { ?>
            <div class="flash-err"><?= e($flashError) ?></div>
        <?php } ?>

        <div class="card">
            <h2 style="margin:0 0 14px;font-size:15px;color:#fff;">Terbitkan Lisensi Sekolah Baru</h2>
            <form method="POST" class="form-grid">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="create">
                <div>
                    <label>Nama Sekolah</label>
                    <input type="text" name="school_name" required placeholder="SMKN 1 Contoh">
                </div>
                <div>
                    <label>NPSN</label>
                    <input type="text" name="npsn" placeholder="20201234">
                </div>
                <div>
                    <label>Berlaku Hingga</label>
                    <input type="date" name="expires_at" required value="<?= e($defaultExpiry) ?>">
                </div>
                <div>
                    <label>Grace Days (Offline)</label>
                    <input type="number" name="grace_days" min="0" max="60" value="7">
                </div>
                <div>
                    <label>Catatan</label>
                    <input type="text" name="notes" placeholder="Kontrak TA 2026/2027">
                </div>
                <div>
                    <button type="submit" class="btn-lime" style="width:100%;">+ Buat Lisensi</button>
                </div>
            </form>
        </div>

        <div class="card">
            <h2 style="margin:0 0 14px;font-size:15px;color:#fff;">Daftar Lisensi Instansi (<?= count($licenses) ?>)</h2>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>License Key & Sekolah</th>
                            <th>Status & Masa Berlaku</th>
                            <th>Server Terikat (Binding)</th>
                            <th>Aktivitas & Alert</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($licenses)) { ?>
                        <tr><td colspan="5" style="color:#94a3b8;text-align:center;padding:24px;">Belum ada lisensi yang diterbitkan.</td></tr>
                    <?php } else { ?>
                        <?php foreach ($licenses as $lic) { ?>
                            <?php $isActive = $lic['status'] === 'active'; ?>
                            <tr>
                                <td>
                                    <code><?= e($lic['license_key']) ?></code><br>
                                    <strong><?= e($lic['school_name']) ?></strong>
                                    <?php if (! empty($lic['npsn'])) { ?>
                                        <span style="color:#94a3b8;">(NPSN: <?= e($lic['npsn']) ?>)</span>
                                    <?php } ?>
                                    <?php if (! empty($lic['notes'])) { ?>
                                        <div style="color:#94a3b8;font-size:11px;margin-top:2px;"><?= e($lic['notes']) ?></div>
                                    <?php } ?>
                                </td>
                                <td>
                                    <span class="pill <?= $isActive ? 'pill-ok' : 'pill-err' ?>"><?= strtoupper(e($lic['status'])) ?></span>
                                    <div style="margin-top:6px;">Exp: <strong><?= e(substr((string) $lic['expires_at'], 0, 10)) ?></strong></div>
                                    <div style="color:#94a3b8;font-size:11px;">Grace: <?= (int) $lic['grace_days'] ?> hari</div>
                                </td>
                                <td>
                                    <?php if (! empty($lic['bound_fingerprint'])) { ?>
                                        <div>Domain: <strong><?= e($lic['bound_domain'] ?: '-') ?></strong></div>
                                        <div style="color:#94a3b8;font-size:11px;" title="<?= e($lic['bound_fingerprint']) ?>">
                                            FP: <code><?= e(substr((string) $lic['bound_fingerprint'], 0, 16)) ?>...</code>
                                        </div>
                                    <?php } else { ?>
                                        <span style="color:#94a3b8;">Belum terikat (menunggu aktivasi pertama)</span>
                                    <?php } ?>
                                </td>
                                <td>
                                    <div>Sync: <strong><?= (int) $lic['check_count'] ?>x</strong></div>
                                    <div style="color:#94a3b8;font-size:11px;">Last: <?= e($lic['last_seen_at'] ? substr((string) $lic['last_seen_at'], 0, 19) : '-') ?></div>
                                    <div style="color:#94a3b8;font-size:11px;">IP: <?= e($lic['last_ip'] ?: '-') ?></div>
                                    <?php if (! empty($lic['last_mismatch_at'])) { ?>
                                        <div class="mismatch">
                                            ⚠ Percobaan server asing:<br>
                                            <?= e(substr((string) $lic['last_mismatch_at'], 0, 19)) ?> (<?= e($lic['last_mismatch_domain'] ?: '-') ?> / <?= e($lic['last_mismatch_ip'] ?: '-') ?>)
                                        </div>
                                    <?php } ?>
                                </td>
                                <td>
                                    <form method="POST" class="inline-form">
                                        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                        <input type="hidden" name="action" value="extend">
                                        <input type="hidden" name="id" value="<?= (int) $lic['id'] ?>">
                                        <input type="date" name="new_expires_at" value="<?= e(substr((string) $lic['expires_at'], 0, 10)) ?>" style="width:130px;padding:5px 7px;font-size:11px;">
                                        <button type="submit" class="btn-lime">Perpanjang</button>
                                    </form>
                                    <div style="margin-top:6px;display:flex;gap:6px;flex-wrap:wrap;">
                                        <form method="POST" class="inline-form" onsubmit="return confirm('Ubah status lisensi ini?');">
                                            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                            <input type="hidden" name="action" value="toggle_status">
                                            <input type="hidden" name="id" value="<?= (int) $lic['id'] ?>">
                                            <button type="submit" class="<?= $isActive ? 'btn-danger' : 'btn-lime' ?>">
                                                <?= $isActive ? 'Suspend' : 'Aktifkan' ?>
                                            </button>
                                        </form>
                                        <form method="POST" class="inline-form" onsubmit="return confirm('Reset binding server? Hanya lakukan jika sekolah resmi pindah server.');">
                                            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                            <input type="hidden" name="action" value="reset_binding">
                                            <input type="hidden" name="id" value="<?= (int) $lic['id'] ?>">
                                            <button type="submit" class="btn-ghost">Reset Binding</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php } ?>
                    <?php } ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    </body>
    </html>
    <?php
    exit;
}

jsonResponse(404, ['ok' => false, 'code' => 'not_found', 'message' => 'Endpoint tidak ditemukan.']);
