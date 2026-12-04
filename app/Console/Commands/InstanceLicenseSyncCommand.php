<?php

namespace App\Console\Commands;

use App\Services\InstanceLicenseService;
use Illuminate\Console\Command;

class InstanceLicenseSyncCommand extends Command
{
    protected $signature = 'license:sync';

    protected $description = 'Sinkronisasi token lisensi harian dengan VPS License Server di belakang layar';

    public function handle(InstanceLicenseService $licenseService): int
    {
        if (!$licenseService->isEnabled()) {
            $this->line('Instance license lock tidak aktif (INSTANCE_LICENSE_ENABLED=false). Dilewati.');

            return self::SUCCESS;
        }

        $result = $licenseService->syncWithServer();

        if ($result['ok']) {
            $this->info($result['message']);

            return self::SUCCESS;
        }

        // Jika VPS sementara tidak dapat dijangkau, jangan gagalkan scheduler
        // selama token lokal masih dalam masa tenggang agar operasional tetap aman.
        if ($result['code'] === 'unreachable') {
            $evaluation = $licenseService->evaluate(fresh: true);
            $this->warn($result['message']);
            if ($evaluation['valid']) {
                $this->line('Status lokal saat ini masih valid (' . $evaluation['code'] . ').');

                return self::SUCCESS;
            }
        }

        $this->error("[{$result['code']}] {$result['message']}");

        return self::FAILURE;
    }
}
