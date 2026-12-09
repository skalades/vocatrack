<?php

use App\Services\AttendanceService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Normalisasi otomatis pengajuan Dinas Luar / Luar Kantor lama yang terlanjur melewati hari ini
     * ke maksimal 1 hari (berakhir hari ini) serta membersihkan baris presensi masa depan yang belum check-in,
     * sehingga siswa dapat mengajukan Dinas Luar ulang pada esok hari.
     */
    public function up(): void
    {
        if (! Schema::hasTable('attendance_requests') || ! Schema::hasTable('attendances')) {
            return;
        }

        app(AttendanceService::class)->resetLegacyFieldDutyAndFutureAttendances(false);
    }

    public function down(): void
    {
        // Operasi pembersihan data satu arah (idempoten).
    }
};
