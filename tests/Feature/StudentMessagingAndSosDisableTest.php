<?php

namespace Tests\Feature;

use App\Channels\WhatsAppChannel;
use App\Models\Company;
use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\StudentMessage;
use App\Models\StudentPkl;
use App\Models\Supervisor;
use App\Models\Teacher;
use App\Models\User;
use App\Notifications\StudentMessageReceivedNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudentMessagingAndSosDisableTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private School $otherSchool;

    private User $adminUser;

    private User $otherAdminUser;

    private User $teacherUser;

    private User $otherTeacherUser;

    private User $studentUser;

    private User $dudiUser;

    private Teacher $teacher;

    private Teacher $otherTeacher;

    private StudentPkl $spkl;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::create([
            'name' => 'SMK Negeri 1 Pesan',
            'npsn' => '20260901',
            'email' => 'smk1.pesan@sch.id',
            'phone' => '021-998877',
            'address' => 'Jl. Pendidikan No. 1',
            'is_active' => true,
        ]);

        $this->otherSchool = School::create([
            'name' => 'SMK Negeri 2 Lain',
            'npsn' => '20260902',
            'email' => 'smk2.lain@sch.id',
            'phone' => '021-112233',
            'address' => 'Jl. Lain No. 2',
            'is_active' => true,
        ]);

        $this->adminUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Admin Sekolah Satu',
            'email' => 'admin.pesan@smk1.sch.id',
            'password' => bcrypt('password'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);

        $this->otherAdminUser = User::create([
            'school_id' => $this->otherSchool->id,
            'name' => 'Admin Sekolah Dua',
            'email' => 'admin.lain@smk2.sch.id',
            'password' => bcrypt('password'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);

        $this->teacherUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Pak Pembimbing Utama',
            'email' => 'guru1.pesan@smk1.sch.id',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        $this->teacher = Teacher::create([
            'school_id' => $this->school->id,
            'user_id' => $this->teacherUser->id,
            'nip' => '198501012010011001',
        ]);

        $this->otherTeacherUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Bu Pembimbing Lain',
            'email' => 'guru2.pesan@smk1.sch.id',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        $this->otherTeacher = Teacher::create([
            'school_id' => $this->school->id,
            'user_id' => $this->otherTeacherUser->id,
            'nip' => '198602022011012002',
        ]);

        $major = Major::create([
            'school_id' => $this->school->id,
            'name' => 'Rekayasa Perangkat Lunak',
            'code' => 'RPL',
        ]);

        $schoolClass = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $major->id,
            'name' => 'XI RPL 1',
            'grade_level' => 'XI',
            'academic_year' => '2026/2027',
        ]);

        $this->studentUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Andi Siswa PKL',
            'email' => 'andi.pesan@smk1.sch.id',
            'password' => bcrypt('password'),
            'role' => 'siswa',
            'is_active' => true,
        ]);

        $student = Student::create([
            'user_id' => $this->studentUser->id,
            'class_id' => $schoolClass->id,
            'nisn' => '0099887766',
            'nis' => '20260001',
        ]);

        $company = Company::create([
            'school_id' => $this->school->id,
            'name' => 'PT Teknologi Nusantara',
            'address' => 'Kawasan Industri',
            'contact_person' => 'Mentor Industri',
            'phone' => '081234567890',
            'work_days' => '5_days',
            'latitude' => -6.2,
            'longitude' => 106.8,
            'radius_meters' => 150,
            'is_pkl_started' => true,
        ]);

        $this->dudiUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Mentor Industri',
            'email' => 'mentor.pesan@pttn.co.id',
            'password' => bcrypt('password'),
            'role' => 'pembimbing-dudi',
            'is_active' => true,
        ]);
        Supervisor::create([
            'user_id' => $this->dudiUser->id,
            'company_id' => $company->id,
            'position' => 'Lead Engineer',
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

    public function test_sos_is_disabled_by_default_and_bottom_nav_shows_kirim_pesan(): void
    {
        $this->assertFalse($this->school->isSosEnabled());

        $response = $this->actingAs($this->studentUser)->get(route('student.home'));

        $response->assertOk();
        $response->assertSee(route('student.messages'), false);
        $response->assertSee('aria-label="Kirim Pesan ke Guru Pembimbing"', false);
        $response->assertDontSee('openSosModal', false);
        $response->assertDontSee('id="sos-emergency-modal"', false);

        // Mengaktifkan kembali sos_enabled pada SchoolSetting memulihkan modal SOS (soft-disable)
        SchoolSetting::create([
            'school_id' => $this->school->id,
            'key' => 'sos_enabled',
            'value' => '1',
        ]);

        $this->assertTrue($this->school->fresh()->isSosEnabled());
        $enabledRes = $this->actingAs($this->studentUser)->get(route('student.home'));
        $enabledRes->assertOk();
        $enabledRes->assertSee('id="sos-emergency-modal"', false);
    }

    public function test_student_can_view_message_templates_and_send_message_with_attachment(): void
    {
        Storage::fake('local');

        $page = $this->actingAs($this->studentUser)->get(route('student.messages'));
        $page->assertOk();
        $page->assertSee('Kendala di Tempat Kerja');
        $page->assertSee('Kendala Aplikasi');
        $page->assertSee('Kendala Jadwal');

        $file = UploadedFile::fake()->image('kendala_kerja.jpg');

        $response = $this->actingAs($this->studentUser)->post(route('student.messages.store'), [
            'template_key' => 'kendala_tempat_kerja',
            'body' => 'Halo Pak, saya ingin menyampaikan kendala di tempat kerja terkait pembagian tugas.',
            'attachment' => $file,
        ]);

        $response->assertRedirect(route('student.messages'));

        $message = StudentMessage::first();
        $this->assertNotNull($message);
        $this->assertSame('siswa', $message->sender_role);
        $this->assertSame('kendala_tempat_kerja', $message->template_key);
        $this->assertNotNull($message->read_by_student_at);
        $this->assertNull($message->read_by_teacher_at);
        $this->assertNull($message->read_by_admin_at);
        $this->assertNotNull($message->attachment_path);

        // Guru pembimbing & admin sekolah menerima notifikasi in-app secara real-time (tanpa queue), DU/DI tidak menerima sama sekali
        $this->assertFalse(is_subclass_of(StudentMessageReceivedNotification::class, ShouldQueue::class));
        $this->assertSame(1, $this->teacherUser->unreadNotifications()->count());
        $this->assertSame(1, $this->adminUser->unreadNotifications()->count());
        $this->assertSame(0, $this->dudiUser->unreadNotifications()->count());

        $adminNotif = $this->adminUser->unreadNotifications()->first();
        $this->assertSame('student_message', $adminNotif->data['type'] ?? null);
        $this->assertStringContainsString('Andi Siswa PKL', $adminNotif->data['title'] ?? '');
        $this->assertStringContainsString('/admin-sekolah/pesan', $adminNotif->data['url'] ?? '');

        // Dashboard Admin menampilkan banner notifikasi pesan siswa belum dibaca
        $adminDash = $this->actingAs($this->adminUser)->get(route('adminsekolah.dashboard'));
        $adminDash->assertOk();
        $adminDash->assertSee('1 Pesan Baru dari Siswa PKL');
        $adminDash->assertSee(route('adminsekolah.messages'), false);

        // Notifikasi pesan tidak boleh menggunakan WhatsAppChannel (anti-spam)
        $notif = new StudentMessageReceivedNotification($message);
        $this->assertNotContains(WhatsAppChannel::class, $notif->via($this->teacherUser));

        // Lampiran pesan hanya bisa diakses siswa, guru pembimbing, admin — DILARANG untuk DU/DI
        $this->actingAs($this->studentUser)->get($message->attachment_url)->assertOk();
        $this->actingAs($this->teacherUser)->get($message->attachment_url)->assertOk();
        $this->actingAs($this->adminUser)->get($message->attachment_url)->assertOk();
        $this->actingAs($this->dudiUser)->get($message->attachment_url)->assertForbidden();
    }

    public function test_two_way_messaging_between_student_teacher_and_admin(): void
    {
        // 1. Siswa mengirim pesan dengan template kendala_jadwal
        $this->actingAs($this->studentUser)->post(route('student.messages.store'), [
            'template_key' => 'kendala_jadwal',
            'body' => 'Pak, shift kerja saya di minggu ini diubah ke shift sore.',
        ])->assertRedirect(route('student.messages'));

        $studentMsg = StudentMessage::firstOrFail();

        // 2. Guru pembimbing membuka inbox -> pesan siswa otomatis ditandai dibaca guru
        $guruPage = $this->actingAs($this->teacherUser)->get(route('guru.messages', ['spkl' => $this->spkl->id]));
        $guruPage->assertOk();
        $guruPage->assertSee('shift kerja saya di minggu ini');
        $guruPage->assertSee('Kendala Jadwal');
        $guruPage->assertSee('Lihat Profil');
        $guruPage->assertSee(route('guru.students.show', $this->spkl->student), false);
        $guruPage->assertDontSee('Edit DU/DI');
        $this->assertNotNull($studentMsg->fresh()->read_by_teacher_at);

        // 3. Guru lain yang tidak membimbing siswa ini ditolak (403)
        $this->actingAs($this->otherTeacherUser)->post(route('guru.messages.reply', $this->spkl), [
            'body' => 'Tidak berwenang',
        ])->assertForbidden();

        // 4. Guru pembimbing membalas pesan siswa
        $this->actingAs($this->teacherUser)->post(route('guru.messages.reply', $this->spkl), [
            'body' => 'Baik Andi, silakan kirim foto jadwal shift terbaru dari mentor ya.',
        ])->assertRedirect(route('guru.messages', ['spkl' => $this->spkl->id]));

        $this->assertDatabaseHas('student_messages', [
            'student_pkl_id' => $this->spkl->id,
            'sender_id' => $this->teacherUser->id,
            'sender_role' => 'guru-pembimbing',
        ]);
        $this->assertSame(1, $this->studentUser->unreadNotifications()->count());

        // 5. Admin sekolah membaca semua pesan & ikut membalas
        $adminPage = $this->actingAs($this->adminUser)->get(route('adminsekolah.messages', ['spkl' => $this->spkl->id]));
        $adminPage->assertOk();
        $adminPage->assertSee('shift kerja saya di minggu ini');
        $adminPage->assertSee('kirim foto jadwal shift terbaru');
        $adminPage->assertSee('Lihat Profil');
        $adminPage->assertSee(route('adminsekolah.students.show', $this->spkl->student), false);
        $adminPage->assertSee('Edit DU/DI');
        $editCompanyUrl = route('adminsekolah.companies', ['edit_company' => $this->spkl->company_id]);
        $adminPage->assertSee($editCompanyUrl, false);
        $this->assertNotNull($studentMsg->fresh()->read_by_admin_at);

        // Deep-link Edit DU/DI dari chat langsung memuat modal perusahaan terkait
        $companyPage = $this->actingAs($this->adminUser)->get($editCompanyUrl);
        $companyPage->assertOk();
        $companyPage->assertSee('PT Teknologi Nusantara');
        $companyPage->assertSee('const reopenCompanyId = "'.$this->spkl->company_id.'"', false);

        $this->actingAs($this->adminUser)->post(route('adminsekolah.messages.reply', $this->spkl), [
            'body' => 'Dari Admin Sekolah: jadwal shift sore sudah kami catat di sistem.',
        ])->assertRedirect(route('adminsekolah.messages', ['spkl' => $this->spkl->id]));

        $this->assertDatabaseHas('student_messages', [
            'student_pkl_id' => $this->spkl->id,
            'sender_id' => $this->adminUser->id,
            'sender_role' => 'admin-sekolah',
        ]);

        // Admin sekolah lain (beda tenant) tidak boleh mengakses/membalas (terisolasi BelongsToSchool -> 404)
        $this->actingAs($this->otherAdminUser)->post(route('adminsekolah.messages.reply', $this->spkl), [
            'body' => 'Lintas sekolah tidak boleh',
        ])->assertNotFound();

        // 6. Siswa membuka halaman pesan -> melihat balasan guru & admin, keduanya ditandai dibaca siswa
        $studentView = $this->actingAs($this->studentUser)->get(route('student.messages'));
        $studentView->assertOk();
        $studentView->assertSee('kirim foto jadwal shift terbaru');
        $studentView->assertSee('jadwal shift sore sudah kami catat');
        $studentView->assertSee('Admin Sekolah');
        $studentView->assertSee('Guru Pembimbing');

        $unreadByStudent = StudentMessage::where('student_pkl_id', $this->spkl->id)
            ->where('sender_role', '!=', 'siswa')
            ->whereNull('read_by_student_at')
            ->count();
        $this->assertSame(0, $unreadByStudent);
    }

    public function test_backend_rejects_sos_emergency_submission_when_sos_is_disabled(): void
    {
        $this->assertFalse($this->school->isSosEnabled());

        // Coba bypass UI dengan POST langsung urgency=critical & category=emergency -> wajib ditolak
        $blocked = $this->actingAs($this->studentUser)->post(route('student.incident.store'), [
            'category' => 'emergency',
            'urgency' => 'critical',
            'subject' => 'Bypass SOS',
            'description' => 'Mencoba mengirim SOS padahal fitur dinonaktifkan.',
        ]);
        $blocked->assertSessionHasErrors(['category', 'urgency']);
        $this->assertDatabaseCount('incident_reports', 0);

        // Laporan kendala biasa (non-SOS) tetap diperbolehkan
        $normal = $this->actingAs($this->studentUser)->post(route('student.incident.store'), [
            'category' => 'administrative',
            'urgency' => 'medium',
            'subject' => 'Kendala Jam Kerja',
            'description' => 'Jam kerja tidak sesuai kesepakatan awal.',
        ]);
        $normal->assertSessionHasNoErrors();
        $this->assertDatabaseCount('incident_reports', 1);

        // Setelah sos_enabled diaktifkan, emergency/critical kembali diterima
        SchoolSetting::create([
            'school_id' => $this->school->id,
            'key' => 'sos_enabled',
            'value' => '1',
        ]);
        $this->studentUser->refresh();

        $allowed = $this->actingAs($this->studentUser)->post(route('student.incident.store'), [
            'category' => 'emergency',
            'urgency' => 'critical',
            'subject' => 'Kondisi Darurat Aktif',
            'description' => 'Darurat saat fitur SOS telah diaktifkan kembali.',
        ]);
        $allowed->assertSessionHasNoErrors();
        $this->assertDatabaseCount('incident_reports', 2);
    }

    public function test_sql_inbox_filters_and_teacher_scoped_unread_stats(): void
    {
        $this->actingAs($this->studentUser)->post(route('student.messages.store'), [
            'template_key' => 'kendala_aplikasi',
            'body' => 'GPS error saat check-in pagi di pabrik.',
        ])->assertRedirect(route('student.messages'));

        // Filter admin berdasarkan template & keyword pencarian
        $filtered = $this->actingAs($this->adminUser)->get(route('adminsekolah.messages', [
            'template' => 'kendala_aplikasi',
            'search' => 'GPS error',
            'teacher_id' => $this->teacher->id,
        ]));
        $filtered->assertOk();
        $filtered->assertSee('Pak Pembimbing Utama');
        $filtered->assertSee('Andi Siswa PKL');
        $filtered->assertSee('GPS error saat check-in pagi');

        // Filter dengan guru lain yang tidak punya bimbingan -> daftar kosong
        $emptyForOther = $this->actingAs($this->adminUser)->get(route('adminsekolah.messages', [
            'teacher_id' => $this->otherTeacher->id,
        ]));
        $emptyForOther->assertOk();
        $emptyForOther->assertSee('Belum ada percakapan siswa');
    }

    public function test_storage_quota_enforcement_kepsek_attachment_block_and_ajax_no_spkl(): void
    {
        Storage::fake('local');

        // 1. Kepala Sekolah tidak boleh mengakses lampiran percakapan pesan siswa (403)
        $kepsekUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Kepala Sekolah',
            'email' => 'kepsek.pesan@smk1.sch.id',
            'password' => bcrypt('password'),
            'role' => 'kepala-sekolah',
            'is_active' => true,
        ]);

        $this->actingAs($this->studentUser)->post(route('student.messages.store'), [
            'body' => 'Lampiran privat untuk guru dan admin saja.',
            'attachment' => UploadedFile::fake()->image('privat.jpg'),
        ])->assertRedirect(route('student.messages'));

        $msg = StudentMessage::latest('id')->firstOrFail();
        $this->actingAs($kepsekUser)->get($msg->attachment_url)->assertForbidden();

        // 2. Kuota penyimpanan sekolah penuh (melampaui default 2048 MB) -> upload lampiran pesan ditolak 422
        $this->school->update([
            'storage_used_bytes' => 3 * 1024 * 1024 * 1024,
        ]);

        $quotaBlocked = $this->actingAs($this->studentUser)->postJson(route('student.messages.store'), [
            'body' => 'Mencoba upload lampiran saat kuota penuh.',
            'attachment' => UploadedFile::fake()->image('penuh.jpg'),
        ]);
        $quotaBlocked->assertStatus(422);
        $quotaBlocked->assertJsonValidationErrors(['attachment']);

        // 3. Siswa tanpa penugasan PKL menerima 422 JSON pada request AJAX
        $unassignedUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Siswa Belum Plotting',
            'email' => 'belum.plotting@smk1.sch.id',
            'password' => bcrypt('password'),
            'role' => 'siswa',
            'is_active' => true,
        ]);
        Student::create([
            'user_id' => $unassignedUser->id,
            'class_id' => $this->studentUser->student->class_id,
            'nisn' => '0099887700',
            'nis' => '20260099',
        ]);

        $this->actingAs($unassignedUser)->postJson(route('student.messages.store'), [
            'body' => 'Halo, saya belum di-plot PKL.',
        ])->assertStatus(422)
            ->assertJsonPath('success', false);
    }
}
