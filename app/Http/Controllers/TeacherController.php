<?php

namespace App\Http\Controllers;

use App\Models\Assessment;
use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\Company;
use App\Models\IncidentReport;
use App\Models\Journal;
use App\Models\JournalPhoto;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\StudentPasswordResetRequest;
use App\Models\StudentPkl;
use App\Models\SupervisionAssignment;
use App\Models\SupervisionVisit;
use App\Models\User;
use App\Services\AssessmentService;
use App\Services\AttendanceService;
use App\Services\AuditLogService;
use App\Services\ImageCompressionService;
use App\Services\IncidentReportService;
use App\Services\JournalService;
use App\Services\PdfReportAssetService;
use App\Services\SecureFileService;
use App\Services\StudentPasswordService;
use App\Services\SupervisionService;
use App\Services\TeacherDashboardService;
use App\Services\TeacherMonitoringService;
use App\Services\WhatsAppGatewayService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TeacherController extends Controller
{
    protected function getTeacher()
    {
        $teacher = Auth::user()->teacher;
        if (! $teacher) {
            abort(403, 'Profil guru pembimbing tidak ditemukan.');
        }

        return $teacher;
    }

    public function dashboard(TeacherDashboardService $dashboardService)
    {
        $teacher = $this->getTeacher();

        return view('teacher.dashboard', $dashboardService->buildDashboardData($teacher, Auth::user()));
    }

    /**
     * Daftar seluruh siswa binaan guru pembimbing (baik yang sudah mulai PKL maupun belum).
     */
    public function students(Request $request)
    {
        $teacher = $this->getTeacher();
        $schoolId = Auth::user()->school_id;

        $search = trim((string) $request->input('search', ''));
        $status = trim((string) $request->input('status', ''));

        $baseQuery = StudentPkl::where('teacher_id', $teacher->id)
            ->whereIn('status', ['assigned', 'active'])
            ->where('school_id', $schoolId);

        $totalCount = (clone $baseQuery)->count();
        $startedCount = (clone $baseQuery)
            ->whereHas('company', fn ($q) => $q->where('is_pkl_started', true))
            ->count();
        $notStartedCount = max(0, $totalCount - $startedCount);

        $stats = [
            'total' => $totalCount,
            'started' => $startedCount,
            'not_started' => $notStartedCount,
        ];

        $query = (clone $baseQuery)
            ->with(['student.user.profile', 'student.class.major', 'company', 'pklPeriod']);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->whereHas('student.user', function ($uq) use ($search) {
                    $uq->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                })
                    ->orWhereHas('student', function ($sq) use ($search) {
                        $sq->where('nisn', 'like', "%{$search}%")
                            ->orWhere('nis', 'like', "%{$search}%");
                    })
                    ->orWhereHas('company', function ($cq) use ($search) {
                        $cq->where('name', 'like', "%{$search}%");
                    });
            });
        }

        if ($status === 'started') {
            $query->whereHas('company', fn ($q) => $q->where('is_pkl_started', true));
        } elseif ($status === 'not_started') {
            $query->where(function ($q) {
                $q->whereNull('company_id')
                    ->orWhereHas('company', fn ($cq) => $cq->where('is_pkl_started', false));
            });
        }

        $placements = $query->latest('id')->paginate(20)->withQueryString();

        $pendingResetRequests = StudentPasswordResetRequest::where('teacher_id', $teacher->id)
            ->where('status', 'pending')
            ->with('student.user')
            ->latest()
            ->get();

        return view('teacher.students', compact(
            'placements',
            'stats',
            'pendingResetRequests',
            'search',
            'status'
        ));
    }

    public function resetStudentPassword(Request $request, Student $student, StudentPasswordService $passwordService)
    {
        $teacher = $this->getTeacher();
        $assignment = StudentPkl::where('teacher_id', $teacher->id)
            ->where('student_id', $student->id)
            ->whereIn('status', ['assigned', 'active'])
            ->where('school_id', Auth::user()->school_id)
            ->firstOrFail();

        abort_unless($student->user?->role === 'siswa', 403, 'Akun target bukan akun siswa.');

        $validated = $request->validate([
            'new_password' => ['nullable', 'string', 'min:8', 'max:100'],
        ], [
            'new_password.min' => 'Kata sandi baru minimal 8 karakter. Kosongkan untuk dibuatkan otomatis.',
        ]);

        $result = $passwordService->resetPassword(
            student: $student,
            actor: Auth::user(),
            customPassword: $validated['new_password'] ?? null,
            requirePasswordChange: true,
            actorRoleLabel: 'guru pembimbing',
            credentialContext: "Siswa Bimbingan {$student->user->name}",
            extraAuditMeta: ['student_pkl_id' => $assignment->id, 'teacher_id' => $teacher->id]
        );

        return back()
            ->with('success', $result['success_message'])
            ->with('temporary_credential', $result['credential_payload']);
    }

    public function monitoring(Request $request, TeacherMonitoringService $monitoringService)
    {
        $teacher = $this->getTeacher();
        $data = $monitoringService->getMonitoringData($teacher, $request->only(['date', 'status']));

        return view('teacher.monitoring', $data);
    }

    public function overrideAttendance(Request $request, AttendanceService $attendanceService)
    {
        $teacher = $this->getTeacher();

        $request->validate([
            'student_pkl_id' => ['required', 'integer'],
            'date' => ['required', 'date', 'before_or_equal:today'],
            'override_scope' => ['nullable', 'in:checkin,checkout,full'],
            'status' => ['required_unless:override_scope,checkout', 'nullable', 'in:hadir,terlambat,izin,sakit,dinas_luar,luar_kantor,alfa'],
            'checkin_time' => ['nullable', 'date_format:H:i,H:i:s'],
            'checkout_time' => ['required_if:override_scope,checkout', 'nullable', 'date_format:H:i,H:i:s'],
            'clear_checkout' => ['nullable', 'boolean'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ], [
            'student_pkl_id.required' => 'Pilih siswa binaan terlebih dahulu.',
            'date.before_or_equal' => 'Tanggal presensi tidak boleh melebihi hari ini.',
            'status.required_unless' => 'Pilih status kehadiran terlebih dahulu.',
            'checkin_time.date_format' => 'Format jam masuk tidak valid (gunakan HH:MM).',
            'checkout_time.required_if' => 'Jam pulang wajib diisi untuk override absen pulang.',
            'checkout_time.date_format' => 'Format jam pulang tidak valid (gunakan HH:MM).',
            'reason.required' => 'Wajib mencantumkan alasan override (misal: kendala HP siswa rusak).',
            'reason.min' => 'Alasan override minimal 5 karakter.',
        ]);

        $spkl = StudentPkl::where('id', $request->student_pkl_id)
            ->where('teacher_id', $teacher->id)
            ->firstOrFail();

        $attendance = $attendanceService->overrideAttendanceByTeacher($spkl, $teacher, $request->all());
        $dateFormatted = Carbon::parse($request->date)->format('d/m/Y');

        if ($request->input('override_scope') === 'checkout') {
            return back()->with('success', "Override absen pulang {$spkl->student->user->name} tanggal {$dateFormatted} berhasil dicatat (".substr((string) $attendance->checkout_time, 0, 5).' WIB).');
        }

        return back()->with('success', "Presensi {$spkl->student->user->name} tanggal {$dateFormatted} berhasil di-override menjadi ".strtoupper(str_replace('_', ' ', $attendance->status)).'.');
    }

    public function verifyShift(Request $request, Attendance $attendance, AttendanceService $attendanceService)
    {
        $teacher = $this->getTeacher();
        $spkl = $attendance->studentPkl()->with(['student.user', 'company'])->firstOrFail();

        if ((int) $spkl->teacher_id !== (int) $teacher->id) {
            abort(403, 'Akses ditolak: Anda bukan guru pembimbing yang ditugaskan untuk siswa ini.');
        }

        $validated = $request->validate([
            'action' => ['required', 'in:verify,correct'],
            'work_group_id' => ['required_if:action,correct', 'nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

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

    public function requests()
    {
        $teacher = $this->getTeacher();
        $spklIds = StudentPkl::where('teacher_id', $teacher->id)->pluck('id');

        $requests = AttendanceRequest::whereIn('student_pkl_id', $spklIds)
            ->forTeacherReview()
            ->with(['studentPkl.student.user', 'studentPkl.company'])
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        $baseStatsQuery = AttendanceRequest::whereIn('student_pkl_id', $spklIds)->forTeacherReview();
        $stats = [
            'total' => (clone $baseStatsQuery)->count(),
            'pending' => (clone $baseStatsQuery)->where('status', 'pending')->count(),
            'approved' => (clone $baseStatsQuery)->where('status', 'approved')->count(),
            'rejected' => (clone $baseStatsQuery)->where('status', 'rejected')->count(),
        ];

        return view('teacher.requests', compact('requests', 'stats'));
    }

    public function processRequest(Request $request, AttendanceRequest $attRequest, AttendanceService $attendanceService)
    {
        $teacher = $this->getTeacher();
        if ($attRequest->studentPkl->teacher_id !== $teacher->id) {
            abort(403, 'Akses ditolak: Anda bukan guru pembimbing yang ditugaskan untuk siswa ini.');
        }

        $request->validate([
            'action' => ['required', 'in:approve,reject'],
            'reviewer_notes' => ['nullable', 'string', 'max:255'],
        ]);

        $attendanceService->processRequest($attRequest, $request->action, $request->reviewer_notes, Auth::user());

        $actionText = ($request->action === 'approve') ? 'disetujui' : 'ditolak';

        return back()->with('success', "Permohonan presensi siswa berhasil {$actionText}.");
    }

    public function journals(Request $request)
    {
        $teacher = $this->getTeacher();
        $studentPkls = StudentPkl::where('teacher_id', $teacher->id)
            ->with([
                'student.user',
                'student.class.major',
                'company',
                'journals' => fn ($q) => $q->orderBy('date', 'desc')->with([
                    'photos',
                    'approvals.approver',
                    'learningObjectives',
                ]),
            ])
            ->withCount([
                'journals',
                'journals as approved_journals_count' => fn ($q) => $q->where('status', 'approved'),
                'journals as revision_journals_count' => fn ($q) => $q->where('status', 'revision'),
                'journals as pending_guru_journals_count' => fn ($q) => $q->where(function ($pq) {
                    $pq->where('status', 'review_guru')
                        ->orWhere(function ($sub) {
                            $sub->where('status', 'submitted')
                                ->whereHas('studentPkl.company', fn ($c) => $c->where('requires_industry_approval', false));
                        });
                }),
            ])
            ->get();

        $studentPkls->each(function (StudentPkl $sp): void {
            $sp->journals->each->setRelation('studentPkl', $sp);
        });

        $spklIds = $studentPkls->pluck('id');

        $query = Journal::whereIn('student_pkl_id', $spklIds)
            ->with(['studentPkl.student.user', 'studentPkl.student.class', 'studentPkl.company', 'photos', 'approvals.approver', 'learningObjectives']);

        if ($request->filled('student_pkl_id')) {
            $query->where('student_pkl_id', $request->student_pkl_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('date')) {
            $query->whereDate('date', $request->date);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('activity_description', 'like', "%{$search}%")
                    ->orWhereHas('studentPkl.student.user', fn ($u) => $u->where('name', 'like', "%{$search}%"));
            });
        }

        $journals = $query->orderByRaw("CASE WHEN status = 'review_guru' THEN 1 WHEN status = 'submitted' THEN 2 ELSE 3 END")
            ->orderBy('date', 'desc')
            ->paginate(20)
            ->withQueryString();

        $baseStatsQuery = Journal::whereIn('student_pkl_id', $spklIds);
        $stats = [
            'total' => (clone $baseStatsQuery)->count(),
            'pending_guru' => (clone $baseStatsQuery)->where(function ($q) {
                $q->where('status', 'review_guru')
                    ->orWhere(function ($sub) {
                        $sub->where('status', 'submitted')
                            ->whereHas('studentPkl.company', fn ($c) => $c->where('requires_industry_approval', false));
                    });
            })->count(),
            'approved' => (clone $baseStatsQuery)->where('status', 'approved')->count(),
            'revision' => (clone $baseStatsQuery)->where('status', 'revision')->count(),
        ];

        return view('teacher.journals', compact('journals', 'studentPkls', 'stats'));
    }

    public function processJournal(Request $request, Journal $journal, JournalService $journalService)
    {
        $teacher = $this->getTeacher();
        if ($journal->studentPkl->teacher_id !== $teacher->id) {
            abort(403, 'Akses ditolak: Anda bukan guru pembimbing yang ditugaskan untuk siswa ini.');
        }

        $request->validate([
            'action' => ['required', 'in:approve,revision'],
            'notes' => ['nullable', 'string', 'max:500'],
            'tab' => ['nullable', 'string', 'in:students,pending,table'],
        ]);

        $activeTab = $request->input('tab', 'pending');

        try {
            if ($request->action === 'approve') {
                $journalService->approve($journal, Auth::user(), $request->notes);

                return back()->with('success', 'Jurnal berhasil disetujui (Status Final Approved).')->with('active_tab', $activeTab);
            } else {
                if (empty($request->notes)) {
                    return back()->withErrors(['notes' => 'Catatan wajib diisi saat meminta revisi jurnal.'])->with('active_tab', $activeTab);
                }
                $journalService->requestRevision($journal, Auth::user(), $request->notes);

                return back()->with('success', 'Catatan revisi berhasil dikirimkan ke siswa.')->with('active_tab', $activeTab);
            }
        } catch (\Exception $e) {
            return back()->withErrors(['status' => $e->getMessage()])->with('active_tab', $activeTab);
        }
    }

    public function assessments()
    {
        $teacher = $this->getTeacher();
        $studentPkls = StudentPkl::where('teacher_id', $teacher->id)
            ->with(['student.user', 'student.class.major', 'company', 'assessment', 'pklPeriod'])
            ->get()
            ->filter(fn (StudentPkl $sp) => $sp->isAssessmentTarget())
            ->values();

        $schoolId = Auth::user()->school_id;
        $weightDudi = (float) (SchoolSetting::where('school_id', $schoolId)->where('key', 'weight_dudi')->value('value') ?? 60);
        $weightGuru = (float) (SchoolSetting::where('school_id', $schoolId)->where('key', 'weight_guru')->value('value') ?? 40);

        return view('teacher.assessments', compact('studentPkls', 'weightDudi', 'weightGuru'));
    }

    public function storeAssessment(Request $request, AssessmentService $assessmentService)
    {
        $teacher = $this->getTeacher();

        $request->validate([
            'student_pkl_id' => ['required', 'exists:student_pkl,id'],
            'score_teacher_report' => ['required', 'numeric', 'min:0', 'max:100'],
            'notes_teacher' => ['nullable', 'string'],
        ]);

        $spkl = StudentPkl::findOrFail($request->student_pkl_id);

        if ($spkl->teacher_id !== $teacher->id) {
            abort(403, 'Akses ditolak: Anda bukan guru pembimbing yang ditugaskan untuk siswa ini.');
        }

        // Thread-safe and atomic assessment scoring
        $assessmentService->saveTeacherAssessment($spkl, [
            'score_teacher_report' => $request->score_teacher_report,
            'notes_teacher' => $request->notes_teacher,
        ]);

        return back()->with('success', 'Nilai pembimbingan dan laporan sekolah berhasil disimpan. Nilai akhir telah dikalkulasi.');
    }

    public function reports()
    {
        $teacher = $this->getTeacher();
        $studentPkls = StudentPkl::where('teacher_id', $teacher->id)
            ->with(['student.user', 'student.class.major', 'company', 'assessment'])
            ->withCount([
                'attendances',
                'journals as approved_journals_count' => fn ($q) => $q->where('status', 'approved'),
            ])
            ->get();

        return view('teacher.reports', compact('studentPkls'));
    }

    public function downloadPdf(Request $request, StudentPkl $spkl)
    {
        $teacher = $this->getTeacher();
        if ($spkl->teacher_id !== $teacher->id) {
            abort(403);
        }

        $includePhotos = $request->boolean('include_photos', false);

        $journalRelations = ['learningObjectives'];
        if ($includePhotos) {
            $journalRelations[] = 'photos';
        }

        $spkl->load([
            'school',
            'student.user',
            'student.class.major',
            'company',
            'supervisor.user',
            'teacher.user',
            'pklPeriod',
            'attendances' => fn ($q) => $q->orderBy('date', 'asc'),
            'journals' => fn ($q) => $q->where('status', 'approved')->with($journalRelations)->orderBy('date', 'asc'),
            'assessment',
        ]);

        $settings = SchoolSetting::where('school_id', $spkl->school_id)->pluck('value', 'key');

        $pdfAssets = app(PdfReportAssetService::class)->buildReportViewAssets($spkl->school, 72, 200);
        $schoolLogoBase64 = $pdfAssets['hasCustomSchoolLogo'] ? $pdfAssets['logoUri'] : null;

        if ($includePhotos) {
            ini_set('memory_limit', '512M');
            if (PHP_SAPI !== 'cli') {
                @set_time_limit(180);
            }

            $secureService = app(SecureFileService::class);
            $compressor = app(ImageCompressionService::class);
            foreach ($spkl->journals as $journal) {
                foreach ($journal->photos as $photo) {
                    $photo->base64_data = $this->resolveJournalPhotoDataUri($photo, $secureService, $compressor);
                }
            }
        }

        $pdf = Pdf::loadView('reports.student_pdf', array_merge(
            $pdfAssets,
            compact('spkl', 'settings', 'schoolLogoBase64', 'includePhotos')
        ));
        $pdf->setPaper('a4', 'portrait');

        $sanitizedName = Str::slug($spkl->student->user->name);
        $suffix = $includePhotos ? '_Lengkap_Foto' : '';

        return $pdf->download("Laporan_PKL_{$sanitizedName}{$suffix}.pdf");
    }

    /**
     * Resolusi foto jurnal menjadi Data URI JPEG terkompresi (maks. 640px) untuk penyematan PDF agar hemat memori.
     */
    protected function resolveJournalPhotoDataUri(
        JournalPhoto $photo,
        SecureFileService $secureService,
        ImageCompressionService $compressor
    ): ?string {
        if (empty($photo->photo_path)) {
            return null;
        }

        $disk = $secureService->diskFor($photo->photo_path);
        if (! $disk || ! Storage::disk($disk)->exists($photo->photo_path)) {
            return null;
        }

        $raw = Storage::disk($disk)->get($photo->photo_path);
        if (! is_string($raw) || $raw === '') {
            return null;
        }

        $mime = Storage::disk($disk)->mimeType($photo->photo_path) ?? 'image/jpeg';
        $ext = strtolower(pathinfo($photo->photo_path, PATHINFO_EXTENSION));

        $compressed = $compressor->compressBinary($raw, $ext, $mime, 640, 75);
        if (($compressed['mime'] ?? '') === 'image/heic') {
            return null;
        }

        $outMime = $compressed['mime'] ?? $mime;
        $outData = $compressed['data'] ?? $raw;

        return 'data:'.$outMime.';base64,'.base64_encode($outData);
    }

    public function incidents(Request $request, IncidentReportService $incidentService)
    {
        $teacher = $this->getTeacher();
        $incidents = $incidentService->getIncidentsForTeacher($teacher, $request->only(['status', 'urgency']));

        $spklIds = StudentPkl::where('teacher_id', $teacher->id)->pluck('id');
        $stats = [
            'total' => IncidentReport::whereIn('student_pkl_id', $spklIds)->count(),
            'open' => IncidentReport::whereIn('student_pkl_id', $spklIds)->whereIn('status', ['submitted', 'in_progress'])->count(),
            'critical' => IncidentReport::whereIn('student_pkl_id', $spklIds)->where('urgency', 'critical')->count(),
            'resolved' => IncidentReport::whereIn('student_pkl_id', $spklIds)->where('status', 'resolved')->count(),
        ];

        return view('teacher.incidents', compact('incidents', 'stats'));
    }

    public function followupIncident(Request $request, IncidentReport $report, IncidentReportService $incidentService)
    {
        $teacher = $this->getTeacher();
        if ($report->studentPkl->teacher_id !== $teacher->id) {
            abort(403, 'Akses ditolak: Anda bukan guru pembimbing yang ditugaskan untuk siswa ini.');
        }

        $validated = $request->validate([
            'action_note' => ['required', 'string', 'max:1000'],
            'status' => ['nullable', 'in:in_progress,resolved,dismissed'],
        ]);

        $incidentService->addFollowup($report, Auth::user(), $validated['action_note'], $validated['status'] ?? null);

        return back()->with('success', 'Tindak lanjut laporan kendala berhasil dicatat.');
    }

    public function supervisions(Request $request, SupervisionService $supervisionService)
    {
        $teacher = $this->getTeacher();
        $assignedTargets = $supervisionService->getAssignedTargetsForTeacher($teacher);
        $visits = $supervisionService->getVisitsForTeacher(
            $teacher,
            $request->only(['company_id', 'stage', 'role_scope'])
        );

        $formOptions = $supervisionService->getVisitFormOptionsForTeacher($teacher);
        $companies = $formOptions['companies'];
        $periods = $formOptions['periods'];

        $filterCompanies = $companies
            ->concat($visits->getCollection()->pluck('company'))
            ->filter()
            ->unique('id')
            ->sortBy('name')
            ->values();

        $pendingAssignedTargets = $assignedTargets->where('is_completed', false)->values();
        $completedAssignedTargets = $assignedTargets->where('is_completed', true)->values();

        $stats = [
            'pending_tasks' => $pendingAssignedTargets->count(),
            'total' => $visits->total(),
            'this_month' => SupervisionVisit::where('school_id', Auth::user()->school_id)
                ->where(function ($q) use ($teacher) {
                    $q->where('teacher_id', $teacher->id)
                        ->orWhereHas('studentPkls', fn ($sq) => $sq->where('student_pkl.teacher_id', $teacher->id));
                })
                ->whereYear('visit_date', now()->year)
                ->whereMonth('visit_date', now()->month)
                ->count(),
            'companies_count' => $filterCompanies->count(),
        ];

        return view('teacher.supervisions', compact(
            'teacher',
            'visits',
            'companies',
            'filterCompanies',
            'periods',
            'stats',
            'pendingAssignedTargets',
            'completedAssignedTargets'
        ));
    }

    /**
     * Halaman briefing read-only siswa untuk petugas monitoring (otomatis tertutup saat laporan selesai).
     */
    public function monitoringBriefing(SupervisionAssignment $assignment, Company $company, SupervisionService $supervisionService)
    {
        $teacher = $this->getTeacher();
        $briefing = $supervisionService->getReadOnlyBriefingForAssignmentCompany($teacher, $assignment, $company);

        if (! $briefing) {
            return redirect()->route('guru.supervisions')
                ->with('error', 'Akses monitoring read-only telah ditutup karena laporan kunjungan untuk perusahaan ini sudah selesai atau tidak ditemukan.');
        }

        return view('teacher.supervision-briefing', compact('teacher', 'briefing'));
    }

    public function storeSupervision(Request $request, SupervisionService $supervisionService)
    {
        $teacher = $this->getTeacher();
        $schoolId = Auth::user()->school_id;

        $validated = $request->validate([
            'company_id' => [
                'required',
                Rule::exists('companies', 'id')->where('school_id', $schoolId),
            ],
            'pkl_period_id' => [
                'required',
                Rule::exists('pkl_periods', 'id')->where('school_id', $schoolId),
            ],
            'supervision_assignment_id' => ['nullable', 'integer'],
            'student_pkl_ids' => ['nullable', 'array'],
            'student_pkl_ids.*' => ['integer'],
            'stage' => ['required', 'in:penyerahan,monitoring_1,monitoring_2,penjemputan,insidental'],
            'visit_date' => ['required', 'date'],
            'student_progress_summary' => ['required', 'string', 'min:10'],
            'company_feedback' => ['required', 'string', 'min:10'],
            'follow_up_agreement' => ['nullable', 'string'],
            'photo_with_students' => ['nullable', 'image', 'max:4096'],
            'photo_with_supervisor' => ['nullable', 'image', 'max:4096'],
        ]);

        $supervisionService->createVisit(
            $teacher,
            $validated,
            $request->file('photo_with_students'),
            $request->file('photo_with_supervisor')
        );

        return redirect()->route('guru.supervisions')->with('success', 'Log kunjungan supervisi berhasil dicatat dan Berita Acara siap diunduh.');
    }

    public function downloadBeritaAcaraPdf(SupervisionVisit $supervisionVisit, SupervisionService $supervisionService)
    {
        $this->getTeacher();

        if (! $supervisionService->canViewVisit(Auth::user(), $supervisionVisit)) {
            abort(403, 'Akses ditolak: Anda tidak memiliki wewenang untuk mengunduh dokumen Berita Acara ini.');
        }

        try {
            $pdf = $supervisionService->generateBeritaAcaraPdf($supervisionVisit);

            return $pdf->download($supervisionService->buildBeritaAcaraFilename($supervisionVisit));
        } catch (\Throwable $e) {
            Log::error("Download Berita Acara PDF gagal (Visit ID: {$supervisionVisit->id}): ".$e->getMessage(), [
                'exception' => $e,
            ]);

            return back()->with('error', 'Gagal memproses pengunduhan dokumen Berita Acara PDF: '.$e->getMessage());
        }
    }

    /**
     * Pembaruan profil mandiri oleh Guru Pembimbing (Nama, NIP, dan Nomor HP/WhatsApp).
     */
    public function updateProfile(Request $request)
    {
        $teacher = $this->getTeacher();
        /** @var User $user */
        $user = Auth::user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'nip' => ['nullable', 'string', 'max:30'],
            'phone' => ['nullable', 'string', 'max:25'],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'name.max' => 'Nama lengkap maksimal 100 karakter.',
            'nip.max' => 'NIP maksimal 30 karakter.',
            'phone.max' => 'Nomor HP/WhatsApp maksimal 25 karakter.',
        ]);

        $normalizedPhone = null;
        if (filled($validated['phone'] ?? null)) {
            $normalizedPhone = WhatsAppGatewayService::normalizePhoneNumber($validated['phone']);
            if (! WhatsAppGatewayService::isValidIndonesianNumber($normalizedPhone)) {
                return back()
                    ->withErrors(['phone' => 'Format nomor HP/WhatsApp tidak valid. Gunakan format 08xx atau 628xx (minimal 10 digit).'])
                    ->withInput();
            }
        }

        $nip = filled($validated['nip'] ?? null) ? trim($validated['nip']) : null;

        DB::transaction(function () use ($user, $teacher, $validated, $nip, $normalizedPhone) {
            $user->update([
                'name' => trim($validated['name']),
                'wa_number' => $normalizedPhone,
            ]);

            $user->profile()->updateOrCreate(
                ['user_id' => $user->id],
                ['phone' => $normalizedPhone]
            );

            $teacher->update([
                'nip' => $nip,
            ]);
        });

        AuditLogService::log(
            action: 'teacher_profile_updated',
            module: 'profile',
            description: "Guru pembimbing {$user->name} memperbarui profil mandiri (NIP/Nama/Nomor HP)."
        );

        return back()->with('success', 'Profil guru pembimbing berhasil diperbarui.');
    }
}
