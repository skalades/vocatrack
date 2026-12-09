<?php

namespace App\Http\Controllers\AdminSekolah;

use App\Models\Attendance;
use App\Models\Journal;
use App\Models\Major;
use App\Models\School;
use App\Services\StudentSimulatorService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class StudentSimulatorController extends BaseAdminSekolahController
{
    public function index(Request $request, StudentSimulatorService $simulatorService)
    {
        $school = School::findOrFail($this->getSchoolId());
        $requestedMajorId = $request->filled('major_id') ? (int) $request->query('major_id') : null;

        $env = $simulatorService->ensureSandboxEnvironment($school, $requestedMajorId);
        $simulatorService->activateSimulatorSession(Auth::user(), $env['user'], $env['time_preset']);

        $majors = Major::where('school_id', $school->id)
            ->orderBy('code')
            ->get();

        $todayStr = Carbon::today()->toDateString();
        $todayAttendance = Attendance::where('student_pkl_id', $env['spkl']->id)
            ->forDate($todayStr)
            ->first();
        $todayJournal = Journal::where('student_pkl_id', $env['spkl']->id)
            ->forDate($todayStr)
            ->first();

        $previewQuotes = $simulatorService->buildPreviewQuotePayloads($env['spkl'], $env['user']->name);

        return view('adminsekolah.student-simulator', [
            'school' => $school,
            'sandboxUser' => $env['user'],
            'sandboxStudent' => $env['student'],
            'sandboxSpkl' => $env['spkl'],
            'sandboxCompany' => $env['company'],
            'activeMajor' => $env['major'],
            'timePreset' => $env['time_preset'],
            'majors' => $majors,
            'todayAttendance' => $todayAttendance,
            'todayJournal' => $todayJournal,
            'previewQuotes' => $previewQuotes,
            'initialFrameUrl' => $this->resolveInitialFrameUrl($request->query('screen')),
        ]);
    }

    public function configure(Request $request, StudentSimulatorService $simulatorService)
    {
        $school = School::findOrFail($this->getSchoolId());

        $validated = $request->validate([
            'action' => ['required', 'string', 'in:switch_major,time_preset,geofence,quick_state'],
            'major_id' => ['nullable', 'integer'],
            'time_preset' => ['nullable', 'string', 'in:ontime,late,checkout_closed,school_hours'],
            'gps_enabled' => ['nullable', 'boolean'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'radius_meters' => ['nullable', 'integer', 'min:20', 'max:5000'],
            'quick_state' => ['nullable', 'string', 'in:reset_today,checked_in_no_journal,checked_in_late_no_journal,checked_in_with_journal,completed_all'],
        ]);

        $env = $simulatorService->ensureSandboxEnvironment($school);
        $message = 'Konfigurasi simulator siswa diperbarui.';

        if ($validated['action'] === 'switch_major' && ! empty($validated['major_id'])) {
            $major = $simulatorService->switchMajor($school, (int) $validated['major_id']);
            $env = $simulatorService->ensureSandboxEnvironment($school, $major->id);
            $message = "Jurusan siswa simulator diubah ke {$major->code} — {$major->name}.";
        } elseif ($validated['action'] === 'time_preset' && ! empty($validated['time_preset'])) {
            $preset = $simulatorService->applyTimePreset($env['company'], $validated['time_preset']);
            $env = $simulatorService->ensureSandboxEnvironment($school);
            $message = match ($preset) {
                StudentSimulatorService::PRESET_LATE => 'Mode jam diubah ke Simulasi Masuk Terlambat (siap menguji quotes sarkas sopan).',
                StudentSimulatorService::PRESET_CHECKOUT_CLOSED => 'Mode jam diubah ke Jam Kerja Berlangsung (tombol presensi pulang terkunci).',
                StudentSimulatorService::PRESET_SCHOOL_HOURS => 'Mode jam diubah mengikuti Jam Kerja Resmi Sekolah.',
                default => 'Mode jam diubah ke Bebas Uji 24 Jam (Masuk Tepat Waktu & Pulang Terbuka).',
            };
        } elseif ($validated['action'] === 'geofence') {
            $company = $simulatorService->updateGeofenceConfig(
                $env['company'],
                $request->boolean('gps_enabled'),
                isset($validated['latitude']) ? (float) $validated['latitude'] : null,
                isset($validated['longitude']) ? (float) $validated['longitude'] : null,
                isset($validated['radius_meters']) ? (int) $validated['radius_meters'] : null
            );
            $env = $simulatorService->ensureSandboxEnvironment($school);
            $message = $company->gps_enabled
                ? "Geofencing GPS Sandbox DIAKTIFKAN (Radius {$company->radius_meters} m)."
                : 'Geofencing GPS Sandbox DINONAKTIFKAN (Bebas Radius dari mana saja).';
        } elseif ($validated['action'] === 'quick_state' && ! empty($validated['quick_state'])) {
            $message = $simulatorService->applyQuickState($env['spkl'], $env['company'], $validated['quick_state']);
            $env = $simulatorService->ensureSandboxEnvironment($school);
        }

        $simulatorService->activateSimulatorSession(Auth::user(), $env['user'], $env['time_preset']);

        $todayStr = Carbon::today()->toDateString();
        $todayAtt = Attendance::where('student_pkl_id', $env['spkl']->id)->forDate($todayStr)->first();
        $todayJour = Journal::where('student_pkl_id', $env['spkl']->id)->forDate($todayStr)->first();

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'major' => [
                    'id' => $env['major']->id,
                    'code' => $env['major']->code,
                    'name' => $env['major']->name,
                ],
                'time_preset' => $env['time_preset'],
                'gps_enabled' => (bool) $env['company']->gps_enabled,
                'company_coords' => [
                    'latitude' => $env['company']->latitude,
                    'longitude' => $env['company']->longitude,
                    'radius_meters' => $env['company']->radius_meters,
                ],
                'today_state' => [
                    'has_checkin' => (bool) ($todayAtt && $todayAtt->checkin_time),
                    'checkin_status' => $todayAtt?->status,
                    'has_checkout' => (bool) ($todayAtt && $todayAtt->checkout_time),
                    'has_journal' => (bool) $todayJour,
                ],
                'preview_quotes' => $simulatorService->buildPreviewQuotePayloads($env['spkl'], $env['user']->name),
            ]);
        }

        return redirect()->route('adminsekolah.student-simulator')->with('success', $message);
    }

    public function destroy(StudentSimulatorService $simulatorService)
    {
        $school = School::findOrFail($this->getSchoolId());
        $simulatorService->destroySandboxEnvironment($school);

        return redirect()->route('adminsekolah.settings')
            ->with('success', 'Akun Siswa Simulator beserta seluruh data uji cobanya telah dihapus bersih.');
    }

    private function resolveInitialFrameUrl(?string $screen): string
    {
        return match ($screen) {
            'attendance' => route('student.attendance'),
            'checkout' => route('student.attendance', ['mode' => 'checkout']),
            'journals' => route('student.journals'),
            'messages' => route('student.messages'),
            'leaderboard' => route('student.leaderboard'),
            'announcements' => route('student.announcements'),
            'incidents' => route('student.incidents'),
            'profile' => route('student.profile'),
            default => route('student.home'),
        };
    }
}
