<?php

namespace Tests\Feature;

use App\Events\StaffMessageSent;
use App\Events\StudentMessageSent;
use App\Models\Company;
use App\Models\IncidentFollowup;
use App\Models\IncidentReport;
use App\Models\Journal;
use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\StaffMessage;
use App\Models\Student;
use App\Models\StudentMessage;
use App\Models\StudentPasswordResetRequest;
use App\Models\StudentPkl;
use App\Models\Teacher;
use App\Models\User;
use App\Notifications\AnnouncementPublishedNotification;
use App\Notifications\EmergencyIncidentReportedNotification;
use App\Notifications\IncidentFollowupNotification;
use App\Notifications\JournalStatusUpdatedNotification;
use App\Notifications\RequestStatusUpdatedNotification;
use App\Notifications\StaffMessageReceivedNotification;
use App\Notifications\StudentMessageReceivedNotification;
use App\Notifications\StudentPasswordResetRequestedNotification;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use NotificationChannels\WebPush\WebPushChannel;
use Tests\TestCase;

class PushNotificationAndReverbHardeningTest extends TestCase
{
    use RefreshDatabase;

    private School $school;
    private User $adminUser;
    private User $teacherUser;
    private User $studentUser;
    private Teacher $teacher;
    private Student $student;
    private StudentPkl $spkl;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::create([
            'npsn' => '20265501',
            'name' => 'SMK Hardening Push Reverb',
            'email' => 'hardening@sch.id',
            'address' => 'Garut',
            'phone' => '0262',
            'is_active' => true,
        ]);

