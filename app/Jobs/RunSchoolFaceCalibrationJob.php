<?php

namespace App\Jobs;

use App\Models\FaceCalibrationRun;
use App\Services\FaceCalibrationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RunSchoolFaceCalibrationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 1800;

    public int $tries = 1;

    public function __construct(
        public int $calibrationRunId
    ) {}

    public function handle(FaceCalibrationService $calibrationService): void
    {
        $run = FaceCalibrationRun::withoutGlobalScopes()->find($this->calibrationRunId);
        if (! $run) {
            return;
        }

        if (in_array($run->status, [FaceCalibrationRun::STATUS_RUNNING, FaceCalibrationRun::STATUS_COMPLETED], true)) {
            return;
        }

        $calibrationService->executeCalibrationRun($run);
    }

    public function failed(?\Throwable $exception): void
    {
        $run = FaceCalibrationRun::withoutGlobalScopes()->find($this->calibrationRunId);
        if ($run && $run->status !== FaceCalibrationRun::STATUS_COMPLETED) {
            $run->update([
                'status' => FaceCalibrationRun::STATUS_FAILED,
                'finished_at' => now(),
                'error_message' => $exception ? mb_substr($exception->getMessage(), 0, 1000) : 'Job gagal dieksekusi.',
            ]);
        }
    }
}
