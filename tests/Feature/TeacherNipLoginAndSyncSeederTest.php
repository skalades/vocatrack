<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\School;
use App\Models\SchoolSetting;
use App\Models\Teacher;
use App\Models\User;
use Database\Seeders\Smkn2GarutTeacherNipSyncSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TeacherNipLoginAndSyncSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_and_principal_can_login_with_nip_and_dash_is_rejected(): void
    {
        $school = School::create([
            'npsn' => '20209203',
            'name' => 'SMK Negeri 2 Garut',
            'address' => 'Jl. Suherman No. 90',
            'phone' => '0262-233141',
            'email' => 'info@smkn2garut.sch.id',
            'is_active' => true,
        ]);

        SchoolSetting::create([
            'school_id' => $school->id,
            'key' => 'kepsek_nip',
            'value' => '197010091997021002',
        ]);

        $kepsekUser = User::create([
            'school_id' => $school->id,
            'name' => 'Nur Al Purkon, S.Pd., M.Si.',
            'email' => 'kepsek@smkn2garut.sch.id',
            'password' => Hash::make('Rahasia#2026'),
            'role' => 'kepala-sekolah',
            'is_active' => true,
        ]);

        $teacherUser = User::create([
            'school_id' => $school->id,
            'name' => 'Herdi Pebryana Putra, S.T',
            'email' => 'guru@smkn2garut.sch.id',
            'password' => Hash::make('GuruAman#2026'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);

        Teacher::create([
            'user_id' => $teacherUser->id,
            'nip' => '199402122025211138',
        ]);

        // Guru tanpa NIP (null)
        $nonAsnUser = User::create([
            'school_id' => $school->id,
            'name' => 'Mustofa, M.Pd.',
            'email' => 'mustofa@smkn2garut.sch.id',
            'password' => Hash::make('NonAsn#2026'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        Teacher::create([
            'user_id' => $nonAsnUser->id,
            'nip' => null,
        ]);

        // Login page displays NIP support
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Alamat Email / NISN / NIP');

        // 1. Guru dapat login menggunakan NIP tanpa spasi
        $this->post(route('login.post'), [
            'email' => '199402122025211138',
            'password' => 'GuruAman#2026',
        ])->assertRedirect(route('guru.dashboard'));

        $this->assertAuthenticatedAs($teacherUser);
        $this->post(route('logout'));

        // 2. Guru dapat login menggunakan NIP yang ditempel dengan spasi
        $this->post(route('login.post'), [
            'email' => '19940212 202521 1 138',
            'password' => 'GuruAman#2026',
        ])->assertRedirect(route('guru.dashboard'));

        $this->assertAuthenticatedAs($teacherUser);
        $this->post(route('logout'));

        // 3. Kepala Sekolah dapat login menggunakan kepsek_nip
        $this->post(route('login.post'), [
            'email' => '197010091997021002',
            'password' => 'Rahasia#2026',
        ])->assertRedirect(route('kepsek.dashboard'));

        $this->assertAuthenticatedAs($kepsekUser);
        $this->post(route('logout'));

        // 4. Karakter '-' tidak boleh dianggap valid NIP login
        $this->post(route('login.post'), [
            'email' => '-',
            'password' => 'NonAsn#2026',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_smkn2_garut_nip_sync_seeder_updates_nips_safely_without_overwriting_passwords_and_is_idempotent(): void
    {
        $school = School::create([
            'npsn' => '20209203',
            'name' => 'SMK Negeri 2 Garut',
            'address' => 'Jl. Suherman No. 90',
            'phone' => '0262-233141',
            'email' => 'info@smkn2garut.sch.id',
            'is_active' => true,
        ]);

        SchoolSetting::create([
            'school_id' => $school->id,
            'key' => 'kepsek_nip',
            'value' => '197108251998021004',
        ]);

        $kepsek = User::create([
            'school_id' => $school->id,
            'name' => 'Nur Al Purkon, S.Pd., M.Si.',
            'email' => 'kepsek@smkn2garut.sch.id',
            'password' => Hash::make('KepsekLivePass!'),
            'role' => 'kepala-sekolah',
            'is_active' => true,
        ]);

        // Simulasikan guru existing dengan password live custom & NIP null / salah + penulisan nama berbeda gelar
        $herdi = User::create([
            'school_id' => $school->id,
            'name' => 'Herdi Pebryana Putra, S.T',
            'email' => 'guru@smkn2garut.sch.id',
            'password' => Hash::make('LivePasswordHerdi!'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        Teacher::create(['user_id' => $herdi->id, 'nip' => '198702142011011003']);

        $iceu = User::create([
            'school_id' => $school->id,
            'name' => 'Iceu Setiawati',
            'email' => 'iceu@smkn2garut.sch.id',
            'password' => Hash::make('LivePasswordIceu!'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        Profile::create(['user_id' => $iceu->id, 'gender' => 'P']);
        Teacher::create(['user_id' => $iceu->id, 'nip' => null]);

        $garnita = User::create([
            'school_id' => $school->id,
            'name' => 'Garnita Rizky Amelia S, S.Pd.',
            'email' => 'garnita.rizky@smkn2garut.sch.id',
            'password' => Hash::make('LivePasswordGarnita!'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        Teacher::create(['user_id' => $garnita->id, 'nip' => null]);

        // Jalankan seeder 2x (idempoten)
        $this->seed(Smkn2GarutTeacherNipSyncSeeder::class);
        $countAfterFirstRun = User::where('school_id', $school->id)->where('role', 'guru-pembimbing')->count();

        $this->seed(Smkn2GarutTeacherNipSyncSeeder::class);
        $countAfterSecondRun = User::where('school_id', $school->id)->where('role', 'guru-pembimbing')->count();

        // Jumlah guru tidak terduplikasi (154 guru + 1 kepsek terpisah)
        $this->assertEquals(154, $countAfterFirstRun);
        $this->assertEquals($countAfterFirstRun, $countAfterSecondRun);

        // Password live existing tidak boleh tertimpa!
        $herdi->refresh();
        $iceu->refresh();
        $garnita->refresh();
        $kepsek->refresh();

        $this->assertTrue(Hash::check('LivePasswordHerdi!', $herdi->password));
        $this->assertTrue(Hash::check('LivePasswordIceu!', $iceu->password));
        $this->assertTrue(Hash::check('LivePasswordGarnita!', $garnita->password));
        $this->assertTrue(Hash::check('KepsekLivePass!', $kepsek->password));

        // NIP terupdate tepat
        $this->assertEquals('199402122025211138', $herdi->teacher->fresh()->nip);
        $this->assertEquals('197001041994122004', $iceu->teacher->fresh()->nip);
        $this->assertEquals('199006182025212129', $garnita->teacher->fresh()->nip);

        // Kepsek NIP terupdate tanpa menciptakan row Teacher untuk kepsek
        $this->assertEquals(
            '197010091997021002',
            SchoolSetting::where('school_id', $school->id)->where('key', 'kepsek_nip')->value('value')
        );
        $this->assertNull($kepsek->teacher);

        // Non-ASN ('-') tetap memiliki nip = null
        $mustofa = User::where('school_id', $school->id)->where('name', 'like', '%Mustofa%')->first();
        $this->assertNotNull($mustofa);
        $this->assertNull($mustofa->teacher->nip);
    }
}
