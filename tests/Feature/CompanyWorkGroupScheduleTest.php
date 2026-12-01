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
}
