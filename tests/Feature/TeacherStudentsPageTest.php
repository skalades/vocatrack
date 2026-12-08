<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentPkl;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TeacherStudentsPageTest extends TestCase
{
    use RefreshDatabase;

    protected School $school;

    protected SchoolClass $class;

    protected PklPeriod $period;

    protected User $teacherUser;

    protected Teacher $teacher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::create([
            'npsn' => '88990011',
            'name' => 'SMK Negeri 2 Uji',
            'address' => 'Jl. Pendidikan No. 2',
            'phone' => '021-112233',
            'email' => 'info@smkn2uji.sch.id',
            'is_active' => true,
        ]);

        $this->teacherUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Siti Pembimbing',
            'email' => 'siti.guru@smkn2uji.sch.id',
            'password' => Hash::make('password123'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);

        $this->teacher = Teacher::create([
            'user_id' => $this->teacherUser->id,
            'nip' => '198202022006042002',
        ]);

        $major = Major::create([
            'school_id' => $this->school->id,
            'name' => 'Teknik Komputer dan Jaringan',
            'code' => 'TKJ',
        ]);

        $this->class = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $major->id,
            'name' => 'XII TKJ 1',
            'academic_year' => '2026/2027',
        ]);

        $this->period = PklPeriod::create([
            'school_id' => $this->school->id,
            'name' => 'Gelombang 1 2026',
            'start_date' => now()->subDays(10)->toDateString(),
            'end_date' => now()->addMonths(3)->toDateString(),
            'is_active' => true,
        ]);
    }

    protected function makeStudentWithPlacement(
        string $name,
        string $email,
        string $nis,
        string $nisn,
        Teacher $teacher,
        ?Company $company,
        string $status = 'active'
    ): array {
        $user = User::create([
            'school_id' => $this->school->id,
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('passwordLama123'),
            'role' => 'siswa',
            'is_active' => true,
        ]);

        $student = Student::create([
            'user_id' => $user->id,
            'class_id' => $this->class->id,
            'nis' => $nis,
            'nisn' => $nisn,
        ]);

        $spkl = StudentPkl::create([
            'school_id' => $this->school->id,
            'student_id' => $student->id,
            'company_id' => $company?->id,
            'pkl_period_id' => $this->period->id,
            'teacher_id' => $teacher->id,
            'start_date' => now()->subDays(5)->toDateString(),
            'end_date' => now()->addMonths(2)->toDateString(),
            'status' => $status,
        ]);

        return [$user, $student, $spkl];
    }

    public function test_teacher_students_page_lists_both_started_and_not_started_mentored_students(): void
    {
        $startedCompany = Company::create([
            'school_id' => $this->school->id,
            'name' => 'PT Maju Jaya',
            'address' => 'Jl. Industri 1',
            'contact_person' => 'Bapak Andi',
            'phone' => '081200001111',
            'latitude' => -6.2,
            'longitude' => 106.8,
            'radius_meters' => 150,
            'is_active' => true,
            'is_pkl_started' => true,
        ]);

        $notStartedCompany = Company::create([
            'school_id' => $this->school->id,
            'name' => 'CV Menunggu Mulai',
            'address' => 'Jl. Industri 2',
            'contact_person' => 'Ibu Budi',
            'phone' => '081200002222',
            'latitude' => -6.21,
            'longitude' => 106.81,
            'radius_meters' => 150,
            'is_active' => true,
            'is_pkl_started' => false,
        ]);

        $otherTeacherUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Guru Lain',
            'email' => 'gurulain@smkn2uji.sch.id',
            'password' => Hash::make('password123'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        $otherTeacher = Teacher::create([
            'user_id' => $otherTeacherUser->id,
            'nip' => '198505052010011005',
        ]);

        $this->makeStudentWithPlacement('Rina Sudah Mulai', 'rina@smkn2uji.sch.id', '1001', '0011223301', $this->teacher, $startedCompany, 'active');
        $this->makeStudentWithPlacement('Doni Belum Mulai', 'doni@smkn2uji.sch.id', '1002', '0011223302', $this->teacher, $notStartedCompany, 'assigned');
        $this->makeStudentWithPlacement('Bima Guru Lain', 'bima@smkn2uji.sch.id', '1003', '0011223303', $otherTeacher, $startedCompany, 'active');

        // Desktop view
        $response = $this->actingAs($this->teacherUser)->get(route('guru.students', ['view' => 'desktop']));
        $response->assertOk()
            ->assertSee('Daftar Siswa Binaan')
            ->assertSee('Rina Sudah Mulai')
            ->assertSee('Sudah Mulai')
            ->assertSee('Doni Belum Mulai')
            ->assertSee('Belum Mulai')
            ->assertSee('Reset Password')
            ->assertDontSee('Bima Guru Lain');

        // Mobile view
        $mobileResponse = $this->actingAs($this->teacherUser)->get(route('guru.students', ['view' => 'mobile']));
        $mobileResponse->assertOk()
            ->assertSee('Rina Sudah Mulai')
            ->assertSee('Doni Belum Mulai')
            ->assertSee('Reset Password')
            ->assertDontSee('Bima Guru Lain');

        // Filter: started
        $this->actingAs($this->teacherUser)
            ->get(route('guru.students', ['status' => 'started', 'view' => 'desktop']))
            ->assertOk()
            ->assertSee('Rina Sudah Mulai')
            ->assertDontSee('Doni Belum Mulai');

        // Filter: not_started
        $this->actingAs($this->teacherUser)
            ->get(route('guru.students', ['status' => 'not_started', 'view' => 'desktop']))
            ->assertOk()
            ->assertSee('Doni Belum Mulai')
            ->assertDontSee('Rina Sudah Mulai');

        // Search filter
        $this->actingAs($this->teacherUser)
            ->get(route('guru.students', ['search' => 'Doni', 'view' => 'desktop']))
            ->assertOk()
            ->assertSee('Doni Belum Mulai')
            ->assertDontSee('Rina Sudah Mulai');
    }

    public function test_teacher_can_reset_password_for_not_started_mentored_student_from_students_page(): void
    {
        $notStartedCompany = Company::create([
            'school_id' => $this->school->id,
            'name' => 'CV Belum Mulai',
            'address' => 'Jl. Industri 3',
            'contact_person' => 'Bapak Candra',
            'phone' => '081200003333',
            'latitude' => -6.22,
            'longitude' => 106.82,
            'radius_meters' => 150,
            'is_active' => true,
            'is_pkl_started' => false,
        ]);

        [$studentUser, $student] = $this->makeStudentWithPlacement(
            'Sari Belum Mulai',
            'sari@smkn2uji.sch.id',
            '1004',
            '0011223304',
            $this->teacher,
            $notStartedCompany,
            'assigned'
        );

        $response = $this->actingAs($this->teacherUser)
            ->from(route('guru.students'))
            ->post(route('guru.students.reset-password', $student), [
                'new_password' => 'SandiBaru99!',
            ]);

        $response->assertRedirect(route('guru.students'))
            ->assertSessionHas('success')
            ->assertSessionHas('temporary_credential');

        $studentUser->refresh();
        $this->assertTrue(Hash::check('SandiBaru99!', $studentUser->password));
        $this->assertTrue((bool) $studentUser->must_change_password);
    }
}
