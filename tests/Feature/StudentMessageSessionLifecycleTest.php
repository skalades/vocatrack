<?php

namespace Tests\Feature;

use App\Events\StudentMessageSessionClosed;
use App\Models\Company;
use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentMessage;
use App\Models\StudentMessageSession;
use App\Models\StudentPkl;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class StudentMessageSessionLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private School $otherSchool;

    private User $adminUser;

    private User $otherAdminUser;

    private User $teacherUser;

    private User $otherTeacherUser;

    private User $studentUser;

    private Teacher $teacher;

    private StudentPkl $spkl;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::create([
            'name' => 'SMK Negeri 1 Sesi',
            'npsn' => '20261201',
            'email' => 'smk1.sesi@sch.id',
            'phone' => '021-887766',
            'address' => 'Jl. Sesi No. 1',
            'is_active' => true,
        ]);

        $this->otherSchool = School::create([
            'name' => 'SMK Negeri 2 Sesi',
            'npsn' => '20261202',
            'email' => 'smk2.sesi@sch.id',
            'phone' => '021-554433',
            'address' => 'Jl. Sesi No. 2',
            'is_active' => true,
        ]);

        $this->adminUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Admin Sesi',
            'email' => 'admin.sesi@smk1.sch.id',
            'password' => bcrypt('password'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);

        $this->otherAdminUser = User::create([
            'school_id' => $this->otherSchool->id,
            'name' => 'Admin Sesi Lain',
            'email' => 'admin.sesi2@smk2.sch.id',
            'password' => bcrypt('password'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);

        $this->teacherUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Pak Guru Sesi',
            'email' => 'guru.sesi@smk1.sch.id',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        $this->teacher = Teacher::create([
            'school_id' => $this->school->id,
            'user_id' => $this->teacherUser->id,
            'nip' => '198501012010011099',
        ]);

        $this->otherTeacherUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Bu Guru Lain',
            'email' => 'guru2.sesi@smk1.sch.id',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        Teacher::create([
            'school_id' => $this->school->id,
            'user_id' => $this->otherTeacherUser->id,
            'nip' => '198602022011012099',
        ]);

        $major = Major::create([
            'school_id' => $this->school->id,
            'name' => 'Teknik Komputer Jaringan',
            'code' => 'TKJ',
        ]);

        $schoolClass = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $major->id,
            'name' => 'XI TKJ 1',
            'grade_level' => 'XI',
            'academic_year' => '2026/2027',
        ]);

        $this->studentUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Budi Siswa Sesi',
            'email' => 'budi.sesi@smk1.sch.id',
            'password' => bcrypt('password'),
            'role' => 'siswa',
            'is_active' => true,
        ]);
        $student = Student::create([
            'user_id' => $this->studentUser->id,
            'class_id' => $schoolClass->id,
            'nisn' => '0099112233',
            'nis' => '20261299',
        ]);

        $company = Company::create([
            'school_id' => $this->school->id,
            'name' => 'PT Solusi Digital',
            'address' => 'Bandung',
            'contact_person' => 'Mentor Digital',
            'phone' => '081234567891',
            'work_days' => '5_days',
            'latitude' => -6.9,
            'longitude' => 107.6,
            'radius_meters' => 150,
            'is_pkl_started' => true,
        ]);

        $period = PklPeriod::create([
            'school_id' => $this->school->id,
            'name' => 'PKL 2026/2027',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
            'is_active' => true,
        ]);

        $this->spkl = StudentPkl::create([
            'school_id' => $this->school->id,
            'student_id' => $student->id,
            'company_id' => $company->id,
            'teacher_id' => $this->teacher->id,
            'pkl_period_id' => $period->id,
            'status' => 'active',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
        ]);
    }

    public function test_student_pre_chat_creates_session_and_student_can_close_and_start_new_session(): void
    {
        Event::fake([StudentMessageSessionClosed::class]);

        // 1. Belum ada sesi -> halaman siswa menampilkan form pra-chat ringan
        $initialPage = $this->actingAs($this->studentUser)->get(route('student.messages'));
        $initialPage->assertOk();
        $initialPage->assertSee('Mulai Topik / Keluhan Baru');
        $initialPage->assertSee('Topik Singkat');
        $initialPage->assertSee('Kendala Aplikasi');

        // 2. Siswa memulai sesi dengan kategori + topik singkat + pesan
        $this->actingAs($this->studentUser)->post(route('student.messages.store'), [
            'template_key' => 'kendala_aplikasi',
            'subject' => 'Error GPS saat presensi pagi',
            'body' => 'Halo Pak, koordinat GPS saya tidak terdeteksi saat check-in pagi.',
        ])->assertRedirect(route('student.messages'));

        $session1 = StudentMessageSession::firstOrFail();
        $this->assertSame(StudentMessageSession::STATUS_OPEN, $session1->status);
        $this->assertSame('kendala_aplikasi', $session1->category);
        $this->assertSame('Error GPS saat presensi pagi', $session1->subject);
        $this->assertSame(1, $session1->messages()->count());

        // Halaman pesan siswa kini menampilkan sesi aktif & tombol Tutup Sesi
        $activePage = $this->actingAs($this->studentUser)->get(route('student.messages'));
        $activePage->assertOk();
        $activePage->assertSee('Sesi Aktif');
        $activePage->assertSee('Error GPS saat presensi pagi');
        $activePage->assertSee('Tutup Sesi');

        // 3. Siswa menutup sesi setelah terselesaikan
        $closeRes = $this->actingAs($this->studentUser)
            ->post(route('student.messages.sessions.close', $session1));
        $closeRes->assertRedirect(route('student.messages', ['session' => $session1->id]));

        $session1->refresh();
        $this->assertTrue($session1->isClosed());
        $this->assertSame('siswa', $session1->closed_by_role);
        $this->assertSame($this->studentUser->id, $session1->closed_by_id);
        $this->assertNotNull($session1->closed_at);
        Event::assertDispatched(StudentMessageSessionClosed::class);

        // Halaman arsip sesi tertutup bersifat read-only & menawarkan tombol Mulai Topik Baru
        $closedPage = $this->actingAs($this->studentUser)->get(route('student.messages', ['session' => $session1->id]));
        $closedPage->assertOk();
        $closedPage->assertSee('Sesi Percakapan Telah Selesai');
        $closedPage->assertSee('Mulai Topik / Keluhan Baru');

        // 4. Mengirim pesan eksplisit ke session_id yang sudah ditutup harus ditolak (422)
        $this->actingAs($this->studentUser)->postJson(route('student.messages.store'), [
            'session_id' => $session1->id,
            'body' => 'Mencoba kirim ke sesi yang sudah ditutup.',
        ])->assertStatus(422)->assertJsonValidationErrors(['body']);

        // 5. Siswa membuka sesi baru setelah sesi lama ditutup
        $this->actingAs($this->studentUser)->post(route('student.messages.store'), [
            'template_key' => 'kendala_jadwal',
            'subject' => 'Perubahan jadwal shift Jumat',
            'body' => 'Pak, hari Jumat shift saya dimajukan menjadi pukul 07.00.',
        ])->assertRedirect(route('student.messages'));

        $this->assertSame(2, StudentMessageSession::count());
        $session2 = StudentMessageSession::latest('id')->firstOrFail();
        $this->assertNotSame($session1->id, $session2->id);
        $this->assertTrue($session2->isOpen());
        $this->assertSame('Perubahan jadwal shift Jumat', $session2->subject);
        $this->assertSame(1, $session2->messages()->count());
        $this->assertSame(2, StudentMessage::count());
    }

    public function test_teacher_and_admin_can_close_sessions_and_filter_active_vs_closed_and_enforce_authorization(): void
    {
        // Siswa membuka sesi
        $this->actingAs($this->studentUser)->post(route('student.messages.store'), [
            'template_key' => 'kendala_tempat_kerja',
            'subject' => 'Koordinasi alat bengkel',
            'body' => 'Pak, saya butuh arahan terkait SOP alat praktik di tempat kerja.',
        ])->assertRedirect(route('student.messages'));

        $session = StudentMessageSession::firstOrFail();

        // Guru lain tidak berwenang menutup sesi siswa yang bukan bimbingannya (403)
        $this->actingAs($this->otherTeacherUser)
            ->post(route('guru.messages.sessions.close', $session))
            ->assertForbidden();

        // Admin sekolah lain terisolasi multi-tenant (404)
        $this->actingAs($this->otherAdminUser)
            ->post(route('adminsekolah.messages.sessions.close', $session))
            ->assertNotFound();

        // Filter status=active menampilkan sesi aktif, status=closed kosong
        $this->actingAs($this->teacherUser)
            ->get(route('guru.messages', ['status' => 'active']))
            ->assertOk()
            ->assertSee('Koordinasi alat bengkel');

        $this->actingAs($this->teacherUser)
            ->get(route('guru.messages', ['status' => 'closed']))
            ->assertOk()
            ->assertSee('Belum ada pesan masuk');

        // Guru pembimbing menandai sesi selesai
        $this->actingAs($this->teacherUser)
            ->post(route('guru.messages.sessions.close', $session))
            ->assertRedirect(route('guru.messages', ['spkl' => $this->spkl->id, 'session' => $session->id]));

        $session->refresh();
        $this->assertTrue($session->isClosed());
        $this->assertSame('guru-pembimbing', $session->closed_by_role);

        // Sekarang filter status=closed menampilkan thread tersebut & search by subject berfungsi
        $this->actingAs($this->adminUser)
            ->get(route('adminsekolah.messages', ['status' => 'closed', 'search' => 'alat bengkel']))
            ->assertOk()
            ->assertSee('Budi Siswa Sesi')
            ->assertSee('Koordinasi alat bengkel');

        $this->actingAs($this->adminUser)
            ->get(route('adminsekolah.messages', ['status' => 'active']))
            ->assertOk()
            ->assertSee('Belum ada percakapan siswa');

        // Siswa membuka sesi kedua -> Admin Sekolah menutup sesi kedua
        $this->actingAs($this->studentUser)->post(route('student.messages.store'), [
            'template_key' => 'konsultasi_umum',
            'subject' => 'Konsultasi laporan akhir',
            'body' => 'Bu/Pak, kapan batas pengumpulan laporan PKL?',
        ])->assertRedirect(route('student.messages'));

        $session2 = StudentMessageSession::latest('id')->firstOrFail();
        $this->assertTrue($session2->isOpen());

        $this->actingAs($this->adminUser)
            ->post(route('adminsekolah.messages.sessions.close', $session2))
            ->assertRedirect(route('adminsekolah.messages', ['spkl' => $this->spkl->id, 'session' => $session2->id]));

        $session2->refresh();
        $this->assertTrue($session2->isClosed());
        $this->assertSame('admin-sekolah', $session2->closed_by_role);
    }

    public function test_admin_sees_login_as_guru_button_in_message_chat_headers_with_proper_guards(): void
    {
        // Siswa mengirim pesan agar thread muncul di inbox default Admin Sekolah
        $this->actingAs($this->studentUser)->post(route('student.messages.store'), [
            'template_key' => 'konsultasi_umum',
            'subject' => 'Bimbingan laporan',
            'body' => 'Mohon arahan terkait laporan PKL.',
        ])->assertRedirect(route('student.messages'));

        $impersonateUrl = route('impersonate.start', $this->teacherUser);

        // 1a. Admin Sekolah membuka Pusat Pesan (default thread pertama)
        $this->actingAs($this->adminUser)
            ->get(route('adminsekolah.messages'))
            ->assertOk()
            ->assertSee('Login As Guru')
            ->assertSee($impersonateUrl, false);

        // 1b. Admin Sekolah membuka Pusat Pesan dengan parameter ?spkl=...
        $this->actingAs($this->adminUser)
            ->get(route('adminsekolah.messages', ['spkl' => $this->spkl->id]))
            ->assertOk()
            ->assertSee('Login As Guru')
            ->assertSee($impersonateUrl, false);

        // 2. Admin Sekolah membuka tab Pesan Guru (?tab=guru&teacher=...)
        $this->actingAs($this->adminUser)
            ->get(route('adminsekolah.messages', ['tab' => 'guru', 'teacher' => $this->teacher->id]))
            ->assertOk()
            ->assertSee('Login As Guru')
            ->assertSee($impersonateUrl, false);

        // 3. Guru Pembimbing tidak melihat tombol Login As Guru pada chat siswa
        $this->actingAs($this->teacherUser)
            ->get(route('guru.messages', ['spkl' => $this->spkl->id]))
            ->assertOk()
            ->assertDontSee('Login As Guru')
            ->assertDontSee($impersonateUrl, false);

        // 4. Ketika sudah dalam mode impersonasi, tombol Login As Guru tidak dirender (cegah impersonasi bertingkat)
        $this->actingAs($this->adminUser)
            ->withSession(['impersonator_id' => 99999])
            ->get(route('adminsekolah.messages', ['spkl' => $this->spkl->id]))
            ->assertOk()
            ->assertDontSee('Login As Guru')
            ->assertDontSee($impersonateUrl, false);

        // 5. Ketika akun guru nonaktif, tombol Login As Guru tidak dirender
        $this->teacherUser->update(['is_active' => false]);

        $this->actingAs($this->adminUser)
            ->get(route('adminsekolah.messages', ['spkl' => $this->spkl->id]))
            ->assertOk()
            ->assertDontSee('Login As Guru')
            ->assertDontSee($impersonateUrl, false);
    }
}