        $major = Major::create(['school_id' => $this->school->id, 'name' => 'RPL', 'code' => 'RPL']);
        $class = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $major->id,
            'name' => 'XII RPL 1',
            'grade_level' => 'XII',
            'academic_year' => '2026/2027',
        ]);

        $this->adminUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Admin Hardening',
            'email' => 'admin.hardening@sch.id',
            'password' => bcrypt('password'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);

        $this->teacherUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Guru Hardening',
            'email' => 'guru.hardening@sch.id',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        $this->teacher = Teacher::create(['user_id' => $this->teacherUser->id, 'nip' => '19900101']);

        $this->studentUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Siswa Hardening',
            'email' => 'siswa.hardening@sch.id',
            'password' => bcrypt('password'),
            'role' => 'siswa',
            'is_active' => true,
        ]);
        $this->student = Student::create([
            'user_id' => $this->studentUser->id,
            'class_id' => $class->id,
            'nisn' => '0059998887',
            'nis' => '9988',
        ]);

        $company = Company::create([
            'school_id' => $this->school->id,
            'name' => 'PT Secure Push',
            'address' => 'Garut',
            'contact_person' => 'PIC',
            'phone' => '0811',
            'work_days' => '5_days',
            'latitude' => -7.2,
            'longitude' => 107.9,
            'radius_meters' => 100,
            'is_pkl_started' => true,
        ]);

        $period = PklPeriod::create([
            'school_id' => $this->school->id,
            'name' => 'Periode 2026',
            'start_date' => Carbon::today()->subMonth()->toDateString(),
            'end_date' => Carbon::today()->addMonth()->toDateString(),
            'is_active' => true,
        ]);

        $this->spkl = StudentPkl::create([
            'school_id' => $this->school->id,
            'student_id' => $this->student->id,
            'company_id' => $company->id,
            'pkl_period_id' => $period->id,
            'teacher_id' => $this->teacher->id,
            'status' => 'active',
        ]);
    }

    public function test_push_subscription_blocks_ssrf_and_untrusted_endpoints_while_accepting_browser_services(): void
    {
        $payloadBase = [
            'keys' => [
                'p256dh' => 'BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QTpQtUbVlUls0VJXg7A8u-Ts1XbjhazAkj7I99e8QcYP7DkM',
                'auth' => 'tBHItJI5svbpez7KI4CCXg',
            ],
            'content_encoding' => 'aes128gcm',
        ];

        $blockedEndpoints = [
            'http://127.0.0.1:8080/internal',
            'http://169.254.169.254/latest/meta-data/',
            'https://127.0.0.1/push',
            'http://fcm.googleapis.com/fcm/send/non-https',
            'https://evil.example.com/push/token',
            'https://fcm.googleapis.com:8443/fcm/send/custom-port',
            'https://user:pass@fcm.googleapis.com/fcm/send/creds',
        ];

        foreach ($blockedEndpoints as $badEndpoint) {
            $this->actingAs($this->studentUser)
                ->postJson(route('push-subscriptions.store'), array_merge($payloadBase, ['endpoint' => $badEndpoint]))
                ->assertStatus(422)
                ->assertJsonValidationErrors('endpoint');
        }

        $trustedEndpoints = [
            'https://fcm.googleapis.com/fcm/send/valid-android-token',
            'https://web.push.apple.com/QValidIosToken',
            'https://updates.push.services.mozilla.com/wpush/v2/valid-ff-token',
            'https://wns2-sg2p.notify.windows.com/w/?token=valid-edge',
        ];

        foreach ($trustedEndpoints as $goodEndpoint) {
            $this->actingAs($this->studentUser)
                ->postJson(route('push-subscriptions.store'), array_merge($payloadBase, ['endpoint' => $goodEndpoint]))
                ->assertOk()
                ->assertJson(['ok' => true, 'subscribed' => true]);
        }

        // Endpoint status check dengan SHA-256 hash
        $knownHash = hash('sha256', $trustedEndpoints[0]);
        $unknownHash = hash('sha256', 'https://fcm.googleapis.com/fcm/send/does-not-exist');

        $this->actingAs($this->studentUser)
            ->getJson(route('push-subscriptions.status', ['endpoint_hash' => $knownHash]))
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'has_any' => true,
                'count' => 4,
                'endpoint_registered' => true,
            ]);

        $this->actingAs($this->studentUser)
            ->getJson(route('push-subscriptions.status', ['endpoint_hash' => $unknownHash]))
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'has_any' => true,
                'endpoint_registered' => false,
            ]);
    }

    public function test_logout_deletes_push_subscription_for_shared_device_privacy(): void
    {
        $endpoint = 'https://fcm.googleapis.com/fcm/send/shared-device-token';
        $this->studentUser->updatePushSubscription($endpoint, 'p256dh-key', 'auth-key', 'aes128gcm');

        $this->assertDatabaseHas('push_subscriptions', [
            'subscribable_id' => $this->studentUser->id,
            'endpoint' => $endpoint,
        ]);

        $this->actingAs($this->studentUser)
            ->post(route('logout'), ['push_endpoint' => $endpoint])
            ->assertRedirect(route('login'));

        $this->assertDatabaseMissing('push_subscriptions', [
            'subscribable_id' => $this->studentUser->id,
            'endpoint' => $endpoint,
        ]);
    }

    public function test_notification_roles_urls_and_after_commit_are_correct(): void
    {
        $report = IncidentReport::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'category' => 'emergency',
            'severity' => 'critical',
            'subject' => 'Kecelakaan Ringan',
            'description' => 'Butuh koordinasi segera.',
            'status' => 'in_progress',
        ]);
        $followup = IncidentFollowup::create([
            'incident_report_id' => $report->id,
            'user_id' => $this->studentUser->id,
            'action_note' => 'Sudah dibawa ke klinik terdekat.',
        ]);

        // 1. IncidentFollowupNotification -> guru-pembimbing mendapat judul & URL guru (bukan siswa)
        $followupNotif = new IncidentFollowupNotification($report, $followup, 'in_progress');
        $this->assertTrue($followupNotif->afterCommit);

        $teacherArr = $followupNotif->toArray($this->teacherUser);
        $this->assertStringContainsString('Update Siswa:', $teacherArr['title']);
        $this->assertSame(route('guru.incidents'), $teacherArr['url']);

        $adminArr = $followupNotif->toArray($this->adminUser);
        $this->assertStringContainsString('Update Siswa:', $adminArr['title']);
        $this->assertSame(route('adminsekolah.incidents'), $adminArr['url']);

        $studentArr = $followupNotif->toArray($this->studentUser);
        $this->assertStringContainsString('Tindak Lanjut Laporan Kendala:', $studentArr['title']);
        $this->assertSame(route('student.incidents'), $studentArr['url']);

        // 2. EmergencyIncidentReportedNotification -> toArray untuk admin memakai URL adminsekolah.incidents
        $sosNotif = new EmergencyIncidentReportedNotification($report);
        $this->assertSame(route('adminsekolah.incidents'), $sosNotif->toArray($this->adminUser)['url']);
        $this->assertSame(route('guru.incidents', ['incident_id' => $report->id]), $sosNotif->toArray($this->teacherUser)['url']);

        // 3. StudentPasswordResetRequestedNotification -> fallback admin memakai adminsekolah.students
        $resetReq = StudentPasswordResetRequest::create([
            'school_id' => $this->school->id,
            'student_id' => $this->student->id,
            'email' => $this->studentUser->email,
            'status' => 'pending',
        ]);
        $resetNotif = new StudentPasswordResetRequestedNotification($this->student, $resetReq);
        $this->assertTrue($resetNotif->afterCommit);
        $this->assertStringContainsString('/admin-sekolah/students', $resetNotif->toArray($this->adminUser)['url']);
        $this->assertStringContainsString('/admin-sekolah/students', $resetNotif->toWebPush($this->adminUser, $resetNotif)->toArray()['data']['url']);
        $this->assertStringContainsString('/guru/monitoring', $resetNotif->toArray($this->teacherUser)['url']);

        // 4. Queue config after_commit aktif
        $this->assertTrue((bool) config('queue.connections.database.after_commit'));
        $this->assertTrue((bool) config('queue.connections.redis.after_commit'));
    }

    public function test_sends_webpush_uses_preloaded_exists_attribute_without_extra_query(): void
    {
        config()->set('app.debug', false);
        config()->set('webpush.vapid.public_key', 'BTestKey');
        config()->set('webpush.vapid.private_key', 'TestPriv');

        $this->studentUser->updatePushSubscription(
            'https://fcm.googleapis.com/fcm/send/preloaded-check',
            'p256dh',
            'auth',
            'aes128gcm'
        );

        $preloadedUser = User::query()
            ->whereKey($this->studentUser->id)
            ->withExists('pushSubscriptions')
            ->firstOrFail();

        $journal = Journal::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'date' => Carbon::today()->toDateString(),
            'activity_description' => 'Audit query WebPush.',
            'status' => 'approved',
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $channels = (new JournalStatusUpdatedNotification($journal, 'approved'))->via($preloadedUser);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertContains(WebPushChannel::class, $channels);
        $this->assertCount(0, $queries);
    }

    public function test_admin_pwa_manifest_and_dashboard_hooks_exist(): void
    {
        $this->artisan('vokatrack:sync-pwa')->assertSuccessful();
        $this->assertFileExists(public_path('manifest-admin.webmanifest'));

        $manifest = $this->get('/manifest-admin.webmanifest')->assertOk()->json();
        $this->assertSame('/admin-sekolah/dashboard', $manifest['id']);
        $this->assertSame('/admin-sekolah/dashboard?source=pwa', $manifest['start_url']);

        config()->set('webpush.vapid.public_key', 'BAdminVapidKey');
        $html = $this->actingAs($this->adminUser)
            ->get(route('adminsekolah.dashboard'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('/manifest-admin.webmanifest', $html);
        $this->assertStringContainsString('id="admin-pwa-card"', $html);
        $this->assertStringContainsString('data-push-status-url=', $html);
    }

    public function test_reverb_payload_hardening_dedup_api_catchup_sync_and_ops_scripts(): void
    {
        $studentMsg = StudentMessage::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'sender_id' => $this->studentUser->id,
            'sender_role' => 'siswa',
            'body' => 'Pesan pertama siswa.',
        ]);

        $studentMsg2 = StudentMessage::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'sender_id' => $this->teacherUser->id,
            'sender_role' => 'guru-pembimbing',
            'body' => 'Balasan guru saat siswa offline.',
        ]);

        $staffMsg = StaffMessage::create([
            'school_id' => $this->school->id,
            'teacher_id' => $this->teacher->id,
            'sender_id' => $this->teacherUser->id,
            'sender_role' => 'guru-pembimbing',
            'body' => 'Pesan privat guru ke admin.',
        ]);

        // 1. Payload broadcast tidak membocorkan delete_url internal admin
        $studentPayload = (new StudentMessageSent($studentMsg))->broadcastWith();
        $staffPayload = (new StaffMessageSent($staffMsg))->broadcastWith();
        $this->assertArrayNotHasKey('delete_url', $studentPayload);
        $this->assertArrayNotHasKey('delete_url', $staffPayload);

        // 2. NotificationController JSON menyertakan entity_key untuk dedup student_message & staff_message
        $this->adminUser->notify(new StudentMessageReceivedNotification($studentMsg));
        $this->adminUser->notify(new StaffMessageReceivedNotification($staffMsg));

        $notifRes = $this->actingAs($this->adminUser)
            ->getJson(route('notifications.index'))
            ->assertOk();

        $entityKeys = collect($notifRes->json('notifications'))->pluck('entity_key')->all();
        $this->assertContains('student:' . $studentMsg->id, $entityKeys);
        $this->assertContains('staff:' . $staffMsg->id, $entityKeys);

        // 3. Reconnect catch-up (?after_id=) hanya mengembalikan pesan lebih baru
        $this->actingAs($this->studentUser)
            ->getJson(route('student.messages', ['after_id' => $studentMsg->id]))
            ->assertOk()
            ->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.id', $studentMsg2->id);

        $this->actingAs($this->adminUser)
            ->getJson(route('adminsekolah.messages', ['tab' => 'guru', 'teacher' => $this->teacher->id, 'after_id' => 0]))
            ->assertOk()
            ->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.id', $staffMsg->id);

        // 4. Service Worker memiliki pushsubscriptionchange & deploy-release.sh me-restart Reverb
        $sw = (string) file_get_contents(public_path('sw.js'));
        $this->assertStringContainsString("addEventListener('pushsubscriptionchange'", $sw);

        $deployRelease = (string) file_get_contents(base_path('scripts/deploy-release.sh'));
        $this->assertStringContainsString('artisan reverb:restart', $deployRelease);
        $this->assertStringContainsString('artisan vokatrack:sync-pwa', $deployRelease);
    }

    public function test_change_password_modal_has_autocomplete_and_webpush_test_classifies_errors_for_admin(): void
    {
        $modal = (string) file_get_contents(resource_path('views/components/change-password-modal.blade.php'));
        $this->assertStringContainsString('id="cp_current_password" autocomplete="current-password"', $modal);
        $this->assertStringContainsString('id="cp_new_password" autocomplete="new-password"', $modal);
        $this->assertStringContainsString('id="cp_confirm_password" autocomplete="new-password"', $modal);

        config()->set('app.debug', false);
        config()->set('webpush.vapid.public_key', 'BTestKey');
        config()->set('webpush.vapid.private_key', 'TestPriv');

        $this->adminUser->updatePushSubscription(
            'https://fcm.googleapis.com/fcm/send/admin-diag-endpoint',
            'p256dh',
            'auth',
            'aes128gcm'
        );
        $this->studentUser->updatePushSubscription(
            'https://fcm.googleapis.com/fcm/send/student-diag-endpoint',
            'p256dh',
            'auth',
            'aes128gcm'
        );

        $mockChannel = \Mockery::mock(WebPushChannel::class);
        $mockChannel->shouldReceive('send')
            ->twice()
            ->andThrow(new \RuntimeException('Unable to compute the agreement key.'));
        $this->app->instance(WebPushChannel::class, $mockChannel);

        // Admin mendapat error_code & diagnostic ringkas untuk mempercepat investigasi live server
        $this->actingAs($this->adminUser)
            ->postJson(route('push-subscriptions.test'))
            ->assertStatus(503)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('error_code', 'OPENSSL_ERROR')
            ->assertJsonStructure(['ok', 'error_code', 'message', 'diagnostic']);

        // Siswa tidak menerima field diagnostic internal
        $studentRes = $this->actingAs($this->studentUser)
            ->postJson(route('push-subscriptions.test'))
            ->assertStatus(503)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('error_code', 'OPENSSL_ERROR');
        $this->assertArrayNotHasKey('diagnostic', $studentRes->json());
    }
}
