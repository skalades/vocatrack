<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Company;
use App\Models\Journal;
use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\StudentPkl;
use App\Models\Teacher;
use App\Models\User;
use App\Services\AttendanceQuoteService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttendanceQuotePopupTest extends TestCase
{
    use RefreshDatabase;

    protected School $school;

    protected Company $company;

    protected Major $major;

    protected StudentPkl $spkl;

    protected User $studentUser;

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

        $this->major = Major::create([
            'school_id' => $this->school->id,
            'code' => 'GP',
            'name' => 'Teknik Geologi Pertambangan',
        ]);

        $class = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $this->major->id,
            'name' => 'XII GP 1',
            'grade_level' => 'XII',
            'academic_year' => '2026/2027',
        ]);

        $this->company = Company::create([
            'school_id' => $this->school->id,
            'name' => 'PT Pertamina Geothermal Kamojang',
            'address' => 'Kamojang, Garut',
            'contact_person' => 'Budi PIC',
            'phone' => '0812345678',
            'work_days' => '5_days',
            'gps_enabled' => false,
            'is_pkl_started' => true,
            'override_hours' => true,
            'custom_work_hours' => json_encode([
                'checkin_start' => '06:00:00',
                'checkin_late' => '08:00:00',
                'checkin_alfa' => '11:00:00',
                'checkout_start' => '16:00:00',
            ]),
        ]);

        $period = PklPeriod::create([
            'school_id' => $this->school->id,
            'name' => 'Periode 2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'is_active' => true,
        ]);

        $guruUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Guru Pembimbing',
            'email' => 'guru@smkn2garut.sch.id',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        $teacher = Teacher::create(['user_id' => $guruUser->id, 'nip' => '19900101']);

        $this->studentUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Fakhri Pratama',
            'email' => 'fakhri@smkn2garut.sch.id',
            'password' => bcrypt('password'),
            'role' => 'siswa',
            'is_active' => true,
        ]);
        $student = Student::create([
            'user_id' => $this->studentUser->id,
            'class_id' => $class->id,
            'nis' => '2026001',
            'nisn' => '0099887766',
        ]);

        $this->spkl = StudentPkl::create([
            'school_id' => $this->school->id,
            'student_id' => $student->id,
            'company_id' => $this->company->id,
            'pkl_period_id' => $period->id,
            'teacher_id' => $teacher->id,
            'status' => 'active',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_all_10_smkn2_majors_and_fallback_contain_50_unique_quotes_across_all_5_conditions_and_dpib_is_excluded(): void
    {
        $expectedMajors = ['gp', 'tav', 'fi', 'dkv', 'tl', 'tei', 'tkr', 'titl', 'tp', 'pspt'];
        $configuredMajors = array_keys((array) config('attendance_quotes.majors', []));

        $this->assertEqualsCanonicalizing($expectedMajors, $configuredMajors);
        $this->assertNotContains('dpib', $configuredMajors);
        $this->assertFileDoesNotExist(resource_path('data/attendance_quotes/dpib.php'));

        $service = app(AttendanceQuoteService::class);
        $allPacksToVerify = array_merge($expectedMajors, ['umum']);

        foreach ($allPacksToVerify as $majorKey) {
            $allInFile = [];
            foreach (AttendanceQuoteService::CONDITIONS as $condition) {
                $pool = $service->getPool($majorKey, $condition);
                $this->assertCount(
                    50,
                    $pool,
                    "Jurusan [{$majorKey}] kondisi [{$condition}] harus memiliki tepat 50 quotes."
                );

                $normalized = [];
                foreach ($pool as $idx => $quote) {
                    $this->assertIsString($quote);
                    $clean = trim($quote);
                    $this->assertNotEmpty($clean, "Quote kosong pada [{$majorKey}][{$condition}] indeks {$idx}.");
                    $norm = mb_strtolower($clean);
                    $normalized[] = $norm;
                    $allInFile[] = $norm;
                }

                $this->assertCount(
                    50,
                    array_unique($normalized),
                    "Seluruh 50 quotes pada [{$majorKey}][{$condition}] harus unik."
                );
            }

            $this->assertCount(
                250,
                array_unique($allInFile),
                "Seluruh 250 quotes lintas 5 kondisi pada berkas [{$majorKey}] harus 100% unik."
            );
        }
    }

    public function test_major_resolution_handles_aliases_and_excludes_dpib_from_dkv(): void
    {
        $service = app(AttendanceQuoteService::class);

        $this->assertSame('gp', $service->resolveMajorKey(new Major(['code' => 'GP', 'name' => 'Teknik Geologi Pertambangan'])));
        $this->assertSame('tl', $service->resolveMajorKey(new Major(['code' => 'LOG', 'name' => 'Teknik Logistik'])));
        $this->assertSame('tl', $service->resolveMajorKey(new Major(['code' => 'TL', 'name' => 'Teknik Logistik'])));
        $this->assertSame('pspt', $service->resolveMajorKey(new Major(['code' => 'BC', 'name' => 'Broadcasting dan Perfilman'])));
        $this->assertSame('pspt', $service->resolveMajorKey(new Major(['code' => 'PSPT', 'name' => 'Produksi dan Siaran Program Televisi'])));
        $this->assertSame('tkr', $service->resolveMajorKey(new Major(['code' => 'TKRO', 'name' => 'Teknik Kendaraan Ringan Otomotif'])));
        $this->assertSame('fi', $service->resolveMajorKey(new Major(['code' => 'FI', 'name' => 'Farmasi Industri'])));
        $this->assertSame('dkv', $service->resolveMajorKey(new Major(['code' => 'DKV', 'name' => 'Desain Komunikasi Visual'])));

        // DPIB tidak boleh nyasar ke DKV walaupun sama-sama diawali kata "Desain"
        $this->assertSame('umum', $service->resolveMajorKey(new Major([
            'code' => 'DPIB',
            'name' => 'Desain Pemodelan dan Informasi Bangunan',
        ])));
    }

    public function test_on_time_checkin_returns_major_specific_checkin_quote(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-18 07:15:00'));

        $response = $this->actingAs($this->studentUser)
            ->postJson(route('student.checkin'), []);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('quote_popup.condition', 'checkin')
            ->assertJsonPath('quote_popup.major_key', 'gp')
            ->assertJsonPath('quote_popup.major_code', 'GP')
            ->assertJsonPath('quote_popup.total', 50)
            ->assertJsonPath('quote_popup.is_late', false)
            ->assertJsonPath('quote_popup.needs_journal_reminder', false)
            ->assertJsonPath('quote_popup.is_all_complete', false);

        $payload = $response->json('quote_popup');
        $gpCheckinPool = app(AttendanceQuoteService::class)->getPool('gp', 'checkin');
        $this->assertContains($payload['quote'], $gpCheckinPool);
        $this->assertFalse($payload['is_simulator']);
        $this->assertCount(0, $payload['alternates']);
    }

    public function test_late_checkin_returns_polite_sarcastic_checkin_late_quote(): void
    {
        // checkin_late perusahaan diset 08:00:00, checkin_alfa 11:00:00 -> 08:25 tercatat terlambat
        Carbon::setTestNow(Carbon::parse('2026-11-18 08:25:00'));

        $response = $this->actingAs($this->studentUser)
            ->postJson(route('student.checkin'), []);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('quote_popup.condition', 'checkin_late')
            ->assertJsonPath('quote_popup.major_key', 'gp')
            ->assertJsonPath('quote_popup.total', 50)
            ->assertJsonPath('quote_popup.is_late', true)
            ->assertJsonPath('quote_popup.status', 'terlambat');

        $payload = $response->json('quote_popup');
        $gpLatePool = app(AttendanceQuoteService::class)->getPool('gp', 'checkin_late');
        $this->assertContains($payload['quote'], $gpLatePool);
    }

    public function test_pre_checkout_interactive_choice_popup_is_rendered_only_when_journal_is_empty(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-18 16:15:00'));

        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'date' => '2026-11-18',
            'checkin_time' => '07:10:00',
            'status' => 'hadir',
            'is_within_radius' => true,
        ]);

        // Saat jurnal belum diisi: Beranda & Halaman Tiket memuat payload pre_checkout_choice
        $homeResp = $this->actingAs($this->studentUser)->get(route('student.home'));
        $homeResp->assertOk()
            ->assertSee('pre_checkout_choice', false)
            ->assertSee('handleStudentCheckoutClick', false)
            ->assertSee('Isi Jurnal Dulu', false)
            ->assertSee('Lanjut Presensi Pulang', false);

        $attResp = $this->actingAs($this->studentUser)->get(route('student.attendance'));
        $attResp->assertOk()
            ->assertSee('pre_checkout_choice', false)
            ->assertSee('handleStudentCheckoutClick', false);

        // Setelah siswa memilih mengisi jurnal lebih dulu:
        Journal::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'date' => '2026-11-18',
            'activity_description' => 'Melakukan deskripsi litologi sampel inti bor dan pengukuran struktur geologi lapangan secara terperinci.',
            'status' => 'submitted',
        ]);

        // Halaman Jurnal menampilkan pintasan "Jurnal Hari Ini Sudah Tersimpan!" -> "Presensi Pulang"
        $journalResp = $this->actingAs($this->studentUser)->get(route('student.journals'));
        $journalResp->assertOk()
            ->assertSee('Jurnal Hari Ini Sudah Tersimpan!', false)
            ->assertSee(route('student.attendance', ['mode' => 'checkout']), false);

        // Dan popup cegatan pre_checkout_choice tidak lagi aktif (null) karena jurnal sudah terisi
        $homeAfterResp = $this->actingAs($this->studentUser)->get(route('student.home'));
        $homeAfterResp->assertOk()
            ->assertDontSee('"mode":"pre_checkout_choice"', false);
    }

    public function test_checkout_with_empty_journal_returns_checkout_quote_and_major_journal_missing_quote(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-18 16:15:00'));

        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'date' => '2026-11-18',
            'checkin_time' => '07:10:00',
            'status' => 'hadir',
            'is_within_radius' => true,
        ]);

        $response = $this->actingAs($this->studentUser)
            ->postJson(route('student.checkout'), []);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('quote_popup.condition', 'checkout')
            ->assertJsonPath('quote_popup.major_key', 'gp')
            ->assertJsonPath('quote_popup.total', 50)
            ->assertJsonPath('quote_popup.needs_journal_reminder', true)
            ->assertJsonPath('quote_popup.is_all_complete', false)
            ->assertJsonPath('quote_popup.journal_url', route('student.journals'));

        $payload = $response->json('quote_popup');
        $service = app(AttendanceQuoteService::class);
        $this->assertContains($payload['quote'], $service->getPool('gp', 'checkout'));
        $this->assertContains($payload['journal_reminder_quote'], $service->getPool('gp', 'journal_missing'));
        $this->assertFalse($payload['is_simulator']);
        $this->assertCount(0, $payload['journal_reminder_alternates']);
    }

    public function test_checkout_when_journal_already_filled_returns_all_complete_quote(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-18 16:15:00'));

        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'date' => '2026-11-18',
            'checkin_time' => '07:10:00',
            'status' => 'hadir',
            'is_within_radius' => true,
        ]);

        Journal::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'date' => '2026-11-18',
            'activity_description' => 'Pemetaan singkapan batuan andesit dan pencatatan strike/dip di lapangan Kamojang.',
            'status' => 'submitted',
        ]);

        $response = $this->actingAs($this->studentUser)
            ->postJson(route('student.checkout'), []);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('quote_popup.condition', 'all_complete')
            ->assertJsonPath('quote_popup.major_key', 'gp')
            ->assertJsonPath('quote_popup.total', 50)
            ->assertJsonPath('quote_popup.is_all_complete', true)
            ->assertJsonPath('quote_popup.needs_journal_reminder', false)
            ->assertJsonPath('quote_popup.journal_reminder_quote', null);

        $payload = $response->json('quote_popup');
        $service = app(AttendanceQuoteService::class);
        $this->assertContains($payload['quote'], $service->getPool('gp', 'all_complete'));
    }
}
