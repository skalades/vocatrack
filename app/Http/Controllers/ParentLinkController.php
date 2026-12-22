<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\ParentMonitoringService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ParentLinkController extends Controller
{
    public function __construct(
        protected ParentMonitoringService $parentService
    ) {}

    /**
     * Helper untuk mendapatkan School ID pengguna terautentikasi.
     */
    protected function getSchoolId(): int
    {
        return Auth::user()->school_id;
    }

    /**
     * -------------------------------------------------------------
     * BAGIAN ADMIN SEKOLAH
     * -------------------------------------------------------------
     */

    /**
     * Tampilkan halaman kelola link portal orang tua untuk Admin Sekolah.
     */
    public function adminIndex(Request $request)
    {
        $schoolId = $this->getSchoolId();

        $filters = [
            'major_id' => $request->get('major_id', 'all'),
            'class_id' => $request->get('class_id', 'all'),
            'token_status' => $request->get('token_status', 'all'),
            'portal_status' => $request->get('portal_status', 'all'),
            'search' => $request->get('search'),
        ];

        $filterOptions = $this->parentService->getFilterOptions($schoolId);

        $query = $this->parentService->getStudentsQuery($schoolId, $filters);
        $stats = $this->computeStats($schoolId, $filters);

        $students = $query->latest('students.id')->paginate(20)->withQueryString();

        return view('adminsekolah.parent-links', [
            'students' => $students,
            'majors' => $filterOptions['majors'],
            'classes' => $filterOptions['classes'],
            'stats' => $stats,
            'filters' => $filters,
            'roleType' => 'admin',
        ]);
    }

    /**
     * Batch generate token untuk Admin Sekolah.
     */
    public function adminBatchGenerate(Request $request)
    {
        $schoolId = $this->getSchoolId();

        $request->validate([
            'mode' => ['required', 'in:selected,filter'],
            'student_ids' => ['required_if:mode,selected', 'array'],
            'student_ids.*' => ['integer', 'exists:students,id'],
            'force_regenerate' => ['nullable', 'boolean'],
            'major_id' => ['nullable'],
            'class_id' => ['nullable'],
        ]);

        $force = (bool) $request->input('force_regenerate', false);

        if ($request->input('mode') === 'selected') {
            $count = $this->parentService->batchGenerateTokens(
                $request->input('student_ids', []),
                $schoolId,
                $force
            );
        } else {
            $filters = [
                'major_id' => $request->input('major_id', 'all'),
                'class_id' => $request->input('class_id', 'all'),
            ];
            $count = $this->parentService->batchGenerateByFilter(
                $schoolId,
                $filters,
                $force
            );
        }

        $verb = $force ? 'diperbarui / dibuat ulang' : 'dibuat';

        return back()->with('success', "Berhasil! Sebanyak {$count} tautan monitoring orang tua siswa telah {$verb}.");
    }

    /**
     * Batch toggle portal aktif/nonaktif untuk Admin Sekolah.
     */
    public function adminBatchToggle(Request $request)
    {
        $schoolId = $this->getSchoolId();

        $request->validate([
            'student_ids' => ['required', 'array'],
            'student_ids.*' => ['integer', 'exists:students,id'],
            'is_active' => ['required', 'boolean'],
        ]);

        $isActive = (bool) $request->input('is_active');
        $count = $this->parentService->batchTogglePortal(
            $request->input('student_ids'),
            $schoolId,
            $isActive
        );

        $statusText = $isActive ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Akses portal monitoring orang tua untuk {$count} siswa berhasil {$statusText}.");
    }

    /**
     * Ekspor CSV link orang tua untuk Admin Sekolah berdasarkan jurusan dan rombel.
     */
    public function adminExport(Request $request)
    {
        $schoolId = $this->getSchoolId();

        $filters = [
            'major_id' => $request->get('major_id', 'all'),
            'class_id' => $request->get('class_id', 'all'),
            'token_status' => $request->get('token_status', 'all'),
            'portal_status' => $request->get('portal_status', 'all'),
            'search' => $request->get('search'),
            'student_ids' => $request->get('student_ids'),
        ];

        return $this->parentService->exportStudentsCsvStream($schoolId, $filters);
    }

    /**
     * Regenerate token tunggal untuk Admin Sekolah.
     */
    public function adminRegenerateSingle(Student $student)
    {
        $schoolId = $this->getSchoolId();
        abort_if($student->user->school_id !== $schoolId, 403, 'Akses ditolak.');

        $newToken = $this->parentService->regenerateToken($student);

        return back()->with('success', "Tautan monitoring orang tua untuk {$student->user->name} berhasil diperbarui.");
    }

    /**
     * Toggle status aktif portal tunggal untuk Admin Sekolah.
     */
    public function adminToggleSingle(Request $request, Student $student)
    {
        $schoolId = $this->getSchoolId();
        abort_if($student->user->school_id !== $schoolId, 403, 'Akses ditolak.');

        $newState = ! $student->is_parent_portal_active;
        $this->parentService->togglePortal($student, $newState);

        $msg = $newState ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Akses portal orang tua untuk {$student->user->name} berhasil {$msg}.");
    }

    /**
     * -------------------------------------------------------------
     * BAGIAN GURU PEMBIMBING
     * -------------------------------------------------------------
     */

    /**
     * Tampilkan halaman kelola link portal orang tua untuk Guru Pembimbing.
     */
    public function guruIndex(Request $request)
    {
        $schoolId = $this->getSchoolId();
        $teacher = Auth::user()->teacher;
        abort_if(! $teacher, 403, 'Profil guru tidak ditemukan.');

        $filters = [
            'scope' => $request->get('scope', 'bimbingan'), // bimbingan | all
            'major_id' => $request->get('major_id', 'all'),
            'class_id' => $request->get('class_id', 'all'),
            'token_status' => $request->get('token_status', 'all'),
            'portal_status' => $request->get('portal_status', 'all'),
            'search' => $request->get('search'),
        ];

        $filterOptions = $this->parentService->getFilterOptions($schoolId, $teacher->id);

        $teacherId = $filters['scope'] === 'bimbingan' ? $teacher->id : null;
        $query = $this->parentService->getStudentsQuery($schoolId, $filters, $teacherId);
        $stats = $this->computeStats($schoolId, $filters, $teacherId);

        $students = $query->latest('students.id')->paginate(20)->withQueryString();

        return view('teacher.parent-links', [
            'students' => $students,
            'majors' => $filterOptions['majors'],
            'classes' => $filterOptions['classes'],
            'stats' => $stats,
            'filters' => $filters,
            'roleType' => 'guru',
            'teacher' => $teacher,
        ]);
    }

    /**
     * Batch generate token untuk Guru Pembimbing.
     */
    public function guruBatchGenerate(Request $request)
    {
        $schoolId = $this->getSchoolId();
        $teacher = Auth::user()->teacher;
        abort_if(! $teacher, 403, 'Profil guru tidak ditemukan.');

        $request->validate([
            'mode' => ['required', 'in:selected,filter'],
            'student_ids' => ['required_if:mode,selected', 'array'],
            'student_ids.*' => ['integer', 'exists:students,id'],
            'force_regenerate' => ['nullable', 'boolean'],
            'scope' => ['nullable', 'in:bimbingan,all'],
            'major_id' => ['nullable'],
            'class_id' => ['nullable'],
        ]);

        $force = (bool) $request->input('force_regenerate', false);
        $scope = $request->input('scope', 'bimbingan');
        [$teacherId, $allowedScopes] = $this->resolveGuruScopeConstraints(Auth::user(), $teacher, $scope);

        if ($request->input('mode') === 'selected') {
            $count = $this->parentService->batchGenerateTokens(
                $request->input('student_ids', []),
                $schoolId,
                $force,
                $teacherId,
                null,
                $allowedScopes
            );
        } else {
            $filters = [
                'scope' => $scope,
                'major_id' => $request->input('major_id', 'all'),
                'class_id' => $request->input('class_id', 'all'),
            ];
            $count = $this->parentService->batchGenerateByFilter(
                $schoolId,
                $filters,
                $force,
                $teacherId,
                null,
                $allowedScopes
            );
        }

        $verb = $force ? 'diperbarui / dibuat ulang' : 'dibuat';

        return back()->with('success', "Berhasil! Sebanyak {$count} tautan monitoring orang tua siswa telah {$verb}.");
    }

    /**
     * Batch toggle portal aktif/nonaktif untuk Guru Pembimbing.
     */
    public function guruBatchToggle(Request $request)
    {
        $schoolId = $this->getSchoolId();
        $teacher = Auth::user()->teacher;
        abort_if(! $teacher, 403, 'Profil guru tidak ditemukan.');

        $request->validate([
            'student_ids' => ['required', 'array'],
            'student_ids.*' => ['integer', 'exists:students,id'],
            'is_active' => ['required', 'boolean'],
            'scope' => ['nullable', 'in:bimbingan,all'],
        ]);

        $isActive = (bool) $request->input('is_active');
        $scope = $request->input('scope', 'bimbingan');
        [$teacherId, $allowedScopes] = $this->resolveGuruScopeConstraints(Auth::user(), $teacher, $scope);

        $count = $this->parentService->batchTogglePortal(
            $request->input('student_ids'),
            $schoolId,
            $isActive,
            $teacherId,
            null,
            $allowedScopes
        );

        $statusText = $isActive ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Akses portal monitoring orang tua untuk {$count} siswa berhasil {$statusText}.");
    }

    /**
     * Ekspor CSV link orang tua untuk Guru Pembimbing berdasarkan jurusan dan rombel.
     */
    public function guruExport(Request $request)
    {
        $schoolId = $this->getSchoolId();
        $teacher = Auth::user()->teacher;
        abort_if(! $teacher, 403, 'Profil guru tidak ditemukan.');

        $filters = [
            'scope' => $request->get('scope', 'bimbingan'),
            'major_id' => $request->get('major_id', 'all'),
            'class_id' => $request->get('class_id', 'all'),
            'token_status' => $request->get('token_status', 'all'),
            'portal_status' => $request->get('portal_status', 'all'),
            'search' => $request->get('search'),
            'student_ids' => $request->get('student_ids'),
        ];

        [$teacherId, $allowedScopes] = $this->resolveGuruScopeConstraints(Auth::user(), $teacher, (string) $filters['scope']);

        return $this->parentService->exportStudentsCsvStream($schoolId, $filters, $teacherId, null, $allowedScopes);
    }

    /**
     * Regenerate token tunggal untuk Guru Pembimbing.
     */
    public function guruRegenerateSingle(Student $student)
    {
        $schoolId = $this->getSchoolId();
        $user = Auth::user();
        $teacher = $user->teacher;
        abort_if(! $teacher, 403, 'Profil guru tidak ditemukan.');
        abort_if($student->user->school_id !== $schoolId, 403, 'Akses ditolak.');
        abort_unless($this->canGuruMutateStudent($user, $teacher, $student), 403, 'Akses ditolak: Anda hanya dapat memperbarui tautan siswa bimbingan Anda.');

        $this->parentService->regenerateToken($student);

        return back()->with('success', "Tautan monitoring orang tua untuk {$student->user->name} berhasil diperbarui.");
    }

    /**
     * Toggle status aktif portal tunggal untuk Guru Pembimbing.
     */
    public function guruToggleSingle(Request $request, Student $student)
    {
        $schoolId = $this->getSchoolId();
        $user = Auth::user();
        $teacher = $user->teacher;
        abort_if(! $teacher, 403, 'Profil guru tidak ditemukan.');
        abort_if($student->user->school_id !== $schoolId, 403, 'Akses ditolak.');
        abort_unless($this->canGuruMutateStudent($user, $teacher, $student), 403, 'Akses ditolak: Anda hanya dapat mengubah status portal siswa bimbingan Anda.');

        $newState = ! $student->is_parent_portal_active;
        $this->parentService->togglePortal($student, $newState);

        $msg = $newState ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Akses portal orang tua untuk {$student->user->name} berhasil {$msg}.");
    }

    protected function canGuruMutateAcrossScope(User $user, Teacher $teacher): bool
    {
        return (bool) $teacher->is_wakasek || $user->isKajur() || $user->isWaliKelas();
    }

    /**
     * Tentukan batasan scope untuk mutasi/ekspor guru berdasarkan peran (Wakasek, Kajur, Wali Kelas, atau Guru Pembimbing).
     *
     * @return array{0: ?int, 1: ?array}
     */
    protected function resolveGuruScopeConstraints(User $user, Teacher $teacher, string $scope): array
    {
        if ($scope !== 'all') {
            return [$teacher->id, null];
        }

        if ($teacher->is_wakasek) {
            return [null, null];
        }

        return [null, [
            'teacher_id' => $teacher->id,
            'class_ids' => $user->isWaliKelas() ? $user->homeroom_class_ids : [],
            'major_ids' => $user->isKajur() ? $user->headed_major_ids : [],
        ]];
    }

    protected function canGuruMutateStudent(User $user, Teacher $teacher, Student $student): bool
    {
        return $user->can('manageParentLink', $student);
    }

    protected function computeStats(int $schoolId, array $filters, ?int $teacherId = null, ?array $allowedClassIds = null): array
    {
        $baseStatQuery = $this->parentService->getStudentsQuery($schoolId, [
            'scope' => $filters['scope'] ?? 'bimbingan',
            'major_id' => $filters['major_id'] ?? 'all',
            'class_id' => $filters['class_id'] ?? 'all',
        ], $teacherId, $allowedClassIds);

        return [
            'total' => (clone $baseStatQuery)->count(),
            'has_token' => (clone $baseStatQuery)->whereNotNull('parent_token')->where('parent_token', '!=', '')->count(),
            'missing_token' => (clone $baseStatQuery)->where(function ($q) {
                $q->whereNull('parent_token')->orWhere('parent_token', '');
            })->count(),
            'active_portal' => (clone $baseStatQuery)->where('is_parent_portal_active', true)->whereNotNull('parent_token')->where('parent_token', '!=', '')->count(),
            'inactive_portal' => (clone $baseStatQuery)->where('is_parent_portal_active', false)->count(),
        ];
    }

    /**
     * -------------------------------------------------------------
     * BAGIAN WALI KELAS
     * -------------------------------------------------------------
     */
    public function walikelasIndex(Request $request)
    {
        $schoolId = $this->getSchoolId();
        $classIds = Auth::user()->homeroom_class_ids;
        abort_if(empty($classIds), 403, 'Anda belum ditunjuk sebagai Wali Kelas.');

        $filters = [
            'major_id' => $request->get('major_id', 'all'),
            'class_id' => $request->get('class_id', 'all'),
            'token_status' => $request->get('token_status', 'all'),
            'portal_status' => $request->get('portal_status', 'all'),
            'search' => $request->get('search'),
        ];

        $filterOptions = $this->parentService->getFilterOptions($schoolId, null, $classIds);
        $students = $this->parentService->getStudentsQuery($schoolId, $filters, null, $classIds)
            ->latest('students.id')
            ->paginate(20)
            ->withQueryString();
        $stats = $this->computeStats($schoolId, $filters, null, $classIds);

        return view('walikelas.parent-links', [
            'students' => $students,
            'majors' => $filterOptions['majors'],
            'classes' => $filterOptions['classes'],
            'stats' => $stats,
            'filters' => $filters,
            'roleType' => 'walikelas',
        ]);
    }

    public function walikelasBatchGenerate(Request $request)
    {
        $schoolId = $this->getSchoolId();
        $classIds = Auth::user()->homeroom_class_ids;
        abort_if(empty($classIds), 403, 'Anda belum ditunjuk sebagai Wali Kelas.');

        $request->validate([
            'mode' => ['required', 'in:selected,filter'],
            'student_ids' => ['required_if:mode,selected', 'array'],
            'student_ids.*' => ['integer', 'exists:students,id'],
            'force_regenerate' => ['nullable', 'boolean'],
            'major_id' => ['nullable'],
            'class_id' => ['nullable'],
        ]);

        $force = (bool) $request->input('force_regenerate', false);

        if ($request->input('mode') === 'selected') {
            $count = $this->parentService->batchGenerateTokens(
                $request->input('student_ids', []),
                $schoolId,
                $force,
                null,
                $classIds
            );
        } else {
            $filters = [
                'major_id' => $request->input('major_id', 'all'),
                'class_id' => $request->input('class_id', 'all'),
            ];
            $count = $this->parentService->batchGenerateByFilter(
                $schoolId,
                $filters,
                $force,
                null,
                $classIds
            );
        }

        $verb = $force ? 'diperbarui / dibuat ulang' : 'dibuat';

        return back()->with('success', "Berhasil! Sebanyak {$count} tautan monitoring orang tua siswa telah {$verb}.");
    }

    public function walikelasBatchToggle(Request $request)
    {
        $schoolId = $this->getSchoolId();
        $classIds = Auth::user()->homeroom_class_ids;
        abort_if(empty($classIds), 403, 'Anda belum ditunjuk sebagai Wali Kelas.');

        $request->validate([
            'student_ids' => ['required', 'array'],
            'student_ids.*' => ['integer', 'exists:students,id'],
            'is_active' => ['required', 'boolean'],
        ]);

        $isActive = (bool) $request->input('is_active');
        $count = $this->parentService->batchTogglePortal(
            $request->input('student_ids'),
            $schoolId,
            $isActive,
            null,
            $classIds
        );

        $statusText = $isActive ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Akses portal monitoring orang tua untuk {$count} siswa berhasil {$statusText}.");
    }

    public function walikelasExport(Request $request)
    {
        $schoolId = $this->getSchoolId();
        $classIds = Auth::user()->homeroom_class_ids;
        abort_if(empty($classIds), 403, 'Anda belum ditunjuk sebagai Wali Kelas.');

        $filters = [
            'major_id' => $request->get('major_id', 'all'),
            'class_id' => $request->get('class_id', 'all'),
            'token_status' => $request->get('token_status', 'all'),
            'portal_status' => $request->get('portal_status', 'all'),
            'search' => $request->get('search'),
            'student_ids' => $request->get('student_ids'),
        ];

        return $this->parentService->exportStudentsCsvStream($schoolId, $filters, null, $classIds);
    }

    public function walikelasRegenerateSingle(Student $student)
    {
        $schoolId = $this->getSchoolId();
        $classIds = Auth::user()->homeroom_class_ids;
        abort_unless($student->user->school_id === $schoolId && in_array((int) $student->class_id, $classIds, true), 403, 'Akses ditolak.');

        $this->parentService->regenerateToken($student);

        return back()->with('success', "Tautan monitoring orang tua untuk {$student->user->name} berhasil diperbarui.");
    }

    public function walikelasToggleSingle(Request $request, Student $student)
    {
        $schoolId = $this->getSchoolId();
        $classIds = Auth::user()->homeroom_class_ids;
        abort_unless($student->user->school_id === $schoolId && in_array((int) $student->class_id, $classIds, true), 403, 'Akses ditolak.');

        $newState = ! $student->is_parent_portal_active;
        $this->parentService->togglePortal($student, $newState);

        $msg = $newState ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Akses portal orang tua untuk {$student->user->name} berhasil {$msg}.");
    }
}
