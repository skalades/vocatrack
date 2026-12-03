<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\StudentPkl;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherDinasLuarOptOutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_dinas_luar_appears_for_teacher_only_when_company_industry_approval_is_off(): void
    {
        $teacherUser = User::where('role', 'guru-pembimbing')->firstOrFail();
        $teacher = $teacherUser->teacher;
        $spkl = StudentPkl::where('teacher_id', $teacher->id)->with('company')->firstOrFail();
        $company = $spkl->company;

        // Clean existing requests for deterministic count
        AttendanceRequest::whereIn('student_pkl_id', $teacher->studentPkls()->pluck('id'))->delete();

        $req = AttendanceRequest::create([
            'school_id' => $spkl->school_id,
            'student_pkl_id' => $spkl->id,
            'type' => 'dinas_luar',
            'start_date' => now()->toDateString(),
            'end_date' => now()->toDateString(),
            'reason' => 'Kunjungan klien lapangan',
            'destination_location' => 'PT Klien Nusantara',
            'status' => 'pending',
        ]);

        // 1. When requires_industry_approval is true, Guru Pembimbing should NOT see dinas_luar
        $company->update(['requires_industry_approval' => true]);

        $resOn = $this->actingAs($teacherUser)->get(route('guru.requests'));
        $resOn->assertStatus(200);
        $resOn->assertDontSee('Kunjungan klien lapangan');
        $resOn->assertDontSee('permohonan izin/sakit menunggu');

        // 2. When requires_industry_approval is false, Guru Pembimbing SHOULD see & approve dinas_luar
        $company->update(['requires_industry_approval' => false]);

        $resOff = $this->actingAs($teacherUser)->get(route('guru.requests'));
        $resOff->assertStatus(200);
        $resOff->assertSee('Kunjungan klien lapangan');
        $resOff->assertSee('PT Klien Nusantara');
        $resOff->assertSee('1 permohonan izin/sakit menunggu');

        $approve = $this->actingAs($teacherUser)->post(route('guru.requests.process', $req->id), [
            'action' => 'approve',
            'reviewer_notes' => 'Disetujui guru karena validasi industri off',
        ]);
        $approve->assertRedirect();

        $this->assertDatabaseHas('attendance_requests', [
            'id' => $req->id,
            'status' => 'approved',
            'reviewer_id' => $teacherUser->id,
            'reviewer_role' => 'guru-pembimbing',
        ]);

        $attendance = Attendance::where('student_pkl_id', $spkl->id)
            ->whereDate('date', now()->toDateString())
            ->first();

        $this->assertNotNull($attendance);
        $this->assertSame('dinas_luar', $attendance->status);
        $this->assertTrue((bool) $attendance->is_within_radius);
    }
}
