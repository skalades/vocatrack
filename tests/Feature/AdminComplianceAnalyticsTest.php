<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceEscalation;
use App\Models\AttendanceRequest;
use App\Models\Company;
use App\Models\Journal;
use App\Models\JournalApproval;
use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\Profile;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentPkl;
use App\Models\SupervisionAssignment;
use App\Models\SupervisionAssignmentStudent;
use App\Models\SupervisionVisit;
use App\Models\Teacher;
use App\Models\User;
use App\Services\AdminComplianceAnalyticsService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminComplianceAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected School $school;

    protected User $adminUser;

    protected PklPeriod $period;

    protected Major $majorRpl;

    protected SchoolClass $classCompliantA;

    protected SchoolClass $classLateStartB;

    protected SchoolClass $classLowD;

    protected SchoolClass $classNotStartedC;

    protected Teacher $teacherCompliant;

    protected Teacher $teacherPassive;

    protected Teacher $teacherIdle;

    protected Company $companyEarly;

    protected Company $companyMidStart;

    protected Company $companyNotStarted;

    protected function setUp(): void
    {
        parent::setUp();

        // Jumat, 27 Nov 2026 pukul 14:00 (sudah melewati batas alfa hari ini)
        Carbon::setTestNow(Carbon::parse('2026-11-27 14:00:00'));

        $this->school = School::create([
            'npsn' => '20268899',
            'name' => 'SMK Negeri Analitik',
            'address' => 'Jl. Industri No. 10',
            'phone' => '021-88997766',
            'email' => 'analitik@test.sch.id',
            'is_active' => true,
        ]);

        $this->adminUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Admin Analitik',
            'email' => 'admin@analitik.sch.id',
            'password' => bcrypt('password'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);
        Profile::create(['user_id' => $this->adminUser->id, 'gender' => 'L']);

        $this->majorRpl = Major::create([
            'school_id' => $this->school->id,
            'code' => 'RPL',
            'name' => 'Rekayasa Perangkat Lunak',
        ]);

        $this->classCompliantA = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $this->majorRpl->id,
            'name' => 'XII RPL 1',
            'grade_level' => 'XII',
            'academic_year' => '2026/2027',
        ]);

        $this->classLateStartB = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $this->majorRpl->id,
            'name' => 'XII RPL 2',
            'grade_level' => 'XII',
            'academic_year' => '2026/2027',
        ]);

        $this->classLowD = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $this->majorRpl->id,
            'name' => 'XII RPL 3',
            'grade_level' => 'XII',
            'academic_year' => '2026/2027',
        ]);

        $this->classNotStartedC = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $this->majorRpl->id,
            'name' => 'XII RPL 4',
            'grade_level' => 'XII',
            'academic_year' => '2026/2027',
        ]);

        $this->teacherCompliant = $this->makeTeacher('Guru Patuh', 'guru.patuh@analitik.sch.id', '19800101');
        $this->teacherPassive = $this->makeTeacher('Guru Pasif', 'guru.pasif@analitik.sch.id', '19800102');
        $this->teacherIdle = $this->makeTeacher('Guru Belum Aktif', 'guru.idle@analitik.sch.id', '19800103');

        $this->companyEarly = Company::create([
            'school_id' => $this->school->id,
            'created_by_user_id' => $this->adminUser->id,
            'name' => 'PT Mulai Senin',
            'address' => 'Bandung',
            'contact_person' => 'HRD A',
            'phone' => '0811111111',
            'work_days' => '5_days',
            'default_start_date' => '2026-11-23',
            'is_pkl_started' => true,
            'requires_industry_approval' => false,
        ]);

        $this->companyMidStart = Company::create([
            'school_id' => $this->school->id,
            'created_by_user_id' => $this->adminUser->id,
            'name' => 'PT Mulai Rabu',
            'address' => 'Cimahi',
            'contact_person' => 'HRD B',
            'phone' => '0822222222',
            'work_days' => '5_days',
            'default_start_date' => '2026-11-25',
            'is_pkl_started' => true,
            'requires_industry_approval' => false,
        ]);

        $this->companyNotStarted = Company::create([
            'school_id' => $this->school->id,
            'created_by_user_id' => $this->adminUser->id,
            'name' => 'PT Belum Mulai',
            'address' => 'Garut',
            'contact_person' => 'HRD C',
            'phone' => '0833333333',
            'work_days' => '5_days',
            'default_start_date' => '2026-12-01',
            'is_pkl_started' => false,
            'requires_industry_approval' => true,
        ]);

        $this->period = PklPeriod::create([
            'school_id' => $this->school->id,
            'name' => 'PKL Gelombang 1',
            'start_date' => '2026-11-01',
            'end_date' => '2027-02-28',
            'is_active' => true,
        ]);

        // Siswa XII RPL 1 di PT Mulai Senin (23-27 Nov = 5 hari wajib, hadir semua + checkout + jurnal + disetujui guru)
        $spklA = $this->makePlacement('Siswa Patuh A', '101', $this->classCompliantA, $this->companyEarly, $this->teacherCompliant);
        foreach (['2026-11-23', '2026-11-24', '2026-11-25', '2026-11-26', '2026-11-27'] as $d) {
            $this->recordPresentAndJournal($spklA, $d, 'approved', $this->teacherCompliant->user);
        }

        // Siswa XII RPL 2 di PT Mulai Rabu (25-27 Nov = 3 hari wajib efektif, hadir semua -> tetap 100%)
        $spklB = $this->makePlacement('Siswa Mulai Rabu', '102', $this->classLateStartB, $this->companyMidStart, $this->teacherCompliant);
        foreach (['2026-11-25', '2026-11-26', '2026-11-27'] as $d) {
            $this->recordPresentAndJournal($spklB, $d, 'approved', $this->teacherCompliant->user);
        }

        // Siswa XII RPL 3 di PT Mulai Senin (5 hari wajib, hanya hadir 1 hari, jurnal review_guru menumpuk ke Guru Pasif)
        $spklD = $this->makePlacement('Siswa Bolos D', '103', $this->classLowD, $this->companyEarly, $this->teacherPassive);
        $this->recordPresentAndJournal($spklD, '2026-11-23', 'review_guru', null);

        // Siswa XII RPL 4 di PT Belum Mulai (tidak boleh dihitung alfa/0%)
        $this->makePlacement('Siswa Menunggu Mulai', '104', $this->classNotStartedC, $this->companyNotStarted, $this->teacherIdle);

        // Supervisi Guru Patuh (selesai) vs Guru Pasif (pending + eskalasi)
        $assignCompliant = SupervisionAssignment::create([
            'school_id' => $this->school->id,
            'pkl_period_id' => $this->period->id,
            'teacher_id' => $this->teacherCompliant->id,
            'assigned_by' => $this->adminUser->id,
            'stage' => 'monitoring_1',
            'scheduled_date' => '2026-11-26',
        ]);
        SupervisionAssignmentStudent::create([
            'supervision_assignment_id' => $assignCompliant->id,
            'student_pkl_id' => $spklA->id,
            'company_id' => $this->companyEarly->id,
            'pkl_period_id' => $this->period->id,
            'stage' => 'monitoring_1',
            'completed_at' => now(),
        ]);

        $assignPassive = SupervisionAssignment::create([
            'school_id' => $this->school->id,
            'pkl_period_id' => $this->period->id,
            'teacher_id' => $this->teacherPassive->id,
            'assigned_by' => $this->adminUser->id,
            'stage' => 'monitoring_1',
            'scheduled_date' => '2026-11-24',
        ]);
        SupervisionAssignmentStudent::create([
            'supervision_assignment_id' => $assignPassive->id,
            'student_pkl_id' => $spklD->id,
            'company_id' => $this->companyEarly->id,
            'pkl_period_id' => $this->period->id,
            'stage' => 'monitoring_1',
            'completed_at' => null,
        ]);

        foreach (['2026-11-24', '2026-11-25', '2026-11-26'] as $escDate) {
            AttendanceEscalation::create([
                'school_id' => $this->school->id,
                'student_pkl_id' => $spklD->id,
                'teacher_id' => $this->teacherPassive->id,
                'escalated_by_user_id' => $this->adminUser->id,
                'date' => $escDate,
                'missing_types' => ['checkin', 'journal'],
                'sent_in_app' => true,
                'sent_whatsapp' => false,
            ]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function makeTeacher(string $name, string $email, string $nip): Teacher
    {
        $user = User::create([
            'school_id' => $this->school->id,
            'name' => $name,
            'email' => $email,
            'wa_number' => '0812'.$nip,
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        Profile::create(['user_id' => $user->id, 'gender' => 'L', 'phone' => '0812'.$nip]);

        return Teacher::create(['user_id' => $user->id, 'nip' => $nip]);
    }

    protected function makePlacement(
        string $name,
        string $nisSuffix,
        SchoolClass $class,
        Company $company,
        Teacher $teacher
    ): StudentPkl {
        $user = User::create([
            'school_id' => $this->school->id,
            'name' => $name,
            'email' => "siswa{$nisSuffix}@analitik.sch.id",
            'password' => bcrypt('password'),
            'role' => 'siswa',
            'is_active' => true,
        ]);
        Profile::create(['user_id' => $user->id, 'gender' => 'L']);

        $student = Student::create([
            'user_id' => $user->id,
            'class_id' => $class->id,
            'nis' => '20'.$nisSuffix,
            'nisn' => '0088770'.$nisSuffix,
        ]);

        return StudentPkl::create([
            'school_id' => $this->school->id,
            'student_id' => $student->id,
            'company_id' => $company->id,
            'pkl_period_id' => $this->period->id,
            'teacher_id' => $teacher->id,
            'status' => 'active',
        ]);
    }

    protected function recordPresentAndJournal(
        StudentPkl $spkl,
        string $date,
        string $journalStatus,
        ?User $teacherApprover
    ): void {
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spkl->id,
            'date' => $date,
            'status' => 'hadir',
            'checkin_time' => '07:45:00',
            'checkout_time' => '16:15:00',
        ]);

        $journal = Journal::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spkl->id,
            'date' => $date,
            'activity_description' => 'Menyelesaikan modul praktik industri.',
            'status' => $journalStatus,
        ]);

        if ($journalStatus === 'approved' && $teacherApprover) {
            JournalApproval::create([
                'journal_id' => $journal->id,
                'approver_id' => $teacherApprover->id,
                'role_level' => 'guru-pembimbing',
                'status' => 'approved',
                'created_at' => Carbon::parse($date.' 17:00:00'),
            ]);
        }
    }

    public function test_compliance_analytics_respects_effective_company_start_date_and_teacher_activity(): void
    {
        $service = app(AdminComplianceAnalyticsService::class);

        $data = $service->getAnalytics($this->school->id, [
            'pkl_period_id' => $this->period->id,
            'range_preset' => 'custom',
            'start_date' => '2026-11-23',
            'end_date' => '2026-11-27',
        ]);

        $classes = $data['classes']->keyBy('class_name');

        // XII RPL 1 (mulai 23 Nov): 5 hari wajib, semua hadir + jurnal
        $rpl1 = $classes->get('XII RPL 1');
        $this->assertNotNull($rpl1);
        $this->assertSame(5, $rpl1['effective_work_days']);
        $this->assertEquals(100.0, $rpl1['compliance_score']);
        $this->assertSame('patuh', $rpl1['tier']);

        // XII RPL 2 (mulai efektif perusahaan 25 Nov): hanya 3 hari wajib efektif, hadir 3/3 = 100%
        $rpl2 = $classes->get('XII RPL 2');
        $this->assertNotNull($rpl2);
        $this->assertSame(3, $rpl2['effective_work_days']);
        $this->assertEquals(100.0, $rpl2['attendance_rate']);
        $this->assertEquals(100.0, $rpl2['compliance_score']);

        // XII RPL 3 (mulai 23 Nov, hadir 1 dari 5 hari): 4 alfa -> skor rendah
        $rpl3 = $classes->get('XII RPL 3');
        $this->assertNotNull($rpl3);
        $this->assertSame(5, $rpl3['effective_work_days']);
        $this->assertSame(4, $rpl3['alfa_count']);
        $this->assertEquals(20.0, $rpl3['attendance_rate']);
        $this->assertSame('perlu_perhatian', $rpl3['tier']);

        // XII RPL 4 (perusahaan belum mulai): tidak dihukum alfa, status not_started
        $rpl4 = $classes->get('XII RPL 4');
        $this->assertNotNull($rpl4);
        $this->assertSame(0, $rpl4['effective_work_days']);
        $this->assertNull($rpl4['compliance_score']);
        $this->assertSame('not_started', $rpl4['tier']);

        // Evaluasi Guru Pembimbing
        $teachers = $data['all_teachers']->keyBy('teacher_name');

        $tPatuh = $teachers->get('Guru Patuh');
        $this->assertSame('patuh', $tPatuh['status']);
        $this->assertSame(8, $tPatuh['reviewed_journals_window']);
        $this->assertSame(0, $tPatuh['pending_journals']);
        $this->assertEquals(100.0, $tPatuh['supervision_rate']);

        $tPasif = $teachers->get('Guru Pasif');
        $this->assertSame('pasif', $tPasif['status']);
        $this->assertSame(1, $tPasif['pending_journals']);
        $this->assertSame(0, $tPasif['reviewed_journals_window']);
        $this->assertSame(3, $tPasif['escalations_count']);
        $this->assertNotEmpty($tPasif['passivity_reasons']);

        $tIdle = $teachers->get('Guru Belum Aktif');
        $this->assertSame('belum_aktif', $tIdle['status']);
        $this->assertNull($tIdle['score']);
    }

    public function test_admin_can_view_compliance_analytics_page_and_export_csv(): void
    {
        $this->actingAs($this->adminUser);

        $response = $this->get(route('adminsekolah.compliance-analytics', [
            'pkl_period_id' => $this->period->id,
            'range_preset' => 'custom',
            'start_date' => '2026-11-23',
            'end_date' => '2026-11-27',
        ]));

        $response->assertOk()
            ->assertSee('Analitik Kepatuhan Kelas')
            ->assertSee('XII RPL 1')
            ->assertSee('XII RPL 2')
            ->assertSee('XII RPL 3')
            ->assertSee('Guru Patuh')
            ->assertSee('Guru Pasif')
            ->assertSee('PT Mulai Rabu');

        foreach (['classes', 'teachers', 'companies'] as $scope) {
            $exportResponse = $this->get(route('adminsekolah.compliance-analytics.export', [
                'scope' => $scope,
                'pkl_period_id' => $this->period->id,
                'range_preset' => 'custom',
                'start_date' => '2026-11-23',
                'end_date' => '2026-11-27',
            ]));

            $exportResponse->assertOk();
            $this->assertStringContainsString('text/csv', (string) $exportResponse->headers->get('Content-Type'));
        }

        $pdfResponse = $this->get(route('adminsekolah.compliance-analytics.pdf', [
            'pkl_period_id' => $this->period->id,
            'range_preset' => 'custom',
            'start_date' => '2026-11-23',
            'end_date' => '2026-11-27',
        ]));

        $pdfResponse->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResponse->headers->get('Content-Type'));
    }

    public function test_non_admin_cannot_access_admin_compliance_analytics(): void
    {
        $this->actingAs($this->teacherCompliant->user);

        $this->get(route('adminsekolah.compliance-analytics'))
            ->assertForbidden();
    }

    public function test_multi_tenant_isolation_excludes_other_school_data(): void
    {
        $otherSchool = School::create([
            'npsn' => '99887766',
            'name' => 'SMK Sekolah Lain',
            'address' => 'Surabaya',
            'phone' => '031-11223344',
            'email' => 'lain@test.sch.id',
            'is_active' => true,
        ]);
        $otherMajor = Major::create([
            'school_id' => $otherSchool->id,
            'code' => 'TKJ',
            'name' => 'TKJ Lain',
        ]);
        SchoolClass::create([
            'school_id' => $otherSchool->id,
            'major_id' => $otherMajor->id,
            'name' => 'XII TKJ RAHASIA',
            'grade_level' => 'XII',
            'academic_year' => '2026/2027',
        ]);

        $this->actingAs($this->adminUser);

        $this->get(route('adminsekolah.compliance-analytics'))
            ->assertOk()
            ->assertDontSee('XII TKJ RAHASIA');
    }

    public function test_major_head_and_wakasek_without_guidance_load_are_excluded_even_with_past_activity(): void
    {
        $kajurBebas = $this->makeTeacher('Kajur Tanpa Bimbingan', 'kajur.bebas@analitik.sch.id', '19800199');
        $this->classCompliantA->major->update(['head_teacher_id' => $kajurBebas->id]);

        // Siswa sudah dipindah ke Guru Patuh, namun Kajur sebelumnya sempat mereview jurnal & melakukan kunjungan supervisi (0/0 target)
        $spklReassigned = $this->makePlacement('Siswa Pindahan Kajur', '199', $this->classCompliantA, $this->companyEarly, $this->teacherCompliant);
        $this->recordPresentAndJournal($spklReassigned, '2026-11-23', 'approved', $kajurBebas->user);
        SupervisionVisit::create([
            'school_id' => $this->school->id,
            'pkl_period_id' => $this->period->id,
            'teacher_id' => $kajurBebas->id,
            'company_id' => $this->companyEarly->id,
            'visit_date' => '2026-11-24',
            'stage' => 'monitoring_1',
            'student_progress_summary' => 'Kunjungan selesai',
            'company_feedback' => 'Baik.',
        ]);

        // Wakasek tanpa bimbingan juga dikecualikan
        $wakasekBebas = $this->makeTeacher('Wakasek Tanpa Bimbingan', 'wakasek.bebas@analitik.sch.id', '19800197');
        $wakasekBebas->update(['is_wakasek' => true]);

        // Kajur & Wakasek yang masih memegang siswa tetap tampil agar tidak jadi blind spot
        $majorDua = Major::create([
            'school_id' => $this->school->id,
            'code' => 'TKJ',
            'name' => 'Teknik Komputer dan Jaringan',
        ]);
        $kajurAktif = $this->makeTeacher('Kajur Masih Membimbing', 'kajur.aktif@analitik.sch.id', '19800198');
        $majorDua->update(['head_teacher_id' => $kajurAktif->id]);
        $this->makePlacement('Siswa Kajur Aktif', '198', $this->classCompliantA, $this->companyEarly, $kajurAktif);

        $wakasekAktif = $this->makeTeacher('Wakasek Masih Membimbing', 'wakasek.aktif@analitik.sch.id', '19800196');
        $wakasekAktif->update(['is_wakasek' => true]);
        $this->makePlacement('Siswa Wakasek Aktif', '196', $this->classCompliantA, $this->companyEarly, $wakasekAktif);

        $service = app(AdminComplianceAnalyticsService::class);
        $data = $service->getAnalytics($this->school->id, [
            'pkl_period_id' => $this->period->id,
            'range_preset' => 'custom',
            'start_date' => '2026-11-23',
            'end_date' => '2026-11-27',
        ]);

        $teacherNames = $data['all_teachers']->pluck('teacher_name')->all();

        $this->assertNotContains('Kajur Tanpa Bimbingan', $teacherNames);
        $this->assertNotContains('Wakasek Tanpa Bimbingan', $teacherNames);
        $this->assertContains('Kajur Masih Membimbing', $teacherNames);
        $this->assertContains('Wakasek Masih Membimbing', $teacherNames);
    }

    public function test_admin_can_assign_and_update_wakasek_position_on_teacher(): void
    {
        $this->actingAs($this->adminUser);

        $this->post(route('adminsekolah.teachers.store'), [
            'name' => 'Wakasek Baru',
            'email' => 'wakasek.baru@analitik.sch.id',
            'nip' => '19850101',
            'is_wakasek' => '1',
        ])->assertRedirect();

        $teacher = Teacher::whereHas('user', fn ($q) => $q->where('email', 'wakasek.baru@analitik.sch.id'))->firstOrFail();
        $this->assertTrue($teacher->is_wakasek);

        $this->put(route('adminsekolah.teachers.update', $teacher), [
            'name' => 'Wakasek Baru',
            'email' => 'wakasek.baru@analitik.sch.id',
            'nip' => '19850101',
        ])->assertRedirect();

        $this->assertFalse($teacher->fresh()->is_wakasek);
    }

    public function test_admin_can_export_student_recap_and_daily_history_breakdown_pdf(): void
    {
        $spklRpl1 = StudentPkl::whereHas('student.class', fn ($q) => $q->where('name', 'XII RPL 1'))->firstOrFail();

        // Tambahkan siswa ke-3 pada perusahaan yang sama (PT Mulai Senin) agar menguji grup 3 baris (top, mid, bot)
        $spklExtraSameCompany = $this->makePlacement(
            'Zaki Pratama',
            '199',
            $this->classCompliantA,
            $this->companyEarly,
            $this->teacherCompliant
        );
        $this->recordPresentAndJournal($spklExtraSameCompany, '2026-11-23', 'approved', $this->teacherCompliant->user);

        // Ubah 27 Nov pada spklRpl1 jadi sakit untuk uji rekap izin/sakit
        Attendance::where('student_pkl_id', $spklRpl1->id)
            ->whereDate('date', '2026-11-27')
            ->update([
                'status' => 'sakit',
                'checkin_time' => null,
                'checkout_time' => null,
                'checkout_notes' => 'Surat istirahat puskesmas.',
            ]);
        Journal::where('student_pkl_id', $spklRpl1->id)
            ->whereDate('date', '2026-11-27')
            ->delete();

        $service = app(AdminComplianceAnalyticsService::class);
        $recap = $service->getStudentRecapAndHistoryPdfData($this->school->id, [
            'pkl_period_id' => $this->period->id,
            'range_preset' => 'custom',
            'start_date' => '2026-11-23',
            'end_date' => '2026-11-27',
        ]);

        // Pastikan seluruh siswa pada perusahaan yang sama dikelompokkan berurutan (tidak acak/terserak)
        $companySequence = $recap['students']->pluck('company_name')->all();
        $this->assertSame([
            'PT Belum Mulai',
            'PT Mulai Rabu',
            'PT Mulai Senin',
            'PT Mulai Senin',
            'PT Mulai Senin',
        ], $companySequence);

        $earlyGroup = $recap['students']->where('company_name', 'PT Mulai Senin')->values();
        $this->assertCount(3, $earlyGroup);
        $this->assertSame(3, $earlyGroup[0]['company_group_size']);
        $this->assertTrue($earlyGroup[0]['is_company_group_first']);
        $this->assertFalse($earlyGroup[0]['is_company_group_last']);
        $this->assertFalse($earlyGroup[1]['is_company_group_first']);
        $this->assertFalse($earlyGroup[1]['is_company_group_last']);
        $this->assertFalse($earlyGroup[2]['is_company_group_first']);
        $this->assertTrue($earlyGroup[2]['is_company_group_last']);

        $studentRow = $recap['students']->firstWhere('spkl_id', $spklRpl1->id);
        $this->assertNotNull($studentRow);
        $this->assertSame(4, $studentRow['checkin_count']);
        $this->assertSame(4, $studentRow['checkout_count']);
        $this->assertSame(1, $studentRow['izin_sakit_count']);
        $this->assertSame(4, $studentRow['journal_count']);
        $this->assertCount(5, $studentRow['history_rows']);

        // Pastikan HTML laporan merender merge sel perusahaan (top, mid, bot) dan nama perusahaan hanya 1x di tabel ringkasan
        $renderedHtml = view('reports.compliance_student_recap_pdf', [
            'school' => $this->school,
            'recap' => $recap,
            'majorLabel' => 'Semua Jurusan',
            'teacherStatusLabel' => 'Semua Status Guru',
            'generatedAt' => now(),
            'generatedBy' => $this->adminUser->name,
            'kepsekName' => 'Kepala Sekolah',
            'kepsekNip' => '-',
            'systemName' => 'VokaTrack',
            'nadirLogoPath' => null,
        ])->render();

        $summarySectionHtml = explode('BAGIAN 2: BREAKDOWN LENGKAP HISTORI PER SISWA', $renderedHtml)[0];
        $this->assertSame(1, substr_count($summarySectionHtml, '>PT Mulai Senin<'));
        $this->assertStringContainsString('3 Siswa', $summarySectionHtml);
        $this->assertStringContainsString('company-cell-top', $summarySectionHtml);
        $this->assertStringContainsString('company-cell-mid', $summarySectionHtml);
        $this->assertStringContainsString('company-cell-bot', $summarySectionHtml);

        // Simulasikan unduh di pagi hari (08:30, sebelum batas alfa 11:00) -> siswa yang belum check-in hari ini TETAP masuk breakdown sebagai "Belum Absen"
        Carbon::setTestNow(Carbon::parse('2026-11-27 08:30:00'));
        $morningRecap = $service->getStudentRecapAndHistoryPdfData($this->school->id, [
            'pkl_period_id' => $this->period->id,
            'range_preset' => 'custom',
            'start_date' => '2026-11-23',
            'end_date' => '2026-11-27',
        ]);
        $zakiMorning = $morningRecap['students']->firstWhere('spkl_id', $spklExtraSameCompany->id);
        $this->assertNotNull($zakiMorning);
        $this->assertSame(1, $zakiMorning['belum_absen_count']);
        $todayHistoryRow = collect($zakiMorning['history_rows'])->firstWhere('date_str', '2026-11-27');
        $this->assertNotNull($todayHistoryRow);
        $this->assertSame('Belum Absen', $todayHistoryRow['status_label']);
        $this->assertSame('Belum Masuk', $todayHistoryRow['checkin_time']);
        Carbon::setTestNow(Carbon::parse('2026-11-27 14:00:00'));

        // Pastikan halaman analitik menampilkan menu PDF Rekap & Histori Lengkap Siswa
        $this->actingAs($this->adminUser)
            ->get(route('adminsekolah.compliance-analytics'))
            ->assertOk()
            ->assertSee('Rekap &amp; Histori Lengkap Siswa (PDF)', false);

        // Unduh file PDF Rekap & Breakdown Histori Per Siswa (tanpa filter jurusan -> Semua_Jurusan + Periode)
        $pdfRes = $this->actingAs($this->adminUser)->get(route('adminsekolah.compliance-analytics.student-recap-pdf', [
            'pkl_period_id' => $this->period->id,
            'range_preset' => 'custom',
            'start_date' => '2026-11-23',
            'end_date' => '2026-11-27',
        ]));

        $pdfRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('Content-Type'));
        $this->assertStringContainsString(
            'Rekap_Histori_Lengkap_Siswa_PKL_Semua_Jurusan_',
            (string) $pdfRes->headers->get('Content-Disposition')
        );
        $this->assertStringContainsString(
            '2026-11-23_sd_2026-11-27.pdf',
            (string) $pdfRes->headers->get('Content-Disposition')
        );

        // Unduh file PDF dengan filter Jurusan spesifik -> nama file memuat Jurusan beserta Periode PKL & rentang tanggal data
        $pdfMajorRes = $this->actingAs($this->adminUser)->get(route('adminsekolah.compliance-analytics.student-recap-pdf', [
            'pkl_period_id' => $this->period->id,
            'major_id' => $this->majorRpl->id,
            'range_preset' => 'custom',
            'start_date' => '2026-11-23',
            'end_date' => '2026-11-27',
        ]));

        $pdfMajorRes->assertOk();
        $majorDisposition = (string) $pdfMajorRes->headers->get('Content-Disposition');
        $this->assertStringContainsString('Jurusan_RPL-', $majorDisposition);
        $this->assertStringContainsString('2026-11-23_sd_2026-11-27.pdf', $majorDisposition);

        // Non-admin tidak boleh mengunduh laporan PDF ini
        $this->actingAs($this->teacherCompliant->user)
            ->get(route('adminsekolah.compliance-analytics.student-recap-pdf'))
            ->assertForbidden();
    }

    public function test_teacher_with_unstarted_students_and_zero_window_actions_is_marked_belum_aktif(): void
    {
        $teacherOutOfWindow = $this->makeTeacher('Guru Riwayat Lama', 'guru.lama@analitik.sch.id', '19800201');
        $teacherProcessedReq = $this->makeTeacher('Guru Izin Lama', 'guru.izin@analitik.sch.id', '19800202');

        $spklOutOfWindow = $this->makePlacement('Siswa Belum Mulai A', '201', $this->classNotStartedC, $this->companyNotStarted, $teacherOutOfWindow);
        $spklProcessedReq = $this->makePlacement('Siswa Belum Mulai B', '202', $this->classNotStartedC, $this->companyNotStarted, $teacherProcessedReq);

        // Review jurnal terjadi di luar rentang evaluasi (2026-11-23 s.d. 2026-11-27)
        $this->recordPresentAndJournal($spklOutOfWindow, '2026-11-10', 'approved', $teacherOutOfWindow->user);

        // Permohonan izin sudah diproses (bukan pending), sementara siswa belum mulai PKL
        AttendanceRequest::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklProcessedReq->id,
            'type' => 'izin',
            'start_date' => '2026-11-12',
            'end_date' => '2026-11-12',
            'reason' => 'Keperluan keluarga',
            'status' => 'approved',
        ]);

        $service = app(AdminComplianceAnalyticsService::class);
        $data = $service->getAnalytics($this->school->id, [
            'pkl_period_id' => $this->period->id,
            'range_preset' => 'custom',
            'start_date' => '2026-11-23',
            'end_date' => '2026-11-27',
        ]);

        $teachers = $data['all_teachers']->keyBy('teacher_name');

        $tLama = $teachers->get('Guru Riwayat Lama');
        $this->assertNotNull($tLama);
        $this->assertSame(0, $tLama['started_students_count']);
        $this->assertSame(0, $tLama['reviewed_journals_window']);
        $this->assertNull($tLama['journal_review_rate']);
        $this->assertSame('belum_aktif', $tLama['status']);
        $this->assertNull($tLama['score']);

        $tIzin = $teachers->get('Guru Izin Lama');
        $this->assertNotNull($tIzin);
        $this->assertSame(0, $tIzin['started_students_count']);
        $this->assertSame(0, $tIzin['reviewed_journals_window']);
        $this->assertNull($tIzin['journal_review_rate']);
        $this->assertSame('belum_aktif', $tIzin['status']);
        $this->assertNull($tIzin['score']);
    }
}
