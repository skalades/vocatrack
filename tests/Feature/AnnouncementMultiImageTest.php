<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Major;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AnnouncementMultiImageTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $admin;

    private User $studentUser;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->school = School::create([
            'name' => 'SMK Negeri 1 Multi Foto',
            'npsn' => '20260777',
            'email' => 'smk.foto@sch.id',
            'phone' => '021-777888',
            'address' => 'Jl. Galeri No. 1',
            'is_active' => true,
        ]);

        $this->admin = User::create([
            'school_id' => $this->school->id,
            'name' => 'Admin Pengumuman',
            'email' => 'admin.foto@smk.sch.id',
            'password' => bcrypt('password'),
            'role' => 'admin-sekolah',
            'is_active' => true,
        ]);

        $major = Major::create([
            'school_id' => $this->school->id,
            'name' => 'Desain Komunikasi Visual',
            'code' => 'DKV',
        ]);

        $class = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $major->id,
            'name' => 'XI DKV 1',
            'grade_level' => 'XI',
            'academic_year' => '2026/2027',
        ]);

        $this->studentUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Siswa Galeri',
            'email' => 'siswa.foto@smk.sch.id',
            'password' => bcrypt('password'),
            'role' => 'siswa',
            'is_active' => true,
        ]);

        Student::create([
            'user_id' => $this->studentUser->id,
            'class_id' => $class->id,
            'nisn' => '0099112233',
            'nis' => '20267701',
        ]);
    }

    public function test_admin_can_publish_update_and_delete_announcement_with_multiple_photos(): void
    {
        $files = [
            UploadedFile::fake()->image('banner1.jpg', 800, 600),
            UploadedFile::fake()->image('banner2.png', 800, 600),
            UploadedFile::fake()->image('banner3.jpg', 800, 600),
        ];

        // 1. Admin membuat pengumuman dengan 3 foto sekaligus
        $createRes = $this->actingAs($this->admin)->post(route('adminsekolah.announcements.store'), [
            'title' => 'Panduan Pembekalan PKL Multi Foto',
            'category' => 'kegiatan',
            'target_role' => 'all',
            'content' => 'Silakan cek ketiga lampiran jadwal pembekalan pada pengumuman ini.',
            'images' => $files,
        ]);

        $createRes->assertRedirect(route('adminsekolah.announcements'));

        $ann = Announcement::firstOrFail();
        $this->assertCount(3, $ann->all_image_paths);
        $this->assertCount(3, $ann->image_urls);
        $this->assertSame($ann->all_image_paths[0], $ann->image_path);

        foreach ($ann->all_image_paths as $path) {
            Storage::disk('public')->assertExists($path);
        }

        // 2. Endpoint detail JSON siswa mengembalikan seluruh image_urls
        $jsonRes = $this->actingAs($this->studentUser)
            ->getJson(route('student.announcements.show', $ann));
        $jsonRes->assertOk();
        $jsonRes->assertJsonCount(3, 'image_urls');
        $jsonRes->assertJsonPath('image_url', $ann->image_url);

        // 3. Admin mengedit: hapus 1 foto tertentu + tambah 2 foto baru -> total 4 foto
        $pathToRemove = $ann->all_image_paths[1];
        $updateRes = $this->actingAs($this->admin)->put(route('adminsekolah.announcements.update', $ann), [
            'title' => 'Panduan Pembekalan PKL (Revisi)',
            'category' => 'kegiatan',
            'target_role' => 'all',
            'content' => 'Lampiran diperbarui.',
            'is_active' => 1,
            'removed_images' => [$pathToRemove],
            'images' => [
                UploadedFile::fake()->image('banner4.jpg', 800, 600),
                UploadedFile::fake()->image('banner5.jpg', 800, 600),
            ],
        ]);
        $updateRes->assertRedirect(route('adminsekolah.announcements'));

        $ann->refresh();
        $this->assertCount(4, $ann->all_image_paths);
        Storage::disk('public')->assertMissing($pathToRemove);
        foreach ($ann->all_image_paths as $path) {
            Storage::disk('public')->assertExists($path);
        }

        // 4. Penolakan bila total foto melebihi batas maksimal (5 foto)
        $tooManyRes = $this->actingAs($this->admin)->put(route('adminsekolah.announcements.update', $ann), [
            'title' => 'Panduan Pembekalan PKL (Revisi)',
            'category' => 'kegiatan',
            'target_role' => 'all',
            'content' => 'Mencoba unggah melebihi batas.',
            'images' => [
                UploadedFile::fake()->image('extra1.jpg'),
                UploadedFile::fake()->image('extra2.jpg'),
            ],
        ]);
        $tooManyRes->assertSessionHasErrors('images');

        // 5. Hapus pengumuman membersihkan seluruh file foto di disk
        $pathsBeforeDelete = $ann->all_image_paths;
        $this->actingAs($this->admin)
            ->delete(route('adminsekolah.announcements.destroy', $ann))
            ->assertRedirect(route('adminsekolah.announcements'));

        foreach ($pathsBeforeDelete as $path) {
            Storage::disk('public')->assertMissing($path);
        }
    }
}
