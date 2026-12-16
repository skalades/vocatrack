<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesKajurContext;
use App\Models\Attendance;
use App\Models\Company;
use App\Models\IncidentReport;
use App\Models\Journal;
use App\Models\LearningObjective;
use App\Models\PklPeriod;
use App\Models\Profile;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentPkl;
use App\Models\SupervisionAssignment;
use App\Models\SupervisionVisit;
use App\Models\Supervisor;
use App\Models\Teacher;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\CompanyLogoService;
use App\Services\JournalService;
use App\Services\KajurAttendanceService;
use App\Services\StudentPasswordService;
use App\Services\SupervisionService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class KajurController extends Controller
{
    use ResolvesKajurContext;

    /**
     * Dashboard analitik & ringkasan operasional jurusan.
     */
    public function dashboard(JournalService $journalService, KajurAttendanceService $kajurAttendanceService)
    {
        $schoolId = $this->getSchoolId();
        $major = $this->getHeadedMajor();

        $classIds = $major->classes()->pluck('id');
        $studentIds = Student::whereIn('class_id', $classIds)->pluck('id');

        $totalStudents = $studentIds->count();
        $totalPlotted = StudentPkl::where('school_id', $schoolId)
            ->whereIn('student_id', $studentIds)
            ->where('status', 'active')
            ->count();
        $totalUnplotted = max(0, $totalStudents - $totalPlotted);

        $totalCompanies = $major->companies()->count();

        $spklIds = StudentPkl::where('school_id', $schoolId)
            ->whereIn('student_id', $studentIds)
            ->pluck('id');

        // Absensi siswa jurusan hari ini
        $today = Carbon::today()->toDateString();
        $todayAttendances = Attendance::where('school_id', $schoolId)
            ->whereIn('student_pkl_id', $spklIds)
            ->whereDate('date', $today)
            ->get();

        $hadirTepatToday = $todayAttendances->where('status', 'hadir')->count();
        $terlambatToday = $todayAttendances->where('status', 'terlambat')->count();
        $hadirToday = $hadirTepatToday + $terlambatToday;
        $izinToday = $todayAttendances->whereIn('status', ['izin', 'sakit', 'dinas_luar', 'luar_kantor'])->count();
        $alfaToday = $todayAttendances->where('status', 'alfa')->count()
            + $kajurAttendanceService->resolveVirtualAlfaAttendances($schoolId, $spklIds, Carbon::today())->count();
        $attendancePct = $totalPlotted > 0 ? (int) round($hadirToday / $totalPlotted * 100) : 0;

        // Jurnal pending review guru untuk siswa jurusan
        $pendingJournalsCount = Journal::where('school_id', $schoolId)
            ->whereIn('student_pkl_id', $spklIds)
            ->where('status', 'review_guru')
            ->count();

        $openIncidentsCount = IncidentReport::where('school_id', $schoolId)
            ->whereIn('student_pkl_id', $spklIds)
            ->whereIn('status', ['submitted', 'in_progress'])
            ->count();

        // Siswa bimbingan pribadi (jika Kajur juga bertindak sebagai Guru Pembimbing)
        $myTeacherId = Auth::user()->teacher?->id;
        $myMenteesCount = $myTeacherId
            ? StudentPkl::where('school_id', $schoolId)->where('teacher_id', $myTeacherId)->where('status', 'active')->count()
            : 0;
        $myPendingJournalsCount = $myTeacherId
            ? Journal::where('school_id', $schoolId)->whereHas('studentPkl', fn ($q) => $q->where('teacher_id', $myTeacherId))->where('status', 'review_guru')->count()
            : 0;

        // Insiden kendala kerja terbaru pada siswa jurusan
        $recentIncidents = IncidentReport::where('school_id', $schoolId)
            ->whereIn('student_pkl_id', $spklIds)
            ->with(['studentPkl.student.user', 'studentPkl.company'])
            ->latest()
            ->take(5)
            ->get();

        // Indikator siswa hadir hari ini yang belum mengisi jurnal
        $missingJournalToday = $journalService->getTodayMissingJournalSummary(
            $spklIds,
            Carbon::today(),
            $schoolId,
            8
        );

        return view('kajur.dashboard', compact(
            'major',
            'totalStudents',
            'totalPlotted',
            'totalUnplotted',
            'totalCompanies',
            'hadirToday',
            'hadirTepatToday',
            'terlambatToday',
            'izinToday',
            'alfaToday',
            'attendancePct',
            'pendingJournalsCount',
            'openIncidentsCount',
            'myMenteesCount',
            'myPendingJournalsCount',
            'recentIncidents',
            'missingJournalToday'
        ));
    }

    /**
     * Daftar mitra perusahaan (DU/DI) yang terhubung ke jurusan ini.
     */
    public function companies(Request $request)
    {
        $schoolId = $this->getSchoolId();
        $major = $this->getHeadedMajor();

        $query = $major->companies()
            ->withCount([
                'studentPkls as active_students_count' => fn ($q) => $q->where('school_id', $schoolId)->where('status', 'active'),
            ])
            ->with('supervisors.user');

        if ($request->filled('search')) {
            $search = '%'.trim($request->search).'%';
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', $search)
                    ->orWhere('contact_person', 'like', $search)
                    ->orWhere('address', 'like', $search);
            });
        }

        $companies = $query->latest('companies.created_at')->paginate(12)->withQueryString();

        return view('kajur.companies', compact('major', 'companies'));
    }

    /**
     * Tambah mitra perusahaan oleh Kepala Jurusan.
     */
    public function storeCompany(Request $request)
    {
        $schoolId = $this->getSchoolId();
        $major = $this->getHeadedMajor();

        $request->merge(Company::normalizeCoordinateInputs($request->input('latitude'), $request->input('longitude')));

        $request->validate(array_merge([
            'name' => ['required', 'string', 'max:150'],
            'address' => ['required', 'string'],
            'contact_person' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:20'],
            'default_start_date' => ['nullable', 'date'],
            'default_end_date' => ['nullable', 'date', 'after_or_equal:default_start_date'],
            'requires_industry_approval' => ['nullable', 'boolean'],
            'is_pkl_started' => ['nullable', 'boolean'],
            // Akun pembimbing DU/DI opsional
            'supervisor_name' => ['nullable', 'string', 'max:100'],
            'supervisor_email' => ['nullable', 'email', 'unique:users,email'],
            'supervisor_phone' => ['nullable', 'string', 'max:20'],
            'supervisor_position' => ['nullable', 'string', 'max:100'],
        ], Company::geolocationValidationRules(
            $request->boolean('gps_enabled'),
            $request->input('latitude'),
            $request->input('longitude')
        ), Company::scheduleValidationRules(), Company::logoValidationRules()));

        $school = School::findOrFail($schoolId);
        $logoService = app(CompanyLogoService::class);

        DB::transaction(function () use ($request, $schoolId, $major, $school, $logoService) {
            $schedule = Company::extractSchedulePayload($request);
            $logoPath = $request->hasFile('logo')
                ? $logoService->store($school, $request->file('logo'))
                : null;

            $company = Company::create(array_merge([
                'school_id' => $schoolId,
                'created_by_user_id' => Auth::id(),
                'name' => $request->name,
                'address' => $request->address,
                'contact_person' => $request->contact_person,
                'phone' => $request->phone,
                'logo_path' => $logoPath,
                'default_start_date' => $request->default_start_date,
                'default_end_date' => $request->default_end_date,
                'requires_industry_approval' => $request->boolean('requires_industry_approval'),
                'is_pkl_started' => $request->boolean('is_pkl_started'),
                'gps_enabled' => (bool) $request->gps_enabled,
                'latitude' => $request->latitude,
                'longitude' => $request->longitude,
                'radius_meters' => $request->radius_meters ?: 100,
            ], $schedule));

            // Hubungkan perusahaan ke jurusan ini secara otomatis
            $company->majors()->syncWithoutDetaching([$major->id]);

            // Buat akun pembimbing DU/DI jika diisi
            if ($request->filled('supervisor_name') && $request->filled('supervisor_email')) {
                $user = User::create([
                    'school_id' => $schoolId,
                    'name' => $request->supervisor_name,
                    'email' => $request->supervisor_email,
                    'password' => Hash::make('password'),
                    'role' => 'pembimbing-dudi',
                    'is_active' => true,
                ]);

                Profile::create([
                    'user_id' => $user->id,
                    'gender' => 'L',
                    'phone' => $request->supervisor_phone,
                ]);

                Supervisor::create([
                    'user_id' => $user->id,
                    'company_id' => $company->id,
                    'position' => $request->supervisor_position ?: 'Pembimbing Lapangan',
                ]);
            }
        });

        return back()->with('success', "Mitra perusahaan '{$request->name}' berhasil ditambahkan dan ditautkan ke jurusan {$major->name}.");
    }

    /**
     * Perbarui data mitra perusahaan oleh Kepala Jurusan.
     */
    public function updateCompany(Request $request, Company $company)
    {
        $schoolId = $this->getSchoolId();
        $major = $this->getHeadedMajor();

        abort_if($company->school_id !== $schoolId, 403);
        abort_if(! $company->majors()->where('majors.id', $major->id)->exists(), 403, 'Perusahaan ini tidak terhubung dengan jurusan Anda.');

        $request->merge(Company::normalizeCoordinateInputs($request->input('latitude'), $request->input('longitude')));

        $request->validate(array_merge([
            'name' => ['required', 'string', 'max:150'],
            'address' => ['required', 'string'],
            'contact_person' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:20'],
            'default_start_date' => ['nullable', 'date'],
            'default_end_date' => ['nullable', 'date', 'after_or_equal:default_start_date'],
            'requires_industry_approval' => ['nullable', 'boolean'],
            'is_pkl_started' => ['nullable', 'boolean'],
        ], Company::geolocationValidationRules(
            $request->boolean('gps_enabled'),
            $request->input('latitude'),
            $request->input('longitude')
        ), Company::scheduleValidationRules(), Company::logoValidationRules()));

        $school = School::findOrFail($schoolId);
        $logoService = app(CompanyLogoService::class);

        DB::transaction(function () use ($request, $company, $school, $logoService) {
            $oldDefaultStart = $company->default_start_date?->toDateString();
            $oldDefaultEnd = $company->default_end_date?->toDateString();

            $schedule = Company::extractSchedulePayload($request);
            $logoPath = $company->logo_path;

            if ($request->hasFile('logo')) {
                $logoPath = $logoService->store($school, $request->file('logo'), $company->logo_path);
            } elseif ($request->boolean('remove_logo')) {
                $logoService->delete($school, $company->logo_path);
                $logoPath = null;
            }

            $company->update(array_merge([
                'name' => $request->name,
                'address' => $request->address,
                'contact_person' => $request->contact_person,
                'phone' => $request->phone,
                'logo_path' => $logoPath,
                'default_start_date' => $request->default_start_date,
                'default_end_date' => $request->default_end_date,
                'requires_industry_approval' => $request->boolean('requires_industry_approval'),
                'is_pkl_started' => $request->boolean('is_pkl_started'),
                'gps_enabled' => (bool) $request->gps_enabled,
                'latitude' => $request->latitude,
                'longitude' => $request->longitude,
                'radius_meters' => $request->radius_meters ?: 100,
            ], $schedule));

            $company->syncDefaultPlacementDates($oldDefaultStart, $oldDefaultEnd);
        });

        return back()->with('success', "Data mitra perusahaan '{$company->name}' berhasil diperbarui.");
    }

    /**
     * Hapus / putus relasi mitra perusahaan oleh Kepala Jurusan.
     */
    public function destroyCompany(Company $company)
    {
        $schoolId = $this->getSchoolId();
        $major = $this->getHeadedMajor();

        abort_if($company->school_id !== $schoolId, 403);
        abort_if(! $company->majors()->where('majors.id', $major->id)->exists(), 403);

        $hasAssignedStudents = StudentPkl::where('school_id', $schoolId)
            ->where('company_id', $company->id)
            ->exists();

        if ($hasAssignedStudents) {
            return back()->with('error', 'Tidak dapat menghapus mitra ini karena masih ada siswa yang terplotting.');
        }

        // Lepas kaitan dari jurusan ini
        $company->majors()->detach($major->id);

        // Jika tidak terkait ke jurusan lain dan dibuat oleh Kajur ini, hapus permanen
        if ($company->majors()->count() === 0 && $company->created_by_user_id === Auth::id()) {
            $school = School::find($schoolId);
            if ($school && $company->logo_path) {
                app(CompanyLogoService::class)->delete($school, $company->logo_path);
            }
            $company->delete();
        }

        return back()->with('success', "Mitra perusahaan berhasil dilepas dari jurusan {$major->name}.");
    }

    /**
     * Daftar siswa & plotting penugasan PKL khusus jurusan ini.
     */
    public function students(Request $request)
    {
        $schoolId = $this->getSchoolId();
        $major = $this->getHeadedMajor();

        $classes = $major->classes()->orderBy('name')->get();
        $classIds = $classes->pluck('id');

        $query = Student::whereIn('class_id', $classIds)
            ->with(['user', 'schoolClass', 'studentPkl.company', 'studentPkl.teacher.user']);

        if ($request->filled('class_id')) {
            $query->where('class_id', $request->class_id);
        }

        if ($request->filled('status')) {
            if ($request->status === 'plotted') {
                $query->whereHas('studentPkl', fn ($q) => $q->where('status', 'active'));
            } elseif ($request->status === 'unplotted') {
                $query->whereDoesntHave('studentPkl', fn ($q) => $q->where('status', 'active'));
            }
        }

        if ($request->filled('teacher_id') && $request->teacher_id !== 'all') {
            $query->whereHas('studentPkl', fn ($q) => $q->where('teacher_id', $request->teacher_id));
        }

        if ($request->filled('search')) {
            $search = '%'.trim($request->search).'%';
            $query->where(function ($q) use ($search) {
                $q->whereHas('user', fn ($uq) => $uq->where('name', 'like', $search))
                    ->orWhere('nisn', 'like', $search)
                    ->orWhere('nis', 'like', $search)
                    ->orWhereHas('studentPkl.company', fn ($cq) => $cq->where('name', 'like', $search))
                    ->orWhereHas('studentPkl.teacher.user', fn ($tq) => $tq->where('name', 'like', $search));
            });
        }

        $students = $query->join('users', 'students.user_id', '=', 'users.id')
            ->orderBy('users.name')
            ->select('students.*')
            ->paginate(20)
            ->withQueryString();

        // Data pendukung untuk modal plotting
        $companies = $major->companies()->orderBy('name')->get();
        $teachers = Teacher::whereHas('user', fn ($q) => $q->where('school_id', $schoolId)->where('is_active', true))
            ->with('user')
            ->withCount(['studentPkls as active_mentees_count' => fn ($q) => $q->where('status', 'active')])
            ->get()
            ->sortBy(fn ($t) => mb_strtolower($t->user->name ?? ''))
            ->values();

        $myTeacherId = Auth::user()->teacher?->id;

        return view('kajur.students', compact(
            'major',
            'classes',
            'students',
            'companies',
            'teachers',
            'myTeacherId'
        ));
    }

    /**
     * Simpan / ubah plotting penugasan PKL siswa oleh Kepala Jurusan.
     */
    public function assignPlotting(Request $request, Student $student)
    {
        $schoolId = $this->getSchoolId();
        $major = $this->getHeadedMajor();

        abort_if(! $major->classes()->where('id', $student->class_id)->exists(), 403, 'Siswa bukan berasal dari jurusan Anda.');

        $request->validate([
            'company_id' => [
                'required',
                Rule::exists('companies', 'id')->where('school_id', $schoolId),
            ],
            'teacher_id' => [
                'required',
                Rule::exists('teachers', 'id')->where(fn ($q) => $q->whereIn('user_id', User::where('school_id', $schoolId)->pluck('id'))),
            ],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ]);

        $activePeriod = PklPeriod::where('school_id', $schoolId)->where('is_active', true)->first();
        $company = Company::where('school_id', $schoolId)->find($request->company_id);
        $student->loadMissing('class.major');

        $dates = StudentPkl::resolveDefaultPlacementDates(
            $student,
            $company,
            $activePeriod,
            $request->filled('start_date') ? $request->start_date : null,
            $request->filled('end_date') ? $request->end_date : null
        );

        $existingPlacements = StudentPkl::where('school_id', $schoolId)
            ->where('student_id', $student->id)
            ->when($activePeriod, fn ($q) => $q->where('pkl_period_id', $activePeriod->id))
            ->whereNotIn('status', ['withdrawn', 'canceled'])
            ->get();

        // Backward-compatible update ketika Kajur mengganti DU/DI tunggal tanpa mengisi rentang tanggal rotasi baru
        if (! $request->filled('start_date') && ! $request->filled('end_date') && $existingPlacements->count() === 1) {
            $existingPlacements->first()->update([
                'company_id' => $request->company_id,
                'teacher_id' => $request->teacher_id,
                'pkl_period_id' => $activePeriod?->id,
                'start_date' => $dates['start_date'],
                'end_date' => $dates['end_date'],
                'status' => 'active',
            ]);
        } else {
            if ($activePeriod) {
                $overlap = StudentPkl::findOverlappingPlacement(
                    $student->id,
                    $activePeriod->id,
                    $dates['start_date'],
                    $dates['end_date']
                );
                if ($overlap) {
                    $overlapCompany = $overlap->company?->name ?? 'DU/DI lain';

                    return back()->withErrors([
                        'company_id' => "Jadwal penempatan bertabrakan dengan penugasan di {$overlapCompany}. Atur tanggal mulai & selesai agar tidak tumpang tindih.",
                    ]);
                }
            }

            StudentPkl::create([
                'school_id' => $schoolId,
                'student_id' => $student->id,
                'company_id' => $request->company_id,
                'teacher_id' => $request->teacher_id,
                'pkl_period_id' => $activePeriod?->id,
                'start_date' => $dates['start_date'],
                'end_date' => $dates['end_date'],
                'status' => 'active',
            ]);
        }

        return back()->with('success', "Penugasan PKL untuk siswa {$student->name} berhasil diperbarui.");
    }

    /**
     * Monitoring presensi harian seluruh siswa di jurusannya.
     */
    public function attendance(Request $request, KajurAttendanceService $kajurAttendanceService)
    {
        $schoolId = $this->getSchoolId();
        $major = $this->getHeadedMajor();

        $classes = $major->classes()->orderBy('name')->get();
        $classIds = $classes->pluck('id');
        $studentIds = Student::whereIn('class_id', $classIds)->pluck('id');
        $spklIds = StudentPkl::where('school_id', $schoolId)
            ->whereIn('student_id', $studentIds)
            ->pluck('id');

        $selectedDate = $request->input('date', Carbon::today()->toDateString());

        $baseAttendancesQuery = Attendance::where('school_id', $schoolId)
            ->whereIn('student_pkl_id', $spklIds)
            ->whereDate('date', $selectedDate)
            ->with(['studentPkl.student.user', 'studentPkl.student.schoolClass', 'studentPkl.company.workGroups', 'studentPkl.teacher.user', 'studentPkl.faceProfile', 'workGroup', 'shiftVerifiedBy']);

        if ($request->filled('class_id')) {
            $baseAttendancesQuery->whereHas('studentPkl.student', fn ($q) => $q->where('class_id', $request->class_id));
        }

        if ($request->filled('search')) {
            $search = '%'.trim($request->search).'%';
            $baseAttendancesQuery->where(function ($q) use ($search) {
                $q->whereHas('studentPkl.student.user', fn ($uq) => $uq->where('name', 'like', $search))
                    ->orWhereHas('studentPkl.student', fn ($sq) => $sq->where('nisn', 'like', $search)->orWhere('nis', 'like', $search))
                    ->orWhereHas('studentPkl.company', fn ($cq) => $cq->where('name', 'like', $search));
            });
        }

        $virtualAlfas = $kajurAttendanceService->resolveVirtualAlfaAttendances(
            $schoolId,
            $spklIds,
            Carbon::parse($selectedDate),
            [
                'class_id' => $request->input('class_id'),
                'search' => $request->input('search'),
            ]
        );
        $virtualAlfaCount = $virtualAlfas->count();

        // Hitung statistik KPI dari base query (tanpa filter status) agar angka Total/Hadir/Telat/Alfa tidak ikut terpotong saat pill filter diklik.
        $stats = [
            'total' => (clone $baseAttendancesQuery)->count() + $virtualAlfaCount,
            'hadir' => (clone $baseAttendancesQuery)->where('status', 'hadir')->count(),
            'terlambat' => (clone $baseAttendancesQuery)->where('status', 'terlambat')->count(),
            'izin' => (clone $baseAttendancesQuery)->whereIn('status', ['izin', 'sakit', 'dinas_luar', 'luar_kantor'])->count(),
            'alfa' => (clone $baseAttendancesQuery)->where('status', 'alfa')->count() + $virtualAlfaCount,
        ];

        $attendancesQuery = clone $baseAttendancesQuery;
        if ($request->filled('status')) {
            $attendancesQuery->where('status', $request->status);
        }

        if ((! $request->filled('status') || $request->status === 'alfa') && $virtualAlfas->isNotEmpty()) {
            $dbRecords = $attendancesQuery->latest('created_at')->get();
            $merged = $dbRecords->concat($virtualAlfas)->values();
            $perPage = 20;
            $currentPage = Paginator::resolveCurrentPage();
            $attendances = new LengthAwarePaginator(
                $merged->forPage($currentPage, $perPage)->values(),
                $merged->count(),
                $perPage,
                $currentPage,
                [
                    'path' => Paginator::resolveCurrentPath(),
                    'query' => $request->query(),
                ]
            );
        } else {
            $attendances = $attendancesQuery->latest('created_at')->paginate(20)->withQueryString();
        }

        $majorStudents = StudentPkl::where('school_id', $schoolId)
            ->whereIn('student_id', $studentIds)
            ->whereIn('status', ['assigned', 'active'])
            ->with(['student.user', 'company'])
            ->get()
            ->sortBy(fn ($sp) => $sp->student?->user?->name ?? '')
            ->values();

        return view('kajur.attendance', compact(
            'major',
            'classes',
            'attendances',
            'selectedDate',
            'stats',
            'majorStudents'
        ));
    }

    /**
     * Override atau catat manual presensi siswa pada jurusan yang dikepalai Kajur.
     */
    public function overrideAttendance(Request $request, AttendanceService $attendanceService)
    {
        $schoolId = $this->getSchoolId();
        $major = $this->getHeadedMajor();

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
            'student_pkl_id.required' => 'Pilih siswa jurusan terlebih dahulu.',
            'date.before_or_equal' => 'Tanggal presensi tidak boleh melebihi hari ini.',
            'status.required_unless' => 'Pilih status kehadiran terlebih dahulu.',
            'checkin_time.date_format' => 'Format jam masuk tidak valid (gunakan HH:MM).',
            'checkout_time.required_if' => 'Jam pulang wajib diisi untuk override absen pulang.',
            'checkout_time.date_format' => 'Format jam pulang tidak valid (gunakan HH:MM).',
            'reason.required' => 'Wajib mencantumkan alasan override (misal: kendala HP siswa rusak).',
            'reason.min' => 'Alasan override minimal 5 karakter.',
        ]);

        $spkl = StudentPkl::where('id', $request->student_pkl_id)
            ->where('school_id', $schoolId)
            ->with(['student.user', 'student.schoolClass'])
            ->firstOrFail();

        $studentMajorId = (int) ($spkl->student?->schoolClass?->major_id ?? 0);
        abort_unless(
            $studentMajorId === (int) $major->id,
            403,
            'Akses ditolak: Siswa bukan berada di jurusan yang Anda kepalai.'
        );

        $attendance = $attendanceService->overrideAttendanceByKajur($spkl, Auth::user(), $request->all());
        $dateFormatted = Carbon::parse($request->date)->format('d/m/Y');

        if ($request->input('override_scope') === 'checkout') {
            return back()->with('success', "Override absen pulang {$spkl->student->user->name} tanggal {$dateFormatted} berhasil dicatat (".substr((string) $attendance->checkout_time, 0, 5).' WIB).');
        }

        return back()->with('success', "Presensi {$spkl->student->user->name} tanggal {$dateFormatted} berhasil di-override menjadi ".strtoupper(str_replace('_', ' ', $attendance->status)).'.');
    }

    /**
     * Verifikasi atau koreksi shift fleksibel siswa jurusan oleh Kepala Jurusan.
     */
    public function verifyShift(Request $request, Attendance $attendance, AttendanceService $attendanceService)
    {
        $schoolId = $this->getSchoolId();
        $major = $this->getHeadedMajor();

        if ((int) $attendance->school_id !== (int) $schoolId) {
            abort(404);
        }

        $spkl = $attendance->studentPkl()->with(['student.user', 'student.schoolClass', 'company'])->firstOrFail();
        $studentMajorId = (int) ($spkl->student?->schoolClass?->major_id ?? 0);
        abort_unless(
            $studentMajorId === (int) $major->id,
            403,
            'Akses ditolak: Siswa bukan berada di jurusan yang Anda kepalai.'
        );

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

    /**
     * Monitoring & review jurnal kerja harian siswa di jurusannya.
     */
    public function journals(Request $request)
    {
        $schoolId = $this->getSchoolId();
        $major = $this->getHeadedMajor();

        $classes = $major->classes()->orderBy('name')->get();
        $classIds = $classes->pluck('id');
        $studentIds = Student::whereIn('class_id', $classIds)->pluck('id');
        $spklIds = StudentPkl::where('school_id', $schoolId)
            ->whereIn('student_id', $studentIds)
            ->pluck('id');

        $query = Journal::where('school_id', $schoolId)
            ->whereIn('student_pkl_id', $spklIds)
            ->with(['studentPkl.student.user', 'studentPkl.student.schoolClass', 'studentPkl.company', 'studentPkl.teacher.user', 'photos', 'learningObjectives', 'approvals.approver']);

        if ($request->filled('class_id')) {
            $query->whereHas('studentPkl.student', fn ($q) => $q->where('class_id', $request->class_id));
        }

        if ($request->filled('status')) {
            $statusMap = [
                'pending_teacher' => 'review_guru',
                'pending_dudi' => 'submitted',
                'rejected' => 'revision',
            ];
            $query->where('status', $statusMap[$request->status] ?? $request->status);
        }

        if ($request->filled('date')) {
            $query->whereDate('date', $request->date);
        }

        $journals = $query->latest('date')->paginate(20)->withQueryString();

        $pendingCount = Journal::where('school_id', $schoolId)
            ->whereIn('student_pkl_id', $spklIds)
            ->where('status', 'review_guru')
            ->count();

        $overrideableCount = Journal::where('school_id', $schoolId)
            ->whereIn('student_pkl_id', $spklIds)
            ->whereIn('status', ['submitted', 'review_guru', 'revision'])
            ->count();

        return view('kajur.journals', compact(
            'major',
            'classes',
            'journals',
            'pendingCount',
            'overrideableCount'
        ));
    }

    /**
     * Override & setujui langsung sebuah jurnal siswa jurusan yang dikepalai Kajur.
     */
    public function overrideApproveJournal(Request $request, Journal $journal, JournalService $journalService)
    {
        $schoolId = $this->getSchoolId();
        $major = $this->getHeadedMajor();

        $journalMajorId = (int) ($journal->studentPkl?->student?->schoolClass?->major_id ?? 0);
        abort_unless(
            (int) $journal->school_id === $schoolId && $journalMajorId === (int) $major->id,
            403,
            'Akses ditolak: jurnal bukan milik siswa pada jurusan yang Anda kepalai.'
        );

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'reason.required' => 'Alasan override wajib diisi.',
            'reason.min' => 'Alasan override minimal 5 karakter.',
        ]);

        try {
            $journalService->overrideApproveByKajur($journal, Auth::user(), $validated['reason']);
            $studentName = $journal->studentPkl?->student?->user?->name ?? 'Siswa';

            return back()->with('success', "Override berhasil: jurnal {$studentName} telah disetujui final oleh Kajur.");
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }
    }

    /**
     * Override & setujui massal jurnal siswa jurusan yang dikepalai Kajur.
     */
    public function bulkOverrideApproveJournals(Request $request, JournalService $journalService)
    {
        $this->getHeadedMajor();

        $validated = $request->validate([
            'journal_ids' => ['required', 'array', 'min:1'],
            'journal_ids.*' => ['integer', 'exists:journals,id'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'journal_ids.required' => 'Pilih minimal satu jurnal untuk di-override.',
            'reason.required' => 'Alasan override massal wajib diisi.',
            'reason.min' => 'Alasan override minimal 5 karakter.',
        ]);

        try {
            $result = $journalService->bulkOverrideApproveByKajur($validated['journal_ids'], Auth::user(), $validated['reason']);

            return back()->with('success', "Override massal selesai: {$result['processed']} jurnal disetujui final (Dilewati: {$result['skipped']}).");
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }
    }

    /**
     * Monitoring rekap kunjungan supervisi, penugasan monitoring jurusan, dan Berita Acara.
     */
    public function supervisions(Request $request, SupervisionService $supervisionService)
    {
        $schoolId = $this->getSchoolId();
        $major = $this->getHeadedMajor();

        $periods = PklPeriod::where('school_id', $schoolId)->latest()->get();
        $activePeriod = $periods->firstWhere('is_active', true) ?? $periods->first();
        $selectedPeriodId = (int) ($request->query('pkl_period_id') ?: ($activePeriod?->id ?? 0));

        $teachers = Teacher::whereHas('user', fn ($q) => $q->where('school_id', $schoolId)->where('is_active', true))
            ->with(['user', 'headedMajors', 'majors'])
            ->get()
            ->sortBy(fn (Teacher $t) => $t->user?->name ?? '')
            ->values();

        $assignments = $supervisionService->getAssignments(
            $schoolId,
            $request->only(['pkl_period_id', 'stage', 'teacher_id', 'company_id']),
            $major
        );

        $supervisions = $supervisionService->getVisitsForMajor(
            $schoolId,
            $major,
            $request->only(['company_id', 'stage', 'teacher_id'])
        );

        $matrix = $selectedPeriodId > 0
            ? $supervisionService->getCompanyMonitoringMatrix($schoolId, $selectedPeriodId, $major)
            : collect();

        $companies = $matrix->pluck('company')->filter()->unique('id')->values();

        return view('kajur.supervisions', compact(
            'major',
            'periods',
            'selectedPeriodId',
            'teachers',
            'companies',
            'assignments',
            'supervisions',
            'matrix'
        ));
    }

    public function storeSupervisionAssignment(Request $request, SupervisionService $supervisionService)
    {
        $schoolId = $this->getSchoolId();
        $major = $this->getHeadedMajor();

        $validated = $request->validate([
            'teacher_id' => ['required', 'integer'],
            'pkl_period_id' => ['required', Rule::exists('pkl_periods', 'id')->where('school_id', $schoolId)],
            'stage' => ['required', 'in:monitoring_1,monitoring_2'],
            'assignment_number' => ['nullable', 'string', 'max:100'],
            'scheduled_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'company_ids' => ['nullable', 'array'],
            'company_ids.*' => ['integer'],
            'student_pkl_ids' => ['nullable', 'array'],
            'student_pkl_ids.*' => ['integer'],
        ], [
            'teacher_id.required' => 'Pilih guru atau Kajur petugas monitoring terlebih dahulu.',
            'pkl_period_id.required' => 'Pilih periode PKL terlebih dahulu.',
            'stage.required' => 'Pilih tahap monitoring (Monitoring 1 atau Monitoring 2).',
        ]);

        if (empty($validated['student_pkl_ids']) && empty($validated['company_ids'])) {
            return back()->withErrors(['company_ids' => 'Pilih minimal satu DU/DI atau siswa jurusan Anda.'])->withInput();
        }

        $assignment = $supervisionService->createAssignment(Auth::user(), $schoolId, $validated, $major);
        $companiesCount = $assignment->items->pluck('company_id')->unique()->count();
        $studentsCount = $assignment->items->count();

        return back()->with('success', "Penugasan {$assignment->stage_short_label} jurusan {$major->code} untuk {$assignment->teacher->user->name} berhasil dibuat ({$companiesCount} DU/DI, {$studentsCount} siswa).");
    }

    public function destroySupervisionAssignment(SupervisionAssignment $assignment, SupervisionService $supervisionService)
    {
        abort_if((int) $assignment->school_id !== $this->getSchoolId(), 403);
        $major = $this->getHeadedMajor();

        $result = $supervisionService->cancelPendingAssignment($assignment, $major);
        $message = $result['deleted_assignment']
            ? 'Penugasan monitoring berhasil dibatalkan.'
            : "Sebanyak {$result['removed_items']} target siswa jurusan yang belum selesai berhasil dilepaskan.";

        return back()->with('success', $message);
    }

    public function downloadSupervisionPdf(SupervisionVisit $supervisionVisit, SupervisionService $supervisionService)
    {
        abort_if(! $supervisionService->canViewVisit(Auth::user(), $supervisionVisit), 403, 'Akses ditolak: Anda tidak memiliki wewenang mengunduh Berita Acara ini.');

        try {
            $pdf = $supervisionService->generateBeritaAcaraPdf($supervisionVisit);

            return $pdf->download($supervisionService->buildBeritaAcaraFilename($supervisionVisit));
        } catch (\Throwable $e) {
            Log::error("Download Berita Acara PDF Kajur gagal (Visit ID: {$supervisionVisit->id}): ".$e->getMessage(), ['exception' => $e]);

            return back()->with('error', 'Gagal mengunduh Berita Acara PDF: '.$e->getMessage());
        }
    }

    /**
     * Rekapitulasi nilai akhir PKL jurusan & ekspor.
     */
    public function grades(Request $request)
    {
        $schoolId = $this->getSchoolId();
        $major = $this->getHeadedMajor();

        $classes = $major->classes()->orderBy('name')->get();
        $classIds = $classes->pluck('id');

        $query = StudentPkl::where('school_id', $schoolId)
            ->onlyAssessmentTargets($schoolId)
            ->whereHas('student', fn ($q) => $q->whereIn('class_id', $classIds))
            ->with(['student.user', 'student.schoolClass', 'company', 'teacher.user', 'assessment']);

        if ($request->filled('class_id')) {
            $query->whereHas('student', fn ($q) => $q->where('class_id', $request->class_id));
        }

        if ($request->get('export') === 'csv') {
            $records = (clone $query)->get();
            $filename = 'rekap-nilai-pkl-'.strtolower($major->code).'-'.date('Ymd-His').'.csv';

            $headers = [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            ];

            $callback = function () use ($records) {
                $file = fopen('php://output', 'w');
                // UTF-8 BOM
                fwrite($file, "\xEF\xBB\xBF");
                fputcsv($file, ['No', 'NISN', 'Nama Siswa', 'Kelas', 'Mitra DU/DI', 'Guru Pembimbing', 'Nilai DU/DI', 'Nilai Guru', 'Nilai Akhir', 'Status']);

                foreach ($records as $idx => $r) {
                    $ass = $r->assessment;
                    $scoreDudi = $ass ? round(($ass->score_dudi_discipline + $ass->score_dudi_technical + $ass->score_dudi_initiative) / 3, 1) : '-';
                    $scoreGuru = $ass ? $ass->score_teacher_report : '-';
                    $finalScore = $ass ? $ass->final_score : '-';

                    fputcsv($file, [
                        $idx + 1,
                        $r->student->nisn,
                        $r->student->name,
                        $r->student->schoolClass?->name ?? '-',
                        $r->company?->name ?? '-',
                        $r->teacher?->user->name ?? '-',
                        $scoreDudi,
                        $scoreGuru,
                        $finalScore,
                        $ass ? 'Sudah Dinilai' : 'Belum Lengkap',
                    ]);
                }
                fclose($file);
            };

            return response()->stream($callback, 200, $headers);
        }

        $records = $query->paginate(20)->withQueryString();

        return view('kajur.grades', compact('major', 'classes', 'records'));
    }

    public function competencies(Request $request)
    {
        $major = $this->getHeadedMajor();
        $learningObjectives = LearningObjective::where('major_id', $major->id)
            ->withCount('journals')
            ->orderBy('sort_order')
            ->orderBy('code')
            ->get();

        return view('kajur.competencies', compact('major', 'learningObjectives'));
    }

    public function storeCompetency(Request $request)
    {
        $schoolId = $this->getSchoolId();
        $major = $this->getHeadedMajor();

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30'],
            'title' => ['required', 'string', 'max:255'],
            'element_name' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'target_hours' => ['nullable', 'integer', 'min:0'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        LearningObjective::create([
            'school_id' => $schoolId,
            'major_id' => $major->id,
            'code' => strtoupper($validated['code']),
            'title' => $validated['title'],
            'element_name' => $validated['element_name'] ?? 'Keterampilan Teknis Kejuruan',
            'description' => $validated['description'] ?? null,
            'target_hours' => $validated['target_hours'] ?? 0,
            'sort_order' => $validated['sort_order'] ?? 0,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return back()->with('success', 'Capaian Pembelajaran (CP) berhasil ditambahkan.');
    }

    public function updateCompetency(Request $request, LearningObjective $learningObjective)
    {
        $schoolId = $this->getSchoolId();
        $major = $this->getHeadedMajor();

        abort_if($learningObjective->major_id !== $major->id || $learningObjective->school_id !== $schoolId, 403);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30'],
            'title' => ['required', 'string', 'max:255'],
            'element_name' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'target_hours' => ['nullable', 'integer', 'min:0'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $learningObjective->update([
            'code' => strtoupper($validated['code']),
            'title' => $validated['title'],
            'element_name' => $validated['element_name'] ?? 'Keterampilan Teknis Kejuruan',
            'description' => $validated['description'] ?? null,
            'target_hours' => $validated['target_hours'] ?? 0,
            'sort_order' => $validated['sort_order'] ?? 0,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $learningObjective->is_active,
        ]);

        return back()->with('success', 'Data Capaian Pembelajaran berhasil diperbarui.');
    }

    public function destroyCompetency(LearningObjective $learningObjective)
    {
        $schoolId = $this->getSchoolId();
        $major = $this->getHeadedMajor();

        abort_if($learningObjective->major_id !== $major->id || $learningObjective->school_id !== $schoolId, 403);

        $learningObjective->delete();

        return back()->with('success', 'Capaian Pembelajaran berhasil dihapus.');
    }

    /**
     * Reset kata sandi siswa jurusan oleh Kepala Jurusan.
     */
    public function resetStudentPassword(Request $request, Student $student, StudentPasswordService $passwordService)
    {
        $major = $this->getHeadedMajor();

        abort_unless($major->classes()->where('id', $student->class_id)->exists(), 403, 'Siswa bukan berasal dari jurusan Anda.');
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
            actorRoleLabel: 'Kepala Jurusan',
            credentialContext: "Peserta Didik {$student->user->name}"
        );

        return back()
            ->with('success', $result['success_message'])
            ->with('temporary_credential', $result['credential_payload']);
    }
}
