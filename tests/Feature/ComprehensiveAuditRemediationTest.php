<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Company;
use App\Models\LearningObjective;
use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\PlatformSetting;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolSubscription;
use App\Models\Student;
use App\Models\StudentPkl;
use App\Models\SubscriptionPlan;
use App\Models\SupervisionVisit;
use App\Models\Teacher;
use App\Models\User;
use App\Services\BackupService;
use App\Services\CertificateService;
use App\Services\SecureFileService;
use App\Services\StudentActivityArchiveService;
use App\Services\StudentSimulatorService;
use App\Services\WhatsAppGatewayService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use VokaTrack\LicenseServer\LicenseDatabase;
use VokaTrack\LicenseServer\LicenseSigner;
use ZipArchive;

class ComprehensiveAuditRemediationTest extends TestCase
{
    use RefreshDatabase;

    private School $schoolA;

    private School $schoolB;

    private User $adminA;

    private User $teacherAUser;

    private Teacher $teacherA;

    private Major $majorA;

    private Major $majorA2;

    private SchoolClass $classA;

    private User $studentAUser;

    private Student $studentA;

    private Company $companyA;

    private PklPeriod $periodA;

    private StudentPkl $spklA;

    protected function setUp(): void
    {
        parent::setUp();

        $plan = SubscriptionPlan::create([
            'code' => 'pro-audit',
            'name' => 'Pro Audit',
            'price' => 500000,
            'duration_months' => 12,
            'student_quota' => 100,
            'features' => ['certificate' => true, 'live_map' => true, 'chat_portal' => true],
            'is_active' => true,
        ]);

        $this->schoolA = School::create([
            'name' => 'SMK Audit A',
            'npsn' => '10109001',
            'email' => 'schoola@audit.test',
            'address' => 'Jl. Audit A',
            'phone' => '021-111111',
            'is_active' => true,
            'student_quota' => 100,
            'storage_quota_mb' => 50,
            'storage_used_bytes' => 0,
        ]);

        SchoolSubscription::create([
            'school_id' => $this->schoolA->id,
            'plan_id' => $plan->id,
            'plan_name' => $plan->name,
            'start_date' => Carbon::today()->subDay(),
            'end_date' => Carbon::today()->addYear(),
            'price_paid' => 500000,
            'student_quota' => 100,
            'status' => 'active',
        ]);

        $this->schoolB = School::create([
            'name' => 'SMK Audit B',
            'npsn' => '10109002',
            'email' => 'schoolb@audit.test',
            'address' => 'Jl. Audit B',
            'phone' => '021-222222',
            'is_active' => true,
            'student_quota' => 100,
            'storage_quota_mb' => 50,
            'storage_used_bytes' => 0,
        ]);

        SchoolSubscription::create([
            'school_id' => $this->schoolB->id,
            'plan_id' => $plan->id,
            'plan_name' => $plan->name,
            'start_date' => Carbon::today()->subDay(),
            'end_date' => Carbon::today()->addYear(),
            'price_paid' => 500000,
            'student_quota' => 100,
            'status' => 'active',
        ]);

        $this->adminA = User::create([
            'school_id' => $this->schoolA->id,
            'name' => 'Admin A',
            'email' => 'admina@audit.test',
            'password' => bcrypt('SecretPass123!'),
            'role' => 'admin-sekolah',
            'is_active' => true,
            'skip_default_password_prompt' => true,
        ]);

        $this->teacherAUser = User::create([
            'school_id' => $this->schoolA->id,
            'name' => 'Guru A',
            'email' => 'gurua@audit.test',
            'password' => bcrypt('SecretPass123!'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
            'skip_default_password_prompt' => true,
        ]);

        $this->teacherA = Teacher::create([
            'user_id' => $this->teacherAUser->id,
            'nip' => '198001012010011001',
        ]);

        $this->majorA = Major::create([
            'school_id' => $this->schoolA->id,
            'code' => 'RPL',
            'name' => 'Rekayasa Perangkat Lunak',
        ]);

        $this->majorA2 = Major::create([
            'school_id' => $this->schoolA->id,
            'code' => 'TKJ',
            'name' => 'Teknik Komputer Jaringan',
        ]);

        $this->classA = SchoolClass::create([
            'school_id' => $this->schoolA->id,
            'major_id' => $this->majorA->id,
            'name' => 'XII RPL 1',
            'academic_year' => '2026/2027',
        ]);

        $this->studentAUser = User::create([
            'school_id' => $this->schoolA->id,
            'name' => 'Siswa A',
            'email' => 'siswaa@audit.test',
            'password' => bcrypt('SecretPass123!'),
            'role' => 'siswa',
            'is_active' => true,
            'skip_default_password_prompt' => true,
        ]);

        $this->studentA = Student::create([
            'user_id' => $this->studentAUser->id,
            'class_id' => $this->classA->id,
            'nis' => '2026001',
            'nisn' => '0012345678',
        ]);

        $this->companyA = Company::create([
            'school_id' => $this->schoolA->id,
            'name' => 'PT Mitra Audit A',
            'address' => 'Jl. Industri No. 10',
            'contact_person' => 'PIC A',
            'phone' => '08123456789',
            'work_days' => '5_days',
            'is_pkl_started' => true,
            'gps_enabled' => false,
            'requires_industry_approval' => false,
        ]);

        $this->periodA = PklPeriod::create([
            'school_id' => $this->schoolA->id,
            'name' => 'Periode 2026/2027',
            'start_date' => Carbon::today()->subMonth()->toDateString(),
            'end_date' => Carbon::today()->addMonths(3)->toDateString(),
            'is_active' => true,
        ]);

        $this->spklA = StudentPkl::create([
            'school_id' => $this->schoolA->id,
            'student_id' => $this->studentA->id,
            'company_id' => $this->companyA->id,
            'pkl_period_id' => $this->periodA->id,
            'teacher_id' => $this->teacherA->id,
            'status' => 'active',
        ]);
    }

    public function test_sec01_zip_archive_import_regenerates_tenant_scoped_path_and_enforces_quota(): void
    {
        Storage::fake(SecureFileService::DISK);

        $victimPath = "schools/{$this->schoolB->id}/certificates/victim.jpg";
        $victimBytes = $this->makeTinyJpegBytes();
        Storage::disk(SecureFileService::DISK)->put($victimPath, $victimBytes);

        $attackerPng = $this->makeTinyPngBytes();
        $zipPath = tempnam(sys_get_temp_dir(), 'vt_zip_');
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zip->addFromString('manifest.json', json_encode([
            'format_version' => 1,
            'student' => [
                'nis' => $this->studentA->nis,
                'email' => $this->studentAUser->email,
                'name' => $this->studentAUser->name,
            ],
            'attendances' => [[
                'date' => Carbon::today()->toDateString(),
                'status' => 'hadir',
                'checkin_time' => '07:15:00',
                'checkin_photo_path' => $victimPath,
            ]],
            'journals' => [],
            'attendance_requests' => [],
        ]));
        $zip->addFromString('files/'.$victimPath, $attackerPng);
        $zip->close();

        try {
            $summary = app(StudentActivityArchiveService::class)->importStudentZip(
                $this->schoolA->id,
                $zipPath,
                $this->studentA
            );

            $this->assertSame(1, $summary['files_restored']);
            // File milik School B TIDAK BOLEH tertimpa!
            $this->assertSame($victimBytes, Storage::disk(SecureFileService::DISK)->get($victimPath));

            $restoredAttendance = Attendance::where('student_pkl_id', $this->spklA->id)->firstOrFail();
            $this->assertNotSame($victimPath, $restoredAttendance->checkin_photo_path);
            $this->assertStringStartsWith("schools/{$this->schoolA->id}/attendances/", $restoredAttendance->checkin_photo_path);
            Storage::disk(SecureFileService::DISK)->assertExists($restoredAttendance->checkin_photo_path);
            $this->assertGreaterThan(0, $this->schoolA->fresh()->storage_used_bytes);
        } finally {
            @unlink($zipPath);
        }
    }

    public function test_sec02_student_journal_rejects_cross_tenant_and_cross_major_learning_objectives(): void
    {
        Attendance::create([
            'school_id' => $this->schoolA->id,
            'student_pkl_id' => $this->spklA->id,
            'date' => Carbon::today()->toDateString(),
            'status' => 'hadir',
            'checkin_time' => '07:15:00',
        ]);

        $foreignMajorB = Major::create([
            'school_id' => $this->schoolB->id,
            'code' => 'AKL',
            'name' => 'Akuntansi',
        ]);

        $foreignLo = LearningObjective::create([
            'school_id' => $this->schoolB->id,
            'major_id' => $foreignMajorB->id,
            'code' => 'CP-B1',
            'title' => 'CP Sekolah Lain',
        ]);

        $otherMajorLo = LearningObjective::create([
            'school_id' => $this->schoolA->id,
            'major_id' => $this->majorA2->id,
            'code' => 'CP-TKJ',
            'title' => 'CP Jurusan Lain',
        ]);

        $validLo = LearningObjective::create([
            'school_id' => $this->schoolA->id,
            'major_id' => $this->majorA->id,
            'code' => 'CP-RPL',
            'title' => 'CP RPL Valid',
        ]);

        $payloadBase = [
            'date' => Carbon::today()->toDateString(),
            'activity_description' => str_repeat('Implementasi modul keamanan aplikasi PKL di mitra industri secara terstruktur. ', 2),
            'action_type' => 'submit',
        ];

        $this->actingAs($this->studentAUser)
            ->postJson(route('student.journal.store'), array_merge($payloadBase, [
                'learning_objective_ids' => [$foreignLo->id],
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['learning_objective_ids.0']);

        $this->actingAs($this->studentAUser)
            ->postJson(route('student.journal.store'), array_merge($payloadBase, [
                'learning_objective_ids' => [$otherMajorLo->id],
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['learning_objective_ids.0']);

        $this->actingAs($this->studentAUser)
            ->postJson(route('student.journal.store'), array_merge($payloadBase, [
                'learning_objective_ids' => [$validLo->id],
            ]))
            ->assertOk();
    }

    public function test_sec03_non_wakasek_teacher_cannot_export_or_batch_mutate_other_students_via_scope_all(): void
    {
        $otherStudentUser = User::create([
            'school_id' => $this->schoolA->id,
            'name' => 'Siswa Lain Tidak Dibimbing',
            'email' => 'unsupervised@audit.test',
            'password' => bcrypt('SecretPass123!'),
            'role' => 'siswa',
            'is_active' => true,
        ]);

        $otherStudent = Student::create([
            'user_id' => $otherStudentUser->id,
            'class_id' => $this->classA->id,
            'nis' => '2026999',
            'nisn' => '0099999999',
            'parent_token' => 'secret-unsupervised-token-123',
            'is_parent_portal_active' => true,
        ]);

        // View scope=all masih bisa diakses namun token rahasia siswa yang tidak dibimbing disembunyikan
        $this->actingAs($this->teacherAUser)
            ->get(route('guru.parent-links', ['scope' => 'all']))
            ->assertOk()
            ->assertSee($otherStudentUser->name)
            ->assertDontSee('secret-unsupervised-token-123');

        // Export CSV dengan scope=all oleh guru biasa tidak boleh membocorkan siswa di luar bimbingannya
        $csv = $this->actingAs($this->teacherAUser)
            ->get(route('guru.parent-links.export', ['scope' => 'all']))
            ->assertOk()
            ->streamedContent();
        $this->assertStringNotContainsString('secret-unsupervised-token-123', $csv);
        $this->assertStringNotContainsString($otherStudentUser->name, $csv);

        // Batch generate & toggle dengan scope=all tidak boleh mengubah token siswa lain
        $this->actingAs($this->teacherAUser)
            ->post(route('guru.parent-links.batch-generate'), [
                'mode' => 'selected',
                'student_ids' => [$otherStudent->id],
                'force_regenerate' => 1,
                'scope' => 'all',
            ])
            ->assertRedirect();

        $this->actingAs($this->teacherAUser)
            ->post(route('guru.parent-links.batch-toggle'), [
                'student_ids' => [$otherStudent->id],
                'is_active' => 0,
                'scope' => 'all',
            ])
            ->assertRedirect();

        $otherStudent->refresh();
        $this->assertSame('secret-unsupervised-token-123', $otherStudent->parent_token);
        $this->assertTrue($otherStudent->is_parent_portal_active);
    }

    public function test_sec04_admin_impersonation_cannot_bypass_maintenance_lock(): void
    {
        PlatformSetting::set('maintenance_lock', '1');

        $this->actingAs($this->adminA)
            ->post(route('impersonate.start', $this->teacherAUser))
            ->assertRedirect();

        $this->actingAs($this->teacherAUser->fresh())
            ->withSession([
                'impersonator_id' => $this->adminA->id,
                'impersonator_original_role' => 'admin-sekolah',
            ])
            ->post(route('profile.contact-preferences'), [
                'wa_number' => '081234567890',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');
    }

    public function test_sec05_simulator_sandbox_student_excluded_from_quota_and_auto_alfa(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-18 18:00:00'));

        $this->assertSame(1, $this->schoolA->students_count);

        $this->actingAs($this->adminA)
            ->get(route('adminsekolah.student-simulator'))
            ->assertOk();

        // Hitungan kuota sekolah tidak boleh bertambah oleh siswa sandbox SIM-PKL-*
        $this->assertSame(1, $this->schoolA->fresh()->students_count);

        $sandboxEmail = app(StudentSimulatorService::class)->sandboxEmail($this->schoolA->id);
        $sandboxUser = User::where('email', $sandboxEmail)->firstOrFail();
        $sandboxSpkl = $sandboxUser->student->studentPkls()->firstOrFail();

        $this->artisan('vokatrack:evaluate-absence')->assertSuccessful();

        $this->assertDatabaseMissing('attendances', [
            'student_pkl_id' => $sandboxSpkl->id,
            'date' => '2026-11-18',
            'status' => 'alfa',
        ]);

        Carbon::setTestNow();
    }

    public function test_sec06_supervision_photos_stored_privately_and_served_only_to_authorized_users(): void
    {
        Storage::fake(SecureFileService::DISK);

        $visit = SupervisionVisit::create([
            'school_id' => $this->schoolA->id,
            'teacher_id' => $this->teacherA->id,
            'company_id' => $this->companyA->id,
            'pkl_period_id' => $this->periodA->id,
            'stage' => 'monitoring_1',
            'visit_date' => Carbon::today()->toDateString(),
            'student_progress_summary' => 'Baik',
            'company_feedback' => 'Disiplin',
            'photo_with_students_path' => "schools/{$this->schoolA->id}/supervisions/students/test.jpg",
        ]);
        Storage::disk(SecureFileService::DISK)->put($visit->photo_with_students_path, $this->makeTinyJpegBytes());

        $otherSchoolAdmin = User::create([
            'school_id' => $this->schoolB->id,
            'name' => 'Admin B',
            'email' => 'adminb@audit.test',
            'password' => bcrypt('SecretPass123!'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);

        $url = route('secure.file', ['type' => 'supervisi-siswa', 'id' => $visit->id]);

        $this->actingAs($this->teacherAUser)->get($url)->assertOk();
        $this->actingAs($this->adminA)->get($url)->assertOk();
        $this->actingAs($this->studentAUser)->get($url)->assertForbidden();
        $this->actingAs($otherSchoolAdmin)->get($url)->assertNotFound();
    }

    public function test_sec07_logged_in_school_b_user_can_verify_school_a_certificate_qr(): void
    {
        $cert = app(CertificateService::class)->generateForStudentPkl($this->spklA, [
            'final_score' => 92.00,
            'final_predicate' => 'Sangat Baik',
            'issued_date' => Carbon::today()->toDateString(),
        ]);

        $userSchoolB = User::create([
            'school_id' => $this->schoolB->id,
            'name' => 'Guru Sekolah B',
            'email' => 'gurub@audit.test',
            'password' => bcrypt('SecretPass123!'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);

        $this->actingAs($userSchoolB)
            ->get(route('public.cert.verify', $cert->uuid))
            ->assertOk()
            ->assertSee($cert->certificate_number)
            ->assertSee($this->studentAUser->name);

        // Pastikan langsung memanggil CertificateService::verifyByUuid juga mengembalikan sertifikat valid
        $this->actingAs($userSchoolB);
        $resolved = app(CertificateService::class)->verifyByUuid($cert->uuid);
        $this->assertNotNull($resolved);
        $this->assertSame($cert->id, $resolved->id);
    }

    public function test_sec08_whatsapp_gateway_reads_platform_setting_keys_and_decrypts_secret(): void
    {
        PlatformSetting::set('wa_provider', 'custom');
        PlatformSetting::set('wa_api_endpoint', 'https://wa.example.test/send-message');
        PlatformSetting::setSecret('wa_api_token', 'decrypted-super-secret-token');

        Http::fake([
            'https://wa.example.test/*' => Http::response(['success' => true], 200),
        ]);

        $ok = app(WhatsAppGatewayService::class)->sendMessage('081234567890', 'Uji kirim');
        $this->assertTrue($ok);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://wa.example.test/send-message'
                && $request->hasHeader('Authorization', 'Bearer decrypted-super-secret-token')
                && ($request->data()['phone'] ?? null) === '6281234567890';
        });
    }

    public function test_lic02_license_database_rejects_suspended_or_expired_already_bound_licenses(): void
    {
        require_once base_path('license-server-aapanel/src/LicenseSigner.php');
        require_once base_path('license-server-aapanel/src/LicenseDatabase.php');

        $sqlitePath = tempnam(sys_get_temp_dir(), 'vt_lic_').'.sqlite';
        try {
            $keys = LicenseSigner::generateKeyPair();
            $db = new LicenseDatabase($sqlitePath);

            $lic = $db->create('SMK Test', '12345678', gmdate('Y-m-d\TH:i:s\Z', time() + 86400), 7);
            $first = $db->verifyRequest($lic['license_key'], 'fp-abc-123', 'smktest.sch.id', '127.0.0.1', $keys['private_key'], 'nonce-1');
            $this->assertSame(200, $first['http_status']);
            $this->assertTrue($first['body']['ok']);
            $this->assertSame('nonce-1', $first['body']['payload']['nonce'] ?? null);

            // Suspend license that is already bound -> must return 403 ok=false!
            $db->updateStatus((int) $lic['id'], 'suspended');
            $suspended = $db->verifyRequest($lic['license_key'], 'fp-abc-123', 'smktest.sch.id', '127.0.0.1', $keys['private_key']);
            $this->assertSame(403, $suspended['http_status']);
            $this->assertFalse($suspended['body']['ok']);
            $this->assertSame('suspended', $suspended['body']['code']);

            // Reactivate but expire -> must return 403 expired!
            $db->updateStatus((int) $lic['id'], 'active');
            $db->updateExpiry((int) $lic['id'], gmdate('Y-m-d\TH:i:s\Z', time() - 3600));
            $expired = $db->verifyRequest($lic['license_key'], 'fp-abc-123', 'smktest.sch.id', '127.0.0.1', $keys['private_key']);
            $this->assertSame(403, $expired['http_status']);
            $this->assertFalse($expired['body']['ok']);
            $this->assertSame('expired', $expired['body']['code']);
        } finally {
            @unlink($sqlitePath);
            @unlink($sqlitePath.'-wal');
            @unlink($sqlitePath.'-shm');
        }
    }

    public function test_bak01_backup_service_rejects_prefix_path_traversal(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(BackupService::class)->createDatabaseBackup('../../public/leak');
    }

    public function test_fe_crit02_sync_pwa_in_tests_serves_dynamic_manifest_without_corrupting_disk(): void
    {
        Storage::fake('public');

        $before = file_get_contents(public_path('manifest.webmanifest'));

        $fakeLogo = UploadedFile::fake()->image('audit_logo.png', 160, 160);
        $path = $fakeLogo->storeAs('branding', 'audit_logo.png', 'public');
        PlatformSetting::set('system_logo', $path);

        $this->artisan('vokatrack:sync-pwa')->assertSuccessful();

        $after = file_get_contents(public_path('manifest.webmanifest'));
        $this->assertSame($before, $after);

        $resp = $this->get('/manifest.webmanifest')->assertOk();
        $this->assertStringContainsString('audit_logo.png', json_encode($resp->json()));
    }

    private function makeTinyPngBytes(): string
    {
        $img = imagecreatetruecolor(16, 16);
        ob_start();
        imagepng($img);
        $bytes = ob_get_clean();
        imagedestroy($img);

        return (string) $bytes;
    }

    private function makeTinyJpegBytes(): string
    {
        $img = imagecreatetruecolor(16, 16);
        ob_start();
        imagejpeg($img, null, 85);
        $bytes = ob_get_clean();
        imagedestroy($img);

        return (string) $bytes;
    }
}
