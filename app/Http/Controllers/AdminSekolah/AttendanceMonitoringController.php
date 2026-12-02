<?php

namespace App\Http\Controllers\AdminSekolah;

use App\Models\AttendanceEscalation;
use App\Models\Company;
use App\Models\Major;
use App\Models\School;
use App\Models\StudentPkl;
use App\Models\Teacher;
use App\Services\AdminAttendanceMonitoringService;
use App\Services\PdfReportAssetService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class AttendanceMonitoringController extends BaseAdminSekolahController
{
    public function index(Request $request, AdminAttendanceMonitoringService $monitoringService)
    {
        $schoolId = $this->getSchoolId();

        $monitoring = $monitoringService->getDailyMonitoringData($schoolId, $request->only([
            'date',
            'major_id',
            'company_id',
            'teacher_id',
            'compliance',
            'search',
        ]));

        $selectedMajorId = $request->query('major_id');
        $majors = Major::where('school_id', $schoolId)->orderBy('name')->get();
        $companies = Company::where('school_id', $schoolId)
            ->with('majors')
            ->forMajorOrCrossMajor($selectedMajorId)
            ->orderBy('name')
            ->get();
        $teachers = Teacher::whereHas('user', fn ($q) => $q->where('school_id', $schoolId))
            ->with(['user', 'majors'])
            ->forMajorOrCrossMajor($selectedMajorId)
            ->get()
            ->sortBy(fn ($t) => mb_strtolower($t->user->name ?? ''))
            ->values();

        return view('adminsekolah.attendance-monitoring', [
            'date' => $monitoring['date'],
            'isSchoolHoliday' => $monitoring['is_school_holiday'],
            'rows' => $monitoring['rows'],
            'stats' => $monitoring['stats'],
            'compliance' => $monitoring['compliance'],
            'majors' => $majors,
            'companies' => $companies,
            'teachers' => $teachers,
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
        if (!empty($filters['major_id']) && $filters['major_id'] !== 'all') {
            $major = Major::where('school_id', $schoolId)->find((int) $filters['major_id']);
            if ($major) {
                $majorLabel = ($major->code ? $major->code . ' — ' : '') . $major->name;
                $selectedMajorCode = $major->code ?: ('jurusan-' . $major->id);
            }
        }

        $companyLabel = 'Semua Perusahaan (DU/DI)';
        if (!empty($filters['company_id']) && $filters['company_id'] !== 'all') {
            $company = Company::where('school_id', $schoolId)->find((int) $filters['company_id']);
            if ($company) {
                $companyLabel = $company->name;
            }
        }

        $teacherLabel = 'Semua Guru Pembimbing';
        if (!empty($filters['teacher_id']) && $filters['teacher_id'] !== 'all') {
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
            'exempt' => 'Izin / Libur / Off Shift',
            default => 'Semua Siswa Aktif',
        };

        $pdfAssets = $pdfAssetService->buildReportViewAssets($school, 60, 200);

        $majorSlug = $selectedMajorCode
            ? preg_replace('/[^A-Za-z0-9\-_]+/', '_', $selectedMajorCode)
            : 'Per_Jurusan';
        $filename = "Laporan_Monitoring_Absensi_Jurnal_{$majorSlug}_{$monitoring['date']}.pdf";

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
            'missing_types.*' => ['in:' . implode(',', array_keys(AttendanceEscalation::TYPE_LABELS))],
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
}
