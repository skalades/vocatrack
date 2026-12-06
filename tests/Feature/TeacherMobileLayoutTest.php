<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherMobileLayoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_teacher_can_switch_to_dedicated_mobile_layout(): void
    {
        $user = User::where('role', 'guru-pembimbing')->first();
        if (!$user) {
            $this->markTestSkipped('Guru pembimbing user not seeded');
        }

        // 1. Explicit ?view=mobile switch
        $response = $this->actingAs($user)->get(route('guru.dashboard', ['view' => 'mobile']));
        $response->assertStatus(200);
        $response->assertSee('data-teacher-shell', false);
        $response->assertSee('id="teacher-menu-sheet"', false);
        $response->assertSee('id="teacher-menu-sheet-search"', false);
        $response->assertSee('teacher-mobile-dock', false);
        $response->assertSee('aria-label="Navigasi Cepat Guru"', false);
        $response->assertSee('title="Beralih ke Tampilan Laptop/Desktop"', false);
        $response->assertSee('Portal Guru Pembimbing', false);
        $response->assertSee('id="live-clock-digits"', false);
        $response->assertDontSee('title="Kembali ke Dashboard"', false);
        $response->assertSee('Hadir Hari Ini', false);
        $response->assertSee('Rekap Kehadiran Hari Ini', false);
        $response->assertSee('Perhatian Hari Ini', false);
        $response->assertSee('Buka Monitoring Lengkap', false);

        // 2. Session should persist mobile layout on subsequent visit without query param
        $followUp = $this->actingAs($user)->get(route('guru.monitoring'));
        $followUp->assertStatus(200);
        $followUp->assertSee('data-teacher-shell', false);
        $followUp->assertSee('title="Kembali ke Dashboard"', false);
        $followUp->assertSee('Live Presensi', false);
        $followUp->assertSee('Monitoring Presensi', false);
        $followUp->assertSee('id="mobileDateFilterForm"', false);
        $followUp->assertSee('Hadir Tepat', false);

        $journalsMobile = $this->actingAs($user)->get(route('guru.journals'));
        $journalsMobile->assertStatus(200);
        $journalsMobile->assertSee('data-teacher-shell', false);
        $journalsMobile->assertSee('title="Kembali ke Dashboard"', false);
        $journalsMobile->assertSee('Review Jurnal (Tingkat 2)', false);
        $journalsMobile->assertSee('Logbook Jurnal PKL', false);
        $journalsMobile->assertSee('Antrean Butuh Validasi', false);
        $journalsMobile->assertSee('id="m-tab-btn-students"', false);
        $journalsMobile->assertSee('id="m-view-students"', false);

        $requestsMobile = $this->actingAs($user)->get(route('guru.requests'));
        $requestsMobile->assertStatus(200);
        $requestsMobile->assertSee('data-teacher-shell', false);
        $requestsMobile->assertSee('title="Kembali ke Dashboard"', false);
        $requestsMobile->assertSee('Izin & Sakit Siswa', false);
        $requestsMobile->assertSee('Menunggu Keputusan', false);
        $requestsMobile->assertSee('id="mobile-requests-container"', false);

        // Verify all remaining teacher pages render cleanly inside revamped mobile app shell
        foreach ([
            'guru.students',
            'guru.assessments',
            'guru.supervisions',
            'guru.reports',
            'guru.incidents',
            'guru.announcements',
            'guru.parent-links',
            'guru.map',
        ] as $routeName) {
            $pageRes = $this->actingAs($user)->get(route($routeName));
            $pageRes->assertOk();
            $pageRes->assertSee('data-teacher-shell', false);
            $pageRes->assertSee('id="teacher-menu-sheet"', false);
            $pageRes->assertSee('teacher-mobile-dock', false);
            $pageRes->assertSee('title="Kembali ke Dashboard"', false);
        }

        // 3. Explicit ?view=desktop switch
        $desktopRes = $this->actingAs($user)->get(route('guru.dashboard', ['view' => 'desktop']));
        $desktopRes->assertStatus(200);
        $desktopRes->assertDontSee('data-teacher-shell', false);
        $desktopRes->assertDontSee('id="live-clock-digits"', false);
        $desktopRes->assertSee('id="sidebar-menu"', false);

        $desktopMon = $this->actingAs($user)->get(route('guru.monitoring'));
        $desktopMon->assertStatus(200);
        $desktopMon->assertDontSee('id="mobileDateFilterForm"', false);
        $desktopMon->assertSee('Total Log Kehadiran', false);

        $desktopJournals = $this->actingAs($user)->get(route('guru.journals'));
        $desktopJournals->assertStatus(200);
        $desktopJournals->assertDontSee('id="m-tab-btn-students"', false);
        $desktopJournals->assertSee('id="tab-btn-students"', false);

        $desktopRequests = $this->actingAs($user)->get(route('guru.requests'));
        $desktopRequests->assertStatus(200);
        $desktopRequests->assertDontSee('id="mobile-requests-container"', false);
        $desktopRequests->assertSee('Total Permohonan', false);
    }

    public function test_teacher_auto_detects_mobile_user_agent(): void
    {
        $user = User::where('role', 'guru-pembimbing')->first();
        if (!$user) {
            $this->markTestSkipped('Guru pembimbing user not seeded');
        }

        // Clear session
        session()->forget('teacher_view_mode');

        // Request with iPhone User-Agent
        $response = $this->actingAs($user)
            ->withHeaders(['User-Agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 16_5 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1'])
            ->get(route('guru.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('data-teacher-shell', false);
        $response->assertSee('id="teacher-menu-sheet"', false);
        $response->assertSee('id="teacher-menu-sheet-search"', false);
        $response->assertSee('teacher-mobile-dock', false);
        $response->assertSee('aria-label="Navigasi Cepat Guru"', false);
    }

    public function test_walikelas_pages_render_dedicated_mobile_layout_without_desktop_tables(): void
    {
        $user = User::where('role', 'guru-pembimbing')
            ->whereHas('teacher.homeroomClasses')
            ->first();

        if (!$user) {
            $this->markTestSkipped('Wali kelas user not seeded');
        }

        // Switch to mobile layout
        $dash = $this->actingAs($user)->get(route('walikelas.dashboard', ['view' => 'mobile']));
        $dash->assertOk();
        $dash->assertSee('data-teacher-shell', false);
        $dash->assertSee('Portal Wali Kelas', false);
        $dash->assertSee('Rekap Kehadiran Hari Ini', false);
        $dash->assertSee('toggleMobileSidebar', false);
        $dash->assertDontSee('Selamat Datang,', false);

        // Sub-pages should stay in mobile layout and render mobile cards instead of wide desktop tables
        foreach ([
            'walikelas.students',
            'walikelas.attendance',
            'walikelas.journals',
            'walikelas.incidents',
            'walikelas.grades',
            'walikelas.parent-links',
        ] as $routeName) {
            $res = $this->actingAs($user)->get(route($routeName));
            $res->assertOk();
            $res->assertSee('data-teacher-shell', false);
            $res->assertSee('title="Kembali ke Dashboard"', false);
            $res->assertDontSee('min-w-[960px]', false);
            $res->assertDontSee('min-w-[1080px]', false);
        }

        // Switch back to desktop layout
        $desktop = $this->actingAs($user)->get(route('walikelas.dashboard', ['view' => 'desktop']));
        $desktop->assertOk();
        $desktop->assertDontSee('data-teacher-shell', false);
        $desktop->assertSee('Selamat Datang,', false);
    }

    public function test_teacher_mobile_hero_header_receives_controller_journal_stats(): void
    {
        $user = User::where('role', 'guru-pembimbing')
            ->whereHas('teacher.studentPkls')
            ->first();

        if (!$user) {
            $this->markTestSkipped('Guru pembimbing with placements not seeded');
        }

        $spkl = $user->teacher->studentPkls()->first();

        \App\Models\Journal::create([
            'school_id' => $spkl->school_id,
            'student_pkl_id' => $spkl->id,
            'date' => now()->subDays(3)->toDateString(),
            'activity_description' => 'Membuat laporan PKL harian uji coba #1',
            'status' => 'review_guru',
        ]);
        \App\Models\Journal::create([
            'school_id' => $spkl->school_id,
            'student_pkl_id' => $spkl->id,
            'date' => now()->subDays(2)->toDateString(),
            'activity_description' => 'Membuat laporan PKL harian uji coba #2',
            'status' => 'approved',
        ]);
        \App\Models\Journal::create([
            'school_id' => $spkl->school_id,
            'student_pkl_id' => $spkl->id,
            'date' => now()->subDay()->toDateString(),
            'activity_description' => 'Membuat laporan PKL harian uji coba #3',
            'status' => 'revision',
        ]);

        $response = $this->actingAs($user)->get(route('guru.journals', ['view' => 'mobile']));
        $response->assertOk();

        // Hero header must display non-zero stats forwarded from controller (not 0/0 Jurnal)
        $response->assertDontSee('/0 Jurnal', false);
        $expectedApproved = \App\Models\Journal::whereIn('student_pkl_id', $user->teacher->studentPkls()->pluck('id'))->where('status', 'approved')->count();
        $expectedTotal = \App\Models\Journal::whereIn('student_pkl_id', $user->teacher->studentPkls()->pluck('id'))->count();
        $this->assertGreaterThanOrEqual(3, $expectedTotal);
        $this->assertGreaterThanOrEqual(1, $expectedApproved);

        $html = $response->getContent();
        $this->assertStringContainsString("{$expectedApproved}<span class=\"text-white/50 text-xs\">/{$expectedTotal}</span> Jurnal", $html);
    }
}
