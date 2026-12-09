<?php

namespace App\Services;

use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\School;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ComplianceAnalyticsExportService
{
    public function __construct(
        protected AdminComplianceAnalyticsService $analyticsService,
        protected PdfReportAssetService $pdfAssetService
    ) {}

    /**
     * Ekspor data analitik kepatuhan (kelas, guru pembimbing, atau perusahaan) ke CSV.
     *
     * @param  array<string, mixed>  $filters
     */
    public function exportCsv(int $schoolId, array $filters, string $scope = 'classes'): StreamedResponse
    {
        if (! in_array($scope, ['classes', 'teachers', 'companies'], true)) {
            $scope = 'classes';
        }

        $analytics = $this->analyticsService->getAnalytics($schoolId, $filters);

        $major = ! empty($analytics['major_id'])
            ? Major::where('school_id', $schoolId)->find($analytics['major_id'])
            : null;
        $contextSlug = $this->buildExportFilenameContext($major, $analytics['selected_period'] ?? null, $analytics['window']);
        $filename = "Analitik_Kepatuhan_{$scope}_{$contextSlug}.csv";

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($scope, $analytics) {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF");

            if ($scope === 'classes') {
                fputcsv($file, [
                    'Peringkat',
                    'Kelas',
                    'Jurusan',
                    'Wali Kelas',
                    'Siswa Ditempatkan',
                    'Siswa Mulai Efektif',
                    'Mulai Efektif Terawal',
                    'Hari Kerja Wajib Efektif',
                    'Kehadiran (%)',
                    'Tepat Waktu (%)',
                    'Jurnal Harian (%)',
                    'Absen Pulang (%)',
                    'Alfa',
                    'Skor Kepatuhan',
                    'Status',
                ]);

                foreach ($analytics['classes'] as $index => $row) {
                    fputcsv($file, [
                        $row['compliance_score'] !== null ? ($index + 1) : '-',
                        $row['class_name'],
                        $row['major_name'],
                        $row['homeroom_teacher_name'],
                        $row['total_placed'],
                        $row['started_students_count'],
                        $row['earliest_effective_start'] ?? '-',
                        $row['effective_work_days'],
                        $row['attendance_rate'] !== null ? $row['attendance_rate'].'%' : '-',
                        $row['punctuality_rate'] !== null ? $row['punctuality_rate'].'%' : '-',
                        $row['journal_rate'] !== null ? $row['journal_rate'].'%' : '-',
                        $row['checkout_rate'] !== null ? $row['checkout_rate'].'%' : '-',
                        $row['alfa_count'],
                        $row['compliance_score'] !== null ? $row['compliance_score'].'%' : 'Belum Mulai',
                        $row['tier'],
                    ]);
                }
            } elseif ($scope === 'teachers') {
                fputcsv($file, [
                    'Guru Pembimbing',
                    'NIP',
                    'Jurusan',
                    'Siswa Bimbingan',
                    'Siswa Aktif Mulai',
                    'Jurnal Pending Guru',
                    'Jurnal Direview (Rentang)',
                    'Ketuntasan Review Jurnal (%)',
                    'Izin/Sakit Pending',
                    'Target Supervisi Selesai',
                    'Target Supervisi Total',
                    'Kunjungan Supervisi',
                    'Kendala Terbuka',
                    'Eskalasi Admin',
                    'Skor Keaktifan',
                    'Kategori',
                ]);

                foreach ($analytics['teachers'] as $row) {
                    fputcsv($file, [
                        $row['teacher_name'],
                        $row['teacher_nip'],
                        $row['majors_label'],
                        $row['students_count'],
                        $row['started_students_count'],
                        $row['pending_journals'],
                        $row['reviewed_journals_window'],
                        $row['journal_review_rate'] !== null ? $row['journal_review_rate'].'%' : '-',
                        $row['pending_requests'],
                        $row['completed_supervision_targets'],
                        $row['assigned_supervision_targets'],
                        $row['supervision_visits_count'],
                        $row['open_incidents'],
                        $row['escalations_count'],
                        $row['score'] !== null ? $row['score'].'%' : '-',
                        $row['status_label'],
                    ]);
                }
            } else {
                fputcsv($file, [
                    'Perusahaan DU/DI',
                    'Status PKL',
                    'Tanggal Mulai Efektif',
                    'Pola Hari Kerja',
                    'Kelas Terkait',
                    'Jumlah Siswa',
                    'Hari Kerja Wajib Efektif',
                    'Kehadiran (%)',
                    'Tepat Waktu (%)',
                    'Jurnal Harian (%)',
                    'Jurnal Menunggu DU/DI',
                    'Skor Kepatuhan',
                ]);

                foreach ($analytics['companies'] as $row) {
                    fputcsv($file, [
                        $row['company_name'],
                        $row['is_pkl_started'] ? 'Sudah Mulai' : 'Belum Mulai',
                        $row['effective_start_date'] ?? '-',
                        $row['work_days_label'],
                        $row['classes_list'],
                        $row['students_count'],
                        $row['effective_work_days'],
                        $row['attendance_rate'] !== null ? $row['attendance_rate'].'%' : '-',
                        $row['punctuality_rate'] !== null ? $row['punctuality_rate'].'%' : '-',
                        $row['journal_rate'] !== null ? $row['journal_rate'].'%' : '-',
                        $row['pending_dudi_journals'],
                        $row['compliance_score'] !== null ? $row['compliance_score'].'%' : '-',
                    ]);
                }
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Unduh laporan komprehensif analitik kepatuhan PKL dalam format PDF beserta cover.
     *
     * @param  array<string, mixed>  $filters
     * @param  array{generated_by?: string, generated_by_nip?: ?string, signatory_role_label?: string}  $options
     */
    public function exportExecutivePdf(int $schoolId, array $filters, array $options = []): Response
    {
        $school = School::find($schoolId);
        $analytics = $this->analyticsService->getAnalytics($schoolId, $filters);

        [$major, $majorLabel] = $this->resolveMajorMeta($schoolId, $analytics['major_id'] ?? null);
        $teacherStatusLabel = $this->resolveTeacherStatusLabel($analytics['teacher_status'] ?? 'all');

        $pdfAssets = $this->pdfAssetService->buildReportViewAssets($school, 68, 210);
        $nadirLogoPath = $this->pdfAssetService->publicImageDataUri('images/nadir-logo.png');
        [$kepsekName, $kepsekNip] = $this->resolveKepsekMeta($schoolId, $school);

        $contextSlug = $this->buildExportFilenameContext($major, $analytics['selected_period'] ?? null, $analytics['window']);
        $filename = "Laporan_Komprehensif_Kepatuhan_PKL_{$contextSlug}.pdf";

        $pdf = Pdf::loadView('reports.compliance_analytics_pdf', array_merge($pdfAssets, [
            'school' => $school,
            'analytics' => $analytics,
            'majorLabel' => $majorLabel,
            'teacherStatusLabel' => $teacherStatusLabel,
            'nadirLogoPath' => $nadirLogoPath,
            'kepsekName' => $kepsekName,
            'kepsekNip' => $kepsekNip,
            'generatedAt' => Carbon::now(),
            'generatedBy' => $options['generated_by'] ?? 'Admin Sekolah',
            'generatedByNip' => $options['generated_by_nip'] ?? null,
            'signatoryRoleLabel' => $options['signatory_role_label'] ?? 'Waka Hubin / Admin PKL Sekolah',
        ]))->setPaper('a4', 'portrait');

        return $pdf->download($filename);
    }

    /**
     * Unduh laporan PDF Rekapitulasi Perusahaan, Siswa, Pembimbing, Absen Masuk/Pulang, Izin/Sakit, Jurnal,
     * beserta Breakdown Lengkap Histori Harian Per Siswa.
     *
     * @param  array<string, mixed>  $filters
     * @param  array{generated_by?: string, generated_by_nip?: ?string, signatory_role_label?: string}  $options
     */
    public function exportStudentRecapPdf(int $schoolId, array $filters, array $options = []): Response
    {
        if (PHP_SAPI !== 'cli') {
            @set_time_limit(180);
        }

        $school = School::find($schoolId);
        $recap = $this->analyticsService->getStudentRecapAndHistoryPdfData($schoolId, $filters);

        [$major, $majorLabel] = $this->resolveMajorMeta($schoolId, $recap['major_id'] ?? null);
        $teacherStatusLabel = $this->resolveTeacherStatusLabel($recap['teacher_status'] ?? 'all');

        $pdfAssets = $this->pdfAssetService->buildReportViewAssets($school, 68, 210);
        $nadirLogoPath = $this->pdfAssetService->publicImageDataUri('images/nadir-logo.png');
        [$kepsekName, $kepsekNip] = $this->resolveKepsekMeta($schoolId, $school);

        $contextSlug = $this->buildExportFilenameContext($major, $recap['selected_period'] ?? null, $recap['window']);
        $filename = "Rekap_Histori_Lengkap_Siswa_PKL_{$contextSlug}.pdf";

        $pdf = Pdf::loadView('reports.compliance_student_recap_pdf', array_merge($pdfAssets, [
            'school' => $school,
            'recap' => $recap,
            'majorLabel' => $majorLabel,
            'teacherStatusLabel' => $teacherStatusLabel,
            'nadirLogoPath' => $nadirLogoPath,
            'kepsekName' => $kepsekName,
            'kepsekNip' => $kepsekNip,
            'generatedAt' => Carbon::now(),
            'generatedBy' => $options['generated_by'] ?? 'Admin Sekolah',
            'generatedByNip' => $options['generated_by_nip'] ?? null,
            'signatoryRoleLabel' => $options['signatory_role_label'] ?? 'Waka Hubin / Admin PKL Sekolah',
        ]))->setPaper('a4', 'portrait');

        return $pdf->download($filename);
    }

    /**
     * @return array{0: ?Major, 1: string}
     */
    protected function resolveMajorMeta(int $schoolId, mixed $majorId): array
    {
        $major = null;
        $majorLabel = 'Semua Jurusan';

        if (! empty($majorId)) {
            $major = Major::where('school_id', $schoolId)->find($majorId);
            if ($major) {
                $majorLabel = ($major->code ? $major->code.' — ' : '').$major->name;
            }
        }

        return [$major, $majorLabel];
    }

    protected function resolveTeacherStatusLabel(string $status): string
    {
        return match ($status) {
            'patuh' => 'Patuh & Aktif',
            'cukup' => 'Cukup Aktif',
            'pasif' => 'Pasif / Perlu Perhatian',
            'belum_aktif' => 'Belum Ada Beban Aktif',
            default => 'Semua Status Guru',
        };
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function resolveKepsekMeta(int $schoolId, ?School $school): array
    {
        $kepsekUser = User::where('school_id', $schoolId)
            ->where('role', 'kepala-sekolah')
            ->first();
        $kepsekName = $school?->getSetting('kepsek_name') ?: ($kepsekUser?->name ?? 'Kepala Sekolah');
        $kepsekNip = $school?->getSetting('kepsek_nip') ?: '-';

        return [$kepsekName, $kepsekNip];
    }

    /**
     * Bangun segmen nama file ekspor yang aman untuk sistem berkas & header HTTP (ASCII-only),
     * memuat informasi Jurusan, Periode PKL, dan Rentang Tanggal data evaluasi.
     *
     * @param  array{start_str?: string, end_str?: string}  $window
     */
    public function buildExportFilenameContext(?Major $major, ?PklPeriod $selectedPeriod, array $window): string
    {
        if ($major) {
            $codeSlug = $this->sanitizeFilenamePart((string) ($major->code ?? ''), 16);
            $nameSlug = $this->sanitizeFilenamePart((string) ($major->name ?? ''), 42);

            if ($codeSlug !== '' && $nameSlug !== '' && strcasecmp($codeSlug, $nameSlug) !== 0) {
                $majorSegment = "Jurusan_{$codeSlug}-{$nameSlug}";
            } else {
                $majorSegment = 'Jurusan_'.($codeSlug !== '' ? $codeSlug : ($nameSlug !== '' ? $nameSlug : 'Terpilih'));
            }
        } else {
            $majorSegment = 'Semua_Jurusan';
        }

        $periodRaw = $selectedPeriod?->name ? (string) $selectedPeriod->name : 'Semua_Periode';
        $periodSegment = $this->sanitizeFilenamePart($periodRaw, 36) ?: 'Semua_Periode';

        $dateSegment = ($window['start_str'] ?? '').'_sd_'.($window['end_str'] ?? '');

        return "{$majorSegment}_{$periodSegment}_{$dateSegment}";
    }

    /**
     * Normalisasi teks menjadi segmen nama file ASCII yang rapi (mengubah "/" seperti 2026/2027 menjadi "-").
     */
    public function sanitizeFilenamePart(string $value, int $maxLength = 50): string
    {
        $ascii = Str::ascii(trim($value));
        $ascii = str_replace(['/', '\\'], '-', $ascii);
        $cleaned = (string) preg_replace('/[^A-Za-z0-9\-]+/', '_', $ascii);
        $cleaned = (string) preg_replace('/_+/', '_', $cleaned);
        $cleaned = (string) preg_replace('/-+/', '-', $cleaned);
        $cleaned = trim($cleaned, '_-');

        if ($maxLength > 0 && strlen($cleaned) > $maxLength) {
            $cleaned = substr($cleaned, 0, $maxLength);
            $lastUnderscore = strrpos($cleaned, '_');
            if ($lastUnderscore !== false && $lastUnderscore >= (int) ($maxLength * 0.6)) {
                $cleaned = substr($cleaned, 0, $lastUnderscore);
            }
            $cleaned = trim($cleaned, '_-');
        }

        return $cleaned;
    }
}
