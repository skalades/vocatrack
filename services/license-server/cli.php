<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("Hanya dapat dijalankan melalui CLI.\n");
}

require_once __DIR__ . '/src/EnvLoader.php';
require_once __DIR__ . '/src/LicenseSigner.php';
require_once __DIR__ . '/src/LicenseDatabase.php';

use VokaTrack\LicenseServer\EnvLoader;
use VokaTrack\LicenseServer\LicenseDatabase;
use VokaTrack\LicenseServer\LicenseSigner;

$baseDir = __DIR__;
$env = EnvLoader::load($baseDir . '/.env');
$sqlitePath = EnvLoader::resolvePath($baseDir, EnvLoader::get($env, 'SQLITE_PATH', 'storage/licenses.sqlite'));
$privateKeyPath = EnvLoader::resolvePath($baseDir, EnvLoader::get($env, 'PRIVATE_KEY_PATH', 'storage/private.pem'));
$publicKeyPath = dirname($privateKeyPath) . '/public.pem';

$cmd = $argv[1] ?? 'help';

switch ($cmd) {
    case 'keygen':
        $dir = dirname($privateKeyPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $keys = LicenseSigner::generateKeyPair();
        file_put_contents($privateKeyPath, $keys['private_key'] . "\n");
        file_put_contents($publicKeyPath, $keys['public_key'] . "\n");
        @chmod($privateKeyPath, 0600);

        echo "Keypair ECDSA P-256 berhasil dibuat!\n";
        echo "Private Key : {$privateKeyPath} (JANGAN dibagikan)\n";
        echo "Public Key  : {$publicKeyPath}\n\n";
        echo "Tempel nilai ini ke .env VokaTrack (INSTANCE_LICENSE_PUBLIC_KEY):\n";
        echo $keys['public_key_base64'] . "\n";
        break;

    case 'create':
        $school = $argv[2] ?? '';
        $npsn = $argv[3] ?? '';
        $expires = $argv[4] ?? date('Y-m-d', strtotime('+1 year'));
        $grace = (int) ($argv[5] ?? 7);
        if ($school === '') {
            echo "Pemakaian: php cli.php create \"Nama Sekolah\" \"NPSN\" \"YYYY-MM-DD\" [grace_days]\n";
            exit(1);
        }
        $iso = str_contains($expires, 'T') ? $expires : $expires . 'T23:59:59+07:00';
        $db = new LicenseDatabase($sqlitePath);
        $created = $db->create($school, $npsn, $iso, $grace);
        echo "Lisensi berhasil dibuat:\n";
        echo "  Key        : {$created['license_key']}\n";
        echo "  Sekolah    : {$created['school_name']} ({$created['npsn']})\n";
        echo "  Expires At : {$created['expires_at']}\n";
        echo "  Grace Days : {$created['grace_days']}\n";
        break;

    case 'list':
        $db = new LicenseDatabase($sqlitePath);
        foreach ($db->all() as $row) {
            echo sprintf(
                "[#%d] %s | %s (%s) | %s | exp=%s | domain=%s | checks=%d\n",
                $row['id'],
                $row['license_key'],
                $row['school_name'],
                $row['npsn'],
                strtoupper($row['status']),
                substr((string) $row['expires_at'], 0, 10),
                $row['bound_domain'] ?: '-',
                $row['check_count']
            );
        }
        break;

    case 'extend':
        $key = $argv[2] ?? '';
        $newDate = $argv[3] ?? '';
        if ($key === '' || $newDate === '') {
            echo "Pemakaian: php cli.php extend VKT-XXXX-XXXX-XXXX YYYY-MM-DD\n";
            exit(1);
        }
        $db = new LicenseDatabase($sqlitePath);
        $row = $db->findByKey($key);
        if (!$row) {
            echo "License key tidak ditemukan.\n";
            exit(1);
        }
        $iso = str_contains($newDate, 'T') ? $newDate : $newDate . 'T23:59:59+07:00';
        $db->updateExpiry((int) $row['id'], $iso);
        echo "Masa berlaku {$key} diperpanjang hingga {$iso}.\n";
        break;

    case 'suspend':
    case 'activate':
        $key = $argv[2] ?? '';
        if ($key === '') {
            echo "Pemakaian: php cli.php {$cmd} VKT-XXXX-XXXX-XXXX\n";
            exit(1);
        }
        $db = new LicenseDatabase($sqlitePath);
        $row = $db->findByKey($key);
        if (!$row) {
            echo "License key tidak ditemukan.\n";
            exit(1);
        }
        $status = $cmd === 'suspend' ? 'suspended' : 'active';
        $db->updateStatus((int) $row['id'], $status);
        echo "Status {$key} diubah menjadi {$status}.\n";
        break;

    case 'reset-binding':
        $key = $argv[2] ?? '';
        if ($key === '') {
            echo "Pemakaian: php cli.php reset-binding VKT-XXXX-XXXX-XXXX\n";
            exit(1);
        }
        $db = new LicenseDatabase($sqlitePath);
        $row = $db->findByKey($key);
        if (!$row) {
            echo "License key tidak ditemukan.\n";
            exit(1);
        }
        $db->resetBinding((int) $row['id']);
        echo "Binding server untuk {$key} berhasil di-reset.\n";
        break;

    default:
        echo "VokaTrack License Server CLI\n";
        echo "Perintah:\n";
        echo "  php cli.php keygen\n";
        echo "  php cli.php create \"Nama Sekolah\" \"NPSN\" \"YYYY-MM-DD\" [grace_days]\n";
        echo "  php cli.php list\n";
        echo "  php cli.php extend <LICENSE_KEY> <YYYY-MM-DD>\n";
        echo "  php cli.php suspend <LICENSE_KEY>\n";
        echo "  php cli.php activate <LICENSE_KEY>\n";
        echo "  php cli.php reset-binding <LICENSE_KEY>\n";
        break;
}
