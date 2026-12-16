<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Major;
use App\Models\School;
use App\Models\Teacher;
use App\Models\User;
use App\Services\CompanyLogoService;
use App\Services\StorageQuotaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CompanyLogoUploadTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $admin;

    private User $kajurUser;

    private Major $major;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->school = School::create([
            'npsn' => '20209901',
            'name' => 'SMK Negeri 2 Garut',
            'address' => 'Jl. Suherman No. 90',
            'phone' => '0262-233141',
            'email' => 'info@smkn2garut.sch.id',
            'is_active' => true,
        ]);

        $this->admin = User::create([
            'school_id' => $this->school->id,
            'name' => 'Admin Sekolah',
            'email' => 'admin.logo@smkn2garut.sch.id',
            'password' => bcrypt('password'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);

        $this->kajurUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Kajur RPL',
            'email' => 'kajur.logo@smkn2garut.sch.id',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);

        $teacher = Teacher::create([
            'user_id' => $this->kajurUser->id,
            'nip' => '198601012010011009',
        ]);

        $this->major = Major::create([
            'school_id' => $this->school->id,
            'head_teacher_id' => $teacher->id,
            'code' => 'RPL',
            'name' => 'Rekayasa Perangkat Lunak',
        ]);
    }

    public function test_admin_sekolah_can_create_company_with_logo_and_tracks_storage(): void
    {
        $logo = UploadedFile::fake()->image('pt_garut_logo.png', 240, 240);

        $response = $this->actingAs($this->admin)->post(route('adminsekolah.companies.store'), [
            'name' => 'PT Mitra Sertifikat Nusantara',
            'address' => 'Jl. Industri No. 12 Garut',
            'contact_person' => 'Budi Santoso',
            'phone' => '081234567890',
            'work_days' => '5_days',
            'logo' => $logo,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $company = Company::where('name', 'PT Mitra Sertifikat Nusantara')->firstOrFail();
        $this->assertNotNull($company->logo_path);
        $this->assertStringStartsWith("schools/{$this->school->id}/companies/", $company->logo_path);
        $this->assertSame(asset('storage/'.$company->logo_path), $company->logo_url);
        Storage::disk('public')->assertExists($company->logo_path);

        $this->school->refresh();
        $this->assertGreaterThan(0, $this->school->storage_used_bytes);
        $this->assertSame(
            (int) Storage::disk('public')->size($company->logo_path),
            app(StorageQuotaService::class)->calculateSchoolStorage($this->school)
        );
    }

    public function test_admin_sekolah_can_replace_and_remove_company_logo(): void
    {
        $firstLogo = UploadedFile::fake()->image('first.png', 180, 180);
        $firstPath = app(CompanyLogoService::class)->store($this->school, $firstLogo);

        $company = Company::create([
            'school_id' => $this->school->id,
            'name' => 'PT Ganti Logo',
            'address' => 'Jl. Cimanuk No. 5',
            'contact_person' => 'Siti',
            'phone' => '081111222333',
            'logo_path' => $firstPath,
            'work_days' => '5_days',
        ]);

        // Replace with a new logo
        $secondLogo = UploadedFile::fake()->image('second.webp', 200, 200);
        $this->actingAs($this->admin)
            ->put(route('adminsekolah.companies.update', $company), [
                'name' => 'PT Ganti Logo',
                'address' => 'Jl. Cimanuk No. 5',
                'contact_person' => 'Siti',
                'phone' => '081111222333',
                'work_days' => '5_days',
                'logo' => $secondLogo,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $company->refresh();
        $this->assertNotSame($firstPath, $company->logo_path);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($company->logo_path);

        $secondPath = $company->logo_path;

        // Remove existing logo
        $this->actingAs($this->admin)
            ->put(route('adminsekolah.companies.update', $company), [
                'name' => 'PT Ganti Logo',
                'address' => 'Jl. Cimanuk No. 5',
                'contact_person' => 'Siti',
                'phone' => '081111222333',
                'work_days' => '5_days',
                'remove_logo' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $company->refresh();
        $this->assertNull($company->logo_path);
        $this->assertNull($company->logo_url);
        Storage::disk('public')->assertMissing($secondPath);
    }

    public function test_destroying_company_deletes_logo_file(): void
    {
        $logo = UploadedFile::fake()->image('delete_me.png', 160, 160);
        $logoPath = app(CompanyLogoService::class)->store($this->school, $logo);

        $company = Company::create([
            'school_id' => $this->school->id,
            'name' => 'PT Hapus Bersih',
            'address' => 'Jl. Merpati',
            'contact_person' => 'Dedi',
            'phone' => '081299998888',
            'logo_path' => $logoPath,
            'work_days' => '5_days',
        ]);

        Storage::disk('public')->assertExists($logoPath);

        $this->actingAs($this->admin)
            ->delete(route('adminsekolah.companies.destroy', $company))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('companies', ['id' => $company->id]);
        Storage::disk('public')->assertMissing($logoPath);
    }

    public function test_invalid_company_logo_files_are_rejected(): void
    {
        $pdf = UploadedFile::fake()->create('company.pdf', 120, 'application/pdf');

        $this->actingAs($this->admin)
            ->post(route('adminsekolah.companies.store'), [
                'name' => 'PT File Salah',
                'address' => 'Jl. Tes',
                'contact_person' => 'Andi',
                'phone' => '081200001111',
                'work_days' => '5_days',
                'logo' => $pdf,
            ])
            ->assertSessionHasErrors('logo');

        $oversized = UploadedFile::fake()->image('huge.png')->size(2500);

        $this->actingAs($this->admin)
            ->post(route('adminsekolah.companies.store'), [
                'name' => 'PT File Kebesaran',
                'address' => 'Jl. Tes',
                'contact_person' => 'Andi',
                'phone' => '081200001111',
                'work_days' => '5_days',
                'logo' => $oversized,
            ])
            ->assertSessionHasErrors('logo');
    }

    public function test_kajur_can_upload_replace_and_remove_company_logo(): void
    {
        $logo1 = UploadedFile::fake()->image('kajur1.png', 200, 200);

        $this->actingAs($this->kajurUser)
            ->post(route('kajur.companies.store'), [
                'name' => 'PT Kajur Tech',
                'address' => 'Jl. Pembangunan',
                'contact_person' => 'Rina',
                'phone' => '081355556666',
                'work_days' => '5_days',
                'logo' => $logo1,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $company = Company::where('name', 'PT Kajur Tech')->firstOrFail();
        $this->assertNotNull($company->logo_path);
        $path1 = $company->logo_path;
        Storage::disk('public')->assertExists($path1);

        $logo2 = UploadedFile::fake()->image('kajur2.jpg', 200, 200);
        $this->actingAs($this->kajurUser)
            ->put(route('kajur.companies.update', $company), [
                'name' => 'PT Kajur Tech',
                'address' => 'Jl. Pembangunan',
                'contact_person' => 'Rina',
                'phone' => '081355556666',
                'work_days' => '5_days',
                'logo' => $logo2,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $company->refresh();
        $path2 = $company->logo_path;
        $this->assertNotSame($path1, $path2);
        Storage::disk('public')->assertMissing($path1);
        Storage::disk('public')->assertExists($path2);

        $this->actingAs($this->kajurUser)
            ->put(route('kajur.companies.update', $company), [
                'name' => 'PT Kajur Tech',
                'address' => 'Jl. Pembangunan',
                'contact_person' => 'Rina',
                'phone' => '081355556666',
                'work_days' => '5_days',
                'remove_logo' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $company->refresh();
        $this->assertNull($company->logo_path);
        Storage::disk('public')->assertMissing($path2);
    }

    public function test_company_logo_service_generates_certificate_ready_data_uri(): void
    {
        $logo = UploadedFile::fake()->image('cert_logo.png', 150, 150);
        $path = app(CompanyLogoService::class)->store($this->school, $logo);

        $company = Company::create([
            'school_id' => $this->school->id,
            'name' => 'PT Data URI',
            'address' => 'Jl. Garut',
            'contact_person' => 'Hendra',
            'phone' => '081277778888',
            'logo_path' => $path,
            'work_days' => '5_days',
        ]);

        $dataUri = app(CompanyLogoService::class)->toDataUri($company);
        $this->assertNotNull($dataUri);
        $this->assertStringStartsWith('data:image/png;base64,', $dataUri);

        $companyWithoutLogo = new Company(['name' => 'No Logo']);
        $this->assertNull(app(CompanyLogoService::class)->toDataUri($companyWithoutLogo));
    }

    public function test_admin_and_kajur_company_views_render_multipart_logo_upload_forms(): void
    {
        $adminView = $this->actingAs($this->admin)->get(route('adminsekolah.companies'));
        $adminView->assertStatus(200);
        $adminView->assertSee('enctype="multipart/form-data"', false);
        $adminView->assertSee('name="logo"', false);
        $adminView->assertSee('Logo Resmi Perusahaan', false);

        $kajurView = $this->actingAs($this->kajurUser)->get(route('kajur.companies'));
        $kajurView->assertStatus(200);
        $kajurView->assertSee('enctype="multipart/form-data"', false);
        $kajurView->assertSee('name="logo"', false);
        $kajurView->assertSee('Logo Resmi Perusahaan', false);
    }
}
