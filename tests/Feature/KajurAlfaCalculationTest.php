<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\Company;
use App\Models\Major;
use App\Models\PklPeriod;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentPkl;
use App\Models\Teacher;
use App\Models\User;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KajurAlfaCalculationTest extends TestCase
{
    use RefreshDatabase;

    protected School $school;

    protected User $kajurUser;

    protected Teacher $kajurTeacher;

    protected Major $major;

    protected SchoolClass $schoolClass;

    protected PklPeriod $period;

    protected Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::create([
            'npsn' => '88776655',
            'name' => 'SMK Negeri 2 Uji',
            'address' => 'Jl. Merdeka No. 1',
            'phone' => '021-555555',
            'email' => 'smkn2@uji.sch.id',
            'is_active' => true,
        ]);

        $this->kajurUser = User::create([
            'school_id' => $this->school->id,
            'name' => 'Kajur TEI',
            'email' => 'kajur.tei@uji.sch.id',
            'password' => bcrypt('password123'),
            'role' => 'guru-pembimbing',
            'is_active' => true,
        ]);

        $this->kajurTeacher = Teacher::create([
            'user_id' => $this->kajurUser->id,
            'nip' => '198501012010011001',
        ]);

        $this->major = Major::create([
            'school_id' => $this->school->id,
            'code' => 'TEI',
            'name' => 'Teknik Elektronika Industri',
            'head_teacher_id' => $this->kajurTeacher->id,
        ]);

        $this->schoolClass = SchoolClass::create([
            'school_id' => $this->school->id,
            'major_id' => $this->major->id,
            'name' => 'XII TEI 1',
            'academic_year' => '2026/2027',
        ]);

        $this->period = PklPeriod::create([
            'school_id' => $this->school->id,
            'name' => 'PKL 2026',
            'start_date' => '2026-12-01',
            'end_date' => '2027-03-31',
            'is_active' => true,
        ]);

        $this->company = Company::create([
            'school_id' => $this->school->id,
            'name' => 'PT Elektronika Nusantara',
            'address' => 'Jl. Industri No. 1',
            'contact_person' => 'Budi',
            'phone' => '081234567890',
            'is_pkl_started' => true,
            'gps_enabled' => false,
            'override_hours' => true,
            'custom_work_hours' => [
                'checkin_start' => '06:00:00',
                'checkin_late' => '08:00:00',
                'checkin_alfa' => '11:00:00',
                'checkout_start' => '16:00:00',
            ],
            'work_days' => '1,2,3,4,5',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function createPlacement(string $name, string $nisn, string $status = 'active'): StudentPkl
    {
        $user = User::create([
            'school_id' => $this->school->id,
            'name' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)).'@uji.sch.id',
            'password' => bcrypt('password123'),
            'role' => 'siswa',
            'is_active' => true,
        ]);

        $student = Student::create([
            'user_id' => $user->id,
            'class_id' => $this->schoolClass->id,
            'nis' => $nisn,
            'nisn' => $nisn,
        ]);

        return StudentPkl::create([
            'school_id' => $this->school->id,
            'student_id' => $student->id,
            'company_id' => $this->company->id,
            'teacher_id' => $this->kajurTeacher->id,
            'pkl_period_id' => $this->period->id,
            'start_date' => '2026-12-01',
            'end_date' => '2027-03-31',
            'status' => $status,
        ]);
    }

    public function test_kajur_counts_virtual_alfa_and_preserves_stats_when_filtering_alfa(): void
    {
        // Selasa, 15 Des 2026 pukul 18:50 WIB (melewati checkin_alfa 11:00, sebelum cron 23:55)
        Carbon::setTestNow(Carbon::parse('2026-12-15 18:50:00'));

        $spklHadir = $this->createPlacement('Siswa Hadir', '10001');
        $spklBelumAbsen = $this->createPlacement('Siswa Bolos Hari Pertama', '10002', 'assigned');
        $spklIzin = $this->createPlacement('Siswa Izin', '10003');

        Attendance::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklHadir->id,
            'date' => '2026-12-15',
            'checkin_time' => '07:30:00',
            'status' => 'hadir',
        ]);

        AttendanceRequest::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklIzin->id,
            'type' => 'izin',
            'start_date' => '2026-12-15',
            'end_date' => '2026-12-15',
            'reason' => 'Keperluan keluarga',
            'status' => 'approved',
        ]);

        // Filter status=alfa tetap harus menampilkan stats Total=2, Hadir=1, Alfa=1 (tidak ikut ter-nol-kan)
        $res = $this->actingAs($this->kajurUser)->get(route('kajur.attendance', [
            'date' => '2026-12-15',
            'status' => 'alfa',
        ]));

        $res->assertOk();
        $res->assertViewHas('stats', function (array $stats) {
            return $stats['total'] === 2
                && $stats['hadir'] === 1
                && $stats['terlambat'] === 0
                && $stats['alfa'] === 1;
        });
        $res->assertSee('Siswa Bolos Hari Pertama');
        $res->assertViewHas('attendances', function ($attendances) use ($spklBelumAbsen) {
            return $attendances->total() === 1
                && $attendances->first()->student_pkl_id === $spklBelumAbsen->id
                && $attendances->first()->status === 'alfa';
        });

        // Dashboard Kajur juga menghitung alfa virtual hari ini
        $dash = $this->actingAs($this->kajurUser)->get(route('kajur.dashboard'));
        $dash->assertOk();
        $dash->assertViewHas('alfaToday', 1);

        // Siswa yang belum presensi sejak hari pertama (2026-12-01) juga terhitung alfa pada tanggal lampau meski cron sempat terlewat
        $pastRes = $this->actingAs($this->kajurUser)->get(route('kajur.attendance', [
            'date' => '2026-12-01',
            'status' => 'alfa',
        ]));
        $pastRes->assertOk();
        $pastRes->assertViewHas('stats', fn (array $stats) => $stats['alfa'] === 3);
    }

    public function test_late_student_can_still_checkin_after_alfa_cutoff_and_clears_virtual_alfa(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15 13:30:00'));

        $spklLate = $this->createPlacement('Siswa Terlambat Siang', '10004');

        // Sebelum check-in: Kajur melihat 1 virtual alfa
        $before = $this->actingAs($this->kajurUser)->get(route('kajur.attendance', ['date' => '2026-12-15']));
        $before->assertViewHas('stats', fn (array $stats) => $stats['alfa'] === 1 && $stats['terlambat'] === 0);

        // Siswa masih bisa presensi masuk meski lewat checkin_alfa (11:00) -> tercatat terlambat
        $attendance = app(AttendanceService::class)->recordCheckIn($spklLate, []);
        $this->assertSame('terlambat', $attendance->status);

        // Setelah check-in: virtual alfa hilang, berganti menjadi terlambat=1, alfa=0
        $after = $this->actingAs($this->kajurUser)->get(route('kajur.attendance', ['date' => '2026-12-15']));
        $after->assertViewHas('stats', fn (array $stats) => $stats['alfa'] === 0 && $stats['terlambat'] === 1);
    }

    public function test_evaluate_daily_absence_handles_assigned_and_prioritizes_leave_over_field_duty(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15 23:55:00'));

        $spklAssigned = $this->createPlacement('Siswa Assigned Alfa', '10005', 'assigned');
        $spklBothReq = $this->createPlacement('Siswa Izin Dan Dinas', '10006', 'active');

        AttendanceRequest::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklBothReq->id,
            'type' => 'izin',
            'start_date' => '2026-12-15',
            'end_date' => '2026-12-15',
            'reason' => 'Sakit mendadak',
            'status' => 'approved',
        ]);

        AttendanceRequest::create([
            'school_id' => $this->school->id,
            'student_pkl_id' => $spklBothReq->id,
            'type' => 'dinas_luar',
            'start_date' => '2026-12-15',
            'end_date' => '2026-12-15',
            'reason' => 'Kunjungan',
            'status' => 'approved',
        ]);

        $this->artisan('vokatrack:evaluate-absence')->assertSuccessful();

        $this->assertTrue(
            Attendance::where('student_pkl_id', $spklAssigned->id)
                ->whereDate('date', '2026-12-15')
                ->where('status', 'alfa')
                ->exists()
        );

        $this->assertTrue(
            Attendance::where('student_pkl_id', $spklBothReq->id)
                ->whereDate('date', '2026-12-15')
                ->where('status', 'izin')
                ->exists()
        );
    }
}
