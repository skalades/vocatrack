<?php

namespace App\Http\Controllers\AdminSekolah;

use App\Models\Major;
use App\Services\AdminComplianceAnalyticsService;
use Illuminate\Http\Request;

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
    public function export(Request $request, AdminComplianceAnalyticsService $analyticsService)
    {
        $schoolId = $this->getSchoolId();
        $scope = (string) $request->query('scope', 'classes');
        if (!in_array($scope, ['classes', 'teachers', 'companies'], true)) {
            $scope = 'classes';
        }

        $analytics = $analyticsService->getAnalytics($schoolId, $request->only([
            'pkl_period_id',
            'major_id',
            'range_preset',
            'start_date',
            'end_date',
            'teacher_status',
        ]));

        $dateLabel = $analytics['window']['start_str'] . '_sd_' . $analytics['window']['end_str'];
        $filename = "Analitik_Kepatuhan_{$scope}_{$dateLabel}.csv";

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($scope, $analytics) {
            $file = fopen('php://output', 'w');
            fputs($file, "\xEF\xBB\xBF");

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
                        $row['attendance_rate'] !== null ? $row['attendance_rate'] . '%' : '-',
                        $row['punctuality_rate'] !== null ? $row['punctuality_rate'] . '%' : '-',
                        $row['journal_rate'] !== null ? $row['journal_rate'] . '%' : '-',
                        $row['checkout_rate'] !== null ? $row['checkout_rate'] . '%' : '-',
                        $row['alfa_count'],
                        $row['compliance_score'] !== null ? $row['compliance_score'] . '%' : 'Belum Mulai',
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
                        $row['journal_review_rate'] !== null ? $row['journal_review_rate'] . '%' : '-',
                        $row['pending_requests'],
                        $row['completed_supervision_targets'],
                        $row['assigned_supervision_targets'],
                        $row['supervision_visits_count'],
                        $row['open_incidents'],
                        $row['escalations_count'],
                        $row['score'] !== null ? $row['score'] . '%' : '-',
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
                        $row['attendance_rate'] !== null ? $row['attendance_rate'] . '%' : '-',
                        $row['punctuality_rate'] !== null ? $row['punctuality_rate'] . '%' : '-',
                        $row['journal_rate'] !== null ? $row['journal_rate'] . '%' : '-',
                        $row['pending_dudi_journals'],
                        $row['compliance_score'] !== null ? $row['compliance_score'] . '%' : '-',
                    ]);
                }
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
