<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\Company;
use App\Models\IncidentReport;
use App\Models\Journal;
use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\Profile;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentFaceProfile;
use App\Models\StudentFaceSample;
use App\Models\StudentMessage;
use App\Models\StudentMessageSession;
use App\Models\StudentPkl;
use App\Models\Supervisor;
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class StudentSimulatorService
{
    public const SESSION_KEY = 'admin_student_simulator';

    public const SANDBOX_COMPANY_NAME = '[SIMULATOR] DU/DI Sandbox Siswa';

    public const PRESET_ONTIME = 'ontime';

    public const PRESET_LATE = 'late';

    public const PRESET_CHECKOUT_CLOSED = 'checkout_closed';

    public const PRESET_SCHOOL_HOURS = 'school_hours';

    public const TIME_PRESETS = [
        self::PRESET_ONTIME,
        self::PRESET_LATE,
        self::PRESET_CHECKOUT_CLOSED,
        self::PRESET_SCHOOL_HOURS,
    ];

    public function sandboxEmail(int $schoolId): string
    {
        return "simulator.siswa.{$schoolId}@vokatrack.internal";
    }

    public function sandboxNis(int $schoolId): string
    {
        return "SIM-PKL-{$schoolId}";
    }

    public function sandboxNisn(int $schoolId): string
    {
        return '9999'.str_pad((string) $schoolId, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Pastikan lingkungan akun siswa sandbox tersedia dan terkonfigurasi lengkap untuk sekolah ini.
     *
     * @return array{
     *     user: User,
     *     student: Student,
     *     spkl: StudentPkl,
     *     company: Company,
     *     major: Major,
     *     time_preset: string
     * }
     */
    public function ensureSandboxEnvironment(School $school, ?int $preferredMajorId = null): array
    {
        return DB::transaction(function () use ($school, $preferredMajorId) {
            $major = $this->resolveTargetMajor($school, $preferredMajorId);
            $schoolClass = $this->resolveOrCreateClass($school, $major);
            $period = $this->resolveOrCreatePeriod($school);
            $company = $this->resolveOrCreateSandboxCompany($school);
            $teacher = Teacher::whereHas('user', fn ($q) => $q->where('school_id', $school->id)->where('is_active', true))->first();
            $supervisor = Supervisor::where('company_id', $company->id)->first();

            $email = $this->sandboxEmail($school->id);
            $user = User::where('school_id', $school->id)
                ->where('email', $email)
                ->first();

            if (! $user) {
                $user = User::create([
                    'school_id' => $school->id,
                    'name' => 'Siswa Simulator',
                    'email' => $email,
                    'password' => Hash::make(Str::random(32)),
                    'role' => 'siswa',
                    'is_active' => true,
                    'skip_default_password_prompt' => true,
                ]);
            } elseif (! $user->is_active || ! $user->skip_default_password_prompt) {
                $user->update([
                    'is_active' => true,
                    'skip_default_password_prompt' => true,
                ]);
            }

            Profile::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'phone' => '081200000000',
                    'gender' => 'L',
                    'address' => 'Lingkungan Simulator Aplikasi Siswa VokaTrack',
                ]
            );

            $student = Student::where('user_id', $user->id)->first();
            if (! $student) {
                $student = Student::create([
                    'user_id' => $user->id,
                    'class_id' => $schoolClass->id,
                    'nis' => $this->sandboxNis($school->id),
                    'nisn' => $this->sandboxNisn($school->id),
                    'academic_status' => 'active',
                ]);
            } elseif ($preferredMajorId !== null && (int) $student->class_id !== (int) $schoolClass->id) {
                $student->update(['class_id' => $schoolClass->id]);
            }

            $spkl = StudentPkl::where('school_id', $school->id)
                ->where('student_id', $student->id)
                ->latest('id')
                ->first();

            $today = Carbon::today();
            $startDate = $today->copy()->subDays(14)->toDateString();
            $endDate = $today->copy()->addMonths(4)->toDateString();

            if (! $spkl) {
                $spkl = StudentPkl::create([
                    'school_id' => $school->id,
                    'student_id' => $student->id,
                    'company_id' => $company->id,
                    'pkl_period_id' => $period->id,
                    'teacher_id' => $teacher?->id,
                    'supervisor_id' => $supervisor?->id,
                    'status' => 'active',
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                ]);
            } else {
                $spkl->update([
                    'company_id' => $company->id,
                    'pkl_period_id' => $period->id,
                    'teacher_id' => $spkl->teacher_id ?: $teacher?->id,
                    'status' => 'active',
                    'start_date' => $spkl->start_date && $spkl->start_date->lte($today) ? $spkl->start_date : $startDate,
                    'end_date' => $spkl->end_date && $spkl->end_date->gte($today) ? $spkl->end_date : $endDate,
                ]);
            }

            $student->load('class.major');
            $activeMajor = $student->class?->major ?? $major;
            $timePreset = $this->detectCurrentTimePreset($company);

            return [
                'user' => $user,
                'student' => $student,
                'spkl' => $spkl->fresh(['company', 'student.class.major', 'teacher.user']),
                'company' => $company->fresh(),
                'major' => $activeMajor,
                'time_preset' => $timePreset,
            ];
        });
    }

    /**
     * Aktifkan penanda sesi simulator sehingga Admin Sekolah dapat mengakses rute /siswa/* di dalam iframe simulator
     * tanpa mengubah sesi login utama Admin Sekolah.
     */
    public function activateSimulatorSession(User $admin, User $sandboxStudentUser, string $timePreset = self::PRESET_ONTIME): void
    {
        session([
            self::SESSION_KEY => [
                'active' => true,
                'admin_id' => $admin->id,
                'school_id' => $admin->school_id,
                'sandbox_user_id' => $sandboxStudentUser->id,
                'time_preset' => $timePreset,
            ],
        ]);
    }

    /**
     * Terapkan preset jam kerja pada DU/DI sandbox agar Admin bisa menguji skenario tepat waktu, terlambat,
     * maupun pulang kapan saja (24 jam, 7 hari seminggu).
     */
    public function applyTimePreset(Company $company, string $preset): string
    {
        $normalized = in_array($preset, self::TIME_PRESETS, true) ? $preset : self::PRESET_ONTIME;

        if ($normalized === self::PRESET_SCHOOL_HOURS) {
            $company->update([
                'work_days' => '7_days',
                'is_pkl_started' => true,
                'override_hours' => false,
                'custom_work_hours' => null,
            ]);
        } else {
            $now = Carbon::now();
            $lateCutoffForLateMode = $now->copy()->subMinutes(5)->format('H:i:00');
            if ($now->hour === 0 && $now->minute < 6) {
                $lateCutoffForLateMode = '00:00:00';
            }

            $hours = match ($normalized) {
                self::PRESET_LATE => [
                    'checkin_start' => '00:00:00',
                    'checkin_late' => $lateCutoffForLateMode,
                    'checkin_alfa' => '23:59:59',
                    'checkout_start' => '00:00:00',
                ],
                self::PRESET_CHECKOUT_CLOSED => [
                    'checkin_start' => '00:00:00',
                    'checkin_late' => '23:58:00',
                    'checkin_alfa' => '23:59:59',
                    'checkout_start' => '23:59:00',
                ],
                default => [
                    'checkin_start' => '00:00:00',
                    'checkin_late' => '23:58:00',
                    'checkin_alfa' => '23:59:59',
                    'checkout_start' => '00:00:00',
                ],
            };

            $company->update([
                'work_days' => '7_days',
                'is_pkl_started' => true,
                'override_hours' => true,
                'custom_work_hours' => $hours,
            ]);
        }

        if (session()->has(self::SESSION_KEY)) {
            $current = (array) session(self::SESSION_KEY, []);
            $current['time_preset'] = $normalized;
            session([self::SESSION_KEY => $current]);
        }

        return $normalized;
    }

    /**
     * Ganti jurusan siswa sandbox secara instan untuk menguji CP, Pengumuman, & Quotes Jurusan berbeda.
     */
    public function switchMajor(School $school, int $majorId): Major
    {
        $major = Major::where('school_id', $school->id)->findOrFail($majorId);
        $env = $this->ensureSandboxEnvironment($school, $major->id);
        $class = $this->resolveOrCreateClass($school, $major);
        $env['student']->update(['class_id' => $class->id]);

        return $major;
    }

    /**
     * Perbarui opsi geofencing GPS pada DU/DI sandbox.
     */
    public function updateGeofenceConfig(
        Company $company,
        bool $gpsEnabled,
        ?float $latitude = null,
        ?float $longitude = null,
        ?int $radiusMeters = null
    ): Company {
        $payload = ['gps_enabled' => $gpsEnabled];
        if ($latitude !== null && $longitude !== null) {
            $payload['latitude'] = $latitude;
            $payload['longitude'] = $longitude;
        }
        if ($radiusMeters !== null && $radiusMeters >= 20) {
            $payload['radius_meters'] = min($radiusMeters, 5000);
        }

        $company->update($payload);

        return $company->fresh();
    }

    /**
     * Terapkan lompatan kondisi harian (Quick State) pada siswa sandbox untuk pengujian instan.
     */
    public function applyQuickState(StudentPkl $spkl, Company $company, string $state): string
    {
        $today = Carbon::today()->toDateString();

        return DB::transaction(function () use ($spkl, $company, $state, $today) {
            $this->clearTodaySandboxData($spkl, $today);

            if ($state === 'reset_today') {
                return 'Status hari ini direset: Siswa belum melakukan presensi masuk maupun mengisi jurnal.';
            }

            if ($state === 'checked_in_no_journal') {
                $this->applyTimePreset($company, self::PRESET_ONTIME);
                Attendance::create([
                    'school_id' => $spkl->school_id,
                    'student_pkl_id' => $spkl->id,
                    'date' => $today,
                    'checkin_time' => '07:05:00',
                    'status' => 'hadir',
                    'is_within_radius' => true,
                    'checkout_notes' => '[SIMULATOR] Simulasi Masuk Tanpa Jurnal',
                ]);

                return 'Diset: Sudah Presensi Masuk (07.05 WIB) & Jurnal masih kosong. Klik tombol Presensi Pulang di HP untuk menguji popup pilihan interaktif!';
            }

            if ($state === 'checked_in_late_no_journal') {
                $this->applyTimePreset($company, self::PRESET_LATE);
                Attendance::create([
                    'school_id' => $spkl->school_id,
                    'student_pkl_id' => $spkl->id,
                    'date' => $today,
                    'checkin_time' => '08:25:00',
                    'status' => 'terlambat',
                    'is_within_radius' => true,
                    'checkout_notes' => '[SIMULATOR] Simulasi Masuk Terlambat',
                ]);

                return 'Diset: Sudah Presensi Masuk Terlambat (08.25 WIB) & Jurnal masih kosong.';
            }

            if ($state === 'checked_in_with_journal') {
                $this->applyTimePreset($company, self::PRESET_ONTIME);
                Attendance::create([
                    'school_id' => $spkl->school_id,
                    'student_pkl_id' => $spkl->id,
                    'date' => $today,
                    'checkin_time' => '07:05:00',
                    'status' => 'hadir',
                    'is_within_radius' => true,
                    'checkout_notes' => '[SIMULATOR] Simulasi Masuk + Jurnal Terisi',
                ]);

                Journal::create([
                    'school_id' => $spkl->school_id,
                    'student_pkl_id' => $spkl->id,
                    'date' => $today,
                    'activity_description' => 'Melaksanakan kegiatan praktik kerja lapangan sesuai instruksi pembimbing industri, memeriksa kesiapan peralatan kerja, serta menyusun dokumentasi hasil pekerjaan harian secara tertib dan sistematis.',
                    'status' => 'submitted',
                ]);

                return 'Diset: Sudah Presensi Masuk + Jurnal Hari Ini Terisi. Silakan lakukan Presensi Pulang di HP untuk menguji selebrasi Komplit 100%!';
            }

            if ($state === 'completed_all') {
                $this->applyTimePreset($company, self::PRESET_ONTIME);
                Attendance::create([
                    'school_id' => $spkl->school_id,
                    'student_pkl_id' => $spkl->id,
                    'date' => $today,
                    'checkin_time' => '07:05:00',
                    'checkout_time' => '16:05:00',
                    'status' => 'hadir',
                    'is_within_radius' => true,
                    'is_checkout_within_radius' => true,
                    'checkout_notes' => '[SIMULATOR] Simulasi Presensi Komplit',
                ]);

                Journal::create([
                    'school_id' => $spkl->school_id,
                    'student_pkl_id' => $spkl->id,
                    'date' => $today,
                    'activity_description' => 'Melaksanakan seluruh rangkaian tugas praktik kerja lapangan dari pagi hingga sore hari, melakukan pengecekan kualitas hasil kerja, dan melaporkan progres kepada pembimbing lapangan.',
                    'status' => 'submitted',
                ]);

                return 'Diset: Presensi Masuk, Jurnal Harian, dan Presensi Pulang hari ini sudah tuntas 100% (layar Tiket Selesai).';
            }

            return 'Status simulator diperbarui.';
        });
    }

    /**
     * Bangun contoh payload popup untuk ke-5 skenario quotes sesuai jurusan siswa sandbox saat ini,
     * agar Admin dapat memicu pratinjau instan di dalam layar HP simulator kapan saja.
     *
     * @return array<string, array<string, mixed>>
     */
    public function buildPreviewQuotePayloads(StudentPkl $spkl, ?string $studentName = null): array
    {
        $quoteService = app(AttendanceQuoteService::class);
        $name = $studentName ?: 'Siswa Simulator';

        $attOnTime = new Attendance([
            'id' => 9001,
            'student_pkl_id' => $spkl->id,
            'date' => Carbon::today()->toDateString(),
            'status' => 'hadir',
            'checkin_time' => '07:05:00',
        ]);

        $attLate = new Attendance([
            'id' => 9002,
            'student_pkl_id' => $spkl->id,
            'date' => Carbon::today()->toDateString(),
            'status' => 'terlambat',
            'checkin_time' => '08:22:00',
        ]);

        return [
            'checkin' => $quoteService->buildPopupPayload(
                AttendanceQuoteService::EVENT_CHECKIN,
                $attOnTime,
                $spkl,
                $name,
                false,
                true
            ),
            'checkin_late' => $quoteService->buildPopupPayload(
                AttendanceQuoteService::EVENT_CHECKIN,
                $attLate,
                $spkl,
                $name,
                false,
                true
            ),
            'pre_checkout' => $quoteService->buildPreCheckoutChoicePayload(
                $attOnTime,
                $spkl,
                $name,
                false,
                null,
                true
            ) ?? [],
            'checkout_missing_journal' => $quoteService->buildPopupPayload(
                AttendanceQuoteService::EVENT_CHECKOUT,
                $attOnTime,
                $spkl,
                $name,
                false,
                true
            ),
            'all_complete' => $quoteService->buildPopupPayload(
                AttendanceQuoteService::EVENT_CHECKOUT,
                $attOnTime,
                $spkl,
                $name,
                true,
                true
            ),
        ];
    }

    /**
     * Hapus tuntas seluruh akun siswa sandbox, perusahaan sandbox, dan berkas/data uji cobanya dari sekolah ini.
     */
    public function destroySandboxEnvironment(School $school): void
    {
        DB::transaction(function () use ($school) {
            $email = $this->sandboxEmail($school->id);
            $user = User::where('school_id', $school->id)->where('email', $email)->first();
            $secureFiles = app(SecureFileService::class);

            if ($user && $user->student) {
                $student = $user->student;
                $spkls = StudentPkl::where('student_id', $student->id)->get();

                foreach ($spkls as $spkl) {
                    $attendances = Attendance::where('student_pkl_id', $spkl->id)->get();
                    foreach ($attendances as $att) {
                        if ($att->checkin_photo_path) {
                            $secureFiles->delete($att->checkin_photo_path);
                        }
                        if ($att->checkout_photo_path) {
                            $secureFiles->delete($att->checkout_photo_path);
                        }
                        $att->delete();
                    }

                    $journals = Journal::with('photos')->where('student_pkl_id', $spkl->id)->get();
                    foreach ($journals as $journal) {
                        foreach ($journal->photos as $photo) {
                            if ($photo->photo_path) {
                                $secureFiles->delete($photo->photo_path);
                            }
                            $photo->delete();
                        }
                        $journal->learningObjectives()->detach();
                        $journal->approvals()->delete();
                        $journal->delete();
                    }

                    $requests = AttendanceRequest::where('student_pkl_id', $spkl->id)->get();
                    foreach ($requests as $req) {
                        if ($req->attachment_path) {
                            $secureFiles->delete($req->attachment_path);
                        }
                        $req->delete();
                    }

                    IncidentReport::where('student_pkl_id', $spkl->id)->delete();
                    StudentMessage::where('student_pkl_id', $spkl->id)->delete();
                    StudentMessageSession::where('student_pkl_id', $spkl->id)->delete();
                    StudentFaceSample::where('student_pkl_id', $spkl->id)->delete();
                    StudentFaceProfile::where('student_pkl_id', $spkl->id)->delete();

                    $spkl->delete();
                }

                $student->delete();
            }

            if ($user) {
                Profile::where('user_id', $user->id)->delete();
                $user->delete();
            }

            Company::where('school_id', $school->id)
                ->where('name', self::SANDBOX_COMPANY_NAME)
                ->whereDoesntHave('studentPkls')
                ->delete();

            session()->forget(self::SESSION_KEY);
        });
    }

    private function clearTodaySandboxData(StudentPkl $spkl, string $date): void
    {
        $secureFiles = app(SecureFileService::class);

        $attendances = Attendance::where('student_pkl_id', $spkl->id)->forDate($date)->get();
        foreach ($attendances as $att) {
            if ($att->checkin_photo_path) {
                $secureFiles->delete($att->checkin_photo_path);
            }
            if ($att->checkout_photo_path) {
                $secureFiles->delete($att->checkout_photo_path);
            }
            $att->delete();
        }

        $journals = Journal::with('photos')->where('student_pkl_id', $spkl->id)->forDate($date)->get();
        foreach ($journals as $journal) {
            foreach ($journal->photos as $photo) {
                if ($photo->photo_path) {
                    $secureFiles->delete($photo->photo_path);
                }
                $photo->delete();
            }
            $journal->learningObjectives()->detach();
            $journal->approvals()->delete();
            $journal->delete();
        }
    }

    private function resolveTargetMajor(School $school, ?int $preferredMajorId = null): Major
    {
        if ($preferredMajorId) {
            $found = Major::where('school_id', $school->id)->find($preferredMajorId);
            if ($found) {
                return $found;
            }
        }

        $nonDpib = Major::where('school_id', $school->id)
            ->where('code', '!=', 'DPIB')
            ->orderBy('code')
            ->first();

        if ($nonDpib) {
            return $nonDpib;
        }

        $anyMajor = Major::where('school_id', $school->id)->orderBy('id')->first();
        if ($anyMajor) {
            return $anyMajor;
        }

        return Major::create([
            'school_id' => $school->id,
            'code' => 'GP',
            'name' => 'Teknik Geologi Pertambangan',
        ]);
    }

    private function resolveOrCreateClass(School $school, Major $major): SchoolClass
    {
        $existing = SchoolClass::where('school_id', $school->id)
            ->where('major_id', $major->id)
            ->orderBy('name')
            ->first();

        if ($existing) {
            return $existing;
        }

        return SchoolClass::create([
            'school_id' => $school->id,
            'major_id' => $major->id,
            'name' => "XII {$major->code} 1",
            'grade_level' => 'XII',
            'academic_year' => '2026/2027',
        ]);
    }

    private function resolveOrCreatePeriod(School $school): PklPeriod
    {
        $active = PklPeriod::where('school_id', $school->id)
            ->where('is_active', true)
            ->latest('id')
            ->first();

        if ($active) {
            return $active;
        }

        $any = PklPeriod::where('school_id', $school->id)->latest('id')->first();
        if ($any) {
            return $any;
        }

        return PklPeriod::create([
            'school_id' => $school->id,
            'name' => 'Periode PKL Aktif',
            'start_date' => Carbon::today()->subMonth()->toDateString(),
            'end_date' => Carbon::today()->addMonths(5)->toDateString(),
            'is_active' => true,
        ]);
    }

    private function resolveOrCreateSandboxCompany(School $school): Company
    {
        $company = Company::where('school_id', $school->id)
            ->where('name', self::SANDBOX_COMPANY_NAME)
            ->first();

        if (! $company) {
            $company = Company::create([
                'school_id' => $school->id,
                'name' => self::SANDBOX_COMPANY_NAME,
                'address' => 'Area Sandbox Simulator Siswa VokaTrack',
                'contact_person' => 'Pembimbing Sandbox DU/DI',
                'phone' => '081200001111',
                'latitude' => -7.21620000,
                'longitude' => 107.90150000,
                'radius_meters' => 150,
                'gps_enabled' => false,
                'is_pkl_started' => true,
                'work_days' => '7_days',
                'override_hours' => true,
                'custom_work_hours' => [
                    'checkin_start' => '00:00:00',
                    'checkin_late' => '23:58:00',
                    'checkin_alfa' => '23:59:59',
                    'checkout_start' => '00:00:00',
                ],
                'requires_industry_approval' => true,
            ]);
        }

        return $company;
    }

    private function detectCurrentTimePreset(Company $company): string
    {
        $stored = session(self::SESSION_KEY.'.time_preset');
        if (is_string($stored) && in_array($stored, self::TIME_PRESETS, true)) {
            return $stored;
        }

        if (! $company->override_hours) {
            return self::PRESET_SCHOOL_HOURS;
        }

        return self::PRESET_ONTIME;
    }
}
