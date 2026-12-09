<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRequest;
use App\Models\Student;
use App\Services\AttendanceService;
use App\Services\DeviceService;
use App\Services\StudentDetailService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class StudentDetailController extends Controller
{
    public function __construct(
        protected StudentDetailService $detailService
    ) {}

    public function adminShow(Request $request, Student $student)
    {
        return $this->renderForContext($request, $student, 'admin-sekolah', [
            'layout' => 'layouts.app',
            'badge' => 'ADMIN SEKOLAH',
            'backUrl' => route('adminsekolah.students'),
            'backLabel' => 'Daftar Siswa',
            'showRouteName' => 'adminsekolah.students.show',
            'canImpersonate' => true,
            'canDownloadPdf' => false,
            'canDeleteAttendance' => true,
            'resetRequestRouteName' => 'adminsekolah.requests.reset-single-day',
        ]);
    }

    public function guruShow(Request $request, Student $student)
    {
        return $this->renderForContext($request, $student, 'guru-pembimbing', [
            'layout' => DeviceService::teacherLayout(),
            'badge' => 'GURU PEMBIMBING',
            'backUrl' => route('guru.students'),
            'backLabel' => 'Siswa Binaan',
            'showRouteName' => 'guru.students.show',
            'canImpersonate' => false,
            'canDownloadPdf' => true,
            'canDeleteAttendance' => false,
            'resetRequestRouteName' => 'guru.requests.reset-single-day',
        ]);
    }

    public function kajurShow(Request $request, Student $student)
    {
        return $this->renderForContext($request, $student, 'kajur', [
            'layout' => DeviceService::teacherLayout(),
            'badge' => 'KEPALA JURUSAN',
            'backUrl' => route('kajur.students'),
            'backLabel' => 'Siswa Jurusan',
            'showRouteName' => 'kajur.students.show',
            'canImpersonate' => false,
            'canDownloadPdf' => false,
            'canDeleteAttendance' => false,
        ]);
    }

    public function walikelasShow(Request $request, Student $student)
    {
        return $this->renderForContext($request, $student, 'wali-kelas', [
            'layout' => DeviceService::teacherLayout(),
            'badge' => 'WALI KELAS',
            'backUrl' => route('walikelas.students'),
            'backLabel' => 'Siswa Rombel',
            'showRouteName' => 'walikelas.students.show',
            'canImpersonate' => false,
            'canDownloadPdf' => false,
            'canDeleteAttendance' => false,
        ]);
    }

    public function kepsekShow(Request $request, Student $student)
    {
        return $this->renderForContext($request, $student, 'kepala-sekolah', [
            'layout' => 'layouts.app',
            'badge' => 'KEPALA SEKOLAH',
            'backUrl' => route('kepsek.students'),
            'backLabel' => 'Direktori Siswa',
            'showRouteName' => 'kepsek.students.show',
            'canImpersonate' => false,
            'canDownloadPdf' => false,
            'canDeleteAttendance' => false,
        ]);
    }

    /**
     * @param  array<string, mixed>  $portalMeta
     */
    protected function renderForContext(Request $request, Student $student, string $context, array $portalMeta)
    {
        $user = Auth::user();
        $student->loadMissing(['user', 'class']);

        abort_unless(
            $this->detailService->canViewStudent($user, $student, $context),
            403,
            'Anda tidak memiliki hak akses untuk melihat profil lengkap siswa ini.'
        );

        $data = $this->detailService->buildDetailData($student, $request->only([
            'placement_id',
            'month',
            'status',
            'journal_status',
            'tab',
        ]));

        return view('students.show', array_merge($data, [
            'portalContext' => $context,
            'portalMeta' => $portalMeta,
        ]));
    }

    public function resetRequestToSingleDay(AttendanceRequest $attRequest, AttendanceService $attendanceService)
    {
        $result = $attendanceService->resetRequestToSingleDay($attRequest, Auth::user());
        $formattedEnd = Carbon::parse($result['new_end_date'])->format('d/m/Y');
        $extraMsg = $result['deleted_attendances'] > 0
            ? " ({$result['deleted_attendances']} baris presensi terjadwal mendatang turut dibersihkan)"
            : '';

        return back()->with('success', "Durasi permohonan berhasil direset menjadi s.d. {$formattedEnd}{$extraMsg}. Siswa dapat mengajukan permohonan ulang pada hari berikutnya.");
    }
}
