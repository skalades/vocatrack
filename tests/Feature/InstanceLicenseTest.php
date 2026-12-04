<?php

namespace Tests\Feature;

use App\Services\InstanceLicenseService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use VokaTrack\LicenseServer\LicenseDatabase;
use VokaTrack\LicenseServer\LicenseSigner;

class InstanceLicenseTest extends TestCase
{
    private string $tempLicensePath;

    private string $tempSqlitePath;

    /** @var array{private_key: string, public_key: string, public_key_base64: string} */
    private array $keyPair;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempLicensePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vokatrack_test_license_' . uniqid() . '.lic';
        $this->tempSqlitePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vokatrack_test_server_' . uniqid() . '.sqlite';

        $service = app(InstanceLicenseService::class);
        $this->keyPair = $service->generateKeyPair();

        config([
            'license.enabled' => true,
            'license.key' => 'VKT-TEST-1234-ABCD',
            'license.server_url' => 'https://license.example.test',
            'license.public_key' => $this->keyPair['public_key_base64'],
            'license.storage_path' => $this->tempLicensePath,
            'license.grace_days' => 7,
            'license.warning_days' => 7,
            'license.cache_ttl_seconds' => 0,
            'license.bind_domain' => true,
        ]);

        $service->clearCache();
    }

    protected function tearDown(): void
    {
        foreach ([$this->tempLicensePath, $this->tempSqlitePath, $this->tempSqlitePath . '-wal', $this->tempSqlitePath . '-shm'] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }

        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_redirects_to_locked_page_when_enabled_and_license_missing(): void
    {
        $response = $this->get('/login');
        $response->assertRedirect(route('license.locked'));

        $jsonResponse = $this->getJson('/login');
        $jsonResponse->assertStatus(403)
            ->assertJson([
                'license_locked' => true,
                'license_code' => 'missing_license',
            ]);

        $this->get('/license/locked')
            ->assertOk()
            ->assertSee('Verifikasi Lisensi Diperlukan')
            ->assertSee('MISSING_LICENSE');

        $this->get('/up')->assertOk();
    }

    public function test_allows_access_when_license_disabled(): void
    {
        config(['license.enabled' => false]);

        $this->get('/login')->assertOk();
    }

    public function test_valid_signed_license_grants_access_without_warning(): void
    {
        $service = app(InstanceLicenseService::class);
        $this->installLicenseForCurrentServer($service, [
            'expires_at' => Carbon::now()->addDays(90)->toIso8601String(),
        ]);

        $eval = $service->evaluate(fresh: true);
        $this->assertTrue($eval['valid']);
        $this->assertSame('active', $eval['code']);
        $this->assertFalse($eval['warning']);

        $this->get('/login')->assertOk();
        $this->get('/license/locked')->assertRedirect('/');
    }

    public function test_shows_warning_when_license_near_expiry_within_warning_days(): void
    {
        $service = app(InstanceLicenseService::class);
        $this->installLicenseForCurrentServer($service, [
            'expires_at' => Carbon::now()->addDays(4)->toIso8601String(),
        ]);

        $eval = $service->evaluate(fresh: true);
        $this->assertTrue($eval['valid']);
        $this->assertSame('active', $eval['code']);
        $this->assertTrue($eval['warning']);
        $this->assertNotNull($eval['warning_message']);
        $this->assertFalse($eval['in_grace_period']);
    }

    public function test_keeps_running_during_grace_period_and_locks_after_grace_expires(): void
    {
        $service = app(InstanceLicenseService::class);

        // Expired 2 hari lalu, grace_days = 7 => masih valid dalam masa tenggang
        $this->installLicenseForCurrentServer($service, [
            'expires_at' => Carbon::now()->subDays(2)->toIso8601String(),
            'grace_days' => 7,
        ]);

        $evalGrace = $service->evaluate(fresh: true);
        $this->assertTrue($evalGrace['valid']);
        $this->assertSame('grace_period', $evalGrace['code']);
        $this->assertTrue($evalGrace['in_grace_period']);
        $this->assertTrue($evalGrace['warning']);

        // Expired 10 hari lalu, grace_days = 7 => terkunci
        $this->installLicenseForCurrentServer($service, [
            'expires_at' => Carbon::now()->subDays(10)->toIso8601String(),
            'grace_days' => 7,
        ]);

        $evalExpired = $service->evaluate(fresh: true);
        $this->assertFalse($evalExpired['valid']);
        $this->assertSame('expired', $evalExpired['code']);
        $this->get('/login')->assertRedirect(route('license.locked'));
    }

    public function test_locks_immediately_if_copied_to_different_server_fingerprint(): void
    {
        $service = app(InstanceLicenseService::class);
        $this->installLicenseForCurrentServer($service, [
            'fingerprint' => hash('sha256', 'server-sekolah-lain'),
        ]);

        $eval = $service->evaluate(fresh: true);
        $this->assertFalse($eval['valid']);
        $this->assertSame('fingerprint_mismatch', $eval['code']);
        $this->get('/login')->assertRedirect(route('license.locked'));
    }

    public function test_locks_immediately_if_domain_differs_from_bound_domain(): void
    {
        $service = app(InstanceLicenseService::class);
        $this->installLicenseForCurrentServer($service, [
            'domain' => 'smk-lain.sch.id',
        ]);

        $eval = $service->evaluate(fresh: true);
        $this->assertFalse($eval['valid']);
        $this->assertSame('domain_mismatch', $eval['code']);
    }

    public function test_rejects_tampered_license_file_edited_by_root(): void
    {
        $service = app(InstanceLicenseService::class);
        $this->installLicenseForCurrentServer($service, [
            'expires_at' => Carbon::now()->addDays(10)->toIso8601String(),
        ]);

        // Simulasi pihak dengan akses root memodifikasi expires_at di storage/app/license.lic
        $doc = json_decode((string) file_get_contents($this->tempLicensePath), true);
        $doc['payload']['expires_at'] = Carbon::now()->addYears(10)->toIso8601String();
        file_put_contents($this->tempLicensePath, json_encode($doc));

        $eval = $service->evaluate(fresh: true);
        $this->assertFalse($eval['valid']);
        $this->assertSame('invalid_signature', $eval['code']);
    }

    public function test_preserves_existing_valid_license_when_vps_unreachable(): void
    {
        $service = app(InstanceLicenseService::class);
        $this->installLicenseForCurrentServer($service, [
            'expires_at' => Carbon::now()->addDays(30)->toIso8601String(),
        ]);

        Http::fake(fn () => throw new \RuntimeException('Connection timed out'));

        $syncResult = $service->syncWithServer();
        $this->assertFalse($syncResult['ok']);
        $this->assertSame('unreachable', $syncResult['code']);

        // Operasional tetap jalan dengan token lokal
        $eval = $service->evaluate(fresh: true);
        $this->assertTrue($eval['valid']);
        $this->assertSame('active', $eval['code']);
    }

    public function test_end_to_end_integration_with_aapanel_license_server_and_anti_copy_binding(): void
    {
        require_once base_path('services/license-server/src/LicenseSigner.php');
        require_once base_path('services/license-server/src/LicenseDatabase.php');

        $serverKeys = LicenseSigner::generateKeyPair();
        config(['license.public_key' => $serverKeys['public_key_base64']]);

        $db = new LicenseDatabase($this->tempSqlitePath);
        $created = $db->create(
            'SMKN 4 Bombana',
            '40404040',
            Carbon::now()->addYear()->toIso8601String(),
            7,
            'Kontrak uji coba'
        );

        $service = app(InstanceLicenseService::class);
        $fp = $service->getServerFingerprint();
        $domain = $service->getCurrentDomain();

        // 1. Aktivasi pertama dari server sekolah sah -> mengikat fingerprint & domain
        $firstResponse = $db->verifyRequest($created['license_key'], $fp, $domain, '103.10.10.1', $serverKeys['private_key']);
        $this->assertSame(200, $firstResponse['http_status']);
        $this->assertTrue($firstResponse['body']['ok']);

        Http::fake([
            'https://license.example.test/api/v1/license/verify' => Http::response($firstResponse['body'], 200),
        ]);

        $sync = $service->syncWithServer($created['license_key']);
        $this->assertTrue($sync['ok']);
        $this->assertSame('active', $sync['code']);
        $this->assertTrue($service->evaluate(fresh: true)['valid']);

        // 2. Percobaan copy ke server sekolah lain (fingerprint berbeda) -> DITOLAK & tercatat alert mismatch
        $intruderResponse = $db->verifyRequest(
            $created['license_key'],
            hash('sha256', 'server-pencuri'),
            'bajakan.sch.id',
            '202.99.1.5',
            $serverKeys['private_key']
        );
        $this->assertSame(403, $intruderResponse['http_status']);
        $this->assertSame('fingerprint_mismatch', $intruderResponse['body']['code']);

        $rowAfterMismatch = $db->findByKey($created['license_key']);
        $this->assertNotNull($rowAfterMismatch['last_mismatch_at']);
        $this->assertSame('bajakan.sch.id', $rowAfterMismatch['last_mismatch_domain']);

        // 3. Developer melakukan Suspend dari VPS -> sync berikutnya langsung mengunci server sekolah
        $db->updateStatus((int) $rowAfterMismatch['id'], 'suspended');
        $suspendResponse = $db->verifyRequest($created['license_key'], $fp, $domain, '103.10.10.1', $serverKeys['private_key']);
        $this->assertSame(200, $suspendResponse['http_status']);
        $this->assertSame('suspended', $suspendResponse['body']['payload']['status']);

        $installSuspended = $service->installSignedToken([
            'payload' => $suspendResponse['body']['payload'],
            'signature' => $suspendResponse['body']['signature'],
        ]);
        $this->assertTrue($installSuspended['ok']);
        $this->assertFalse($service->evaluate(fresh: true)['valid']);
        $this->assertSame('suspended', $service->evaluate(fresh: true)['code']);

        // 4. Developer klik Reset Binding + Aktifkan kembali -> server baru bisa aktivasi
        $db->updateStatus((int) $rowAfterMismatch['id'], 'active');
        $db->resetBinding((int) $rowAfterMismatch['id']);
        $newServerFp = hash('sha256', 'server-resmi-baru');
        $migratedResponse = $db->verifyRequest($created['license_key'], $newServerFp, 'baru.sch.id', '103.10.10.2', $serverKeys['private_key']);
        $this->assertSame(200, $migratedResponse['http_status']);
        $this->assertSame($newServerFp, $migratedResponse['body']['payload']['fingerprint']);
    }

    private function installLicenseForCurrentServer(InstanceLicenseService $service, array $overrides = []): void
    {
        $payload = array_merge([
            'license_key' => 'VKT-TEST-1234-ABCD',
            'school_name' => 'SMKN 1 Uji Coba',
            'npsn' => '12345678',
            'fingerprint' => $service->getServerFingerprint(),
            'domain' => $service->getCurrentDomain(),
            'status' => 'active',
            'expires_at' => Carbon::now()->addDays(60)->toIso8601String(),
            'grace_days' => 7,
            'issued_at' => Carbon::now()->toIso8601String(),
        ], $overrides);

        $signature = $service->signPayload($payload, $this->keyPair['private_key']);
        $result = $service->installSignedToken([
            'payload' => $payload,
            'signature' => $signature,
        ]);

        $this->assertTrue($result['ok'], $result['message']);
    }
}
