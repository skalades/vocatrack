<?php

namespace App\Http\Controllers\AdminSekolah;

use App\Models\Student;
use App\Services\AuditLogService;
use App\Services\StudentActivityArchiveService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class StudentArchiveController extends BaseAdminSekolahController
{
    public function __construct(
        protected StudentActivityArchiveService $archiveService
    ) {}

    public function index()
    {
        $schoolId = $this->getSchoolId();

        $students = Student::whereHas('user', fn ($q) => $q->where('school_id', $schoolId))
            ->with([
                'user:id,school_id,name,email',
                'class.major:id,code,name',
                'activePkl.company:id,name',
                'studentPkls' => fn ($q) => $q->withCount(['attendances', 'journals']),
            ])
            ->get()
            ->each(function (Student $student) {
                $student->setAttribute('attendances_count', $student->studentPkls->sum('attendances_count'));
                $student->setAttribute('journals_count', $student->studentPkls->sum('journals_count'));
            })
            ->sortBy(fn ($s) => strtolower($s->user->name ?? ''))
            ->values();

        return view('adminsekolah.student-archive', compact('students'));
    }

    public function export(Request $request)
    {
        $schoolId = $this->getSchoolId();

        $validated = $request->validate([
            'student_id' => ['required', 'integer'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ]);

        $student = Student::whereHas('user', fn ($q) => $q->where('school_id', $schoolId))
            ->with(['user', 'class.major'])
            ->findOrFail($validated['student_id']);

        try {
            $result = $this->archiveService->exportStudentZip(
                $schoolId,
                $student,
                $validated['start_date'] ?? null,
                $validated['end_date'] ?? null
            );
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return back()->with('error', $e->getMessage());
        }

        AuditLogService::log(
            'export_zip',
            'student_archive',
            "Mengekspor arsip ZIP aktivitas PKL siswa {$student->user->name} (NIS: {$student->nis})",
            null,
            Auth::user(),
            null,
            $result['stats']
        );

        return response()->download($result['path'], $result['filename'])->deleteFileAfterSend(true);
    }

    public function import(Request $request)
    {
        $schoolId = $this->getSchoolId();

        $validated = $request->validate([
            'archive' => ['required', 'file', 'mimes:zip', 'max:51200'],
            'student_id' => ['nullable', 'integer'],
            'conflict_mode' => ['nullable', 'in:overwrite_alfa,overwrite_all,skip_existing'],
        ]);

        $targetStudent = null;
        if (!empty($validated['student_id'])) {
            $targetStudent = Student::whereHas('user', fn ($q) => $q->where('school_id', $schoolId))
                ->with(['user', 'class.major'])
                ->findOrFail($validated['student_id']);
        }

        $conflictMode = $validated['conflict_mode'] ?? StudentActivityArchiveService::CONFLICT_OVERWRITE_ALFA;

        try {
            $summary = $this->archiveService->importStudentZip(
                $schoolId,
                $request->file('archive')->getRealPath(),
                $targetStudent,
                $conflictMode,
                Auth::id()
            );
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            return back()->with('error', $e->getMessage());
        }

        AuditLogService::log(
            'import_zip',
            'student_archive',
            "Mengimpor arsip ZIP aktivitas PKL untuk siswa {$summary['student_name']} (NIS: {$summary['student_nis']})",
            null,
            Auth::user(),
            null,
            $summary
        );

        $msg = "Import ZIP selesai untuk {$summary['student_name']}: "
            . ($summary['attendances_created'] + $summary['attendances_updated']) . " presensi diproses "
            . "({$summary['attendances_alfa_replaced']} menggantikan alfa), "
            . ($summary['journals_created'] + $summary['journals_updated']) . " jurnal, "
            . "{$summary['files_restored']} file foto dipulihkan.";

        return back()->with('success', $msg)->with('import_summary', $summary);
    }
}
