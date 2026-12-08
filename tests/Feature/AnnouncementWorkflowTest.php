<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Company;
use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentPkl;
use App\Models\Supervisor;
use App\Models\Teacher;
use App\Models\User;
use App\Notifications\AnnouncementPublishedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AnnouncementWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_admin_can_create_announcement_with_image_and_view_it(): void
    {
        Storage::fake('public');

        $admin = User::where('role', 'admin-sekolah')->first();
        $major = Major::where('school_id', $admin->school_id)->first();

        $image = UploadedFile::fake()->image('banner_pembekalan.jpg', 800, 400);

        $response = $this->actingAs($admin)->post(route('adminsekolah.announcements.store'), [
            'title' => 'Pembekalan PKL Gelombang Khusus',
            'category' => 'penting',
            'target_role' => 'all',
            'target_major_id' => $major->id,
            'content' => 'Seluruh siswa dan guru wajib hadir di aula sekolah pukul 08.00 WIB.',
            'image' => $image,
            'is_pinned' => 1,
        ]);

        $response->assertRedirect(route('adminsekolah.announcements'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('announcements', [
            'school_id' => $admin->school_id,
            'author_id' => $admin->id,
            'title' => 'Pembekalan PKL Gelombang Khusus',
            'category' => 'penting',
            'target_role' => 'all',
            'target_major_id' => $major->id,
            'is_pinned' => true,
        ]);

        $announcement = Announcement::where('title', 'Pembekalan PKL Gelombang Khusus')->first();
        $this->assertNotNull($announcement->image_path);
        Storage::disk('public')->assertExists($announcement->image_path);
    }

    public function test_guru_can_create_announcement_for_students(): void
    {
        $guru = User::where('role', 'guru-pembimbing')->first();

        $response = $this->actingAs($guru)->post(route('guru.announcements.store'), [
            'title' => 'Arahan Pengisian Jurnal Mandiri',
            'category' => 'kegiatan',
            'target_role' => 'siswa',
            'content' => 'Harap mengunggah foto dokumentasi kegiatan minimal 1 lembar pada setiap logbook.',
            'is_pinned' => 0,
        ]);

        $response->assertRedirect(route('guru.announcements'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('announcements', [
            'school_id' => $guru->school_id,
            'author_id' => $guru->id,
            'title' => 'Arahan Pengisian Jurnal Mandiri',
            'target_role' => 'siswa',
        ]);
    }

    public function test_guru_cannot_edit_or_delete_another_users_announcement(): void
    {
        $admin = User::where('role', 'admin-sekolah')->first();
        $guru = User::where('role', 'guru-pembimbing')->first();

        $announcement = Announcement::create([
            'school_id' => $admin->school_id,
            'author_id' => $admin->id,
            'title' => 'Pengumuman Resmi Kepala Sekolah',
            'content' => 'Informasi penting dari kepala sekolah.',
            'category' => 'umum',
            'target_role' => 'all',
            'is_active' => true,
        ]);

        // Guru attempts to edit admin's announcement
        $editResponse = $this->actingAs($guru)->put(route('guru.announcements.update', $announcement), [
            'title' => 'Diubah oleh guru',
            'category' => 'umum',
            'target_role' => 'all',
            'content' => 'Konten diubah',
        ]);
        $editResponse->assertStatus(403);

        // Guru attempts to delete admin's announcement
        $deleteResponse = $this->actingAs($guru)->delete(route('guru.announcements.destroy', $announcement));
        $deleteResponse->assertStatus(403);
    }

    public function test_student_only_sees_announcements_matching_their_major_and_role(): void
    {
        $studentUser = User::where('role', 'siswa')->first();
        $studentMajorId = $studentUser->student->class->major_id;

        $otherMajor = Major::where('school_id', $studentUser->school_id)
            ->where('id', '!=', $studentMajorId)
            ->first();

        $admin = User::where('role', 'admin-sekolah')->where('school_id', $studentUser->school_id)->first();

        // 1. Target ALL & All Majors (Must be visible)
        $annAll = Announcement::create([
            'school_id' => $studentUser->school_id,
            'author_id' => $admin->id,
            'title' => 'TEST_ANN_ALL_CIVITAS',
            'content' => 'Untuk seluruh pengguna',
            'category' => 'umum',
            'target_role' => 'all',
            'target_major_id' => null,
            'is_active' => true,
        ]);

        // 2. Target SISWA & Student's Major (Must be visible)
        $annMyMajor = Announcement::create([
            'school_id' => $studentUser->school_id,
            'author_id' => $admin->id,
            'title' => 'TEST_ANN_MY_MAJOR',
            'content' => 'Khusus jurusan saya',
            'category' => 'kegiatan',
            'target_role' => 'siswa',
            'target_major_id' => $studentMajorId,
            'is_active' => true,
        ]);

        // 3. Target SISWA but DIFFERENT Major (MUST NOT BE VISIBLE!)
        $annOtherMajor = Announcement::create([
            'school_id' => $studentUser->school_id,
            'author_id' => $admin->id,
            'title' => 'TEST_ANN_OTHER_MAJOR_SECRET',
            'content' => 'Khusus jurusan lain, tidak boleh dilihat siswa ini',
            'category' => 'kegiatan',
            'target_role' => 'siswa',
            'target_major_id' => $otherMajor ? $otherMajor->id : 99999,
            'is_active' => true,
        ]);

        // 4. Target GURU ONLY (MUST NOT BE VISIBLE TO STUDENT)
        $annGuruOnly = Announcement::create([
            'school_id' => $studentUser->school_id,
            'author_id' => $admin->id,
            'title' => 'TEST_ANN_GURU_ONLY_SECRET',
            'content' => 'Khusus guru pembimbing',
            'category' => 'akademik',
            'target_role' => 'guru-pembimbing',
            'target_major_id' => null,
            'is_active' => true,
        ]);

        // Test in Student Mobile Beranda
        $homeResponse = $this->actingAs($studentUser)->get(route('student.home'));
        $homeResponse->assertStatus(200);
        $homeResponse->assertSee('TEST_ANN_ALL_CIVITAS');
        $homeResponse->assertSee('TEST_ANN_MY_MAJOR');
        $homeResponse->assertDontSee('TEST_ANN_OTHER_MAJOR_SECRET');
        $homeResponse->assertDontSee('TEST_ANN_GURU_ONLY_SECRET');

        // Test in Student Announcements Dedicated Page
        $listResponse = $this->actingAs($studentUser)->get(route('student.announcements'));
        $listResponse->assertStatus(200);
        $listResponse->assertSee('TEST_ANN_ALL_CIVITAS');
        $listResponse->assertSee('TEST_ANN_MY_MAJOR');
        $listResponse->assertDontSee('TEST_ANN_OTHER_MAJOR_SECRET');
        $listResponse->assertDontSee('TEST_ANN_GURU_ONLY_SECRET');
    }

    public function test_inactive_announcements_are_hidden_from_students(): void
    {
        $studentUser = User::where('role', 'siswa')->first();
        $admin = User::where('role', 'admin-sekolah')->where('school_id', $studentUser->school_id)->first();

        Announcement::create([
            'school_id' => $studentUser->school_id,
            'author_id' => $admin->id,
            'title' => 'TEST_INACTIVE_ANNOUNCEMENT_DRAFT',
            'content' => 'Draf pengumuman internal',
            'category' => 'umum',
            'target_role' => 'siswa',
            'is_active' => false,
        ]);

        $response = $this->actingAs($studentUser)->get(route('student.announcements'));
        $response->assertStatus(200);
        $response->assertDontSee('TEST_INACTIVE_ANNOUNCEMENT_DRAFT');
    }

    public function test_multi_tenant_isolation_prevents_viewing_other_schools_announcements(): void
    {
        // Create second school
        $schoolB = School::create([
            'npsn' => '99887766',
            'name' => 'SMK Negeri 99 Bandung',
            'address' => 'Bandung',
            'phone' => '022-998877',
            'email' => 'smk99@test.com',
            'is_active' => true,
        ]);

        $adminB = User::create([
            'school_id' => $schoolB->id,
            'name' => 'Admin Sekolah B',
            'email' => 'admin@smk99.sch.id',
            'password' => bcrypt('password'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);

        $annSchoolB = Announcement::create([
            'school_id' => $schoolB->id,
            'author_id' => $adminB->id,
            'title' => 'PENGUMUMAN_RAHASIA_SEKOLAH_B',
            'content' => 'Hanya untuk sekolah B',
            'category' => 'umum',
            'target_role' => 'all',
            'is_active' => true,
        ]);

        $adminA = User::where('role', 'admin-sekolah')->where('school_id', '!=', $schoolB->id)->first();
        $studentA = User::where('role', 'siswa')->where('school_id', '!=', $schoolB->id)->first();

        // Admin A should not see School B's announcement
        $adminResponse = $this->actingAs($adminA)->get(route('adminsekolah.announcements'));
        $adminResponse->assertStatus(200);
        $adminResponse->assertDontSee('PENGUMUMAN_RAHASIA_SEKOLAH_B');

        // Student A should not see School B's announcement
        $studentResponse = $this->actingAs($studentA)->get(route('student.announcements'));
        $studentResponse->assertStatus(200);
        $studentResponse->assertDontSee('PENGUMUMAN_RAHASIA_SEKOLAH_B');
    }

    public function test_announcement_detail_returns_json_for_ajax_modal(): void
    {
        $studentUser = User::where('role', 'siswa')->first();
        $admin = User::where('role', 'admin-sekolah')->where('school_id', $studentUser->school_id)->first();

        $ann = Announcement::create([
            'school_id' => $studentUser->school_id,
            'author_id' => $admin->id,
            'title' => 'Pengumuman Modal Test',
            'content' => 'Isi teks pengumuman untuk modal popup.',
            'category' => 'penting',
            'target_role' => 'all',
            'is_pinned' => true,
            'published_at' => now()->addHour(),
            'is_active' => true,
        ]);

        $response = $this->actingAs($studentUser)->getJson(route('student.announcements.show', $ann));
        $response->assertStatus(200);
        $response->assertJson([
            'id' => $ann->id,
            'title' => 'Pengumuman Modal Test',
            'category' => 'penting',
            'category_label' => 'Penting & Mendesak',
        ]);

        // Test latest announcement check endpoint for real-time auto popup
        $latestResponse = $this->actingAs($studentUser)->getJson(route('student.announcements.latest'));
        $latestResponse->assertStatus(200);
        $latestResponse->assertJson([
            'has_announcement' => true,
            'id' => $ann->id,
            'title' => 'Pengumuman Modal Test',
        ]);
    }

    public function test_admin_announcement_for_guru_pembimbing_notifies_and_renders_across_majors_and_mobile(): void
    {
        Notification::fake();

        $admin = User::where('role', 'admin-sekolah')->first();
        $schoolId = $admin->school_id;
        $major = Major::where('school_id', $schoolId)->first();
        $otherMajor = Major::where('school_id', $schoolId)->where('id', '!=', $major->id)->first();

        // Guru baru yang ditugaskan ke jurusan via pivot major_teacher tanpa punya StudentPkl aktif
        $assignedTeacherUser = User::create([
            'school_id' => $schoolId,
            'name' => 'Guru Jurusan Tanpa Bimbingan PKL',
            'email' => 'guru.jurusan.baru@test.sch.id',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        $assignedTeacher = Teacher::create(['user_id' => $assignedTeacherUser->id, 'nip' => '199001012020011001']);
        $assignedTeacher->majors()->attach($major->id);

        // Guru lain di jurusan berbeda
        $otherTeacherUser = User::create([
            'school_id' => $schoolId,
            'name' => 'Guru Jurusan Lain',
            'email' => 'guru.jurusan.lain@test.sch.id',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        $otherTeacher = Teacher::create(['user_id' => $otherTeacherUser->id, 'nip' => '199001012020011002']);
        if ($otherMajor) {
            $otherTeacher->majors()->attach($otherMajor->id);
        }

        $studentUser = User::where('role', 'siswa')->where('school_id', $schoolId)->first();

        $response = $this->actingAs($admin)->post(route('adminsekolah.announcements.store'), [
            'title' => 'Rapat Koordinasi Guru Pembimbing Jurusan',
            'category' => 'penting',
            'target_role' => 'guru-pembimbing',
            'target_major_id' => $major->id,
            'content' => 'Mohon seluruh guru pembimbing jurusan hadir di ruang rapat.',
        ]);

        $response->assertRedirect(route('adminsekolah.announcements'));

        Notification::assertSentTo($assignedTeacherUser, AnnouncementPublishedNotification::class, function ($notification) use ($assignedTeacherUser) {
            $payload = $notification->toArray($assignedTeacherUser);

            return $payload['url'] === '/guru/announcements';
        });
        Notification::assertNotSentTo($studentUser, AnnouncementPublishedNotification::class);
        if ($otherMajor) {
            Notification::assertNotSentTo($otherTeacherUser, AnnouncementPublishedNotification::class);
        }

        // Guru yang ditargetkan dapat melihatnya di halaman pengumuman & dashboard (desktop + mobile)
        $this->actingAs($assignedTeacherUser)
            ->get(route('guru.announcements'))
            ->assertOk()
            ->assertSee('Rapat Koordinasi Guru Pembimbing Jurusan');

        $this->actingAs($assignedTeacherUser)
            ->get(route('guru.dashboard', ['view' => 'desktop']))
            ->assertOk()
            ->assertSee('Rapat Koordinasi Guru Pembimbing Jurusan');

        $this->actingAs($assignedTeacherUser)
            ->get(route('guru.dashboard', ['view' => 'mobile']))
            ->assertOk()
            ->assertSee('Rapat Koordinasi Guru Pembimbing Jurusan');

        if ($otherMajor) {
            $this->actingAs($otherTeacherUser)
                ->get(route('guru.announcements'))
                ->assertOk()
                ->assertDontSee('Rapat Koordinasi Guru Pembimbing Jurusan');
        }
    }

    public function test_admin_announcement_reaches_dudi_and_kepala_sekolah(): void
    {
        Notification::fake();

        $admin = User::where('role', 'admin-sekolah')->first();
        $schoolId = $admin->school_id;
        $dudiUser = User::where('role', 'pembimbing-dudi')->where('school_id', $schoolId)->first();
        $kepsekUser = User::where('role', 'kepala-sekolah')->where('school_id', $schoolId)->first();

        $this->actingAs($admin)->post(route('adminsekolah.announcements.store'), [
            'title' => 'Info Penilaian Akhir Mitra DUDI',
            'category' => 'dudi',
            'target_role' => 'pembimbing-dudi',
            'content' => 'Mohon input nilai akhir sebelum tanggal 30.',
        ])->assertRedirect(route('adminsekolah.announcements'));

        if ($dudiUser) {
            Notification::assertSentTo($dudiUser, AnnouncementPublishedNotification::class, function ($notification) use ($dudiUser) {
                return $notification->toArray($dudiUser)['url'] === '/dudi/pengumuman';
            });

            $this->actingAs($dudiUser)->get(route('dudi.announcements'))->assertOk()->assertSee('Info Penilaian Akhir Mitra DUDI');
            $this->actingAs($dudiUser)->get(route('dudi.dashboard'))->assertOk()->assertSee('Info Penilaian Akhir Mitra DUDI');
        }

        $this->actingAs($admin)->post(route('adminsekolah.announcements.store'), [
            'title' => 'Laporan Eksekutif Tengah Periode',
            'category' => 'akademik',
            'target_role' => 'kepala-sekolah',
            'content' => 'Ringkasan pelaksanaan PKL siap ditinjau.',
        ])->assertRedirect(route('adminsekolah.announcements'));

        if ($kepsekUser) {
            Notification::assertSentTo($kepsekUser, AnnouncementPublishedNotification::class, function ($notification) use ($kepsekUser) {
                return $notification->toArray($kepsekUser)['url'] === '/kepala-sekolah/pengumuman';
            });

            $this->actingAs($kepsekUser)->get(route('kepsek.announcements'))->assertOk()->assertSee('Laporan Eksekutif Tengah Periode');
            $this->actingAs($kepsekUser)->get(route('kepsek.dashboard'))->assertOk()->assertSee('Laporan Eksekutif Tengah Periode');
        }
    }

    public function test_targeted_company_announcement_scopes_visibility_and_notifications_and_requires_major(): void
    {
        Notification::fake();

        $admin = User::where('role', 'admin-sekolah')->first();
        $schoolId = $admin->school_id;
        $majors = Major::where('school_id', $schoolId)->take(2)->get();
        $majorA = $majors[0];
        $majorB = $majors[1] ?? Major::create(['school_id' => $schoolId, 'code' => 'OTH', 'name' => 'Jurusan Lain']);

        $period = PklPeriod::where('school_id', $schoolId)->first();
        $classA = SchoolClass::where('school_id', $schoolId)->where('major_id', $majorA->id)->first()
            ?? SchoolClass::create(['school_id' => $schoolId, 'major_id' => $majorA->id, 'name' => 'XII Target A', 'academic_year' => '2026/2027']);

        $companyA = Company::create([
            'school_id' => $schoolId,
            'name' => 'PT Mitra Sasaran A',
            'address' => 'Garut',
            'contact_person' => 'PIC A',
            'phone' => '08111111111',
            'is_pkl_started' => true,
        ]);
        $companyA->majors()->attach($majorA->id);

        $companyB = Company::create([
            'school_id' => $schoolId,
            'name' => 'PT Mitra Lain B',
            'address' => 'Garut',
            'contact_person' => 'PIC B',
            'phone' => '08222222222',
            'is_pkl_started' => true,
        ]);
        $companyB->majors()->attach($majorA->id);

        $companyOnlyMajorB = Company::create([
            'school_id' => $schoolId,
            'name' => 'PT Khusus Jurusan B',
            'address' => 'Garut',
            'contact_person' => 'PIC C',
            'phone' => '08333333333',
            'is_pkl_started' => true,
        ]);
        $companyOnlyMajorB->majors()->attach($majorB->id);

        // Guru yang membimbing di Company A vs guru lain
        $teacherAUser = User::create([
            'school_id' => $schoolId,
            'name' => 'Guru Pembimbing Company A',
            'email' => 'guru.compa@test.sch.id',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        $teacherA = Teacher::create(['user_id' => $teacherAUser->id, 'nip' => '991001']);
        $teacherA->majors()->attach($majorA->id);

        $teacherBUser = User::create([
            'school_id' => $schoolId,
            'name' => 'Guru Pembimbing Company B',
            'email' => 'guru.compb@test.sch.id',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        $teacherB = Teacher::create(['user_id' => $teacherBUser->id, 'nip' => '991002']);
        $teacherB->majors()->attach($majorA->id);

        // Siswa A di Company A, Siswa B di Company B (keduanya jurusan Major A)
        $studentAUser = User::create([
            'school_id' => $schoolId,
            'name' => 'Siswa Company A',
            'email' => 'siswa.compa@test.sch.id',
            'password' => bcrypt('password'),
            'role' => 'siswa',
            'is_active' => true,
        ]);
        $studentA = Student::create(['user_id' => $studentAUser->id, 'class_id' => $classA->id, 'nis' => '99101', 'nisn' => '0099101']);
        StudentPkl::create([
            'school_id' => $schoolId,
            'student_id' => $studentA->id,
            'company_id' => $companyA->id,
            'pkl_period_id' => $period->id,
            'teacher_id' => $teacherA->id,
            'status' => 'active',
        ]);

        $studentBUser = User::create([
            'school_id' => $schoolId,
            'name' => 'Siswa Company B',
            'email' => 'siswa.compb@test.sch.id',
            'password' => bcrypt('password'),
            'role' => 'siswa',
            'is_active' => true,
        ]);
        $studentB = Student::create(['user_id' => $studentBUser->id, 'class_id' => $classA->id, 'nis' => '99102', 'nisn' => '0099102']);
        StudentPkl::create([
            'school_id' => $schoolId,
            'student_id' => $studentB->id,
            'company_id' => $companyB->id,
            'pkl_period_id' => $period->id,
            'teacher_id' => $teacherB->id,
            'status' => 'active',
        ]);

        // Mentor DUDI A & B
        $dudiAUser = User::create([
            'school_id' => $schoolId,
            'name' => 'Mentor Company A',
            'email' => 'mentor.compa@test.sch.id',
            'password' => bcrypt('password'),
            'role' => 'pembimbing-dudi',
            'is_active' => true,
        ]);
        Supervisor::create(['user_id' => $dudiAUser->id, 'company_id' => $companyA->id, 'position' => 'Mentor']);

        $dudiBUser = User::create([
            'school_id' => $schoolId,
            'name' => 'Mentor Company B',
            'email' => 'mentor.compb@test.sch.id',
            'password' => bcrypt('password'),
            'role' => 'pembimbing-dudi',
            'is_active' => true,
        ]);
        Supervisor::create(['user_id' => $dudiBUser->id, 'company_id' => $companyB->id, 'position' => 'Mentor']);

        // Guard 1: Ditolak jika target_company_id diisi tanpa target_major_id
        $this->actingAs($admin)->post(route('adminsekolah.announcements.store'), [
            'title' => 'Harus Gagal Tanpa Jurusan',
            'category' => 'dudi',
            'target_role' => 'all',
            'target_company_id' => $companyA->id,
            'content' => 'Konten',
        ])->assertSessionHasErrors('target_company_id');

        // Guard 2: Ditolak jika perusahaan tidak cocok dengan jurusan terpilih
        $this->actingAs($admin)->post(route('adminsekolah.announcements.store'), [
            'title' => 'Harus Gagal Beda Jurusan',
            'category' => 'dudi',
            'target_role' => 'all',
            'target_major_id' => $majorA->id,
            'target_company_id' => $companyOnlyMajorB->id,
            'content' => 'Konten',
        ])->assertSessionHasErrors('target_company_id');

        // Sukses oleh Admin dengan target_major_id + target_company_id
        $this->actingAs($admin)->post(route('adminsekolah.announcements.store'), [
            'title' => 'Apel Pagi Khusus PT Mitra Sasaran A',
            'category' => 'dudi',
            'target_role' => 'all',
            'target_major_id' => $majorA->id,
            'target_company_id' => $companyA->id,
            'content' => 'Harap berkumpul di gerbang utama PT Mitra Sasaran A.',
        ])->assertRedirect(route('adminsekolah.announcements'));

        $this->assertDatabaseHas('announcements', [
            'title' => 'Apel Pagi Khusus PT Mitra Sasaran A',
            'target_major_id' => $majorA->id,
            'target_company_id' => $companyA->id,
        ]);

        // Verifikasi Notifikasi & Visibilitas
        Notification::assertSentTo($studentAUser, AnnouncementPublishedNotification::class);
        Notification::assertNotSentTo($studentBUser, AnnouncementPublishedNotification::class);
        Notification::assertSentTo($teacherAUser, AnnouncementPublishedNotification::class);
        Notification::assertNotSentTo($teacherBUser, AnnouncementPublishedNotification::class);
        Notification::assertSentTo($dudiAUser, AnnouncementPublishedNotification::class);
        Notification::assertNotSentTo($dudiBUser, AnnouncementPublishedNotification::class);

        $this->actingAs($studentAUser)->get(route('student.announcements'))->assertOk()->assertSee('Apel Pagi Khusus PT Mitra Sasaran A');
        $this->actingAs($studentBUser)->get(route('student.announcements'))->assertOk()->assertDontSee('Apel Pagi Khusus PT Mitra Sasaran A');
        $this->actingAs($teacherAUser)->get(route('guru.announcements'))->assertOk()->assertSee('Apel Pagi Khusus PT Mitra Sasaran A');
        $this->actingAs($teacherBUser)->get(route('guru.announcements'))->assertOk()->assertDontSee('Apel Pagi Khusus PT Mitra Sasaran A');
        $this->actingAs($dudiAUser)->get(route('dudi.announcements'))->assertOk()->assertSee('Apel Pagi Khusus PT Mitra Sasaran A');
        $this->actingAs($dudiBUser)->get(route('dudi.announcements'))->assertOk()->assertDontSee('Apel Pagi Khusus PT Mitra Sasaran A');

        $kepsekUser = User::where('role', 'kepala-sekolah')->where('school_id', $schoolId)->first();
        if ($kepsekUser) {
            Notification::assertNotSentTo($kepsekUser, AnnouncementPublishedNotification::class);
            $this->actingAs($kepsekUser)->get(route('kepsek.announcements'))->assertOk()->assertDontSee('Apel Pagi Khusus PT Mitra Sasaran A');
        }

        // Guru juga bisa membuat pengumuman dengan target jurusan + target perusahaan
        $this->actingAs($teacherAUser)->post(route('guru.announcements.store'), [
            'title' => 'Jadwal Monitoring Khusus Company A',
            'category' => 'kegiatan',
            'target_role' => 'siswa',
            'target_major_id' => $majorA->id,
            'target_company_id' => $companyA->id,
            'content' => 'Pembimbing akan berkunjung pukul 10.00 WIB.',
        ])->assertRedirect(route('guru.announcements'));

        $this->actingAs($studentAUser)->get(route('student.announcements'))->assertOk()->assertSee('Jadwal Monitoring Khusus Company A');
        $this->actingAs($studentBUser)->get(route('student.announcements'))->assertOk()->assertDontSee('Jadwal Monitoring Khusus Company A');

        // Jika target_major_id dikosongkan saat update, target_company_id ikut dibersihkan
        $adminAnn = Announcement::where('title', 'Apel Pagi Khusus PT Mitra Sasaran A')->firstOrFail();
        $this->actingAs($admin)->put(route('adminsekolah.announcements.update', $adminAnn), [
            'title' => 'Apel Pagi Khusus PT Mitra Sasaran A',
            'category' => 'dudi',
            'target_role' => 'all',
            'target_major_id' => '',
            'target_company_id' => '',
            'content' => 'Diubah menjadi pengumuman umum.',
        ])->assertRedirect(route('adminsekolah.announcements'));

        $adminAnn->refresh();
        $this->assertNull($adminAnn->target_major_id);
        $this->assertNull($adminAnn->target_company_id);
        $this->actingAs($studentBUser)->get(route('student.announcements'))->assertOk()->assertSee('Apel Pagi Khusus PT Mitra Sasaran A');
    }
}
