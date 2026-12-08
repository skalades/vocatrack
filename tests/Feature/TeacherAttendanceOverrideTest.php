<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\Company;
use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentPkl;
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherAttendanceOverrideTest extends TestCase
{
    use RefreshDatabase;

    protected School $school;

    protected User $teacherUser;

    protected Teacher $teacher;

    protected User $otherTeacherUser;

    protected Teacher $otherTeacher;

    protected Company $company;

    protected PklPeriod $period;

    protected StudentPkl $spkl;

    protected StudentPkl $otherSpkl;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::create([
            'npsn' => '77889900',
            'name' => 'SMKN 1 Garut',
            'address' => 'Jl. Cimanuk',
            'phone' => '0262-111222',
            'email' => 'info@smkn1garut.sch.id',
            'is_active' => true,
        ]);

        // Teacher 1
        $this->teacherUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Dra. Siti Aminah',
            'email' => 'siti@smkn1garut.sch.id',
            'password' => 'password123',
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        $this->teacher = Teacher::create([
            'user_id' => $this->teacherUser->id,
            'nip' => '198501012010012001',
        ]);

        // Teacher 2 (Other teacher)
        $this->otherTeacherUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Drs. Hendra',
            'email' => 'hendra@smkn1garut.sch.id',
            'password' => 'password123',
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);
        $this->otherTeacher = Teacher::create([
            'user_id' => $this->otherTeacherUser->id,
            'nip' => '198501012010011002',
        ]);

        $major = Major::create([
            'school_id' => $this->school->id,
            'name' => 'Teknik Komputer dan Jaringan',
            'code' => 'TKJ',
        ]);

        $class = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $major->id,
            'name' => 'XII TKJ 1',
            'academic_year' => '2026/2027',
        ]);

        $this->company = Company::create([
            'school_id' => $this->school->id,
            'name' => 'PT Telekomunikasi Indonesia',
            'address' => 'Jl. Pahlawan No. 10',
            'contact_person' => 'Budi Santoso',
            'phone' => '081234567890',
            'work_days' => '5_days',
            'is_pkl_started' => true,
        ]);

        $this->period = PklPeriod::create([
            'school_id' => $this->school->id,
            'name' => 'Tahun Ajaran 2026/2027',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
            'is_active' => true,
        ]);

        // Student 1 (assigned to Teacher 1)
        $userS1 = User::create([
            'school_id' => $this->school->id,
            'name' => 'Ahmad Fauzi',
            'email' => 'ahmad@siswa.smkn1garut.sch.id',
            'password' => 'password123',
            'role' => 'siswa',
            'is_active' => true,
        ]);
        $student1 = Student::create([
            'user_id' => $userS1->id,
            'class_id' => $class->id,
            'nis' => '12345',
            'nisn' => '0055112233',
        ]);
        $this->spkl = StudentPkl::create([
            'school_id' => $this->school->id,
            'student_id' => $student1->id,
            'company_id' => $this->company->id,
            'teacher_id' => $this->teacher->id,
            'pkl_period_id' => $this->period->id,
            'status' => 'active',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
        ]);

        // Student 2 (assigned to Teacher 2)
        $userS2 = User::create([
            'school_id' => $this->school->id,
            'name' => 'Bunga Citra',
            'email' => 'bunga@siswa.smkn1garut.sch.id',
            'password' => 'password123',
            'role' => 'siswa',
            'is_active' => true,
        ]);
        $student2 = Student::create([
            'user_id' => $userS2->id,
            'class_id' => $class->id,
            'nis' => '12346',
            'nisn' => '0055112244',
        ]);
        $this->otherSpkl = StudentPkl::create([
            'school_id' => $this->school->id,
            'student_id' => $student2->id,
            'company_id' => $this->company->id,
            'teacher_id' => $this->otherTeacher->id,
            'pkl_period_id' => $this->period->id,
            'status' => 'active',
            'start_date' => '2026-07-01',
            'end_date' => '2026-12-31',
        ]);
    }

    public function test_teacher_can_override_attendance_when_student_phone_is_broken(): void
    {
        $today = Carbon::today()->toDateString();

        $response = $this->actingAs($this->teacherUser)
            ->post(route('guru.attendance.override'), [
                'student_pkl_id' => $this->spkl->id,
                'date' => $today,
                'status' => 'hadir',
                'checkin_time' => '07:35',
                'checkout_time' => '16:05',
                'reason' => 'HP siswa rusak / mati total. Konfirmasi fisik hadir di industri dari mentor lapangan.',
            ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect();
        $response->assertSessionHas('success');

        $attendance = Attendance::where('student_pkl_id', $this->spkl->id)->first();
        $this->assertNotNull($attendance);
        $this->assertEquals($today, $attendance->date->toDateString());
        $this->assertEquals('hadir', $attendance->status);
        $this->assertEquals('07:35:00', $attendance->checkin_time);
        $this->assertEquals('16:05:00', $attendance->checkout_time);
        $this->assertTrue((bool) $attendance->is_within_radius);
        $this->assertStringContainsString('[OVERRIDE GURU: Dra. Siti Aminah]', $attendance->checkout_notes);
        $this->assertStringContainsString('HP siswa rusak', $attendance->checkout_notes);

        // Verify Audit Log
        $this->assertDatabaseHas('activity_logs', [
            'school_id' => $this->school->id,
            'user_id' => $this->teacherUser->id,
            'action' => 'attendance_override',
            'module' => 'attendance',
        ]);
    }

    public function test_teacher_can_override_and_correct_existing_alfa_attendance(): void
    {
        $today = Carbon::today()->toDateString();

        // Previously recorded as 'alfa'
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'date' => $today,
            'status' => 'alfa',
            'checkout_notes' => 'Tidak hadir tanpa keterangan',
        ]);

        $response = $this->actingAs($this->teacherUser)
            ->post(route('guru.attendance.override'), [
                'student_pkl_id' => $this->spkl->id,
                'date' => $today,
                'status' => 'hadir',
                'checkin_time' => '07:30',
                'reason' => 'Siswa hadir di kantor, HP layar pecah tidak dapat selfie.',
            ]);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect();

        $attendance = Attendance::where('student_pkl_id', $this->spkl->id)->first();
        $this->assertNotNull($attendance);
        $this->assertEquals('hadir', $attendance->status);
        $this->assertStringContainsString('HP layar pecah', $attendance->checkout_notes);
    }

    public function test_teacher_cannot_override_student_assigned_to_another_teacher(): void
    {
        $today = Carbon::today()->toDateString();

        $response = $this->actingAs($this->teacherUser)
            ->post(route('guru.attendance.override'), [
                'student_pkl_id' => $this->otherSpkl->id, // Belongs to other teacher
                'date' => $today,
                'status' => 'hadir',
                'reason' => 'Mencoba override siswa guru lain.',
            ]);

        $response->assertStatus(404);
    }

    public function test_teacher_cannot_override_attendance_with_future_date(): void
    {
        $tomorrow = Carbon::tomorrow()->toDateString();

        $response = $this->actingAs($this->teacherUser)
            ->post(route('guru.attendance.override'), [
                'student_pkl_id' => $this->spkl->id,
                'date' => $tomorrow,
                'status' => 'hadir',
                'reason' => 'Presensi besok.',
            ]);

        $response->assertSessionHasErrors(['date']);
    }

    public function test_teacher_cannot_override_attendance_with_insufficient_reason(): void
    {
        $today = Carbon::today()->toDateString();

        $response = $this->actingAs($this->teacherUser)
            ->post(route('guru.attendance.override'), [
                'student_pkl_id' => $this->spkl->id,
                'date' => $today,
                'status' => 'hadir',
                'reason' => 'hp', // Too short (< 5 chars)
            ]);

        $response->assertSessionHasErrors(['reason']);
    }

    public function test_teacher_override_checkout_sets_valid_checkout_radius_on_student_ticket(): void
    {
        $today = Carbon::today()->toDateString();
        $studentUser = $this->spkl->student->user;

        $response = $this->actingAs($this->teacherUser)
            ->post(route('guru.attendance.override'), [
                'student_pkl_id' => $this->spkl->id,
                'date' => $today,
                'status' => 'hadir',
                'checkin_time' => '07:30',
                'checkout_time' => '16:15',
                'reason' => 'HP siswa mati total saat jam pulang DU/DI.',
            ]);

        $response->assertSessionHasNoErrors();

        $attendance = Attendance::where('student_pkl_id', $this->spkl->id)->firstOrFail();
        $this->assertEquals('16:15:00', $attendance->checkout_time);
        $this->assertTrue((bool) $attendance->is_checkout_within_radius);
        $this->assertFalse((bool) $attendance->is_checkout_mock_detected);

        $ticket = $this->actingAs($studentUser)->get(route('student.attendance'));
        $ticket->assertOk();
        $ticket->assertSee('Valid di Kantor');
        $ticket->assertDontSee('Luar Radius Pulang');

        $log = ActivityLog::where('action', 'attendance_override')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertTrue($log->payload_after['is_checkout_within_radius']);
    }

    public function test_teacher_override_checkout_preserves_audit_notes_and_accepts_long_reason(): void
    {
        $today = Carbon::today()->toDateString();
        $yesterday = Carbon::yesterday()->toDateString();

        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'date' => $today,
            'status' => 'terlambat',
            'checkin_time' => '08:15:00',
            'is_within_radius' => false,
            'is_mock_detected' => true,
            'checkout_notes' => 'Alasan Luar Radius: Antar dokumen | [FLAG] Indikasi Fake GPS / Mock Location Terdeteksi',
        ]);

        // 1. Checkout override preserves check-in status, time, and audit markers
        $this->actingAs($this->teacherUser)
            ->post(route('guru.attendance.override'), [
                'student_pkl_id' => $this->spkl->id,
                'date' => $today,
                'override_scope' => 'checkout',
                'checkout_time' => '16:20',
                'reason' => 'Konfirmasi pulang via mentor lapangan.',
            ])
            ->assertSessionHasNoErrors();

        $attendance = Attendance::where('student_pkl_id', $this->spkl->id)->whereDate('date', $today)->firstOrFail();
        $this->assertEquals('terlambat', $attendance->status);
        $this->assertEquals('08:15:00', $attendance->checkin_time);
        $this->assertEquals('16:20:00', $attendance->checkout_time);
        $this->assertTrue((bool) $attendance->is_checkout_within_radius);
        $this->assertNotNull($attendance->checkout_overridden_at);
        $this->assertNull($attendance->checkin_overridden_at);
        $this->assertStringContainsString('[OVERRIDE GURU - PULANG: Dra. Siti Aminah]', $attendance->checkout_notes);
        $this->assertStringContainsString('Alasan Luar Radius: Antar dokumen', $attendance->checkout_notes);
        $this->assertStringContainsString('[FLAG]', $attendance->checkout_notes);

        // 2. Max-length 255 char reason succeeds alongside existing notes (TEXT column)
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'date' => $yesterday,
            'status' => 'hadir',
            'checkin_time' => '07:30:00',
            'checkout_notes' => 'Alasan Luar Radius: Tugas di cabang lain',
        ]);

        $longReason = str_repeat('a', 255);
        $this->actingAs($this->teacherUser)
            ->post(route('guru.attendance.override'), [
                'student_pkl_id' => $this->spkl->id,
                'date' => $yesterday,
                'override_scope' => 'checkout',
                'checkout_time' => '16:25',
                'reason' => $longReason,
            ])
            ->assertSessionHasNoErrors();

        $yesterdayAtt = Attendance::where('student_pkl_id', $this->spkl->id)->whereDate('date', $yesterday)->firstOrFail();
        $this->assertStringContainsString($longReason, $yesterdayAtt->checkout_notes);
        $this->assertStringContainsString('Alasan Luar Radius: Tugas di cabang lain', $yesterdayAtt->checkout_notes);
    }

    public function test_split_checkin_and_checkout_override_hides_respective_buttons_and_blocks_duplicates(): void
    {
        $today = Carbon::today()->toDateString();

        // 1. Teacher overrides check-in only (student's phone died in the morning)
        $this->actingAs($this->teacherUser)
            ->post(route('guru.attendance.override'), [
                'student_pkl_id' => $this->spkl->id,
                'date' => $today,
                'override_scope' => 'checkin',
                'status' => 'hadir',
                'checkin_time' => '07:35',
                'reason' => 'HP siswa mati total saat pagi hari.',
            ])
            ->assertSessionHasNoErrors();

        $attendance = Attendance::where('student_pkl_id', $this->spkl->id)->whereDate('date', $today)->firstOrFail();
        $this->assertTrue($attendance->isCheckinOverridden());
        $this->assertFalse($attendance->isCheckoutOverridden());
        $this->assertNull($attendance->checkout_time);

        // On monitoring page: Override Masuk button is GONE for this row, Override Pulang button IS visible
        $monitoringAfterCheckin = $this->actingAs($this->teacherUser)->get(route('guru.monitoring'));
        $monitoringAfterCheckin->assertOk();
        $monitoringAfterCheckin->assertDontSee("openOverrideAttendanceModal({$this->spkl->id}, \"{$today}\", \"hadir\", \"07:35\", \"\", \"checkin\")", false);
        $monitoringAfterCheckin->assertSee("openOverrideAttendanceModal({$this->spkl->id}, \"{$today}\", \"hadir\", \"07:35\", \"\", \"checkout\")", false);
        $monitoringAfterCheckin->assertSee('Masuk Di-override');

        // Duplicate check-in override is blocked
        $this->actingAs($this->teacherUser)
            ->post(route('guru.attendance.override'), [
                'student_pkl_id' => $this->spkl->id,
                'date' => $today,
                'override_scope' => 'checkin',
                'status' => 'terlambat',
                'checkin_time' => '08:10',
                'reason' => 'Mencoba override masuk kedua kalinya.',
            ])
            ->assertSessionHasErrors(['student_pkl_id']);

        // 2. Teacher overrides check-out later in the day
        $this->actingAs($this->teacherUser)
            ->post(route('guru.attendance.override'), [
                'student_pkl_id' => $this->spkl->id,
                'date' => $today,
                'override_scope' => 'checkout',
                'checkout_time' => '16:10',
                'reason' => 'HP siswa masih diperbaiki hingga jam pulang.',
            ])
            ->assertSessionHasNoErrors();

        $attendance->refresh();
        $this->assertTrue($attendance->isCheckinOverridden());
        $this->assertTrue($attendance->isCheckoutOverridden());
        $this->assertEquals('16:10:00', $attendance->checkout_time);
        $this->assertStringContainsString('[OVERRIDE GURU - MASUK: Dra. Siti Aminah]', $attendance->checkout_notes);
        $this->assertStringContainsString('[OVERRIDE GURU - PULANG: Dra. Siti Aminah]', $attendance->checkout_notes);

        // On monitoring page: BOTH Override Masuk and Override Pulang buttons are GONE for this row
        $monitoringAfterBoth = $this->actingAs($this->teacherUser)->get(route('guru.monitoring'));
        $monitoringAfterBoth->assertOk();
        $monitoringAfterBoth->assertDontSee("openOverrideAttendanceModal({$this->spkl->id}, \"{$today}\", \"hadir\", \"07:35\", \"\", \"checkin\")", false);
        $monitoringAfterBoth->assertDontSee("openOverrideAttendanceModal({$this->spkl->id}, \"{$today}\", \"hadir\", \"07:35\", \"\", \"checkout\")", false);
        $monitoringAfterBoth->assertSee('Masuk &amp; Pulang Di-override', false);

        // Duplicate check-out override is blocked
        $this->actingAs($this->teacherUser)
            ->post(route('guru.attendance.override'), [
                'student_pkl_id' => $this->spkl->id,
                'date' => $today,
                'override_scope' => 'checkout',
                'checkout_time' => '16:30',
                'reason' => 'Mencoba override pulang kedua kalinya.',
            ])
            ->assertSessionHasErrors(['checkout_time']);
    }

    public function test_checkout_override_requires_existing_present_attendance(): void
    {
        $today = Carbon::today()->toDateString();

        // No check-in yet
        $this->actingAs($this->teacherUser)
            ->post(route('guru.attendance.override'), [
                'student_pkl_id' => $this->spkl->id,
                'date' => $today,
                'override_scope' => 'checkout',
                'checkout_time' => '16:00',
                'reason' => 'Siswa belum ada data masuk.',
            ])
            ->assertSessionHasErrors(['student_pkl_id']);

        // Non-working status (sakit) cannot be checkout-overridden
        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'date' => $today,
            'status' => 'sakit',
        ]);

        $this->actingAs($this->teacherUser)
            ->post(route('guru.attendance.override'), [
                'student_pkl_id' => $this->spkl->id,
                'date' => $today,
                'override_scope' => 'checkout',
                'checkout_time' => '16:00',
                'reason' => 'Mencoba override pulang saat status sakit.',
            ])
            ->assertSessionHasErrors(['student_pkl_id']);
    }

    public function test_teacher_can_clear_existing_checkout_time_with_clear_checkout_flag(): void
    {
        $today = Carbon::today()->toDateString();

        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'date' => $today,
            'status' => 'hadir',
            'checkin_time' => '07:30:00',
            'checkout_time' => '16:00:00',
            'is_within_radius' => true,
            'is_checkout_within_radius' => true,
        ]);

        $this->actingAs($this->teacherUser)
            ->post(route('guru.attendance.override'), [
                'student_pkl_id' => $this->spkl->id,
                'date' => $today,
                'status' => 'hadir',
                'checkin_time' => '07:30',
                'clear_checkout' => '1',
                'reason' => 'Koreksi salah input jam pulang siswa.',
            ])
            ->assertSessionHasNoErrors();

        $attendance = Attendance::where('student_pkl_id', $this->spkl->id)->firstOrFail();
        $this->assertEquals('07:30:00', $attendance->checkin_time);
        $this->assertNull($attendance->checkout_time);
        $this->assertNull($attendance->is_checkout_within_radius);
    }

    public function test_teacher_override_rejects_invalid_time_format_and_checkout_before_checkin(): void
    {
        $today = Carbon::today()->toDateString();

        $invalidFormat = $this->actingAs($this->teacherUser)
            ->post(route('guru.attendance.override'), [
                'student_pkl_id' => $this->spkl->id,
                'date' => $today,
                'status' => 'hadir',
                'checkin_time' => '07:30',
                'checkout_time' => '25:99',
                'reason' => 'Format jam salah.',
            ]);
        $invalidFormat->assertSessionHasErrors(['checkout_time']);

        $earlierCheckout = $this->actingAs($this->teacherUser)
            ->post(route('guru.attendance.override'), [
                'student_pkl_id' => $this->spkl->id,
                'date' => $today,
                'status' => 'hadir',
                'checkin_time' => '08:00',
                'checkout_time' => '07:00',
                'reason' => 'Jam pulang lebih awal dari masuk.',
            ]);
        $earlierCheckout->assertSessionHasErrors(['checkout_time']);
    }

    public function test_teacher_monitoring_renders_iso_date_in_override_modal_trigger(): void
    {
        $yesterday = Carbon::yesterday()->toDateString();

        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $this->spkl->id,
            'date' => $yesterday,
            'status' => 'hadir',
            'checkin_time' => '07:30:00',
        ]);

        $res = $this->actingAs($this->teacherUser)->get(route('guru.monitoring'));
        $res->assertOk();
        $res->assertSee("openOverrideAttendanceModal({$this->spkl->id}, \"{$yesterday}\"", false);
        $res->assertDontSee("{$yesterday} 00:00:00", false);
    }
}
