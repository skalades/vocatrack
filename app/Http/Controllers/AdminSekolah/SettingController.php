<?php

namespace App\Http\Controllers\AdminSekolah;

use App\Http\Requests\AdminSekolah\UpdateSettingsRequest;
use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\Journal;
use App\Models\JournalPhoto;
use App\Models\PklPeriod;
use App\Models\School;
use App\Models\SchoolSetting;
use App\Models\StudentFaceSample;
use App\Models\StudentPkl;
use App\Services\AuditLogService;
use App\Services\FaceCalibrationService;
use App\Services\SchoolThemeService;
use App\Services\StorageQuotaService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SettingController extends BaseAdminSekolahController
{
    public function settings()
    {
        $schoolId = $this->getSchoolId();
        $school = School::findOrFail($schoolId);
        $settings = SchoolSetting::where('school_id', $schoolId)->pluck('value', 'key');
        $periods = PklPeriod::where('school_id', $schoolId)->withCount('studentPkls')->latest()->get();
        $themeService = app(SchoolThemeService::class);
        $availableThemes = $themeService->all();
        $activeThemeKey = $school->getSystemThemeKey();

        return view('adminsekolah.settings', compact(
            'school',
            'settings',
            'periods',
            'availableThemes',
            'activeThemeKey'
        ));
    }

    public function updateSettings(UpdateSettingsRequest $request)
    {
        $schoolId = $this->getSchoolId();
        $school = School::findOrFail($schoolId);

        if (round((float) $request->weight_dudi + (float) $request->weight_guru, 2) !== 100.0) {
            return back()->withErrors(['weight_dudi' => 'Total persentase bobot penilaian DU/DI dan Guru Pembimbing harus tepat 100% (saat ini: '.((float) $request->weight_dudi + (float) $request->weight_guru).'%).'])->withInput();
        }

        $schoolData = [
            'name' => $request->school_name,
            'phone' => $request->school_phone,
            'address' => $request->school_address,
        ];

        if ($request->boolean('remove_logo')) {
            if ($school->logo_path && Storage::disk('public')->exists($school->logo_path)) {
                Storage::disk('public')->delete($school->logo_path);
            }
            $schoolData['logo_path'] = null;
        } elseif ($request->hasFile('school_logo')) {
            $file = $request->file('school_logo');
            $fileSize = $file->getSize();
            if (! app(StorageQuotaService::class)->canUpload($school, $fileSize)) {
                return back()->with('error', 'Kapasitas penyimpanan sekolah Anda telah penuh. Tidak dapat mengunggah logo baru.')->withInput();
            }

            if ($school->logo_path && Storage::disk('public')->exists($school->logo_path)) {
                $oldSize = Storage::disk('public')->size($school->logo_path);
                Storage::disk('public')->delete($school->logo_path);
                app(StorageQuotaService::class)->recordDeletion($school, $oldSize);
            }
            $filename = 'logo_'.time().'_'.Str::random(8).'.'.$file->getClientOriginalExtension();
            $path = $file->storeAs("schools/{$schoolId}/logo", $filename, 'public');
            app(StorageQuotaService::class)->recordUpload($school, $fileSize);
            $schoolData['logo_path'] = $path;
        }

        $school->update($schoolData);

        $settingsToUpdate = [
            'checkin_start' => $request->checkin_start,
            'checkin_late' => $request->checkin_late,
            'checkin_alfa' => $request->checkin_alfa,
            'checkout_start' => $request->checkout_start,
            'journal_backdate_limit' => $request->journal_backdate_limit,
            'weight_dudi' => $request->weight_dudi,
            'weight_guru' => $request->weight_guru,
            'kop_header_line1' => $request->kop_header_line1,
            'kop_header_line2' => $request->kop_header_line2,
            'kop_header_line3' => $request->kop_header_line3,
            'kepsek_name' => $request->kepsek_name,
            'kepsek_nip' => $request->kepsek_nip,
        ];

        foreach ($settingsToUpdate as $k => $v) {
            SchoolSetting::updateOrCreate(
                ['school_id' => $schoolId, 'key' => $k],
                ['value' => $v ?? '']
            );
        }

        return back()->with('success', 'Konfigurasi identitas sekolah dan jam kerja berhasil disimpan.');
    }

    public function updateFaceRecognitionSettings(Request $request)
    {
        $schoolId = $this->getSchoolId();
        $school = School::findOrFail($schoolId);

        if (! $school->isFaceRecognitionEntitled()) {
            return back()->with('error', 'Fitur AI Face Recognition belum diaktifkan untuk sekolah Anda oleh SuperAdmin.');
        }

        $validated = $request->validate([
            'face_recognition_mode' => ['required', 'string', 'in:off,soft,strict'],
            'face_recognition_scope' => ['required', 'string', 'in:checkin_only,checkin_and_checkout'],
            'face_recognition_threshold' => ['required', 'numeric', 'min:35', 'max:90'],
            'face_recognition_auto_sample' => ['nullable', 'boolean'],
            'face_camera_wiremesh_enabled' => ['nullable', 'boolean'],
        ]);

        $updates = [
            'face_recognition_mode' => $validated['face_recognition_mode'],
            'face_recognition_scope' => $validated['face_recognition_scope'],
            'face_recognition_threshold' => (string) round((float) $validated['face_recognition_threshold']),
            'face_recognition_auto_sample' => $request->boolean('face_recognition_auto_sample') ? '1' : '0',
        ];

        if ($request->has('face_camera_wiremesh_enabled')) {
            $updates['face_camera_wiremesh_enabled'] = $request->boolean('face_camera_wiremesh_enabled') ? '1' : '0';
        }

        foreach ($updates as $key => $val) {
            SchoolSetting::updateOrCreate(
                ['school_id' => $schoolId, 'key' => $key],
                ['value' => $val]
            );
        }

        Cache::forget(SchoolSetting::cacheKey($schoolId));

        AuditLogService::log(
            'face_recognition_settings_updated',
            'settings',
            "Kebijakan AI Face Recognition diperbarui (mode: {$updates['face_recognition_mode']}, threshold: {$updates['face_recognition_threshold']}%).",
            $school
        );

        return back()->with('success', 'Kebijakan AI Face Recognition sekolah berhasil disimpan.');
    }

    /**
     * Aktifkan/nonaktifkan efek visual animasi & wiremesh biometrik pada kamera selfie siswa.
     * Tersedia untuk semua Admin Sekolah (termasuk bila modul AI Face Recognition belum dibuka).
     */
    public function updateCameraEffects(Request $request)
    {
        $schoolId = $this->getSchoolId();
        $school = School::findOrFail($schoolId);

        $request->validate([
            'face_camera_wiremesh_enabled' => ['nullable', 'boolean'],
        ]);

        $enabled = $request->boolean('face_camera_wiremesh_enabled');

        SchoolSetting::updateOrCreate(
            ['school_id' => $schoolId, 'key' => 'face_camera_wiremesh_enabled'],
            ['value' => $enabled ? '1' : '0']
        );

        AuditLogService::log(
            'update',
            'school_settings',
            'Memperbarui efek visual wiremesh & animasi kamera presensi menjadi '.($enabled ? 'Aktif' : 'Nonaktif'),
            $school
        );

        return back()->with('success', 'Efek animasi & wiremesh kamera selfie siswa berhasil '.($enabled ? 'diaktifkan.' : 'dinonaktifkan.'));
    }

    /**
     * Perbarui tema sistem / palet warna sekolah yang dipilih oleh Admin Sekolah.
     */
    public function updateTheme(Request $request)
    {
        $schoolId = $this->getSchoolId();
        $school = School::findOrFail($schoolId);
        $themeService = app(SchoolThemeService::class);

        $validated = $request->validate([
            'system_theme' => ['required', 'string', Rule::in($themeService->allowedKeys())],
        ]);

        $theme = $themeService->updateForSchool($school, $validated['system_theme']);

        AuditLogService::log(
            'system_theme_updated',
            'school_settings',
            "Memperbarui tema sistem sekolah menjadi {$theme['name']} ({$theme['key']}).",
            $school
        );

        return back()->with('success', "Tema sistem sekolah berhasil diubah ke \"{$theme['name']}\".");
    }

    public function toggleTestMode(Request $request)
    {
        $schoolId = $this->getSchoolId();
        $school = School::findOrFail($schoolId);

        $currentState = $school->isTestModeActive();
        $newState = ! $currentState;

        SchoolSetting::updateOrCreate(
            ['school_id' => $schoolId, 'key' => 'stress_test_mode'],
            ['value' => $newState ? '1' : '0']
        );

        if ($newState) {
            SchoolSetting::updateOrCreate(
                ['school_id' => $schoolId, 'key' => 'stress_test_activated_at'],
                ['value' => now()->toIso8601String()]
            );
        }

        Cache::forget(SchoolSetting::cacheKey($schoolId));

        $msg = $newState
            ? 'Mode Simulasi & Uji Coba berhasil DIAKTIFKAN. Siswa di DU/DI belum mulai kini dapat presensi bebas radius.'
            : 'Mode Simulasi & Uji Coba telah DINONAKTIFKAN. Seluruh aturan jam dan geofencing kembali normal.';

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'is_active' => $newState,
                'message' => $msg,
            ]);
        }

        return back()->with('success', $msg);
    }

    public function getTestModeStats(Request $request)
    {
        $schoolId = $this->getSchoolId();
        $school = School::findOrFail($schoolId);
        $date = $request->query('date') ?: Carbon::today()->toDateString();

        $attQuery = Attendance::where('school_id', $schoolId)
            ->forDate($date)
            ->whereHas('studentPkl.company', fn ($cq) => $cq->where('is_pkl_started', false));

        $journalQuery = Journal::where('school_id', $schoolId)
            ->forDate($date)
            ->whereHas('studentPkl.company', fn ($cq) => $cq->where('is_pkl_started', false));

        $journalIds = (clone $journalQuery)->pluck('id');
        $photoCount = JournalPhoto::whereIn('journal_id', $journalIds)->count();

        $reqCount = AttendanceRequest::where('school_id', $schoolId)
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->whereHas('studentPkl.company', fn ($cq) => $cq->where('is_pkl_started', false))
            ->count();

        return response()->json([
            'is_active' => $school->isTestModeActive(),
            'date' => $date,
            'attendances_count' => $attQuery->count(),
            'journals_count' => $journalQuery->count(),
            'photos_count' => $photoCount,
            'requests_count' => $reqCount,
        ]);
    }

    public function cleanTestData(Request $request)
    {
        $schoolId = $this->getSchoolId();
        $school = School::findOrFail($schoolId);
        $date = $request->input('date') ?: Carbon::today()->toDateString();

        $attQuery = Attendance::where('school_id', $schoolId)
            ->forDate($date)
            ->whereHas('studentPkl.company', fn ($cq) => $cq->where('is_pkl_started', false));

        $journalQuery = Journal::where('school_id', $schoolId)
            ->forDate($date)
            ->whereHas('studentPkl.company', fn ($cq) => $cq->where('is_pkl_started', false));

        $reqQuery = AttendanceRequest::where('school_id', $schoolId)
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->whereHas('studentPkl.company', fn ($cq) => $cq->where('is_pkl_started', false));

        $attCount = (clone $attQuery)->count();
        $journalCount = (clone $journalQuery)->count();
        $reqCount = (clone $reqQuery)->count();
        $journalIds = (clone $journalQuery)->pluck('id');
        $photoCount = JournalPhoto::whereIn('journal_id', $journalIds)->count();

        $deletedFiles = 0;
        $deleteFileHelper = function (?string $path) use (&$deletedFiles) {
            if (empty($path)) {
                return;
            }
            try {
                if (Storage::disk('local')->exists($path)) {
                    Storage::disk('local')->delete($path);
                    $deletedFiles++;
                }
            } catch (\Throwable $e) {
            }
            try {
                if (Storage::disk('public')->exists($path)) {
                    Storage::disk('public')->delete($path);
                    $deletedFiles++;
                }
            } catch (\Throwable $e) {
            }
        };

        // Hapus fisik foto presensi
        $attQuery->chunkById(200, function ($attendances) use ($deleteFileHelper) {
            foreach ($attendances as $att) {
                $deleteFileHelper($att->checkin_photo_path);
                $deleteFileHelper($att->checkout_photo_path ?? null);
            }
        });

        // Hapus fisik foto jurnal
        JournalPhoto::whereIn('journal_id', $journalIds)->chunkById(200, function ($photos) use ($deleteFileHelper) {
            foreach ($photos as $p) {
                $deleteFileHelper($p->photo_path);
            }
        });

        // Hapus fisik lampiran izin
        $reqQuery->chunkById(200, function ($requests) use ($deleteFileHelper) {
            foreach ($requests as $r) {
                $deleteFileHelper($r->attachment_path);
            }
        });

        $attIds = (clone $attQuery)->pluck('id');
        $affectedFaceSpklIds = $attIds->isEmpty()
            ? collect()
            : StudentFaceSample::withoutGlobalScopes()
                ->whereIn('attendance_id', $attIds)
                ->pluck('student_pkl_id')
                ->unique()
                ->values();

        // Hapus record DB
        DB::transaction(function () use ($attIds, $attQuery, $journalIds, $journalQuery, $reqQuery) {
            if ($attIds->isNotEmpty()) {
                StudentFaceSample::withoutGlobalScopes()->whereIn('attendance_id', $attIds)->delete();
            }
            JournalPhoto::whereIn('journal_id', $journalIds)->delete();
            $journalQuery->delete();
            $attQuery->delete();
            $reqQuery->delete();
        });

        if ($affectedFaceSpklIds->isNotEmpty()) {
            $faceCalibration = app(FaceCalibrationService::class);
            StudentPkl::withoutGlobalScopes()
                ->whereIn('id', $affectedFaceSpklIds)
                ->get()
                ->each(fn (StudentPkl $spkl) => $faceCalibration->recalculateStudentProfile($spkl));
        }

        // Hitung ulang kuota storage sekolah
        app(StorageQuotaService::class)->calculateSchoolStorage($school);
        Cache::forget("school_storage_bytes_{$school->id}");

        $msg = "Pembersihan batch selesai: {$attCount} presensi, {$journalCount} jurnal ({$photoCount} foto), dan {$deletedFiles} file fisik berhasil dihapus. Data siswa aktif PKL aman 100%.";

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'deleted' => [
                    'attendances' => $attCount,
                    'journals' => $journalCount,
                    'photos' => $photoCount,
                    'files' => $deletedFiles,
                ],
            ]);
        }

        return back()->with('success', $msg);
    }
}
