<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\AttendanceRequest;
use App\Models\Certificate;
use App\Models\IncidentReport;
use App\Models\Journal;
use App\Models\JournalPhoto;
use App\Models\LearningObjective;
use App\Models\StudentPkl;
use App\Services\AnnouncementService;
use App\Services\AttendanceQuoteService;
use App\Services\AttendanceService;
use App\Services\CertificateService;
use App\Services\ImageCompressionService;
use App\Services\IncidentReportService;
use App\Services\JournalService;
use App\Services\SecureFileService;
use App\Services\StorageQuotaService;
use App\Services\StudentLeaderboardService;
use App\Services\StudentScheduleService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StudentController extends Controller
{
    /**
     * Resolve StudentPkl assignment.
     * When $mustBeActive is true, strictly requires 'assigned' or 'active'.
     * When $mustBeActive is false, allows 'completed' so alumni/finishing students can view certificates and records.
     */
    protected function getStudentPkl(bool $mustBeActive = false): ?StudentPkl
    {
        $student = Auth::user()->student;
        if (! $student) {
            abort(403, 'Profil siswa tidak ditemukan.');
        }

        if ($mustBeActive && $student->isGraduated()) {
            return null;
        }

        $relations = ['student.class.major', 'company', 'teacher.user', 'supervisor.user', 'pklPeriod'];
        $activeForToday = $student->resolveActivePkl(Carbon::today(), $relations);

        if ($mustBeActive) {
            return $activeForToday;
        }

        if ($activeForToday) {
            return $activeForToday;
        }

        return $student->studentPkls()
            ->with($relations)
            ->latest('id')
            ->first();
    }

    /**
     * Strict active spkl accessor for active write operations.
     */
    protected function getActiveSpkl(): StudentPkl
    {
        $spkl = $this->getStudentPkl(true);
        if (! $spkl) {
            abort(403, 'Anda belum memiliki penugasan PKL aktif.');
        }

        return $spkl;
    }

    public function home(AnnouncementService $announcementService, AttendanceService $attendanceService, JournalService $journalService)
    {
        $spkl = $this->getStudentPkl(false);
        $student = Auth::user()->student?->load('class.major');
        $today = Carbon::today()->toDateString();

        $todayAttendance = null;
        $todayJournal = null;
        $journalContext = [
            'target_date' => $today,
            'is_cross_day_session' => false,
            'is_post_checkout_grace' => false,
            'attendance' => null,
            'shift_name' => null,
            'shift_hours_label' => null,
        ];
        $dayStatus = null;
        $stats = [
            'hadir' => 0,
            'terlambat' => 0,
            'izin' => 0,
            'sakit' => 0,
            'dinas_luar' => 0,
            'luar_kantor' => 0,
            'alfa' => 0,
            'total_masuk' => 0,
            'scheduled_total_days' => 0,
            'scheduled_elapsed_days' => 0,
        ];
        $attendanceRate = 100;

        if ($spkl) {
            $todayAttendance = $attendanceService->findActiveAttendanceForDisplay($spkl);
            $journalContext = $journalService->resolveActiveJournalContext($spkl, $attendanceService);

            $todayJournal = Journal::where('student_pkl_id', $spkl->id)
                ->forDate($journalContext['target_date'])
                ->first();

            $dayStatus = $attendanceService->getDayAttendanceStatus($spkl, null, $todayAttendance);

            // Monthly stats
            $monthStart = Carbon::today()->startOfMonth();
            $monthEnd = Carbon::today()->endOfMonth();

            $monthAttendances = Attendance::where('student_pkl_id', $spkl->id)
                ->whereDate('date', '>=', $monthStart->toDateString())
                ->whereDate('date', '<=', $monthEnd->toDateString())
                ->get()
                ->reject(fn (Attendance $a) => $a->isFutureScheduled())
                ->values();

            $scheduleService = app(StudentScheduleService::class);
            $rangePreload = $scheduleService->preloadForRange(collect([$spkl]), $monthStart, $monthEnd);
            $scheduleSummary = $scheduleService->computeAttendanceSummary($spkl, $monthAttendances, $monthStart, $monthEnd, $rangePreload);

            $hadir = $monthAttendances->where('status', 'hadir')->count();
            $terlambat = $monthAttendances->where('status', 'terlambat')->count();
            $dinasLuar = $monthAttendances->where('status', 'dinas_luar')->count();
            $luarKantor = $monthAttendances->where('status', 'luar_kantor')->count();

            $stats = [
                'hadir' => $hadir,
                'terlambat' => $terlambat,
                'izin' => $monthAttendances->where('status', 'izin')->count(),
                'sakit' => $monthAttendances->where('status', 'sakit')->count(),
                'dinas_luar' => $dinasLuar,
                'luar_kantor' => $luarKantor,
                'alfa' => $monthAttendances->where('status', 'alfa')->count(),
                'total_masuk' => $hadir + $terlambat + $dinasLuar + $luarKantor,
                'scheduled_total_days' => $scheduleSummary['scheduled_total_days'],
                'scheduled_elapsed_days' => $scheduleSummary['scheduled_elapsed_days'],
            ];

            $attendanceRate = $scheduleSummary['attendance_rate'] ?? 100;
        }

        // Pengumuman tersaring berdasarkan peran & jurusan siswa
        $announcements = $announcementService->getLatestForUser(Auth::user(), 6);

        // Pengumuman belum dibaca untuk popup antrean beranda
        $unreadAnnouncements = $announcementService->getUnreadPopupPayloadsForUser(Auth::user());

        $dayNumber = 0;
        $currentWeek = 0;
        if ($spkl && $spkl->effective_start_date) {
            $startDate = $spkl->effective_start_date;
            $dayNumber = max(1, (int) $startDate->diffInDays(Carbon::today()) + 1);
            $currentWeek = max(1, (int) ceil($dayNumber / 7));
        }

        $completedJournalsCount = $spkl
            ? Journal::where('student_pkl_id', $spkl->id)->whereIn('status', ['submitted', 'review_guru', 'approved'])->count()
            : 0;
        $targetJournalsCount = max($completedJournalsCount, 20);
        $isPklStarted = (bool) ($spkl?->isAttendanceOpenForDate());
        $hasApprovedFieldDuty = $spkl ? $this->hasFieldDutyExemption($spkl, $todayAttendance, $today) : false;
        $leaderboardTeaser = app(StudentLeaderboardService::class)->getHomeTeaser($spkl);
        $preCheckoutQuotePayload = ($spkl && $todayAttendance && ! empty($dayStatus['can_checkout']))
            ? app(AttendanceQuoteService::class)->buildPreCheckoutChoicePayload(
                $todayAttendance,
                $spkl,
                Auth::user()?->name,
                $todayJournal !== null,
                $journalContext['target_date'] ?? null
            )
            : null;

        return view('student.home', compact(
            'spkl', 'student', 'todayAttendance', 'todayJournal', 'journalContext', 'stats', 'announcements', 'unreadAnnouncements',
            'dayStatus', 'dayNumber', 'currentWeek', 'attendanceRate', 'completedJournalsCount', 'targetJournalsCount',
            'isPklStarted', 'hasApprovedFieldDuty', 'leaderboardTeaser', 'preCheckoutQuotePayload'
        ));
    }

    public function attendance(Request $request, AttendanceService $attendanceService)
    {
        $spkl = $this->getStudentPkl(false);
        $student = Auth::user()->student?->load('class.major');
        $today = Carbon::today()->toDateString();

        $todayAttendance = null;
        $todayJournal = null;
        $history = collect();
        $pendingRequests = collect();
        $dayStatus = null;

        $dayNumber = 27;
        if ($spkl && $spkl->effective_start_date) {
            $startDate = $spkl->effective_start_date;
            $dayNumber = max(1, (int) $startDate->diffInDays(Carbon::today()) + 1);
        }

        if ($spkl) {
            $todayAttendance = $attendanceService->findActiveAttendanceForDisplay($spkl);
            $attendanceJournalDate = $todayAttendance?->date
                ? Carbon::parse($todayAttendance->date)->toDateString()
                : $today;

            $todayJournal = Journal::where('student_pkl_id', $spkl->id)
                ->forDate($attendanceJournalDate)
                ->first();

            $history = Attendance::where('student_pkl_id', $spkl->id)
                ->orderBy('date', 'desc')
                ->paginate(15);

            $pendingRequests = AttendanceRequest::where('student_pkl_id', $spkl->id)
                ->orderBy('created_at', 'desc')
                ->take(10)
                ->get();

            $dayStatus = $attendanceService->getDayAttendanceStatus($spkl, null, $todayAttendance);
        }

        $isPklStarted = (bool) ($spkl?->isAttendanceOpenForDate());
        $hasApprovedFieldDuty = $spkl ? $this->hasFieldDutyExemption($spkl, $todayAttendance, $today) : false;
        $needsCheckin = ! $todayAttendance || ($todayAttendance->isFieldDuty() && ! $todayAttendance->checkin_time);
        $mode = $request->query('mode', ($needsCheckin ? 'checkin' : ($request->has('checkout') ? 'checkout' : 'ticket')));
        $preCheckoutQuotePayload = ($spkl && $todayAttendance && ! empty($dayStatus['can_checkout']))
            ? app(AttendanceQuoteService::class)->buildPreCheckoutChoicePayload(
                $todayAttendance,
                $spkl,
                Auth::user()?->name,
                $todayJournal !== null
            )
            : null;

        return view('student.attendance', compact(
            'spkl', 'student', 'todayAttendance', 'todayJournal', 'history',
            'pendingRequests', 'dayStatus', 'dayNumber', 'isPklStarted', 'mode', 'hasApprovedFieldDuty', 'preCheckoutQuotePayload'
        ));
    }

    private function hasFieldDutyExemption(StudentPkl $spkl, ?Attendance $attendance = null, ?string $date = null): bool
    {
        if ($attendance && $attendance->isFieldDuty()) {
            return true;
        }

        $targetDate = $attendance?->date
            ? Carbon::parse($attendance->date)->toDateString()
            : ($date ?? Carbon::today()->toDateString());

        return AttendanceRequest::findApprovedFieldDutyForDate($spkl->id, $targetDate) !== null;
    }

    public function checkin(Request $request, AttendanceService $attendanceService)
    {
        $spkl = $this->getStudentPkl(true);
        if (! $spkl) {
            return back()->withErrors(['time' => 'Anda tidak memiliki penugasan PKL aktif untuk melakukan presensi.']);
        }

        if (! $spkl->isAttendanceOpenForDate()) {
            $msg = 'Pelaksanaan PKL di '.($spkl->company->name ?? 'perusahaan ini').' belum resmi dimulai. Anda belum diwajibkan melakukan presensi.';
            if ($request->wantsJson()) {
                return response()->json(['message' => $msg, 'errors' => ['time' => [$msg]]], 422);
            }

            return back()->withErrors(['time' => $msg]);
        }

        $request->validate([
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric'],
            'is_mocked' => ['nullable', 'boolean'],
            'photo' => ['nullable', 'string'], // base64 swafoto or empty in simulated test
            'reason' => ['nullable', 'string', 'max:255'],
            'work_group_id' => ['nullable', 'integer'],
        ]);

        $school = $spkl->school;
        $todayStr = Carbon::today()->toDateString();
        $todayAtt = Attendance::where('student_pkl_id', $spkl->id)->forDate($todayStr)->first();
        $isSchoolGeofenceCheckin = $school ? $school->isFeatureEnabled('feature_checkin_geofence', true) : true;
        if ($spkl->isTestStudent() || $this->hasFieldDutyExemption($spkl, $todayAtt, $todayStr)) {
            $isSchoolGeofenceCheckin = false;
        }
        if ($isSchoolGeofenceCheckin && $request->has('is_within_radius') && filter_var($request->input('is_within_radius'), FILTER_VALIDATE_BOOLEAN) === false) {
            if (! $request->filled('reason') || strlen(trim($request->reason)) < 5) {
                if ($request->wantsJson()) {
                    return response()->json([
                        'message' => 'Anda berada di luar radius lokasi penugasan DU/DI. Wajib menyertakan alasan penugasan luar radius.',
                        'errors' => ['reason' => ['Anda berada di luar radius lokasi penugasan DU/DI. Wajib menyertakan alasan penugasan luar radius.']],
                    ], 422);
                }
                throw ValidationException::withMessages([
                    'reason' => 'Anda berada di luar radius lokasi penugasan DU/DI. Wajib menyertakan alasan penugasan luar radius.',
                ]);
            }
        }

        $photoPath = null;
        $fileSize = 0;
        if ($request->filled('photo')) {
            try {
                [$photoPath, $fileSize] = $this->processSelfieUpload($request->input('photo'), $spkl, 'attendances');
            } catch (ValidationException $e) {
                if ($request->wantsJson()) {
                    return response()->json(['message' => $e->getMessage(), 'errors' => $e->errors()], 422);
                }

                return back()->withErrors($e->errors());
            }
        }

        try {
            $attendance = $attendanceService->recordCheckIn($spkl, [
                'latitude' => $request->latitude,
                'longitude' => $request->longitude,
                'accuracy' => $request->accuracy,
                'is_mocked' => $request->boolean('is_mocked'),
                'photo_path' => $photoPath,
                'reason' => $request->reason,
                'work_group_id' => $request->input('work_group_id'),
            ]);

            $statusText = match ($attendance->status) {
                'hadir' => 'Tepat Waktu',
                'terlambat' => 'Terlambat',
                'dinas_luar' => 'Dinas Luar (Tepat Waktu)',
                'luar_kantor' => 'Luar Kantor / WFH (Tepat Waktu)',
                default => ucfirst((string) $attendance->status),
            };
            $quotePopup = app(AttendanceQuoteService::class)->buildPopupPayload(
                AttendanceQuoteService::EVENT_CHECKIN,
                $attendance,
                $spkl,
                Auth::user()?->name
            );
            session()->flash('attendance_quote_popup', $quotePopup);

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => "Check-in berhasil tercatat! Status kehadiran: {$statusText}.",
                    'redirect_url' => route('student.attendance'),
                    'data' => $attendance,
                    'quote_popup' => $quotePopup,
                ]);
            }

            return back()->with('success', "Check-in berhasil tercatat! Status kehadiran: {$statusText}.");
        } catch (ValidationException $e) {
            // Check-in ditolak: hapus selfie yang sudah terunggah dan kembalikan kuotanya.
            if ($photoPath) {
                app(SecureFileService::class)->delete($photoPath);
                app(StorageQuotaService::class)->recordDeletion($spkl->school, $fileSize);
            }

            $faceError = $request->attributes->get('face_verification_error');

            if ($request->wantsJson()) {
                $payload = [
                    'message' => $e->getMessage(),
                    'errors' => $e->errors(),
                ];
                if (is_array($faceError)) {
                    $payload['face_error'] = $faceError;
                }

                return response()->json($payload, 422);
            }

            $redirect = back()->withErrors($e->errors());
            if (is_array($faceError)) {
                $redirect->with('face_verification_error', $faceError);
            }

            return $redirect;
        }
    }

    public function checkout(Request $request, AttendanceService $attendanceService)
    {
        $spkl = $this->getStudentPkl(true);
        if (! $spkl) {
            return back()->withErrors(['checkout' => 'Anda tidak memiliki penugasan PKL aktif.']);
        }

        if (! $spkl->isAttendanceOpenForDate()) {
            $msg = 'Pelaksanaan PKL di '.($spkl->company->name ?? 'perusahaan ini').' belum resmi dimulai. Anda belum diwajibkan melakukan presensi pulang.';
            if ($request->wantsJson()) {
                return response()->json(['message' => $msg, 'errors' => ['checkout' => [$msg]]], 422);
            }

            return back()->withErrors(['checkout' => $msg]);
        }

        $request->validate([
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric'],
            'is_mocked' => ['nullable', 'boolean'],
            'photo' => ['nullable', 'string'],
            'reason' => ['nullable', 'string', 'max:255'],
            'checkout_notes' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $school = $spkl->school;
        $activeAtt = $attendanceService->findActiveAttendanceForDisplay($spkl);
        $isSchoolGeofenceCheckout = $school ? $school->isFeatureEnabled('feature_checkout_geofence', true) : true;
        if ($spkl->isTestStudent() || $this->hasFieldDutyExemption($spkl, $activeAtt)) {
            $isSchoolGeofenceCheckout = false;
        }
        if ($isSchoolGeofenceCheckout && $request->has('is_within_radius') && filter_var($request->input('is_within_radius'), FILTER_VALIDATE_BOOLEAN) === false) {
            if (! $request->filled('reason') || strlen(trim($request->reason)) < 5) {
                if ($request->wantsJson()) {
                    return response()->json([
                        'message' => 'Anda berada di luar radius lokasi penugasan DU/DI saat absen pulang. Wajib menyertakan alasan penugasan luar radius.',
                        'errors' => ['reason' => ['Anda berada di luar radius lokasi penugasan DU/DI saat absen pulang. Wajib menyertakan alasan penugasan luar radius.']],
                    ], 422);
                }
                throw ValidationException::withMessages([
                    'reason' => 'Anda berada di luar radius lokasi penugasan DU/DI saat absen pulang. Wajib menyertakan alasan penugasan luar radius.',
                ]);
            }
        }

        $photoPath = null;
        $fileSize = 0;
        if ($request->filled('photo')) {
            try {
                [$photoPath, $fileSize] = $this->processSelfieUpload($request->input('photo'), $spkl, 'attendances');
            } catch (ValidationException $e) {
                if ($request->wantsJson()) {
                    return response()->json(['message' => $e->getMessage(), 'errors' => $e->errors()], 422);
                }

                return back()->withErrors($e->errors());
            }
        }

        try {
            $attendance = $attendanceService->recordCheckOut($spkl, [
                'latitude' => $request->latitude,
                'longitude' => $request->longitude,
                'accuracy' => $request->accuracy,
                'is_mocked' => $request->boolean('is_mocked'),
                'photo_path' => $photoPath,
                'reason' => $request->reason,
                'checkout_notes' => $request->checkout_notes ?? $request->notes,
            ]);

            $quotePopup = app(AttendanceQuoteService::class)->buildPopupPayload(
                AttendanceQuoteService::EVENT_CHECKOUT,
                $attendance,
                $spkl,
                Auth::user()?->name
            );
            session()->flash('attendance_quote_popup', $quotePopup);

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Check-out pulang berhasil tercatat! Terima kasih atas dedikasi kerja hari ini.',
                    'redirect_url' => route('student.attendance'),
                    'data' => $attendance,
                    'quote_popup' => $quotePopup,
                ]);
            }

            return redirect()->route('student.attendance')->with('success', 'Check-out pulang berhasil tercatat! Terima kasih atas dedikasi kerja hari ini.');
        } catch (ValidationException $e) {
            if ($photoPath) {
                app(SecureFileService::class)->delete($photoPath);
                app(StorageQuotaService::class)->recordDeletion($spkl->school, $fileSize);
            }

            $faceError = $request->attributes->get('face_verification_error');

            if ($request->wantsJson()) {
                $payload = [
                    'message' => $e->getMessage(),
                    'errors' => $e->errors(),
                ];
                if (is_array($faceError)) {
                    $payload['face_error'] = $faceError;
                }

                return response()->json($payload, 422);
            }

            $redirect = back()->withErrors($e->errors());
            if (is_array($faceError)) {
                $redirect->with('face_verification_error', $faceError);
            }

            return $redirect;
        }
    }

    /**
     * Helper to validate, quota-check, and store compressed selfie to private disk.
     */
    protected function processSelfieUpload(string $base64Image, StudentPkl $spkl, string $subfolder = 'attendances'): array
    {
        if (strlen($base64Image) > 1400 * 1024) {
            throw ValidationException::withMessages(['photo' => 'Ukuran foto swafoto terlalu besar (maksimal 1MB). Silakan ambil ulang foto.']);
        }

        if (! preg_match('/^data:image\/(\w+);base64,/', $base64Image, $typeMatch)) {
            throw ValidationException::withMessages(['photo' => 'Format foto tidak valid. Gunakan format JPG, PNG, atau WEBP.']);
        }

        $rawType = strtolower($typeMatch[1]);
        $allowedMimeMap = [
            'jpeg' => 'jpg',
            'jpg' => 'jpg',
            'png' => 'png',
            'webp' => 'webp',
        ];

        if (! isset($allowedMimeMap[$rawType])) {
            throw ValidationException::withMessages(['photo' => 'Format foto tidak valid. Gunakan format JPG, PNG, atau WEBP.']);
        }

        $cleanBase64 = substr($base64Image, strpos($base64Image, ',') + 1);
        $imageData = base64_decode($cleanBase64, true);

        if ($imageData === false) {
            throw ValidationException::withMessages(['photo' => 'Data gambar swafoto rusak atau tidak valid.']);
        }

        $realMimeMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $imageInfo = @getimagesizefromstring($imageData);
        if ($imageInfo === false || ! isset($realMimeMap[$imageInfo['mime'] ?? ''])) {
            throw ValidationException::withMessages(['photo' => 'Data gambar swafoto rusak atau tidak valid.']);
        }
        $extension = $realMimeMap[$imageInfo['mime']];

        if (($imageInfo[0] ?? 0) > 2000 || ($imageInfo[1] ?? 0) > 2000) {
            throw ValidationException::withMessages(['photo' => 'Resolusi foto swafoto terlalu besar. Silakan ambil ulang foto.']);
        }

        $fileSize = strlen($imageData);
        if (! app(StorageQuotaService::class)->canUpload($spkl->school, $fileSize)) {
            throw ValidationException::withMessages(['photo' => 'Kapasitas penyimpanan sekolah Anda telah penuh. Tidak dapat mengunggah foto swafoto. Hubungi admin sekolah.']);
        }

        $fileName = 'schools/'.$spkl->school_id.'/'.$subfolder.'/'.date('Y').'/'.Str::random(24).'.'.$extension;
        app(SecureFileService::class)->putContents($fileName, $imageData);
        app(StorageQuotaService::class)->recordUpload($spkl->school, $fileSize);

        return [$fileName, $fileSize];
    }

    /**
     * Aturan validasi berkas gambar (JPG, PNG, WebP, HEIC/HEIF) sebelum dikompresi otomatis.
     */
    private function imageUploadRules(string $label = 'foto'): array
    {
        return [
            'nullable',
            'file',
            'max:15360',
            function ($attribute, $value, $fail) use ($label) {
                if (! $value instanceof UploadedFile) {
                    return;
                }
                $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'heic', 'heif', 'gif', 'bmp', 'avif'];
                $ext = strtolower($value->getClientOriginalExtension());
                $guessed = strtolower($value->guessExtension() ?? '');
                $mime = strtolower($value->getMimeType() ?? '');

                $isAllowed = in_array($ext, $allowedExts, true)
                    || in_array($guessed, $allowedExts, true)
                    || str_starts_with($mime, 'image/')
                    || in_array($mime, ['application/octet-stream', 'application/x-heic', 'image/heic', 'image/heif'], true);

                if (! $isAllowed) {
                    $fail("Format {$label} harus berupa JPG, JPEG, PNG, WebP, atau HEIC/HEIF.");
                }
            },
        ];
    }

    public function storeRequest(Request $request)
    {
        $spkl = $this->getStudentPkl(true);
        if (! $spkl) {
            return back()->withErrors(['request' => 'Anda tidak memiliki penugasan PKL aktif untuk mengajukan permohonan.']);
        }

        $request->validate([
            'type' => ['required', 'in:izin,sakit,dinas_luar,luar_kantor'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['required', 'string', 'min:10'],
            'destination_location' => ['nullable', 'required_if:type,dinas_luar', 'string', 'max:255'],
            'compressed_attachment' => ['nullable', 'string'],
            'attachment' => $this->imageUploadRules('lampiran permohonan'),
        ], [
            'destination_location.required_if' => 'Lokasi tujuan / penugasan wajib diisi untuk dinas luar.',
            'reason.min' => 'Alasan permohonan minimal 10 karakter.',
            'attachment.max' => 'Ukuran berkas lampiran tidak boleh lebih dari 15 MB.',
        ]);

        $spkl->loadMissing(['company', 'pklPeriod']);
        $reqStart = Carbon::parse($request->start_date)->startOfDay();
        $reqEnd = Carbon::parse($request->end_date)->startOfDay();
        $today = Carbon::today()->startOfDay();
        $maxAdvanceDate = $today->copy()->addDays(AttendanceRequest::MAX_ADVANCE_DAYS);
        $spanDays = (int) $reqStart->diffInDays($reqEnd) + 1;
        $maxSpanForType = AttendanceRequest::maxSpanDaysForType($request->type);
        $isFieldDutyType = in_array($request->type, AttendanceRequest::FIELD_DUTY_TYPES, true);
        $typeLabel = $isFieldDutyType ? 'Dinas Luar / Luar Kantor' : 'Izin / Sakit';

        if ($reqStart->gt($maxAdvanceDate)) {
            return back()->withErrors([
                'start_date' => 'Peringatan: Tanggal mulai pengajuan maksimal hanya bisa dipilih sampai '.AttendanceRequest::MAX_ADVANCE_DAYS.' hari ke depan ('.$maxAdvanceDate->format('d/m/Y').').',
            ])->withInput();
        }

        if ($reqEnd->gt($maxAdvanceDate)) {
            return back()->withErrors([
                'end_date' => 'Peringatan: Tanggal pengajuan maksimal hanya bisa dipilih sampai '.AttendanceRequest::MAX_ADVANCE_DAYS.' hari ke depan ('.$maxAdvanceDate->format('d/m/Y').').',
            ])->withInput();
        }

        if ($spanDays > $maxSpanForType) {
            $extraHint = $isFieldDutyType
                ? ' Setelah masa Dinas Luar berakhir, presensi kembali ke pengaturan radius awal kecuali Anda mengajukan kembali.'
                : '';

            return back()->withErrors([
                'end_date' => "Peringatan: Durasi pengajuan {$typeLabel} maksimal {$maxSpanForType} hari (Anda memilih {$spanDays} hari).{$extraHint}",
            ])->withInput();
        }

        $effectiveStart = $spkl->effective_start_date?->copy()->startOfDay();
        $effectiveEnd = $spkl->effective_end_date?->copy()->startOfDay();

        if ($effectiveStart && $reqStart->lt($effectiveStart)) {
            return back()->withErrors([
                'start_date' => 'Tanggal mulai permohonan tidak boleh sebelum periode PKL dimulai ('.$effectiveStart->format('d/m/Y').').',
            ])->withInput();
        }

        if ($effectiveEnd && $reqEnd->gt($effectiveEnd)) {
            return back()->withErrors([
                'end_date' => 'Tanggal selesai permohonan tidak boleh melewati batas akhir periode PKL ('.$effectiveEnd->format('d/m/Y').').',
            ])->withInput();
        }

        $attachmentPath = null;
        $compression = app(ImageCompressionService::class);
        $processedAttachment = null;

        if ($request->filled('compressed_attachment') && is_string($request->input('compressed_attachment'))) {
            $processedAttachment = $compression->compressBase64($request->input('compressed_attachment'), 1400);
        } elseif ($request->hasFile('attachment') && $request->file('attachment')->isValid()) {
            $processedAttachment = $compression->compressUploadedFile($request->file('attachment'), 1400);
        }

        if ($processedAttachment && ! empty($processedAttachment['data'])) {
            $fileSize = (int) $processedAttachment['size'];
            if (! app(StorageQuotaService::class)->canUpload($spkl->school, $fileSize)) {
                return back()->withErrors(['attachment' => 'Kapasitas penyimpanan sekolah Anda telah penuh. Tidak dapat mengunggah bukti lampiran. Hubungi admin sekolah.'])->withInput();
            }

            $attachmentPath = 'schools/'.$spkl->school_id.'/requests/'.date('Y').'/'.Str::random(32).'.'.$processedAttachment['extension'];
            app(SecureFileService::class)->putContents($attachmentPath, $processedAttachment['data']);
            app(StorageQuotaService::class)->recordUpload($spkl->school, $fileSize);
        }

        return DB::transaction(function () use ($spkl, $request, $attachmentPath) {
            // Check for overlapping pending or approved requests to prevent duplicates
            $overlapping = AttendanceRequest::where('student_pkl_id', $spkl->id)
                ->whereIn('status', ['pending', 'approved'])
                ->where(function ($query) use ($request) {
                    $query->whereBetween('start_date', [$request->start_date, $request->end_date])
                        ->orWhereBetween('end_date', [$request->start_date, $request->end_date])
                        ->orWhere(function ($q) use ($request) {
                            $q->where('start_date', '<=', $request->start_date)
                                ->where('end_date', '>=', $request->end_date);
                        });
                })
                ->lockForUpdate()
                ->exists();

            if ($overlapping) {
                return back()->withErrors(['start_date' => 'Sudah ada permohonan presensi aktif atau pending pada rentang tanggal tersebut.']);
            }

            AttendanceRequest::create([
                'school_id' => $spkl->school_id,
                'student_pkl_id' => $spkl->id,
                'type' => $request->type,
                'start_date' => $request->start_date,
                'end_date' => $request->end_date,
                'reason' => $request->reason,
                'destination_location' => $request->destination_location,
                'attachment_path' => $attachmentPath,
                'status' => 'pending',
            ]);

            return back()->with('success', 'Permohonan presensi khusus berhasil diajukan dan sedang menunggu verifikasi pembimbing.');
        });
    }

    public function journals(Request $request, AttendanceService $attendanceService, JournalService $journalService)
    {
        $spkl = $this->getStudentPkl(false);
        $student = Auth::user()->student?->load('class.major');
        $today = Carbon::today()->toDateString();

        $currentWeek = 6;
        if ($spkl && $spkl->effective_start_date) {
            $startDate = $spkl->effective_start_date;
            $dayNumber = max(1, (int) $startDate->diffInDays(Carbon::today()) + 1);
            $currentWeek = max(1, (int) ceil($dayNumber / 7));
        }

        $startOfWeek = Carbon::now()->startOfWeek(Carbon::MONDAY);
        $weeklyDays = [];
        $dayNames = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum'];
        for ($i = 0; $i < 5; $i++) {
            $d = (clone $startOfWeek)->addDays($i);
            $weeklyDays[] = [
                'short' => $dayNames[$i],
                'date_num' => $d->format('d'),
                'date_full' => $d->toDateString(),
                'is_today' => $d->isToday(),
            ];
        }

        $journals = collect();
        $todayJournal = null;
        $todayAttendance = null;
        $activeJournalDate = $today;
        $journalContext = [
            'target_date' => $today,
            'is_cross_day_session' => false,
            'is_post_checkout_grace' => false,
            'attendance' => null,
            'shift_name' => null,
            'shift_hours_label' => null,
        ];
        $statusCounts = [
            'all' => 0,
            'approved' => 0,
            'review' => 0,
            'revision' => 0,
            'draft' => 0,
        ];

        if ($spkl) {
            $todayAttendance = $attendanceService->findActiveAttendanceForDisplay($spkl);
            $journalContext = $journalService->resolveActiveJournalContext($spkl, $attendanceService);
            $activeJournalDate = $journalContext['target_date'];

            $query = Journal::with(['photos', 'approvals.approver', 'learningObjectives'])
                ->where('student_pkl_id', $spkl->id);

            // Filter berdasarkan status
            if ($request->filled('status') && $request->status !== 'all') {
                if ($request->status === 'review') {
                    $query->whereIn('status', ['submitted', 'review_guru']);
                } else {
                    $query->where('status', $request->status);
                }
            }

            // Filter pencarian teks uraian kegiatan
            if ($request->filled('search')) {
                $query->where('activity_description', 'like', '%'.trim($request->search).'%');
            }

            // Filter bulan (Format: YYYY-MM)
            if ($request->filled('month')) {
                $query->where('date', 'like', $request->month.'%');
            }

            // Hitung total status untuk filter pills
            $baseQuery = Journal::where('student_pkl_id', $spkl->id);
            $statusCounts = [
                'all' => (clone $baseQuery)->count(),
                'approved' => (clone $baseQuery)->where('status', 'approved')->count(),
                'review' => (clone $baseQuery)->whereIn('status', ['submitted', 'review_guru'])->count(),
                'revision' => (clone $baseQuery)->where('status', 'revision')->count(),
                'draft' => (clone $baseQuery)->where('status', 'draft')->count(),
            ];

            // Pagination responsif
            $perPage = $request->integer('per_page', 5);
            $journals = $query->orderBy('date', 'desc')
                ->paginate($perPage)
                ->withQueryString();

            $todayJournal = Journal::with(['photos', 'learningObjectives'])
                ->where('student_pkl_id', $spkl->id)
                ->forDate($activeJournalDate)
                ->first();
        }

        $learningObjectives = collect();
        if ($student && $student->class?->major_id) {
            $learningObjectives = LearningObjective::where('major_id', $student->class->major_id)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('code')
                ->get();
        }

        $isPklStarted = (bool) ($spkl?->isAttendanceOpenForDate());
        $journalEligibility = ($spkl && $isPklStarted)
            ? $journalService->evaluateStudentJournalEligibility($spkl, $activeJournalDate, $attendanceService)
            : [
                'allowed' => false,
                'attendance' => $todayAttendance,
                'reason_code' => $isPklStarted ? 'no_spkl' : 'pkl_not_started',
                'message' => null,
            ];
        $canFillTodayJournal = $isPklStarted && (bool) ($journalEligibility['allowed'] ?? false);
        $dayStatus = $spkl ? $attendanceService->getDayAttendanceStatus($spkl, null, $todayAttendance) : null;

        return view('student.journals', compact(
            'spkl',
            'student',
            'journals',
            'todayJournal',
            'todayAttendance',
            'journalContext',
            'activeJournalDate',
            'statusCounts',
            'currentWeek',
            'weeklyDays',
            'learningObjectives',
            'isPklStarted',
            'journalEligibility',
            'canFillTodayJournal',
            'dayStatus'
        ));
    }

    public function storeJournal(Request $request, JournalService $journalService, AttendanceService $attendanceService)
    {
        $spkl = $this->getStudentPkl(true);
        if (! $spkl) {
            return $this->journalErrorResponse($request, ['date' => 'Anda tidak memiliki penugasan PKL aktif untuk mengisi jurnal.']);
        }

        if (! $spkl->isAttendanceOpenForDate()) {
            return $this->journalErrorResponse($request, [
                'date' => 'Pelaksanaan PKL di '.($spkl->company->name ?? 'perusahaan ini').' belum resmi dimulai. Pengisian jurnal belum diwajibkan.',
            ]);
        }

        $desc = $request->input('activity_description') ?? $request->input('description');
        if ($desc) {
            $request->merge(['activity_description' => $desc]);
        }

        // Normalisasi foto: bersihkan entri kosong dari compressed_photos & photos
        $compressedPhotos = array_values(array_filter((array) $request->input('compressed_photos', []), function ($val) {
            return is_string($val) && strlen(trim($val)) > 30 && str_starts_with($val, 'data:image/');
        }));
        $hasCompressed = count($compressedPhotos) > 0;

        if ($hasCompressed) {
            // Jika foto terkompresi base64 tersedia, abaikan payload berkas mentah agar tidak divalidasi ganda
            $request->merge(['compressed_photos' => $compressedPhotos]);
            $request->request->remove('photos');
            $request->files->remove('photos');
        } else {
            // Bersihkan entri file yang tidak valid / kosong dari array photos (misal error UPLOAD_ERR_NO_FILE)
            if ($request->hasFile('photos')) {
                $validFiles = array_filter((array) $request->file('photos'), function ($file) {
                    return $file instanceof UploadedFile && $file->isValid();
                });
                if (empty($validFiles)) {
                    $request->files->remove('photos');
                    $request->request->remove('photos');
                } else {
                    $request->files->set('photos', array_values($validFiles));
                }
            } else {
                $request->request->remove('photos');
            }
        }

        $student = $spkl->student?->loadMissing('class');
        $validationRules = [
            'date' => ['required', 'date', 'before_or_equal:today'],
            'activity_description' => ['required', 'string', 'min:100'],
            'action_type' => ['nullable', 'in:draft,submit'],
            'is_draft' => ['nullable', 'boolean'],
            'learning_objective_ids' => ['nullable', 'array', 'max:20'],
            'learning_objective_ids.*' => [
                'integer',
                Rule::exists('learning_objectives', 'id')
                    ->where('school_id', $spkl->school_id)
                    ->when($student?->class?->major_id, fn ($q, $mId) => $q->where('major_id', $mId)),
            ],
        ];

        if ($hasCompressed) {
            $validationRules['compressed_photos.*'] = ['nullable', 'string'];
        } elseif ($request->hasFile('photos')) {
            $validationRules['photos.*'] = $this->imageUploadRules('foto jurnal');
        }

        $validated = $request->validate($validationRules, [
            'date.before_or_equal' => 'Tanggal jurnal tidak boleh melebihi hari ini.',
            'activity_description.min' => 'Uraian kegiatan minimal harus 100 karakter.',
            'photos.*.file' => 'Berkas foto jurnal tidak valid.',
            'photos.*.max' => 'Ukuran foto jurnal tidak boleh lebih dari 15 MB per berkas.',
        ]);

        $requiresIndustry = $spkl->company?->requires_industry_approval ?? true;
        $isDraft = $request->boolean('is_draft') || ($request->input('action_type') === 'draft');
        $status = $isDraft ? 'draft' : ($requiresIndustry ? 'submitted' : 'review_guru');
        $targetDate = Carbon::parse($request->date)->toDateString();

        // Jika siswa mengisi jurnal setelah tengah malam saat shift malam kemarin masih aktif / masa tenggang
        // (termasuk dari sinkronisasi offline PWA) tanpa presensi hari ini, ikat ke tanggal mulai shift kemarin.
        if ($targetDate === Carbon::today()->toDateString()) {
            $journalContext = $journalService->resolveActiveJournalContext($spkl, $attendanceService);
            if ($journalContext['is_cross_day_session'] && $journalContext['target_date'] !== $targetDate) {
                $targetDate = $journalContext['target_date'];
            }
        }

        $updateExisting = function (Journal $existing) use ($spkl, $targetDate, $request, $status, $requiresIndustry, $journalService, $attendanceService): Journal {
            $isRevision = $existing->status === 'revision';
            $hasApprovals = $existing->approvals()->where('status', 'approved')->exists();
            if ($existing->status === 'approved' || ($requiresIndustry && $existing->status === 'review_guru') || (! $isRevision && $hasApprovals)) {
                throw ValidationException::withMessages([
                    'date' => 'Jurnal untuk tanggal ini sudah dalam tahap review pembimbing atau telah disetujui, sehingga tidak dapat disunting kembali.',
                ]);
            }

            // Kelonggaran tanpa presensi masuk hari ini hanya berlaku untuk jurnal berstatus revisi
            if (! $isRevision) {
                $eligibility = $journalService->evaluateStudentJournalEligibility($spkl, $targetDate, $attendanceService);
                if (! $eligibility['allowed']) {
                    throw ValidationException::withMessages([
                        'attendance' => $eligibility['message'],
                    ]);
                }
            }

            $existing->update([
                'activity_description' => $request->activity_description,
                'status' => $status,
            ]);

            return $existing;
        };

        try {
            $journal = DB::transaction(function () use ($spkl, $targetDate, $request, $status, $journalService, $attendanceService, $updateExisting) {
                $existing = Journal::where('student_pkl_id', $spkl->id)
                    ->forDate($targetDate)
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    return $updateExisting($existing);
                }

                $eligibility = $journalService->evaluateStudentJournalEligibility($spkl, $targetDate, $attendanceService);
                if (! $eligibility['allowed']) {
                    throw ValidationException::withMessages([
                        'attendance' => $eligibility['message'],
                    ]);
                }

                try {
                    return Journal::create([
                        'school_id' => $spkl->school_id,
                        'student_pkl_id' => $spkl->id,
                        'date' => $targetDate,
                        'activity_description' => $request->activity_description,
                        'status' => $status,
                    ]);
                } catch (QueryException $e) {
                    if (str_contains($e->getMessage(), 'UNIQUE') || str_contains($e->getMessage(), 'Integrity constraint violation')) {
                        $existing = Journal::where('student_pkl_id', $spkl->id)
                            ->forDate($targetDate)
                            ->lockForUpdate()
                            ->firstOrFail();

                        return $updateExisting($existing);
                    }
                    throw $e;
                }
            });
        } catch (ValidationException $e) {
            return $this->journalErrorResponse($request, $e->errors());
        }

        $loIds = array_values(array_unique(array_filter($validated['learning_objective_ids'] ?? [])));
        $journal->learningObjectives()->sync($loIds);

        $photosToSave = [];
        $totalSize = 0;
        $compression = app(ImageCompressionService::class);

        if ($hasCompressed) {
            $compressedPhotos = array_filter((array) $request->input('compressed_photos'));
            foreach ($compressedPhotos as $base64Image) {
                if (empty($base64Image) || ! is_string($base64Image)) {
                    continue;
                }

                $processed = $compression->compressBase64($base64Image);
                if ($processed && ! empty($processed['data'])) {
                    $photosToSave[] = $processed;
                    $totalSize += $processed['size'];
                }
            }
        } elseif ($request->hasFile('photos')) {
            foreach ($request->file('photos') as $photo) {
                if (! $photo->isValid()) {
                    continue;
                }

                $processed = $compression->compressUploadedFile($photo);
                if (! empty($processed['data'])) {
                    $photosToSave[] = $processed;
                    $totalSize += $processed['size'];
                }
            }
        }

        if (! empty($photosToSave)) {
            if (! app(StorageQuotaService::class)->canUpload($spkl->school, $totalSize)) {
                return $this->journalErrorResponse($request, [
                    'photos' => 'Kapasitas penyimpanan sekolah Anda telah penuh. Tidak dapat mengunggah foto jurnal. Hubungi admin sekolah.',
                ]);
            }

            foreach ($photosToSave as $item) {
                $fileName = 'schools/'.$spkl->school_id.'/journals/'.date('Y').'/'.Str::random(32).'.'.$item['extension'];
                app(SecureFileService::class)->putContents($fileName, $item['data']);
                JournalPhoto::create([
                    'journal_id' => $journal->id,
                    'photo_path' => $fileName,
                ]);
            }
            app(StorageQuotaService::class)->recordUpload($spkl->school, $totalSize);
        }

        $msg = match ($status) {
            'draft' => 'Jurnal harian tersimpan sebagai draft.',
            'review_guru' => 'Jurnal berhasil diajukan langsung untuk review Guru Pembimbing!',
            default => 'Jurnal berhasil diajukan untuk review Pembimbing DU/DI!',
        };

        // Sinkronisasi jurnal offline dari PWA mengirim Accept: application/json.
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $msg,
                'journal_id' => $journal->id,
                'status' => $journal->status,
                'date' => $journal->date?->toDateString(),
            ]);
        }

        return redirect()->route('student.journals')->with('success', $msg);
    }

    /**
     * Respons galat jurnal: JSON 422 untuk sinkronisasi offline, redirect-back untuk form biasa.
     */
    protected function journalErrorResponse(Request $request, array $errors)
    {
        if ($request->expectsJson()) {
            $first = collect($errors)->flatten()->first();

            return response()->json(['message' => $first, 'errors' => $errors], 422);
        }

        return back()->withErrors($errors)->withInput();
    }

    public function submitJournal(Journal $journal, JournalService $journalService, AttendanceService $attendanceService)
    {
        $spkl = $this->getStudentPkl(true);
        if (! $spkl || $journal->student_pkl_id !== $spkl->id) {
            abort(403);
        }

        return DB::transaction(function () use ($journal, $spkl, $journalService, $attendanceService) {
            $lockedJournal = Journal::where('id', $journal->id)->lockForUpdate()->firstOrFail();

            if (! in_array($lockedJournal->status, ['draft', 'revision'], true)) {
                return back()->with('error', 'Status jurnal saat ini tidak dapat disubmit ulang.');
            }

            if ($lockedJournal->status !== 'revision') {
                $eligibility = $journalService->evaluateStudentJournalEligibility(
                    $spkl,
                    $lockedJournal->date->toDateString(),
                    $attendanceService
                );
                if (! $eligibility['allowed']) {
                    return back()->with('error', $eligibility['message']);
                }
            }

            $requiresIndustry = $spkl->company?->requires_industry_approval ?? true;
            $newStatus = $requiresIndustry ? 'submitted' : 'review_guru';

            $lockedJournal->update(['status' => $newStatus]);

            $msg = $requiresIndustry
                ? 'Jurnal berhasil disubmit dan menunggu approval DU/DI.'
                : 'Jurnal berhasil disubmit dan diteruskan langsung ke Guru Pembimbing.';

            return back()->with('success', $msg);
        });
    }

    public function destroyJournal(Journal $journal)
    {
        $spkl = $this->getStudentPkl(true);
        if (! $spkl || $journal->student_pkl_id !== $spkl->id) {
            abort(403);
        }

        if ($journal->status !== 'draft') {
            abort(403, 'Hanya jurnal berstatus draft yang dapat dihapus.');
        }

        $freedBytes = 0;
        DB::transaction(function () use ($journal, &$freedBytes) {
            $files = app(SecureFileService::class);
            foreach ($journal->photos as $photo) {
                if ($photo->photo_path) {
                    $freedBytes += $files->size($photo->photo_path);
                    $files->delete($photo->photo_path);
                }
                $photo->delete();
            }
            $journal->delete();
        });

        if ($freedBytes > 0 && $journal->school) {
            app(StorageQuotaService::class)->recordDeletion($journal->school, $freedBytes);
        }

        return redirect()->route('student.journals')->with('success', 'Draft jurnal berhasil dihapus.');
    }

    public function profile(IncidentReportService $incidentService)
    {
        $spkl = $this->getStudentPkl(false);
        $student = Auth::user()->student?->load('class.major');

        if ($student && empty($student->parent_token)) {
            $student->regenerateParentToken();
            $student->refresh();
        }

        $assessmentTarget = $spkl
            ? StudentPkl::resolveAssessmentTargetForPeriod($spkl->student_id, $spkl->pkl_period_id)
            : null;
        $assessment = $assessmentTarget?->assessment ?? $spkl?->assessment;
        $certificate = $assessmentTarget
            ? Certificate::where('student_pkl_id', $assessmentTarget->id)->first()
            : ($spkl ? Certificate::where('student_pkl_id', $spkl->id)->first() : null);
        $incidents = $spkl ? $incidentService->getIncidentsForStudent($spkl) : collect();

        return view('student.profile', compact('spkl', 'student', 'assessment', 'certificate', 'incidents'));
    }

    public function incidents(IncidentReportService $incidentService)
    {
        $spkl = $this->getStudentPkl(false);
        $student = Auth::user()->student?->load('class.major');
        $incidents = $spkl ? $incidentService->getIncidentsForStudent($spkl) : collect();

        return view('student.incidents', compact('spkl', 'student', 'incidents'));
    }

    public function downloadCertificate(CertificateService $certificateService)
    {
        abort_unless(Auth::user()?->school?->hasFeature('certificate'), 403, 'Fitur e-sertifikat tidak aktif untuk paket sekolah Anda.');

        $student = Auth::user()->student;
        if (! $student) {
            abort(403);
        }

        $spklIds = $student->studentPkls()->pluck('id');
        $certificate = Certificate::whereIn('student_pkl_id', $spklIds)->firstOrFail();

        try {
            $sanitizedName = Str::slug(Auth::user()->name);
            $safeCertNumber = str_replace(['/', '\\'], '-', $certificate->certificate_number);
            $filename = "E-Sertifikat_PKL_{$sanitizedName}_{$safeCertNumber}.pdf";

            return $certificateService->getCachedPdfResponse($certificate, $filename);
        } catch (\Throwable $e) {
            Log::error('Download sertifikat siswa gagal (User ID: '.Auth::id().'): '.$e->getMessage(), [
                'exception' => $e,
            ]);

            return back()->with('error', 'Gagal mengunduh dokumen sertifikat. Silakan coba lagi atau hubungi administrator.');
        }
    }

    public function storeIncident(Request $request, IncidentReportService $incidentService)
    {
        $spkl = $this->getStudentPkl(true);
        if (! $spkl) {
            return back()->withErrors(['category' => 'Anda tidak memiliki penugasan PKL aktif untuk melaporkan kendala.']);
        }

        $sosEnabled = (bool) (Auth::user()?->school?->isSosEnabled() ?? false);
        $allowedCategories = ['administrative', 'curriculum_mismatch', 'interpersonal', 'safety_health'];
        $allowedUrgencies = ['low', 'medium', 'high'];

        if ($sosEnabled) {
            $allowedCategories[] = 'emergency';
            $allowedUrgencies[] = 'critical';
        }

        $validated = $request->validate([
            'category' => ['required', 'in:'.implode(',', $allowedCategories)],
            'urgency' => ['required', 'in:'.implode(',', $allowedUrgencies)],
            'subject' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string', 'max:2000'],
            'attachment' => ['nullable', 'file', 'image', 'max:5120'], // max 5MB image
        ], [
            'category.in' => 'Kategori laporan tidak valid atau fitur darurat SOS sedang dinonaktifkan oleh sekolah.',
            'urgency.in' => 'Tingkat urgensi tidak valid atau fitur darurat SOS sedang dinonaktifkan oleh sekolah.',
        ]);

        $incidentService->createReport($spkl, $validated, $request->file('attachment'));

        $isEmergency = in_array($validated['urgency'], ['high', 'critical']);
        $msg = $isEmergency
            ? 'Laporan Darurat / SOS telah dikirimkan ke Guru Pembimbing dan Admin Sekolah untuk penanganan segera.'
            : 'Laporan kendala Anda berhasil dikirimkan ke Guru Pembimbing.';

        return back()->with('success', $msg);
    }

    public function followupIncident(Request $request, IncidentReport $report, IncidentReportService $incidentService)
    {
        $spkl = $this->getStudentPkl(false);
        if (! $spkl || $report->student_pkl_id !== $spkl->id) {
            abort(403, 'Akses ditolak: Anda bukan pemilik laporan kendala ini.');
        }

        $validated = $request->validate([
            'action_note' => ['required', 'string', 'max:1000'],
            'status' => ['nullable', 'in:resolved'],
        ]);

        $incidentService->addFollowup($report, Auth::user(), $validated['action_note'], $validated['status'] ?? null);

        $msg = ($validated['status'] ?? null) === 'resolved'
            ? 'Laporan darurat SOS telah ditandai selesai. Tetap jaga keselamatan Anda.'
            : 'Update kondisi darurat berhasil dikirimkan ke Guru Pembimbing.';

        return back()->with('success', $msg);
    }
}
