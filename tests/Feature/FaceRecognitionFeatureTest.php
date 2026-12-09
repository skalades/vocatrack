<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Company;
use App\Models\FaceCalibrationRun;
use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\PlatformSetting;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\StudentFaceProfile;
use App\Models\StudentFaceSample;
use App\Models\StudentPkl;
use App\Models\Supervisor;
use App\Models\Teacher;
use App\Models\User;
use App\Services\AdminAttendanceMonitoringService;
use App\Services\FaceCalibrationService;
use App\Services\FaceRecognitionService;
use App\Services\SecureFileService;
use App\Services\WhatsAppGatewayService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FaceRecognitionFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected School $school;

    protected User $superAdmin;

    protected User $adminSekolah;

    protected User $teacherUser;

    protected Teacher $teacher;

    protected User $studentUser;

    protected Student $student;

    protected Company $company;

    protected StudentPkl $spkl;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(SecureFileService::DISK);
        Storage::fake(SecureFileService::LEGACY_DISK);
        WhatsAppGatewayService::fake();

        $this->superAdmin = User::create([
            'name' => 'Super Administrator',
            'email' => 'superadmin@vokatrack.test',
            'password' => bcrypt('password'),
            'role' => 'super-admin',
            'is_active' => true,
        ]);

        $this->school = School::create([
            'name' => 'SMK Negeri 2 Garut',
            'npsn' => '20209203',
            'email' => 'info@smkn2garut.sch.id',
            'address' => 'Jl. Suherman No. 90',
            'phone' => '0262-233131',
            'is_active' => true,
        ]);

        $this->adminSekolah = User::create([
            'school_id' => $this->school->id,
            'name' => 'Admin SMK 2',
            'email' => 'admin@smkn2garut.sch.id',
            'password' => bcrypt('password'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);

        $major = Major::create([
            'school_id' => $this->school->id,
            'code' => 'RPL',
            'name' => 'Rekayasa Perangkat Lunak',
        ]);

        $class = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $major->id,
            'name' => 'XII RPL 1',
            'grade_level' => 'XII',
            'academic_year' => '2026/2027',
        ]);

        $this->teacherUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Guru Pembimbing RPL',
            'email' => 'guru@smkn2garut.sch.id',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        $this->teacher = Teacher::create([
            'user_id' => $this->teacherUser->id,
            'nip' => '198601012010011001',
        ]);

        $this->company = Company::create([
            'school_id' => $this->school->id,
            'name' => 'PT Telkom Akses Garut',
            'address' => 'Jl. Ciledug Garut',
            'contact_person' => 'Budi PIC',
            'phone' => '081234567890',
            'work_days' => '5_days',
            'gps_enabled' => true,
            'latitude' => -7.2162,
            'longitude' => 107.9015,
            'radius_meters' => 150,
            'is_pkl_started' => true,
            'override_hours' => true,
            'custom_work_hours' => json_encode([
                'checkin_start' => '06:00:00',
                'checkin_late' => '08:00:00',
                'checkin_alfa' => '11:00:00',
                'checkout_start' => '15:30:00',
            ]),
        ]);

        $period = PklPeriod::create([
            'school_id' => $this->school->id,
            'name' => 'Periode PKL 2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'is_active' => true,
        ]);

        $this->studentUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Rizky Pratama',
            'email' => 'rizky@siswa.smkn2garut.sch.id',
            'password' => bcrypt('password'),
            'role' => 'siswa',
            'is_active' => true,
        ]);

        $this->student = Student::create([
            'user_id' => $this->studentUser->id,
            'class_id' => $class->id,
            'nis' => '22001',
            'nisn' => '0089876543',
        ]);

        $this->spkl = StudentPkl::create([
            'school_id' => $this->school->id,
            'student_id' => $this->student->id,
            'company_id' => $this->company->id,
            'pkl_period_id' => $period->id,
            'teacher_id' => $this->teacher->id,
            'status' => 'active',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        WhatsAppGatewayService::resetFake();
        parent::tearDown();
    }

    /**
     * Buat vektor 128 dimensi bernilai spesifik untuk pengujian matematika cosine similarity.
     *
     * @return array<int, float>
     */
    protected function makeBasisEmbedding(int $dominantAxis, float $noise = 0.02): array
    {
        $vec = array_fill(0, 128, $noise);
        $vec[$dominantAxis % 128] = 1.0;

        return FaceRecognitionService::normalizeVector($vec);
    }

    protected function makeSampleSelfieDataUri(): string
    {
        $img = imagecreatetruecolor(120, 120);
        $bg = imagecolorallocate($img, 40, 110, 180);
        imagefill($img, 0, 0, $bg);
        ob_start();
        imagejpeg($img, null, 85);
        $bytes = ob_get_clean();
        imagedestroy($img);

        return 'data:image/jpeg;base64,'.base64_encode($bytes);
    }

    public function test_two_layer_gating_blocks_admin_until_superadmin_enables_feature(): void
    {
        $this->assertFalse($this->school->isFaceRecognitionEntitled());
        $this->assertSame('off', $this->school->getFaceRecognitionEffectiveMode());

        // Admin Sekolah mencoba menyalakan saat SuperAdmin masih OFF -> ditolak
        $blockedResp = $this->actingAs($this->adminSekolah)->post(route('adminsekolah.settings.face-recognition'), [
            'face_recognition_mode' => 'soft',
            'face_recognition_scope' => 'checkin_only',
            'face_recognition_threshold' => 60,
            'face_recognition_auto_sample' => '1',
        ]);
        $blockedResp->assertSessionHas('error');
        $this->assertSame('off', $this->school->fresh()->getFaceRecognitionEffectiveMode());

        // Halaman kalibrasi juga tertutup bila SuperAdmin belum mengaktifkan
        $this->actingAs($this->adminSekolah)
            ->get(route('adminsekolah.face-calibration'))
            ->assertRedirect(route('adminsekolah.settings'));

        // SuperAdmin mengaktifkan feature_face_recognition untuk sekolah ini
        $this->actingAs($this->superAdmin)->put(route('superadmin.schools.update-features', $this->school), [
            'feature_checkin_selfie' => '1',
            'feature_checkin_geofence' => '1',
            'feature_checkout_selfie' => '1',
            'feature_checkout_geofence' => '1',
            'feature_whatsapp' => '1',
            'feature_journal_photo' => '1',
            'feature_parent_portal' => '1',
            'feature_face_recognition' => '1',
        ])->assertSessionHas('success');

        $this->assertTrue($this->school->fresh()->isFaceRecognitionEntitled());

        // Admin Sekolah kini dapat memilih Soft Mode & membuka halaman kalibrasi
        $this->actingAs($this->adminSekolah)->post(route('adminsekolah.settings.face-recognition'), [
            'face_recognition_mode' => 'soft',
            'face_recognition_scope' => 'checkin_and_checkout',
            'face_recognition_threshold' => 62,
            'face_recognition_auto_sample' => '1',
        ])->assertSessionHas('success');

        $freshSchool = $this->school->fresh();
        $this->assertSame('soft', $freshSchool->getFaceRecognitionEffectiveMode());
        $this->assertSame(62.0, $freshSchool->getFaceRecognitionThreshold());
        $this->assertTrue($freshSchool->isFaceRecognitionActiveForCheckout());

        Http::fake([
            '*/health' => Http::response(['status' => 'ok', 'ready' => true, 'model' => 'buffalo_l'], 200),
        ]);

        $calibrationResp = $this->actingAs($this->adminSekolah)
            ->get(route('adminsekolah.face-calibration'))
            ->assertOk()
            ->assertSee('Analisis & Kalibrasi Wajah Presensi Siswa');

        $this->assertSame(
            1,
            substr_count($calibrationResp->getContent(), 'let currentLightboxScale'),
            'Komponen image-lightbox harus dirender tepat 1 kali agar tidak memicu SyntaxError duplikat.'
        );

        // Jika SuperAdmin mematikan Global Kill-Switch, mode efektif otomatis OFF tanpa menghapus pilihan sekolah
        PlatformSetting::set('face_recognition_global_enabled', '0');
        $this->assertSame('off', $this->school->fresh()->getFaceRecognitionEffectiveMode());
        PlatformSetting::set('face_recognition_global_enabled', '1');
        $this->assertSame('soft', $this->school->fresh()->getFaceRecognitionEffectiveMode());
    }

    public function test_historical_calibration_filters_outliers_and_recalculates_without_rescanning_images(): void
    {
        SchoolSetting::updateOrCreate(
            ['school_id' => $this->school->id, 'key' => 'feature_face_recognition'],
            ['value' => '1']
        );

        // Siapkan 4 foto historis wajah asli siswa (axis 0) + 1 foto anomali titip absen (axis 45, ortogonal)
        $dates = ['2026-11-10', '2026-11-11', '2026-11-12', '2026-11-13', '2026-11-14'];
        $paths = [];
        foreach ($dates as $idx => $d) {
            $path = "schools/{$this->school->id}/attendances/2026/hist_{$idx}.jpg";
            Storage::disk(SecureFileService::DISK)->put($path, 'fake-jpeg-binary-'.$idx);
            $paths[$idx] = $path;

            Attendance::create([
                'school_id' => $this->school->id,
                'student_pkl_id' => $this->spkl->id,
                'date' => $d,
                'status' => 'hadir',
                'checkin_time' => '07:15:00',
                'checkin_photo_path' => $path,
                'is_within_radius' => true,
            ]);
        }

        $realEmb = $this->makeBasisEmbedding(0, 0.01);
        $impostorEmb = $this->makeBasisEmbedding(45, -0.01);

        $callIndex = 0;
        Http::fake([
            '*/extract' => function () use (&$callIndex, $realEmb, $impostorEmb) {
                $isOutlier = ($callIndex === 2); // Foto ke-3 adalah wajah orang lain
                $callIndex++;

                return Http::response([
                    'status' => 'ok',
                    'face_count' => 1,
                    'quality_score' => $isOutlier ? 80.0 : (75.0 + $callIndex),
                    'det_score' => 0.92,
                    'embedding' => $isOutlier ? $impostorEmb : $realEmb,
                    'model_version' => 'buffalo_l_v1',
                ], 200);
            },
        ]);

        // Jalankan batch analisis historis (Hari 1 s.d. Hari Ini)
        $run = FaceCalibrationRun::create([
            'school_id' => $this->school->id,
            'triggered_by' => $this->adminSekolah->id,
            'run_type' => FaceCalibrationRun::TYPE_ANALYZE_NEW,
            'status' => FaceCalibrationRun::STATUS_QUEUED,
        ]);

        app(FaceCalibrationService::class)->executeCalibrationRun($run);
        $run->refresh();

        $this->assertSame(FaceCalibrationRun::STATUS_COMPLETED, $run->status);
        $this->assertSame(5, $run->processed_photos);
        $this->assertSame(5, $callIndex);

        $profile = StudentFaceProfile::where('student_pkl_id', $this->spkl->id)->first();
        $this->assertNotNull($profile);
        $this->assertSame(StudentFaceProfile::STATUS_NEEDS_REVIEW, $profile->status);
        $this->assertSame(4, $profile->samples_count);
        $this->assertSame(1, $profile->outliers_count);

        $outlierSample = StudentFaceSample::where('photo_path', $paths[2])->first();
        $this->assertNotNull($outlierSample);
        $this->assertFalse($outlierSample->is_included);
        $this->assertSame(StudentFaceSample::REASON_OUTLIER, $outlierSample->excluded_reason);

        // Hitung ulang semua sampel via Controller: TIDAK boleh memanggil HTTP /extract lagi!
        $extractCountBeforeRecalc = $callIndex;
        $this->actingAs($this->adminSekolah)->post(route('adminsekolah.face-calibration.run'), [
            'run_type' => FaceCalibrationRun::TYPE_RECALCULATE,
        ])->assertSessionHas('success');

        $this->assertSame($extractCountBeforeRecalc, $callIndex);

        // Admin Sekolah mengecualikan manual sampel outlier tersebut -> status profil bersih menjadi READY
        $this->actingAs($this->adminSekolah)->postJson(
            route('adminsekolah.face-calibration.sample-toggle', $outlierSample),
            ['action' => 'exclude']
        )->assertOk();

        $this->assertSame(StudentFaceProfile::STATUS_READY, $profile->fresh()->status);
        $this->assertSame(0, $profile->fresh()->outliers_count);
    }

    public function test_soft_mode_flags_mismatch_and_exposes_side_by_side_comparison_while_strict_mode_rejects(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-18 07:10:00'));

        SchoolSetting::updateOrCreate(['school_id' => $this->school->id, 'key' => 'feature_face_recognition'], ['value' => '1']);
        SchoolSetting::updateOrCreate(['school_id' => $this->school->id, 'key' => 'face_recognition_mode'], ['value' => 'soft']);
        SchoolSetting::updateOrCreate(['school_id' => $this->school->id, 'key' => 'face_recognition_threshold'], ['value' => '60']);

        $anchorPath = "schools/{$this->school->id}/attendances/2026/anchor.jpg";
        Storage::disk(SecureFileService::DISK)->put($anchorPath, 'anchor-photo-bytes');

        $anchorEmb = $this->makeBasisEmbedding(0);
        $anchorSample = StudentFaceSample::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'photo_source' => StudentFaceSample::SOURCE_CHECKIN,
            'photo_path' => $anchorPath,
            'captured_date' => '2026-11-01',
            'embedding' => $anchorEmb,
            'face_count' => 1,
            'quality_score' => 91.5,
            'is_included' => true,
            'is_anchor' => true,
        ]);

        StudentFaceProfile::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'status' => StudentFaceProfile::STATUS_READY,
            'centroid_embedding' => $anchorEmb,
            'anchor_sample_id' => $anchorSample->id,
            'samples_count' => 3,
            'outliers_count' => 0,
            'consistency_score' => 100.0,
            'last_calibrated_at' => now(),
        ]);

        Http::fake([
            '*/verify' => Http::response([
                'status' => 'mismatch',
                'matched' => false,
                'face_count' => 1,
                'similarity_score' => 38.0,
                'raw_cosine' => 0.228,
                'quality_score' => 82.0,
                'embedding' => $this->makeBasisEmbedding(33),
                'model_version' => 'buffalo_l_v1',
            ], 200),
        ]);

        // 1. SOFT MODE: Presensi tetap lolos masuk, namun ditandai [FLAG] Wajah Tidak Cocok - 38%
        $resp = $this->actingAs($this->studentUser)->post(route('student.checkin'), [
            'latitude' => -7.2162,
            'longitude' => 107.9015,
            'accuracy' => 12,
            'photo' => $this->makeSampleSelfieDataUri(),
        ]);
        $resp->assertSessionHas('success');

        $attendance = Attendance::where('student_pkl_id', $this->spkl->id)->forDate('2026-11-18')->first();
        $this->assertNotNull($attendance);
        $this->assertSame(Attendance::FACE_STATUS_MISMATCH, $attendance->checkin_face_status);
        $this->assertSame(38.0, $attendance->checkin_face_score);
        $this->assertSame($anchorSample->id, $attendance->checkin_face_matched_sample_id);
        $this->assertTrue($attendance->isAnyFaceFlagged());
        $this->assertStringContainsString('[FLAG] Wajah Tidak Cocok - 38%', (string) $attendance->checkout_notes);

        // Monitoring Admin Sekolah menyajikan flag & URL foto referensi untuk modal side-by-side
        $monitoring = app(AdminAttendanceMonitoringService::class)->getDailyMonitoringData($this->school->id, [
            'date' => '2026-11-18',
            'compliance' => 'face_flagged',
        ]);
        $this->assertSame(1, $monitoring['stats']['face_flagged']);
        $this->assertCount(1, $monitoring['rows']);
        $this->assertTrue($monitoring['rows'][0]['is_face_flagged']);
        $this->assertSame('[FLAG] Wajah Tidak Cocok - 38%', $monitoring['rows'][0]['checkin_face_flag_label']);
        $this->assertNotEmpty($monitoring['rows'][0]['face_reference_photo_url']);

        // Monitoring Guru Pembimbing merender badge merah [FLAG] Wajah Tidak Cocok - 38%
        $this->actingAs($this->teacherUser)
            ->get(route('guru.monitoring', ['date' => '2026-11-18']))
            ->assertOk()
            ->assertSee('[FLAG] Wajah Tidak Cocok - 38%');

        // RBAC SecureFileService: Guru Pembimbing sekolah sendiri bisa mengakses foto master wajah-sampel, sekolah lain ditolak
        $this->actingAs($this->teacherUser)
            ->get(route('secure.file', ['type' => 'wajah-sampel', 'id' => $anchorSample->id]))
            ->assertOk();

        $otherSchool = School::create([
            'name' => 'SMK Lain',
            'npsn' => '99998888',
            'email' => 'lain@smk.sch.id',
            'address' => 'Bandung',
            'phone' => '022-123456',
            'is_active' => true,
        ]);
        $otherAdmin = User::create([
            'school_id' => $otherSchool->id,
            'name' => 'Admin SMK Lain',
            'email' => 'admin@smklain.sch.id',
            'password' => bcrypt('password'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);
        $this->actingAs($otherAdmin)
            ->get(route('secure.file', ['type' => 'wajah-sampel', 'id' => $anchorSample->id]))
            ->assertNotFound();

        // 2. STRICT MODE pada hari berikutnya: Presensi ditolak bila wajah tidak cocok
        Carbon::setTestNow(Carbon::parse('2026-11-19 07:12:00'));
        SchoolSetting::updateOrCreate(['school_id' => $this->school->id, 'key' => 'face_recognition_mode'], ['value' => 'strict']);

        $strictResp = $this->actingAs($this->studentUser)->postJson(route('student.checkin'), [
            'latitude' => -7.2162,
            'longitude' => 107.9015,
            'accuracy' => 10,
            'photo' => $this->makeSampleSelfieDataUri(),
        ]);

        $strictResp->assertStatus(422)
            ->assertJsonValidationErrors(['photo'])
            ->assertJsonPath('face_error.code', 'mismatch')
            ->assertJsonPath('face_error.score', 38)
            ->assertJsonPath('face_error.threshold', 60);
        $this->assertNull(Attendance::where('student_pkl_id', $this->spkl->id)->forDate('2026-11-19')->first());

        // Halaman kamera selfie merender bottom-sheet interaktif & mode kamera imersif (tanpa banner putih atas)
        $this->actingAs($this->studentUser)
            ->get(route('student.attendance'))
            ->assertOk()
            ->assertSee('id="face-verification-modal"', false)
            ->assertSee('id="face-scanning-overlay"', false)
            ->assertSee('Coba Foto Ulang');
    }

    public function test_high_confidence_match_automatically_evolves_student_face_samples(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-20 07:05:00'));

        SchoolSetting::updateOrCreate(['school_id' => $this->school->id, 'key' => 'feature_face_recognition'], ['value' => '1']);
        SchoolSetting::updateOrCreate(['school_id' => $this->school->id, 'key' => 'face_recognition_mode'], ['value' => 'strict']);
        SchoolSetting::updateOrCreate(['school_id' => $this->school->id, 'key' => 'face_recognition_auto_sample'], ['value' => '1']);

        $baseEmb = $this->makeBasisEmbedding(5, 0.01);
        $anchorSample = StudentFaceSample::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'photo_source' => StudentFaceSample::SOURCE_CHECKIN,
            'photo_path' => "schools/{$this->school->id}/attendances/2026/init.jpg",
            'captured_date' => '2026-11-01',
            'embedding' => $baseEmb,
            'face_count' => 1,
            'quality_score' => 88.0,
            'is_included' => true,
            'is_anchor' => true,
        ]);

        StudentFaceProfile::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'status' => StudentFaceProfile::STATUS_READY,
            'centroid_embedding' => $baseEmb,
            'anchor_sample_id' => $anchorSample->id,
            'samples_count' => 1,
            'outliers_count' => 0,
            'consistency_score' => 100.0,
            'last_calibrated_at' => now(),
        ]);

        Http::fake([
            '*/verify' => Http::response([
                'status' => 'matched',
                'matched' => true,
                'face_count' => 1,
                'similarity_score' => 91.4,
                'raw_cosine' => 0.72,
                'quality_score' => 84.5,
                'embedding' => $this->makeBasisEmbedding(5, 0.012),
                'model_version' => 'buffalo_l_v1',
            ], 200),
        ]);

        $resp = $this->actingAs($this->studentUser)->postJson(route('student.checkin'), [
            'latitude' => -7.2162,
            'longitude' => 107.9015,
            'accuracy' => 9,
            'photo' => $this->makeSampleSelfieDataUri(),
        ]);

        $resp->assertOk()->assertJsonPath('success', true);

        // Sampel otomatis bertambah dari 1 menjadi 2 tanpa request tambahan ke /extract
        $profile = StudentFaceProfile::where('student_pkl_id', $this->spkl->id)->first();
        $this->assertSame(2, $profile->samples_count);
        $this->assertSame(2, StudentFaceSample::where('student_pkl_id', $this->spkl->id)->count());
    }

    public function test_omitting_photo_cannot_bypass_strict_or_soft_face_recognition(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-23 07:10:00'));

        SchoolSetting::updateOrCreate(['school_id' => $this->school->id, 'key' => 'feature_face_recognition'], ['value' => '1']);
        SchoolSetting::updateOrCreate(['school_id' => $this->school->id, 'key' => 'feature_checkin_selfie'], ['value' => '1']);
        SchoolSetting::updateOrCreate(['school_id' => $this->school->id, 'key' => 'face_recognition_mode'], ['value' => 'strict']);

        // 1. Strict Mode: request manipulasi tanpa photo wajib ditolak 422
        $tamperedStrict = $this->actingAs($this->studentUser)->postJson(route('student.checkin'), [
            'latitude' => -7.2162,
            'longitude' => 107.9015,
            'accuracy' => 10,
            'photo' => '',
        ]);
        $tamperedStrict->assertStatus(422)->assertJsonValidationErrors(['photo']);
        $this->assertNull(Attendance::where('student_pkl_id', $this->spkl->id)->forDate('2026-11-23')->first());

        // 2. Soft Mode: request tanpa photo tetap tercatat tetapi diberi flag merah no_face
        SchoolSetting::updateOrCreate(['school_id' => $this->school->id, 'key' => 'face_recognition_mode'], ['value' => 'soft']);

        $tamperedSoft = $this->actingAs($this->studentUser)->postJson(route('student.checkin'), [
            'latitude' => -7.2162,
            'longitude' => 107.9015,
            'accuracy' => 10,
            'photo' => '',
        ]);
        $tamperedSoft->assertOk();

        $att = Attendance::where('student_pkl_id', $this->spkl->id)->forDate('2026-11-23')->first();
        $this->assertNotNull($att);
        $this->assertSame(Attendance::FACE_STATUS_NO_FACE, $att->checkin_face_status);
        $this->assertStringContainsString('[FLAG] Swafoto Wajah Tidak Dilampirkan', (string) $att->checkout_notes);
    }

    public function test_uncalibrated_student_cannot_bypass_strict_mode_with_wall_photo_and_bootstraps_in_one_pass(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-24 07:10:00'));

        SchoolSetting::updateOrCreate(['school_id' => $this->school->id, 'key' => 'feature_face_recognition'], ['value' => '1']);
        SchoolSetting::updateOrCreate(['school_id' => $this->school->id, 'key' => 'face_recognition_mode'], ['value' => 'strict']);

        $extractCalls = 0;
        $firstValidEmbedding = $this->makeBasisEmbedding(11, 0.01);

        Http::fake([
            '*/extract' => function () use (&$extractCalls, $firstValidEmbedding) {
                $extractCalls++;
                if ($extractCalls === 1) {
                    return Http::response([
                        'status' => 'no_face',
                        'face_count' => 0,
                        'quality_score' => 0.0,
                        'embedding' => null,
                        'model_version' => 'buffalo_l_v1',
                    ], 200);
                }

                return Http::response([
                    'status' => 'ok',
                    'face_count' => 1,
                    'quality_score' => 86.0,
                    'embedding' => $firstValidEmbedding,
                    'model_version' => 'buffalo_l_v1',
                ], 200);
            },
        ]);

        // Percobaan 1: Foto tembok (0 wajah) pada siswa uncalibrated di Strict Mode -> ditolak 422!
        $wallResp = $this->actingAs($this->studentUser)->postJson(route('student.checkin'), [
            'latitude' => -7.2162,
            'longitude' => 107.9015,
            'accuracy' => 8,
            'photo' => $this->makeSampleSelfieDataUri(),
        ]);
        $wallResp->assertStatus(422)->assertJsonValidationErrors(['photo']);
        $this->assertSame(1, $extractCalls);

        // Percobaan 2: Foto wajah valid -> check-in sukses & bootstrap profil selesai hanya dengan 1 panggilan /extract tambahan
        $validResp = $this->actingAs($this->studentUser)->postJson(route('student.checkin'), [
            'latitude' => -7.2162,
            'longitude' => 107.9015,
            'accuracy' => 8,
            'photo' => $this->makeSampleSelfieDataUri(),
        ]);
        $validResp->assertOk();
        $this->assertSame(2, $extractCalls);

        $profile = StudentFaceProfile::where('student_pkl_id', $this->spkl->id)->first();
        $this->assertNotNull($profile);
        $this->assertSame(StudentFaceProfile::STATUS_READY, $profile->status);
        $this->assertSame(1, $profile->samples_count);
    }

    public function test_checkout_preconditions_privacy_boundaries_simulation_exclusion_and_pdf_export(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-25 13:00:00'));

        SchoolSetting::updateOrCreate(['school_id' => $this->school->id, 'key' => 'feature_face_recognition'], ['value' => '1']);
        SchoolSetting::updateOrCreate(['school_id' => $this->school->id, 'key' => 'face_recognition_mode'], ['value' => 'strict']);
        SchoolSetting::updateOrCreate(['school_id' => $this->school->id, 'key' => 'face_recognition_scope'], ['value' => 'checkin_and_checkout']);

        $samplePath = "schools/{$this->school->id}/attendances/2026/ref_priv.jpg";
        Storage::disk(SecureFileService::DISK)->put($samplePath, 'private-sample-bytes');

        $sample = StudentFaceSample::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'photo_source' => StudentFaceSample::SOURCE_CHECKIN,
            'photo_path' => $samplePath,
            'captured_date' => '2026-11-01',
            'embedding' => $this->makeBasisEmbedding(3),
            'face_count' => 1,
            'quality_score' => 90.0,
            'is_included' => true,
            'is_anchor' => true,
        ]);

        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'date' => '2026-11-25',
            'status' => 'hadir',
            'checkin_time' => '07:10:00',
            'checkin_face_status' => Attendance::FACE_STATUS_MISMATCH,
            'checkin_face_score' => 41.0,
            'checkin_face_matched_sample_id' => $sample->id,
            'is_within_radius' => true,
            'checkout_notes' => '[FLAG] Wajah Tidak Cocok - 41%',
        ]);

        // 1. Check-out pukul 13:00 (sebelum 15:30) wajib gagal pada jam pulang TANPA memanggil sidecar AI
        Http::fake();
        $earlyCheckout = $this->actingAs($this->studentUser)->postJson(route('student.checkout'), [
            'latitude' => -7.2162,
            'longitude' => 107.9015,
            'accuracy' => 10,
            'photo' => $this->makeSampleSelfieDataUri(),
        ]);
        $earlyCheckout->assertStatus(422)->assertJsonValidationErrors(['checkout']);
        Http::assertNothingSent();

        // 2. Privasi wajah-sampel: Pembimbing DU/DI eksternal & Siswa tidak boleh mengakses endpoint wajah-sampel
        $dudiUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Pembimbing DUDI',
            'email' => 'dudi@telkom.test',
            'password' => bcrypt('password'),
            'role' => 'pembimbing-dudi',
            'is_active' => true,
        ]);
        Supervisor::create([
            'user_id' => $dudiUser->id,
            'company_id' => $this->company->id,
            'position' => 'Manager',
        ]);

        $this->actingAs($dudiUser)
            ->get(route('secure.file', ['type' => 'wajah-sampel', 'id' => $sample->id]))
            ->assertForbidden();

        $this->actingAs($this->studentUser)
            ->get(route('secure.file', ['type' => 'wajah-sampel', 'id' => $sample->id]))
            ->assertForbidden();

        // 3. Foto presensi berlabel [SIMULASI] diabaikan oleh batch kalibrasi historis
        $simPath = "schools/{$this->school->id}/attendances/2026/sim_dummy.jpg";
        Storage::disk(SecureFileService::DISK)->put($simPath, 'sim-bytes');
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'date' => '2026-11-05',
            'status' => 'hadir',
            'checkin_time' => '07:00:00',
            'checkin_photo_path' => $simPath,
            'is_within_radius' => true,
            'checkout_notes' => '[SIMULASI] Uji Coba Sistem',
        ]);

        $run = FaceCalibrationRun::create([
            'school_id' => $this->school->id,
            'triggered_by' => $this->adminSekolah->id,
            'run_type' => FaceCalibrationRun::TYPE_ANALYZE_NEW,
            'status' => FaceCalibrationRun::STATUS_QUEUED,
        ]);
        app(FaceCalibrationService::class)->executeCalibrationRun($run);
        Http::assertNothingSent();
        $this->assertDatabaseMissing('student_face_samples', ['photo_path' => $simPath]);

        // 4. Export PDF untuk filter compliance=face_flagged berjalan lancar
        $pdfResp = $this->actingAs($this->adminSekolah)->get(route('adminsekolah.attendance-monitoring.pdf', [
            'date' => '2026-11-25',
            'compliance' => 'face_flagged',
        ]));
        $pdfResp->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResp->headers->get('Content-Type'));
    }

    public function test_face_calibration_list_sorts_students_with_photos_first(): void
    {
        SchoolSetting::updateOrCreate(
            ['school_id' => $this->school->id, 'key' => 'feature_face_recognition'],
            ['value' => '1']
        );

        // Siswa pertama ($this->spkl) punya 2 foto sampel tetapi belum layak (no_valid_sample)
        StudentFaceProfile::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'status' => StudentFaceProfile::STATUS_NO_VALID_SAMPLE,
            'samples_count' => 0,
        ]);

        foreach (['2026-11-01', '2026-11-02'] as $i => $date) {
            StudentFaceSample::create([
                'school_id' => $this->school->id,
                'student_pkl_id' => $this->spkl->id,
                'photo_source' => StudentFaceSample::SOURCE_CHECKIN,
                'photo_path' => "schools/{$this->school->id}/attendances/2026/noface_{$i}.jpg",
                'captured_date' => $date,
                'face_count' => 0,
                'quality_score' => 0,
                'is_included' => false,
                'excluded_reason' => StudentFaceSample::REASON_NO_FACE,
            ]);
        }

        // Siswa kedua (ID lebih besar / baru) tidak punya foto sampel sama sekali
        $secondUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Siswa Tanpa Foto Terbaru',
            'email' => 'tanpafoto@smkn2garut.sch.id',
            'password' => bcrypt('password'),
            'role' => 'siswa',
            'is_active' => true,
        ]);
        $secondStudent = Student::create([
            'user_id' => $secondUser->id,
            'class_id' => $this->student->class_id,
            'nis' => '2026999',
            'nisn' => '0099999999',
        ]);
        StudentPkl::create([
            'school_id' => $this->school->id,
            'student_id' => $secondStudent->id,
            'company_id' => $this->company->id,
            'pkl_period_id' => $this->spkl->pkl_period_id,
            'teacher_id' => $this->teacher->id,
            'status' => 'active',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
        ]);

        Http::fake([
            '*/health' => Http::response(['status' => 'ok', 'ready' => true, 'model' => 'buffalo_l'], 200),
        ]);

        $response = $this->actingAs($this->adminSekolah)
            ->get(route('adminsekolah.face-calibration', ['status' => 'uncalibrated']))
            ->assertOk();

        $response->assertSeeInOrder([
            $this->studentUser->name,
            'Siswa Tanpa Foto Terbaru',
        ]);
    }

    public function test_admin_can_toggle_camera_wiremesh_and_biometric_animation_effect(): void
    {
        // Default: efek animasi & wiremesh aktif (ON)
        $this->assertTrue($this->school->fresh()->isFaceCameraWiremeshEnabled());

        $this->actingAs($this->studentUser)
            ->get(route('student.attendance'))
            ->assertOk()
            ->assertSee('data-wiremesh="1"', false)
            ->assertSee('class="vt-wiremesh-lattice"', false);

        // Admin Sekolah mematikan efek wiremesh (berlaku bahkan sebelum AI Face Recognition dibuka SuperAdmin)
        $this->actingAs($this->adminSekolah)
            ->post(route('adminsekolah.settings.camera-effects'), [
                'face_camera_wiremesh_enabled' => '0',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertFalse($this->school->fresh()->isFaceCameraWiremeshEnabled());

        $this->actingAs($this->studentUser)
            ->get(route('student.attendance'))
            ->assertOk()
            ->assertSee('data-wiremesh="0"', false)
            ->assertDontSee('class="vt-wiremesh-lattice"', false);

        // Ketika AI Face Recognition diaktifkan SuperAdmin, Admin juga bisa mengaktifkan kembali via form Face Recognition
        SchoolSetting::updateOrCreate(
            ['school_id' => $this->school->id, 'key' => 'feature_face_recognition'],
            ['value' => '1']
        );

        $this->actingAs($this->adminSekolah)
            ->post(route('adminsekolah.settings.face-recognition'), [
                'face_recognition_mode' => 'soft',
                'face_recognition_scope' => 'checkin_only',
                'face_recognition_threshold' => 60,
                'face_recognition_auto_sample' => '1',
                'face_camera_wiremesh_enabled' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertTrue($this->school->fresh()->isFaceCameraWiremeshEnabled());

        $this->actingAs($this->studentUser)
            ->get(route('student.attendance'))
            ->assertOk()
            ->assertSee('data-wiremesh="1"', false)
            ->assertSee('class="vt-wiremesh-lattice"', false);
    }

    public function test_strict_mode_warmup_allows_first_three_samples_while_rejecting_unclear_and_multiple_faces(): void
    {
        SchoolSetting::updateOrCreate(['school_id' => $this->school->id, 'key' => 'feature_face_recognition'], ['value' => '1']);
        SchoolSetting::updateOrCreate(['school_id' => $this->school->id, 'key' => 'face_recognition_mode'], ['value' => 'strict']);
        SchoolSetting::updateOrCreate(['school_id' => $this->school->id, 'key' => 'face_recognition_threshold'], ['value' => '60']);
        SchoolSetting::updateOrCreate(['school_id' => $this->school->id, 'key' => 'face_recognition_auto_sample'], ['value' => '0']);

        $baseEmb = $this->makeBasisEmbedding(7, 0.01);
        $extractStep = 0;

        Http::fake([
            '*/extract' => function () use (&$extractStep, $baseEmb) {
                $extractStep++;

                if ($extractStep === 1) {
                    return Http::response([
                        'status' => 'multiple_faces',
                        'face_count' => 2,
                        'quality_score' => 0.0,
                        'embedding' => null,
                        'model_version' => 'buffalo_l_v1',
                    ], 200);
                }

                if ($extractStep === 2) {
                    return Http::response([
                        'status' => 'ok',
                        'face_count' => 1,
                        'quality_score' => 14.5, // buram/gelap (< MIN_SAMPLE_QUALITY 22.0)
                        'embedding' => $baseEmb,
                        'model_version' => 'buffalo_l_v1',
                    ], 200);
                }

                return Http::response([
                    'status' => 'ok',
                    'face_count' => 1,
                    'quality_score' => 84.0,
                    'embedding' => $baseEmb,
                    'model_version' => 'buffalo_l_v1',
                ], 200);
            },
        ]);

        // Hari 1 (0 sampel): >1 wajah wajib ditolak 422
        Carbon::setTestNow(Carbon::parse('2026-11-26 07:10:00'));
        $this->actingAs($this->studentUser)->postJson(route('student.checkin'), [
            'latitude' => -7.2162,
            'longitude' => 107.9015,
            'accuracy' => 8,
            'photo' => $this->makeSampleSelfieDataUri(),
        ])->assertStatus(422)
            ->assertJsonPath('face_error.code', 'multiple_faces');

        // Hari 1 (0 sampel): wajah buram / kurang jelas wajib ditolak 422
        $this->actingAs($this->studentUser)->postJson(route('student.checkin'), [
            'latitude' => -7.2162,
            'longitude' => 107.9015,
            'accuracy' => 8,
            'photo' => $this->makeSampleSelfieDataUri(),
        ])->assertStatus(422)
            ->assertJsonPath('face_error.code', 'low_quality');

        // Hari 1 (0 sampel): 1 wajah jelas -> lolos & bootstrap menjadi sampel #1
        $this->actingAs($this->studentUser)->postJson(route('student.checkin'), [
            'latitude' => -7.2162,
            'longitude' => 107.9015,
            'accuracy' => 8,
            'photo' => $this->makeSampleSelfieDataUri(),
        ])->assertOk();

        $profile = StudentFaceProfile::where('student_pkl_id', $this->spkl->id)->first();
        $this->assertNotNull($profile);
        $this->assertSame(1, $profile->samples_count);
        $this->assertTrue($profile->isInStrictWarmup());
        $this->assertFalse($profile->isStrictEnforcementReady());

        // Fase Warm-up (1 sampel -> belum 3):
        $verifyCalls = 0;
        $verifyScenario = 'multiple_faces';

        Http::fake([
            '*/verify' => function () use (&$verifyCalls, &$verifyScenario, $baseEmb) {
                $verifyCalls++;

                return match ($verifyScenario) {
                    'multiple_faces' => Http::response([
                        'status' => 'multiple_faces',
                        'matched' => false,
                        'face_count' => 2,
                        'similarity_score' => 0.0,
                        'quality_score' => 0.0,
                        'embedding' => null,
                        'model_version' => 'buffalo_l_v1',
                    ], 200),
                    'low_quality' => Http::response([
                        'status' => 'matched',
                        'matched' => true,
                        'face_count' => 1,
                        'similarity_score' => 70.0,
                        'quality_score' => 16.0,
                        'embedding' => $baseEmb,
                        'model_version' => 'buffalo_l_v1',
                    ], 200),
                    'mismatch' => Http::response([
                        'status' => 'mismatch',
                        'matched' => false,
                        'face_count' => 1,
                        'similarity_score' => 42.0,
                        'quality_score' => 78.0,
                        'embedding' => $this->makeBasisEmbedding(39),
                        'model_version' => 'buffalo_l_v1',
                    ], 200),
                    default => Http::response([
                        'status' => 'matched',
                        'matched' => true,
                        'face_count' => 1,
                        'similarity_score' => 72.5, // di bawah 80% Auto-Evolution, tapi tetap masuk sebagai sampel warm-up
                        'quality_score' => 76.0,
                        'embedding' => $this->makeBasisEmbedding(7, 0.015),
                        'model_version' => 'buffalo_l_v1',
                    ], 200),
                };
            },
        ]);

        // Hari 2 (1 sampel): >1 wajah tetap ditolak 422
        Carbon::setTestNow(Carbon::parse('2026-11-27 07:10:00'));
        $verifyScenario = 'multiple_faces';
        $this->actingAs($this->studentUser)->postJson(route('student.checkin'), [
            'latitude' => -7.2162,
            'longitude' => 107.9015,
            'accuracy' => 8,
            'photo' => $this->makeSampleSelfieDataUri(),
        ])->assertStatus(422)
            ->assertJsonPath('face_error.code', 'multiple_faces');

        // Hari 2 (1 sampel): kualitas buram tetap ditolak 422
        $verifyScenario = 'low_quality';
        $this->actingAs($this->studentUser)->postJson(route('student.checkin'), [
            'latitude' => -7.2162,
            'longitude' => 107.9015,
            'accuracy' => 8,
            'photo' => $this->makeSampleSelfieDataUri(),
        ])->assertStatus(422)
            ->assertJsonPath('face_error.code', 'low_quality');

        // Hari 2 (1 sampel): mismatch saat warm-up -> LOLOS + ditandai [FLAG], dan TIDAK dimasukkan ke sampel profil
        $verifyScenario = 'mismatch';
        $this->actingAs($this->studentUser)->postJson(route('student.checkin'), [
            'latitude' => -7.2162,
            'longitude' => 107.9015,
            'accuracy' => 8,
            'photo' => $this->makeSampleSelfieDataUri(),
        ])->assertOk();

        $day2Att = Attendance::where('student_pkl_id', $this->spkl->id)->forDate('2026-11-27')->first();
        $this->assertNotNull($day2Att);
        $this->assertSame(Attendance::FACE_STATUS_MISMATCH, $day2Att->checkin_face_status);
        $this->assertStringContainsString('[FLAG] Wajah Tidak Cocok - 42%', (string) $day2Att->checkout_notes);
        $this->assertSame(1, $profile->fresh()->samples_count);

        // Hari 3 (1 sampel): matched jelas -> otomatis menambah sampel menjadi 2 (tanpa call AI tambahan)
        Carbon::setTestNow(Carbon::parse('2026-11-28 07:10:00'));
        $verifyScenario = 'matched';
        $callsBeforeDay3 = $verifyCalls;
        $this->actingAs($this->studentUser)->postJson(route('student.checkin'), [
            'latitude' => -7.2162,
            'longitude' => 107.9015,
            'accuracy' => 8,
            'photo' => $this->makeSampleSelfieDataUri(),
        ])->assertOk();
        $this->assertSame($callsBeforeDay3 + 1, $verifyCalls);
        $this->assertSame(2, $profile->fresh()->samples_count);
        $this->assertTrue($profile->fresh()->isInStrictWarmup());

        // Hari 4 (2 sampel): matched jelas -> otomatis menambah sampel menjadi 3 -> Strict penuh aktif!
        Carbon::setTestNow(Carbon::parse('2026-11-29 07:10:00'));
        $verifyScenario = 'matched';
        $this->actingAs($this->studentUser)->postJson(route('student.checkin'), [
            'latitude' => -7.2162,
            'longitude' => 107.9015,
            'accuracy' => 8,
            'photo' => $this->makeSampleSelfieDataUri(),
        ])->assertOk();
        $this->assertSame(3, $profile->fresh()->samples_count);
        $this->assertTrue($profile->fresh()->isStrictEnforcementReady());

        // Hari 5 (3 sampel -> Strict Mode penuh): mismatch WAJIB ditolak 422!
        Carbon::setTestNow(Carbon::parse('2026-11-30 07:10:00'));
        $verifyScenario = 'mismatch';
        $this->actingAs($this->studentUser)->postJson(route('student.checkin'), [
            'latitude' => -7.2162,
            'longitude' => 107.9015,
            'accuracy' => 8,
            'photo' => $this->makeSampleSelfieDataUri(),
        ])->assertStatus(422)
            ->assertJsonPath('face_error.code', 'mismatch');
        $this->assertNull(Attendance::where('student_pkl_id', $this->spkl->id)->forDate('2026-11-30')->first());
    }
}
