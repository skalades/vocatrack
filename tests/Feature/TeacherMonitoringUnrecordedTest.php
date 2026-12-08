<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\Company;
use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolHoliday;
use App\Models\Student;
use App\Models\StudentPkl;
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TeacherMonitoringUnrecordedTest extends TestCase
{
    use RefreshDatabase;

    protected School $school;

    protected User $teacherUser;

    protected Teacher $teacher;

    protected Company $startedCompany;

    protected Company $unstartedCompany;

    protected PklPeriod $period;

    protected SchoolClass $class;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 1, 10, 0, 0));

        $this->school = School::create([
            'npsn' => '88990011',
            'name' => 'SMK Negeri 2 Teknologi',
            'address' => 'Jl. Industri No. 10',
            'phone' => '021-555444',
            'email' => 'info@smkn2.sch.id',
            'is_active' => true,
        ]);

        $this->teacherUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Indra Lesmana, S.Pd.',
            'email' => 'indra.guru@smkn2.sch.id',
            'password' => Hash::make('password123'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);

        $this->teacher = Teacher::create([
            'user_id' => $this->teacherUser->id,
            'nip' => '198505052010011005',
        ]);

        $major = Major::create([
            'school_id' => $this->school->id,
            'name' => 'Teknik Mesin',
            'code' => 'TM',
        ]);

        $this->class = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $major->id,
            'name' => 'XII TM 1',
            'academic_year' => '2026/2027',
        ]);

        $this->startedCompany = Company::create([
            'school_id' => $this->school->id,
            'name' => 'PT Cahaya Indotama',
            'address' => 'Kawasan Industri Blok A',
            'contact_person' => 'Pak Joko',
            'phone' => '081211112222',
            'is_pkl_started' => true,
        ]);

        $this->unstartedCompany = Company::create([
            'school_id' => $this->school->id,
            'name' => 'PT Belum Mulai',
            'address' => 'Kawasan Industri Blok B',
            'contact_person' => 'Bu Sari',
            'phone' => '081233334444',
            'is_pkl_started' => false,
        ]);

        $this->period = PklPeriod::create([
            'school_id' => $this->school->id,
            'name' => 'Periode PKL 2026',
            'start_date' => '2026-11-01',
            'end_date' => '2027-02-28',
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function createSupervisedStudent(string $name, string $nisn, Company $company): StudentPkl
    {
        $user = User::create([
            'school_id' => $this->school->id,
            'name' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)).$nisn.'@smkn2.sch.id',
            'password' => Hash::make('password123'),
            'role' => 'siswa',
            'is_active' => true,
        ]);

        $student = Student::create([
            'user_id' => $user->id,
            'class_id' => $this->class->id,
            'nis' => substr($nisn, -5),
            'nisn' => $nisn,
        ]);

        return StudentPkl::create([
            'school_id' => $this->school->id,
            'student_id' => $student->id,
            'company_id' => $company->id,
            'pkl_period_id' => $this->period->id,
            'teacher_id' => $this->teacher->id,
            'start_date' => '2026-11-01',
            'end_date' => '2027-02-28',
            'status' => 'active',
        ]);
    }

    public function test_monitoring_shows_unrecorded_students_in_default_and_filtered_views_for_mobile_and_desktop(): void
    {
        $checkedIn = $this->createSupervisedStudent('Rangga Safari', '0051000001', $this->startedCompany);
        $notCheckedIn = $this->createSupervisedStudent('Fadil Muhammad', '0051000002', $this->startedCompany);
        $approvedLeave = $this->createSupervisedStudent('Siti Izin', '0051000003', $this->startedCompany);
        $notStarted = $this->createSupervisedStudent('Budi Belum Mulai', '0051000004', $this->unstartedCompany);

        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $checkedIn->id,
            'date' => '2026-12-01',
            'status' => 'hadir',
            'checkin_time' => '07:25:00',
            'is_within_radius' => true,
        ]);

        AttendanceRequest::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $approvedLeave->id,
            'type' => 'izin',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-01',
            'reason' => 'Acara keluarga resmi',
            'status' => 'approved',
        ]);

        // 1. Mobile default ("Semua Tanggal" & "Semua") displays Belum Absen section + KPI
        $mobileDefault = $this->actingAs($this->teacherUser)->get(route('guru.monitoring', ['view' => 'mobile']));
        $mobileDefault->assertStatus(200);
        $mobileDefault->assertSee('Belum Absen (1 Siswa)', false);
        $mobileDefault->assertSee('Fadil Muhammad', false);
        $mobileDefault->assertSee('Rangga Safari', false);

        $unrecordedNames = $mobileDefault->viewData('unrecordedStudents')->pluck('student_name')->all();
        $this->assertSame(['Fadil Muhammad'], $unrecordedNames);

        // 2. Mobile dedicated filter (?status=belum_absen) shows ONLY unrecorded students (no attendance card for Rangga)
        $mobileFiltered = $this->actingAs($this->teacherUser)->get(route('guru.monitoring', ['status' => 'belum_absen']));
        $mobileFiltered->assertStatus(200);
        $mobileFiltered->assertSee('Fadil Muhammad', false);
        $mobileFiltered->assertSee('Lewat Jam Masuk', false);
        $mobileFiltered->assertDontSee('07:25 WIB', false);

        // 3. Desktop default & filtered views
        $desktopDefault = $this->actingAs($this->teacherUser)->get(route('guru.monitoring', ['view' => 'desktop']));
        $desktopDefault->assertStatus(200);
        $desktopDefault->assertSee('Siswa Belum Absen (1 Siswa)', false);
        $desktopDefault->assertSee('Fadil Muhammad', false);
        $desktopDefault->assertSee('Rangga Safari', false);

        $desktopFiltered = $this->actingAs($this->teacherUser)->get(route('guru.monitoring', ['status' => 'belum_absen']));
        $desktopFiltered->assertStatus(200);
        $desktopFiltered->assertSee('Siswa Belum Absen (1 Siswa)', false);
        $desktopFiltered->assertSee('Fadil Muhammad', false);
        $this->assertSame(0, $desktopFiltered->viewData('attendances')->total());
        $desktopFiltered->assertDontSee('07:25', false);
    }

    public function test_unrecorded_list_respects_selected_date_holidays_and_empty_state(): void
    {
        $studentA = $this->createSupervisedStudent('Rizky Saputra', '0052000001', $this->startedCompany);

        // Yesterday (Monday 2026-11-30) was a workday and Rizky did not check in
        $yesterdayRes = $this->actingAs($this->teacherUser)->get(route('guru.monitoring', [
            'view' => 'mobile',
            'date' => '2026-11-30',
            'status' => 'belum_absen',
        ]));
        $yesterdayRes->assertStatus(200);
        $yesterdayRes->assertSee('Rizky Saputra', false);

        // Mark 2026-11-30 as a school holiday -> Rizky should no longer appear as belum absen
        SchoolHoliday::create([
            'school_id' => $this->school->id,
            'holiday_date' => '2026-11-30',
            'title' => 'Hari Libur Khusus',
            'is_national' => false,
        ]);

        $holidayRes = $this->actingAs($this->teacherUser)->get(route('guru.monitoring', [
            'view' => 'mobile',
            'date' => '2026-11-30',
            'status' => 'belum_absen',
        ]));
        $holidayRes->assertStatus(200);
        $holidayRes->assertSee('Semua Siswa Sudah Absen', false);
        $this->assertEmpty($holidayRes->viewData('unrecordedStudents'));

        // On today (2026-12-01), once Rizky checks in, empty state is shown
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $studentA->id,
            'date' => '2026-12-01',
            'status' => 'hadir',
            'checkin_time' => '07:30:00',
            'is_within_radius' => true,
        ]);

        $allCheckedInRes = $this->actingAs($this->teacherUser)->get(route('guru.monitoring', [
            'view' => 'desktop',
            'status' => 'belum_absen',
        ]));
        $allCheckedInRes->assertStatus(200);
        $allCheckedInRes->assertSee('Semua Siswa Sudah Absen', false);
        $this->assertEmpty($allCheckedInRes->viewData('unrecordedStudents'));
    }
}
