<?php

namespace App\Console\Commands;

use App\Services\AttendanceService;
use Illuminate\Console\Command;

class ResetLegacyFieldDutyRequests extends Command
{
    protected $signature = 'vokatrack:reset-field-duty
                            {--dry-run : Simulasikan perhitungan tanpa mengubah database}
                            {--school= : Filter opsional berdasarkan school_id}
                            {--spkl= : Filter opsional berdasarkan student_pkl_id}';

    protected $description = 'Reset pengajuan Dinas Luar lama yang melewati hari ini ke maksimal 1 hari dan bersihkan baris presensi masa depan tanpa check-in';

    public function handle(AttendanceService $attendanceService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $schoolId = $this->option('school') !== null ? (int) $this->option('school') : null;
        $spklId = $this->option('spkl') !== null ? (int) $this->option('spkl') : null;

        $summary = $attendanceService->resetLegacyFieldDutyAndFutureAttendances($dryRun, $schoolId, $spklId);

        $prefix = $dryRun ? '[DRY-RUN] ' : '';
        $this->info($prefix.'Normalisasi pengajuan Dinas Luar selesai:');
        $this->line(' - Permohonan dipotong ke 1 hari / berakhir hari ini : '.$summary['requests_truncated']);
        $this->line(' - Permohonan masa depan (> H+2) dibatalkan          : '.$summary['requests_cancelled']);
        $this->line(' - Baris presensi masa depan kosong dihapus          : '.$summary['future_attendances_deleted']);
        $this->line(' - Baris placeholder hari ini tanpa check-in dihapus : '.$summary['today_placeholder_attendances_deleted']);

        return self::SUCCESS;
    }
}
