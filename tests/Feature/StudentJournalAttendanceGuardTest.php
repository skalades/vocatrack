<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Company;
use App\Models\Journal;
use App\Models\JournalApproval;
use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentPkl;
use App\Models\Supervisor;
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentJournalAttendanceGuardTest extends TestCase
{
    use RefreshDatabase;

    protected School $school;

    protected User $studentUser;

    protected User $guruUser;

    protected User $dudiUser;

    protected StudentPkl $spkl;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::create([
            'npsn' => '30301122',
            'name' => 'SMK Uji Jurnal Presensi',
            'address' => 'Jl. Merdeka No. 10',
            'phone' => '022-555111',
            'email' => 'smk@jurnalguard.sch.id',
            'is_active' => true,
        ]);

        $major = Major::create([
            'school_id' => $this->school->id,
            'code' => 'TKJ',
            'name' => 'Teknik Komputer dan Jaringan',
        ]);

        $class = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $major->id,
            'name' => 'XII TKJ 1',
            'grade_level' => 'XII',
            'academic_year' => '2026/2027',
        ]);

        $company = Company::create([
            'school_id' => $this->school->id,
            'name' => 'PT Nusantara Network',
            'address' => 'Bandung',
            'contact_person' => 'Budi',
            'phone' => '08123456789',
            'work_days' => '5_days',
            'is_pkl_started' => true,
            'requires_industry_approval' => true,
        ]);

        $period = PklPeriod::create([
            'school_id' => $this->school->id,
            'name' => 'Periode 2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'is_active' => true,
        ]);

        $this->guruUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Guru Pembimbing',
            'email' => 'guru@jurnalguard.sch.id',
            'password' => bcrypt('password'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        $teacher = Teacher::create([
            'user_id' => $this->guruUser->id,
            'school_id' => $this->school->id,
            'nip' => '19880101',
        ]);

        $this->dudiUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Mentor DUDI',
            'email' => 'dudi@jurnalguard.sch.id',
            'password' => bcrypt('password'),
            'role' => 'pembimbing-dudi',
            'is_active' => true,
        ]);
        $supervisor = Supervisor::create([
            'user_id' => $this->dudiUser->id,
            'company_id' => $company->id,
        ]);

        $this->studentUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Siswa Uji',
            'email' => 'siswa@jurnalguard.sch.id',
            'password' => bcrypt('password'),
            'role' => 'siswa',
            'is_active' => true,
        ]);
        $student = Student::create([
            'user_id' => $this->studentUser->id,
            'class_id' => $class->id,
            'nis' => '20261001',
            'nisn' => '0099887766',
        ]);

        $this->spkl = StudentPkl::create([
            'school_id' => $this->school->id,
            'student_id' => $student->id,
            'company_id' => $company->id,
            'pkl_period_id' => $period->id,
            'teacher_id' => $teacher->id,
            'supervisor_id' => $supervisor->id,
            'status' => 'active',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
        ]);
    }

    private function validDescription(): string
    {
        return 'Melakukan konfigurasi VLAN pada switch core dan memverifikasi konektivitas antar subnet di ruang server.';
    }

    private function dummyPhotoPayload(): array
    {
        return ['data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='];
    }

    public function test_student_cannot_store_journal_before_checkin(): void
    {
        $today = Carbon::today()->toDateString();

        $response = $this->actingAs($this->studentUser)->post(route('student.journal.store'), [
            'date' => $today,
            'activity_description' => $this->validDescription(),
            'compressed_photos' => $this->dummyPhotoPayload(),
            'action_type' => 'submit',
        ]);

        $response->assertSessionHasErrors(['attendance']);
        $this->assertDatabaseCount('journals', 0);

        // Endpoint JSON PWA juga harus menolak dengan 422
        $jsonResponse = $this->actingAs($this->studentUser)
            ->postJson(route('student.journal.store'), [
                'date' => $today,
                'activity_description' => $this->validDescription(),
                'compressed_photos' => $this->dummyPhotoPayload(),
                'action_type' => 'submit',
            ]);

        $jsonResponse->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['attendance']]);
        $this->assertDatabaseCount('journals', 0);
    }

    public function test_student_cannot_store_journal_when_izin_sakit_or_alfa(): void
    {
        foreach (['izin', 'sakit', 'alfa'] as $index => $status) {
            $date = Carbon::today()->subDays($index)->toDateString();

            Attendance::create([
                'school_id' => $this->school->id,
                'student_pkl_id' => $this->spkl->id,
                'date' => $date,
                'status' => $status,
            ]);

            $response = $this->actingAs($this->studentUser)->post(route('student.journal.store'), [
                'date' => $date,
                'activity_description' => $this->validDescription(),
                'compressed_photos' => $this->dummyPhotoPayload(),
                'action_type' => 'submit',
            ]);

            $response->assertSessionHasErrors(['attendance']);
            $this->assertDatabaseMissing('journals', [
                'student_pkl_id' => $this->spkl->id,
                'date' => $date,
            ]);
        }
    }

    public function test_student_can_store_journal_when_hadir_terlambat_dinas_luar_or_luar_kantor(): void
    {
        foreach (['hadir', 'terlambat', 'dinas_luar', 'luar_kantor'] as $index => $status) {
            $date = Carbon::today()->subDays($index)->toDateString();

            Attendance::create([
                'school_id' => $this->school->id,
                'student_pkl_id' => $this->spkl->id,
                'date' => $date,
                'status' => $status,
                'checkin_time' => '07:45:00',
            ]);

            $response = $this->actingAs($this->studentUser)->post(route('student.journal.store'), [
                'date' => $date,
                'activity_description' => $this->validDescription(),
                'compressed_photos' => $this->dummyPhotoPayload(),
                'action_type' => 'submit',
            ]);

            $response->assertRedirect(route('student.journals'));
            $response->assertSessionHas('success');
            $this->assertTrue(
                Journal::where('student_pkl_id', $this->spkl->id)->forDate($date)->exists(),
                "Journal harus tersimpan untuk status presensi {$status}"
            );
        }

        // Dinas Luar tanpa check-in aktual tetap ditolak mengisi jurnal
        $uncheckedDate = Carbon::today()->subDays(6)->toDateString();
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'date' => $uncheckedDate,
            'status' => 'dinas_luar',
            'checkin_time' => null,
        ]);

        $blockedRes = $this->actingAs($this->studentUser)->post(route('student.journal.store'), [
            'date' => $uncheckedDate,
            'activity_description' => $this->validDescription(),
            'compressed_photos' => $this->dummyPhotoPayload(),
            'action_type' => 'submit',
        ]);
        $blockedRes->assertSessionHasErrors(['attendance']);
        $this->assertFalse(Journal::where('student_pkl_id', $this->spkl->id)->forDate($uncheckedDate)->exists());
    }

    public function test_student_can_revise_previous_revision_journal_without_today_checkin(): void
    {
        $yesterday = Carbon::yesterday()->toDateString();

        // Hari ini siswa BELUM absen masuk (atau bahkan sedang sakit/izin)
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'date' => Carbon::today()->toDateString(),
            'status' => 'sakit',
        ]);

        // Kemarin ada jurnal berstatus revision (termasuk kasus sudah pernah diapprove tier 1 lalu direvisi tier 2)
        $revisionJournal = Journal::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'date' => $yesterday,
            'activity_description' => 'Catatan awal kegiatan jaringan yang masih terlalu singkat untuk disetujui.',
            'status' => 'revision',
        ]);

        JournalApproval::create([
            'journal_id' => $revisionJournal->id,
            'approver_id' => $this->dudiUser->id,
            'role_level' => 'pembimbing-dudi',
            'status' => 'approved',
            'notes' => 'Ok dari DUDI',
            'created_at' => now()->subDay(),
        ]);
        JournalApproval::create([
            'journal_id' => $revisionJournal->id,
            'approver_id' => $this->guruUser->id,
            'role_level' => 'guru-pembimbing',
            'status' => 'revision',
            'notes' => 'Mohon perjelas detail teknis perangkat.',
            'created_at' => now()->subHours(12),
        ]);

        $updatedText = 'Perbaikan jurnal: melakukan konfigurasi trunk port 802.1Q dan pengujian ping antar VLAN 10 dan VLAN 20 di ruang server.';
        $response = $this->actingAs($this->studentUser)->post(route('student.journal.store'), [
            'date' => $yesterday,
            'activity_description' => $updatedText,
            'compressed_photos' => $this->dummyPhotoPayload(),
            'action_type' => 'submit',
        ]);

        $response->assertRedirect(route('student.journals'));
        $response->assertSessionHas('success');

        $revisionJournal->refresh();
        $this->assertSame($updatedText, $revisionJournal->activity_description);
        $this->assertSame('submitted', $revisionJournal->status);
    }

    public function test_draft_journal_does_not_get_revision_exemption_without_attendance(): void
    {
        $yesterday = Carbon::yesterday()->toDateString();

        $draftJournal = Journal::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'date' => $yesterday,
            'activity_description' => $this->validDescription(),
            'status' => 'draft',
        ]);

        // Edit draft via storeJournal tanpa presensi pada tanggal draft
        $responseStore = $this->actingAs($this->studentUser)->post(route('student.journal.store'), [
            'date' => $yesterday,
            'activity_description' => 'Mencoba mengirim ulang draft jurnal tanpa adanya catatan presensi masuk pada hari kerja di mitra industri.',
            'compressed_photos' => $this->dummyPhotoPayload(),
            'action_type' => 'submit',
        ]);
        $responseStore->assertSessionHasErrors(['attendance']);
        $this->assertSame('draft', $draftJournal->fresh()->status);

        // Submit draft via submitJournal tanpa presensi pada tanggal draft
        $responseSubmit = $this->actingAs($this->studentUser)->post(route('student.journal.submit', $draftJournal));
        $responseSubmit->assertSessionHas('error');
        $this->assertSame('draft', $draftJournal->fresh()->status);
    }

    public function test_student_journal_page_ui_reflects_attendance_lock_and_revision_access(): void
    {
        $yesterday = Carbon::yesterday()->toDateString();

        Journal::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'date' => $yesterday,
            'activity_description' => 'Jurnal kemarin yang diminta revisi oleh pembimbing untuk dilengkapi.',
            'status' => 'revision',
        ]);

        // 1. Belum presensi masuk hari ini
        $resBeforeCheckin = $this->actingAs($this->studentUser)->get(route('student.journals'));
        $resBeforeCheckin->assertOk()
            ->assertSee('Presensi Masuk Diperlukan')
            ->assertSee('Presensi Masuk Terlebih Dahulu')
            ->assertSee('jurnal berstatus Revisi')
            ->assertSee('&quot;date&quot;:&quot;'.$yesterday.'&quot;', false)
            ->assertSee('&quot;is_editable&quot;:true', false);

        // 2. Setelah presensi masuk hari ini
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'date' => Carbon::today()->toDateString(),
            'status' => 'hadir',
            'checkin_time' => '07:30:00',
        ]);

        $resAfterCheckin = $this->actingAs($this->studentUser)->get(route('student.journals'));
        $resAfterCheckin->assertOk()
            ->assertDontSee('Presensi Masuk Diperlukan')
            ->assertSee('Simpan Jurnal');
    }
}
