<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminMobileLayoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function adminUser(): User
    {
        $user = User::where('email', 'admin@smkn2garut.sch.id')->first()
            ?? User::where('role', 'admin-sekolah')->first();

        if (! $user) {
            $this->markTestSkipped('Admin sekolah user not seeded');
        }

        return $user;
    }

    public function test_admin_sekolah_renders_adaptive_mobile_dock_and_can_toggle_modes(): void
    {
        $user = $this->adminUser();

        // 1. Default adaptive mode renders native mobile header, bottom sheet menu, dock & mobile quick strip
        $autoRes = $this->actingAs($user)->get(route('adminsekolah.dashboard'));
        $autoRes->assertOk();
        $autoRes->assertSee('data-admin-view="auto"', false);
        $autoRes->assertSee('id="admin-mobile-header"', false);
        $autoRes->assertSee('id="admin-menu-sheet"', false);
        $autoRes->assertSee('id="admin-menu-sheet-search"', false);
        $autoRes->assertSee('aria-label="Navigasi Cepat Admin"', false);
        $autoRes->assertSee('id="admin-nav-quick-filter"', false);
        $autoRes->assertSee('Mode Mobile', false);

        // 2. Explicit ?view=mobile persists in session and shows Mode Desktop toggle
        $mobileRes = $this->actingAs($user)->get(route('adminsekolah.dashboard', ['view' => 'mobile']));
        $mobileRes->assertOk();
        $mobileRes->assertSee('data-admin-view="mobile"', false);
        $mobileRes->assertSee('id="admin-mobile-header"', false);
        $mobileRes->assertSee('Mode Desktop', false);

        $followUp = $this->actingAs($user)->get(route('adminsekolah.students'));
        $followUp->assertOk();
        $followUp->assertSee('data-admin-view="mobile"', false);
        $followUp->assertSee('admin-mobile-grid', false);
        $followUp->assertSee('admin-desktop-only', false);
        $followUp->assertSee('admin-page-header-shell', false);
        $followUp->assertSee('data-admin-action-menu', false);
        $followUp->assertDontSee('<main class="flex-1 flex flex-col p-3 sm:p-6 lg:p-8 overflow-y-auto animate-fade-in', false);

        // 3. Switch back to auto/desktop mode
        $backRes = $this->actingAs($user)->get(route('adminsekolah.dashboard', ['view' => 'auto']));
        $backRes->assertOk();
        $backRes->assertSee('data-admin-view="auto"', false);
        $backRes->assertSee('Mode Mobile', false);
    }

    public function test_all_admin_sekolah_routes_render_cleanly_with_adaptive_mobile_ui(): void
    {
        $user = $this->adminUser();

        $routes = [
            'adminsekolah.dashboard',
            'adminsekolah.settings',
            'adminsekolah.majors',
            'adminsekolah.students',
            'adminsekolah.student-archive',
            'adminsekolah.teachers',
            'adminsekolah.companies',
            'adminsekolah.plotting',
            'adminsekolah.attendance-monitoring',
            'adminsekolah.compliance-analytics',
            'adminsekolah.supervisions',
            'adminsekolah.announcements',
            'adminsekolah.holidays',
            'adminsekolah.messages',
            'adminsekolah.incidents',
            'adminsekolah.certificates',
            'adminsekolah.parent-links',
            'adminsekolah.map',
            'adminsekolah.billing',
        ];

        foreach ($routes as $routeName) {
            $res = $this->actingAs($user)->get(route($routeName, ['view' => 'mobile']));
            $res->assertOk();
            $res->assertSee('id="admin-mobile-header"', false);
            $res->assertSee('id="admin-menu-sheet"', false);
            $res->assertSee('aria-label="Navigasi Cepat Admin"', false);
        }

        $companiesRes = $this->actingAs($user)->get(route('adminsekolah.companies', ['view' => 'mobile']));
        $companiesRes->assertOk();
        $companiesRes->assertSee('id="modal-student-cards"', false);
    }
}
