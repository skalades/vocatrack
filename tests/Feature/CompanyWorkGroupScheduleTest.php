<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\Company;
use App\Models\CompanyScheduleOverride;
use App\Models\CompanyWorkGroup;
use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\Profile;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolHoliday;
use App\Models\Student;
use App\Models\StudentPkl;
use App\Models\StudentWorkGroupAssignment;
use App\Models\Supervisor;
use App\Models\Teacher;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\StudentScheduleService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class CompanyWorkGroupScheduleTest extends TestCase
{
    use RefreshDatabase;

    protected School $school;

    protected User $adminUser;

    protected User $kajurUser;

    protected User $dudiUser;

    protected User $studentUserA;

    protected User $studentUserB;

    protected Major $major;

    protected Major $otherMajor;

    protected Teacher $teacher;

    protected Company $company;

    protected StudentPkl $spklA;

    protected StudentPkl $spklB;

    protected PklPeriod $period;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::create([
            'npsn' => '30112233',
            'name' => 'SMK Negeri Shift Uji',
            'address' => 'Garut',
            'phone' => '0262-112233',
            'email' => 'smkshift@test.sch.id',
            'is_active' => true,
        ]);

        $this->adminUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Admin Shift',
            'email' => 'admin@shift.test',
            'password' => bcrypt('password'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);
        Profile::create(['user_id' => $this->adminUser->id, 'gender' => 'L']);

        $this->kajurUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Kajur Shift',
            'email' => 'kajur@shift.test',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        Profile::create(['user_id' => $this->kajurUser->id, 'gender' => 'L']);
        $this->teacher = Teacher::create(['user_id' => $this->kajurUser->id, 'nip' => '19850101']);

        $this->major = Major::create([
            'school_id' => $this->school->id,
            'code' => 'TKJ',
            'name' => 'Teknik Komputer Jaringan',
            'head_teacher_id' => $this->teacher->id,
        ]);

        $this->otherMajor = Major::create([
            'school_id' => $this->school->id,
            'code' => 'TKR',
            'name' => 'Teknik Kendaraan Ringan',
        ]);

        $class = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $this->major->id,
            'name' => 'XII TKJ 1',
            'grade_level' => 'XII',
            'academic_year' => '2026/2027',
        ]);

        $this->company = Company::create([
            'school_id' => $this->school->id,
            'created_by_user_id' => $this->adminUser->id,
            'name' => 'PT Anugerah Karya Lautan Berkah',
            'address' => 'Garut',
            'contact_person' => 'Pak Budi',
            'phone' => '08123456789',
            'work_days' => '6_days',
            'is_pkl_started' => true,
        ]);
        $this->company->majors()->attach($this->major->id);

        $this->dudiUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Mentor DUDI',
            'email' => 'mentor@shift.test',
            'password' => bcrypt('password'),
            'role' => 'pembimbing-dudi',
            'is_active' => true,
        ]);
        Profile::create(['user_id' => $this->dudiUser->id, 'gender' => 'L']);
        $supervisor = Supervisor::create([
            'user_id' => $this->dudiUser->id,
            'company_id' => $this->company->id,
            'position' => 'HRD',
        ]);

        $this->period = PklPeriod::create([
            'school_id' => $this->school->id,
            'name' => 'PKL 2026/2027',
            'start_date' => '2026-12-01',
            'end_date' => '2027-03-31',
            'is_active' => true,
        ]);

        $this->studentUserA = User::create([
            'school_id' => $this->school->id,
            'name' => 'Atisyah Rahma',
            'email' => 'atisyah@shift.test',
            'password' => bcrypt('password'),
            'role' => 'siswa',
            'is_active' => true,
        ]);
        Profile::create(['user_id' => $this->studentUserA->id, 'gender' => 'P']);
        $studentA = Student::create([
            'user_id' => $this->studentUserA->id,
            'class_id' => $class->id,
            'nis' => '1001',
            'nisn' => '0011223301',
        ]);

        $this->studentUserB = User::create([
            'school_id' => $this->school->id,
            'name' => 'Ahmad Yusuf',
            'email' => 'ahmad@shift.test',
            'password' => bcrypt('password'),
            'role' => 'siswa',
            'is_active' => true,
        ]);
        Profile::create(['user_id' => $this->studentUserB->id, 'gender' => 'L']);
        $studentB = Student::create([
            'user_id' => $this->studentUserB->id,
            'class_id' => $class->id,
            'nis' => '1002',
            'nisn' => '0011223302',
        ]);

        $this->spklA = StudentPkl::create([
            'school_id' => $this->school->id,
            'student_id' => $studentA->id,
            'company_id' => $this->company->id,
            'pkl_period_id' => $this->period->id,
            'teacher_id' => $this->teacher->id,
            'supervisor_id' => $supervisor->id,
            'start_date' => '2026-12-01',
            'end_date' => '2027-03-31',
            'status' => 'active',
        ]);

        $this->spklB = StudentPkl::create([
            'school_id' => $this->school->id,
            'student_id' => $studentB->id,
            'company_id' => $this->company->id,
            'pkl_period_id' => $this->period->id,
            'teacher_id' => $this->teacher->id,
            'supervisor_id' => $supervisor->id,
            'start_date' => '2026-12-01',
            'end_date' => '2027-03-31',
            'status' => 'active',
        ]);
    }

    protected function createOddEvenGroups(): array
    {
        $groupA = CompanyWorkGroup::create([
            'school_id' => $this->school->id,
            'company_id' => $this->company->id,
            'name' => 'Group A (Ganjil)',
            'color' => 'indigo',
            'schedule_type' => 'odd_dates',
            'excluded_weekdays' => [7], // Minggu libur
            'override_hours' => true,
            'custom_work_hours' => [
                'checkin_start' => '06:00:00',
                'checkin_late' => '07:30:00',
                'checkin_alfa' => '10:00:00',
                'checkout_start' => '15:00:00',
            ],
            'is_active' => true,
        ]);

        $groupB = CompanyWorkGroup::create([
            'school_id' => $this->school->id,
            'company_id' => $this->company->id,
            'name' => 'Group B (Genap)',
            'color' => 'amber',
            'schedule_type' => 'even_dates',
            'excluded_weekdays' => [7], // Minggu libur
            'override_hours' => true,
            'custom_work_hours' => [
                'checkin_start' => '12:00:00',
                'checkin_late' => '13:30:00',
                'checkin_alfa' => '15:00:00',
                'checkout_start' => '21:00:00',
            ],
            'is_active' => true,
        ]);

        $scheduleService = app(StudentScheduleService::class);
        $scheduleService->assignWorkGroup($this->spklA, $groupA, null, null, 'Jadwal Awal', $this->adminUser->id);
        $scheduleService->assignWorkGroup($this->spklB, $groupB, null, null, 'Jadwal Awal', $this->adminUser->id);

        return [$groupA, $groupB];
    }

    public function test_odd_even_groups_respect_sundays_and_holidays_like_december_2026_schedule(): void
    {
        $this->createOddEvenGroups();
        $scheduleService = app(StudentScheduleService::class);

        SchoolHoliday::create([
            'school_id' => $this->school->id,
            'holiday_date' => '2026-12-25',
            'title' => 'Hari Raya Natal',
            'is_national' => true,
        ]);

        // 1 Des 2026 (Selasa, Ganjil) -> Group A masuk, Group B libur
        $dec1A = $scheduleService->resolveDaySchedule($this->spklA, Carbon::parse('2026-12-01'));
        $dec1B = $scheduleService->resolveDaySchedule($this->spklB, Carbon::parse('2026-12-01'));
        $this->assertTrue($dec1A['is_work_day']);
        $this->assertFalse($dec1B['is_work_day']);

        // 2 Des 2026 (Rabu, Genap) -> Group A libur, Group B masuk
        $dec2A = $scheduleService->resolveDaySchedule($this->spklA, Carbon::parse('2026-12-02'));
        $dec2B = $scheduleService->resolveDaySchedule($this->spklB, Carbon::parse('2026-12-02'));
        $this->assertFalse($dec2A['is_work_day']);
        $this->assertTrue($dec2B['is_work_day']);

        // 5 Des 2026 (Sabtu, Ganjil) -> Group A masuk
        $this->assertTrue($scheduleService->resolveDaySchedule($this->spklA, Carbon::parse('2026-12-05'))['is_work_day']);

        // 6 Des 2026 (Minggu, Genap) -> Keduanya libur karena excluded_weekdays=[7]
        $this->assertFalse($scheduleService->resolveDaySchedule($this->spklA, Carbon::parse('2026-12-06'))['is_work_day']);
        $this->assertFalse($scheduleService->resolveDaySchedule($this->spklB, Carbon::parse('2026-12-06'))['is_work_day']);

        // 7 Des 2026 (Senin, Ganjil) -> Group A masuk lagi setelah Minggu!
        $this->assertTrue($scheduleService->resolveDaySchedule($this->spklA, Carbon::parse('2026-12-07'))['is_work_day']);
        $this->assertFalse($scheduleService->resolveDaySchedule($this->spklB, Carbon::parse('2026-12-07'))['is_work_day']);

        // 13 Des 2026 (Minggu, Ganjil) -> Keduanya libur karena Minggu
        $this->assertFalse($scheduleService->resolveDaySchedule($this->spklA, Carbon::parse('2026-12-13'))['is_work_day']);
        $this->assertFalse($scheduleService->resolveDaySchedule($this->spklB, Carbon::parse('2026-12-13'))['is_work_day']);

        // 25 Des 2026 (Jumat, Ganjil, Tanggal Merah) -> Libur
        $dec25A = $scheduleService->resolveDaySchedule($this->spklA, Carbon::parse('2026-12-25'));
        $this->assertFalse($dec25A['is_work_day']);
        $this->assertTrue($dec25A['is_effective_holiday']);
    }

    public function test_per_group_work_hours_are_enforced_during_checkin_and_alfa_evaluation(): void
    {
        $this->createOddEvenGroups();
        $attendanceService = app(AttendanceService::class);

        // 1 Des 2026 pukul 07:45 -> Group A batas telat 07:30 => terlambat
        Carbon::setTestNow(Carbon::parse('2026-12-01 07:45:00'));
        $attA = $attendanceService->recordCheckIn($this->spklA, []);
        $this->assertEquals('terlambat', $attA->status);

        // Evaluasi alfa pada 1 Des 2026 (Ganjil): Siswa B (Group B Genap) TIDAK boleh ditandai alfa!
        Carbon::setTestNow(Carbon::parse('2026-12-01 22:00:00'));
        $this->artisan('vokatrack:evaluate-absence')->assertSuccessful();
        $this->assertFalse(Attendance::where('student_pkl_id', $this->spklB->id)->whereDate('date', '2026-12-01')->exists());

        // 2 Des 2026 pukul 13:20 -> Group B batas telat 13:30 => hadir
        Carbon::setTestNow(Carbon::parse('2026-12-02 13:20:00'));
        $attB = $attendanceService->recordCheckIn($this->spklB, []);
        $this->assertEquals('hadir', $attB->status);

        // Izin rentang 2-3 Des untuk Siswa A (Ganjil) -> tanggal 2 (Genap/off) TIDAK dibuatkan record izin
        AttendanceRequest::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spklA->id,
            'type' => 'izin',
            'start_date' => '2026-12-02',
            'end_date' => '2026-12-03',
            'reason' => 'Acara keluarga',
            'status' => 'approved',
        ]);

        Carbon::setTestNow(Carbon::parse('2026-12-02 22:00:00'));
        $this->artisan('vokatrack:evaluate-absence')->assertSuccessful();
        $this->assertFalse(Attendance::where('student_pkl_id', $this->spklA->id)->whereDate('date', '2026-12-02')->exists());

        Carbon::setTestNow(Carbon::parse('2026-12-03 22:00:00'));
        $this->artisan('vokatrack:evaluate-absence')->assertSuccessful();
        $this->assertTrue(Attendance::where('student_pkl_id', $this->spklA->id)->whereDate('date', '2026-12-03')->where('status', 'izin')->exists());

        Carbon::setTestNow();
    }

    public function test_rotation_preserves_past_schedule_history_and_applies_new_group_from_effective_date(): void
    {
        [$groupA, $groupB] = $this->createOddEvenGroups();
        $scheduleService = app(StudentScheduleService::class);

        // Rotasikan Siswa A ke Group B mulai 2027-01-01
        $scheduleService->assignWorkGroup(
            $this->spklA,
            $groupB,
            Carbon::parse('2027-01-01'),
            null,
            'Rotasi Januari 2027',
            $this->adminUser->id
        );

        $assignments = StudentWorkGroupAssignment::where('student_pkl_id', $this->spklA->id)
            ->orderBy('id')
            ->get();
        $this->assertCount(2, $assignments);
        $this->assertEquals('2026-12-31', $assignments->first()->end_date->toDateString());

        // Histori Des 2026 masih ikut Group A (15 Des ganjil = masuk)
        $dec15 = $scheduleService->resolveDaySchedule($this->spklA, Carbon::parse('2026-12-15'));
        $this->assertEquals($groupA->id, $dec15['work_group']->id);
        $this->assertTrue($dec15['is_work_day']);

        // Mulai Jan 2027 ikut Group B (1 Jan ganjil = libur, 2 Jan genap = masuk)
        $jan1 = $scheduleService->resolveDaySchedule($this->spklA, Carbon::parse('2027-01-01'));
        $jan2 = $scheduleService->resolveDaySchedule($this->spklA, Carbon::parse('2027-01-02'));
        $this->assertEquals($groupB->id, $jan1['work_group']->id);
        $this->assertFalse($jan1['is_work_day']);
        $this->assertTrue($jan2['is_work_day']);
    }

    public function test_date_overrides_follow_student_over_group_over_company_priority(): void
    {
        [$groupA, $groupB] = $this->createOddEvenGroups();
        $scheduleService = app(StudentScheduleService::class);

        // 1. Override level perusahaan: 1 Des diliburkan semua
        $scheduleService->upsertOverride($this->company, [
            'override_date' => '2026-12-01',
            'override_type' => 'off',
            'reason' => 'Pemadaman listrik pabrik',
        ], $this->adminUser->id);

        $this->assertFalse($scheduleService->resolveDaySchedule($this->spklA, Carbon::parse('2026-12-01'))['is_work_day']);

        // 2. Override level siswa: Siswa B tetap masuk tanggal 1 Des ikut jam Group B (tukar shift)
        $scheduleService->upsertOverride($this->company, [
            'override_date' => '2026-12-01',
            'student_pkl_id' => $this->spklB->id,
            'override_type' => 'work',
            'target_work_group_id' => $groupB->id,
            'reason' => 'Masuk piket khusus',
        ], $this->adminUser->id);

        $resB = $scheduleService->resolveDaySchedule($this->spklB, Carbon::parse('2026-12-01'));
        $this->assertTrue($resB['is_work_day']);
        $this->assertTrue($resB['is_override']);
        $this->assertEquals('13:30:00', $resB['work_hours']['checkin_late']);
    }

    public function test_admin_kajur_and_dudi_can_manage_schedule_with_proper_authorization(): void
    {
        // Admin sekolah buat grup ganjil via HTTP
        $this->actingAs($this->adminUser);
        $this->get(route('adminsekolah.companies.schedule', $this->company))->assertOk();

        $this->post(route('adminsekolah.companies.schedule.groups.store', $this->company), [
            'name' => 'Group A Ganjil',
            'color' => 'indigo',
            'schedule_type' => 'odd_dates',
            'excluded_weekdays' => [7],
            'works_on_holidays_mode' => 'no',
            'override_hours' => '1',
            'checkin_start' => '06:30',
            'checkin_late' => '07:30',
            'checkin_alfa' => '10:00',
            'checkout_start' => '15:30',
        ])->assertSessionHasNoErrors();

        $group = CompanyWorkGroup::where('company_id', $this->company->id)->firstOrFail();

        // Kajur jurusan terkait boleh akses dan assign siswa
        $this->actingAs($this->kajurUser);
        $this->get(route('kajur.companies.schedule', $this->company))->assertOk();
        $this->post(route('kajur.companies.schedule.assign', $this->company), [
            'work_group_id' => $group->id,
            'student_pkl_ids' => [$this->spklA->id],
            'start_date' => '2026-12-01',
            'notes' => 'Plotting Kajur',
        ])->assertSessionHasNoErrors();

        // Kajur ditolak untuk perusahaan yang tidak terhubung ke jurusannya
        $unrelatedCompany = Company::create([
            'school_id' => $this->school->id,
            'name' => 'Bengkel Otomotif',
            'address' => 'Garut',
            'contact_person' => 'Doni',
            'phone' => '08111',
            'work_days' => '6_days',
        ]);
        $unrelatedCompany->majors()->attach($this->otherMajor->id);
        $this->get(route('kajur.companies.schedule', $unrelatedCompany))->assertForbidden();

        // Pembimbing DU/DI boleh buat override tanggal
        $this->actingAs($this->dudiUser);
        $this->get(route('dudi.schedule'))->assertOk();
        $this->post(route('dudi.schedule.overrides.store'), [
            'override_date' => '2026-12-03',
            'target_scope' => 'group',
            'work_group_id' => $group->id,
            'override_type' => 'off',
            'reason' => 'Stock opname',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(
            CompanyScheduleOverride::where('company_id', $this->company->id)
                ->where('work_group_id', $group->id)
                ->whereDate('override_date', '2026-12-03')
                ->exists()
        );

        // Siswa A melihat info grup & off-shift di beranda saat 2 Des 2026 (Genap = Off)
        Carbon::setTestNow(Carbon::parse('2026-12-02 08:00:00'));
        $this->actingAs($this->studentUserA);
        $this->get(route('student.home'))
            ->assertOk()
            ->assertSee('Group A Ganjil')
            ->assertSee('Off Shift Hari Ini');
        Carbon::setTestNow();
    }

    public function test_cross_day_night_shift_supports_next_day_checkout_and_deferred_alfa(): void
    {
        $nightGroup = CompanyWorkGroup::create([
            'school_id' => $this->school->id,
            'company_id' => $this->company->id,
            'name' => 'Shift Malam',
            'color' => 'purple',
            'schedule_type' => 'odd_dates',
            'excluded_weekdays' => [7],
            'override_hours' => true,
            'custom_work_hours' => [
                'checkin_start' => '21:00:00',
                'checkin_late' => '22:00:00',
                'checkin_alfa' => '23:30:00',
                'checkout_start' => '06:00:00',
            ],
            'is_active' => true,
        ]);

        $scheduleService = app(StudentScheduleService::class);
        $attendanceService = app(AttendanceService::class);

        $scheduleService->assignWorkGroup($this->spklA, $nightGroup, null, null, 'Shift Malam', $this->adminUser->id);
        $scheduleService->assignWorkGroup($this->spklB, $nightGroup, null, null, 'Shift Malam', $this->adminUser->id);

        // 1 Des 2026 jam 21:30 -> Siswa A check-in (hadir)
        Carbon::setTestNow(Carbon::parse('2026-12-01 21:30:00'));
        $attA = $attendanceService->recordCheckIn($this->spklA, []);
        $this->assertEquals('hadir', $attA->status);
        $this->assertEquals('2026-12-01', $attA->date->toDateString());

        // 1 Des 2026 jam 23:45 -> EvaluateDailyAbsence TIDAK boleh langsung meng-alfa Siswa B karena shift malam baru selesai besok 06:00
        Carbon::setTestNow(Carbon::parse('2026-12-01 23:45:00'));
        $this->artisan('vokatrack:evaluate-absence')->assertSuccessful();
        $this->assertFalse(Attendance::where('student_pkl_id', $this->spklB->id)->whereDate('date', '2026-12-01')->exists());

        // 2 Des 2026 jam 05:30 -> Belum boleh check-out karena jam pulang 06:00
        Carbon::setTestNow(Carbon::parse('2026-12-02 05:30:00'));
        $activeDisplay = $attendanceService->findActiveAttendanceForDisplay($this->spklA);
        $this->assertNotNull($activeDisplay);
        $this->assertEquals($attA->id, $activeDisplay->id);
        $dayStatusBefore = $attendanceService->getDayAttendanceStatus($this->spklA, null, $activeDisplay);
        $this->assertTrue($dayStatusBefore['is_cross_day']);
        $this->assertFalse($dayStatusBefore['can_checkout']);

        $earlyRejected = false;
        try {
            $attendanceService->recordCheckOut($this->spklA, []);
        } catch (ValidationException $e) {
            $earlyRejected = true;
        }
        $this->assertTrue($earlyRejected, 'Check-out sebelum 06:00 pada shift malam harus ditolak.');

        // 2 Des 2026 jam 06:15 -> Check-out berhasil menutup sesi check-in tanggal 1 Des!
        Carbon::setTestNow(Carbon::parse('2026-12-02 06:15:00'));
        $dayStatusAfter = $attendanceService->getDayAttendanceStatus($this->spklA, null, $activeDisplay);
        $this->assertTrue($dayStatusAfter['can_checkout']);
        $checkedOut = $attendanceService->recordCheckOut($this->spklA, []);
        $this->assertEquals('2026-12-01', $checkedOut->date->toDateString());
        $this->assertEquals('06:15:00', $checkedOut->checkout_time);

        // 2 Des 2026 jam 07:00 -> EvaluateDailyAbsence sekarang menandai Siswa B ALFA untuk shift tanggal 1 Des
        Carbon::setTestNow(Carbon::parse('2026-12-02 07:00:00'));
        $this->artisan('vokatrack:evaluate-absence')->assertSuccessful();
        $this->assertTrue(
            Attendance::where('student_pkl_id', $this->spklB->id)
                ->whereDate('date', '2026-12-01')
                ->where('status', 'alfa')
                ->exists()
        );

        Carbon::setTestNow();
    }

    public function test_effective_workdays_denominator_is_used_in_student_home_and_kepsek_rekap(): void
    {
        $this->createOddEvenGroups();
        $scheduleService = app(StudentScheduleService::class);

        // Simulasikan posisi tanggal 10 Des 2026 malam:
        // Group A (ganjil): jadwal berjalan Des 1..10 = 1, 3, 5, 7, 9 (5 hari). Total Des = 14 hari.
        // Group B (genap): jadwal berjalan Des 1..10 = 2, 4, 8, 10 (4 hari; tgl 6 Minggu libur). Total Des = 13 hari.
        Carbon::setTestNow(Carbon::parse('2026-12-10 20:00:00'));

        foreach (['2026-12-01', '2026-12-03', '2026-12-05', '2026-12-07'] as $d) {
            Attendance::create([
                'school_id' => $this->school->id,
                'student_pkl_id' => $this->spklA->id,
                'date' => $d,
                'status' => 'hadir',
                'checkin_time' => '07:00:00',
            ]);
        }
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spklA->id,
            'date' => '2026-12-09',
            'status' => 'alfa',
        ]);

        foreach (['2026-12-02', '2026-12-04', '2026-12-08', '2026-12-10'] as $d) {
            Attendance::create([
                'school_id' => $this->school->id,
                'student_pkl_id' => $this->spklB->id,
                'date' => $d,
                'status' => 'hadir',
                'checkin_time' => '13:00:00',
            ]);
        }

        $summaryA = $scheduleService->computeAttendanceSummary(
            $this->spklA,
            Attendance::where('student_pkl_id', $this->spklA->id)->get(),
            Carbon::parse('2026-12-01'),
            Carbon::parse('2026-12-31')
        );
        $summaryB = $scheduleService->computeAttendanceSummary(
            $this->spklB,
            Attendance::where('student_pkl_id', $this->spklB->id)->get(),
            Carbon::parse('2026-12-01'),
            Carbon::parse('2026-12-31')
        );

        $this->assertEquals(14, $summaryA['scheduled_total_days']);
        $this->assertEquals(5, $summaryA['scheduled_elapsed_days']);
        $this->assertEquals(80, $summaryA['attendance_rate']);

        $this->assertEquals(13, $summaryB['scheduled_total_days']);
        $this->assertEquals(4, $summaryB['scheduled_elapsed_days']);
        $this->assertEquals(100, $summaryB['attendance_rate']);

        // Beranda Siswa A menampilkan 80% dan 4/5 hari jadwal
        $this->actingAs($this->studentUserA);
        $this->get(route('student.home'))
            ->assertOk()
            ->assertSee('80%')
            ->assertSee('4/5 hari jadwal');

        // Rekap Kepala Sekolah menampilkan hari kerja efektif per shift & persentase akurat
        $kepsek = User::create([
            'school_id' => $this->school->id,
            'name' => 'Kepala Sekolah',
            'email' => 'kepsek@shift.test',
            'password' => bcrypt('password'),
            'role' => 'kepala-sekolah',
            'is_active' => true,
        ]);
        $this->actingAs($kepsek);
        $this->get(route('kepsek.rekap', ['month' => '2026-12']))
            ->assertOk()
            ->assertSee('Group A (Ganjil)')
            ->assertSee('Group B (Genap)')
            ->assertSee('80%')
            ->assertSee('100%');

        $csvResponse = $this->get(route('kepsek.rekap.export', [
            'class_id' => $this->spklA->student->class_id,
            'month' => '2026-12',
        ]));
        $csvResponse->assertOk();
        $csvContent = $csvResponse->streamedContent();
        $this->assertStringContainsString('Hari Kerja Efektif', $csvContent);
        $this->assertStringContainsString('80%', $csvContent);
        $this->assertStringContainsString('100%', $csvContent);

        Carbon::setTestNow();
    }

    public function test_excel_matrix_export_and_color_based_import_work_end_to_end(): void
    {
        $this->actingAs($this->adminUser);

        // 1. Export Excel (.xlsx)
        $exportResponse = $this->get(route('adminsekolah.companies.schedule.export', [
            'company' => $this->company,
            'month' => '2026-12',
        ]));
        $exportResponse->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $exportResponse->headers->get('content-type'));

        // 2. Bangun file Excel berformat mirip gambar (judul GROUP A / GROUP B + sel berwarna tanpa teks)
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setCellValue('A1', 'JADWAL PRAKTEK KERJA LAPANGAN');
        $sheet->setCellValue('A2', 'BULAN : DESEMBER 2026');
        $sheet->setCellValue('A3', 'NAMA');
        $sheet->setCellValue('B3', 'ASAL SEKOLAH');
        for ($d = 1; $d <= 31; $d++) {
            $col = Coordinate::stringFromColumnIndex(2 + $d);
            $sheet->setCellValue("{$col}3", $d);
        }

        // Row 4: GROUP A
        $sheet->setCellValue('A4', 'GROUP A');
        // Row 5: 1. Atisyah Rahma -> warna biru pada tanggal ganjil non-Minggu + pengecualian masuk di 2 Des
        $sheet->setCellValue('A5', '1. ATISYAH RAHMA');
        $sheet->setCellValue('B5', 'SMKN 9 GARUT');

        // Row 6: GROUP B
        $sheet->setCellValue('A6', 'GROUP B');
        // Row 7: 1. Ahmad Yusuf -> warna oranye pada tanggal genap non-Minggu
        $sheet->setCellValue('A7', '1. AHMAD YUSUF');
        $sheet->setCellValue('B7', 'SMKN 2 GARUT');

        $sundays = [6, 13, 20, 27];
        for ($d = 1; $d <= 31; $d++) {
            $col = Coordinate::stringFromColumnIndex(2 + $d);
            if (in_array($d, $sundays, true)) {
                foreach ([4, 5, 6, 7] as $r) {
                    $sheet->getStyle("{$col}{$r}")->getFill()
                        ->setFillType(Fill::FILL_SOLID)
                        ->getStartColor()->setRGB('FF6B6B');
                }

                continue;
            }

            if ($d % 2 === 1 || $d === 2) {
                $sheet->getStyle("{$col}5")->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setRGB('8EA9DB');
            }
            if ($d % 2 === 0) {
                $sheet->getStyle("{$col}7")->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setRGB('F4B084');
            }
        }

        $tmpPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'test_matrix_import_'.uniqid().'.xlsx';
        $writer = new Xlsx($spreadsheet);
        $writer->save($tmpPath);

        try {
            $uploaded = new UploadedFile(
                $tmpPath,
                'jadwal_desember_2026.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true
            );

            $importResponse = $this->post(route('adminsekolah.companies.schedule.import', $this->company), [
                'month' => '2026-12',
                'file' => $uploaded,
                'auto_create_groups' => '1',
            ]);
            $importResponse->assertSessionHasNoErrors();

            $groupA = CompanyWorkGroup::where('company_id', $this->company->id)->where('name', 'GROUP A')->firstOrFail();
            $groupB = CompanyWorkGroup::where('company_id', $this->company->id)->where('name', 'GROUP B')->firstOrFail();
            $this->assertEquals('even_dates', $groupB->schedule_type);

            $scheduleService = app(StudentScheduleService::class);
            // Atisyah: 1 Des (ganjil) masuk, 2 Des (pengecualian biru) masuk, 4 Des (genap) libur, 6 Des (Minggu merah) libur
            $this->assertTrue($scheduleService->resolveDaySchedule($this->spklA, Carbon::parse('2026-12-01'))['is_work_day']);
            $this->assertTrue($scheduleService->resolveDaySchedule($this->spklA, Carbon::parse('2026-12-02'))['is_work_day']);
            $this->assertFalse($scheduleService->resolveDaySchedule($this->spklA, Carbon::parse('2026-12-04'))['is_work_day']);
            $this->assertFalse($scheduleService->resolveDaySchedule($this->spklA, Carbon::parse('2026-12-06'))['is_work_day']);

            // Ahmad: 2 Des (genap) masuk, 3 Des (ganjil) libur, 13 Des (Minggu merah) libur
            $this->assertTrue($scheduleService->resolveDaySchedule($this->spklB, Carbon::parse('2026-12-02'))['is_work_day']);
            $this->assertFalse($scheduleService->resolveDaySchedule($this->spklB, Carbon::parse('2026-12-03'))['is_work_day']);
            $this->assertFalse($scheduleService->resolveDaySchedule($this->spklB, Carbon::parse('2026-12-13'))['is_work_day']);
        } finally {
            @unlink($tmpPath);
        }
    }

    public function test_company_closure_range_7_days_skips_auto_alfa_and_excludes_denominator(): void
    {
        $this->actingAs($this->adminUser);

        $this->post(route('adminsekolah.companies.schedule.overrides.store', $this->company), [
            'duration_mode' => '7_days',
            'override_date' => '2026-12-01',
            'target_scope' => 'company',
            'override_type' => 'off',
            'reason' => 'Renovasi bengkel 7 hari',
        ])->assertSessionHasNoErrors();

        $rows = CompanyScheduleOverride::where('company_id', $this->company->id)->get();
        $this->assertCount(7, $rows);
        $batchIds = $rows->pluck('batch_id')->unique()->values();
        $this->assertCount(1, $batchIds);
        $this->assertNotNull($batchIds->first());

        // Evaluasi alfa di tengah rentang libur (hari ke-4 = 2026-12-04) tidak boleh menandai alfa
        Carbon::setTestNow(Carbon::parse('2026-12-04 22:00:00'));
        $this->artisan('vokatrack:evaluate-absence')->assertSuccessful();
        $this->assertSame(0, Attendance::where('student_pkl_id', $this->spklA->id)->count());

        // Ringkasan 1-10 Des (perusahaan 6_days: 1..10 kecuali Minggu 6 Des = 9 hari normal; minus 1..7 Des libur kecuali 6 Des = 3 hari kerja: 8, 9, 10)
        $scheduleService = app(StudentScheduleService::class);
        $summary = $scheduleService->computeAttendanceSummary(
            $this->spklA,
            collect(),
            Carbon::parse('2026-12-01'),
            Carbon::parse('2026-12-10'),
            [],
            Carbon::parse('2026-12-10 20:00:00')
        );
        $this->assertSame(3, $summary['scheduled_total_days']);
        $this->assertSame(3, $summary['scheduled_elapsed_days']);

        // UI mengelompokkan 7 baris menjadi 1 baris ringkas
        $this->get(route('adminsekolah.companies.schedule', $this->company))
            ->assertOk()
            ->assertSee('Renovasi bengkel 7 hari')
            ->assertSee('7 hari')
            ->assertSee('Hapus Rentang');

        Carbon::setTestNow();
    }

    public function test_company_closure_1_month_custom_exception_and_batch_delete(): void
    {
        $this->actingAs($this->dudiUser);

        // Libur 1 bulan penuh (Desember 2026 = 31 hari)
        $this->post(route('dudi.schedule.overrides.store'), [
            'duration_mode' => '1_month',
            'override_date' => '2026-12-01',
            'target_scope' => 'company',
            'override_type' => 'off',
            'reason' => 'Tutup pabrik Desember',
        ])->assertSessionHasNoErrors();

        $batchRows = CompanyScheduleOverride::where('company_id', $this->company->id)->get();
        $this->assertCount(31, $batchRows);
        $batchId = $batchRows->first()->batch_id;
        $this->assertNotNull($batchId);

        // Tambahkan 1 hari pengecualian masuk (piket) di tengah masa libur untuk siswa A
        $this->post(route('dudi.schedule.overrides.store'), [
            'duration_mode' => 'single',
            'override_date' => '2026-12-15',
            'target_scope' => 'student',
            'student_pkl_id' => $this->spklA->id,
            'override_type' => 'work',
            'reason' => 'Piket khusus',
        ])->assertSessionHasNoErrors();

        $scheduleService = app(StudentScheduleService::class);
        $this->assertTrue($scheduleService->resolveDaySchedule($this->spklA, Carbon::parse('2026-12-15'))['is_work_day']);
        $this->assertFalse($scheduleService->resolveDaySchedule($this->spklA, Carbon::parse('2026-12-16'))['is_work_day']);
        $this->assertFalse($scheduleService->resolveDaySchedule($this->spklB, Carbon::parse('2026-12-15'))['is_work_day']);

        // Pastikan perusahaan lain tidak bisa menghapus batch milik perusahaan ini
        $otherCompany = Company::create([
            'school_id' => $this->school->id,
            'name' => 'PT Lain',
            'address' => 'Garut',
            'contact_person' => 'Rini',
            'phone' => '08222',
            'work_days' => '5_days',
        ]);
        $this->actingAs($this->adminUser);
        $this->delete(route('adminsekolah.companies.schedule.overrides.destroy-batch', [
            'company' => $otherCompany,
            'batchId' => $batchId,
        ]))->assertNotFound();

        // Hapus batch oleh pemilik (DU/DI) menghapus 31 baris libur, tetapi menjaga override 1 hari siswa A
        $this->actingAs($this->dudiUser);
        $this->delete(route('dudi.schedule.overrides.destroy-batch', ['batchId' => $batchId]))
            ->assertSessionHasNoErrors();

        $remaining = CompanyScheduleOverride::where('company_id', $this->company->id)->get();
        $this->assertCount(1, $remaining);
        $this->assertSame('Piket khusus', $remaining->first()->reason);
    }

    public function test_custom_override_range_validates_dates_and_max_duration(): void
    {
        $this->actingAs($this->adminUser);

        // End date sebelum start date ditolak
        $this->post(route('adminsekolah.companies.schedule.overrides.store', $this->company), [
            'duration_mode' => 'custom',
            'override_date' => '2026-12-20',
            'override_end_date' => '2026-12-10',
            'target_scope' => 'company',
            'override_type' => 'off',
            'reason' => 'Rentang salah',
        ])->assertSessionHasErrors('override_end_date');

        // Custom tanpa end date ditolak
        $this->post(route('adminsekolah.companies.schedule.overrides.store', $this->company), [
            'duration_mode' => 'custom',
            'override_date' => '2026-12-20',
            'target_scope' => 'company',
            'override_type' => 'off',
            'reason' => 'Tanpa tanggal akhir',
        ])->assertSessionHasErrors('override_end_date');

        // Rentang lebih dari 366 hari ditolak
        $this->post(route('adminsekolah.companies.schedule.overrides.store', $this->company), [
            'duration_mode' => 'custom',
            'override_date' => '2026-01-01',
            'override_end_date' => '2027-02-01',
            'target_scope' => 'company',
            'override_type' => 'off',
            'reason' => 'Terlalu panjang',
        ])->assertSessionHasErrors('override_end_date');

        // Rentang custom 10 hari berhasil
        $this->post(route('adminsekolah.companies.schedule.overrides.store', $this->company), [
            'duration_mode' => 'custom',
            'override_date' => '2026-12-10',
            'override_end_date' => '2026-12-19',
            'target_scope' => 'company',
            'override_type' => 'off',
            'reason' => 'Libur custom 10 hari',
        ])->assertSessionHasNoErrors();

        $this->assertSame(10, CompanyScheduleOverride::where('company_id', $this->company->id)->count());
    }
}
