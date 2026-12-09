<?php

namespace App\Http\Controllers\AdminSekolah;

use App\Models\Major;
use App\Services\AdminComplianceAnalyticsService;
use App\Services\ComplianceAnalyticsExportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ComplianceAnalyticsController extends BaseAdminSekolahController
{
    /**
     * Tampilkan halaman analitik kepatuhan kelas, jadwal mulai efektif perusahaan,
     * serta kepatuhan/kepasifan guru pembimbing.
     */
    public function index(Request $request, AdminComplianceAnalyticsService $analyticsService)
    {
        $schoolId = $this->getSchoolId();

        $analytics = $analyticsService->getAnalytics($schoolId, $request->only([
            'pkl_period_id',
            'major_id',
            'range_preset',
            'start_date',
            'end_date',
            'teacher_status',
        ]));

        $majors = Major::where('school_id', $schoolId)->orderBy('name')->get();

        return view('adminsekolah.compliance-analytics', [
            'analytics' => $analytics,
            'majors' => $majors,
        ]);
    }

    /**
     * Ekspor data analitik kepatuhan (kelas, guru pembimbing, atau perusahaan) ke CSV.
     */
    public function export(Request $request, ComplianceAnalyticsExportService $exportService)
    {
        $schoolId = $this->getSchoolId();
        $scope = (string) $request->query('scope', 'classes');

        return $exportService->exportCsv($schoolId, $request->only([
            'pkl_period_id',
            'major_id',
            'range_preset',
            'start_date',
            'end_date',
            'teacher_status',
        ]), $scope);
    }

    /**
     * Unduh laporan komprehensif analitik kepatuhan PKL dalam format PDF beserta cover.
     */
    public function exportPdf(Request $request, ComplianceAnalyticsExportService $exportService)
    {
        $schoolId = $this->getSchoolId();

        return $exportService->exportExecutivePdf($schoolId, $request->only([
            'pkl_period_id',
            'major_id',
            'range_preset',
            'start_date',
            'end_date',
            'teacher_status',
        ]), [
            'generated_by' => Auth::user()?->name ?? 'Admin Sekolah',
            'signatory_role_label' => 'Waka Hubin / Admin PKL Sekolah',
        ]);
    }

    /**
     * Unduh laporan PDF Rekapitulasi Perusahaan, Siswa, Pembimbing, Absen Masuk/Pulang, Izin/Sakit, Jurnal,
     * beserta Breakdown Lengkap Histori Harian Per Siswa di bagian bawah ringkasan.
     */
    public function exportStudentRecapPdf(Request $request, ComplianceAnalyticsExportService $exportService)
    {
        $schoolId = $this->getSchoolId();

        return $exportService->exportStudentRecapPdf($schoolId, $request->only([
            'pkl_period_id',
            'major_id',
            'company_id',
            'class_id',
            'teacher_id',
            'range_preset',
            'start_date',
            'end_date',
            'teacher_status',
        ]), [
            'generated_by' => Auth::user()?->name ?? 'Admin Sekolah',
            'signatory_role_label' => 'Waka Hubin / Admin PKL Sekolah',
        ]);
    }
}
