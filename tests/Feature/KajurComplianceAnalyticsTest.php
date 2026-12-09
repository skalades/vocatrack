<?php

namespace Tests\Feature;

use App\Models\Attendance;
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
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KajurComplianceAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected School $school;

    protected PklPeriod $period;

    protected Major $majorRpl;

    protected Major $majorAkl;

    protected SchoolClass $classRpl;

    protected SchoolClass $classAkl;

    protected Teacher $kajurRpl;

    protected Teacher $kajurAkl;

    protected Teacher $teacherRpl;

    protected Teacher $teacherAkl;

    protected Teacher $teacherCrossMajor;

    protected Company $companyRpl;

    protected Company $companyAkl;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-11-27 14:00:00'));

        $this->school = School::create([
            'npsn' => '20269911',
            'name' => 'SMK Negeri Kajur Analitik',
            'address' => 'Jl. Vokasi No. 12',
            'phone' => '022-77889900',
            'email' => 'kajur-analitik@test.sch.id',
            'is_active' => true,
        ]);

        $this->kajurRpl = $this->makeTeacher('Kajur RPL Budi', 'kajur.rpl@test.sch.id', '19810001');
        $this->kajurAkl = $this->makeTeacher('Kajur AKL Siti', 'kajur.akl@test.sch.id', '19810002');
        $this->teacherRpl = $this->makeTeacher('Guru Pembimbing RPL', 'guru.rpl@test.sch.id', '19820001');
        $this->teacherAkl = $this->makeTeacher('Guru Pembimbing AKL Rahasia', 'guru.akl@test.sch.id', '19820002');
        $this->teacherCrossMajor = $this->makeTeacher('Guru Lintas Jurusan', 'guru.lintas@test.sch.id', '19820003');

        $this->majorRpl = Major::create([
            'school_id' => $this->school->id,
            'code' => 'RPL',
            'name' => 'Rekayasa Perangkat Lunak',
            'head_teacher_id' => $this->kajurRpl->id,
        ]);

        $this->majorAkl = Major::create([
            'school_id' => $this->school->id,
            'code' => 'AKL',
            'name' => 'Akuntansi dan Keuangan Lembaga',
            'head_teacher_id' => $this->kajurAkl->id,
        ]);

        $this->teacherRpl->majors()->sync([$this->majorRpl->id]);
        $this->teacherAkl->majors()->sync([$this->majorAkl->id]);

        $this->classRpl = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $this->majorRpl->id,
            'name' => 'XII RPL UNGGUL',
            'grade_level' => 'XII',
            'academic_year' => '2026/2027',
        ]);

        $this->classAkl = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $this->majorAkl->id,
            'name' => 'XII AKL PRIVAT',
            'grade_level' => 'XII',
            'academic_year' => '2026/2027',
        ]);

        $this->companyRpl = Company::create([
            'school_id' => $this->school->id,
            'created_by_user_id' => $this->kajurRpl->user_id,
            'name' => 'PT Tech Studio RPL',
            'address' => 'Bandung',
            'contact_person' => 'CTO Tech',
            'phone' => '0811001100',
            'work_days' => '5_days',
            'default_start_date' => '2026-11-23',
            'is_pkl_started' => true,
            'requires_industry_approval' => false,
        ]);
        $this->companyRpl->majors()->sync([$this->majorRpl->id]);

        $this->companyAkl = Company::create([
            'school_id' => $this->school->id,
            'created_by_user_id' => $this->kajurAkl->user_id,
            'name' => 'KAP Akuntan Publik AKL',
            'address' => 'Jakarta',
            'contact_person' => 'Partner KAP',
            'phone' => '0822002200',
            'work_days' => '5_days',
            'default_start_date' => '2026-11-23',
            'is_pkl_started' => true,
            'requires_industry_approval' => false,
        ]);
        $this->companyAkl->majors()->sync([$this->majorAkl->id]);

        $this->period = PklPeriod::create([
            'school_id' => $this->school->id,
            'name' => 'PKL 2026/2027',
            'start_date' => '2026-11-01',
            'end_date' => '2027-02-28',
            'is_active' => true,
        ]);

        // Siswa RPL 1 (dibimbing Guru Pembimbing RPL, patuh penuh 5 hari)
        $spklRpl1 = $this->makePlacement('Siswa RPL Andalan', '301', $this->classRpl, $this->companyRpl, $this->teacherRpl);
        foreach (['2026-11-23', '2026-11-24', '2026-11-25', '2026-11-26', '2026-11-27'] as $d) {
            $this->recordPresentAndJournal($spklRpl1, $d, 'approved', $this->teacherRpl->user);
        }

        // Siswa RPL 2 (dibimbing Guru Lintas Jurusan, patuh penuh & semua jurnal RPL sudah disetujui)
        $spklRpl2 = $this->makePlacement('Siswa RPL Lintas', '302', $this->classRpl, $this->companyRpl, $this->teacherCrossMajor);
        foreach (['2026-11-23', '2026-11-24', '2026-11-25', '2026-11-26', '2026-11-27'] as $d) {
            $this->recordPresentAndJournal($spklRpl2, $d, 'approved', $this->teacherCrossMajor->user);
        }

        // Siswa AKL 1 (dibimbing Guru Pembimbing AKL Rahasia)
        $spklAkl1 = $this->makePlacement('Siswa AKL Rahasia', '401', $this->classAkl, $this->companyAkl, $this->teacherAkl);
        $this->recordPresentAndJournal($spklAkl1, '2026-11-23', 'review_guru', null);

        // Siswa AKL 2 (dibimbing Guru Lintas Jurusan, memiliki 3 jurnal pending di AKL yang TIDAK BOLEH bocor ke analitik RPL)
        $spklAkl2 = $this->makePlacement('Siswa AKL Tunggakan', '402', $this->classAkl, $this->companyAkl, $this->teacherCrossMajor);
        foreach (['2026-11-23', '2026-11-24', '2026-11-25'] as $d) {
            $this->recordPresentAndJournal($spklAkl2, $d, 'review_guru', null);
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
            'wa_number' => '0813'.$nip,
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        Profile::create(['user_id' => $user->id, 'gender' => 'L', 'phone' => '0813'.$nip]);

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
            'email' => "siswa{$nisSuffix}@kajur-analitik.sch.id",
            'password' => bcrypt('password'),
            'role' => 'siswa',
            'is_active' => true,
        ]);
        Profile::create(['user_id' => $user->id, 'gender' => 'L']);

        $student = Student::create([
            'user_id' => $user->id,
            'class_id' => $class->id,
            'nis' => '30'.$nisSuffix,
            'nisn' => '0099880'.$nisSuffix,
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
            'activity_description' => 'Praktik kompetensi kejuruan di industri.',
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

    public function test_kajur_views_analytics_strictly_limited_to_their_own_major_on_desktop_and_mobile(): void
    {
        $this->actingAs($this->kajurRpl->user);

        $response = $this->get(route('kajur.compliance-analytics', [
            'pkl_period_id' => $this->period->id,
            'range_preset' => 'custom',
            'start_date' => '2026-11-23',
            'end_date' => '2026-11-27',
        ]));

        $response->assertOk()
            ->assertSee('Analitik Kepatuhan Kelas &amp; Guru Jurusan RPL', false)
            ->assertSee('XII RPL UNGGUL')
            ->assertSee('PT Tech Studio RPL')
            ->assertSee('Guru Pembimbing RPL')
            ->assertSee('Guru Lintas Jurusan')
            ->assertDontSee('XII AKL PRIVAT')
            ->assertDontSee('KAP Akuntan Publik AKL')
            ->assertDontSee('Guru Pembimbing AKL Rahasia')
            ->assertDontSee('Siswa AKL Rahasia')
            ->assertDontSee('Semua Jurusan');

        // Pastikan metrik Guru Lintas Jurusan diisolasi hanya untuk siswa RPL (1 siswa, 0 jurnal pending)
        $analytics = $response->viewData('analytics');
        $crossTeacherRow = collect($analytics['all_teachers'])->firstWhere('teacher_id', $this->teacherCrossMajor->id);
        $this->assertNotNull($crossTeacherRow);
        $this->assertSame(1, $crossTeacherRow['students_count']);
        $this->assertSame(0, $crossTeacherRow['pending_journals']);
        $this->assertSame(5, $crossTeacherRow['reviewed_journals_window']);

        // Verifikasi tampilan Mobile Shell (?view=mobile)
        $mobileResponse = $this->get(route('kajur.compliance-analytics', [
            'view' => 'mobile',
            'pkl_period_id' => $this->period->id,
        ]));

        $mobileResponse->assertOk()
            ->assertSee('data-teacher-shell', false)
            ->assertSee('Analitik Kepatuhan')
            ->assertSee('XII RPL UNGGUL')
            ->assertDontSee('XII AKL PRIVAT');
    }

    public function test_kajur_cannot_bypass_major_restriction_via_url_parameters_or_exports(): void
    {
        $this->actingAs($this->kajurRpl->user);

        // Coba injeksi major_id milik AKL & major_id=all pada halaman utama
        $tamperedPage = $this->get(route('kajur.compliance-analytics', [
            'major_id' => $this->majorAkl->id,
            'headed_major_id' => $this->majorAkl->id,
            'pkl_period_id' => $this->period->id,
            'range_preset' => 'custom',
            'start_date' => '2026-11-23',
            'end_date' => '2026-11-27',
        ]));

        $tamperedPage->assertOk()
            ->assertSee('XII RPL UNGGUL')
            ->assertDontSee('XII AKL PRIVAT')
            ->assertDontSee('KAP Akuntan Publik AKL');

        // Verifikasi ekspor CSV (classes, teachers, companies) tetap terkunci pada RPL
        $csvClasses = $this->get(route('kajur.compliance-analytics.export', [
            'scope' => 'classes',
            'major_id' => 'all',
            'pkl_period_id' => $this->period->id,
            'range_preset' => 'custom',
            'start_date' => '2026-11-23',
            'end_date' => '2026-11-27',
        ]));
        $csvClasses->assertOk();
        $this->assertStringContainsString('Jurusan_RPL-', (string) $csvClasses->headers->get('Content-Disposition'));
        $classesContent = $csvClasses->streamedContent();
        $this->assertStringContainsString('XII RPL UNGGUL', $classesContent);
        $this->assertStringNotContainsString('XII AKL PRIVAT', $classesContent);

        $csvTeachers = $this->get(route('kajur.compliance-analytics.export', [
            'scope' => 'teachers',
            'major_id' => $this->majorAkl->id,
            'pkl_period_id' => $this->period->id,
            'range_preset' => 'custom',
            'start_date' => '2026-11-23',
            'end_date' => '2026-11-27',
        ]));
        $csvTeachers->assertOk();
        $teachersContent = $csvTeachers->streamedContent();
        $this->assertStringContainsString('Guru Pembimbing RPL', $teachersContent);
        $this->assertStringNotContainsString('Guru Pembimbing AKL Rahasia', $teachersContent);

        $csvCompanies = $this->get(route('kajur.compliance-analytics.export', [
            'scope' => 'companies',
            'major_id' => 'all',
            'pkl_period_id' => $this->period->id,
        ]));
        $csvCompanies->assertOk();
        $companiesContent = $csvCompanies->streamedContent();
        $this->assertStringContainsString('PT Tech Studio RPL', $companiesContent);
        $this->assertStringNotContainsString('KAP Akuntan Publik AKL', $companiesContent);

        // Verifikasi ekspor Laporan Eksekutif PDF & Rekap Histori Siswa PDF terkunci pada RPL
        $execPdf = $this->get(route('kajur.compliance-analytics.pdf', [
            'major_id' => 'all',
            'pkl_period_id' => $this->period->id,
            'range_preset' => 'custom',
            'start_date' => '2026-11-23',
            'end_date' => '2026-11-27',
        ]));
        $execPdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $execPdf->headers->get('Content-Type'));
        $this->assertStringContainsString('Jurusan_RPL-', (string) $execPdf->headers->get('Content-Disposition'));

        $recapPdf = $this->get(route('kajur.compliance-analytics.student-recap-pdf', [
            'major_id' => $this->majorAkl->id,
            'teacher_status' => 'patuh',
            'pkl_period_id' => $this->period->id,
            'range_preset' => 'custom',
            'start_date' => '2026-11-23',
            'end_date' => '2026-11-27',
        ]));
        $recapPdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $recapPdf->headers->get('Content-Type'));
        $this->assertStringContainsString('Jurusan_RPL-', (string) $recapPdf->headers->get('Content-Disposition'));
    }

    public function test_regular_teacher_cannot_access_kajur_compliance_analytics(): void
    {
        $this->actingAs($this->teacherRpl->user);

        $this->get(route('kajur.compliance-analytics'))->assertForbidden();
        $this->get(route('kajur.compliance-analytics.export'))->assertForbidden();
        $this->get(route('kajur.compliance-analytics.pdf'))->assertForbidden();
        $this->get(route('kajur.compliance-analytics.student-recap-pdf'))->assertForbidden();
    }

    public function test_kajur_heading_multiple_majors_can_switch_only_between_headed_majors(): void
    {
        $majorTkj = Major::create([
            'school_id' => $this->school->id,
            'code' => 'TKJ',
            'name' => 'Teknik Komputer dan Jaringan',
            'head_teacher_id' => $this->kajurRpl->id,
        ]);

        SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $majorTkj->id,
            'name' => 'XII TKJ JARINGAN',
            'grade_level' => 'XII',
            'academic_year' => '2026/2027',
        ]);

        $this->actingAs($this->kajurRpl->user);

        // Beralih ke jurusan kedua yang memang dipimpinnya (TKJ)
        $this->get(route('kajur.compliance-analytics', ['headed_major_id' => $majorTkj->id]))
            ->assertOk()
            ->assertSee('XII TKJ JARINGAN')
            ->assertDontSee('XII RPL UNGGUL')
            ->assertDontSee('XII AKL PRIVAT');
    }
}
