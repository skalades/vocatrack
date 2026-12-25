<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\AttendanceEscalation;
use App\Models\AttendanceRequest;
use App\Models\Company;
use App\Models\Journal;
use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\Profile;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentFaceProfile;
use App\Models\StudentFaceSample;
use App\Models\StudentPkl;
use App\Models\Teacher;
use App\Models\User;
use App\Notifications\AttendanceEscalationNotification;
use App\Services\AdminAttendanceMonitoringService;
use App\Services\AttendanceService;
use App\Services\WhatsAppGatewayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminAttendanceMonitoringTest extends TestCase
{
    use RefreshDatabase;

    protected School $school;

    protected User $adminUser;

    protected User $teacherUser;

    protected Teacher $teacher;

    protected Major $majorRpl;

    protected Major $majorTkj;

    protected Company $companyA;

    protected Company $companyB;

    protected PklPeriod $period;

    protected StudentPkl $spklMissingAll;

    protected StudentPkl $spklMissingCheckout;

    protected StudentPkl $spklComplete;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::create([
            'npsn' => '20199955',
            'name' => 'SMK Negeri Monitoring',
            'address' => 'Jl. Monitoring No. 1',
            'phone' => '021-55556666',
            'email' => 'monitoring@test.sch.id',
            'is_active' => true,
        ]);

        $this->adminUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Admin Monitoring',
            'email' => 'admin@monitortest.sch.id',
            'password' => bcrypt('password'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);
        Profile::create(['user_id' => $this->adminUser->id, 'gender' => 'L']);

        $this->teacherUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Bu Pembimbing',
            'email' => 'guru@monitortest.sch.id',
            'wa_number' => '081234567890',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        Profile::create(['user_id' => $this->teacherUser->id, 'gender' => 'P', 'phone' => '081234567890']);
        $this->teacher = Teacher::create(['user_id' => $this->teacherUser->id, 'nip' => '19880101']);

        $this->majorRpl = Major::create([
            'school_id' => $this->school->id,
            'code' => 'RPL',
            'name' => 'Rekayasa Perangkat Lunak',
        ]);
        $this->majorTkj = Major::create([
            'school_id' => $this->school->id,
            'code' => 'TKJ',
            'name' => 'Teknik Komputer Jaringan',
        ]);

        $classRpl = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $this->majorRpl->id,
            'name' => 'XII RPL 1',
            'grade_level' => 'XII',
            'academic_year' => '2026/2027',
        ]);
        $classTkj = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $this->majorTkj->id,
            'name' => 'XII TKJ 1',
            'grade_level' => 'XII',
            'academic_year' => '2026/2027',
        ]);

        $this->companyA = Company::create([
            'school_id' => $this->school->id,
            'created_by_user_id' => $this->adminUser->id,
            'name' => 'PT Alpha Digital',
            'address' => 'Garut',
            'contact_person' => 'HRD Alpha',
            'phone' => '0811111111',
            'work_days' => '5_days',
            'is_pkl_started' => true,
        ]);
        $this->companyB = Company::create([
            'school_id' => $this->school->id,
            'created_by_user_id' => $this->adminUser->id,
            'name' => 'PT Beta Jaringan',
            'address' => 'Bandung',
            'contact_person' => 'HRD Beta',
            'phone' => '0822222222',
            'work_days' => '5_days',
            'is_pkl_started' => true,
        ]);

        $this->period = PklPeriod::create([
            'school_id' => $this->school->id,
            'name' => 'PKL 2026/2027',
            'start_date' => '2026-11-01',
            'end_date' => '2027-02-28',
            'is_active' => true,
        ]);

        $this->spklMissingAll = $this->makePlacement('Siswa Belum Masuk', '001', $classRpl, $this->companyA);
        $this->spklMissingCheckout = $this->makePlacement('Siswa Belum Pulang', '002', $classTkj, $this->companyB);
        $this->spklComplete = $this->makePlacement('Siswa Lengkap', '003', $classRpl, $this->companyA);

        // Kamis 2026-11-26 (hari kerja aktif)
        $targetDate = '2026-11-26';

        // Siswa 2: sudah masuk, belum pulang, belum jurnal
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spklMissingCheckout->id,
            'date' => $targetDate,
            'status' => 'hadir',
            'checkin_time' => '07:45:00',
            'checkout_time' => null,
        ]);

        // Siswa 3: sudah masuk, sudah pulang, sudah jurnal
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spklComplete->id,
            'date' => $targetDate,
            'status' => 'hadir',
            'checkin_time' => '07:30:00',
            'checkout_time' => '16:15:00',
        ]);
        Journal::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spklComplete->id,
            'date' => $targetDate,
            'activity_description' => 'Membuat API endpoint monitoring PKL.',
            'status' => 'submitted',
        ]);
    }

    protected function makePlacement(string $name, string $nisSuffix, SchoolClass $class, Company $company): StudentPkl
    {
        $user = User::create([
            'school_id' => $this->school->id,
            'name' => $name,
            'email' => "siswa{$nisSuffix}@monitortest.sch.id",
            'wa_number' => '081300000'.$nisSuffix,
            'password' => bcrypt('password'),
            'role' => 'siswa',
            'is_active' => true,
        ]);
        Profile::create(['user_id' => $user->id, 'gender' => 'L']);

        $student = Student::create([
            'user_id' => $user->id,
            'class_id' => $class->id,
            'nis' => '10'.$nisSuffix,
            'nisn' => '0099880'.$nisSuffix,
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

    public function test_admin_can_monitor_and_filter_by_major_company_and_compliance(): void
    {
        $this->actingAs($this->adminUser);
        $date = '2026-11-26';

        // Semua siswa di tanggal kerja aktif
        $resAll = $this->get(route('adminsekolah.attendance-monitoring', ['date' => $date]));
        $resAll->assertOk()
            ->assertSee('Siswa Belum Masuk')
            ->assertSee('Siswa Belum Pulang')
            ->assertSee('Siswa Lengkap')
            ->assertSee('Bu Pembimbing');

        // Filter Belum Absen Masuk
        $resCheckin = $this->get(route('adminsekolah.attendance-monitoring', ['date' => $date, 'compliance' => 'missing_checkin']));
        $resCheckin->assertOk()
            ->assertSee('Siswa Belum Masuk')
            ->assertDontSee('Siswa Belum Pulang')
            ->assertDontSee('Siswa Lengkap');

        // Filter Belum Absen Pulang
        $resCheckout = $this->get(route('adminsekolah.attendance-monitoring', ['date' => $date, 'compliance' => 'missing_checkout']));
        $resCheckout->assertOk()
            ->assertSee('Siswa Belum Pulang')
            ->assertDontSee('Siswa Belum Masuk')
            ->assertDontSee('Siswa Lengkap');

        // Filter Belum Isi Jurnal
        $resJournal = $this->get(route('adminsekolah.attendance-monitoring', ['date' => $date, 'compliance' => 'missing_journal']));
        $resJournal->assertOk()
            ->assertSee('Siswa Belum Masuk')
            ->assertSee('Siswa Belum Pulang')
            ->assertDontSee('Siswa Lengkap');

        // Filter Jurusan TKJ saja
        $resTkj = $this->get(route('adminsekolah.attendance-monitoring', ['date' => $date, 'major_id' => $this->majorTkj->id]));
        $resTkj->assertOk()
            ->assertSee('Siswa Belum Pulang')
            ->assertDontSee('Siswa Belum Masuk')
            ->assertDontSee('Siswa Lengkap');

        // Filter Perusahaan Alpha Digital saja
        $resCompA = $this->get(route('adminsekolah.attendance-monitoring', ['date' => $date, 'company_id' => $this->companyA->id]));
        $resCompA->assertOk()
            ->assertSee('Siswa Belum Masuk')
            ->assertSee('Siswa Lengkap')
            ->assertDontSee('Siswa Belum Pulang');
    }

    public function test_admin_can_escalate_to_teacher_with_in_app_and_whatsapp_log(): void
    {
        Notification::fake();
        WhatsAppGatewayService::fake();

        $this->actingAs($this->adminUser);

        $response = $this->post(route('adminsekolah.attendance-monitoring.escalate'), [
            'student_pkl_id' => $this->spklMissingAll->id,
            'date' => '2026-11-26',
            'missing_types' => ['checkin', 'journal'],
            'note' => 'Mohon hubungi siswa sebelum jam 12:00.',
        ]);

        $response->assertSessionHasNoErrors();

        $this->assertDatabaseHas('attendance_escalations', [
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spklMissingAll->id,
            'teacher_id' => $this->teacher->id,
            'sent_in_app' => 1,
            'sent_whatsapp' => 1,
        ]);

        Notification::assertSentTo($this->teacherUser, AttendanceEscalationNotification::class);

        $escalation = AttendanceEscalation::firstOrFail();
        $this->assertEquals(['checkin', 'journal'], $escalation->missing_types);

        WhatsAppGatewayService::resetFake();
    }

    public function test_admin_cannot_escalate_student_from_another_school(): void
    {
        $otherSchool = School::create([
            'npsn' => '20199999',
            'name' => 'SMK Sekolah Lain',
            'address' => 'Solo',
            'phone' => '0271-1111',
            'email' => 'lain@test.sch.id',
            'is_active' => true,
        ]);
        $otherAdmin = User::create([
            'school_id' => $otherSchool->id,
            'name' => 'Admin Lain',
            'email' => 'admin@lain.sch.id',
            'password' => bcrypt('password'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);

        $this->actingAs($otherAdmin);

        $response = $this->post(route('adminsekolah.attendance-monitoring.escalate'), [
            'student_pkl_id' => $this->spklMissingAll->id,
            'date' => '2026-11-26',
            'missing_types' => ['checkin'],
        ]);

        $response->assertSessionHasErrors('student_pkl_id');
        $this->assertDatabaseCount('attendance_escalations', 0);
    }

    public function test_admin_can_export_pdf_grouped_and_separated_by_major(): void
    {
        $this->actingAs($this->adminUser);
        $date = '2026-11-26';

        // 1. Pastikan route download PDF berjalan dan menghasilkan application/pdf
        $pdfResponse = $this->get(route('adminsekolah.attendance-monitoring.pdf', ['date' => $date]));
        $pdfResponse->assertOk();
        $this->assertEquals('application/pdf', $pdfResponse->headers->get('content-type'));
        $this->assertStringContainsString(
            'Laporan_Monitoring_Absensi_Jurnal_Per_Jurusan_2026-11-26.pdf',
            (string) $pdfResponse->headers->get('content-disposition')
        );

        // 2. Pastikan data service terkelompok & terpisah per jurusan (default needs_attention)
        $service = app(AdminAttendanceMonitoringService::class);
        $pdfData = $service->getDailyMonitoringPdfData($this->school->id, ['date' => $date]);

        $this->assertEquals('needs_attention', $pdfData['compliance']);
        $this->assertEquals(2, $pdfData['total_exported']);
        $this->assertCount(2, $pdfData['major_groups']);

        $rplGroup = $pdfData['major_groups']->firstWhere('major_id', $this->majorRpl->id);
        $tkjGroup = $pdfData['major_groups']->firstWhere('major_id', $this->majorTkj->id);

        $this->assertNotNull($rplGroup);
        $this->assertNotNull($tkjGroup);
        $this->assertCount(1, $rplGroup['rows']);
        $this->assertCount(1, $tkjGroup['rows']);

        $this->assertEquals('Siswa Belum Masuk', $rplGroup['rows'][0]['student_name']);
        $this->assertEquals('PT Alpha Digital', $rplGroup['rows'][0]['company_name']);
        $this->assertEquals('Bu Pembimbing', $rplGroup['rows'][0]['teacher_name']);
        $this->assertEquals('Belum Absen Masuk', $rplGroup['rows'][0]['checkin_status_label']);
        $this->assertEquals('Belum Isi Jurnal', $rplGroup['rows'][0]['journal_status_label']);

        $this->assertEquals('Siswa Belum Pulang', $tkjGroup['rows'][0]['student_name']);
        $this->assertEquals('PT Beta Jaringan', $tkjGroup['rows'][0]['company_name']);
        $this->assertEquals('Bu Pembimbing', $tkjGroup['rows'][0]['teacher_name']);

        // 3. Verifikasi isi view HTML PDF memisahkan per jurusan & menampilkan isi jurnal saat compliance=all
        $allPdfData = $service->getDailyMonitoringPdfData($this->school->id, [
            'date' => $date,
            'compliance' => 'all',
        ]);
        $html = view('reports.attendance_monitoring_pdf', [
            'school' => $this->school,
            'monitoring' => $allPdfData,
            'majorLabel' => 'Semua Jurusan (Dipisah Per Jurusan)',
            'companyLabel' => 'Semua Perusahaan (DU/DI)',
            'teacherLabel' => 'Semua Guru Pembimbing',
            'complianceLabel' => 'Semua Siswa Aktif',
            'searchQuery' => '',
            'logoPath' => null,
            'generatedAt' => now(),
            'generatedBy' => $this->adminUser->name,
        ])->render();

        $this->assertStringContainsString('JURUSAN: RPL — Rekayasa Perangkat Lunak', $html);
        $this->assertStringContainsString('JURUSAN: TKJ — Teknik Komputer Jaringan', $html);
        $this->assertStringContainsString('class="page-break"', $html);
        $this->assertStringContainsString('Membuat API endpoint monitoring PKL.', $html);
        $this->assertStringContainsString('PT Alpha Digital', $html);
        $this->assertStringContainsString('PT Beta Jaringan', $html);
        $this->assertStringContainsString('Bu Pembimbing', $html);

        // 4. Filter per jurusan tunggal pada route PDF
        $singleMajorResponse = $this->get(route('adminsekolah.attendance-monitoring.pdf', [
            'date' => $date,
            'major_id' => $this->majorTkj->id,
        ]));
        $singleMajorResponse->assertOk();
        $this->assertStringContainsString(
            'Laporan_Monitoring_Absensi_Jurnal_TKJ_2026-11-26.pdf',
            (string) $singleMajorResponse->headers->get('content-disposition')
        );
    }

    public function test_pdf_export_adapts_columns_and_summary_to_selected_compliance_scope(): void
    {
        $this->actingAs($this->adminUser);
        $date = '2026-11-26';
        $service = app(AdminAttendanceMonitoringService::class);

        // 1. Export Belum Absen Masuk -> hanya fokus absen masuk, tidak mencampur pulang & jurnal
        $checkinPdfRes = $this->get(route('adminsekolah.attendance-monitoring.pdf', [
            'date' => $date,
            'compliance' => 'missing_checkin',
        ]));
        $checkinPdfRes->assertOk();
        $this->assertStringContainsString(
            'Laporan_Belum_Absen_Masuk_Per_Jurusan_2026-11-26.pdf',
            (string) $checkinPdfRes->headers->get('content-disposition')
        );

        $checkinData = $service->getDailyMonitoringPdfData($this->school->id, [
            'date' => $date,
            'compliance' => 'missing_checkin',
        ]);
        $checkinHtml = view('reports.attendance_monitoring_pdf', [
            'school' => $this->school,
            'monitoring' => $checkinData,
            'majorLabel' => 'Semua Jurusan (Dipisah Per Jurusan)',
            'companyLabel' => 'Semua Perusahaan (DU/DI)',
            'teacherLabel' => 'Semua Guru Pembimbing',
            'complianceLabel' => 'Belum Absen Masuk',
            'searchQuery' => '',
            'logoPath' => null,
            'generatedAt' => now(),
            'generatedBy' => $this->adminUser->name,
        ])->render();

        $this->assertStringContainsString('Daftar Siswa Belum Absen Masuk PKL', $checkinHtml);
        $this->assertStringContainsString('Status Absen Masuk', $checkinHtml);
        $this->assertStringContainsString('Sudah Absen Masuk', $checkinHtml);
        $this->assertStringContainsString('Siswa Belum Masuk', $checkinHtml);
        $this->assertStringNotContainsString('Siswa Belum Pulang', $checkinHtml);
        $this->assertStringNotContainsString('Belum Absen Pulang', $checkinHtml);
        $this->assertStringNotContainsString('Menunggu Masuk', $checkinHtml);
        $this->assertStringNotContainsString('Belum Isi Jurnal', $checkinHtml);
        $this->assertStringNotContainsString('Jurnal Harian</th>', $checkinHtml);

        // 2. Export Belum Absen Pulang -> hanya fokus absen masuk & pulang, tanpa jurnal
        $checkoutData = $service->getDailyMonitoringPdfData($this->school->id, [
            'date' => $date,
            'compliance' => 'missing_checkout',
        ]);
        $checkoutHtml = view('reports.attendance_monitoring_pdf', [
            'school' => $this->school,
            'monitoring' => $checkoutData,
            'majorLabel' => 'Semua Jurusan (Dipisah Per Jurusan)',
            'companyLabel' => 'Semua Perusahaan (DU/DI)',
            'teacherLabel' => 'Semua Guru Pembimbing',
            'complianceLabel' => 'Belum Absen Pulang',
            'searchQuery' => '',
            'logoPath' => null,
            'generatedAt' => now(),
            'generatedBy' => $this->adminUser->name,
        ])->render();

        $this->assertStringContainsString('Daftar Siswa Belum Absen Pulang PKL', $checkoutHtml);
        $this->assertStringContainsString('Sudah Absen Pulang', $checkoutHtml);
        $this->assertStringContainsString('Siswa Belum Pulang', $checkoutHtml);
        $this->assertStringNotContainsString('Siswa Belum Masuk', $checkoutHtml);
        $this->assertStringNotContainsString('Belum Isi Jurnal', $checkoutHtml);
        $this->assertStringNotContainsString('Jurnal Harian</th>', $checkoutHtml);

        // 3. Export Belum Isi Jurnal -> hanya fokus jurnal harian, tanpa kolom absen masuk/pulang
        $journalData = $service->getDailyMonitoringPdfData($this->school->id, [
            'date' => $date,
            'compliance' => 'missing_journal',
        ]);
        $journalHtml = view('reports.attendance_monitoring_pdf', [
            'school' => $this->school,
            'monitoring' => $journalData,
            'majorLabel' => 'Semua Jurusan (Dipisah Per Jurusan)',
            'companyLabel' => 'Semua Perusahaan (DU/DI)',
            'teacherLabel' => 'Semua Guru Pembimbing',
            'complianceLabel' => 'Belum Isi Jurnal Harian',
            'searchQuery' => '',
            'logoPath' => null,
            'generatedAt' => now(),
            'generatedBy' => $this->adminUser->name,
        ])->render();

        $this->assertStringContainsString('Daftar Siswa Belum Isi Jurnal Harian PKL', $journalHtml);
        $this->assertStringContainsString('Status Jurnal Harian', $journalHtml);
        $this->assertStringContainsString('Sudah Isi Jurnal', $journalHtml);
        $this->assertStringNotContainsString('Belum Absen Masuk', $journalHtml);
        $this->assertStringNotContainsString('Belum Absen Pulang', $journalHtml);
        $this->assertStringNotContainsString('Absen Masuk</th>', $journalHtml);
        $this->assertStringNotContainsString('Absen Pulang</th>', $journalHtml);
    }

    public function test_admin_can_filter_and_export_attendances_overridden_by_kajur_or_teacher(): void
    {
        $date = '2026-11-26';

        // Buat user Kajur RPL
        $kajurUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Pak Kajur RPL',
            'email' => 'kajur@monitortest.sch.id',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        Profile::create(['user_id' => $kajurUser->id, 'gender' => 'L']);
        $kajurTeacher = Teacher::create(['user_id' => $kajurUser->id, 'nip' => '19800101']);
        $this->majorRpl->update(['head_teacher_id' => $kajurTeacher->id]);

        $attendanceService = app(AttendanceService::class);

        // 1. Kajur melakukan override presensi masuk untuk Siswa Belum Masuk (RPL)
        $attendanceService->overrideAttendanceByKajur($this->spklMissingAll, $kajurUser, [
            'date' => $date,
            'override_scope' => 'checkin',
            'status' => 'hadir',
            'checkin_time' => '07:50',
            'reason' => 'HP siswa tertinggal di rumah saat berangkat PKL.',
        ]);

        // 2. Guru pembimbing melakukan override absen pulang untuk Siswa Belum Pulang (TKJ)
        $attendanceService->overrideAttendanceByTeacher($this->spklMissingCheckout, $this->teacher, [
            'date' => $date,
            'override_scope' => 'checkout',
            'checkout_time' => '16:30',
            'reason' => 'Baterai HP siswa habis sebelum absen pulang.',
        ]);

        // 3. Siswa Lengkap diberi override massal Admin Sekolah -> TIDAK boleh masuk filter Override Kajur / Guru
        Attendance::where('student_pkl_id', $this->spklComplete->id)
            ->whereDate('date', $date)
            ->update([
                'checkin_overridden_at' => now(),
                'checkin_overridden_by' => $this->adminUser->id,
                'checkout_notes' => '[OVERRIDE ADMIN MASSAL - MASUK: Admin Monitoring] Gangguan jaringan sekolah',
            ]);

        $this->actingAs($this->adminUser);

        // Verifikasi halaman monitoring dengan tab compliance=overridden_staff
        $res = $this->get(route('adminsekolah.attendance-monitoring', [
            'date' => $date,
            'compliance' => 'overridden_staff',
        ]));

        $res->assertOk()
            ->assertSee('Override Kajur / Guru')
            ->assertSee('Siswa Belum Masuk')
            ->assertSee('Siswa Belum Pulang')
            ->assertSee('Pak Kajur RPL')
            ->assertSee('Bu Pembimbing')
            ->assertSee('Override Kajur')
            ->assertSee('Override Guru Pembimbing')
            ->assertDontSee('Siswa Lengkap');

        // Verifikasi data service & statistik overridden_staff = 2 (Kajur + Guru, mengecualikan Admin massal)
        $service = app(AdminAttendanceMonitoringService::class);
        $pdfData = $service->getDailyMonitoringPdfData($this->school->id, [
            'date' => $date,
            'compliance' => 'overridden_staff',
        ]);

        $this->assertEquals(2, $pdfData['stats']['overridden_staff']);
        $this->assertEquals(2, $pdfData['total_exported']);

        // Verifikasi download PDF & isi HTML khusus Override Kajur / Guru
        $pdfRes = $this->get(route('adminsekolah.attendance-monitoring.pdf', [
            'date' => $date,
            'compliance' => 'overridden_staff',
        ]));
        $pdfRes->assertOk();
        $this->assertStringContainsString(
            'Laporan_Override_Kajur_Guru_Per_Jurusan_2026-11-26.pdf',
            (string) $pdfRes->headers->get('content-disposition')
        );

        $overrideHtml = view('reports.attendance_monitoring_pdf', [
            'school' => $this->school,
            'monitoring' => $pdfData,
            'majorLabel' => 'Semua Jurusan (Dipisah Per Jurusan)',
            'companyLabel' => 'Semua Perusahaan (DU/DI)',
            'teacherLabel' => 'Semua Guru Pembimbing',
            'complianceLabel' => 'Override Kajur / Guru Pembimbing',
            'searchQuery' => '',
            'logoPath' => null,
            'generatedAt' => now(),
            'generatedBy' => $this->adminUser->name,
        ])->render();

        $this->assertStringContainsString('Daftar Presensi Di-Override Kajur / Guru Pembimbing', $overrideHtml);
        $this->assertStringContainsString('Detail Override (Kajur / Guru)', $overrideHtml);
        $this->assertStringContainsString('Pak Kajur RPL', $overrideHtml);
        $this->assertStringContainsString('Bu Pembimbing', $overrideHtml);
        $this->assertStringContainsString('HP siswa tertinggal di rumah', $overrideHtml);
        $this->assertStringContainsString('Baterai HP siswa habis', $overrideHtml);
        $this->assertStringNotContainsString('Siswa Lengkap', $overrideHtml);
    }

    public function test_sick_and_leave_requests_do_not_appear_in_missing_checkin_even_when_pending_or_after_stale_alfa(): void
    {
        $date = '2026-11-26';
        $classRpl = SchoolClass::where('major_id', $this->majorRpl->id)->firstOrFail();

        $spklPendingSick = $this->makePlacement('Siswa Sakit Pending', '004', $classRpl, $this->companyA);
        AttendanceRequest::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklPendingSick->id,
            'type' => 'sakit',
            'start_date' => $date,
            'end_date' => $date,
            'reason' => 'Demam tinggi dan istirahat di rumah.',
            'status' => 'pending',
        ]);

        $spklApprovedSickWithStaleAlfa = $this->makePlacement('Siswa Sakit Approved', '005', $classRpl, $this->companyA);
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklApprovedSickWithStaleAlfa->id,
            'date' => $date,
            'status' => 'alfa',
        ]);
        AttendanceRequest::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklApprovedSickWithStaleAlfa->id,
            'type' => 'sakit',
            'start_date' => $date,
            'end_date' => $date,
            'reason' => 'Surat keterangan dokter puskesmas.',
            'status' => 'approved',
            'reviewer_id' => $this->teacherUser->id,
            'reviewer_role' => 'guru-pembimbing',
            'reviewed_at' => now(),
        ]);

        $spklPendingFieldDuty = $this->makePlacement('Siswa Dinas Pending', '006', $classRpl, $this->companyA);
        AttendanceRequest::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklPendingFieldDuty->id,
            'type' => 'dinas_luar',
            'start_date' => $date,
            'end_date' => $date,
            'reason' => 'Instalasi jaringan di klien.',
            'status' => 'pending',
        ]);

        $this->actingAs($this->adminUser);

        // 1. Tab Belum Masuk (missing_checkin): siswa sakit (pending maupun approved) TIDAK boleh muncul,
        //    sedangkan siswa mangkir & dinas luar pending tetap muncul.
        $resMissing = $this->get(route('adminsekolah.attendance-monitoring', [
            'date' => $date,
            'compliance' => 'missing_checkin',
        ]));
        $resMissing->assertOk()
            ->assertSee('Siswa Belum Masuk')
            ->assertSee('Siswa Dinas Pending')
            ->assertDontSee('Siswa Sakit Pending')
            ->assertDontSee('Siswa Sakit Approved');

        // 2. Tab Menunggu ACC (pending_leave): hanya menampilkan pengajuan sakit/izin yang masih pending.
        $resPendingLeave = $this->get(route('adminsekolah.attendance-monitoring', [
            'date' => $date,
            'compliance' => 'pending_leave',
        ]));
        $resPendingLeave->assertOk()
            ->assertSee('Siswa Sakit Pending')
            ->assertSee('Sakit (Menunggu ACC Guru)')
            ->assertDontSee('Siswa Sakit Approved')
            ->assertDontSee('Siswa Belum Masuk')
            ->assertDontSee('Siswa Dinas Pending');

        // 3. Tab Izin / Sakit / Libur (exempt): memuat baik sakit pending maupun sakit approved.
        $resExempt = $this->get(route('adminsekolah.attendance-monitoring', [
            'date' => $date,
            'compliance' => 'exempt',
        ]));
        $resExempt->assertOk()
            ->assertSee('Siswa Sakit Pending')
            ->assertSee('Siswa Sakit Approved')
            ->assertDontSee('Siswa Belum Masuk');

        // 4. Pastikan angka statistik konsisten (total = expected + exempt).
        $service = app(AdminAttendanceMonitoringService::class);
        $data = $service->getDailyMonitoringData($this->school->id, ['date' => $date]);
        $this->assertEquals(1, $data['stats']['pending_leave']);
        $this->assertEquals(2, $data['stats']['exempt']);
        $this->assertEquals(2, $data['stats']['missing_checkin']);
        $this->assertEquals($data['stats']['total'], $data['stats']['expected'] + $data['stats']['exempt']);
    }

    public function test_admin_can_delete_attendance_with_photo_face_sample_quota_and_audit_cleanup(): void
    {
        Storage::fake('local');

        $date = '2026-11-27';
        $checkinPath = "schools/{$this->school->id}/attendances/2026/checkin_del.jpg";
        $checkoutPath = "schools/{$this->school->id}/attendances/2026/checkout_del.jpg";
        $checkinBytes = str_repeat('A', 2048);
        $checkoutBytes = str_repeat('B', 1024);

        Storage::disk('local')->put($checkinPath, $checkinBytes);
        Storage::disk('local')->put($checkoutPath, $checkoutBytes);

        $this->school->update(['storage_used_bytes' => 5000]);

        $attendance = Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spklComplete->id,
            'date' => $date,
            'status' => 'hadir',
            'checkin_time' => '07:20:00',
            'checkin_photo_path' => $checkinPath,
            'checkout_time' => '16:10:00',
            'checkout_photo_path' => $checkoutPath,
            'is_within_radius' => true,
        ]);

        $journal = Journal::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spklComplete->id,
            'date' => $date,
            'activity_description' => 'Membuat dokumentasi sistem hari ini.',
            'status' => 'submitted',
        ]);

        $embedding = array_fill(0, 8, 0.353553);
        $sample = StudentFaceSample::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spklComplete->id,
            'attendance_id' => $attendance->id,
            'photo_source' => StudentFaceSample::SOURCE_CHECKIN,
            'photo_path' => $checkinPath,
            'captured_date' => $date,
            'embedding' => $embedding,
            'face_count' => 1,
            'quality_score' => 90.0,
            'is_included' => true,
            'is_anchor' => true,
        ]);

        StudentFaceProfile::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spklComplete->id,
            'status' => StudentFaceProfile::STATUS_READY,
            'centroid_embedding' => $embedding,
            'anchor_sample_id' => $sample->id,
            'samples_count' => 1,
            'outliers_count' => 0,
            'consistency_score' => 100.0,
            'last_calibrated_at' => now(),
        ]);

        // Pastikan tombol & modal hapus muncul di halaman Monitoring Absensi dan Detail Siswa Admin Sekolah
        $this->actingAs($this->adminUser)
            ->get(route('adminsekolah.attendance-monitoring', ['date' => $date, 'compliance' => 'all']))
            ->assertOk()
            ->assertSee('modal-delete-attendance')
            ->assertSee(trim((string) json_encode(route('adminsekolah.attendance-monitoring.destroy', $attendance)), '"'), false);

        $this->actingAs($this->adminUser)
            ->get(route('adminsekolah.students.show', $this->spklComplete->student))
            ->assertOk()
            ->assertSee('modal-delete-attendance')
            ->assertSee('Hapus Presensi');

        // Eksekusi penghapusan oleh Admin Sekolah
        $response = $this->actingAs($this->adminUser)->delete(
            route('adminsekolah.attendance-monitoring.destroy', $attendance),
            ['reason' => 'Foto buram, siswa diminta presensi ulang']
        );

        $response->assertRedirect();
        $response->assertSessionHas('success');

        // 1. Presensi terhapus, jurnal tetap aman
        $this->assertDatabaseMissing('attendances', ['id' => $attendance->id]);
        $this->assertDatabaseHas('journals', ['id' => $journal->id]);

        // 2. Foto privat terhapus & kuota penyimpanan berkurang sesuai ukuran berkas
        Storage::disk('local')->assertMissing($checkinPath);
        Storage::disk('local')->assertMissing($checkoutPath);
        $this->assertSame(5000 - 3072, (int) $this->school->fresh()->storage_used_bytes);

        // 3. Sampel wajah terkait dihapus & profil wajah direkalkulasi ulang
        $this->assertDatabaseMissing('student_face_samples', ['id' => $sample->id]);
        $profile = StudentFaceProfile::withoutGlobalScopes()
            ->where('student_pkl_id', $this->spklComplete->id)
            ->first();
        $this->assertNotNull($profile);
        $this->assertNull($profile->anchor_sample_id);
        $this->assertSame(0, (int) $profile->samples_count);

        // 4. Audit Log tercatat dengan alasan penghapusan
        $log = ActivityLog::where('school_id', $this->school->id)
            ->where('action', 'delete')
            ->where('module', 'attendance')
            ->latest('id')
            ->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('Foto buram, siswa diminta presensi ulang', $log->description);
        $this->assertSame($attendance->id, $log->payload_before['id'] ?? null);
    }

    public function test_non_admin_and_cross_tenant_admin_cannot_delete_attendance(): void
    {
        $attendance = Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spklComplete->id,
            'date' => '2026-11-28',
            'status' => 'hadir',
            'checkin_time' => '07:15:00',
            'is_within_radius' => true,
        ]);

        // 1. Guru Pembimbing tidak berwenang menghapus presensi (403) & tidak melihat modal hapus di detail siswa
        $this->actingAs($this->teacherUser)
            ->delete(route('adminsekolah.attendance-monitoring.destroy', $attendance))
            ->assertForbidden();

        $this->actingAs($this->teacherUser)
            ->get(route('guru.students.show', $this->spklComplete->student))
            ->assertOk()
            ->assertDontSee('id="modal-delete-attendance"', false);

        // 2. Siswa tidak berwenang menghapus presensi sendiri (403)
        $studentUser = $this->spklComplete->student->user;
        $this->actingAs($studentUser)
            ->delete(route('adminsekolah.attendance-monitoring.destroy', $attendance))
            ->assertForbidden();

        // 3. Admin Sekolah dari tenant lain ditolak (404) & presensi tetap utuh
        $otherSchool = School::create([
            'npsn' => '20199977',
            'name' => 'SMK Lain Tenant',
            'address' => 'Jl. Lain No. 9',
            'phone' => '021-77778888',
            'email' => 'lain@test.sch.id',
            'is_active' => true,
        ]);
        $otherAdmin = User::create([
            'school_id' => $otherSchool->id,
            'name' => 'Admin Sekolah Lain',
            'email' => 'admin.lain@test.sch.id',
            'password' => bcrypt('password'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);

        $this->actingAs($otherAdmin)
            ->delete(route('adminsekolah.attendance-monitoring.destroy', $attendance))
            ->assertNotFound();

        $this->assertDatabaseHas('attendances', ['id' => $attendance->id]);
    }

    public function test_monitoring_defaults_to_latest_time_sort_and_supports_sort_options(): void
    {
        $date = '2026-12-09';
        $classRpl = SchoolClass::where('major_id', $this->majorRpl->id)->firstOrFail();

        // Buat 3 siswa tambahan di tanggal 2026-12-09 dengan variasi jam masuk & pulang
        $spklAgni = $this->makePlacement('Agni Pagi', '101', $classRpl, $this->companyA);
        $spklAriza = $this->makePlacement('Ariza Sore', '102', $classRpl, $this->companyA);
        $spklDhafin = $this->makePlacement('Dhafin Sore', '103', $classRpl, $this->companyA);
        $spklShiftSiang = $this->makePlacement('Zaki Shift Siang', '104', $classRpl, $this->companyA);

        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklAgni->id,
            'date' => $date,
            'status' => 'hadir',
            'checkin_time' => '06:56:00',
            'checkout_time' => '11:33:00',
        ]);
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklAriza->id,
            'date' => $date,
            'status' => 'hadir',
            'checkin_time' => '08:06:00',
            'checkout_time' => '15:08:00',
        ]);
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklDhafin->id,
            'date' => $date,
            'status' => 'hadir',
            'checkin_time' => '08:07:00',
            'checkout_time' => '15:05:00',
        ]);
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklShiftSiang->id,
            'date' => $date,
            'status' => 'hadir',
            'checkin_time' => '14:30:00',
            'checkout_time' => null,
        ]);

        foreach ([$spklAgni, $spklAriza, $spklDhafin] as $spkl) {
            Journal::create([
                'school_id' => $this->school->id,
                'student_pkl_id' => $spkl->id,
                'date' => $date,
                'activity_description' => 'Aktivitas PKL harian.',
                'status' => 'submitted',
            ]);
        }

        $service = app(AdminAttendanceMonitoringService::class);

        // 1. Default (latest_time): Ariza (15:08) -> Dhafin (15:05) -> Zaki (14:30) -> Agni (11:33) -> sisanya belum absen di bawah
        $defaultData = $service->getDailyMonitoringData($this->school->id, ['date' => $date], 50);
        $this->assertSame(AdminAttendanceMonitoringService::SORT_LATEST_TIME, $defaultData['sort']);
        $defaultNames = $defaultData['rows']->getCollection()->pluck('student_name')->all();
        $this->assertSame(
            ['Ariza Sore', 'Dhafin Sore', 'Zaki Shift Siang', 'Agni Pagi'],
            array_slice($defaultNames, 0, 4)
        );

        // 2. Sort checkin_desc: Zaki (14:30) -> Dhafin (08:07) -> Ariza (08:06) -> Agni (06:56)
        $checkinData = $service->getDailyMonitoringData($this->school->id, [
            'date' => $date,
            'sort' => AdminAttendanceMonitoringService::SORT_CHECKIN_DESC,
        ], 50);
        $checkinNames = $checkinData['rows']->getCollection()->pluck('student_name')->all();
        $this->assertSame(
            ['Zaki Shift Siang', 'Dhafin Sore', 'Ariza Sore', 'Agni Pagi'],
            array_slice($checkinNames, 0, 4)
        );

        // 3. Sort checkout_desc: Ariza (15:08) -> Dhafin (15:05) -> Agni (11:33) -> Zaki (belum pulang, checkin 14:30)
        $checkoutData = $service->getDailyMonitoringData($this->school->id, [
            'date' => $date,
            'sort' => AdminAttendanceMonitoringService::SORT_CHECKOUT_DESC,
        ], 50);
        $checkoutNames = $checkoutData['rows']->getCollection()->pluck('student_name')->all();
        $this->assertSame(
            ['Ariza Sore', 'Dhafin Sore', 'Agni Pagi', 'Zaki Shift Siang'],
            array_slice($checkoutNames, 0, 4)
        );

        // 4. Sort attention: siswa belum absen masuk di atas, lalu Zaki (belum pulang & belum jurnal), lalu lengkap terbaru
        $attentionData = $service->getDailyMonitoringData($this->school->id, [
            'date' => $date,
            'sort' => AdminAttendanceMonitoringService::SORT_ATTENTION,
        ], 50);
        $attentionNames = $attentionData['rows']->getCollection()->pluck('student_name')->all();
        $this->assertSame(
            ['Zaki Shift Siang', 'Ariza Sore', 'Dhafin Sore', 'Agni Pagi'],
            array_slice($attentionNames, -4)
        );

        // 5. Sort name_asc: abjad A-Z
        $nameData = $service->getDailyMonitoringData($this->school->id, [
            'date' => $date,
            'compliance' => 'complete',
            'sort' => AdminAttendanceMonitoringService::SORT_NAME_ASC,
        ], 50);
        $this->assertSame(
            ['Agni Pagi', 'Ariza Sore', 'Dhafin Sore'],
            $nameData['rows']->getCollection()->pluck('student_name')->all()
        );

        // 6. Halaman web merender urutan default Jam Terbaru & dropdown pilihan pengurutan
        $this->actingAs($this->adminUser)
            ->get(route('adminsekolah.attendance-monitoring', ['date' => $date, 'compliance' => 'complete']))
            ->assertOk()
            ->assertSee('Jam Terbaru')
            ->assertSeeInOrder(['Ariza Sore', 'Dhafin Sore', 'Agni Pagi']);
    }

    public function test_pending_shift_compliance_filter_returns_only_pending_shift_verification_rows(): void
    {
        $date = '2026-12-09';
        $classRpl = SchoolClass::where('school_id', $this->school->id)->first();
        $spklPendingShift = $this->makePlacement('Siswa Shift Pending', '901', $classRpl, $this->companyA);

        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklPendingShift->id,
            'date' => $date,
            'status' => 'hadir',
            'checkin_time' => '08:05:00',
            'is_flexible_shift' => true,
            'shift_verification_status' => Attendance::SHIFT_VERIFICATION_PENDING,
        ]);

        $res = $this->actingAs($this->adminUser)
            ->get(route('adminsekolah.attendance-monitoring', [
                'date' => $date,
                'compliance' => 'pending_shift',
            ]));

        $res->assertOk();
        $res->assertSee('Verifikasi Shift');
        $res->assertSee('Siswa Shift Pending');
        $res->assertDontSee('Siswa Lengkap');
        $res->assertDontSee('Siswa Belum Masuk');
    }

    public function test_bulk_verify_shift_verifies_selected_pending_shifts_and_skips_ineligible(): void
    {
        $date = '2026-12-09';
        $classRpl = SchoolClass::where('school_id', $this->school->id)->first();
        $spklA = $this->makePlacement('Shift A', '911', $classRpl, $this->companyA);
        $spklB = $this->makePlacement('Shift B', '912', $classRpl, $this->companyA);

        $attA = Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklA->id,
            'date' => $date,
            'status' => 'hadir',
            'checkin_time' => '09:45:00',
            'is_flexible_shift' => true,
            'shift_name' => 'Shift Siang',
            'shift_verification_status' => Attendance::SHIFT_VERIFICATION_PENDING,
        ]);

        $attB = Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklB->id,
            'date' => $date,
            'status' => 'terlambat',
            'checkin_time' => '12:41:00',
            'is_flexible_shift' => true,
            'shift_name' => 'Shift Siang',
            'shift_verification_status' => Attendance::SHIFT_VERIFICATION_PENDING,
        ]);

        // spklMissingAll tidak punya presensi pada tanggal ini -> dilewati
        $res = $this->actingAs($this->adminUser)
            ->post(route('adminsekolah.attendance-monitoring.bulk-action'), [
                'action' => 'verify_shift',
                'date' => $date,
                'spkl_ids' => [$spklA->id, $spklB->id, $this->spklMissingAll->id],
                'notes' => 'ACC massal jadwal Ramayana',
            ]);

        $res->assertRedirect();
        $res->assertSessionHas('success');

        $attA->refresh();
        $attB->refresh();
        $this->assertSame(Attendance::SHIFT_VERIFICATION_VERIFIED, $attA->shift_verification_status);
        $this->assertSame(Attendance::SHIFT_VERIFICATION_VERIFIED, $attB->shift_verification_status);
        $this->assertSame('ACC massal jadwal Ramayana', $attA->shift_verification_notes);
        $this->assertSame($this->adminUser->id, $attA->shift_verified_by);
    }

    public function test_bulk_escalate_sends_notifications_only_for_rows_needing_attention(): void
    {
        Notification::fake();
        $date = '2026-11-26';

        $res = $this->actingAs($this->adminUser)
            ->post(route('adminsekolah.attendance-monitoring.bulk-action'), [
                'action' => 'escalate',
                'date' => $date,
                'spkl_ids' => [
                    $this->spklMissingAll->id,
                    $this->spklMissingCheckout->id,
                    $this->spklComplete->id,
                ],
                'notes' => 'Mohon segera ditindaklanjuti',
            ]);

        $res->assertRedirect();
        $res->assertSessionHas('success');

        $this->assertSame(
            2,
            AttendanceEscalation::where('school_id', $this->school->id)
                ->whereDate('date', $date)
                ->count()
        );
        Notification::assertSentTimes(AttendanceEscalationNotification::class, 2);
    }

    public function test_bulk_delete_removes_selected_attendances(): void
    {
        $date = '2026-11-26';
        $att1 = Attendance::where('student_pkl_id', $this->spklMissingCheckout->id)->whereDate('date', $date)->firstOrFail();
        $att2 = Attendance::where('student_pkl_id', $this->spklComplete->id)->whereDate('date', $date)->firstOrFail();

        $res = $this->actingAs($this->adminUser)
            ->post(route('adminsekolah.attendance-monitoring.bulk-action'), [
                'action' => 'delete',
                'date' => $date,
                'spkl_ids' => [$this->spklMissingCheckout->id, $this->spklComplete->id, $this->spklMissingAll->id],
                'notes' => 'Pembersihan data uji',
            ]);

        $res->assertRedirect();
        $res->assertSessionHas('success');

        $this->assertDatabaseMissing('attendances', ['id' => $att1->id]);
        $this->assertDatabaseMissing('attendances', ['id' => $att2->id]);
    }
}
