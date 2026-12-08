<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\AttendanceMassOverride;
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
use App\Models\Teacher;
use App\Models\User;
use App\Services\AdminAttendanceMonitoringService;
use App\Services\AttendanceService;
use App\Services\JournalService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminMassAttendanceOverrideTest extends TestCase
{
    use RefreshDatabase;

    protected School $school;

    protected User $adminUser;

    protected User $teacherUser;

    protected Teacher $teacher;

    protected Major $majorRpl;

    protected Major $majorTkj;

    protected SchoolClass $classRpl;

    protected SchoolClass $classTkj;

    protected Company $companyRegular;

    protected Company $companyShift;

    protected PklPeriod $period;

    protected function setUp(): void
    {
        parent::setUp();

        // Kunci tanggal uji di Jumat 2026-12-04 agar target tanggal '2026-12-03' (Kamis, ganjil) selalu <= today
        Carbon::setTestNow(Carbon::parse('2026-12-04 15:00:00'));

        $this->school = School::create([
            'npsn' => '20188811',
            'name' => 'SMK Negeri Override',
            'address' => 'Jl. Darurat No. 1',
            'phone' => '021-88889999',
            'email' => 'override@test.sch.id',
            'is_active' => true,
        ]);

        $this->adminUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Admin Sekolah Utama',
            'email' => 'admin@overridetest.sch.id',
            'password' => bcrypt('password'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);
        Profile::create(['user_id' => $this->adminUser->id, 'gender' => 'L']);

        $this->teacherUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Guru Pembimbing',
            'email' => 'guru@overridetest.sch.id',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        Profile::create(['user_id' => $this->teacherUser->id, 'gender' => 'P']);
        $this->teacher = Teacher::create(['user_id' => $this->teacherUser->id, 'nip' => '19890101']);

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

        $this->classRpl = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $this->majorRpl->id,
            'name' => 'XII RPL 1',
            'grade_level' => 'XII',
            'academic_year' => '2026/2027',
        ]);
        $this->classTkj = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $this->majorTkj->id,
            'name' => 'XII TKJ 1',
            'grade_level' => 'XII',
            'academic_year' => '2026/2027',
        ]);

        $this->companyRegular = Company::create([
            'school_id' => $this->school->id,
            'created_by_user_id' => $this->adminUser->id,
            'name' => 'PT Reguler Jaya',
            'address' => 'Bandung',
            'contact_person' => 'HRD Reguler',
            'phone' => '0811111111',
            'work_days' => '5_days',
            'is_pkl_started' => true,
        ]);

        $this->companyShift = Company::create([
            'school_id' => $this->school->id,
            'created_by_user_id' => $this->adminUser->id,
            'name' => 'PT Shift Bergilir',
            'address' => 'Jakarta',
            'contact_person' => 'HRD Shift',
            'phone' => '0822222222',
            'work_days' => '7_days',
            'is_pkl_started' => true,
        ]);

        $this->period = PklPeriod::create([
            'school_id' => $this->school->id,
            'name' => 'PKL 2026/2027',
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

    protected function makePlacement(string $name, string $nis, SchoolClass $class, Company $company): StudentPkl
    {
        $user = User::create([
            'school_id' => $this->school->id,
            'name' => $name,
            'email' => 'siswa_'.$nis.'@overridetest.sch.id',
            'password' => bcrypt('password'),
            'role' => 'siswa',
            'is_active' => true,
        ]);
        Profile::create(['user_id' => $user->id, 'gender' => 'L']);

        $student = Student::create([
            'user_id' => $user->id,
            'school_id' => $this->school->id,
            'class_id' => $class->id,
            'nis' => $nis,
            'nisn' => '9900'.$nis,
        ]);

        return StudentPkl::create([
            'school_id' => $this->school->id,
            'student_id' => $student->id,
            'company_id' => $company->id,
            'teacher_id' => $this->teacher->id,
            'pkl_period_id' => $this->period->id,
            'start_date' => '2026-11-01',
            'end_date' => '2027-02-28',
            'status' => 'active',
        ]);
    }

    public function test_only_admin_sekolah_can_access_mass_override_endpoints(): void
    {
        $spkl = $this->makePlacement('Siswa A', '101', $this->classRpl, $this->companyRegular);
        $studentUser = $spkl->student->user;

        // Guru pembimbing ditolak
        $this->actingAs($this->teacherUser)
            ->getJson(route('adminsekolah.attendance-monitoring.mass-override.preview', [
                'date' => '2026-12-03',
                'scope' => 'checkin',
            ]))
            ->assertStatus(403);

        $this->actingAs($this->teacherUser)
            ->post(route('adminsekolah.attendance-monitoring.mass-override.store'), [
                'date' => '2026-12-03',
                'scope' => 'checkin',
                'reason' => 'Gangguan server sekolah',
                'confirm_mass_override' => '1',
            ])
            ->assertStatus(403);

        // Siswa ditolak
        $this->actingAs($studentUser)
            ->post(route('adminsekolah.attendance-monitoring.mass-override.store'), [
                'date' => '2026-12-03',
                'scope' => 'checkin',
                'reason' => 'Gangguan server sekolah',
                'confirm_mass_override' => '1',
            ])
            ->assertStatus(403);

        // Admin sekolah diizinkan melihat tombol di halaman monitoring
        $this->actingAs($this->adminUser)
            ->get(route('adminsekolah.attendance-monitoring', ['date' => '2026-12-03']))
            ->assertOk()
            ->assertSee('Override Massal');
    }

    public function test_mass_override_checkin_respects_work_schedule_shifts_holidays_and_leaves_while_keeping_journal_required(): void
    {
        // Kamis 2026-12-03 (tanggal GANJIL = 3)
        $targetDate = '2026-12-03';

        $shiftGanjil = CompanyWorkGroup::create([
            'school_id' => $this->school->id,
            'company_id' => $this->companyShift->id,
            'name' => 'Shift Ganjil Siang',
            'schedule_type' => 'odd_dates',
            'override_hours' => true,
            'custom_work_hours' => [
                'checkin_start' => '13:00',
                'checkin_late' => '14:00',
                'checkin_alfa' => '15:00',
                'checkout_start' => '21:00',
            ],
            'is_active' => true,
        ]);

        $shiftGenap = CompanyWorkGroup::create([
            'school_id' => $this->school->id,
            'company_id' => $this->companyShift->id,
            'name' => 'Shift Genap',
            'schedule_type' => 'even_dates',
            'is_active' => true,
        ]);

        // 1. Siswa reguler belum absen -> HARUS di-override
        $spklWorkingRegular = $this->makePlacement('Siswa Kerja Reguler', '201', $this->classRpl, $this->companyRegular);

        // 2. Siswa shift ganjil (kerja pada tgl 3) belum absen -> HARUS di-override dengan jam 13:00:00
        $spklShiftWork = $this->makePlacement('Siswa Shift Ganjil', '202', $this->classRpl, $this->companyShift);
        StudentWorkGroupAssignment::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklShiftWork->id,
            'work_group_id' => $shiftGanjil->id,
            'start_date' => '2026-11-01',
        ]);

        // 3. Siswa shift genap (OFF pada tgl 3) -> HARUS DILEWATI
        $spklShiftOff = $this->makePlacement('Siswa Shift Off', '203', $this->classRpl, $this->companyShift);
        StudentWorkGroupAssignment::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklShiftOff->id,
            'work_group_id' => $shiftGenap->id,
            'start_date' => '2026-11-01',
        ]);

        // 4. Siswa dengan override libur individu -> HARUS DILEWATI
        $spklOverrideOff = $this->makePlacement('Siswa Override Libur', '204', $this->classRpl, $this->companyRegular);
        CompanyScheduleOverride::create([
            'school_id' => $this->school->id,
            'company_id' => $this->companyRegular->id,
            'student_pkl_id' => $spklOverrideOff->id,
            'override_date' => $targetDate,
            'override_type' => 'holiday',
            'reason' => 'Libur pengganti',
            'created_by_user_id' => $this->adminUser->id,
        ]);

        // 5. Siswa izin disetujui -> HARUS DILEWATI
        $spklLeave = $this->makePlacement('Siswa Izin', '205', $this->classRpl, $this->companyRegular);
        AttendanceRequest::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklLeave->id,
            'type' => 'izin',
            'start_date' => $targetDate,
            'end_date' => $targetDate,
            'reason' => 'Keperluan keluarga',
            'status' => 'approved',
        ]);

        // 6. Siswa sudah absen masuk normal -> HARUS DILEWATI (tidak ditimpa)
        $spklAlreadyIn = $this->makePlacement('Siswa Sudah Masuk', '206', $this->classRpl, $this->companyRegular);
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklAlreadyIn->id,
            'date' => $targetDate,
            'status' => 'hadir',
            'checkin_time' => '07:12:00',
            'checkin_photo_path' => 'private/selfie-asli.jpg',
        ]);

        // 7. Siswa yang sempat kena alfa -> HARUS dipulihkan jadi hadir
        $spklAlfa = $this->makePlacement('Siswa Alfa Gangguan', '207', $this->classRpl, $this->companyRegular);
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklAlfa->id,
            'date' => $targetDate,
            'status' => 'alfa',
        ]);

        // A. Cek Preview JSON terlebih dahulu
        $previewRes = $this->actingAs($this->adminUser)
            ->getJson(route('adminsekolah.attendance-monitoring.mass-override.preview', [
                'date' => $targetDate,
                'scope' => 'checkin',
            ]))
            ->assertOk();

        $previewRes->assertJson([
            'affected_count' => 3, // spklWorkingRegular, spklShiftWork, spklAlfa
            'skipped_count' => 4,  // spklShiftOff, spklOverrideOff, spklLeave, spklAlreadyIn
            'breakdown' => [
                'off_schedule' => 2,
                'on_leave' => 1,
                'already_recorded' => 1,
            ],
        ]);

        // B. Eksekusi Override Massal Absen Masuk
        $this->actingAs($this->adminUser)
            ->post(route('adminsekolah.attendance-monitoring.mass-override.store'), [
                'date' => $targetDate,
                'scope' => 'checkin',
                'reason' => 'Gangguan server sekolah pagi hari',
                'confirm_mass_override' => '1',
            ])
            ->assertRedirect();

        // Verifikasi siswa kerja reguler di-override jadi hadir dan checkout masih null
        $attRegular = Attendance::where('student_pkl_id', $spklWorkingRegular->id)->forDate($targetDate)->first();
        $this->assertNotNull($attRegular);
        $this->assertSame('hadir', $attRegular->status);
        $this->assertNull($attRegular->checkout_time);
        $this->assertTrue($attRegular->isCheckinOverridden());
        $this->assertTrue($attRegular->isPresentForJournal());
        $this->assertStringContainsString('[OVERRIDE ADMIN MASSAL - MASUK:', (string) $attRegular->checkout_notes);

        // Verifikasi siswa shift ganjil memakai jam mulai shift-nya (13:00:00)
        $attShiftWork = Attendance::where('student_pkl_id', $spklShiftWork->id)->forDate($targetDate)->first();
        $this->assertNotNull($attShiftWork);
        $this->assertSame('13:00:00', $attShiftWork->checkin_time);

        // Verifikasi siswa alfa berubah jadi hadir
        $attAlfa = Attendance::where('student_pkl_id', $spklAlfa->id)->forDate($targetDate)->first();
        $this->assertSame('hadir', $attAlfa->status);
        $this->assertTrue($attAlfa->isCheckinOverridden());

        // Verifikasi siswa off-shift, override libur, dan izin TIDAK dibuatkan attendance
        $this->assertNull(Attendance::where('student_pkl_id', $spklShiftOff->id)->forDate($targetDate)->first());
        $this->assertNull(Attendance::where('student_pkl_id', $spklOverrideOff->id)->forDate($targetDate)->first());
        $this->assertNull(Attendance::where('student_pkl_id', $spklLeave->id)->forDate($targetDate)->first());

        // Verifikasi siswa sudah masuk normal TIDAK ditimpa
        $attAlreadyIn = Attendance::where('student_pkl_id', $spklAlreadyIn->id)->forDate($targetDate)->first();
        $this->assertSame('07:12:00', $attAlreadyIn->checkin_time);
        $this->assertNull($attAlreadyIn->checkin_overridden_at);

        // Verifikasi kewajiban jurnal tetap aktif & siswa diizinkan mengisi jurnal
        $journalEligibility = app(JournalService::class)->evaluateStudentJournalEligibility(
            $spklWorkingRegular,
            $targetDate,
            app(AttendanceService::class)
        );
        $this->assertTrue($journalEligibility['allowed']);

        $monitoring = app(AdminAttendanceMonitoringService::class)->getDailyMonitoringData($this->school->id, [
            'date' => $targetDate,
        ]);
        $rowRegular = collect($monitoring['rows']->items())->firstWhere('spkl_id', $spklWorkingRegular->id);
        $this->assertFalse($rowRegular['missing_checkin']);
        $this->assertTrue($rowRegular['missing_journal']);

        // Verifikasi Audit Log tercatat
        $this->assertDatabaseHas('activity_logs', [
            'school_id' => $this->school->id,
            'action' => 'attendance_mass_override',
        ]);
    }

    public function test_mass_override_checkout_and_full_mode_preserve_existing_checkin_and_support_rollback(): void
    {
        $targetDate = '2026-12-03';

        // Siswa 1: sudah absen masuk asli (belum pulang)
        $spklNeedCheckout = $this->makePlacement('Siswa Perlu Pulang', '301', $this->classRpl, $this->companyRegular);
        $attExisting = Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklNeedCheckout->id,
            'date' => $targetDate,
            'status' => 'hadir',
            'checkin_time' => '07:25:00',
            'checkin_photo_path' => 'private/masuk-asli.jpg',
            'checkout_time' => null,
        ]);

        // Siswa 2: belum absen sama sekali
        $spklNoRecord = $this->makePlacement('Siswa Belum Absen', '302', $this->classTkj, $this->companyRegular);

        // 1. Uji scope 'checkout' dulu -> hanya mengenai siswa 1
        $this->actingAs($this->adminUser)
            ->post(route('adminsekolah.attendance-monitoring.mass-override.store'), [
                'date' => $targetDate,
                'scope' => 'checkout',
                'custom_checkout_time' => '16:30',
                'reason' => 'Gangguan jaringan jam pulang',
                'confirm_mass_override' => '1',
            ])
            ->assertRedirect();

        $attExisting->refresh();
        $this->assertSame('07:25:00', $attExisting->checkin_time);
        $this->assertSame('private/masuk-asli.jpg', $attExisting->checkin_photo_path);
        $this->assertSame('16:30:00', $attExisting->checkout_time);
        $this->assertTrue($attExisting->isCheckoutOverridden());
        $this->assertNull(Attendance::where('student_pkl_id', $spklNoRecord->id)->forDate($targetDate)->first());

        // 2. Rollback batch checkout -> jam pulang siswa 1 kembali null
        $checkoutBatch = AttendanceMassOverride::latest('id')->firstOrFail();
        $this->actingAs($this->adminUser)
            ->post(route('adminsekolah.attendance-monitoring.mass-override.revoke', $checkoutBatch), [
                'revoke_reason' => 'Sistem sudah pulih lebih awal',
            ])
            ->assertRedirect();

        $attExisting->refresh();
        $this->assertNull($attExisting->checkout_time);
        $this->assertNull($attExisting->checkout_overridden_at);
        $this->assertTrue($checkoutBatch->fresh()->isRevoked());

        // 3. Uji scope 'full' -> siswa 1 dilengkapi pulangnya saja (checkin asli utuh), siswa 2 dibuatkan masuk + pulang
        $this->actingAs($this->adminUser)
            ->post(route('adminsekolah.attendance-monitoring.mass-override.store'), [
                'date' => $targetDate,
                'scope' => 'full',
                'reason' => 'Gangguan total seharian',
                'confirm_mass_override' => '1',
            ])
            ->assertRedirect();

        $attExisting->refresh();
        $this->assertSame('07:25:00', $attExisting->checkin_time);
        $this->assertNull($attExisting->checkin_overridden_at); // Jam masuk asli TIDAK di-override
        $this->assertNotNull($attExisting->checkout_time);
        $this->assertTrue($attExisting->isCheckoutOverridden());

        $attCreated = Attendance::where('student_pkl_id', $spklNoRecord->id)->forDate($targetDate)->first();
        $this->assertNotNull($attCreated);
        $this->assertSame('hadir', $attCreated->status);
        $this->assertNotNull($attCreated->checkin_time);
        $this->assertNotNull($attCreated->checkout_time);
        $this->assertTrue($attCreated->isCheckinOverridden());
        $this->assertTrue($attCreated->isCheckoutOverridden());

        // 4. Rollback batch full -> siswa 2 dihapus, siswa 1 pulangnya kembali null
        $fullBatch = AttendanceMassOverride::latest('id')->firstOrFail();
        $this->actingAs($this->adminUser)
            ->post(route('adminsekolah.attendance-monitoring.mass-override.revoke', $fullBatch))
            ->assertRedirect();

        $this->assertNull(Attendance::where('student_pkl_id', $spklNoRecord->id)->forDate($targetDate)->first());
        $attExisting->refresh();
        $this->assertSame('07:25:00', $attExisting->checkin_time);
        $this->assertNull($attExisting->checkout_time);

        $this->assertGreaterThanOrEqual(
            2,
            ActivityLog::where('school_id', $this->school->id)
                ->where('action', 'attendance_mass_override_revoke')
                ->count()
        );
    }

    public function test_mass_override_respects_school_holiday_except_companies_working_on_holidays(): void
    {
        $holidayDate = '2026-12-03';

        SchoolHoliday::create([
            'school_id' => $this->school->id,
            'holiday_date' => $holidayDate,
            'title' => 'Libur Khusus Sekolah',
            'is_national' => false,
        ]);

        // companyRegular (5_days -> libur di hari libur sekolah)
        $spklHoliday = $this->makePlacement('Siswa Libur', '401', $this->classRpl, $this->companyRegular);
        // companyShift (7_days -> tetap kerja di hari libur)
        $spklWorksOnHoliday = $this->makePlacement('Siswa 7 Hari Kerja', '402', $this->classRpl, $this->companyShift);

        $this->actingAs($this->adminUser)
            ->getJson(route('adminsekolah.attendance-monitoring.mass-override.preview', [
                'date' => $holidayDate,
                'scope' => 'checkin',
            ]))
            ->assertOk()
            ->assertJson([
                'is_school_holiday' => true,
                'affected_count' => 1,
                'skipped_count' => 1,
                'breakdown' => [
                    'holiday' => 1,
                ],
            ]);

        $this->actingAs($this->adminUser)
            ->post(route('adminsekolah.attendance-monitoring.mass-override.store'), [
                'date' => $holidayDate,
                'scope' => 'checkin',
                'reason' => 'Gangguan jaringan pada hari libur operasional',
                'confirm_mass_override' => '1',
            ])
            ->assertRedirect();

        $this->assertNull(Attendance::where('student_pkl_id', $spklHoliday->id)->forDate($holidayDate)->first());
        $this->assertNotNull(Attendance::where('student_pkl_id', $spklWorksOnHoliday->id)->forDate($holidayDate)->first());
    }

    public function test_cross_tenant_admin_cannot_revoke_another_schools_batch(): void
    {
        $targetDate = '2026-12-03';
        $this->makePlacement('Siswa Sekolah 1', '501', $this->classRpl, $this->companyRegular);

        $this->actingAs($this->adminUser)
            ->post(route('adminsekolah.attendance-monitoring.mass-override.store'), [
                'date' => $targetDate,
                'scope' => 'checkin',
                'reason' => 'Gangguan server internal',
                'confirm_mass_override' => '1',
            ])
            ->assertRedirect();

        $batch = AttendanceMassOverride::latest('id')->firstOrFail();

        $otherSchool = School::create([
            'npsn' => '20188899',
            'name' => 'SMK Lain',
            'address' => 'Jl. Lain',
            'phone' => '021-99990000',
            'email' => 'lain@test.sch.id',
            'is_active' => true,
        ]);
        $otherAdmin = User::create([
            'school_id' => $otherSchool->id,
            'name' => 'Admin Sekolah Lain',
            'email' => 'admin@lain.sch.id',
            'password' => bcrypt('password'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);
        Profile::create(['user_id' => $otherAdmin->id, 'gender' => 'L']);

        $this->actingAs($otherAdmin)
            ->post(route('adminsekolah.attendance-monitoring.mass-override.revoke', $batch))
            ->assertStatus(404); // BelongsToSchool global scope mencegah melihat/mengakses record sekolah lain
    }
}
