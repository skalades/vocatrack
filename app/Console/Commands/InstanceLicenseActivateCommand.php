<?php

namespace App\Console\Commands;

use App\Services\InstanceLicenseService;
use Illuminate\Console\Command;

class InstanceLicenseActivateCommand extends Command
{
    protected $signature = 'license:activate
                            {key? : License key dari VPS License Server (opsional, default dari INSTANCE_LICENSE_KEY di .env)}
                            {--server= : Override URL License Server (opsional, default dari INSTANCE_LICENSE_SERVER_URL)}';

    protected $description = 'Aktivasi dan ikat lisensi VokaTrack pada server sekolah saat ini';

    public function handle(InstanceLicenseService $licenseService): int
    {
        $key = $this->argument('key') ?: config('license.key');
        $server = $this->option('server') ?: config('license.server_url');

        $this->line('Server Fingerprint : ' . $licenseService->getServerFingerprint());
        $this->line('Domain (APP_URL)   : ' . $licenseService->getCurrentDomain());
        $this->line('License Server     : ' . ($server ?: '(belum diatur)'));
        $this->newLine();

        $result = $licenseService->syncWithServer(
            is_string($key) ? $key : null,
            is_string($server) ? $server : null
        );

        if (!$result['ok']) {
            $this->error("[{$result['code']}] {$result['message']}");

            return self::FAILURE;
        }

        $payload = $result['evaluation']['payload'] ?? [];
        $this->info('Lisensi berhasil diaktifkan!');
        $this->table(
            ['Informasi', 'Nilai'],
            [
                ['Sekolah', (string) ($payload['school_name'] ?? '-')],
                ['NPSN', (string) ($payload['npsn'] ?? '-')],
                ['Status', strtoupper((string) ($payload['status'] ?? '-'))],
                ['Berlaku Hingga', (string) ($payload['expires_at'] ?? '-')],
                ['Masa Tenggang Offline', (string) ($payload['grace_days'] ?? config('license.grace_days', 7)) . ' hari'],
                ['Berkas Lisensi', $licenseService->storagePath()],
            ]
        );

        return self::SUCCESS;
    }
}
