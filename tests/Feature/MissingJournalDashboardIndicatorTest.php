<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Company;
use App\Models\Journal;
use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentPkl;
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MissingJournalDashboardIndicatorTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $kajurUser;

    private Teacher $kajurTeacher;

    private User $teacherUser;

    private Teacher $teacher;

    private Major $majorRpl;

    private Major $majorTkj;

    private SchoolClass $classRpl;

    private SchoolClass $classTkj;

    private Company $company;

    private PklPeriod $period;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::create([
            'npsn' => '20269988',
            'name' => 'SMK Negeri Uji Jurnal',
            'address' => 'Jl. Industri No. 1',
            'phone' => '021-888999',
            'email' => 'info@smkujijurnal.sch.id',
            'is_active' => true,
        ]);

        $this->kajurUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Pak Kajur RPL',
            'email' => 'kajur.rpl@smkujijurnal.sch.id',
            'password' => bcrypt('password123'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        $this->kajurTeacher = Teacher::create([
            'user_id' => $this->kajurUser->id,
            'nip' => '198001012005011011',
        ]);

        $this->teacherUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Bu Guru Pembimbing',
            'email' => 'guru.rpl@smkujijurnal.sch.id',
            'password' => bcrypt('password123'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        $this->teacher = Teacher::create([
            'user_id' => $this->teacherUser->id,
            'nip' => '198505052010012022',
        ]);

        $this->majorRpl = Major::create([
            'school_id' => $this->school->id,
            'head_teacher_id' => $this->kajurTeacher->id,
            'code' => 'RPL',
            'name' => 'Rekayasa Perangkat Lunak',
        ]);

        $this->majorTkj = Major::create([
            'school_id' => $this->school->id,
            'head_teacher_id' => null,
            'code' => 'TKJ',
            'name' => 'Teknik Komputer dan Jaringan',
        ]);

        $this->classRpl = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $this->majorRpl->id,
            'name' => 'XII RPL 1',
            'academic_year' => '2026/2027',
            'grade_level' => 'XII',
        ]);

        $this->classTkj = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $this->majorTkj->id,
            'name' => 'XII TKJ 1',
            'academic_year' => '2026/2027',
            'grade_level' => 'XII',
        ]);

        $this->company = Company::create([
            'school_id' => $this->school->id,
            'name' => 'PT Nusantara Digital',
            'address' => 'Jl. Raya Teknologi No. 88',
            'contact_person' => 'Budi HRD',
            'phone' => '081234567890',
            'is_pkl_started' => true,
        ]);

        $this->period = PklPeriod::create([
            'school_id' => $this->school->id,
            'name' => 'PKL 2026/2027',
            'academic_year' => '2026/2027',
            'start_date' => Carbon::today()->subMonth()->toDateString(),
            'end_date' => Carbon::today()->addMonths(3)->toDateString(),
            'is_active' => true,
        ]);
    }

    private function createPlacement(string $name, SchoolClass $class, Teacher $teacher, string $nisn): StudentPkl
    {
        $studentUser = User::create([
            'school_id' => $this->school->id,
            'name' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)).'.'.$nisn.'@student.test',
            'password' => bcrypt('password123'),
            'role' => 'siswa',
            'is_active' => true,
        ]);

        $student = Student::create([
            'school_id' => $this->school->id,
            'user_id' => $studentUser->id,
            'class_id' => $class->id,
            'nis' => $nisn,
            'nisn' => $nisn,
        ]);

        return StudentPkl::create([
            'school_id' => $this->school->id,
            'student_id' => $student->id,
            'company_id' => $this->company->id,
            'teacher_id' => $teacher->id,
            'pkl_period_id' => $this->period->id,
            'start_date' => Carbon::today()->subDays(10)->toDateString(),
            'end_date' => Carbon::today()->addDays(60)->toDateString(),
            'status' => 'active',
        ]);
    }

    public function test_teacher_and_kajur_dashboards_show_accurate_missing_journal_indicator_on_desktop_and_mobile(): void
    {
        $today = Carbon::today()->toDateString();

        // 1. Hadir + sudah pulang + BELUM isi jurnal -> harus muncul pertama (prioritas tinggi)
        $spklCheckedOutMissing = $this->createPlacement('Andi Belum Jurnal', $this->classRpl, $this->teacher, '1000000001');
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklCheckedOutMissing->id,
            'date' => $today,
            'status' => 'hadir',
            'checkin_time' => '07:45:00',
            'checkout_time' => '16:30:00',
        ]);

        // 2. Dinas luar + baru draft jurnal -> masih dihitung BELUM kirim (dengan badge Draft)
        $spklDraftOnly = $this->createPlacement('Bima Masih Draft', $this->classRpl, $this->teacher, '1000000002');
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklDraftOnly->id,
            'date' => $today,
            'status' => 'dinas_luar',
            'checkin_time' => '08:05:00',
        ]);
        Journal::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklDraftOnly->id,
            'date' => $today,
            'activity_description' => 'Draft catatan kegiatan sementara',
            'status' => 'draft',
        ]);

        // 3. Terlambat + SUDAH kirim jurnal -> TIDAK muncul di daftar belum isi
        $spklSubmitted = $this->createPlacement('Citra Sudah Isi', $this->classRpl, $this->teacher, '1000000003');
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklSubmitted->id,
            'date' => $today,
            'status' => 'terlambat',
            'checkin_time' => '08:20:00',
        ]);
        Journal::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklSubmitted->id,
            'date' => $today,
            'activity_description' => 'Membuat modul laporan PKL',
            'status' => 'submitted',
        ]);

        // 4. Sakit hari ini -> TIDAK dihitung wajib isi jurnal
        $spklSick = $this->createPlacement('Dina Sedang Sakit', $this->classRpl, $this->teacher, '1000000004');
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklSick->id,
            'date' => $today,
            'status' => 'sakit',
        ]);

        // 5. Siswa jurusan lain (TKJ) hadir & belum isi jurnal -> tidak boleh bocor ke Kajur RPL atau Guru RPL
        $spklOtherMajor = $this->createPlacement('Eko Jurusan Lain', $this->classTkj, $this->kajurTeacher, '1000000005');
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklOtherMajor->id,
            'date' => $today,
            'status' => 'hadir',
            'checkin_time' => '07:50:00',
        ]);

        // --- A. Dashboard Guru Pembimbing (Desktop) ---
        $guruDesktop = $this->actingAs($this->teacherUser)->get(route('guru.dashboard'));
        $guruDesktop->assertOk();
        $guruDesktop->assertViewHas('missingJournalToday', function (array $summary) {
            return $summary['present_count'] === 3
                && $summary['filled_count'] === 1
                && $summary['missing_count'] === 2
                && $summary['draft_count'] === 1
                && $summary['missing_students']->first()['student_name'] === 'Andi Belum Jurnal'
                && $summary['missing_students']->first()['has_checked_out'] === true;
        });
        $guruDesktop->assertSee('Belum Isi Jurnal Hari Ini');
        $guruDesktop->assertSee('2 siswa belum isi jurnal');
        $guruDesktop->assertSee('Andi Belum Jurnal');
        $guruDesktop->assertSee('Pulang 16:30');
        $guruDesktop->assertSee('Bima Masih Draft');
        $guruDesktop->assertSee('Draft');
        $guruDesktop->assertDontSee('Eko Jurusan Lain');

        // --- B. Dashboard Guru Pembimbing (Mobile User-Agent) ---
        $guruMobile = $this->actingAs($this->teacherUser)
            ->get(route('guru.dashboard'), [
                'User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148',
            ]);
        $guruMobile->assertOk();
        $guruMobile->assertSee('belum-isi-jurnal-mobile');
        $guruMobile->assertSee('Andi Belum Jurnal');
        $guruMobile->assertSee('Bima Masih Draft');

        // --- C. Dashboard Kajur RPL (Desktop) ---
        $kajurDesktop = $this->actingAs($this->kajurUser)->get(route('kajur.dashboard'));
        $kajurDesktop->assertOk();
        $kajurDesktop->assertViewHas('missingJournalToday', function (array $summary) {
            return $summary['present_count'] === 3
                && $summary['filled_count'] === 1
                && $summary['missing_count'] === 2;
        });
        $kajurDesktop->assertSee('2 Siswa Jurusan Belum Isi Jurnal Hari Ini');
        $kajurDesktop->assertSee('Andi Belum Jurnal');
        $kajurDesktop->assertSee('Bima Masih Draft');
        $kajurDesktop->assertSee('Bu Guru Pembimbing');
        $kajurDesktop->assertDontSee('Eko Jurusan Lain');
        $kajurDesktop->assertDontSee('Dina Sedang Sakit');

        // --- D. Dashboard Kajur RPL (Mobile User-Agent) ---
        $kajurMobile = $this->actingAs($this->kajurUser)
            ->get(route('kajur.dashboard'), [
                'User-Agent' => 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Chrome/120.0.0.0 Mobile Safari/537.36',
            ]);
        $kajurMobile->assertOk();
        $kajurMobile->assertSee('belum-isi-jurnal-mobile');
        $kajurMobile->assertSee('Andi Belum Jurnal');
        $kajurMobile->assertSee('Bima Masih Draft');
        $kajurMobile->assertDontSee('Eko Jurusan Lain');
    }

    public function test_dashboards_show_complete_status_when_all_present_students_submitted_journal(): void
    {
        $today = Carbon::today()->toDateString();

        $spkl = $this->createPlacement('Fajar Tertib Jurnal', $this->classRpl, $this->teacher, '1000000010');
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spkl->id,
            'date' => $today,
            'status' => 'hadir',
            'checkin_time' => '07:55:00',
        ]);
        Journal::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spkl->id,
            'date' => $today,
            'activity_description' => 'Menyelesaikan instalasi server produksi',
            'status' => 'approved',
        ]);

        $guruResponse = $this->actingAs($this->teacherUser)->get(route('guru.dashboard'));
        $guruResponse->assertOk();
        $guruResponse->assertViewHas('missingJournalToday', function (array $summary) {
            return $summary['present_count'] === 1
                && $summary['filled_count'] === 1
                && $summary['missing_count'] === 0
                && $summary['completion_pct'] === 100;
        });
        $guruResponse->assertSee('Lengkap 100%');
        $guruResponse->assertDontSee('siswa belum isi jurnal');

        $kajurResponse = $this->actingAs($this->kajurUser)->get(route('kajur.dashboard'));
        $kajurResponse->assertOk();
        $kajurResponse->assertSee('Lengkap 100%');
        $kajurResponse->assertDontSee('Siswa Jurusan Belum Isi Jurnal Hari Ini');
    }
}
