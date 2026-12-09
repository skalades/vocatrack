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
use App\Services\AdminAttendanceMonitoringService;
use App\Services\AttendanceService;
use App\Services\JournalService;
use App\Services\StudentDetailService;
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

    public function test_multiday_izin_skips_off_days_and_separates_future_schedule_without_false_radius_or_missing_checkout(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-10 10:00:00')); // Kamis (maks 2 hari ke depan = Sabtu 12 Des)

        // Pengajuan Izin 2 hari ke depan: Jumat 11 Des s.d. Sabtu 12 Des pada DU/DI 5 hari kerja
        $req = AttendanceRequest::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'type' => 'izin',
            'start_date' => '2026-12-11',
            'end_date' => '2026-12-12',
            'reason' => 'Mengurus administrasi kependudukan keluarga.',
            'status' => 'pending',
        ]);

        app(AttendanceService::class)->processRequest($req, 'approve', 'Disetujui', $this->teacherUser);

        $createdDates = Attendance::where('student_pkl_id', $this->spkl->id)
            ->orderBy('date')
            ->get()
            ->map(fn (Attendance $a) => Carbon::parse($a->date)->toDateString())
            ->all();

        // Sabtu (12 Des) tidak boleh ikut dibuatkan baris presensi pada perusahaan 5 hari kerja
        $this->assertSame(['2026-12-11'], $createdDates);

        $futureRow = Attendance::where('student_pkl_id', $this->spkl->id)->forDate('2026-12-11')->firstOrFail();
        $this->assertNull($futureRow->is_within_radius);
        $this->assertTrue($futureRow->isFutureScheduled());
        $this->assertFalse($futureRow->isMissingCheckout());

        $geoMeta = $futureRow->resolveGeofenceMeta($this->company);
        $this->assertSame('non_working', $geoMeta['state']);
        $this->assertFalse($geoMeta['show_list_badge']);

        $student = $this->spkl->student;
        $detailData = app(StudentDetailService::class)->buildDetailData($student);
        $this->assertSame(0, $detailData['attendanceStats']['present_total']);
        $this->assertSame(0, $detailData['attendanceStats']['missing_checkout']);
        $this->assertSame(1, $detailData['attendanceStats']['scheduled_future']);

        $page = $this->actingAs($this->teacherUser)->get(route('guru.students.show', $student));
        $page->assertOk();
        $page->assertSee('Jadwal Izin / Dinas Luar Mendatang (1 Hari)');

        $html = $page->getContent();
        $presensiStart = strpos($html, 'id="tab-panel-presensi"');
        $jurnalStart = strpos($html, 'id="tab-panel-jurnal"');
        $this->assertNotFalse($presensiStart);
        $this->assertNotFalse($jurnalStart);
        $presensiPanelHtml = substr($html, $presensiStart, $jurnalStart - $presensiStart);
        $this->assertStringNotContainsString('Belum Pulang', $presensiPanelHtml);
        $this->assertStringNotContainsString('Dalam Radius', $presensiPanelHtml);
    }

    public function test_dinas_luar_keeps_checkin_checkout_journal_and_alfa_obligations_then_reverts_to_default_radius_on_day_three(): void
    {
        // Hari ke-1: Rabu, 9 Des 2026 (pengajuan Dinas Luar 2 hari: 9 Des & 10 Des)
        Carbon::setTestNow(Carbon::parse('2026-12-09 07:30:00'));

        $reqRes = $this->actingAs($this->studentUser)->post(route('student.request.store'), [
            'type' => 'dinas_luar',
            'start_date' => '2026-12-09',
            'end_date' => '2026-12-10',
            'destination_location' => 'Cabang Garut Kota',
            'reason' => 'Liputan lapangan selama dua hari berturut-turut.',
        ]);
        $reqRes->assertRedirect()->assertSessionHasNoErrors();

        $req = AttendanceRequest::where('student_pkl_id', $this->spkl->id)->latest('id')->firstOrFail();
        app(AttendanceService::class)->processRequest($req, 'approve', 'Silakan bertugas', $this->dudiUser);

        // 1. Saat Dinas Luar disetujui, TIDAK boleh ada baris Attendance kosong sebelum siswa check-in
        $this->assertSame(0, Attendance::where('student_pkl_id', $this->spkl->id)->count());

        // 2. Sebelum check-in: siswa TIDAK bisa isi jurnal & di monitoring tetap berstatus Belum Absen Masuk (bukan exempt)
        $preJournalElig = app(JournalService::class)->evaluateStudentJournalEligibility($this->spkl, '2026-12-09');
        $this->assertFalse($preJournalElig['allowed']);

        $monitoringBefore = app(AdminAttendanceMonitoringService::class)->getDailyMonitoringData($this->school->id, ['date' => '2026-12-09']);
        $rowBefore = $monitoringBefore['rows']->getCollection()->firstWhere('spkl_id', $this->spkl->id);
        $this->assertNotNull($rowBefore);
        $this->assertFalse($rowBefore['is_exempt']);
        $this->assertTrue($rowBefore['missing_checkin']);
        $this->assertTrue($rowBefore['missing_journal']);

        // 3. Siswa melakukan Presensi Masuk dari lokasi luar kantor (Bebas Radius aktif)
        $checkinDay1 = $this->actingAs($this->studentUser)->postJson(route('student.checkin'), [
            'latitude' => -7.19111378,
            'longitude' => 107.88529882,
            'accuracy' => 12,
        ]);
        $checkinDay1->assertOk()->assertJson(['success' => true]);

        // Setelah check-in tetapi belum check-out & belum jurnal: tetap ditagih Belum Pulang & Belum Jurnal
        $monitoringMid = app(AdminAttendanceMonitoringService::class)->getDailyMonitoringData($this->school->id, ['date' => '2026-12-09']);
        $rowMid = $monitoringMid['rows']->getCollection()->firstWhere('spkl_id', $this->spkl->id);
        $this->assertFalse($rowMid['missing_checkin']);
        $this->assertTrue($rowMid['missing_checkout']);
        $this->assertTrue($rowMid['missing_journal']);

        $postCheckinJournalElig = app(JournalService::class)->evaluateStudentJournalEligibility($this->spkl, '2026-12-09');
        $this->assertTrue($postCheckinJournalElig['allowed']);

        // Siswa melakukan Presensi Pulang sore harinya (Bebas Radius aktif)
        Carbon::setTestNow(Carbon::parse('2026-12-09 17:00:00'));
        $checkoutDay1 = $this->actingAs($this->studentUser)->postJson(route('student.checkout'), [
            'latitude' => -7.19111378,
            'longitude' => 107.88529882,
            'accuracy' => 14,
        ]);
        $checkoutDay1->assertOk()->assertJson(['success' => true]);

        // 4. Hari ke-2 (Kamis, 10 Des 2026): masih masa Dinas Luar, namun siswa MANGKIR tidak presensi masuk seharian -> tetap kena ALFA
        Carbon::setTestNow(Carbon::parse('2026-12-10 18:00:00'));
        $this->artisan('vokatrack:evaluate-absence')->assertExitCode(0);

        $day2Att = Attendance::where('student_pkl_id', $this->spkl->id)->forDate('2026-12-10')->first();
        $this->assertNotNull($day2Att);
        $this->assertSame('alfa', $day2Att->status);

        // 5. Hari ke-3 (Jumat, 11 Des 2026): masa Dinas Luar 2 hari telah berakhir -> kembali ke setelan awal geofencing kantor DU/DI!
        Carbon::setTestNow(Carbon::parse('2026-12-11 07:30:00'));
        $checkinDay3Outside = $this->actingAs($this->studentUser)->postJson(route('student.checkin'), [
            'latitude' => -7.19111378,
            'longitude' => 107.88529882,
            'accuracy' => 12,
        ]);
        $checkinDay3Outside->assertStatus(422)->assertJsonValidationErrors(['reason']);
    }

    public function test_late_dinas_luar_checkin_far_from_office_preserves_dinas_luar_context_and_bebas_radius_label(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:17:00'));

        $this->company->update(['requires_industry_approval' => false]);

        $req = AttendanceRequest::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'type' => 'dinas_luar',
            'start_date' => '2026-12-09',
            'end_date' => '2026-12-09',
            'reason' => 'Dikarenakan adanya penyesuaian jadwal dengan pihak sekolah lain.',
            'destination_location' => 'Tarogong',
            'status' => 'pending',
        ]);

        app(AttendanceService::class)->processRequest($req, 'approve', 'Disetujui', $this->teacherUser);

        // Siswa check-in terlambat pukul 10:17 dari lokasi yang berjarak berkilo-kilometer dari kantor
        $checkinRes = $this->actingAs($this->studentUser)->postJson(route('student.checkin'), [
            'latitude' => -7.19111378,
            'longitude' => 107.88529882,
            'accuracy' => 15,
        ]);
        $checkinRes->assertOk()->assertJson(['success' => true]);

        $att = Attendance::where('student_pkl_id', $this->spkl->id)->forDate('2026-12-09')->firstOrFail();
        $this->assertSame('terlambat', $att->status);
        $this->assertTrue($att->hasFieldDutyContext());
        $this->assertSame('Dinas Luar', $att->resolveCompanionFieldDutyLabel());

        $geoMeta = $att->resolveGeofenceMeta($this->company);
        $this->assertSame('field_duty', $geoMeta['state']);
        $this->assertSame('Bebas Radius (Dinas Luar)', $geoMeta['label']);

        $student = $this->spkl->student;
        $payload = StudentDetailService::buildAttendanceModalPayload($att, $student);
        $this->assertSame('field_duty', $payload['geofenceState']);
        $this->assertSame('Bebas Radius (Dinas Luar)', $payload['geofenceLabel']);
        $this->assertSame('Dinas Luar', $payload['companionFieldDutyLabel']);

        $page = $this->actingAs($this->teacherUser)->get(route('guru.students.show', $student));
        $page->assertOk();
        $page->assertSee('Terlambat');
        $page->assertSee('Dinas Luar');
        $page->assertSee('Bebas Radius (Dinas Luar)');
    }

    public function test_student_request_enforces_max_two_days_ahead_max_two_days_dinas_luar_and_max_three_days_leave(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 09:00:00')); // Hari ini: 9 Des (batas 2 hari ke depan = 11 Des)

        // 1. Memilih tanggal lebih dari 2 hari ke depan (12 Des 2026) -> ditolak dengan peringatan (baik dinas_luar, izin, maupun sakit)
        foreach (['dinas_luar', 'izin', 'sakit'] as $type) {
            $resBeyondTwoDaysAhead = $this->actingAs($this->studentUser)->post(route('student.request.store'), [
                'type' => $type,
                'start_date' => '2026-12-12',
                'end_date' => '2026-12-12',
                'destination_location' => 'Cabang Garut',
                'reason' => 'Pengajuan melebihi batas dua hari ke depan.',
            ]);
            $resBeyondTwoDaysAhead->assertSessionHasErrors(['start_date']);
        }

        // 2. Dinas Luar 3 hari (9 Des s.d. 11 Des — masih <= 2 hari ke depan, tapi durasi 3 hari > maks 2 hari Dinas Luar) -> ditolak!
        $resDinasThreeDays = $this->actingAs($this->studentUser)->post(route('student.request.store'), [
            'type' => 'dinas_luar',
            'start_date' => '2026-12-09',
            'end_date' => '2026-12-11',
            'destination_location' => 'Cabang Garut',
            'reason' => 'Penugasan luar kantor melebihi dua hari.',
        ]);
        $resDinasThreeDays->assertSessionHasErrors(['end_date']);

        // 3. Sakit/Izin 4 hari (8 Des s.d. 11 Des — durasi 4 hari > maks 3 hari Izin/Sakit) -> ditolak!
        $resSakitFourDays = $this->actingAs($this->studentUser)->post(route('student.request.store'), [
            'type' => 'sakit',
            'start_date' => '2026-12-08',
            'end_date' => '2026-12-11',
            'reason' => 'Istirahat sakit selama empat hari berturut-turut.',
        ]);
        $resSakitFourDays->assertSessionHasErrors(['end_date']);

        // 4. Sakit 3 hari sampai H+2 (9 Des s.d. 11 Des) -> valid & diterima!
        $resSakitThreeDays = $this->actingAs($this->studentUser)->post(route('student.request.store'), [
            'type' => 'sakit',
            'start_date' => '2026-12-09',
            'end_date' => '2026-12-11',
            'reason' => 'Demam tinggi berdasarkan surat istirahat dokter.',
        ]);
        $resSakitThreeDays->assertRedirect()->assertSessionHasNoErrors();

        // 5. Melewati batas akhir periode PKL (2026-12-31) walaupun H+1 -> tetap ditolak
        Carbon::setTestNow(Carbon::parse('2026-12-31 09:00:00'));
        $resPastPeriod = $this->actingAs($this->studentUser)->post(route('student.request.store'), [
            'type' => 'dinas_luar',
            'start_date' => '2026-12-31',
            'end_date' => '2027-01-01',
            'destination_location' => 'Kantor Cabang',
            'reason' => 'Penugasan melewati tanggal berakhirnya PKL.',
        ]);
        $resPastPeriod->assertSessionHasErrors(['end_date']);
    }

    public function test_legacy_multiday_dinas_luar_resets_to_single_day_and_allows_student_to_reapply_tomorrow(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 11:45:00'));

        // Simulasikan data lama yang sudah terlanjur disetujui sebelum kebijakan baru (9 Des 2026 s.d. 9 Jan 2027)
        $legacyReq = AttendanceRequest::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'type' => 'dinas_luar',
            'start_date' => '2026-12-09',
            'end_date' => '2027-01-09',
            'destination_location' => 'Sekolah Mitra',
            'reason' => 'Dikarenakan adanya penyesuaian jadwal dengan pihak sekolah lain.',
            'status' => 'approved',
            'reviewer_id' => $this->teacherUser->id,
            'reviewer_role' => 'guru-pembimbing',
            'reviewed_at' => now()->subHours(3),
        ]);

        // Hari ini siswa sudah check-in aktual pukul 10:17 WIB
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'date' => '2026-12-09',
            'status' => 'terlambat',
            'checkin_time' => '10:17:00',
            'checkin_lat' => -7.19111378,
            'checkin_lng' => 107.88529882,
            'is_within_radius' => true,
            'checkout_notes' => 'Pengajuan disetujui Guru: Dikarenakan adanya penyesuaian jadwal dengan pihak sekolah lain.',
        ]);

        // Baris-baris masa depan kosong yang terlanjur dibuat oleh kode lama (10 Des s.d. 9 Jan 2027)
        $cursor = Carbon::parse('2026-12-10');
        $end = Carbon::parse('2027-01-09');
        while ($cursor->lte($end)) {
            Attendance::create([
                'school_id' => $this->school->id,
                'student_pkl_id' => $this->spkl->id,
                'date' => $cursor->toDateString(),
                'status' => 'dinas_luar',
                'is_within_radius' => true,
                'checkout_notes' => 'Pengajuan disetujui Guru: Dikarenakan adanya penyesuaian jadwal dengan pihak sekolah lain.',
            ]);
            $cursor->addDay();
        }

        $this->assertSame(32, Attendance::where('student_pkl_id', $this->spkl->id)->count());

        // 1. Jalankan command / logika migrasi reset Dinas Luar lama
        $this->artisan('vokatrack:reset-field-duty')->assertExitCode(0);

        $legacyReq->refresh();
        $this->assertSame('2026-12-09', $legacyReq->end_date->toDateString());

        // Seluruh 31 baris presensi masa depan kosong terhapus, sedangkan check-in hari ini (10:17) tetap utuh
        $this->assertSame(1, Attendance::where('student_pkl_id', $this->spkl->id)->count());
        $todayAtt = Attendance::where('student_pkl_id', $this->spkl->id)->forDate('2026-12-09')->first();
        $this->assertNotNull($todayAtt);
        $this->assertSame('10:17:00', $todayAtt->checkin_time);

        // 2. Esok harinya (Kamis, 10 Des 2026), siswa bebas mengajukan Dinas Luar baru tanpa terhalang overlap!
        Carbon::setTestNow(Carbon::parse('2026-12-10 07:00:00'));

        $reapplyRes = $this->actingAs($this->studentUser)->post(route('student.request.store'), [
            'type' => 'dinas_luar',
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-11',
            'destination_location' => 'Lokasi Tugas Baru',
            'reason' => 'Pengajuan dinas luar ulang di hari berikutnya.',
        ]);
        $reapplyRes->assertRedirect()->assertSessionHasNoErrors();

        $newReq = AttendanceRequest::where('student_pkl_id', $this->spkl->id)->latest('id')->firstOrFail();
        $this->assertSame('2026-12-11', $newReq->end_date->toDateString());

        // 3. Guru Pembimbing juga dapat memotong permohonan 2 hari tersebut menjadi 1 hari lewat tombol UI Profil Siswa 360
        $uiResetRes = $this->actingAs($this->teacherUser)->post(route('guru.requests.reset-single-day', $newReq));
        $uiResetRes->assertRedirect()->assertSessionHas('success');

        $newReq->refresh();
        $this->assertSame('2026-12-10', $newReq->end_date->toDateString());
    }
}
