<?php

namespace App\Console\Commands;

use App\Services\InstanceLicenseService;
use Illuminate\Console\Command;

class InstanceLicenseKeygenCommand extends Command
{
    protected $signature = 'license:keygen {--save-dir= : Simpan file private.pem dan public.pem ke direktori tertentu}';

    protected $description = 'Buat pasangan kunci ECDSA P-256 (Private Key untuk VPS License Server, Public Key untuk VokaTrack)';

    public function handle(InstanceLicenseService $licenseService): int
    {
        try {
            $keys = $licenseService->generateKeyPair();
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $saveDir = $this->option('save-dir');
        if (is_string($saveDir) && trim($saveDir) !== '') {
            $dir = rtrim(trim($saveDir), '/\\');
            if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
                $this->error("Gagal membuat direktori: {$dir}");

                return self::FAILURE;
            }

            file_put_contents($dir . DIRECTORY_SEPARATOR . 'private.pem', $keys['private_key'] . "\n");
            file_put_contents($dir . DIRECTORY_SEPARATOR . 'public.pem', $keys['public_key'] . "\n");
            @chmod($dir . DIRECTORY_SEPARATOR . 'private.pem', 0600);

            $this->info("Berhasil menyimpan kunci ke {$dir}/private.pem dan {$dir}/public.pem");
            $this->warn('JANGAN pernah meng-upload private.pem ke server sekolah atau ke GitHub!');
        }

        $this->newLine();
        $this->line('<fg=yellow>=== PRIVATE KEY (Simpan HANYA di VPS License Server Anda) ===</>');
        $this->line($keys['private_key']);

        $this->newLine();
        $this->line('<fg=green>=== PUBLIC KEY PEM ===</>');
        $this->line($keys['public_key']);

        $this->newLine();
        $this->line('<fg=cyan>=== PUBLIC KEY BASE64 (Tempel 1 baris di .env VocaTrack sebagai INSTANCE_LICENSE_PUBLIC_KEY) ===</>');
        $this->line($keys['public_key_base64']);

        return self::SUCCESS;
    }
}
