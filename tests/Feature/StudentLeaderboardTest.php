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
use App\Services\StudentLeaderboardService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentLeaderboardTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private School $otherSchool;

    private Company $companyA;

    private Company $companyB;

    private User $studentMe;

    private User $peerComplete;

    private User $peerPending;

    private User $peerOtherCompany;

    private User $otherSchoolStudent;

    private StudentPkl $spklMe;

    private StudentPkl $spklPeerComplete;

    private StudentPkl $spklPeerPending;

    private StudentPkl $spklOtherCompany;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::create([
            'name' => 'SMK Negeri 1 Leaderboard',
            'npsn' => '20260801',
            'email' => 'smk1.lb@sch.id',
            'phone' => '021-555111',
            'address' => 'Jl. Prestasi No. 1',
            'is_active' => true,
        ]);

        $this->otherSchool = School::create([
            'name' => 'SMK Negeri 2 Asing',
            'npsn' => '20260802',
            'email' => 'smk2.lb@sch.id',
            'phone' => '021-555222',
            'address' => 'Jl. Lain No. 2',
            'is_active' => true,
        ]);

        $teacherUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Guru Pembimbing LB',
            'email' => 'guru.lb@smk1.sch.id',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        $teacher = Teacher::create([
            'school_id' => $this->school->id,
            'user_id' => $teacherUser->id,
            'nip' => '198801012012011001',
        ]);

        $major = Major::create(['school_id' => $this->school->id, 'name' => 'TKJ', 'code' => 'TKJ']);
        $class = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $major->id,
            'name' => 'XII TKJ 1',
            'grade_level' => 'XII',
            'academic_year' => '2026/2027',
        ]);

        $this->companyA = Company::create([
            'school_id' => $this->school->id,
            'name' => 'PT Alpha Inovasi',
            'address' => 'Bandung',
            'contact_person' => 'Pak Alpha',
            'phone' => '081111111111',
            'work_days' => '5_days',
            'latitude' => -6.9,
            'longitude' => 107.6,
            'radius_meters' => 150,
            'is_pkl_started' => true,
        ]);

        $this->companyB = Company::create([
            'school_id' => $this->school->id,
            'name' => 'PT Beta Solusi',
            'address' => 'Bandung',
            'contact_person' => 'Bu Beta',
            'phone' => '082222222222',
            'work_days' => '5_days',
            'latitude' => -6.91,
            'longitude' => 107.61,
            'radius_meters' => 150,
            'is_pkl_started' => true,
        ]);

        $period = PklPeriod::create([
            'school_id' => $this->school->id,
            'name' => 'PKL 2026/2027',
            'start_date' => Carbon::today()->startOfMonth()->toDateString(),
            'end_date' => Carbon::today()->addMonths(3)->toDateString(),
            'is_active' => true,
        ]);

        [$this->studentMe, $this->spklMe] = $this->createStudentWithPkl($this->school, $class, $this->companyA, $teacher, $period, 'Raka Pratama', 'raka@smk1.sch.id', '1001');
        [$this->peerComplete, $this->spklPeerComplete] = $this->createStudentWithPkl($this->school, $class, $this->companyA, $teacher, $period, 'Siti Rajin', 'siti@smk1.sch.id', '1002');
        [$this->peerPending, $this->spklPeerPending] = $this->createStudentWithPkl($this->school, $class, $this->companyA, $teacher, $period, 'Budi Santai', 'budi@smk1.sch.id', '1003');
        [$this->peerOtherCompany, $this->spklOtherCompany] = $this->createStudentWithPkl($this->school, $class, $this->companyB, $teacher, $period, 'Dina Beda Kantor', 'dina@smk1.sch.id', '1004');

        // Siswa dari sekolah lain (wajib terisolasi)
        $otherMajor = Major::create(['school_id' => $this->otherSchool->id, 'name' => 'RPL', 'code' => 'RPL']);
        $otherClass = SchoolClass::create([
            'school_id' => $this->otherSchool->id,
            'major_id' => $otherMajor->id,
            'name' => 'XII RPL 1',
            'grade_level' => 'XII',
            'academic_year' => '2026/2027',
        ]);
        $otherCompany = Company::create([
            'school_id' => $this->otherSchool->id,
            'name' => 'PT Sekolah Lain',
            'address' => 'Jakarta',
            'contact_person' => 'Pak Lain',
            'phone' => '083333333333',
            'work_days' => '5_days',
            'latitude' => -6.2,
            'longitude' => 106.8,
            'radius_meters' => 150,
            'is_pkl_started' => true,
        ]);
        $otherPeriod = PklPeriod::create([
            'school_id' => $this->otherSchool->id,
            'name' => 'PKL Lain',
            'start_date' => Carbon::today()->startOfMonth()->toDateString(),
            'end_date' => Carbon::today()->addMonths(3)->toDateString(),
            'is_active' => true,
        ]);
        $otherTeacherUser = User::create([
            'school_id' => $this->otherSchool->id,
            'name' => 'Guru Sekolah Asing',
            'email' => 'guru.asing@smk2.sch.id',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        $otherTeacher = Teacher::create([
            'school_id' => $this->otherSchool->id,
            'user_id' => $otherTeacherUser->id,
            'nip' => '198902022013011002',
        ]);
        [$this->otherSchoolStudent] = $this->createStudentWithPkl($this->otherSchool, $otherClass, $otherCompany, $otherTeacher, $otherPeriod, 'Siswa Sekolah Asing', 'asing@smk2.sch.id', '9001');
    }

    private function createStudentWithPkl(
        School $school,
        SchoolClass $class,
        Company $company,
        ?Teacher $teacher,
        PklPeriod $period,
        string $name,
        string $email,
        string $nis
    ): array {
        $user = User::create([
            'school_id' => $school->id,
            'name' => $name,
            'email' => $email,
            'password' => bcrypt('password'),
            'role' => 'siswa',
            'is_active' => true,
        ]);

        $student = Student::create([
            'user_id' => $user->id,
            'class_id' => $class->id,
            'nisn' => '0099'.$nis,
            'nis' => $nis,
        ]);

        $spkl = StudentPkl::create([
            'school_id' => $school->id,
            'student_id' => $student->id,
            'company_id' => $company->id,
            'teacher_id' => $teacher?->id,
            'pkl_period_id' => $period->id,
            'status' => 'active',
            'start_date' => $period->start_date,
            'end_date' => $period->end_date,
        ]);

        return [$user, $spkl];
    }

    public function test_student_can_view_company_peers_daily_status_and_leaderboard_rankings(): void
    {
        // Bekukan ke hari kerja (Rabu) agar pengujian deterministik terhadap jadwal 5 hari kerja
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 10, 0, 0));

        try {
            $today = Carbon::today()->toDateString();

            // Siti Rajin: sudah absen masuk (tepat waktu), sudah absen pulang, dan jurnal approved -> 10 + 5 + 10 + 3 = 28 poin
            Attendance::create([
                'school_id' => $this->school->id,
                'student_pkl_id' => $this->spklPeerComplete->id,
                'date' => $today,
                'status' => 'hadir',
                'checkin_time' => '07:45:00',
                'checkout_time' => '16:05:00',
            ]);
            Journal::create([
                'school_id' => $this->school->id,
                'student_pkl_id' => $this->spklPeerComplete->id,
                'date' => $today,
                'activity_description' => 'Konfigurasi jaringan router kantor.',
                'status' => 'approved',
            ]);

            // Raka Pratama (saya): sudah absen masuk (tepat waktu), belum pulang, belum jurnal -> 10 poin
            Attendance::create([
                'school_id' => $this->school->id,
                'student_pkl_id' => $this->spklMe->id,
                'date' => $today,
                'status' => 'hadir',
                'checkin_time' => '07:50:00',
            ]);

            // Budi Santai: belum absen masuk, belum pulang, belum jurnal -> 0 poin

            // 1. Cek teaser di Beranda Siswa
            $homeRes = $this->actingAs($this->studentMe)->get(route('student.home'));
            $homeRes->assertOk();
            $homeRes->assertSee('Leaderboard & Rekan DU/DI', false);
            $homeRes->assertSee(route('student.leaderboard'), false);
            $homeRes->assertSee('2/3'); // 2 dari 3 teman sudah absen masuk

            // 2. Cek halaman Leaderboard (scope=company) & Tab Rekan Hari Ini
            $res = $this->actingAs($this->studentMe)->get(route('student.leaderboard', ['tab' => 'rekan']));
            $res->assertOk();

            // Menampilkan rekan satu perusahaan (PT Alpha Inovasi)
            $res->assertSee('Siti Rajin');
            $res->assertSee('Budi Santai');
            $res->assertSee('Raka Pratama');
            $res->assertSee('07.45');
            $res->assertSee('16.05');
            $res->assertSee('Lengkap 3/3');
            $res->assertSee('Salin Pengingat');

            // Tidak membocorkan siswa dari perusahaan berbeda (pada mode company) maupun sekolah lain
            $res->assertDontSee('Dina Beda Kantor');
            $res->assertDontSee('Siswa Sekolah Asing');

            // 3. Cek urutan peringkat: Siti Rajin (28 pt) #1, Raka Pratama (10 pt) #2, Budi Santai (0 pt) #3
            $boardRes = $this->actingAs($this->studentMe)->get(route('student.leaderboard', ['tab' => 'leaderboard', 'scope' => 'company']));
            $boardRes->assertOk();
            $boardRes->assertSeeInOrder(['Siti Rajin', 'Raka Pratama', 'Budi Santai']);
            $boardRes->assertSee('28');
            $boardRes->assertSee('#2');

            // 4. Cek scope=school menampilkan siswa beda perusahaan dari sekolah yang sama, tapi tetap mengisolasi sekolah asing
            $schoolRes = $this->actingAs($this->studentMe)->get(route('student.leaderboard', ['tab' => 'leaderboard', 'scope' => 'school']));
            $schoolRes->assertOk();
            $schoolRes->assertSee('Dina Beda Kantor');
            $schoolRes->assertSee('PT Beta Solusi');
            $schoolRes->assertDontSee('Siswa Sekolah Asing');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_draft_and_future_records_do_not_inflate_leaderboard_and_weekend_disables_reminders(): void
    {
        // 1. Pada hari Minggu (non-hari kerja untuk perusahaan 5_days), tidak boleh ada alarm "Salin Pengingat" palsu
        Carbon::setTestNow(Carbon::create(2026, 12, 6, 10, 0, 0)); // Minggu

        try {
            $sundayRes = $this->actingAs($this->studentMe)->get(route('student.leaderboard', ['tab' => 'rekan']));
            $sundayRes->assertOk();
            $sundayRes->assertSee('Libur / Off');
            $sundayRes->assertDontSee('data-reminder-text=', false);
        } finally {
            Carbon::setTestNow();
        }

        // 2. Pada hari kerja: jurnal draft & presensi tanggal masa depan TIDAK dihitung poin
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 10, 0, 0)); // Rabu

        try {
            $today = Carbon::today()->toDateString();
            $tomorrow = Carbon::tomorrow()->toDateString();

            // Budi Santai membuat jurnal DRAFT (bukan submitted) + presensi masa depan -> tetap 0 poin
            Journal::create([
                'school_id' => $this->school->id,
                'student_pkl_id' => $this->spklPeerPending->id,
                'date' => $today,
                'activity_description' => 'Masih draft belum dikirim.',
                'status' => 'draft',
            ]);
            Attendance::create([
                'school_id' => $this->school->id,
                'student_pkl_id' => $this->spklPeerPending->id,
                'date' => $tomorrow,
                'status' => 'hadir',
                'checkin_time' => '07:45:00',
            ]);

            // Raka & Siti sama-sama punya 10 poin (hadir tepat waktu) -> keduanya seri di peringkat #1
            Attendance::create([
                'school_id' => $this->school->id,
                'student_pkl_id' => $this->spklMe->id,
                'date' => $today,
                'status' => 'hadir',
                'checkin_time' => '07:45:00',
            ]);
            Attendance::create([
                'school_id' => $this->school->id,
                'student_pkl_id' => $this->spklPeerComplete->id,
                'date' => $today,
                'status' => 'hadir',
                'checkin_time' => '07:50:00',
            ]);

            $service = app(StudentLeaderboardService::class);
            $board = $service->getLeaderboard($this->spklMe, 'company', 'month');

            $budiEntry = $board['entries']->firstWhere('student_pkl_id', $this->spklPeerPending->id);
            $rakaEntry = $board['entries']->firstWhere('student_pkl_id', $this->spklMe->id);
            $sitiEntry = $board['entries']->firstWhere('student_pkl_id', $this->spklPeerComplete->id);

            $this->assertSame(0, $budiEntry->points);
            $this->assertSame(0, $budiEntry->journal_days);
            $this->assertSame(10, $rakaEntry->points);
            $this->assertSame(10, $sitiEntry->points);
            // Tie-handling: Raka & Siti sama-sama rank #1, Budi rank #3
            $this->assertSame(1, $rakaEntry->rank);
            $this->assertSame(1, $sitiEntry->rank);
            $this->assertSame(3, $budiEntry->rank);
        } finally {
            Carbon::setTestNow();
        }
    }
}
