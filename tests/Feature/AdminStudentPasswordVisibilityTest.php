<?php

namespace Tests\Feature;

use App\Models\Major;
use App\Models\Profile;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolSubscription;
use App\Models\Student;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminStudentPasswordVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $admin;

    private SchoolClass $class;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::create([
            'npsn' => '20209999',
            'name' => 'SMK Negeri Uji Sandi',
            'address' => 'Jl. Pendidikan No. 1',
            'phone' => '0262123456',
            'email' => 'admin@smkuji.sch.id',
            'level' => 'SMK',
            'is_active' => true,
            'student_quota' => 500,
        ]);

        $this->admin = User::create([
            'school_id' => $this->school->id,
            'name' => 'Admin Sekolah',
            'email' => 'admin@smkuji.sch.id',
            'password' => Hash::make('AdminPass123!'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);

        $major = Major::create([
            'school_id' => $this->school->id,
            'code' => 'RPL',
            'name' => 'Rekayasa Perangkat Lunak',
        ]);

        $this->class = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $major->id,
            'name' => 'XII RPL 1',
            'academic_year' => '2026/2027',
        ]);

        $plan = SubscriptionPlan::create([
            'code' => 'pro',
            'name' => 'Pro',
            'price' => 500000,
            'duration_months' => 12,
            'student_quota' => 500,
            'is_active' => true,
        ]);

        SchoolSubscription::create([
            'school_id' => $this->school->id,
            'plan_id' => $plan->id,
            'plan_name' => $plan->name,
            'start_date' => Carbon::today(),
            'end_date' => Carbon::today()->addYear(),
            'price_paid' => 500000,
            'student_quota' => 500,
            'status' => 'active',
        ]);
    }

    public function test_admin_can_see_default_reset_and_self_changed_student_passwords(): void
    {
        // 1. Admin tambah siswa -> sandi default terlihat
        $this->actingAs($this->admin)->post(route('adminsekolah.students.store'), [
            'name' => 'Budi Santoso',
            'email' => 'budi@smkuji.sch.id',
            'nis' => '1001',
            'nisn' => '0011223344',
            'class_id' => $this->class->id,
            'gender' => 'L',
            'phone' => '081234567890',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $studentUser = User::where('email', 'budi@smkuji.sch.id')->firstOrFail();
        $student = Student::where('user_id', $studentUser->id)->firstOrFail();

        $this->actingAs($this->admin)
            ->get(route('adminsekolah.students'))
            ->assertOk()
            ->assertSee('data-password-value="password"', false);

        // 2. Admin reset sandi siswa -> popup hasil reset & sandi terlihat
        $resetResponse = $this->actingAs($this->admin)
            ->from(route('adminsekolah.students'))
            ->post(route('adminsekolah.students.reset-password', $student), [
                'new_password' => 'ResetBaru99!',
            ]);
        $resetResponse->assertRedirect(route('adminsekolah.students'));

        $this->actingAs($this->admin)
            ->get(route('adminsekolah.students'))
            ->assertOk()
            ->assertSee('id="modal-reset-credential-popup"', false)
            ->assertSee('budi@smkuji.sch.id')
            ->assertSee('ResetBaru99!')
            ->assertSee('Salin Email &amp; Password', false)
            ->assertSee('data-password-value="ResetBaru99!"', false);

        // 3. Siswa ganti sandi mandiri -> sandi baru tetap terlihat oleh admin
        $this->actingAs($studentUser->fresh())->post(route('profile.change-password'), [
            'current_password' => 'ResetBaru99!',
            'password' => 'MandiriSiswa88!',
            'password_confirmation' => 'MandiriSiswa88!',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($this->admin)
            ->get(route('adminsekolah.students'))
            ->assertOk()
            ->assertSee('data-password-value="MandiriSiswa88!"', false);
    }

    public function test_legacy_changed_password_without_encrypted_copy_reveals_on_demand(): void
    {
        $legacyChangedUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Siti Legacy',
            'email' => 'siti@smkuji.sch.id',
            'password' => Hash::make('SandiLamaRahasia123!'),
            'role' => 'siswa',
            'is_active' => true,
        ]);
        Profile::create(['user_id' => $legacyChangedUser->id, 'gender' => 'P']);
        $legacyChangedStudent = Student::create([
            'user_id' => $legacyChangedUser->id,
            'class_id' => $this->class->id,
            'nis' => '1002',
            'nisn' => '0011223345',
        ]);

        $legacyDefaultUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Dodi Default',
            'email' => 'dodi@smkuji.sch.id',
            'password' => Hash::make('password'),
            'role' => 'siswa',
            'is_active' => true,
        ]);
        Profile::create(['user_id' => $legacyDefaultUser->id, 'gender' => 'L']);
        $legacyDefaultStudent = Student::create([
            'user_id' => $legacyDefaultUser->id,
            'class_id' => $this->class->id,
            'nis' => '1004',
            'nisn' => '0011223347',
        ]);

        // Halaman daftar siswa merender tombol on-demand reveal tanpa melakukan Hash::check()
        $this->actingAs($this->admin)
            ->get(route('adminsekolah.students'))
            ->assertOk()
            ->assertSee(route('adminsekolah.students.reveal-password', $legacyChangedStudent), false)
            ->assertSee(route('adminsekolah.students.reveal-password', $legacyDefaultStudent), false);

        // On-demand reveal untuk akun lama yang sudah ganti sandi -> found: false
        $this->actingAs($this->admin)
            ->getJson(route('adminsekolah.students.reveal-password', $legacyChangedStudent))
            ->assertOk()
            ->assertJson(['found' => false, 'label' => 'Sudah diubah (Reset untuk lihat)']);

        // On-demand reveal untuk akun lama default -> found: true dan otomatis menyimpan encrypted_password
        $this->actingAs($this->admin)
            ->getJson(route('adminsekolah.students.reveal-password', $legacyDefaultStudent))
            ->assertOk()
            ->assertJson(['found' => true, 'password' => 'password']);

        $this->assertSame('password', $legacyDefaultUser->fresh()->encrypted_password);

        // Login siswa lama otomatis mengisi encrypted_password
        $this->post(route('logout'));
        $this->post(route('login.post'), [
            'email' => 'siti@smkuji.sch.id',
            'password' => 'SandiLamaRahasia123!',
        ])->assertRedirect(route('student.home'));

        $this->assertSame('SandiLamaRahasia123!', $legacyChangedUser->fresh()->encrypted_password);
    }

    public function test_reset_without_mandatory_password_change_skips_first_login_and_popup(): void
    {
        $studentUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Andi Tanpa Wajib Ganti',
            'email' => 'andi@smkuji.sch.id',
            'password' => Hash::make('SandiLama123!'),
            'role' => 'siswa',
            'is_active' => true,
        ]);
        Profile::create(['user_id' => $studentUser->id, 'gender' => 'L']);
        $student = Student::create([
            'user_id' => $studentUser->id,
            'class_id' => $this->class->id,
            'nis' => '1003',
            'nisn' => '0011223346',
        ]);

        // Admin reset ke password default 'password' dengan opsi TIDAK wajib ganti password
        $this->actingAs($this->admin)
            ->from(route('adminsekolah.students'))
            ->post(route('adminsekolah.students.reset-password', $student), [
                'new_password' => 'password',
                'require_password_change' => '0',
            ])
            ->assertRedirect(route('adminsekolah.students'));

        $studentUser->refresh();
        $this->assertFalse($studentUser->must_change_password);
        $this->assertTrue($studentUser->skip_default_password_prompt);

        // Logout admin, lalu siswa login menggunakan password default 'password'
        $this->post(route('logout'));

        $loginResponse = $this->post(route('login.post'), [
            'email' => 'andi@smkuji.sch.id',
            'password' => 'password',
        ]);

        // Langsung masuk ke beranda siswa (tidak dialihkan ke password.first-login)
        $loginResponse->assertRedirect(route('student.home'));
        $this->get(route('student.home'))
            ->assertOk()
            ->assertViewMissing('forcePasswordChange');
    }
}
