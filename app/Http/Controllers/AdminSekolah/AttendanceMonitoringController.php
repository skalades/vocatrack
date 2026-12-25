<?php

namespace App\Http\Controllers\AdminSekolah;

use App\Models\Attendance;
use App\Models\AttendanceEscalation;
use App\Models\AttendanceMassOverride;
use App\Models\Company;
use App\Models\Major;
use App\Models\School;
use App\Models\StudentPkl;
use App\Models\Teacher;
use App\Services\AdminAttendanceMonitoringService;
use App\Services\AttendanceService;
use App\Services\MassAttendanceOverrideService;
use App\Services\PdfReportAssetService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class AttendanceMonitoringController extends BaseAdminSekolahController
{
    public function index(
        Request $request,
        AdminAttendanceMonitoringService $monitoringService,
        MassAttendanceOverrideService $massOverrideService
    ) {
        $schoolId = $this->getSchoolId();

        $monitoring = $monitoringService->getDailyMonitoringData($schoolId, $request->only([
            'date',
            'major_id',
            'company_id',
            'teacher_id',
            'compliance',
            'search',
            'sort',
        ]));

        $selectedMajorId = $request->query('major_id');
        $majors = Major::where('school_id', $schoolId)->orderBy('name')->get();
        $companies = Company::where('school_id', $schoolId)
            ->with('majors')
            ->forMajorOrCrossMajor($selectedMajorId)
            ->orderBy('name')
            ->get();
        $allCompanies = Company::where('school_id', $schoolId)
            ->orderBy('name')
            ->get(['id', 'name']);
        $teachers = Teacher::whereHas('user', fn ($q) => $q->where('school_id', $schoolId))
            ->with(['user', 'majors'])
            ->forMajorOrCrossMajor($selectedMajorId)
            ->get()
            ->sortBy(fn ($t) => mb_strtolower($t->user->name ?? ''))
            ->values();

        $massOverrideHistory = $massOverrideService->getHistoryForDate($schoolId, $monitoring['date']);

        $school = School::find($schoolId);

        return view('adminsekolah.attendance-monitoring', [
            'school' => $school,
            'date' => $monitoring['date'],
            'isSchoolHoliday' => $monitoring['is_school_holiday'],
            'rows' => $monitoring['rows'],
            'stats' => $monitoring['stats'],
            'compliance' => $monitoring['compliance'],
            'sort' => $monitoring['sort'],
            'sortOptions' => AdminAttendanceMonitoringService::SORT_OPTIONS,
            'majors' => $majors,
            'companies' => $companies,
            'allCompanies' => $allCompanies,
            'teachers' => $teachers,
            'massOverrideHistory' => $massOverrideHistory,
        ]);
    }

    /**
     * Unduh laporan PDF monitoring absensi & jurnal harian yang dikelompokkan per jurusan.
     */
    public function exportPdf(
        Request $request,
        AdminAttendanceMonitoringService $monitoringService,
        PdfReportAssetService $pdfAssetService
    ) {
        $schoolId = $this->getSchoolId();
        $school = School::find($schoolId);

        $filters = $request->only([
            'date',
            'major_id',
            'company_id',
            'teacher_id',
            'compliance',
            'search',
        ]);

        $monitoring = $monitoringService->getDailyMonitoringPdfData($schoolId, $filters);

        $majorLabel = 'Semua Jurusan (Dipisah Per Jurusan)';
        $selectedMajorCode = null;
        if (! empty($filters['major_id']) && $filters['major_id'] !== 'all') {
            $major = Major::where('school_id', $schoolId)->find((int) $filters['major_id']);
            if ($major) {
                $majorLabel = ($major->code ? $major->code.' — ' : '').$major->name;
                $selectedMajorCode = $major->code ?: ('jurusan-'.$major->id);
            }
        }

        $companyLabel = 'Semua Perusahaan (DU/DI)';
        if (! empty($filters['company_id']) && $filters['company_id'] !== 'all') {
            $company = Company::where('school_id', $schoolId)->find((int) $filters['company_id']);
            if ($company) {
                $companyLabel = $company->name;
            }
        }

        $teacherLabel = 'Semua Guru Pembimbing';
        if (! empty($filters['teacher_id']) && $filters['teacher_id'] !== 'all') {
            $teacher = Teacher::whereHas('user', fn ($q) => $q->where('school_id', $schoolId))
                ->with('user')
                ->find((int) $filters['teacher_id']);
            if ($teacher) {
                $teacherLabel = $teacher->user?->name ?? '-';
            }
        }

        $complianceLabel = match ($monitoring['compliance']) {
            'needs_attention' => 'Belum Absen / Belum Isi Jurnal (Perlu Perhatian)',
            'missing_checkin' => 'Belum Absen Masuk',
            'missing_checkout' => 'Belum Absen Pulang',
            'missing_journal' => 'Belum Isi Jurnal Harian',
            'complete' => 'Sudah Lengkap (Absen & Jurnal)',
            'exempt' => 'Izin / Sakit / Libur / Off Shift',
            'pending_leave' => 'Sakit / Izin Menunggu ACC Guru',
            'overridden_staff' => 'Override Kajur / Guru Pembimbing',
            'pending_shift' => 'Menunggu Verifikasi Shift Fleksibel',
            'face_flagged' => 'Terdeteksi Flag Verifikasi Wajah AI',
            default => 'Semua Siswa Aktif',
        };

        $pdfAssets = $pdfAssetService->buildReportViewAssets($school, 60, 200);

        $majorSlug = $selectedMajorCode
            ? preg_replace('/[^A-Za-z0-9\-_]+/', '_', $selectedMajorCode)
            : 'Per_Jurusan';
        $filenamePrefix = match ($monitoring['compliance']) {
            'missing_checkin' => 'Laporan_Belum_Absen_Masuk',
            'missing_checkout' => 'Laporan_Belum_Absen_Pulang',
            'missing_journal' => 'Laporan_Belum_Isi_Jurnal',
            'pending_leave' => 'Laporan_Menunggu_ACC_Izin_Sakit',
            'overridden_staff' => 'Laporan_Override_Kajur_Guru',
            'pending_shift' => 'Laporan_Verifikasi_Shift',
            'face_flagged' => 'Laporan_Flag_Verifikasi_Wajah_AI',
            default => 'Laporan_Monitoring_Absensi_Jurnal',
        };
        $filename = "{$filenamePrefix}_{$majorSlug}_{$monitoring['date']}.pdf";

        $pdf = Pdf::loadView('reports.attendance_monitoring_pdf', array_merge($pdfAssets, [
            'school' => $school,
            'monitoring' => $monitoring,
            'majorLabel' => $majorLabel,
            'companyLabel' => $companyLabel,
            'teacherLabel' => $teacherLabel,
            'complianceLabel' => $complianceLabel,
            'searchQuery' => trim((string) ($filters['search'] ?? '')),
            'generatedAt' => Carbon::now(),
            'generatedBy' => Auth::user()?->name ?? 'Admin Sekolah',
        ]))->setPaper('a4', 'landscape');

        return $pdf->download($filename);
    }

    public function escalate(Request $request, AdminAttendanceMonitoringService $monitoringService)
    {
        $schoolId = $this->getSchoolId();

        $validated = $request->validate([
            'student_pkl_id' => [
                'required',
                Rule::exists('student_pkl', 'id')->where('school_id', $schoolId),
            ],
            'date' => ['required', 'date'],
            'missing_types' => ['required', 'array', 'min:1'],
            'missing_types.*' => ['in:'.implode(',', array_keys(AttendanceEscalation::TYPE_LABELS))],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $spkl = StudentPkl::where('school_id', $schoolId)->findOrFail($validated['student_pkl_id']);

        $escalation = $monitoringService->escalateToTeacher(
            $schoolId,
            (int) Auth::id(),
            $spkl,
            $validated['date'],
            $validated['missing_types'],
            $validated['note'] ?? null
        );

        $teacherName = $spkl->teacher?->user?->name ?? 'Guru Pembimbing';
        $studentName = $spkl->student?->user?->name ?? 'Siswa';
        $channelInfo = $escalation->sent_whatsapp
            ? 'melalui notifikasi aplikasi & WhatsApp Gateway'
            : 'melalui notifikasi aplikasi (nomor WA guru belum tersedia atau gateway nonaktif)';

        return back()->with('success', "Eskalasi untuk {$studentName} telah dikirim ke {$teacherName} {$channelInfo}.");
    }

    /**
     * Pratinjau jumlah siswa wajib kerja yang akan terdampak oleh override massal (AJAX JSON).
     */
    public function previewMassOverride(Request $request, MassAttendanceOverrideService $massOverrideService)
    {
        $schoolId = $this->getSchoolId();

        $validated = $request->validate([
            'date' => ['required', 'date', 'before_or_equal:today'],
            'scope' => ['required', Rule::in(array_keys(AttendanceMassOverride::SCOPE_LABELS))],
            'major_id' => [
                'nullable',
                function (string $attribute, mixed $value, \Closure $fail) use ($schoolId) {
                    if ($value !== null && $value !== '' && $value !== 'all') {
                        if (! Major::where('school_id', $schoolId)->where('id', (int) $value)->exists()) {
                            $fail('Jurusan yang dipilih tidak valid.');
                        }
                    }
                },
            ],
            'company_id' => [
                'nullable',
                function (string $attribute, mixed $value, \Closure $fail) use ($schoolId) {
                    if ($value !== null && $value !== '' && $value !== 'all') {
                        if (! Company::where('school_id', $schoolId)->where('id', (int) $value)->exists()) {
                            $fail('Perusahaan (DU/DI) yang dipilih tidak valid.');
                        }
                    }
                },
            ],
        ]);

        $preview = $massOverrideService->preview($schoolId, $validated);

        return response()->json($preview);
    }

    /**
     * Eksekusi override presensi massal darurat oleh Admin Sekolah.
     */
    public function storeMassOverride(Request $request, MassAttendanceOverrideService $massOverrideService)
    {
        $schoolId = $this->getSchoolId();

        $validated = $request->validate([
            'date' => ['required', 'date', 'before_or_equal:today'],
            'scope' => ['required', Rule::in(array_keys(AttendanceMassOverride::SCOPE_LABELS))],
            'major_id' => [
                'nullable',
                function (string $attribute, mixed $value, \Closure $fail) use ($schoolId) {
                    if ($value !== null && $value !== '' && $value !== 'all') {
                        if (! Major::where('school_id', $schoolId)->where('id', (int) $value)->exists()) {
                            $fail('Jurusan yang dipilih tidak valid.');
                        }
                    }
                },
            ],
            'company_id' => [
                'nullable',
                function (string $attribute, mixed $value, \Closure $fail) use ($schoolId) {
                    if ($value !== null && $value !== '' && $value !== 'all') {
                        if (! Company::where('school_id', $schoolId)->where('id', (int) $value)->exists()) {
                            $fail('Perusahaan (DU/DI) yang dipilih tidak valid.');
                        }
                    }
                },
            ],
            'custom_checkin_time' => ['nullable', 'string', 'max:8'],
            'custom_checkout_time' => ['nullable', 'string', 'max:8'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'confirm_mass_override' => ['accepted'],
        ], [
            'confirm_mass_override.accepted' => 'Anda harus mencentang konfirmasi sebelum menjalankan override massal.',
            'reason.min' => 'Alasan gangguan wajib diisi minimal 5 karakter.',
        ]);

        $batch = $massOverrideService->execute($schoolId, Auth::user(), $validated);

        return back()->with(
            'success',
            "Override massal ({$batch->scope_label}) tanggal {$batch->date->format('d/m/Y')} berhasil diterapkan ke {$batch->affected_count} siswa wajib kerja ({$batch->skipped_count} siswa off/libur/izin/sudah tercatat otomatis dilewati). Siswa tetap wajib mengisi jurnal harian."
        );
    }

    /**
     * Batalkan (rollback) satu batch override massal oleh Admin Sekolah.
     */
    public function revokeMassOverride(
        Request $request,
        AttendanceMassOverride $massOverride,
        MassAttendanceOverrideService $massOverrideService
    ) {
        $schoolId = $this->getSchoolId();

        if ((int) $massOverride->school_id !== (int) $schoolId) {
            abort(403, 'Anda tidak memiliki izin membatalkan batch override milik sekolah lain.');
        }

        $validated = $request->validate([
            'revoke_reason' => ['nullable', 'string', 'max:300'],
        ]);

        $result = $massOverrideService->revoke(
            $massOverride,
            Auth::user(),
            $validated['revoke_reason'] ?? null
        );

        $summaryParts = [];
        if ($result['deleted'] > 0) {
            $summaryParts[] = "{$result['deleted']} presensi baru dihapus";
        }
        if ($result['restored'] > 0) {
            $summaryParts[] = "{$result['restored']} presensi dipulihkan ke kondisi sebelumnya";
        }
        if ($result['preserved'] > 0) {
            $summaryParts[] = "{$result['preserved']} presensi dipertahankan karena sudah ada foto selfie asli siswa";
        }
        $detail = ! empty($summaryParts) ? ' ('.implode(', ', $summaryParts).')' : '';

        return back()->with('success', "Override massal ({$massOverride->scope_label}) berhasil dibatalkan{$detail}.");
    }

    /**
     * Hapus satu catatan presensi siswa oleh Admin Sekolah (beserta foto swafoto & sampel wajah terkait).
     */
    public function destroy(
        Request $request,
        Attendance $attendance,
        AttendanceService $attendanceService
    ) {
        $schoolId = $this->getSchoolId();

        if ((int) $attendance->school_id !== (int) $schoolId) {
            abort(404);
        }

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:300'],
        ]);

        $result = $attendanceService->deleteAttendanceByAdmin(
            $attendance,
            Auth::user(),
            $validated['reason'] ?? null
        );

        $message = "Presensi {$result['student_name']} pada tanggal {$result['date_label']} berhasil dihapus.";

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => $result,
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Verifikasi atau koreksi shift fleksibel siswa oleh Admin Sekolah.
     */
    public function verifyShift(
        Request $request,
        Attendance $attendance,
        AttendanceService $attendanceService
    ) {
        $schoolId = $this->getSchoolId();

        if ((int) $attendance->school_id !== (int) $schoolId) {
            abort(404);
        }

        $validated = $request->validate([
            'action' => ['required', 'in:verify,correct'],
            'work_group_id' => ['required_if:action,correct', 'nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $spkl = $attendance->studentPkl()->with(['student.user', 'company'])->firstOrFail();

        $updated = $attendanceService->verifyOrCorrectFlexibleShift(
            $attendance,
            $validated['action'],
            Auth::user(),
            ! empty($validated['work_group_id']) ? (int) $validated['work_group_id'] : null,
            $validated['notes'] ?? null
        );

        $studentName = $spkl->student?->user?->name ?? 'Siswa';
        $msg = $validated['action'] === 'verify'
            ? "Shift presensi {$studentName} ({$updated->effective_shift_label}) berhasil dikonfirmasi sesuai."
            : "Shift presensi {$studentName} dikoreksi ke {$updated->effective_shift_label} (status: ".strtoupper($updated->status).').';

        return back()->with('success', $msg);
    }

    /**
     * Eksekusi aksi massal pada tabel Monitoring Absensi & Jurnal Harian (ACC Shift, Eskalasi, Hapus).
     */
    public function bulkAction(
        Request $request,
        AdminAttendanceMonitoringService $monitoringService
    ) {
        $schoolId = $this->getSchoolId();

        $validated = $request->validate([
            'action' => ['required', Rule::in(['verify_shift', 'escalate', 'delete'])],
            'date' => ['required', 'date'],
            'spkl_ids' => ['required', 'array', 'min:1', 'max:200'],
            'spkl_ids.*' => [
                'integer',
                Rule::exists('student_pkl', 'id')->where('school_id', $schoolId),
            ],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'spkl_ids.required' => 'Pilih minimal satu siswa terlebih dahulu.',
            'spkl_ids.min' => 'Pilih minimal satu siswa terlebih dahulu.',
            'spkl_ids.max' => 'Maksimal 200 siswa dapat diproses dalam satu kali aksi massal.',
        ]);

        $result = $monitoringService->executeBulkAction(
            $schoolId,
            Auth::user(),
            $validated['action'],
            $validated['date'],
            $validated['spkl_ids'],
            $validated['notes'] ?? null
        );

        $skippedSuffix = $result['skipped'] > 0
            ? " ({$result['skipped']} siswa dilewati karena tidak memenuhi syarat aksi)"
            : '';

        if ($result['processed'] === 0) {
            return back()->withErrors([
                'bulk_action' => 'Tidak ada data yang dapat diproses untuk aksi yang dipilih'.$skippedSuffix.'.',
            ]);
        }

        $message = match ($validated['action']) {
            'verify_shift' => "{$result['processed']} shift presensi berhasil di-ACC (sesuai){$skippedSuffix}.",
            'escalate' => "{$result['processed']} eskalasi berhasil dikirim ke Guru Pembimbing"
                .($result['wa_sent'] > 0 ? " ({$result['wa_sent']} melalui notifikasi & WA Gateway)" : ' (melalui notifikasi aplikasi)')
                ."{$skippedSuffix}.",
            'delete' => "{$result['processed']} data presensi berhasil dihapus{$skippedSuffix}.",
        };

        return back()->with('success', $message);
    }
}
