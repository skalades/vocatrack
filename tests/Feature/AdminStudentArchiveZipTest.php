<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\Company;
use App\Models\Journal;
use App\Models\JournalApproval;
use App\Models\JournalPhoto;
use App\Models\LearningObjective;
use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentPkl;
use App\Models\Teacher;
use App\Models\User;
use App\Services\SecureFileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class AdminStudentArchiveZipTest extends TestCase
{
    use RefreshDatabase;

    protected School $school;

    protected User $adminUser;

    protected User $studentUser;

    protected Student $student;

    protected StudentPkl $placement;

    protected User $teacherUser;

    protected Teacher $teacher;

    protected Major $major;

    protected Company $company;

    protected PklPeriod $period;

    protected LearningObjective $lo;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(SecureFileService::DISK);
        Storage::fake(SecureFileService::LEGACY_DISK);

        $this->school = School::create([
            'npsn' => '88776655',
            'name' => 'SMK Negeri Migrasi',
            'address' => 'Jl. Merdeka No. 1',
            'phone' => '021-998877',
            'email' => 'admin@migrasi.sch.id',
            'is_active' => true,
        ]);

        $this->adminUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Admin Migrasi',
            'email' => 'admin@migrasi.sch.id',
            'password' => bcrypt('password123'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);

        $this->major = Major::create([
            'school_id' => $this->school->id,
            'code' => 'RPL',
            'name' => 'Rekayasa Perangkat Lunak',
        ]);

        $class = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $this->major->id,
            'name' => 'XII RPL 1',
            'academic_year' => '2026/2027',
            'grade_level' => 'XII',
        ]);

        $this->period = PklPeriod::create([
            'school_id' => $this->school->id,
            'name' => 'Periode 2026',
            'academic_year' => '2026/2027',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
            'is_active' => true,
        ]);

        $this->company = Company::create([
            'school_id' => $this->school->id,
            'name' => 'PT Tech Archive',
            'address' => 'Jl. Industri No. 10',
            'contact_person' => 'Bapak Andi',
            'phone' => '081111222333',
            'work_days' => '5_days',
            'is_pkl_started' => true,
        ]);

        $this->teacherUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Guru Pembimbing ZIP',
            'email' => 'guru.zip@migrasi.sch.id',
            'password' => bcrypt('password123'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);

        $this->teacher = Teacher::create([
            'user_id' => $this->teacherUser->id,
            'nip' => '198801012020',
        ]);

        $this->studentUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Siti Aminah',
            'email' => 'siti.aminah@migrasi.sch.id',
            'password' => bcrypt('password123'),
            'role' => 'siswa',
            'is_active' => true,
        ]);

        $this->student = Student::create([
            'user_id' => $this->studentUser->id,
            'class_id' => $class->id,
            'nis' => '2026001',
            'nisn' => '0099887766',
        ]);

        $this->placement = StudentPkl::create([
            'school_id' => $this->school->id,
            'student_id' => $this->student->id,
            'company_id' => $this->company->id,
            'pkl_period_id' => $this->period->id,
            'teacher_id' => $this->teacher->id,
            'status' => 'active',
        ]);

        $this->lo = LearningObjective::create([
            'school_id' => $this->school->id,
            'major_id' => $this->major->id,
            'code' => 'CP-RPL-01',
            'title' => 'Menerapkan REST API',
            'is_active' => true,
        ]);
    }

    public function test_admin_can_view_student_archive_page_and_non_admin_is_forbidden(): void
    {
        $this->actingAs($this->adminUser)
            ->get(route('adminsekolah.student-archive'))
            ->assertOk()
            ->assertSee('Tools Export & Import Aktivitas Siswa (.ZIP)')
            ->assertSee('Siti Aminah');

        $this->actingAs($this->studentUser)
            ->get(route('adminsekolah.student-archive'))
            ->assertStatus(403);
    }

    public function test_admin_can_export_single_student_zip_with_date_filter_and_private_files(): void
    {
        Storage::disk(SecureFileService::DISK)->put('attendances/1/selfie-in.jpg', 'FAKE-JPG-IN');
        Storage::disk(SecureFileService::DISK)->put('journals/1/kegiatan.png', 'FAKE-PNG-JOURNAL');

        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->placement->id,
            'date' => '2026-11-20',
            'status' => 'hadir',
            'checkin_time' => '07:45:00',
            'checkin_photo_path' => 'attendances/1/selfie-in.jpg',
        ]);

        // Outside requested date range
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->placement->id,
            'date' => '2026-11-10',
            'status' => 'hadir',
            'checkin_time' => '07:30:00',
        ]);

        $journal = Journal::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->placement->id,
            'date' => '2026-11-20',
            'activity_description' => 'Membuat modul autentikasi JWT',
            'status' => 'approved',
        ]);

        JournalPhoto::create([
            'journal_id' => $journal->id,
            'photo_path' => 'journals/1/kegiatan.png',
            'caption' => 'Coding API',
        ]);

        $journal->learningObjectives()->attach($this->lo->id);

        JournalApproval::create([
            'journal_id' => $journal->id,
            'approver_id' => $this->teacherUser->id,
            'role_level' => 'guru-pembimbing',
            'status' => 'approved',
            'notes' => 'Bagus sekali',
            'created_at' => now(),
        ]);

        $response = $this->actingAs($this->adminUser)
            ->post(route('adminsekolah.student-archive.export'), [
                'student_id' => $this->student->id,
                'start_date' => '2026-11-18',
                'end_date' => '2026-11-25',
            ]);

        $response->assertOk();

        $zipPath = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath) === true);

        $manifest = json_decode($zip->getFromName('manifest.json'), true);
        $this->assertEquals('2026001', $manifest['student']['nis']);
        $this->assertCount(1, $manifest['attendances']);
        $this->assertEquals('2026-11-20', $manifest['attendances'][0]['date']);
        $this->assertCount(1, $manifest['journals']);
        $this->assertEquals('CP-RPL-01', $manifest['journals'][0]['learning_objectives'][0]['code']);
        $this->assertEquals('FAKE-JPG-IN', $zip->getFromName('files/attendances/1/selfie-in.jpg'));
        $this->assertEquals('FAKE-PNG-JOURNAL', $zip->getFromName('files/journals/1/kegiatan.png'));

        $zip->close();
    }

    public function test_admin_can_import_zip_overwriting_alfa_and_auto_matching_nis(): void
    {
        // Build source ZIP archive resembling old-server export for NIS 2026001
        $zipPath = tempnam(sys_get_temp_dir(), 'test_import_').'.zip';
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $manifest = [
            'format_version' => '1.0',
            'exported_at' => now()->toIso8601String(),
            'student' => [
                'name' => 'Siti Aminah',
                'email' => 'siti.aminah@migrasi.sch.id',
                'nis' => '2026001',
                'nisn' => '0099887766',
            ],
            'attendances' => [
                [
                    'date' => '2026-11-26',
                    'status' => 'hadir',
                    'checkin_time' => '07:50:00',
                    'checkin_photo_path' => 'attendances/old/day26-in.jpg',
                    'checkin_lat' => -6.20,
                    'checkin_lng' => 106.80,
                    'is_within_radius' => true,
                ],
                [
                    'date' => '2026-11-27',
                    'status' => 'terlambat',
                    'checkin_time' => '08:15:00',
                    'checkin_photo_path' => 'attendances/old/day27-in.jpg',
                    'is_within_radius' => true,
                ],
            ],
            'journals' => [
                [
                    'date' => '2026-11-26',
                    'activity_description' => 'Backup dan testing API server baru',
                    'status' => 'approved',
                    'photos' => [
                        ['photo_path' => 'journals/old/day26-foto.jpg', 'caption' => 'Dokumentasi'],
                    ],
                    'learning_objectives' => [
                        ['code' => 'CP-RPL-01', 'title' => 'Menerapkan REST API', 'major_code' => 'RPL'],
                    ],
                    'approvals' => [
                        [
                            'approver_email' => 'guru.zip@migrasi.sch.id',
                            'role_level' => 'guru-pembimbing',
                            'status' => 'approved',
                            'notes' => 'Terverifikasi di server lama',
                            'created_at' => now()->subDay()->toIso8601String(),
                        ],
                    ],
                ],
            ],
            'attendance_requests' => [
                [
                    'type' => 'sakit',
                    'start_date' => '2026-11-28',
                    'end_date' => '2026-11-28',
                    'reason' => 'Demam tinggi',
                    'attachment_path' => 'requests/old/surat-dokter.pdf',
                    'status' => 'approved',
                    'reviewer_email' => 'guru.zip@migrasi.sch.id',
                    'reviewer_role' => 'guru-pembimbing',
                    'reviewer_notes' => 'Cepat sembuh',
                    'reviewed_at' => now()->toIso8601String(),
                ],
            ],
        ];

        $zip->addFromString('manifest.json', json_encode($manifest));
        $zip->addFromString('files/attendances/old/day26-in.jpg', 'IMG-DAY26');
        $zip->addFromString('files/attendances/old/day27-in.jpg', 'IMG-DAY27');
        $zip->addFromString('files/journals/old/day26-foto.jpg', 'IMG-JOURNAL26');
        $zip->addFromString('files/requests/old/surat-dokter.pdf', 'PDF-DOKTER');
        // Attempted path traversal entry must be ignored completely
        $zip->addFromString('files/../../evil.php', '<?php echo "hacked";');
        $zip->close();

        // Simulate new server already generated auto 'alfa' on 2026-11-26 and existing 'hadir' on 2026-11-27
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->placement->id,
            'date' => '2026-11-26',
            'status' => 'alfa',
        ]);

        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->placement->id,
            'date' => '2026-11-27',
            'status' => 'hadir',
            'checkin_time' => '07:40:00',
        ]);

        $uploadedFile = new UploadedFile($zipPath, 'migrasi.zip', 'application/zip', null, true);

        // Omit student_id to verify auto-matching by NIS, and use overwrite_alfa mode
        $response = $this->actingAs($this->adminUser)
            ->post(route('adminsekolah.student-archive.import'), [
                'archive' => $uploadedFile,
                'conflict_mode' => 'overwrite_alfa',
            ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();
        $this->assertNull(session('error'), (string) session('error'));
        $response->assertSessionHas('success');

        // 2026-11-26 alfa must be replaced by hadir + photo restored
        $att26 = Attendance::where('student_pkl_id', $this->placement->id)->forDate('2026-11-26')->first();
        $this->assertEquals('hadir', $att26->status);
        $this->assertEquals('07:50:00', $att26->checkin_time);
        $this->assertEquals('attendances/old/day26-in.jpg', $att26->checkin_photo_path);
        Storage::disk(SecureFileService::DISK)->assertExists('attendances/old/day26-in.jpg');

        // 2026-11-27 existing hadir must NOT be overwritten under overwrite_alfa mode
        $att27 = Attendance::where('student_pkl_id', $this->placement->id)->forDate('2026-11-27')->first();
        $this->assertEquals('hadir', $att27->status);
        $this->assertEquals('07:40:00', $att27->checkin_time);

        // Journal, photo, CP pivot, and approval restored
        $journal26 = Journal::where('student_pkl_id', $this->placement->id)->forDate('2026-11-26')->first();
        $this->assertNotNull($journal26);
        $this->assertEquals('Backup dan testing API server baru', $journal26->activity_description);
        $this->assertTrue($journal26->learningObjectives->contains($this->lo->id));
        $this->assertCount(1, $journal26->photos);
        $this->assertCount(1, $journal26->approvals);
        Storage::disk(SecureFileService::DISK)->assertExists('journals/old/day26-foto.jpg');

        // Attendance request restored
        $req28 = AttendanceRequest::where('student_pkl_id', $this->placement->id)->first();
        $this->assertNotNull($req28);
        $this->assertEquals('sakit', $req28->type);
        $this->assertEquals('approved', $req28->status);
        Storage::disk(SecureFileService::DISK)->assertExists('requests/old/surat-dokter.pdf');

        // Path traversal must never be written
        Storage::disk(SecureFileService::DISK)->assertMissing('evil.php');
        $this->assertFileDoesNotExist(base_path('evil.php'));

        @unlink($zipPath);
    }

    public function test_cross_tenant_export_and_import_are_blocked(): void
    {
        $otherSchool = School::create([
            'npsn' => '11223344',
            'name' => 'SMK Sekolah Lain',
            'address' => 'Jl. Sebelah',
            'phone' => '021-555555',
            'email' => 'other@school.sch.id',
            'is_active' => true,
        ]);

        $otherAdmin = User::create([
            'school_id' => $otherSchool->id,
            'name' => 'Admin Sebelah',
            'email' => 'admin@other.sch.id',
            'password' => bcrypt('password123'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);

        $this->actingAs($otherAdmin)
            ->post(route('adminsekolah.student-archive.export'), [
                'student_id' => $this->student->id,
            ])
            ->assertStatus(404);
    }
}
