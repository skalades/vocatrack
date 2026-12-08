<?php

namespace Tests\Feature;

use App\Events\MessageDeleted;
use App\Events\StaffMessageSent;
use App\Models\Company;
use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\StaffMessage;
use App\Models\Student;
use App\Models\StudentMessage;
use App\Models\StudentPkl;
use App\Models\Supervisor;
use App\Models\Teacher;
use App\Models\User;
use App\Notifications\StaffMessageReceivedNotification;
use App\Services\StaffMessageService;
use App\Services\StudentMessageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StaffMessagingAndAdminDeleteTest extends TestCase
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

        StudentMessageService::clearUnreadMemo();
        StaffMessageService::clearUnreadMemo();

        $this->school = School::create([
            'name' => 'SMK Negeri 2 Garut',
            'npsn' => '20227481',
            'email' => 'smkn2@sch.id',
            'phone' => '0262-233141',
            'address' => 'Jl. Suherman No. 90',
            'is_active' => true,
        ]);

        $this->otherSchool = School::create([
            'name' => 'SMK Sekolah Lain',
            'npsn' => '20227499',
            'email' => 'lain@sch.id',
            'phone' => '0262-999999',
            'address' => 'Jl. Lain No. 2',
            'is_active' => true,
        ]);

        $this->adminUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Admin SMKN 2',
            'email' => 'admin@smkn2.sch.id',
            'password' => bcrypt('password'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);

        $this->otherAdminUser = User::create([
            'school_id' => $this->otherSchool->id,
            'name' => 'Admin Sekolah Lain',
            'email' => 'admin@lain.sch.id',
            'password' => bcrypt('password'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);

        $this->teacherUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Pak Hendra Pembimbing',
            'email' => 'hendra@smkn2.sch.id',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        $this->teacher = Teacher::create([
            'user_id' => $this->teacherUser->id,
            'nip' => '198001012010011001',
        ]);

        $this->otherTeacherUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Bu Rina Pembimbing',
            'email' => 'rina@smkn2.sch.id',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        $this->otherTeacher = Teacher::create([
            'user_id' => $this->otherTeacherUser->id,
            'nip' => '198501012012012002',
        ]);

        $major = Major::create(['school_id' => $this->school->id, 'name' => 'RPL', 'code' => 'RPL']);
        $class = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $major->id,
            'name' => 'XII RPL 1',
            'grade_level' => 'XII',
            'academic_year' => '2026/2027',
        ]);

        $this->studentUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Budi Santoso',
            'email' => 'budi@smkn2.sch.id',
            'password' => bcrypt('password'),
            'role' => 'siswa',
            'is_active' => true,
        ]);
        $student = Student::create([
            'user_id' => $this->studentUser->id,
            'class_id' => $class->id,
            'nis' => '260001',
            'nisn' => '0099887766',
        ]);

        $company = Company::create([
            'school_id' => $this->school->id,
            'name' => 'PT Mitra Garut',
            'address' => 'Garut',
            'contact_person' => 'Pak DUDI',
            'phone' => '081234567890',
            'latitude' => -7.21,
            'longitude' => 107.90,
            'radius_meters' => 200,
        ]);

        $this->dudiUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Pembimbing DUDI',
            'email' => 'dudi@mitra.co.id',
            'password' => bcrypt('password'),
            'role' => 'pembimbing-dudi',
            'is_active' => true,
        ]);
        Supervisor::create([
            'user_id' => $this->dudiUser->id,
            'company_id' => $company->id,
            'position' => 'Lead',
        ]);

        $period = PklPeriod::create([
            'school_id' => $this->school->id,
            'name' => 'PKL 2026',
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addMonths(3)->toDateString(),
            'is_active' => true,
        ]);

        $this->spkl = StudentPkl::create([
            'school_id' => $this->school->id,
            'student_id' => $student->id,
            'company_id' => $company->id,
            'teacher_id' => $this->teacher->id,
            'pkl_period_id' => $period->id,
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addMonths(3)->toDateString(),
            'status' => 'active',
        ]);
    }

    public function test_admin_can_chat_privately_with_teacher_and_teacher_can_reply_with_reverb_and_notifications(): void
    {
        Event::fake([StaffMessageSent::class]);
        Notification::fake();

        // 1. Admin mengirim pesan privat ke Guru Pembimbing via AJAX
        $res = $this->actingAs($this->adminUser)
            ->postJson(route('adminsekolah.staff-messages.reply', $this->teacher), [
                'body' => 'Pak Hendra, mohon cek kehadiran siswa di PT Mitra Garut hari ini.',
            ]);

        $res->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message.teacher_id', $this->teacher->id)
            ->assertJsonPath('message.sender_role', 'admin-sekolah');

        $this->assertDatabaseHas('staff_messages', [
            'school_id' => $this->school->id,
            'teacher_id' => $this->teacher->id,
            'sender_id' => $this->adminUser->id,
            'sender_role' => 'admin-sekolah',
        ]);

        Event::assertDispatched(StaffMessageSent::class, fn ($e) => (int) $e->staffMessage->teacher_id === (int) $this->teacher->id);
        Notification::assertSentTo($this->teacherUser, StaffMessageReceivedNotification::class);
        Notification::assertNotSentTo($this->studentUser, StaffMessageReceivedNotification::class);
        Notification::assertNotSentTo($this->otherTeacherUser, StaffMessageReceivedNotification::class);

        // Unread count guru bertambah 1
        $this->assertSame(1, app(StaffMessageService::class)->countUnreadForTeacher($this->teacher));

        // 2. Guru membuka tab Pesan Admin -> melihat pesan & menandai sudah dibaca (TANPA tombol hapus)
        $guruPage = $this->actingAs($this->teacherUser)
            ->get(route('guru.messages', ['tab' => 'admin']));

        $guruPage->assertOk()
            ->assertSee('Pak Hendra, mohon cek kehadiran siswa di PT Mitra Garut hari ini.')
            ->assertDontSee('data-delete-msg-url=');

        $this->assertSame(0, app(StaffMessageService::class)->countUnreadForTeacher($this->teacher));

        // 3. Guru membalas ke Admin Sekolah
        $replyRes = $this->actingAs($this->teacherUser)
            ->postJson(route('guru.staff-messages.reply'), [
                'body' => 'Siap Bu/Pak Admin, segera saya konfirmasi ke pembimbing lapangan.',
            ]);

        $replyRes->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message.sender_role', 'guru-pembimbing');

        Notification::assertSentTo($this->adminUser, StaffMessageReceivedNotification::class);
        $this->assertSame(1, app(StaffMessageService::class)->countUnreadForAdmin($this->school->id));

        // 4. Admin membuka tab Pesan Guru -> melihat balasan & tombol hapus tersedia untuk Admin
        $adminPage = $this->actingAs($this->adminUser)
            ->get(route('adminsekolah.messages', ['tab' => 'guru', 'teacher' => $this->teacher->id]));

        $adminPage->assertOk()
            ->assertSee('Siap Bu/Pak Admin, segera saya konfirmasi ke pembimbing lapangan.')
            ->assertSee('data-delete-msg-url=', false);
    }

    public function test_only_admin_can_delete_student_and_staff_messages_while_teacher_and_student_are_forbidden(): void
    {
        Event::fake([MessageDeleted::class]);

        $studentMsg = StudentMessage::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'sender_id' => $this->studentUser->id,
            'sender_role' => 'siswa',
            'body' => 'Pesan siswa yang akan diuji hapusnya.',
        ]);

        $staffMsg = StaffMessage::create([
            'school_id' => $this->school->id,
            'teacher_id' => $this->teacher->id,
            'sender_id' => $this->teacherUser->id,
            'sender_role' => 'guru-pembimbing',
            'body' => 'Pesan guru yang akan diuji hapusnya.',
        ]);

        // Siswa & Guru di sekolah yang sama DILARANG menghapus (403)
        foreach ([$this->studentUser, $this->teacherUser] as $unauthorizedUser) {
            $this->actingAs($unauthorizedUser)
                ->deleteJson(route('adminsekolah.messages.destroy', $studentMsg))
                ->assertForbidden();

            $this->actingAs($unauthorizedUser)
                ->deleteJson(route('adminsekolah.staff-messages.destroy', $staffMsg))
                ->assertForbidden();
        }

        // Admin sekolah lain terisolasi global scope tenant (404 — mencegah enumerasi ID lintas sekolah)
        $this->actingAs($this->otherAdminUser)
            ->deleteJson(route('adminsekolah.messages.destroy', $studentMsg))
            ->assertNotFound();
        $this->actingAs($this->otherAdminUser)
            ->deleteJson(route('adminsekolah.staff-messages.destroy', $staffMsg))
            ->assertNotFound();

        $this->assertDatabaseHas('student_messages', ['id' => $studentMsg->id]);
        $this->assertDatabaseHas('staff_messages', ['id' => $staffMsg->id]);

        // Siswa & Guru UI tidak pernah menampilkan tombol hapus
        $this->actingAs($this->studentUser)
            ->get(route('student.messages'))
            ->assertOk()
            ->assertDontSee('data-delete-msg-url=');

        $this->actingAs($this->teacherUser)
            ->get(route('guru.messages', ['spkl' => $this->spkl->id]))
            ->assertOk()
            ->assertDontSee('data-delete-msg-url=');

        // Admin Sekolah dari sekolah yang sama BOLEH menghapus StudentMessage & StaffMessage
        $this->actingAs($this->adminUser)
            ->deleteJson(route('adminsekolah.messages.destroy', $studentMsg))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('scope', 'student')
            ->assertJsonPath('message_id', $studentMsg->id);

        $this->assertDatabaseMissing('student_messages', ['id' => $studentMsg->id]);
        Event::assertDispatched(MessageDeleted::class, fn ($e) => $e->scope === 'student' && $e->messageId === $studentMsg->id);

        $this->actingAs($this->adminUser)
            ->deleteJson(route('adminsekolah.staff-messages.destroy', $staffMsg))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('scope', 'staff')
            ->assertJsonPath('message_id', $staffMsg->id);

        $this->assertDatabaseMissing('staff_messages', ['id' => $staffMsg->id]);
        Event::assertDispatched(MessageDeleted::class, fn ($e) => $e->scope === 'staff' && $e->messageId === $staffMsg->id);
    }

    public function test_staff_message_reverb_channel_and_attachment_access_are_strictly_isolated(): void
    {
        Storage::fake('local');

        $attachment = UploadedFile::fake()->image('koordinasi.png', 300, 300);
        $message = app(StaffMessageService::class)->sendMessage(
            $this->teacher,
            $this->adminUser,
            'Lampiran koordinasi internal sekolah.',
            $attachment
        );

        $this->assertNotNull($message->attachment_path);

        // Akses lampiran: Admin sekolah & Guru terkait boleh (200); Siswa, Guru lain, DUDI, Admin sekolah lain 403
        $fileUrl = route('secure.file', ['type' => 'pesan-guru', 'id' => $message->id]);
        $this->actingAs($this->adminUser)->get($fileUrl)->assertOk();
        $this->actingAs($this->teacherUser)->get($fileUrl)->assertOk();
        $this->actingAs($this->studentUser)->get($fileUrl)->assertForbidden();
        $this->actingAs($this->otherTeacherUser)->get($fileUrl)->assertForbidden();
        $this->actingAs($this->dudiUser)->get($fileUrl)->assertForbidden();
        // Admin sekolah lain terisolasi global scope tenant -> 404
        $this->actingAs($this->otherAdminUser)->get($fileUrl)->assertNotFound();

        // Channel Reverb private-staff-messages.teacher.{id}
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);
        Broadcast::forgetDrivers();
        require base_path('routes/channels.php');

        $channel = 'private-staff-messages.teacher.'.$this->teacher->id;
        $payload = ['socket_id' => '1234.5678', 'channel_name' => $channel];

        $this->actingAs($this->adminUser)->post('/broadcasting/auth', $payload)->assertOk();
        $this->actingAs($this->teacherUser)->post('/broadcasting/auth', $payload)->assertOk();
        $this->actingAs($this->studentUser)->post('/broadcasting/auth', $payload)->assertForbidden();
        $this->actingAs($this->otherTeacherUser)->post('/broadcasting/auth', $payload)->assertForbidden();
        $this->actingAs($this->dudiUser)->post('/broadcasting/auth', $payload)->assertForbidden();
        $this->actingAs($this->otherAdminUser)->post('/broadcasting/auth', $payload)->assertForbidden();

        // Ketika Admin menghapus pesan berlampirkan foto, berkas ikut terhapus dari disk
        $storedPath = $message->attachment_path;
        $this->actingAs($this->adminUser)
            ->deleteJson(route('adminsekolah.staff-messages.destroy', $message))
            ->assertOk();

        Storage::disk('local')->assertMissing($storedPath);
    }
}
