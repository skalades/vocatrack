<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\Company;
use App\Models\CompanyWorkGroup;
use App\Models\Journal;
use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\Profile;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentPkl;
use App\Models\Supervisor;
use App\Models\Teacher;
use App\Models\User;
use App\Services\AdminComplianceAnalyticsService;
use App\Services\AttendanceService;
use App\Services\JournalService;
use App\Services\PklMapService;
use App\Services\StudentScheduleService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FlexibleShiftAttendanceTest extends TestCase
{
    use RefreshDatabase;

    protected School $school;

    protected User $adminUser;

    protected User $kajurUser;

    protected User $teacherUser;

    protected User $dudiUser;

    protected User $studentUser;

    protected Teacher $kajurTeacher;

    protected Teacher $teacher;

    protected Company $company;

    protected StudentPkl $spkl;

    protected CompanyWorkGroup $shiftPagi;

    protected CompanyWorkGroup $shiftSiang;

    protected CompanyWorkGroup $shiftMalam;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::create([
            'npsn' => '30998877',
            'name' => 'SMK Negeri Fleksibel',
            'address' => 'Garut',
            'phone' => '0262-998877',
            'email' => 'flex@test.sch.id',
            'is_active' => true,
        ]);

        $this->adminUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Admin Flex',
            'email' => 'admin@flex.test',
            'password' => bcrypt('password'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);
        Profile::create(['user_id' => $this->adminUser->id, 'gender' => 'L']);

        $this->kajurUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Kajur Flex',
            'email' => 'kajur@flex.test',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        Profile::create(['user_id' => $this->kajurUser->id, 'gender' => 'L']);
        $this->kajurTeacher = Teacher::create(['user_id' => $this->kajurUser->id, 'nip' => '19800101']);

        $this->teacherUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Guru Flex',
            'email' => 'guru@flex.test',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        Profile::create(['user_id' => $this->teacherUser->id, 'gender' => 'P']);
        $this->teacher = Teacher::create(['user_id' => $this->teacherUser->id, 'nip' => '19850202']);

        $major = Major::create([
            'school_id' => $this->school->id,
            'code' => 'HTL',
            'name' => 'Perhotelan',
            'head_teacher_id' => $this->kajurTeacher->id,
        ]);

        $class = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $major->id,
            'name' => 'XII HTL 1',
            'grade_level' => 'XII',
            'academic_year' => '2026/2027',
        ]);

        $this->company = Company::create([
            'school_id' => $this->school->id,
            'created_by_user_id' => $this->adminUser->id,
            'name' => 'Grand Hotel Garut',
            'address' => 'Garut',
            'contact_person' => 'Bu Sari',
            'phone' => '081299887766',
            'work_days' => '5_days',
            'flexible_shift_enabled' => true,
            'flexible_skip_auto_alfa' => false,
            'gps_enabled' => false,
            'is_pkl_started' => true,
        ]);
        $this->company->majors()->attach($major->id);

        $this->dudiUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Mentor Hotel',
            'email' => 'mentor@flex.test',
            'password' => bcrypt('password'),
            'role' => 'pembimbing-dudi',
            'is_active' => true,
        ]);
        Profile::create(['user_id' => $this->dudiUser->id, 'gender' => 'P']);
        $supervisor = Supervisor::create([
            'user_id' => $this->dudiUser->id,
            'company_id' => $this->company->id,
            'position' => 'Duty Manager',
        ]);

        $period = PklPeriod::create([
            'school_id' => $this->school->id,
            'name' => 'PKL 2026/2027',
            'start_date' => '2026-12-01',
            'end_date' => '2027-03-31',
            'is_active' => true,
        ]);

        $this->studentUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Nadia Putri',
            'email' => 'nadia@flex.test',
            'password' => bcrypt('password'),
            'role' => 'siswa',
            'is_active' => true,
        ]);
        Profile::create(['user_id' => $this->studentUser->id, 'gender' => 'P']);
        $student = Student::create([
            'school_id' => $this->school->id,
            'user_id' => $this->studentUser->id,
            'class_id' => $class->id,
            'nisn' => '0099887766',
            'nis' => '24001',
        ]);

        $this->spkl = StudentPkl::create([
            'school_id' => $this->school->id,
            'student_id' => $student->id,
            'company_id' => $this->company->id,
            'teacher_id' => $this->teacher->id,
            'supervisor_id' => $supervisor->id,
            'pkl_period_id' => $period->id,
            'start_date' => '2026-12-01',
            'end_date' => '2027-03-31',
            'status' => 'active',
        ]);

        $this->shiftPagi = CompanyWorkGroup::create([
            'school_id' => $this->school->id,
            'company_id' => $this->company->id,
            'name' => 'Shift Pagi',
            'color' => 'emerald',
            'schedule_type' => 'inherit',
            'override_hours' => true,
            'custom_work_hours' => [
                'checkin_start' => '06:00:00',
                'checkin_late' => '08:00:00',
                'checkin_alfa' => '10:00:00',
                'checkout_start' => '15:00:00',
            ],
            'is_active' => true,
        ]);

        $this->shiftSiang = CompanyWorkGroup::create([
            'school_id' => $this->school->id,
            'company_id' => $this->company->id,
            'name' => 'Shift Siang',
            'color' => 'amber',
            'schedule_type' => 'inherit',
            'override_hours' => true,
            'custom_work_hours' => [
                'checkin_start' => '12:30:00',
                'checkin_late' => '14:00:00',
                'checkin_alfa' => '16:00:00',
                'checkout_start' => '21:00:00',
            ],
            'is_active' => true,
        ]);

        $this->shiftMalam = CompanyWorkGroup::create([
            'school_id' => $this->school->id,
            'company_id' => $this->company->id,
            'name' => 'Shift Malam',
            'color' => 'indigo',
            'schedule_type' => 'inherit',
            'override_hours' => true,
            'custom_work_hours' => [
                'checkin_start' => '20:30:00',
                'checkin_late' => '22:00:00',
                'checkin_alfa' => '23:30:00',
                'checkout_start' => '06:00:00',
            ],
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_dudi_admin_and_kajur_can_toggle_flexible_shift_settings(): void
    {
        $this->actingAs($this->dudiUser)
            ->patch(route('dudi.schedule.flexible-settings'), [
                'flexible_shift_enabled' => '1',
                'flexible_skip_auto_alfa' => '1',
            ])
            ->assertRedirect();

        $this->company->refresh();
        $this->assertTrue($this->company->isFlexibleShiftEnabled());
        $this->assertTrue($this->company->shouldSkipAutoAlfa());

        // Menonaktifkan flexible_shift_enabled otomatis menonaktifkan flexible_skip_auto_alfa
        $this->actingAs($this->adminUser)
            ->patch(route('adminsekolah.companies.schedule.flexible-settings', $this->company), [
                'flexible_shift_enabled' => '0',
                'flexible_skip_auto_alfa' => '1',
            ])
            ->assertRedirect();

        $this->company->refresh();
        $this->assertFalse($this->company->isFlexibleShiftEnabled());
        $this->assertFalse($this->company->shouldSkipAutoAlfa());

        $this->actingAs($this->kajurUser)
            ->patch(route('kajur.companies.schedule.flexible-settings', $this->company), [
                'flexible_shift_enabled' => '1',
                'flexible_skip_auto_alfa' => '0',
            ])
            ->assertRedirect();

        $this->company->refresh();
        $this->assertTrue($this->company->isFlexibleShiftEnabled());
        $this->assertFalse($this->company->shouldSkipAutoAlfa());
    }

    public function test_flexible_shift_checkin_requires_shift_selection_and_snapshots_selected_shift(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 13:30:00'));

        $attendanceService = app(AttendanceService::class);

        // Tanpa work_group_id harus ditolak karena perusahaan memiliki shift aktif
        try {
            $attendanceService->recordCheckIn($this->spkl, []);
            $this->fail('Check-in tanpa pilihan shift seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('work_group_id', $e->errors());
        }

        // Memilih Shift Siang pada jam 13:30 -> tercatat hadir tepat waktu dengan snapshot Shift Siang & status pending verifikasi
        $attendance = $attendanceService->recordCheckIn($this->spkl, [
            'work_group_id' => $this->shiftSiang->id,
        ]);

        $this->assertSame('hadir', $attendance->status);
        $this->assertSame($this->shiftSiang->id, $attendance->work_group_id);
        $this->assertSame('Shift Siang', $attendance->shift_name_snapshot);
        $this->assertSame('21:00:00', $attendance->shift_work_hours_snapshot['checkout_start']);
        $this->assertTrue($attendance->is_flexible_shift);
        $this->assertSame(Attendance::SHIFT_VERIFICATION_PENDING, $attendance->shift_verification_status);

        // Check-out sebelum 21:00 harus ditolak berdasarkan snapshot Shift Siang
        Carbon::setTestNow(Carbon::parse('2026-12-09 16:00:00'));
        try {
            $attendanceService->recordCheckOut($this->spkl, []);
            $this->fail('Check-out sebelum jam pulang snapshot seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('checkout', $e->errors());
        }

        // Check-out pukul 21:05 berhasil
        Carbon::setTestNow(Carbon::parse('2026-12-09 21:05:00'));
        $checkedOut = $attendanceService->recordCheckOut($this->spkl, []);
        $this->assertNotNull($checkedOut->checkout_time);
    }

    public function test_flexible_cross_day_night_shift_checkout_uses_snapshot_next_morning(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 21:30:00'));
        $attendanceService = app(AttendanceService::class);

        $attendance = $attendanceService->recordCheckIn($this->spkl, [
            'work_group_id' => $this->shiftMalam->id,
        ]);

        $this->assertSame('hadir', $attendance->status);
        $this->assertSame('Shift Malam', $attendance->shift_name_snapshot);

        // Keesokan paginya jam 06:15: siswa masih melihat sesi malam kemarin dan bisa check-out
        Carbon::setTestNow(Carbon::parse('2026-12-10 06:15:00'));
        $active = $attendanceService->findActiveAttendanceForDisplay($this->spkl);
        $this->assertNotNull($active);
        $this->assertSame($attendance->id, $active->id);

        $dayStatus = $attendanceService->getDayAttendanceStatus($this->spkl, Carbon::today(), $active);
        $this->assertTrue($dayStatus['is_cross_day']);
        $this->assertTrue($dayStatus['can_checkout']);
        $this->assertSame('06:00', $dayStatus['checkout_start_time']);

        $checkedOut = $attendanceService->recordCheckOut($this->spkl, []);
        $this->assertSame($attendance->id, $checkedOut->id);
        $this->assertNotNull($checkedOut->checkout_time);
    }

    public function test_supervisors_can_verify_and_correct_flexible_shift_with_automatic_late_recalculation(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 13:30:00'));
        $attendanceService = app(AttendanceService::class);

        // Siswa check-in jam 13:30 dan memilih Shift Siang -> awalnya tercatat 'hadir'
        $attendance = $attendanceService->recordCheckIn($this->spkl, [
            'work_group_id' => $this->shiftSiang->id,
        ]);
        $this->assertSame('hadir', $attendance->status);

        // 1. Pembimbing DU/DI mengonfirmasi shift -> verified
        $this->actingAs($this->dudiUser)
            ->post(route('dudi.attendances.verify-shift', $attendance), [
                'action' => 'verify',
                'notes' => 'Benar masuk siang',
            ])
            ->assertRedirect();

        $attendance->refresh();
        $this->assertSame(Attendance::SHIFT_VERIFICATION_VERIFIED, $attendance->shift_verification_status);
        $this->assertSame($this->dudiUser->id, $attendance->shift_verified_by);
        $this->assertSame('hadir', $attendance->status);

        // 2. Guru Pembimbing mengoreksi ke Shift Pagi (batas telat 08:00) -> status otomatis berubah jadi 'terlambat'
        $this->actingAs($this->teacherUser)
            ->post(route('guru.attendances.verify-shift', $attendance), [
                'action' => 'correct',
                'work_group_id' => $this->shiftPagi->id,
                'notes' => 'Seharusnya shift pagi',
            ])
            ->assertRedirect();

        $attendance->refresh();
        $this->assertSame(Attendance::SHIFT_VERIFICATION_CORRECTED, $attendance->shift_verification_status);
        $this->assertSame($this->shiftPagi->id, $attendance->work_group_id);
        $this->assertSame('Shift Pagi', $attendance->shift_name_snapshot);
        $this->assertSame('terlambat', $attendance->status);
        $this->assertSame($this->teacherUser->id, $attendance->shift_verified_by);

        // 3. Kajur dan Admin Sekolah juga bisa mengoreksi balik ke Shift Siang -> kembali 'hadir'
        $this->actingAs($this->kajurUser)
            ->post(route('kajur.attendances.verify-shift', $attendance), [
                'action' => 'correct',
                'work_group_id' => $this->shiftSiang->id,
                'notes' => 'Sudah dikonfirmasi memang tukar shift siang',
            ])
            ->assertRedirect();

        $attendance->refresh();
        $this->assertSame('hadir', $attendance->status);
        $this->assertSame($this->kajurUser->id, $attendance->shift_verified_by);

        $this->actingAs($this->adminUser)
            ->post(route('adminsekolah.attendance-monitoring.verify-shift', $attendance), [
                'action' => 'verify',
                'notes' => 'Final audit admin',
            ])
            ->assertRedirect();

        $attendance->refresh();
        $this->assertSame(Attendance::SHIFT_VERIFICATION_VERIFIED, $attendance->shift_verification_status);
        $this->assertSame($this->adminUser->id, $attendance->shift_verified_by);
    }

    public function test_skip_auto_alfa_prevents_cron_alfa_and_preserves_attendance_rate(): void
    {
        // Hari kerja Rabu, 2026-12-09 dengan flexible_skip_auto_alfa aktif
        $this->company->update([
            'flexible_shift_enabled' => true,
            'flexible_skip_auto_alfa' => true,
        ]);

        Carbon::setTestNow(Carbon::parse('2026-12-09 23:55:00'));

        $this->artisan('vokatrack:evaluate-absence')->assertSuccessful();

        // Tidak boleh dicatat alfa otomatis
        $this->assertDatabaseMissing('attendances', [
            'student_pkl_id' => $this->spkl->id,
            'date' => '2026-12-09',
            'status' => 'alfa',
        ]);

        // Namun jika ada pengajuan izin yang sudah disetujui, tetap dicatat sebagai izin
        AttendanceRequest::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'type' => 'izin',
            'start_date' => '2026-12-09',
            'end_date' => '2026-12-09',
            'reason' => 'Acara keluarga',
            'status' => 'approved',
        ]);

        $this->artisan('vokatrack:evaluate-absence')->assertSuccessful();

        $this->assertDatabaseHas('attendances', [
            'student_pkl_id' => $this->spkl->id,
            'status' => 'izin',
        ]);

        // Uji ringkasan kehadiran: 2 hari hadir + 1 izin dari 5 hari kerja -> denominator = 3 hari tercatat (bukan 5)
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'date' => '2026-12-07',
            'status' => 'hadir',
        ]);
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'date' => '2026-12-08',
            'status' => 'hadir',
        ]);

        $scheduleService = app(StudentScheduleService::class);
        $attendances = Attendance::where('student_pkl_id', $this->spkl->id)->get();
        $summary = $scheduleService->computeAttendanceSummary(
            $this->spkl->fresh('company'),
            $attendances,
            Carbon::parse('2026-12-07'),
            Carbon::parse('2026-12-11'),
            [],
            Carbon::parse('2026-12-11 18:00:00')
        );

        $this->assertSame(3, $summary['denominator_days']);
        $this->assertSame(2, $summary['present_count']);
        $this->assertSame(67, $summary['attendance_rate']);
    }

    public function test_flexible_shift_recommendation_and_student_pages_render_cleanly(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 13:15:00'));

        $scheduleService = app(StudentScheduleService::class);
        $flexData = $scheduleService->getAvailableFlexibleShifts($this->company, $this->school->id, Carbon::now());

        $this->assertCount(3, $flexData['shifts']);
        $this->assertSame($this->shiftSiang->id, $flexData['recommended_work_group_id']);

        // Pastikan halaman home & attendance siswa (bahkan di hari Sabtu/libur) tetap terbuka untuk check-in
        Carbon::setTestNow(Carbon::parse('2026-12-12 13:15:00')); // Sabtu (company 5_days)
        $this->actingAs($this->studentUser)
            ->get(route('student.home'))
            ->assertOk()
            ->assertSee('Shift Fleksibel')
            ->assertSee('Presensi Masuk');

        $this->actingAs($this->studentUser)
            ->get(route('student.attendance'))
            ->assertOk()
            ->assertSee('Pilih Shift Kerja Hari Ini')
            ->assertSee('Shift Siang');
    }

    public function test_cross_day_night_shift_21_to_04_anchors_journal_to_shift_start_date_before_checkout(): void
    {
        $shiftSubuh = CompanyWorkGroup::create([
            'school_id' => $this->school->id,
            'company_id' => $this->company->id,
            'name' => 'Shift Malam Subuh',
            'color' => 'indigo',
            'schedule_type' => 'inherit',
            'override_hours' => true,
            'custom_work_hours' => [
                'checkin_start' => '20:30:00',
                'checkin_late' => '21:00:00',
                'checkin_alfa' => '23:00:00',
                'checkout_start' => '04:00:00',
            ],
            'is_active' => true,
        ]);

        // Selasa 21:00: siswa check-in Shift Malam (21:00 - 04:00)
        Carbon::setTestNow(Carbon::parse('2026-12-08 21:00:00'));
        $attendanceService = app(AttendanceService::class);
        $attendanceService->recordCheckIn($this->spkl, [
            'work_group_id' => $shiftSubuh->id,
        ]);

        // Rabu 02:30 subuh (sudah beda hari, belum check-out)
        Carbon::setTestNow(Carbon::parse('2026-12-09 02:30:00'));

        $this->actingAs($this->studentUser)
            ->get(route('student.journals'))
            ->assertOk()
            ->assertSee('Shift Malam Subuh')
            ->assertSee('value="2026-12-08"', false);

        // Bahkan jika payload lama/offline mengirim date=2026-12-09 (hari kalender subuh),
        // sistem tetap mengikat jurnal ke tanggal mulai shift (2026-12-08) agar sinkron dengan presensi
        $longDesc = str_repeat('Melakukan pemantauan resepsionis malam, pencatatan tamu check-in larut malam, dan audit laporan harian hotel. ', 2);
        $this->actingAs($this->studentUser)
            ->post(route('student.journal.store'), [
                'date' => '2026-12-09',
                'activity_description' => $longDesc,
                'action_type' => 'submit',
            ])
            ->assertRedirect();

        $savedJournal = Journal::where('student_pkl_id', $this->spkl->id)->first();
        $this->assertNotNull($savedJournal);
        $this->assertSame('2026-12-08', Carbon::parse($savedJournal->date)->toDateString());
        $this->assertSame('submitted', $savedJournal->status);
    }

    public function test_cross_day_night_shift_allows_journal_during_post_checkout_grace_and_resets_after_submission(): void
    {
        $shiftSubuh = CompanyWorkGroup::create([
            'school_id' => $this->school->id,
            'company_id' => $this->company->id,
            'name' => 'Shift Malam Subuh',
            'color' => 'indigo',
            'schedule_type' => 'inherit',
            'override_hours' => true,
            'custom_work_hours' => [
                'checkin_start' => '20:30:00',
                'checkin_late' => '21:00:00',
                'checkin_alfa' => '23:00:00',
                'checkout_start' => '04:00:00',
            ],
            'is_active' => true,
        ]);

        // Selasa 21:00 check-in -> Rabu 04:05 check-out subuh (belum isi jurnal)
        Carbon::setTestNow(Carbon::parse('2026-12-08 21:00:00'));
        $attendanceService = app(AttendanceService::class);
        $attendanceService->recordCheckIn($this->spkl, ['work_group_id' => $shiftSubuh->id]);

        Carbon::setTestNow(Carbon::parse('2026-12-09 04:05:00'));
        $attendanceService->recordCheckOut($this->spkl, []);

        // Rabu 09:00 pagi (masih dalam masa tenggang 12 jam sejak 04:00 -> batas 16:00)
        Carbon::setTestNow(Carbon::parse('2026-12-09 09:00:00'));
        $journalService = app(JournalService::class);
        $ctx = $journalService->resolveActiveJournalContext($this->spkl, $attendanceService);

        $this->assertSame('2026-12-08', $ctx['target_date']);
        $this->assertTrue($ctx['is_cross_day_session']);
        $this->assertTrue($ctx['is_post_checkout_grace']);

        // Beranda & halaman jurnal menampilkan pengingat serta membuka form untuk tanggal 2026-12-08
        $this->actingAs($this->studentUser)
            ->get(route('student.home'))
            ->assertOk()
            ->assertSee('Jurnal Shift Malam belum diisi');

        $this->actingAs($this->studentUser)
            ->get(route('student.journals'))
            ->assertOk()
            ->assertSee('Masa tenggang jurnal masih terbuka')
            ->assertSee('value="2026-12-08"', false);

        // Siswa berhasil mengirim jurnal shift malam Selasa pada pukul 09:00 Rabu pagi
        $longDesc = str_repeat('Menyelesaikan serah terima shift pagi, merapikan buku log tamu malam, dan memastikan data tagihan sudah sesuai. ', 2);
        $this->actingAs($this->studentUser)
            ->post(route('student.journal.store'), [
                'date' => '2026-12-08',
                'activity_description' => $longDesc,
                'action_type' => 'submit',
            ])
            ->assertRedirect();

        $this->assertSame(
            '2026-12-08',
            Carbon::parse(Journal::where('student_pkl_id', $this->spkl->id)->firstOrFail()->date)->toDateString()
        );

        // Setelah jurnal shift malam Selasa terkirim, konteks otomatis kembali ke hari Rabu (2026-12-09)
        $afterCtx = $journalService->resolveActiveJournalContext($this->spkl, $attendanceService);
        $this->assertSame('2026-12-09', $afterCtx['target_date']);
        $this->assertFalse($afterCtx['is_cross_day_session']);

        // Rabu 21:00 malam: siswa masuk Shift Malam lagi dan bisa mengisi jurnal hari Rabu tanpa bentrok
        Carbon::setTestNow(Carbon::parse('2026-12-09 21:00:00'));
        $attendanceService->recordCheckIn($this->spkl, ['work_group_id' => $shiftSubuh->id]);

        $this->actingAs($this->studentUser)
            ->post(route('student.journal.store'), [
                'date' => '2026-12-09',
                'activity_description' => $longDesc,
                'action_type' => 'submit',
            ])
            ->assertRedirect();

        $this->assertSame(2, Journal::where('student_pkl_id', $this->spkl->id)->count());
    }

    public function test_post_midnight_late_checkin_anchors_to_previous_day_cross_day_shift_and_blocks_duplicate_unclosed_session(): void
    {
        $attendanceService = app(AttendanceService::class);
        $scheduleService = app(StudentScheduleService::class);

        // Rabu pukul 00:15 dini hari: siswa baru sempat check-in untuk Shift Malam (20:30 - 06:00, batas telat 22:00)
        Carbon::setTestNow(Carbon::parse('2026-12-09 00:15:00'));

        // Rekomendasi shift pada pukul 00:15 harus mengenali Shift Malam yang sedang berlangsung
        $flexData = $scheduleService->getAvailableFlexibleShifts($this->company, $this->school->id, Carbon::now());
        $this->assertSame($this->shiftMalam->id, $flexData['recommended_work_group_id']);

        $attendance = $attendanceService->recordCheckIn($this->spkl, [
            'work_group_id' => $this->shiftMalam->id,
        ]);

        // Harus diikat ke tanggal mulai shift kemarin (2026-12-08) dengan status terlambat
        $this->assertSame('2026-12-08', Carbon::parse($attendance->date)->toDateString());
        $this->assertSame('terlambat', $attendance->status);

        // Jika siswa mencoba check-in lagi pada pukul 01:00 dini hari sebelum check-out sesi malam, harus ditolak
        Carbon::setTestNow(Carbon::parse('2026-12-09 01:00:00'));
        try {
            $attendanceService->recordCheckIn($this->spkl, [
                'work_group_id' => $this->shiftMalam->id,
            ]);
            $this->fail('Check-in ganda saat sesi shift malam kemarin belum ditutup seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('attendance', $e->errors());
        }

        // Jika presensi lewat tengah malam (00:15) itu dikoreksi oleh pembimbing ke Shift Pagi (06:00-15:00),
        // tidak boleh salah dianggap hadir tepat waktu (karena 00:15 adalah +1 hari dari Selasa pagi)
        $corrected = $attendanceService->verifyOrCorrectFlexibleShift(
            $attendance,
            'correct',
            $this->dudiUser,
            $this->shiftPagi->id,
            'Uji koreksi lintas hari'
        );
        $this->assertSame('terlambat', $corrected->status);
    }

    public function test_verify_shift_rejects_non_working_status_and_preserves_field_duty_status_on_correction(): void
    {
        $attendanceService = app(AttendanceService::class);

        // 1. Record alfa/izin harus ditolak bila dicoba diverifikasi shiftnya
        $alfaAtt = Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'date' => '2026-12-07',
            'status' => 'alfa',
        ]);

        try {
            $attendanceService->verifyOrCorrectFlexibleShift($alfaAtt, 'verify', $this->dudiUser);
            $this->fail('Record alfa tidak boleh diverifikasi sebagai shift hadir.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('attendance', $e->errors());
        }

        // 2. Hari Dinas Luar disetujui: siswa check-in jam 13:30 tapi salah pilih Shift Pagi -> status awal 'terlambat'
        AttendanceRequest::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'type' => 'dinas_luar',
            'start_date' => '2026-12-09',
            'end_date' => '2026-12-09',
            'destination_location' => 'Event Catering Luar',
            'reason' => 'Tugas banquet hotel di gedung konvensi',
            'status' => 'approved',
        ]);

        Carbon::setTestNow(Carbon::parse('2026-12-09 13:30:00'));
        $att = $attendanceService->recordCheckIn($this->spkl, [
            'work_group_id' => $this->shiftPagi->id,
        ]);
        $this->assertSame('terlambat', $att->status);

        // Saat pembimbing mengoreksi ke Shift Siang (batas telat 14:00), status harus kembali menjadi 'dinas_luar'
        $correctedToSiang = $attendanceService->verifyOrCorrectFlexibleShift(
            $att,
            'correct',
            $this->dudiUser,
            $this->shiftSiang->id,
            'Memang dinas luar shift siang'
        );
        $this->assertSame('dinas_luar', $correctedToSiang->status);

        // Dan bila dikoreksi kembali ke Shift Pagi, kembali 'terlambat'
        $correctedBackToPagi = $attendanceService->verifyOrCorrectFlexibleShift(
            $correctedToSiang,
            'correct',
            $this->dudiUser,
            $this->shiftPagi->id,
            'Seharusnya berangkat pagi'
        );
        $this->assertSame('terlambat', $correctedBackToPagi->status);
    }

    public function test_compliance_analytics_and_live_map_respect_skip_auto_alfa_and_off_day_flexible_checkin(): void
    {
        $this->company->update([
            'flexible_shift_enabled' => true,
            'flexible_skip_auto_alfa' => true,
        ]);

        // Siswa hadir di hari Senin (hari kerja) DAN Sabtu (hari off default 5_days), sementara Selasa-Jumat libur acak tanpa record
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'work_group_id' => $this->shiftPagi->id,
            'shift_name_snapshot' => 'Shift Pagi',
            'shift_work_hours_snapshot' => $this->shiftPagi->custom_work_hours,
            'is_flexible_shift' => true,
            'date' => '2026-12-07', // Senin
            'status' => 'hadir',
            'checkin_time' => '07:30:00',
            'checkout_time' => '15:05:00',
        ]);
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'work_group_id' => $this->shiftSiang->id,
            'shift_name_snapshot' => 'Shift Siang',
            'shift_work_hours_snapshot' => $this->shiftSiang->custom_work_hours,
            'is_flexible_shift' => true,
            'date' => '2026-12-12', // Sabtu (masuk di hari off)
            'status' => 'hadir',
            'checkin_time' => '13:30:00',
            'checkout_time' => '21:05:00',
        ]);

        Carbon::setTestNow(Carbon::parse('2026-12-13 14:00:00'));

        $analytics = app(AdminComplianceAnalyticsService::class)->getAnalytics($this->school->id, [
            'start_date' => '2026-12-07',
            'end_date' => '2026-12-12',
        ]);

        // Hanya 2 hari tercatat (Senin + Sabtu) yang menjadi effective_work_days; Selasa-Jumat tidak menjadi alfa palsu
        $classRow = $analytics['classes']->first();
        $this->assertNotNull($classRow);
        $this->assertSame(2, $classRow['effective_work_days']);
        $this->assertSame(2, $classRow['present_count']);
        $this->assertSame(0, $classRow['alfa_count']);
        $this->assertEquals(100.0, $classRow['attendance_rate']);

        // Peta PKL pada hari kerja tanpa absensi (Rabu 15:00) menampilkan belum_absen, bukan alfa palsu
        Carbon::setTestNow(Carbon::parse('2026-12-09 15:00:00'));
        $this->company->update([
            'gps_enabled' => true,
            'latitude' => -7.2188,
            'longitude' => 107.9087,
        ]);
        $mapPayload = app(PklMapService::class)->getMapData($this->school->id, ['date' => '2026-12-09']);
        $companyMarker = collect($mapPayload['markers'])->firstWhere('id', $this->company->id);
        $this->assertNotNull($companyMarker);
        $this->assertSame('belum_absen', $companyMarker['students'][0]['status']);
    }
}
