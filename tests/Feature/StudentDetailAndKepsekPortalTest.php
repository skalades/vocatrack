<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\Company;
use App\Models\IncidentReport;
use App\Models\Journal;
use App\Models\JournalPhoto;
use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentPkl;
use App\Models\Teacher;
use App\Models\User;
use App\Services\SecureFileService;
use App\Services\StudentDetailService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudentDetailAndKepsekPortalTest extends TestCase
{
    use RefreshDatabase;

    private const TINY_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    protected School $school;

    protected School $otherSchool;

    protected Major $majorA;

    protected Major $majorB;

    protected SchoolClass $classA;

    protected SchoolClass $classB;

    protected Company $company;

    protected PklPeriod $period;

    protected User $adminUser;

    protected User $kepsekUser;

    protected User $guruUser;

    protected Teacher $guruTeacher;

    protected User $otherGuruUser;

    protected Teacher $otherGuruTeacher;

    protected User $kajurUser;

    protected Teacher $kajurTeacher;

    protected User $waliKelasUser;

    protected Teacher $waliKelasTeacher;

    protected Student $studentA;

    protected Student $studentB;

    protected Student $otherSchoolStudent;

    protected StudentPkl $spklA;

    protected Attendance $attendanceA;

    protected Journal $journalA;

    protected JournalPhoto $journalPhotoA;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(SecureFileService::DISK);
        Storage::fake(SecureFileService::LEGACY_DISK);

        $this->school = School::create([
            'npsn' => '20260001',
            'name' => 'SMK Negeri 1 VokaTrack',
            'address' => 'Jl. Pendidikan No. 1',
            'phone' => '0262-111222',
            'email' => 'info@smkn1.test',
            'is_active' => true,
        ]);

        $this->otherSchool = School::create([
            'npsn' => '20260002',
            'name' => 'SMK Negeri 2 Lain',
            'address' => 'Jl. Lain No. 2',
            'phone' => '0262-333444',
            'email' => 'info@smkn2.test',
            'is_active' => true,
        ]);

        $this->adminUser = $this->makeUser($this->school->id, 'admin-sekolah', 'admin@smkn1.test', 'Admin SMK');
        $this->kepsekUser = $this->makeUser($this->school->id, 'kepala-sekolah', 'kepsek@smkn1.test', 'Dr. Kepala Sekolah');

        $this->guruUser = $this->makeUser($this->school->id, 'guru-pembimbing', 'guru@smkn1.test', 'Pak Pembimbing');
        $this->guruTeacher = Teacher::create(['user_id' => $this->guruUser->id, 'nip' => '198001012005011001']);

        $this->otherGuruUser = $this->makeUser($this->school->id, 'guru-pembimbing', 'guru2@smkn1.test', 'Bu Guru Lain');
        $this->otherGuruTeacher = Teacher::create(['user_id' => $this->otherGuruUser->id, 'nip' => '198001012005011002']);

        $this->kajurUser = $this->makeUser($this->school->id, 'guru-pembimbing', 'kajur@smkn1.test', 'Pak Kajur RPL');
        $this->kajurTeacher = Teacher::create(['user_id' => $this->kajurUser->id, 'nip' => '198001012005011003']);

        $this->waliKelasUser = $this->makeUser($this->school->id, 'guru-pembimbing', 'walikelas@smkn1.test', 'Bu Wali Kelas');
        $this->waliKelasTeacher = Teacher::create(['user_id' => $this->waliKelasUser->id, 'nip' => '198001012005011004']);

        $this->majorA = Major::create([
            'school_id' => $this->school->id,
            'head_teacher_id' => $this->kajurTeacher->id,
            'name' => 'Rekayasa Perangkat Lunak',
            'code' => 'RPL',
        ]);

        $this->majorB = Major::create([
            'school_id' => $this->school->id,
            'name' => 'Teknik Komputer Jaringan',
            'code' => 'TKJ',
        ]);

        $this->classA = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $this->majorA->id,
            'homeroom_teacher_id' => $this->waliKelasTeacher->id,
            'name' => 'XII RPL 1',
            'academic_year' => '2026/2027',
        ]);

        $this->classB = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $this->majorB->id,
            'name' => 'XII TKJ 1',
            'academic_year' => '2026/2027',
        ]);

        $this->company = Company::create([
            'school_id' => $this->school->id,
            'name' => 'PT Solusi Digital Nusantara',
            'address' => 'Jl. Teknologi No. 99',
            'contact_person' => 'Budi Santoso',
            'phone' => '081234567890',
            'latitude' => -7.216,
            'longitude' => 107.901,
            'radius_meters' => 150,
            'is_pkl_started' => true,
        ]);

        $this->period = PklPeriod::create([
            'school_id' => $this->school->id,
            'name' => 'Periode Genap 2026',
            'start_date' => Carbon::today()->subDays(20)->toDateString(),
            'end_date' => Carbon::today()->addMonths(2)->toDateString(),
            'is_active' => true,
        ]);

        $studentUserA = $this->makeUser($this->school->id, 'siswa', 'andi@smkn1.test', 'Andi Pratama');
        $this->studentA = Student::create([
            'user_id' => $studentUserA->id,
            'class_id' => $this->classA->id,
            'nis' => '26001',
            'nisn' => '0088112233',
        ]);

        $studentUserB = $this->makeUser($this->school->id, 'siswa', 'bima@smkn1.test', 'Bima Saputra');
        $this->studentB = Student::create([
            'user_id' => $studentUserB->id,
            'class_id' => $this->classB->id,
            'nis' => '26002',
            'nisn' => '0088112244',
        ]);

        // Siswa sekolah lain
        $otherMajor = Major::create(['school_id' => $this->otherSchool->id, 'name' => 'Akuntansi', 'code' => 'AKL']);
        $otherClass = SchoolClass::create([
            'school_id' => $this->otherSchool->id,
            'major_id' => $otherMajor->id,
            'name' => 'XII AKL 1',
            'academic_year' => '2026/2027',
        ]);
        $otherStudentUser = $this->makeUser($this->otherSchool->id, 'siswa', 'other@smkn2.test', 'Siswa Sekolah Lain');
        $this->otherSchoolStudent = Student::create([
            'user_id' => $otherStudentUser->id,
            'class_id' => $otherClass->id,
            'nis' => '99001',
            'nisn' => '0099999999',
        ]);

        $this->spklA = StudentPkl::create([
            'school_id' => $this->school->id,
            'student_id' => $this->studentA->id,
            'company_id' => $this->company->id,
            'pkl_period_id' => $this->period->id,
            'teacher_id' => $this->guruTeacher->id,
            'status' => 'active',
        ]);

        StudentPkl::create([
            'school_id' => $this->school->id,
            'student_id' => $this->studentB->id,
            'company_id' => $this->company->id,
            'pkl_period_id' => $this->period->id,
            'teacher_id' => $this->otherGuruTeacher->id,
            'status' => 'active',
        ]);

        // Simpan berkas foto privat simulasi
        Storage::disk(SecureFileService::DISK)->put('attendances/in.png', base64_decode(self::TINY_PNG));
        Storage::disk(SecureFileService::DISK)->put('attendances/out.png', base64_decode(self::TINY_PNG));
        Storage::disk(SecureFileService::DISK)->put('journals/doc1.png', base64_decode(self::TINY_PNG));

        $this->attendanceA = Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spklA->id,
            'date' => Carbon::today()->toDateString(),
            'status' => 'hadir',
            'checkin_time' => '07:55:00',
            'checkin_photo_path' => 'attendances/in.png',
            'checkin_lat' => -7.2161,
            'checkin_lng' => 107.9011,
            'is_within_radius' => true,
            'checkout_time' => '16:10:00',
            'checkout_photo_path' => 'attendances/out.png',
            'checkout_lat' => -7.2162,
            'checkout_lng' => 107.9012,
            'is_checkout_within_radius' => true,
            'checkout_notes' => 'Menyelesaikan modul autentikasi API.',
        ]);

        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spklA->id,
            'date' => Carbon::today()->subDay()->toDateString(),
            'status' => 'alfa',
        ]);

        $this->journalA = Journal::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spklA->id,
            'date' => Carbon::today()->toDateString(),
            'activity_description' => 'Membangun endpoint REST API dan unit test bersama tim backend.',
            'status' => 'approved',
        ]);

        $this->journalPhotoA = JournalPhoto::create([
            'journal_id' => $this->journalA->id,
            'photo_path' => 'journals/doc1.png',
        ]);

        AttendanceRequest::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spklA->id,
            'type' => 'izin',
            'start_date' => Carbon::today()->subDays(5)->toDateString(),
            'end_date' => Carbon::today()->subDays(5)->toDateString(),
            'reason' => 'Mengurus dokumen sekolah.',
            'status' => 'approved',
        ]);

        IncidentReport::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spklA->id,
            'category' => 'administrative',
            'urgency' => 'high',
            'subject' => 'Kendala Akses Jaringan Staging',
            'description' => 'VPN kantor industri belum aktif untuk akun magang.',
            'status' => 'submitted',
        ]);

        Assessment::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spklA->id,
            'score_dudi_discipline' => 90,
            'score_dudi_technical' => 88,
            'score_dudi_initiative' => 92,
            'score_teacher_report' => 86,
            'final_score' => 89.2,
            'notes_dudi' => 'Cepat beradaptasi dan disiplin.',
        ]);
    }

    private function makeUser(int $schoolId, string $role, string $email, string $name): User
    {
        return User::create([
            'school_id' => $schoolId,
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('password123'),
            'role' => $role,
            'is_active' => true,
        ]);
    }

    public function test_all_five_authorized_roles_can_view_complete_student_detail_page(): void
    {
        $routesByActor = [
            ['user' => $this->adminUser, 'route' => route('adminsekolah.students.show', $this->studentA)],
            ['user' => $this->guruUser, 'route' => route('guru.students.show', $this->studentA)],
            ['user' => $this->kajurUser, 'route' => route('kajur.students.show', $this->studentA)],
            ['user' => $this->waliKelasUser, 'route' => route('walikelas.students.show', $this->studentA)],
            ['user' => $this->kepsekUser, 'route' => route('kepsek.students.show', $this->studentA)],
        ];

        foreach ($routesByActor as $entry) {
            $response = $this->actingAs($entry['user'])->get($entry['route']);

            $response->assertOk();
            $response->assertSee('Andi Pratama');
            $response->assertSee('0088112233');
            $response->assertSee('PT Solusi Digital Nusantara');
            $response->assertSee('07:55 WIB');
            $response->assertSee('16:10 WIB');
            $response->assertSee($this->attendanceA->checkin_photo_url, false);
            $response->assertSee($this->attendanceA->checkout_photo_url, false);
            $response->assertSee('Membangun endpoint REST API dan unit test bersama tim backend.');
            $response->assertSee($this->journalPhotoA->photo_url, false);
            $response->assertSee('Kendala Akses Jaringan Staging');
            $response->assertSee('89.2');
        }
    }

    public function test_student_detail_enforces_role_scope_and_tenant_isolation(): void
    {
        // Guru pembimbing lain tidak boleh melihat siswa yang bukan bimbingannya
        $this->actingAs($this->otherGuruUser)
            ->get(route('guru.students.show', $this->studentA))
            ->assertForbidden();

        // Kajur RPL tidak boleh melihat siswa jurusan TKJ
        $this->actingAs($this->kajurUser)
            ->get(route('kajur.students.show', $this->studentB))
            ->assertForbidden();

        // Wali kelas XII RPL 1 tidak boleh melihat siswa XII TKJ 1
        $this->actingAs($this->waliKelasUser)
            ->get(route('walikelas.students.show', $this->studentB))
            ->assertForbidden();

        // Admin & Kepsek tidak boleh melihat siswa dari sekolah lain
        $this->actingAs($this->adminUser)
            ->get(route('adminsekolah.students.show', $this->otherSchoolStudent))
            ->assertForbidden();

        $this->actingAs($this->kepsekUser)
            ->get(route('kepsek.students.show', $this->otherSchoolStudent))
            ->assertForbidden();
    }

    public function test_wali_kelas_can_access_secure_photos_for_homeroom_student_only(): void
    {
        $this->actingAs($this->waliKelasUser)
            ->get($this->attendanceA->checkin_photo_url)
            ->assertOk();

        $this->actingAs($this->waliKelasUser)
            ->get($this->attendanceA->checkout_photo_url)
            ->assertOk();

        $this->actingAs($this->waliKelasUser)
            ->get($this->journalPhotoA->photo_url)
            ->assertOk();

        // Buat presensi dengan foto di kelas lain (XII TKJ 1) -> Wali Kelas XII RPL 1 harus ditolak (403)
        Storage::disk(SecureFileService::DISK)->put('attendances/other-in.png', base64_decode(self::TINY_PNG));
        $spklB = StudentPkl::where('student_id', $this->studentB->id)->firstOrFail();
        $attB = Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklB->id,
            'date' => Carbon::today()->toDateString(),
            'status' => 'hadir',
            'checkin_photo_path' => 'attendances/other-in.png',
        ]);

        $this->actingAs($this->waliKelasUser)
            ->get($attB->checkin_photo_url)
            ->assertForbidden();
    }

    public function test_kepsek_dashboard_directory_and_interactive_rekap_render_rich_insights(): void
    {
        // 1. Dashboard Eksekutif dengan filter dan drill-down
        $dash = $this->actingAs($this->kepsekUser)->get(route('kepsek.dashboard'));
        $dash->assertOk();
        $dash->assertSee('Hadir Hari Ini');
        $dash->assertSee('Perbandingan Performa Per Kompetensi Keahlian');
        $dash->assertSee('Mitra Industri DU/DI Utama');
        $dash->assertSee('PT Solusi Digital Nusantara');
        $dash->assertSee('Kendala Akses Jaringan Staging');
        $dash->assertSee(route('kepsek.students.show', $this->studentA), false);

        // 2. Direktori Siswa Kepsek & filter risiko alfa
        $dir = $this->actingAs($this->kepsekUser)->get(route('kepsek.students', ['risk' => 'alfa']));
        $dir->assertOk();
        $dir->assertSee('Andi Pratama');
        $dir->assertDontSee('Bima Saputra');
        $dir->assertSee(route('kepsek.students.show', $this->studentA), false);

        // 3. Rekap Matriks Interaktif Kepsek
        $rekap = $this->actingAs($this->kepsekUser)->get(route('kepsek.rekap', [
            'class_id' => $this->classA->id,
            'month' => Carbon::today()->format('Y-m'),
        ]));
        $rekap->assertOk();
        $rekap->assertSee('Rata-rata Kehadiran Kelas');
        $rekap->assertSee('Andi Pratama');
        $rekap->assertSee('showAttendanceDetail', false);
    }

    public function test_student_detail_renders_optimized_mobile_shell_for_admin_and_teachers(): void
    {
        $mobileRoutes = [
            ['user' => $this->adminUser, 'route' => route('adminsekolah.students.show', [$this->studentA, 'view' => 'mobile']), 'back' => route('adminsekolah.students')],
            ['user' => $this->guruUser, 'route' => route('guru.students.show', [$this->studentA, 'view' => 'mobile']), 'back' => route('guru.students')],
            ['user' => $this->waliKelasUser, 'route' => route('walikelas.students.show', [$this->studentA, 'view' => 'mobile']), 'back' => route('walikelas.students')],
            ['user' => $this->kajurUser, 'route' => route('kajur.students.show', [$this->studentA, 'view' => 'mobile']), 'back' => route('kajur.students')],
        ];

        foreach ($mobileRoutes as $entry) {
            $response = $this->actingAs($entry['user'])->get($entry['route']);

            $response->assertOk();
            $response->assertSee('Profil 360° Siswa');
            $response->assertSee($entry['back'], false);
            $response->assertSee('s360-shell-2col', false);
            $response->assertSee('s360-strip-7col', false);
            $response->assertSee('s360-shell-stack', false);
            $response->assertSee('s360-filter-toggle-btn', false);
            $response->assertSee('adm-modal-card', false);
        }
    }

    public function test_attendance_cards_display_journal_indicator_and_support_missing_journal_filter(): void
    {
        $missingJournalDate = Carbon::today()->subDays(2)->toDateString();
        $izinDate = Carbon::today()->subDays(3)->toDateString();

        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spklA->id,
            'date' => $missingJournalDate,
            'status' => 'hadir',
            'checkin_time' => '08:10:00',
            'checkout_time' => '16:30:00',
            'is_within_radius' => true,
        ]);

        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spklA->id,
            'date' => $izinDate,
            'status' => 'izin',
        ]);

        // 1. Kartu presensi menampilkan Jurnal Disetujui (+ jumlah foto), Belum Isi Jurnal, dan Bebas Jurnal
        $res = $this->actingAs($this->adminUser)->get(route('adminsekolah.students.show', $this->studentA));
        $res->assertOk();
        $res->assertSee('Jurnal Disetujui');
        $res->assertSee('1 foto');
        $res->assertSee('jumpToStudentJournal('.$this->journalA->id.')', false);
        $res->assertSee('Belum Isi Jurnal');
        $res->assertSee('Bebas Jurnal');

        // 2. Filter Status Jurnal = Belum Isi Jurnal (missing) hanya menampilkan hari kerja yang belum mengisi jurnal
        $resMissing = $this->actingAs($this->adminUser)->get(route('adminsekolah.students.show', [
            'student' => $this->studentA,
            'journal_status' => 'missing',
        ]));
        $resMissing->assertOk();
        $resMissing->assertSee('08:10 WIB');
        $resMissing->assertDontSee('07:55 WIB');
        $resMissing->assertDontSee('Bebas Jurnal');
    }

    public function test_student_detail_counts_virtual_alfa_and_marks_14_day_strip_consistently(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15 19:00:00'));

        try {
            // Reset presensi & izin studentA agar 0 catatan DB sejak 2026-12-01 (11 hari kerja: 1-4, 7-11, 14-15 Des)
            Attendance::where('student_pkl_id', $this->spklA->id)->delete();
            AttendanceRequest::where('student_pkl_id', $this->spklA->id)->delete();

            $this->spklA->update([
                'start_date' => '2026-12-01',
                'end_date' => '2027-08-31',
                'status' => 'active',
            ]);
            $this->spklA->company->update([
                'work_days' => ['mon', 'tue', 'wed', 'thu', 'fri'],
                'work_hours' => ['start' => '08:00', 'end' => '17:00'],
                'is_pkl_started' => true,
            ]);

            // 1 hari izin disetujui tanpa baris Attendance DB (2026-12-14)
            AttendanceRequest::create([
                'school_id' => $this->school->id,
                'student_pkl_id' => $this->spklA->id,
                'type' => 'izin',
                'start_date' => '2026-12-14',
                'end_date' => '2026-12-14',
                'reason' => 'Acara keluarga',
                'status' => 'approved',
                'reviewed_by' => $this->adminUser->id,
                'reviewed_at' => now(),
            ]);

            $detail = app(StudentDetailService::class)->buildDetailData($this->studentA);

            $this->assertSame(11, $detail['attendanceStats']['scheduled_days']);
            $this->assertSame(10, $detail['attendanceStats']['alfa']);
            $this->assertSame(1, $detail['attendanceStats']['izin']);

            $stripByDate = $detail['recentStrip']->keyBy('date');
            $this->assertSame('alfa', $stripByDate['2026-12-11']['status']);
            $this->assertSame('izin', $stripByDate['2026-12-14']['status']);
            $this->assertSame('alfa', $stripByDate['2026-12-15']['status']);
            $this->assertNull($stripByDate['2026-12-12']['status']); // Sabtu libur

            $res = $this->actingAs($this->adminUser)->get(route('adminsekolah.students.show', $this->studentA));
            $res->assertOk();
            $res->assertSee('0/11 hr');
            $res->assertSee('Alfa (Tidak Hadir)');
        } finally {
            Carbon::setTestNow();
        }
    }
}
