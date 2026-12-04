<?php

namespace App\Console\Commands;

use App\Services\InstanceLicenseService;
use Illuminate\Console\Command;

class InstanceLicenseStatusCommand extends Command
{
    protected $signature = 'license:status';

    protected $description = 'Tampilkan status lisensi instansi dan sidik jari server saat ini';

    public function handle(InstanceLicenseService $licenseService): int
    {
        $eval = $licenseService->evaluate(fresh: true);
        $payload = $eval['payload'] ?? [];

        $this->table(
            ['Properti', 'Nilai'],
            [
                ['Penguncian Aktif', $licenseService->isEnabled() ? 'YA' : 'TIDAK (INSTANCE_LICENSE_ENABLED=false)'],
                ['Status Evaluasi', ($eval['valid'] ? 'VALID' : 'TERKUNCI') . ' (' . $eval['code'] . ')'],
                ['Pesan', $eval['message']],
                ['Server Fingerprint', $eval['fingerprint']],
                ['Domain (APP_URL)', $eval['domain']],
                ['Sekolah Terdaftar', (string) ($payload['school_name'] ?? '-')],
                ['NPSN Terdaftar', (string) ($payload['npsn'] ?? '-')],
                ['Berlaku Hingga', (string) ($payload['expires_at'] ?? '-')],
                ['Sisa Hari', $eval['days_remaining'] !== null ? $eval['days_remaining'] . ' hari' : '-'],
                ['Sync Terakhir', (string) ($eval['synced_at'] ?? '-')],
                ['Berkas Lokal', $licenseService->storagePath()],
            ]
        );

        return $eval['valid'] ? self::SUCCESS : self::FAILURE;
    }
}
