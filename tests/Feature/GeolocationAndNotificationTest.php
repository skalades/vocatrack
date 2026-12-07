<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\Company;
use App\Models\Journal;
use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentPkl;
use App\Models\Supervisor;
use App\Models\Teacher;
use App\Models\User;
use App\Services\GeolocationGuardService;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class GeolocationAndNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected School $school;
    protected User $teacherUser;
    protected Teacher $teacher;
    protected User $dudiUser;
    protected Supervisor $supervisor;
    protected Company $company;
    protected User $studentUser;
    protected Student $student;
    protected StudentPkl $spkl;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::create([
            'npsn' => '12345678',
            'name' => 'SMK Negeri 1 Test',
            'email' => 'smkn1@test.sch.id',
            'address' => 'Jl. Pendidikan No. 1',
            'phone' => '021-998877',
            'is_active' => true,
        ]);

        $this->teacherUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Guru Pembimbing',
            'email' => 'guru@smkn1test.sch.id',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        $this->teacher = Teacher::create([
            'user_id' => $this->teacherUser->id,
            'school_id' => $this->school->id,
            'nip' => '198001012010011001',
        ]);

        $this->company = Company::create([
            'school_id' => $this->school->id,
            'name' => 'PT Mitra Industri',
            'address' => 'Kawasan Industri',
            'contact_person' => 'Budi Mentor',
            'phone' => '081234567890',
            'gps_enabled' => true,
            'work_days' => '5_days',
            'latitude' => -6.200000,
            'longitude' => 106.816666,
            'radius_meters' => 100,
            'is_pkl_started' => true,
        ]);

        $this->dudiUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Mentor DU/DI',
            'email' => 'mentor@mitra.com',
            'password' => bcrypt('password'),
            'role' => 'pembimbing-dudi',
            'is_active' => true,
        ]);
        $this->supervisor = Supervisor::create([
            'user_id' => $this->dudiUser->id,
            'company_id' => $this->company->id,
            'position' => 'Senior Lead',
        ]);

        $this->studentUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Siswa PKL Test',
            'email' => 'siswa@smkn1test.sch.id',
            'password' => bcrypt('password'),
            'role' => 'siswa',
            'is_active' => true,
        ]);
        $major = Major::create(['school_id' => $this->school->id, 'name' => 'RPL', 'code' => 'RPL']);
        $class = SchoolClass::create(['school_id' => $this->school->id, 'major_id' => $major->id, 'name' => 'XII RPL 1', 'grade_level' => 'XII', 'academic_year' => '2026/2027']);
        $this->student = Student::create(['user_id' => $this->studentUser->id, 'class_id' => $class->id, 'nisn' => '1234567890', 'nis' => '12345']);

        $period = PklPeriod::create([
            'school_id' => $this->school->id,
            'name' => 'Semester Gasal 2026',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
            'is_active' => true,
        ]);

        $this->spkl = StudentPkl::create([
            'school_id' => $this->school->id,
            'student_id' => $this->student->id,
            'company_id' => $this->company->id,
            'teacher_id' => $this->teacher->id,
            'pkl_period_id' => $period->id,
            'status' => 'active',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
        ]);
    }

    public function test_geolocation_guard_detects_mock_and_blocks_weak_accuracy(): void
    {
        $service = new GeolocationGuardService();

        // 1. Accuracy guard
        $accHigh = $service->validateAccuracy(15);
        $this->assertFalse($accHigh['is_blocked']);
        $this->assertEquals('accurate', $accHigh['level']);

        $accWeak = $service->validateAccuracy(120);
        $this->assertTrue($accWeak['is_blocked']);
        $this->assertEquals('weak', $accWeak['level']);

        // 2. Mock GPS detection
        $this->assertTrue($service->detectMockLocation(['is_mocked' => 1]));
        $this->assertTrue($service->detectMockLocation(['accuracy' => 0.0, 'latitude' => -6.2]));
        $this->assertTrue($service->detectMockLocation(['accuracy' => -5.0, 'latitude' => -6.2]));
        $this->assertTrue($service->detectMockLocation(['latitude' => 0.0, 'longitude' => 0.0]));
        $this->assertTrue($service->detectMockLocation(['accuracy' => 15000.0]));
        $this->assertTrue($service->detectMockLocation(['accuracy' => 20.0, 'latitude' => -6.2], 'Mozilla/5.0 (Linux; Android 10; FakeGPS App)'));
        $this->assertFalse($service->detectMockLocation(['accuracy' => 20.0, 'latitude' => -6.2], 'Mozilla/5.0 (iPhone; CPU iPhone OS 16_0 like Mac OS X)'));
    }

    public function test_checkin_blocks_weak_gps_accuracy_over_threshold(): void
    {
        Carbon::setTestNow('2026-08-10 07:30:00');

        $response = $this->actingAs($this->studentUser)
            ->post(route('student.checkin'), [
                'latitude' => -6.200000,
                'longitude' => 106.816666,
                'accuracy' => 150, // Exceeds 80m threshold
            ]);

        $response->assertSessionHasErrors('accuracy');

        Carbon::setTestNow();
    }

    public function test_checkin_saves_accuracy_and_flags_mock_location(): void
    {
        Carbon::setTestNow('2026-08-10 07:30:00');

        $response = $this->actingAs($this->studentUser)
            ->post(route('student.checkin'), [
                'latitude' => -6.200000,
                'longitude' => 106.816666,
                'accuracy' => 25,
                'is_mocked' => 1,
            ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('attendances', [
            'student_pkl_id' => $this->spkl->id,
            'accuracy_meters' => 25,
            'is_mock_detected' => 1,
        ]);

        Carbon::setTestNow();
    }

    public function test_checkin_when_gps_enabled_is_false_allows_flexible_radius(): void
    {
        Carbon::setTestNow('2026-08-11 07:30:00');

        // Turn OFF GPS validation for this company
        $this->company->update(['gps_enabled' => false]);

        // Student checks in far away (e.g. 50km away) without reason
        $response = $this->actingAs($this->studentUser)
            ->post(route('student.checkin'), [
                'latitude' => -6.900000,
                'longitude' => 107.600000,
                'accuracy' => 20,
            ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('attendances', [
            'student_pkl_id' => $this->spkl->id,
            'is_within_radius' => 1,
            'status' => 'hadir',
        ]);

        Carbon::setTestNow();
    }

    public function test_journal_and_request_approval_dispatch_in_app_notifications(): void
    {
        // 1. Journal Approval Notification
        $journal = Journal::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'date' => '2026-08-01',
            'activity_description' => 'Mengerjakan fitur A',
            'status' => 'submitted',
        ]);

        $this->actingAs($this->dudiUser)
            ->post(route('dudi.journals.process', $journal), [
                'action' => 'approve',
                'notes' => 'Kerja bagus',
            ]);

        // Student should have 1 unread notification
        $this->assertEquals(1, $this->studentUser->unreadNotifications()->count());
        $notif = $this->studentUser->notifications()->first();
        $this->assertEquals('journal_status', $notif->data['type']);

        // 2. Attendance Request Approval Notification
        $attReq = AttendanceRequest::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'type' => 'izin',
            'start_date' => '2026-08-05',
            'end_date' => '2026-08-05',
            'reason' => 'Ada acara',
            'status' => 'pending',
        ]);

        $this->actingAs($this->teacherUser)
            ->post(route('guru.requests.process', $attReq), [
                'action' => 'approve',
            ]);

        $this->assertEquals(2, $this->studentUser->unreadNotifications()->count());

        // 3. Mark All As Read endpoint
        $this->actingAs($this->studentUser)
            ->post(route('notifications.read-all'))
            ->assertRedirect();

        $this->assertEquals(0, $this->studentUser->unreadNotifications()->count());
    }

    public function test_geolocation_guard_applies_bounded_accuracy_buffer_for_indoor_drift(): void
    {
        $service = new GeolocationGuardService();

        // ~111m di utara company (-6.200000 -> -6.199000), radius dasar 100m
        $withinBuffered = $service->evaluateCheckinLocation($this->company, [
            'latitude' => -6.199000,
            'longitude' => 106.816666,
            'accuracy' => 30, // buffer = min(30, 25) = 25m -> radius efektif = 125m
        ]);
        $this->assertTrue($withinBuffered['is_within_radius']);
        $this->assertEquals(125.0, $withinBuffered['effective_radius_meters']);
        $this->assertEquals(25.0, $withinBuffered['accuracy_buffer_meters']);

        // ~144m di utara (-6.198700), akurasi 60m -> buffer tetap dibatasi 25m (radius efektif 125m) -> harus tetap luar radius
        $outsideBuffered = $service->evaluateCheckinLocation($this->company, [
            'latitude' => -6.198700,
            'longitude' => 106.816666,
            'accuracy' => 60,
        ]);
        $this->assertFalse($outsideBuffered['is_within_radius']);
        $this->assertEquals(125.0, $outsideBuffered['effective_radius_meters']);
    }

    public function test_geolocation_guard_rejects_unconfigured_company_coordinates_instead_of_null_island(): void
    {
        $this->company->update([
            'gps_enabled' => true,
            'latitude' => null,
            'longitude' => null,
        ]);

        $service = new GeolocationGuardService();

        $this->expectException(ValidationException::class);
        try {
            $service->evaluateCheckinLocation($this->company->fresh(), [
                'latitude' => -7.2188,
                'longitude' => 107.9045,
                'accuracy' => 15,
            ]);
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('location', $e->errors());
            $this->assertStringContainsString('belum dikonfigurasi', $e->errors()['location'][0]);
            throw $e;
        }
    }

    public function test_company_validation_enforces_valid_coordinates_and_normalizes_pasted_inputs(): void
    {
        $admin = User::create([
            'school_id' => $this->school->id,
            'name' => 'Admin Sekolah Test',
            'email' => 'admin.geo@smkn1test.sch.id',
            'password' => bcrypt('password'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);

        // 1. gps_enabled=1 tanpa koordinat harus ditolak
        $this->actingAs($admin)
            ->post(route('adminsekolah.companies.store'), [
                'name' => 'PT Tanpa Koordinat',
                'address' => 'Jl. Merdeka 1',
                'contact_person' => 'PIC',
                'phone' => '0812345',
                'work_days' => '5_days',
                'gps_enabled' => 1,
                'latitude' => '',
                'longitude' => '',
            ])
            ->assertSessionHasErrors(['latitude', 'longitude']);

        // 2. Koordinat tertukar (lat=107.90 melebihi 90) harus ditolak
        $this->actingAs($admin)
            ->post(route('adminsekolah.companies.store'), [
                'name' => 'PT Koordinat Tertukar',
                'address' => 'Jl. Merdeka 2',
                'contact_person' => 'PIC',
                'phone' => '0812345',
                'work_days' => '5_days',
                'gps_enabled' => 1,
                'latitude' => '107.9045',
                'longitude' => '-7.2188',
            ])
            ->assertSessionHasErrors(['latitude']);

        // 3. Koordinat (0, 0) saat gps_enabled=1 harus ditolak
        $this->actingAs($admin)
            ->post(route('adminsekolah.companies.store'), [
                'name' => 'PT Null Island',
                'address' => 'Jl. Merdeka 3',
                'contact_person' => 'PIC',
                'phone' => '0812345',
                'work_days' => '5_days',
                'gps_enabled' => 1,
                'latitude' => '0',
                'longitude' => '0',
            ])
            ->assertSessionHasErrors(['latitude']);

        // 4. Paste gabungan "lat, lng" ke kolom latitude otomatis dipisahkan
        $this->actingAs($admin)
            ->post(route('adminsekolah.companies.store'), [
                'name' => 'PT Paste Gabungan',
                'address' => 'Jl. Merdeka 4',
                'contact_person' => 'PIC',
                'phone' => '0812345',
                'work_days' => '5_days',
                'gps_enabled' => 1,
                'latitude' => '-7.218800, 107.904500',
                'longitude' => '',
                'radius_meters' => 120,
            ])
            ->assertSessionHasNoErrors();

        $pasted = Company::where('name', 'PT Paste Gabungan')->firstOrFail();
        $this->assertEqualsWithDelta(-7.2188, $pasted->latitude, 0.00001);
        $this->assertEqualsWithDelta(107.9045, $pasted->longitude, 0.00001);

        // 5. Koma desimal Indonesia dinormalisasi otomatis
        $this->actingAs($admin)
            ->post(route('adminsekolah.companies.store'), [
                'name' => 'PT Koma Indonesia',
                'address' => 'Jl. Merdeka 5',
                'contact_person' => 'PIC',
                'phone' => '0812345',
                'work_days' => '5_days',
                'gps_enabled' => 1,
                'latitude' => '-7,209255',
                'longitude' => '107,888558',
                'radius_meters' => 100,
            ])
            ->assertSessionHasNoErrors();

        $commaCompany = Company::where('name', 'PT Koma Indonesia')->firstOrFail();
        $this->assertEqualsWithDelta(-7.209255, $commaCompany->latitude, 0.000001);
        $this->assertEqualsWithDelta(107.888558, $commaCompany->longitude, 0.000001);
    }

    public function test_student_views_and_sw_use_hardened_geolocation_config(): void
    {
        // Company bebas radius tanpa koordinat tidak boleh fallback ke koordinat Jakarta
        $this->company->update([
            'gps_enabled' => false,
            'latitude' => null,
            'longitude' => null,
        ]);

        $homeHtml = $this->actingAs($this->studentUser)
            ->get(route('student.home'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('const isHomeGpsEnabled = false;', $homeHtml);
        $this->assertStringContainsString('const hasCompanyCoords = false;', $homeHtml);
        $this->assertStringContainsString('const targetLat = null;', $homeHtml);
        $this->assertStringNotContainsString('-6.200000', $homeHtml);

        $attHtml = $this->actingAs($this->studentUser)
            ->get(route('student.attendance'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('id="btn-recalibrate-gps"', $attHtml);
        $this->assertStringContainsString('Gunakan Lokasi Tepat', $attHtml);

        // Service Worker tidak boleh meng-cache halaman /siswa/absensi
        $swContent = file_get_contents(public_path('sw.js'));
        $this->assertIsString($swContent);
        $this->assertStringNotContainsString('|absensi|', $swContent);
    }
}
