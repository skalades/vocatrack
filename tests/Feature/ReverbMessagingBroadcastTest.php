<?php

namespace Tests\Feature;

use App\Events\StudentMessageSent;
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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class ReverbMessagingBroadcastTest extends TestCase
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
    private StudentPkl $spkl;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::create([
            'name' => 'SMK Reverb 1',
            'npsn' => '20269901',
            'email' => 'reverb1@sch.id',
            'phone' => '021-889900',
            'address' => 'Jl. WebSocket No. 1',
            'is_active' => true,
        ]);

        $this->otherSchool = School::create([
            'name' => 'SMK Reverb 2',
            'npsn' => '20269902',
            'email' => 'reverb2@sch.id',
            'phone' => '021-889901',
            'address' => 'Jl. WebSocket No. 2',
            'is_active' => true,
        ]);

        $this->adminUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Admin Reverb',
            'email' => 'admin.reverb@sch.id',
            'password' => bcrypt('password'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);

        $this->otherAdminUser = User::create([
            'school_id' => $this->otherSchool->id,
            'name' => 'Admin Lain',
            'email' => 'admin.lain.reverb@sch.id',
            'password' => bcrypt('password'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);

        $this->teacherUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Guru Reverb',
            'email' => 'guru.reverb@sch.id',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        $this->teacher = Teacher::create([
            'user_id' => $this->teacherUser->id,
            'nip' => '198701012015011001',
        ]);

        $this->otherTeacherUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Guru Lain Reverb',
            'email' => 'guru2.reverb@sch.id',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        Teacher::create([
            'user_id' => $this->otherTeacherUser->id,
            'nip' => '198701012015011002',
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
            'name' => 'Siswa Reverb',
            'email' => 'siswa.reverb@sch.id',
            'password' => bcrypt('password'),
            'role' => 'siswa',
            'is_active' => true,
        ]);
        $student = Student::create([
            'user_id' => $this->studentUser->id,
            'class_id' => $class->id,
            'nisn' => '0099776655',
            'nis' => '20269911',
        ]);

        $company = Company::create([
            'school_id' => $this->school->id,
            'name' => 'PT Realtime Nusantara',
            'address' => 'Garut',
            'contact_person' => 'Mentor',
            'phone' => '081234567890',
            'work_days' => '5_days',
            'latitude' => -7.2,
            'longitude' => 107.9,
            'radius_meters' => 150,
            'is_pkl_started' => true,
        ]);

        $this->dudiUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Mentor DUDI',
            'email' => 'dudi.reverb@sch.id',
            'password' => bcrypt('password'),
            'role' => 'pembimbing-dudi',
            'is_active' => true,
        ]);
        Supervisor::create([
            'user_id' => $this->dudiUser->id,
            'company_id' => $company->id,
            'position' => 'Supervisor',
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

    public function test_sending_message_dispatches_reverb_event_and_supports_ajax_json_response(): void
    {
        Event::fake([StudentMessageSent::class]);

        // 1. Siswa mengirim pesan via AJAX -> 201 JSON & event StudentMessageSent ter-dispatch ke 4 private channel
        $studentRes = $this->actingAs($this->studentUser)
            ->postJson(route('student.messages.store'), [
                'template_key' => 'kendala_aplikasi',
                'body' => 'Halo Pak, presensi GPS di HP saya sedang lambat.',
            ]);

        $studentRes->assertCreated();
        $studentRes->assertJsonPath('success', true);
        $studentRes->assertJsonPath('message.sender_role', 'siswa');
        $studentRes->assertJsonPath('message.template_key', 'kendala_aplikasi');

        Event::assertDispatched(StudentMessageSent::class, function (StudentMessageSent $event) {
            $channelNames = array_map(fn ($ch) => $ch->name, $event->broadcastOn());

            return in_array('private-student-messages.spkl.' . $this->spkl->id, $channelNames, true)
                && in_array('private-school-inbox.' . $this->school->id, $channelNames, true)
                && in_array('private-teacher-inbox.' . $this->teacher->id, $channelNames, true)
                && in_array('private-student-inbox.' . $this->studentUser->id, $channelNames, true)
                && $event->broadcastAs() === 'student.message.sent';
        });

        // 2. Admin membalas via AJAX -> 201 JSON
        $adminRes = $this->actingAs($this->adminUser)
            ->postJson(route('adminsekolah.messages.reply', $this->spkl), [
                'body' => 'Baik, coba aktifkan akurasi tinggi GPS di pengaturan HP ya.',
            ]);

        $adminRes->assertCreated();
        $adminRes->assertJsonPath('message.sender_role', 'admin-sekolah');

        // 3. Guru membalas via AJAX -> 201 JSON
        $guruRes = $this->actingAs($this->teacherUser)
            ->postJson(route('guru.messages.reply', $this->spkl), [
                'body' => 'Kalau masih kendala kirim screenshot ke sini ya.',
            ]);

        $guruRes->assertCreated();
        $guruRes->assertJsonPath('message.sender_role', 'guru-pembimbing');
    }

    public function test_private_reverb_channel_authorization_enforces_tenant_and_dudi_isolation(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-reverb-key',
            'broadcasting.connections.reverb.secret' => 'test-reverb-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app-id',
        ]);
        \Illuminate\Support\Facades\Broadcast::forgetDrivers();
        require base_path('routes/channels.php');

        $spklChannel = 'private-student-messages.spkl.' . $this->spkl->id;
        $schoolInbox = 'private-school-inbox.' . $this->school->id;
        $teacherInbox = 'private-teacher-inbox.' . $this->teacher->id;
        $studentInbox = 'private-student-inbox.' . $this->studentUser->id;

        // Diizinkan: Siswa pemilik, Guru pembimbing terkait, Admin sekolah yang sama
        $this->actingAs($this->studentUser)->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => $spklChannel,
        ])->assertOk();

        $this->actingAs($this->teacherUser)->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => $spklChannel,
        ])->assertOk();

        $this->actingAs($this->adminUser)->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => $spklChannel,
        ])->assertOk();

        $this->actingAs($this->adminUser)->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => $schoolInbox,
        ])->assertOk();

        $this->actingAs($this->teacherUser)->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => $teacherInbox,
        ])->assertOk();

        $this->actingAs($this->studentUser)->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => $studentInbox,
        ])->assertOk();

        // DITOLAK (403): Pembimbing DU/DI, Guru lain, Admin sekolah lain
        $this->actingAs($this->dudiUser)->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => $spklChannel,
        ])->assertForbidden();

        $this->actingAs($this->otherTeacherUser)->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => $spklChannel,
        ])->assertForbidden();

        $this->actingAs($this->otherAdminUser)->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => $spklChannel,
        ])->assertForbidden();

        $this->actingAs($this->otherAdminUser)->post('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => $schoolInbox,
        ])->assertForbidden();
    }
}
