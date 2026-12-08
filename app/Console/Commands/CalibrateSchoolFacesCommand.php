<?php

namespace App\Console\Commands;

use App\Models\FaceCalibrationRun;
use App\Models\School;
use App\Services\FaceCalibrationService;
use Illuminate\Console\Command;

class CalibrateSchoolFacesCommand extends Command
{
    protected $signature = 'vokatrack:calibrate-faces
                            {--school= : ID sekolah spesifik (kosongkan untuk semua sekolah yang diaktifkan fitur Face Recognition)}
                            {--mode=analyze_new_photos : Mode eksekusi: analyze_new_photos, recalculate_centroids, atau full_rescan_raw}';

    protected $description = 'Analisis foto presensi historis dan kalkulasi ulang profil wajah siswa per sekolah';

    public function handle(FaceCalibrationService $calibrationService): int
    {
        $mode = (string) $this->option('mode');
        $allowedModes = [
            FaceCalibrationRun::TYPE_ANALYZE_NEW,
            FaceCalibrationRun::TYPE_RECALCULATE,
            FaceCalibrationRun::TYPE_FULL_RESCAN,
        ];

        if (! in_array($mode, $allowedModes, true)) {
            $this->error('Mode tidak valid. Gunakan: '.implode(', ', $allowedModes));

            return self::FAILURE;
        }

        $schoolOption = $this->option('school');
        if ($schoolOption !== null && $schoolOption !== '') {
            $schools = School::where('id', (int) $schoolOption)->get();
        } else {
            $schools = School::where('is_active', true)->get()->filter(
                fn (School $s) => $s->isFaceRecognitionEntitled()
            );
        }

        if ($schools->isEmpty()) {
            $this->warn('Tidak ada sekolah target yang ditemukan.');

            return self::SUCCESS;
        }

        foreach ($schools as $school) {
            $this->info("Memproses sekolah #{$school->id} — {$school->name} (mode: {$mode})...");

            $run = FaceCalibrationRun::withoutGlobalScopes()->create([
                'school_id' => $school->id,
                'triggered_by' => null,
                'run_type' => $mode,
                'status' => FaceCalibrationRun::STATUS_QUEUED,
            ]);

            $calibrationService->executeCalibrationRun($run);
            $run->refresh();

            $this->line("  -> Selesai: {$run->processed_photos}/{$run->total_photos} foto | Siap: {$run->ready_students} siswa | Review Anomali: {$run->flagged_students} siswa.");
        }

        return self::SUCCESS;
    }
}
