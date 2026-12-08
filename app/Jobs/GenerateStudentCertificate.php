<?php

namespace App\Jobs;

use App\Models\StudentPkl;
use App\Services\CertificateService;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class GenerateStudentCertificate implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(public int $studentPklId) {}

    public function handle(CertificateService $certificateService): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $certificate = $certificateService->generateForStudentPkl(
            StudentPkl::withoutGlobalScopes()->findOrFail($this->studentPklId)
        );

        // Pre-render dan simpan PDF ke cache berkas privat di background job
        try {
            $certificateService->saveCompiledPdf($certificate);
        } catch (\Throwable $e) {
            Log::warning("GenerateStudentCertificate: Gagal pre-render PDF (ID: {$certificate->id}): ".$e->getMessage());
        }
    }
}
