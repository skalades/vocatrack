<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\StudentPkl;
use App\Models\Supervisor;
use App\Models\Teacher;
use App\Models\User;
use App\Services\SchoolThemeService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SchoolThemeFeatureTest extends TestCase
{
    use RefreshDatabase;

    private School $schoolA;

    private School $schoolB;

    private User $adminA;

    private User $adminB;

    private User $teacherA;

    private User $studentUserA;

    private Student $studentA;

    private User $dudiUserA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->schoolA = School::create([
            'npsn' => '20209001',
            'name' => 'SMK Negeri 2 Garut',
            'address' => 'Jl. Suherman No. 90 Garut',
            'phone' => '0262-233141',
            'email' => 'info@smkn2garut.sch.id',
            'is_active' => true,
        ]);

        $this->schoolB = School::create([
            'npsn' => '20209002',
            'name' => 'SMK Negeri Pembanding',
            'address' => 'Jl. Merdeka No. 1',
            'phone' => '0262-111222',
            'email' => 'info@smkpembanding.sch.id',
            'is_active' => true,
        ]);

        $this->adminA = User::create([
            'school_id' => $this->schoolA->id,
            'name' => 'Admin SMKN 2 Garut',
            'email' => 'admin.a@smkn2garut.sch.id',
            'password' => bcrypt('password'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);

        $this->adminB = User::create([
            'school_id' => $this->schoolB->id,
            'name' => 'Admin Sekolah B',
            'email' => 'admin.b@smkpembanding.sch.id',
            'password' => bcrypt('password'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);

        $this->teacherA = User::create([
            'school_id' => $this->schoolA->id,
            'name' => 'Guru Pembimbing A',
            'email' => 'guru.a@smkn2garut.sch.id',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);

        $teacherModelA = Teacher::create([
            'user_id' => $this->teacherA->id,
            'nip' => '198501012010011001',
        ]);

        $majorA = Major::create([
            'school_id' => $this->schoolA->id,
            'name' => 'Rekayasa Perangkat Lunak',
            'code' => 'RPL',
        ]);

        $classA = SchoolClass::create([
            'school_id' => $this->schoolA->id,
            'major_id' => $majorA->id,
            'name' => 'XII RPL 1',
            'academic_year' => '2026/2027',
        ]);

        $this->studentUserA = User::create([
            'school_id' => $this->schoolA->id,
            'name' => 'Siswa A',
            'email' => 'siswa.a@smkn2garut.sch.id',
            'password' => bcrypt('password'),
            'role' => 'siswa',
            'is_active' => true,
        ]);

        $this->studentA = Student::create([
            'user_id' => $this->studentUserA->id,
            'class_id' => $classA->id,
            'nis' => '2026001',
            'nisn' => '0099887766',
        ]);

        $companyA = Company::create([
            'school_id' => $this->schoolA->id,
            'name' => 'PT Mitra Garut',
            'address' => 'Jl. Cimanuk No. 10',
            'contact_person' => 'Budi',
            'phone' => '0262-555666',
            'latitude' => -7.216,
            'longitude' => 107.901,
            'radius_meters' => 100,
            'is_pkl_started' => true,
        ]);

        $periodA = PklPeriod::create([
            'school_id' => $this->schoolA->id,
            'name' => 'Gelombang 1 2026',
            'start_date' => Carbon::today()->subDays(10)->toDateString(),
            'end_date' => Carbon::today()->addDays(60)->toDateString(),
            'is_active' => true,
        ]);

        StudentPkl::create([
            'school_id' => $this->schoolA->id,
            'student_id' => $this->studentA->id,
            'company_id' => $companyA->id,
            'pkl_period_id' => $periodA->id,
            'teacher_id' => $teacherModelA->id,
            'status' => 'active',
        ]);

        $this->dudiUserA = User::create([
            'school_id' => null,
            'name' => 'Mentor DUDI A',
            'email' => 'dudi.a@mitragarut.co.id',
            'password' => bcrypt('password'),
            'role' => 'pembimbing-dudi',
            'is_active' => true,
        ]);

        Supervisor::create([
            'user_id' => $this->dudiUserA->id,
            'company_id' => $companyA->id,
            'position' => 'Lead Engineer',
        ]);
    }

    public function test_default_theme_renders_forest_and_meta_color(): void
    {
        $response = $this->actingAs($this->adminA)->get(route('adminsekolah.settings'));

        $response->assertStatus(200);
        $response->assertSee('data-school-theme="forest"', false);
        $response->assertSee('<meta name="theme-color" content="#0B2B25">', false);
        $response->assertSee('Tema &amp; Palet Warna Sistem Sekolah', false);
        $response->assertSee('Biru Royal, Emas &amp; Merah Patriot (Palet Logo)', false);
    }

    public function test_admin_sekolah_can_update_school_theme_to_royal_gold(): void
    {
        // Warm cache first to verify cache invalidation on update
        $this->assertSame('forest', $this->schoolA->getSystemThemeKey());

        $response = $this->actingAs($this->adminA)->post(route('adminsekolah.settings.theme'), [
            'system_theme' => 'royal-gold',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('school_settings', [
            'school_id' => $this->schoolA->id,
            'key' => 'system_theme',
            'value' => 'royal-gold',
        ]);

        $this->assertSame('royal-gold', $this->schoolA->getSystemThemeKey());

        $this->assertDatabaseHas('activity_logs', [
            'school_id' => $this->schoolA->id,
            'action' => 'system_theme_updated',
            'module' => 'school_settings',
        ]);

        $page = $this->actingAs($this->adminA)->get(route('adminsekolah.settings'));
        $page->assertStatus(200);
        $page->assertSee('data-school-theme="royal-gold"', false);
        $page->assertSee('<meta name="theme-color" content="#0D356E">', false);
    }

    public function test_invalid_theme_key_is_rejected(): void
    {
        $response = $this->actingAs($this->adminA)->post(route('adminsekolah.settings.theme'), [
            'system_theme' => 'invalid-neon-theme',
        ]);

        $response->assertSessionHasErrors('system_theme');
        $this->assertSame('forest', $this->schoolA->getSystemThemeKey());
    }

    public function test_theme_is_isolated_per_school_and_propagates_to_school_roles(): void
    {
        app(SchoolThemeService::class)->updateForSchool($this->schoolA, 'royal-gold');

        // School A roles see royal-gold
        $this->actingAs($this->adminA)
            ->get(route('adminsekolah.dashboard'))
            ->assertStatus(200)
            ->assertSee('data-school-theme="royal-gold"', false);

        $this->actingAs($this->teacherA)
            ->get(route('guru.dashboard'))
            ->assertStatus(200)
            ->assertSee('data-school-theme="royal-gold"', false);

        $this->actingAs($this->studentUserA)
            ->get(route('student.home'))
            ->assertStatus(200)
            ->assertSee('data-school-theme="royal-gold"', false)
            ->assertSee('<meta name="theme-color" content="#0D356E">', false);

        // pembimbing-dudi without users.school_id resolves theme via company -> school_id without lazy-loading crash
        $this->assertSame('royal-gold', app(SchoolThemeService::class)->resolveForUser($this->dudiUserA)['key']);

        // School B remains on default forest theme
        $this->actingAs($this->adminB)
            ->get(route('adminsekolah.dashboard'))
            ->assertStatus(200)
            ->assertSee('data-school-theme="forest"', false)
            ->assertSee('<meta name="theme-color" content="#0B2B25">', false);
    }

    public function test_unauthorized_roles_cannot_update_school_theme(): void
    {
        $this->actingAs($this->studentUserA)
            ->post(route('adminsekolah.settings.theme'), ['system_theme' => 'royal-gold'])
            ->assertStatus(403);

        $this->actingAs($this->teacherA)
            ->post(route('adminsekolah.settings.theme'), ['system_theme' => 'royal-gold'])
            ->assertStatus(403);

        $this->assertSame('forest', $this->schoolA->getSystemThemeKey());
    }

    public function test_public_parent_monitoring_page_renders_student_school_theme(): void
    {
        app(SchoolThemeService::class)->updateForSchool($this->schoolA, 'royal-gold');

        $response = $this->get(route('parent.monitor', ['token' => $this->studentA->parent_token]));

        $response->assertStatus(200);
        $response->assertSee('data-school-theme="royal-gold"', false);
        $response->assertSee('<meta name="theme-color" content="#0D356E">', false);
    }

    public function test_authenticated_pwa_manifest_uses_school_theme_colors(): void
    {
        app(SchoolThemeService::class)->updateForSchool($this->schoolA, 'royal-gold');

        $response = $this->actingAs($this->studentUserA)->get('/manifest.webmanifest');

        $response->assertStatus(200);
        $response->assertJson([
            'theme_color' => '#0D356E',
            'background_color' => '#F4F7FC',
        ]);
    }

    public function test_hero_backdrop_renders_all_eleven_smkn2_garut_majors(): void
    {
        $expectedMajors = ['DPIB', 'GP', 'TKR', 'TP', 'TITL', 'TAV', 'TEI', 'DKV', 'PSPT', 'TL', 'FI'];

        foreach ([
            [$this->studentUserA, 'student.home'],
            [$this->teacherA, 'guru.dashboard'],
            [$this->adminA, 'adminsekolah.dashboard'],
        ] as [$user, $route]) {
            $response = $this->actingAs($user)->get(route($route));
            $response->assertStatus(200);
            $response->assertSee('vt-majors-bg', false);
            foreach ($expectedMajors as $code) {
                $response->assertSee("data-major=\"{$code}\"", false);
            }
        }
    }

    public function test_admin_dashboard_attendance_matrix_renders_cleanly_across_themes(): void
    {
        foreach (['forest', 'royal-gold'] as $themeKey) {
            app(SchoolThemeService::class)->updateForSchool($this->schoolA, $themeKey);

            $response = $this->actingAs($this->adminA)->get(route('adminsekolah.dashboard'));
            $response->assertStatus(200);
            $response->assertSee("data-school-theme=\"{$themeKey}\"", false);
            $response->assertSee('Ringkasan Presensi Siswa Hari Ini');
            $response->assertSee('Tepat Waktu');
            $response->assertSee('Lewat Jam Masuk');
            $response->assertSee('Permohonan Izin');
            $response->assertSee('Surat Dokter');
            $response->assertSee('Tanpa Keterangan');
        }
    }

    public function test_royal_gold_theme_harmonizes_all_tailwind_accent_scales_and_menu_sheet(): void
    {
        $themesCss = file_get_contents(resource_path('css/themes.css'));
        $this->assertNotFalse($themesCss);

        foreach ([
            '--color-violet-50',
            '--color-orange-50',
            '--color-cyan-50',
            '--color-pink-50',
            '--color-fuchsia-50',
            '--color-lime-50',
            '--color-green-50',
            '--color-yellow-50',
            '--color-red-50',
            '.bg-\[\#F8FAF9\]',
        ] as $tokenOrSelector) {
            $this->assertStringContainsString($tokenOrSelector, $themesCss);
        }

        app(SchoolThemeService::class)->updateForSchool($this->schoolA, 'royal-gold');

        $response = $this->actingAs($this->adminA)->get(route('adminsekolah.dashboard'));
        $response->assertStatus(200);
        $response->assertSee('id="admin-menu-sheet"', false);
        $response->assertSee('bg-lime-50 text-lime-700', false);
        $response->assertDontSee('bg-lime-100 text-lime-800', false);
    }

    public function test_school_logo_renders_across_all_portal_levels_with_fallback_when_absent(): void
    {
        $logoPath = 'schools/1/logo/smkn2.png';
        $logoUrlFragment = 'storage/'.$logoPath;

        $companyA = Company::where('school_id', $this->schoolA->id)->firstOrFail();
        $dudiHttpUser = User::create([
            'school_id' => $this->schoolA->id,
            'name' => 'Mentor DUDI HTTP',
            'email' => 'dudi.http@mitragarut.co.id',
            'password' => bcrypt('password'),
            'role' => 'pembimbing-dudi',
            'is_active' => true,
        ]);
        Supervisor::create([
            'user_id' => $dudiHttpUser->id,
            'company_id' => $companyA->id,
            'position' => 'Supervisor Lapangan',
        ]);

        // Without logo uploaded, all portals render cleanly using initials / fallback
        $this->actingAs($this->adminA)
            ->get(route('adminsekolah.dashboard'))
            ->assertStatus(200)
            ->assertDontSee($logoUrlFragment, false);

        $this->actingAs($this->studentUserA)
            ->get(route('student.home'))
            ->assertStatus(200)
            ->assertDontSee($logoUrlFragment, false);

        $this->actingAs($this->studentUserA)
            ->get(route('student.profile'))
            ->assertStatus(200)
            ->assertDontSee($logoUrlFragment, false);

        $this->actingAs($this->teacherA)
            ->get(route('guru.dashboard'))
            ->assertStatus(200)
            ->assertDontSee($logoUrlFragment, false);

        $this->actingAs($dudiHttpUser)
            ->get(route('dudi.dashboard'))
            ->assertStatus(200)
            ->assertDontSee($logoUrlFragment, false);

        $this->get(route('parent.monitor', ['token' => $this->studentA->parent_token]))
            ->assertStatus(200)
            ->assertDontSee($logoUrlFragment, false);

        // Warm branding cache, then update School A logo and confirm automatic cache invalidation
        app(SchoolThemeService::class)->resolveBrandingForSchoolId($this->schoolA->id);
        $this->schoolA->update(['logo_path' => $logoPath]);

        $this->assertSame($logoPath, app(SchoolThemeService::class)->resolveBrandingForUser($this->dudiUserA)['logo_path']);

        $this->actingAs($this->adminA)
            ->get(route('adminsekolah.dashboard'))
            ->assertStatus(200)
            ->assertSee($logoUrlFragment, false);

        $this->actingAs($this->studentUserA)
            ->get(route('student.home'))
            ->assertStatus(200)
            ->assertSee($logoUrlFragment, false);

        $this->actingAs($this->studentUserA)
            ->get(route('student.profile'))
            ->assertStatus(200)
            ->assertSee($logoUrlFragment, false);

        $this->actingAs($this->teacherA)
            ->get(route('guru.dashboard'))
            ->assertStatus(200)
            ->assertSee($logoUrlFragment, false);

        $this->actingAs($dudiHttpUser)
            ->get(route('dudi.dashboard'))
            ->assertStatus(200)
            ->assertSee($logoUrlFragment, false);

        $this->get(route('parent.monitor', ['token' => $this->studentA->parent_token]))
            ->assertStatus(200)
            ->assertSee($logoUrlFragment, false);

        // School B remains isolated without School A's logo
        $this->actingAs($this->adminB)
            ->get(route('adminsekolah.dashboard'))
            ->assertStatus(200)
            ->assertDontSee($logoUrlFragment, false);
    }

    protected function tearDown(): void
    {
        Cache::flush();
        parent::tearDown();
    }
}
