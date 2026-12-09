<?php

namespace App\Http\Controllers\Kajur;

use App\Http\Controllers\Concerns\ResolvesKajurContext;
use App\Http\Controllers\Controller;
use App\Models\Major;
use App\Services\AdminComplianceAnalyticsService;
use App\Services\ComplianceAnalyticsExportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ComplianceAnalyticsController extends Controller
{
    use ResolvesKajurContext;

    /**
     * Tampilkan halaman analitik kepatuhan kelas, jadwal mulai efektif perusahaan,
     * serta kepatuhan/kepasifan guru pembimbing yang dibatasi ketat pada jurusan Kajur.
     */
    public function index(Request $request, AdminComplianceAnalyticsService $analyticsService)
    {
        $schoolId = $this->getSchoolId();
        $major = $this->getHeadedMajor();

        $analytics = $analyticsService->getAnalytics(
            $schoolId,
            $this->buildScopedFilters($request, $major)
        );

        return view('kajur.compliance-analytics', [
            'analytics' => $analytics,
            'major' => $major,
        ]);
    }

    /**
     * Ekspor CSV analitik kepatuhan (kelas, guru pembimbing, atau perusahaan) khusus jurusan Kajur.
     */
    public function export(Request $request, ComplianceAnalyticsExportService $exportService)
    {
        $schoolId = $this->getSchoolId();
        $major = $this->getHeadedMajor();
        $scope = (string) $request->query('scope', 'classes');

        return $exportService->exportCsv(
            $schoolId,
            $this->buildScopedFilters($request, $major),
            $scope
        );
    }

    /**
     * Unduh laporan komprehensif analitik kepatuhan PKL jurusan dalam format PDF.
     */
    public function exportPdf(Request $request, ComplianceAnalyticsExportService $exportService)
    {
        $schoolId = $this->getSchoolId();
        $major = $this->getHeadedMajor();

        return $exportService->exportExecutivePdf(
            $schoolId,
            $this->buildScopedFilters($request, $major),
            $this->buildSignatoryOptions($major)
        );
    }

    /**
     * Unduh laporan PDF Rekapitulasi Perusahaan, Siswa, Pembimbing & Histori Lengkap Per Siswa khusus jurusan Kajur.
     */
    public function exportStudentRecapPdf(Request $request, ComplianceAnalyticsExportService $exportService)
    {
        $schoolId = $this->getSchoolId();
        $major = $this->getHeadedMajor();

        $filters = array_merge(
            $request->only([
                'pkl_period_id',
                'company_id',
                'class_id',
                'teacher_id',
                'range_preset',
                'start_date',
                'end_date',
                'teacher_status',
            ]),
            ['major_id' => $major->id]
        );

        return $exportService->exportStudentRecapPdf(
            $schoolId,
            $filters,
            $this->buildSignatoryOptions($major)
        );
    }

    /**
     * Kunci filter major_id ke jurusan yang dipimpin Kajur (mengabaikan parameter major_id liar dari URL).
     *
     * @return array<string, mixed>
     */
    protected function buildScopedFilters(Request $request, Major $major): array
    {
        return array_merge(
            $request->only([
                'pkl_period_id',
                'range_preset',
                'start_date',
                'end_date',
                'teacher_status',
            ]),
            ['major_id' => $major->id]
        );
    }

    /**
     * @return array{generated_by: string, generated_by_nip: ?string, signatory_role_label: string}
     */
    protected function buildSignatoryOptions(Major $major): array
    {
        $user = Auth::user();
        $majorBadge = $major->code ?: $major->name;

        return [
            'generated_by' => $user?->name ?? 'Kepala Program Keahlian',
            'generated_by_nip' => $user?->teacher?->nip ?: null,
            'signatory_role_label' => "Kepala Program Keahlian {$majorBadge}",
        ];
    }
}
