<?php

namespace Tests\Feature;

use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolSetting;
use App\Models\Teacher;
use App\Models\User;
use App\Services\AttendanceQuoteService;
use App\Services\StudentSimulatorService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminStudentSimulatorTest extends TestCase
{
    use RefreshDatabase;

    protected School $school;

    protected User $adminUser;

    protected Major $majorGp;

    protected Major $majorDkv;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->school = School::create([
            'npsn' => '20209203',
            'name' => 'SMK Negeri 2 Garut',
            'address' => 'Jl. Suherman No. 90',
            'phone' => '0262-233131',
            'email' => 'info@smkn2garut.sch.id',
            'is_active' => true,
        ]);

        SchoolSetting::create([
            'school_id' => $this->school->id,
            'key' => 'feature_checkin_selfie',
            'value' => '0',
        ]);
        SchoolSetting::create([
            'school_id' => $this->school->id,
            'key' => 'feature_checkout_selfie',
            'value' => '0',
        ]);
        Cache::flush();

        $this->majorGp = Major::create([
            'school_id' => $this->school->id,
            'code' => 'GP',
            'name' => 'Teknik Geologi Pertambangan',
        ]);
        SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $this->majorGp->id,
            'name' => 'XII GP 1',
            'grade_level' => 'XII',
            'academic_year' => '2026/2027',
        ]);

        $this->majorDkv = Major::create([
            'school_id' => $this->school->id,
            'code' => 'DKV',
            'name' => 'Desain Komunikasi Visual',
        ]);
        SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $this->majorDkv->id,
            'name' => 'XII DKV 1',
            'grade_level' => 'XII',
            'academic_year' => '2026/2027',
        ]);

        PklPeriod::create([
            'school_id' => $this->school->id,
            'name' => 'Periode PKL 2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'is_active' => true,
        ]);

        $guruUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Guru Pembimbing Simulator',
            'email' => 'guru.sim@smkn2garut.sch.id',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
            'skip_default_password_prompt' => true,
        ]);
        Teacher::create(['user_id' => $guruUser->id, 'nip' => '19880101']);

        $this->adminUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Admin SMKN 2 Garut',
            'email' => 'admin@smkn2garut.sch.id',
            'password' => bcrypt('SecretAdmin123!'),
            'role' => 'admin-sekolah',
            'is_active' => true,
            'skip_default_password_prompt' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_admin_can_open_simulator_and_access_all_live_student_pages_without_losing_admin_session(): void
    {
        $simResp = $this->actingAs($this->adminUser)
            ->get(route('adminsekolah.student-simulator'));

        $simResp->assertOk()
            ->assertSee('Simulator Live Aplikasi Mobile Siswa')
            ->assertSee('student-simulator-frame', false)
            ->assertSee('SIM-PKL-'.$this->school->id);

        // Akses seluruh halaman nyata portal /siswa/* sebagai Admin yang sedang mengaktifkan simulator
        $studentRoutes = [
            route('student.home'),
            route('student.attendance'),
            route('student.journals'),
            route('student.messages'),
            route('student.leaderboard'),
            route('student.announcements'),
            route('student.incidents'),
            route('student.profile'),
        ];

        foreach ($studentRoutes as $url) {
            $this->actingAs($this->adminUser)->get($url)->assertOk();
        }

        // Pastikan sesi & akses halaman Admin Sekolah tetap utuh 100% (tidak ter-logout / tertimpa role siswa)
        $this->actingAs($this->adminUser)
            ->get(route('adminsekolah.dashboard'))
            ->assertOk();

        $this->actingAs($this->adminUser)
            ->get(route('adminsekolah.settings'))
            ->assertOk()
            ->assertSee('Buka Simulator Siswa');
    }

    public function test_admin_can_switch_major_simulate_late_sarcastic_checkin_fill_journal_and_complete_checkout(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-18 14:30:00'));

        // 1. Buka simulator
        $this->actingAs($this->adminUser)->get(route('adminsekolah.student-simulator'))->assertOk();

        // 2. Ganti jurusan siswa sandbox ke DKV
        $switchResp = $this->actingAs($this->adminUser)
            ->postJson(route('adminsekolah.student-simulator.configure'), [
                'action' => 'switch_major',
                'major_id' => $this->majorDkv->id,
            ]);

        $switchResp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('major.code', 'DKV');

        // 3. Ubah preset jam ke Simulasi Masuk Terlambat lalu jalankan check-in nyata di endpoint /siswa/checkin
        $this->actingAs($this->adminUser)
            ->postJson(route('adminsekolah.student-simulator.configure'), [
                'action' => 'time_preset',
                'time_preset' => StudentSimulatorService::PRESET_LATE,
            ])
            ->assertOk();

        $checkinResp = $this->actingAs($this->adminUser)
            ->postJson(route('student.checkin'), []);

        $checkinResp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('quote_popup.major_key', 'dkv')
            ->assertJsonPath('quote_popup.condition', 'checkin_late')
            ->assertJsonPath('quote_popup.is_late', true)
            ->assertJsonPath('quote_popup.is_simulator', true);

        $this->assertCount(49, $checkinResp->json('quote_popup.alternates'));

        $dkvLateQuotes = app(AttendanceQuoteService::class)->getPool('dkv', 'checkin_late');
        $this->assertContains($checkinResp->json('quote_popup.quote'), $dkvLateQuotes);

        // 4. Karena jurnal belum diisi, halaman Beranda siswa di simulator harus memuat cegatan pre_checkout_choice DKV
        $this->actingAs($this->adminUser)
            ->get(route('student.home'))
            ->assertOk()
            ->assertSee('pre_checkout_choice', false)
            ->assertSee('Isi Jurnal Dulu', false);

        // 5. Kirim jurnal harian nyata melalui endpoint /siswa/jurnal
        $this->actingAs($this->adminUser)
            ->post(route('student.journal.store'), [
                'date' => '2026-11-18',
                'activity_description' => 'Membuat rancangan tata letak identitas visual kampanye media sosial klien menggunakan grid modular serta melakukan ekspor aset produksi resolusi tinggi.',
                'action_type' => 'submit',
            ])
            ->assertRedirect(route('student.journals'));

        // 6. Lakukan presensi pulang nyata -> karena jurnal sudah terisi, wajib memunculkan popup all_complete DKV!
        $checkoutResp = $this->actingAs($this->adminUser)
            ->postJson(route('student.checkout'), []);

        $checkoutResp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('quote_popup.major_key', 'dkv')
            ->assertJsonPath('quote_popup.condition', 'all_complete')
            ->assertJsonPath('quote_popup.is_all_complete', true);
    }

    public function test_clicking_logout_inside_simulator_iframe_does_not_logout_admin_session(): void
    {
        $this->actingAs($this->adminUser)->get(route('adminsekolah.student-simulator'))->assertOk();

        $logoutResp = $this->actingAs($this->adminUser)
            ->withHeaders([
                'Referer' => route('student.profile'),
                'Sec-Fetch-Dest' => 'iframe',
            ])
            ->post(route('logout'));

        $logoutResp->assertRedirect(route('student.home'));
        $this->assertAuthenticatedAs($this->adminUser);
    }

    public function test_destroy_completely_cleans_up_sandbox_student_company_and_records(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-18 10:00:00'));

        $this->actingAs($this->adminUser)->get(route('adminsekolah.student-simulator'))->assertOk();

        $this->actingAs($this->adminUser)
            ->postJson(route('adminsekolah.student-simulator.configure'), [
                'action' => 'quick_state',
                'quick_state' => 'completed_all',
            ])
            ->assertOk();

        $sandboxEmail = app(StudentSimulatorService::class)->sandboxEmail($this->school->id);
        $sandboxUser = User::where('email', $sandboxEmail)->firstOrFail();
        $spklId = $sandboxUser->student->studentPkls()->firstOrFail()->id;

        $this->assertDatabaseHas('attendances', ['student_pkl_id' => $spklId]);
        $this->assertDatabaseHas('journals', ['student_pkl_id' => $spklId]);

        $delResp = $this->actingAs($this->adminUser)
            ->delete(route('adminsekolah.student-simulator.destroy'));

        $delResp->assertRedirect(route('adminsekolah.settings'));

        $this->assertDatabaseMissing('users', ['email' => $sandboxEmail]);
        $this->assertDatabaseMissing('attendances', ['student_pkl_id' => $spklId]);
        $this->assertDatabaseMissing('journals', ['student_pkl_id' => $spklId]);
        $this->assertDatabaseMissing('companies', [
            'school_id' => $this->school->id,
            'name' => StudentSimulatorService::SANDBOX_COMPANY_NAME,
        ]);
    }
}
