<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherDashboardAnnouncementsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Announcement::query()->delete();
    }

    public function test_all_scoped_announcements_appear_on_teacher_desktop_and_mobile_dashboard(): void
    {
        $teacherUser = User::where('role', 'guru-pembimbing')->first();
        $this->assertNotNull($teacherUser);

        $admin = User::where('role', 'admin-sekolah')
            ->where('school_id', $teacherUser->school_id)
            ->first();
        $this->assertNotNull($admin);

        $createdTitles = [];
        for ($i = 1; $i <= 5; $i++) {
            $title = "Pengumuman Lengkap Guru #{$i}";
            $createdTitles[] = $title;
            Announcement::create([
                'school_id' => $teacherUser->school_id,
                'author_id' => $admin->id,
                'title' => $title,
                'content' => "Konten pengumuman ke-{$i} untuk guru.",
                'category' => $i === 1 ? 'penting' : 'umum',
                'target_role' => $i % 2 === 0 ? 'guru-pembimbing' : 'all',
                'target_major_id' => null,
                'is_pinned' => $i === 1,
                'is_active' => true,
                'published_at' => now()->subMinutes($i),
            ]);
        }

        // Desktop dashboard shows all 5 announcements (not capped at 3) and auto-popup modal
        $desktop = $this->actingAs($teacherUser)->get(route('guru.dashboard', ['view' => 'desktop']));
        $desktop->assertStatus(200);
        $desktop->assertViewHas('recentAnnouncements', fn ($items) => $items->count() === 5);
        $desktop->assertViewHas('unreadAnnouncements', fn ($items) => $items->count() === 5);
        $desktop->assertSee('id="announcement-modal"', false);
        foreach ($createdTitles as $title) {
            $desktop->assertSee($title, false);
        }

        // Mobile dashboard shows all 5 announcements and auto-popup modal
        $mobile = $this->actingAs($teacherUser)->get(route('guru.dashboard', ['view' => 'mobile']));
        $mobile->assertStatus(200);
        $mobile->assertViewHas('recentAnnouncements', fn ($items) => $items->count() === 5);
        $mobile->assertViewHas('unreadAnnouncements', fn ($items) => $items->count() === 5);
        $mobile->assertSee('id="announcement-modal"', false);
        foreach ($createdTitles as $title) {
            $mobile->assertSee($title, false);
        }
    }

    public function test_teacher_can_mark_announcement_as_read_and_remove_from_unread_popup_queue(): void
    {
        $teacherUser = User::where('role', 'guru-pembimbing')->first();
        $admin = User::where('role', 'admin-sekolah')
            ->where('school_id', $teacherUser->school_id)
            ->first();

        $ann1 = Announcement::create([
            'school_id' => $teacherUser->school_id,
            'author_id' => $admin->id,
            'title' => 'Popup Guru Pertama',
            'content' => 'Harus dibaca guru.',
            'category' => 'penting',
            'target_role' => 'guru-pembimbing',
            'is_active' => true,
            'published_at' => now(),
        ]);

        $ann2 = Announcement::create([
            'school_id' => $teacherUser->school_id,
            'author_id' => $admin->id,
            'title' => 'Popup Guru Kedua',
            'content' => 'Pengumuman berikutnya.',
            'category' => 'umum',
            'target_role' => 'all',
            'is_active' => true,
            'published_at' => now()->subMinute(),
        ]);

        $this->actingAs($teacherUser)
            ->postJson(route('guru.announcements.read', $ann1->id))
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('announcement_reads', [
            'announcement_id' => $ann1->id,
            'user_id' => $teacherUser->id,
        ]);

        // Unread queue now has only ann2, while recentAnnouncements still lists both
        $dashboard = $this->actingAs($teacherUser)->get(route('guru.dashboard', ['view' => 'mobile']));
        $dashboard->assertStatus(200);
        $unread = $dashboard->viewData('unreadAnnouncements');
        $this->assertCount(1, $unread);
        $this->assertSame($ann2->id, $unread[0]['id']);
        $this->assertCount(2, $dashboard->viewData('recentAnnouncements'));
    }
}
