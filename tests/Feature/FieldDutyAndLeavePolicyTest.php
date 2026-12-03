<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\Company;
use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentPkl;
use App\Models\Supervisor;
use App\Models\Teacher;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\JournalService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FieldDutyAndLeavePolicyTest extends TestCase
{
    use RefreshDatabase;

    private School $school;
    private User $teacherUser;
    private Teacher $teacher;
    private User $dudiUser;
    private Company $company;
    private User $studentUser;
    private StudentPkl $spkl;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::create([
            'npsn' => '87654321',
            'name' => 'SMK Negeri 2 Test',
            'email' => 'smkn2@test.sch.id',
            'address' => 'Jl. Merdeka No. 10',
            'phone' => '021-554433',
            'is_active' => true,
        ]);

        $this->teacherUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Guru Pembimbing Test',
            'email' => 'guru2@smkn2test.sch.id',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        $this->teacher = Teacher::create([
            'user_id' => $this->teacherUser->id,
            'school_id' => $this->school->id,
            'nip' => '198101012010011002',
        ]);

        $this->company = Company::create([
            'school_id' => $this->school->id,
            'name' => 'PT Lokasi Ketat',
            'address' => 'Jakarta',
            'contact_person' => 'Supervisor A',
            'phone' => '081234567891',
            'gps_enabled' => true,
            'work_days' => '5_days',
            'latitude' => -6.200000,
            'longitude' => 106.816666,
            'radius_meters' => 100,
            'is_pkl_started' => true,
        ]);

        $this->dudiUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Mentor Industri',
            'email' => 'mentor@ketat.com',
            'password' => bcrypt('password'),
            'role' => 'pembimbing-dudi',
            'is_active' => true,
        ]);
        Supervisor::create([
            'user_id' => $this->dudiUser->id,
            'company_id' => $this->company->id,
            'position' => 'Lead',
        ]);

        $this->studentUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Siswa Lapangan',
            'email' => 'siswa2@smkn2test.sch.id',
            'password' => bcrypt('password'),
            'role' => 'siswa',
            'is_active' => true,
        ]);
        $major = Major::create(['school_id' => $this->school->id, 'name' => 'TKJ', 'code' => 'TKJ']);
        $class = SchoolClass::create(['school_id' => $this->school->id, 'major_id' => $major->id, 'name' => 'XII TKJ 1', 'grade_level' => 'XII', 'academic_year' => '2026/2027']);
        $student = Student::create(['user_id' => $this->studentUser->id, 'class_id' => $class->id, 'nisn' => '9988776655', 'nis' => '54321']);

        $period = PklPeriod::create([
            'school_id' => $this->school->id,
            'name' => 'Periode 2026',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
            'is_active' => true,
        ]);

        $this->spkl = StudentPkl::create([
            'school_id' => $this->school->id,
            'student_id' => $student->id,
            'company_id' => $this->company->id,
            'teacher_id' => $this->teacher->id,
            'pkl_period_id' => $period->id,
            'status' => 'active',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_approved_dinas_luar_allows_student_checkin_and_checkout_from_anywhere(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 09:00:00'));

        $req = AttendanceRequest::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'type' => 'dinas_luar',
            'start_date' => '2026-12-07',
            'end_date' => '2026-12-07',
            'reason' => 'Instalasi jaringan di cabang Bandung',
            'destination_location' => 'Cabang Bandung',
            'status' => 'pending',
        ]);

        app(AttendanceService::class)->processRequest($req, 'approve', 'Silakan bertugas', $this->dudiUser);

        // Student visits attendance screen and sees Bebas Radius (camera check-in mode, not blocked)
        $page = $this->actingAs($this->studentUser)->get(route('student.attendance'));
        $page->assertStatus(200);
        $page->assertSee('Dinas Luar / WFH disetujui', false);
        $page->assertSee('bebas radius aktif', false);

        // Check in from Bandung (~120km away) without any outside-radius reason
        $checkinRes = $this->actingAs($this->studentUser)->postJson(route('student.checkin'), [
            'latitude' => -6.917464,
            'longitude' => 107.619123,
            'accuracy' => 12,
            'is_within_radius' => false,
        ]);
        $checkinRes->assertStatus(200)->assertJson(['success' => true]);

        $attendance = Attendance::where('student_pkl_id', $this->spkl->id)->whereDate('date', '2026-12-07')->first();
        $this->assertNotNull($attendance);
        $this->assertSame('dinas_luar', $attendance->status);
        $this->assertNotNull($attendance->checkin_time);
        $this->assertTrue((bool) $attendance->is_within_radius);

        // Check out at 17:00 from Bandung without outside-radius reason
        Carbon::setTestNow(Carbon::parse('2026-12-07 17:00:00'));

        $checkoutRes = $this->actingAs($this->studentUser)->postJson(route('student.checkout'), [
            'latitude' => -6.917464,
            'longitude' => 107.619123,
            'accuracy' => 15,
            'is_within_radius' => false,
        ]);
        $checkoutRes->assertStatus(200)->assertJson(['success' => true]);

        $attendance->refresh();
        $this->assertNotNull($attendance->checkout_time);
        $this->assertTrue((bool) $attendance->is_checkout_within_radius);
    }

    public function test_teacher_override_sakit_clears_times_and_exempts_student_from_attendance_and_journal(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 09:00:00'));

        $res = $this->actingAs($this->teacherUser)->post(route('guru.attendance.override'), [
            'student_pkl_id' => $this->spkl->id,
            'date' => '2026-12-07',
            'status' => 'sakit',
            'checkin_time' => '06:00',
            'checkout_time' => '16:00',
            'reason' => 'Siswa sakit demam tinggi, orang tua sudah melapor.',
        ]);
        $res->assertRedirect();

        $attendance = Attendance::where('student_pkl_id', $this->spkl->id)->whereDate('date', '2026-12-07')->first();
        $this->assertNotNull($attendance);
        $this->assertSame('sakit', $attendance->status);
        $this->assertNull($attendance->checkin_time);
        $this->assertNull($attendance->checkout_time);

        // Student home & ticket should clearly state no attendance or journal required
        $home = $this->actingAs($this->studentUser)->get(route('student.home'));
        $home->assertStatus(200);
        $home->assertSee('Sakit Tercatat');
        $home->assertSee('tidak berkewajiban melakukan presensi masuk/pulang maupun mengisi jurnal harian', false);
        $home->assertDontSee('Presensi Pulang (Dibuka)');

        $ticket = $this->actingAs($this->studentUser)->get(route('student.attendance'));
        $ticket->assertStatus(200);
        $ticket->assertSee('Status hari ini: Sakit');
        $ticket->assertSee('Tidak wajib mengisi jurnal harian (Sakit)');
        $ticket->assertDontSee('Jurnal hari ini sudah terisi');
        $ticket->assertDontSee('Ambil Swafoto & Presensi Pulang');

        // Journal eligibility must be false
        $eligibility = app(JournalService::class)->evaluateStudentJournalEligibility($this->spkl, '2026-12-07');
        $this->assertFalse($eligibility['allowed']);
        $this->assertSame('sakit', $eligibility['reason_code']);

        // Checkout must be rejected for non-working status
        Carbon::setTestNow(Carbon::parse('2026-12-07 17:00:00'));
        $this->expectException(ValidationException::class);
        app(AttendanceService::class)->recordCheckOut($this->spkl, []);
    }

    public function test_approved_izin_request_exempts_student_from_attendance_and_journal(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 09:00:00'));

        $req = AttendanceRequest::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'type' => 'izin',
            'start_date' => '2026-12-07',
            'end_date' => '2026-12-07',
            'reason' => 'Acara keluarga mendadak',
            'status' => 'pending',
        ]);

        app(AttendanceService::class)->processRequest($req, 'approve', 'Disetujui', $this->teacherUser);

        $eligibility = app(JournalService::class)->evaluateStudentJournalEligibility($this->spkl, '2026-12-07');
        $this->assertFalse($eligibility['allowed']);
        $this->assertSame('izin', $eligibility['reason_code']);

        $home = $this->actingAs($this->studentUser)->get(route('student.home'));
        $home->assertStatus(200);
        $home->assertSee('Izin Resmi Tercatat');
        $home->assertSee('tidak berkewajiban melakukan presensi masuk/pulang maupun mengisi jurnal harian', false);
    }
}
