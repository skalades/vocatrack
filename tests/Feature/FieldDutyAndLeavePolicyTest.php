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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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
        // Check-in tepat waktu (sebelum batas keterlambatan 08:00 WIB)
        Carbon::setTestNow(Carbon::parse('2026-12-07 07:30:00'));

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

        // Check in on time from Bandung (~120km away) without any outside-radius reason
        $checkinRes = $this->actingAs($this->studentUser)->postJson(route('student.checkin'), [
            'latitude' => -6.917464,
            'longitude' => 107.619123,
            'accuracy' => 12,
            'is_within_radius' => false,
        ]);
        $checkinRes->assertStatus(200)->assertJson(['success' => true]);
        $this->assertStringContainsString('Dinas Luar (Tepat Waktu)', (string) $checkinRes->json('message'));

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

    public function test_approved_dinas_luar_checkin_after_late_cutoff_marks_terlambat_while_keeping_free_radius(): void
    {
        // Check-in melewati batas keterlambatan (08:00 WIB) -> tetap wajib tercatat 'terlambat'
        Carbon::setTestNow(Carbon::parse('2026-12-07 09:15:00'));

        $req = AttendanceRequest::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'type' => 'dinas_luar',
            'start_date' => '2026-12-07',
            'end_date' => '2026-12-07',
            'reason' => 'Kunjungan instalasi server klien',
            'destination_location' => 'Kantor Klien Bandung',
            'status' => 'pending',
        ]);

        app(AttendanceService::class)->processRequest($req, 'approve', 'Disetujui', $this->dudiUser);

        $checkinRes = $this->actingAs($this->studentUser)->postJson(route('student.checkin'), [
            'latitude' => -6.917464,
            'longitude' => 107.619123,
            'accuracy' => 12,
            'is_within_radius' => false,
        ]);
        $checkinRes->assertStatus(200)->assertJson(['success' => true]);
        $this->assertStringContainsString('Terlambat', (string) $checkinRes->json('message'));

        $attendance = Attendance::where('student_pkl_id', $this->spkl->id)->whereDate('date', '2026-12-07')->first();
        $this->assertNotNull($attendance);
        $this->assertSame('terlambat', $attendance->status);
        $this->assertSame('09:15:00', $attendance->checkin_time);
        $this->assertTrue((bool) $attendance->is_within_radius);
        $this->assertStringContainsString('Kunjungan instalasi server klien', (string) $attendance->checkout_notes);

        // Tiket presensi menampilkan status Terlambat sekaligus keterangan Bebas Radius (Tugas Luar)
        $ticket = $this->actingAs($this->studentUser)->get(route('student.attendance'));
        $ticket->assertStatus(200);
        $ticket->assertSee('Terlambat');
        $ticket->assertSee('Bebas Radius (Tugas Luar)');

        // Check-out di jam pulang tetap bebas radius meskipun pagi tadi tercatat terlambat
        Carbon::setTestNow(Carbon::parse('2026-12-07 17:00:00'));
        $checkoutRes = $this->actingAs($this->studentUser)->postJson(route('student.checkout'), [
            'latitude' => -6.917464,
            'longitude' => 107.619123,
            'accuracy' => 15,
            'is_within_radius' => false,
        ]);
        $checkoutRes->assertStatus(200)->assertJson(['success' => true]);

        $attendance->refresh();
        $this->assertSame('terlambat', $attendance->status);
        $this->assertNotNull($attendance->checkout_time);
        $this->assertTrue((bool) $attendance->is_checkout_within_radius);
    }

    public function test_approving_dinas_luar_retroactively_preserves_existing_late_status(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 08:45:00'));

        // Siswa sudah check-in terlambat di lokasi kantor terlebih dahulu
        $checkinRes = $this->actingAs($this->studentUser)->postJson(route('student.checkin'), [
            'latitude' => -6.200000,
            'longitude' => 106.816666,
            'accuracy' => 10,
            'is_within_radius' => true,
        ]);
        $checkinRes->assertStatus(200);

        // Pengajuan dinas luar baru disetujui mentor setelah siswa terlanjur check-in terlambat
        $req = AttendanceRequest::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'type' => 'dinas_luar',
            'start_date' => '2026-12-07',
            'end_date' => '2026-12-07',
            'reason' => 'Ditugaskan ke lokasi klien siang ini',
            'destination_location' => 'Kantor Klien',
            'status' => 'pending',
        ]);

        app(AttendanceService::class)->processRequest($req, 'approve', 'Disetujui', $this->dudiUser);

        $attendance = Attendance::where('student_pkl_id', $this->spkl->id)->whereDate('date', '2026-12-07')->first();
        $this->assertNotNull($attendance);
        $this->assertSame('terlambat', $attendance->status, 'Approval dinas luar retroaktif tidak boleh menghapus status terlambat.');
        $this->assertTrue((bool) $attendance->is_within_radius);
        $this->assertStringContainsString('Ditugaskan ke lokasi klien siang ini', (string) $attendance->checkout_notes);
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

    public function test_kajur_can_override_attendance_for_student_in_headed_major_and_not_other_majors(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 09:00:00'));

        // Assign teacherUser as Kajur of the student's major (TKJ)
        $major = $this->spkl->student->schoolClass->major;
        $major->update(['head_teacher_id' => $this->teacher->id]);

        // Create another teacher + student in a different major (RPL)
        $otherMajor = Major::create(['school_id' => $this->school->id, 'name' => 'RPL', 'code' => 'RPL']);
        $otherClass = SchoolClass::create(['school_id' => $this->school->id, 'major_id' => $otherMajor->id, 'name' => 'XII RPL 1', 'grade_level' => 'XII', 'academic_year' => '2026/2027']);
        $otherStudentUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Siswa Jurusan Lain',
            'email' => 'siswarpl@smkn2test.sch.id',
            'password' => bcrypt('password'),
            'role' => 'siswa',
            'is_active' => true,
        ]);
        $otherStudent = Student::create(['user_id' => $otherStudentUser->id, 'class_id' => $otherClass->id, 'nisn' => '1122334455', 'nis' => '11223']);
        $otherSpkl = StudentPkl::create([
            'school_id' => $this->school->id,
            'student_id' => $otherStudent->id,
            'company_id' => $this->company->id,
            'teacher_id' => $this->teacher->id,
            'pkl_period_id' => $this->spkl->pkl_period_id,
            'status' => 'active',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
        ]);

        // 1. Kajur attendance page renders override button & modal
        $page = $this->actingAs($this->teacherUser)->get(route('kajur.attendance'));
        $page->assertStatus(200);
        $page->assertSee('Override Presensi');
        $page->assertSee(route('kajur.attendance.override'), false);

        // 2. Kajur can override attendance for student in their headed major
        $res = $this->actingAs($this->teacherUser)->post(route('kajur.attendance.override'), [
            'student_pkl_id' => $this->spkl->id,
            'date' => '2026-12-07',
            'status' => 'hadir',
            'checkin_time' => '07:45',
            'reason' => 'HP siswa rusak saat di lokasi industri.',
        ]);
        $res->assertRedirect();

        $attendance = Attendance::where('student_pkl_id', $this->spkl->id)->whereDate('date', '2026-12-07')->first();
        $this->assertNotNull($attendance);
        $this->assertSame('hadir', $attendance->status);
        $this->assertSame('07:45:00', $attendance->checkin_time);
        $this->assertStringContainsString('[OVERRIDE KAJUR:', $attendance->checkout_notes);

        // 3. Kajur cannot override student outside headed major
        $forbidden = $this->actingAs($this->teacherUser)->post(route('kajur.attendance.override'), [
            'student_pkl_id' => $otherSpkl->id,
            'date' => '2026-12-07',
            'status' => 'hadir',
            'reason' => 'Mencoba akses jurusan lain.',
        ]);
        $forbidden->assertStatus(403);
    }

    public function test_student_can_submit_sakit_with_large_heic_or_compressed_attachment(): void
    {
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-12-07 09:00:00'));

        // 1. Large HEIC file (> 2MB, simulating iPhone camera photo)
        $heicBinary = "\x00\x00\x00\x18ftypheic\x00\x00\x00\x00heicmif1".str_repeat('A', 4096);
        $heicFile = UploadedFile::fake()->createWithContent('surat-dokter.heic', $heicBinary);

        $resHeic = $this->actingAs($this->studentUser)->post(route('student.request.store'), [
            'type' => 'sakit',
            'start_date' => '2026-12-07',
            'end_date' => '2026-12-07',
            'reason' => 'Demam tinggi dan sudah periksa ke puskesmas.',
            'attachment' => $heicFile,
        ]);
        $resHeic->assertRedirect();
        $resHeic->assertSessionHasNoErrors();

        $reqHeic = AttendanceRequest::where('student_pkl_id', $this->spkl->id)->latest('id')->first();
        $this->assertNotNull($reqHeic);
        $this->assertNotNull($reqHeic->attachment_path);

        // 2. Client-converted & compressed base64 attachment for izin on another date
        $tinyPng = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';
        $resCompressed = $this->actingAs($this->studentUser)->post(route('student.request.store'), [
            'type' => 'izin',
            'start_date' => '2026-12-08',
            'end_date' => '2026-12-08',
            'reason' => 'Mengurus perpanjangan KTP di kecamatan.',
            'compressed_attachment' => $tinyPng,
        ]);
        $resCompressed->assertRedirect();
        $resCompressed->assertSessionHasNoErrors();

        $reqCompressed = AttendanceRequest::where('student_pkl_id', $this->spkl->id)
            ->whereDate('start_date', '2026-12-08')
            ->first();
        $this->assertNotNull($reqCompressed);
        $this->assertNotNull($reqCompressed->attachment_path);
    }
}
