<?php

namespace App\Http\Controllers;

use App\Models\Assessment;
use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\Journal;
use App\Models\SchoolSetting;
use App\Models\StudentPkl;
use App\Services\AnnouncementService;
use App\Services\AssessmentService;
use App\Services\AttendanceService;
use App\Services\JournalService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SupervisorController extends Controller
{
    protected function getSupervisor()
    {
        $supervisor = Auth::user()->supervisor;
        if (! $supervisor) {
            abort(403, 'Profil pembimbing DU/DI tidak ditemukan.');
        }

        return $supervisor;
    }

    public function dashboard(AnnouncementService $announcementService)
    {
        $supervisor = $this->getSupervisor();
        $company = $supervisor->company;

        $today = Carbon::today();
        $studentPkls = StudentPkl::where('company_id', $company->id)
            ->with(['company', 'student.user', 'student.class', 'pklPeriod'])
            ->get()
            ->filter(fn (StudentPkl $sp) => $sp->status === 'active' && $sp->coversDate($today))
            ->values();
        $spklIds = $studentPkls->pluck('id');

        $todayAttendances = Attendance::whereIn('student_pkl_id', $spklIds)
            ->where('date', $today->toDateString())
            ->with('studentPkl.student.user')
            ->get();

        $pendingRequests = AttendanceRequest::whereIn('student_pkl_id', $spklIds)
            ->whereIn('type', ['dinas_luar', 'luar_kantor'])
            ->where('status', 'pending')
            ->count();

        $pendingJournals = Journal::whereIn('student_pkl_id', $spklIds)
            ->where('status', 'submitted')
            ->count();

        $recentAnnouncements = $announcementService->getLatestForUser(Auth::user(), 3);

        return view('dudi.dashboard', compact(
            'company',
            'studentPkls',
            'todayAttendances',
            'pendingRequests',
            'pendingJournals',
            'recentAnnouncements'
        ));
    }

    public function attendances(Request $request)
    {
        $supervisor = $this->getSupervisor();
        $spklIds = StudentPkl::where('company_id', $supervisor->company_id)->pluck('id');

        $query = Attendance::whereIn('student_pkl_id', $spklIds)
            ->with(['studentPkl.student.user', 'studentPkl.student.class', 'studentPkl.company.workGroups', 'workGroup', 'shiftVerifiedBy'])
            ->orderBy('date', 'desc');

        if ($request->filled('date')) {
            $query->where('date', $request->date);
        }

        $attendances = $query->paginate(20)->withQueryString();

        $baseStatsQuery = Attendance::whereIn('student_pkl_id', $spklIds);
        if ($request->filled('date')) {
            $baseStatsQuery->where('date', $request->date);
        }
        $stats = [
            'total' => (clone $baseStatsQuery)->count(),
            'in_radius' => (clone $baseStatsQuery)->where('is_within_radius', true)->count(),
            'out_radius' => (clone $baseStatsQuery)->where('is_within_radius', false)->count(),
            'on_time' => (clone $baseStatsQuery)->where('status', 'hadir')->count(),
        ];

        return view('dudi.attendances', compact('attendances', 'stats'));
    }

    public function verifyShift(Request $request, Attendance $attendance, AttendanceService $attendanceService)
    {
        $supervisor = $this->getSupervisor();
        $spkl = $attendance->studentPkl()->with(['student.user', 'company'])->firstOrFail();

        if ((int) $spkl->company_id !== (int) $supervisor->company_id) {
            abort(403, 'Akses ditolak: Siswa ini tidak ditempatkan pada mitra industri Anda.');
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
        $supervisor = $this->getSupervisor();
        $spklIds = StudentPkl::where('company_id', $supervisor->company_id)->pluck('id');

        $requests = AttendanceRequest::whereIn('student_pkl_id', $spklIds)
            ->whereIn('type', ['dinas_luar', 'luar_kantor'])
            ->with(['studentPkl.student.user'])
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        $baseStatsQuery = AttendanceRequest::whereIn('student_pkl_id', $spklIds)->whereIn('type', ['dinas_luar', 'luar_kantor']);
        $stats = [
            'total' => (clone $baseStatsQuery)->count(),
            'pending' => (clone $baseStatsQuery)->where('status', 'pending')->count(),
            'approved' => (clone $baseStatsQuery)->where('status', 'approved')->count(),
            'rejected' => (clone $baseStatsQuery)->where('status', 'rejected')->count(),
        ];

        return view('dudi.requests', compact('requests', 'stats'));
    }

    public function processRequest(Request $request, AttendanceRequest $attRequest, AttendanceService $attendanceService)
    {
        $supervisor = $this->getSupervisor();
        if ($attRequest->studentPkl->company_id !== $supervisor->company_id) {
            abort(403, 'Akses ditolak: Siswa ini tidak ditempatkan pada mitra industri Anda.');
        }

        $request->validate([
            'action' => ['required', 'in:approve,reject'],
            'reviewer_notes' => ['nullable', 'string', 'max:255'],
        ]);

        $attendanceService->processRequest($attRequest, $request->action, $request->reviewer_notes, Auth::user());

        $actionText = ($request->action === 'approve') ? 'disetujui' : 'ditolak';

        return back()->with('success', "Permohonan penugasan dinas/WFH berhasil {$actionText}.");
    }

    public function bulkProcessRequests(Request $request, AttendanceService $attendanceService)
    {
        $request->validate([
            'request_ids' => ['required', 'array', 'min:1'],
            'request_ids.*' => ['integer', 'exists:attendance_requests,id'],
            'action' => ['required', 'in:approve,reject'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $result = $attendanceService->bulkProcessRequests(
            $request->request_ids,
            $request->action,
            $request->notes,
            Auth::user()
        );

        $actionText = ($request->action === 'approve') ? 'disetujui' : 'ditolak';

        return back()->with('success', "Berhasil memproses massal: {$result['processed']} permohonan telah {$actionText} (Dilewati: {$result['skipped']}).");
    }

    public function journals(Request $request)
    {
        $supervisor = $this->getSupervisor();
        $studentPkls = StudentPkl::where('company_id', $supervisor->company_id)
            ->with([
                'student.user',
                'student.class.major',
                'company',
                'journals' => fn ($q) => $q->orderBy('date', 'desc')->with(['photos', 'approvals.approver', 'learningObjectives']),
            ])
            ->withCount([
                'journals',
                'journals as pending_dudi_journals_count' => fn ($q) => $q->where('status', 'submitted'),
                'journals as approved_level1_journals_count' => fn ($q) => $q->whereIn('status', ['review_guru', 'approved']),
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

        $journals = $query->orderByRaw("CASE WHEN status = 'submitted' THEN 1 ELSE 2 END")
            ->orderBy('date', 'desc')
            ->paginate(20)
            ->withQueryString();

        $baseStatsQuery = Journal::whereIn('student_pkl_id', $spklIds);
        $stats = [
            'total' => (clone $baseStatsQuery)->count(),
            'pending_dudi' => (clone $baseStatsQuery)->where('status', 'submitted')->count(),
            'approved_level1' => (clone $baseStatsQuery)->whereIn('status', ['review_guru', 'approved'])->count(),
            'revision' => (clone $baseStatsQuery)->where('status', 'revision')->count(),
        ];

        return view('dudi.journals', compact('journals', 'studentPkls', 'stats'));
    }

    public function processJournal(Request $request, Journal $journal, JournalService $journalService)
    {
        $supervisor = $this->getSupervisor();
        if ($journal->studentPkl->company_id !== $supervisor->company_id) {
            abort(403, 'Akses ditolak: Siswa ini tidak ditempatkan pada mitra industri Anda.');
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

                return back()->with('success', 'Jurnal berhasil disetujui tingkat 1 (Diteruskan ke Guru Pembimbing).')->with('active_tab', $activeTab);
            } else {
                if (empty($request->notes)) {
                    return back()->withErrors(['notes' => 'Catatan wajib diisi saat meminta revisi jurnal.'])->with('active_tab', $activeTab);
                }
                $journalService->requestRevision($journal, Auth::user(), $request->notes);

                return back()->with('success', 'Catatan revisi jurnal berhasil dikirimkan ke siswa.')->with('active_tab', $activeTab);
            }
        } catch (\Exception $e) {
            return back()->withErrors(['status' => $e->getMessage()])->with('active_tab', $activeTab);
        }
    }

    public function bulkProcessJournals(Request $request, JournalService $journalService)
    {
        $request->validate([
            'journal_ids' => ['required', 'array', 'min:1'],
            'journal_ids.*' => ['integer', 'exists:journals,id'],
            'action' => ['required', 'in:approve,revision'],
            'notes' => ['nullable', 'string', 'max:500'],
            'tab' => ['nullable', 'string', 'in:students,pending,table'],
        ]);

        $activeTab = $request->input('tab', 'table');

        if ($request->action === 'revision' && empty($request->notes)) {
            return back()->withErrors(['notes' => 'Catatan revisi wajib diisi untuk revisi massal.'])->with('active_tab', $activeTab);
        }

        try {
            $result = $journalService->bulkProcess(
                $request->journal_ids,
                $request->action,
                $request->notes,
                Auth::user()
            );

            $actionText = ($request->action === 'approve') ? 'disetujui' : 'diminta revisi';

            return back()->with('success', "Berhasil memproses massal: {$result['processed']} jurnal telah {$actionText} (Dilewati: {$result['skipped']}).")->with('active_tab', $activeTab);
        } catch (\Exception $e) {
            return back()->withErrors(['status' => $e->getMessage()])->with('active_tab', $activeTab);
        }
    }

    public function assessments()
    {
        $supervisor = $this->getSupervisor();
        $studentPkls = StudentPkl::where('company_id', $supervisor->company_id)
            ->with(['student.user', 'student.class.major', 'assessment', 'pklPeriod'])
            ->get()
            ->filter(fn (StudentPkl $sp) => $sp->isAssessmentTarget())
            ->values();

        $schoolId = $studentPkls->first()?->school_id;
        $weightDudi = (float) ($schoolId ? SchoolSetting::where('school_id', $schoolId)->where('key', 'weight_dudi')->value('value') ?? 60 : 60);
        $weightGuru = (float) ($schoolId ? SchoolSetting::where('school_id', $schoolId)->where('key', 'weight_guru')->value('value') ?? 40 : 40);

        return view('dudi.assessments', compact('studentPkls', 'weightDudi', 'weightGuru'));
    }

    public function storeAssessment(Request $request, AssessmentService $assessmentService)
    {
        $supervisor = $this->getSupervisor();

        $request->validate([
            'student_pkl_id' => ['required', 'exists:student_pkl,id'],
            'score_dudi_discipline' => ['required', 'numeric', 'min:0', 'max:100'],
            'score_dudi_technical' => ['required', 'numeric', 'min:0', 'max:100'],
            'score_dudi_initiative' => ['required', 'numeric', 'min:0', 'max:100'],
            'notes_dudi' => ['nullable', 'string'],
        ]);

        $spkl = StudentPkl::findOrFail($request->student_pkl_id);

        if ($spkl->company_id !== $supervisor->company_id) {
            abort(403, 'Akses ditolak: Siswa ini tidak ditempatkan pada mitra industri Anda.');
        }

        // Thread-safe and atomic assessment scoring
        $assessmentService->saveSupervisorAssessment($spkl, [
            'score_dudi_discipline' => $request->score_dudi_discipline,
            'score_dudi_technical' => $request->score_dudi_technical,
            'score_dudi_initiative' => $request->score_dudi_initiative,
            'notes_dudi' => $request->notes_dudi,
        ]);

        return back()->with('success', 'Nilai kompetensi industri berhasil disimpan.');
    }
}
