<?php

namespace App\Http\Controllers\AdminSekolah;

use App\Jobs\RunSchoolFaceCalibrationJob;
use App\Models\Attendance;
use App\Models\FaceCalibrationRun;
use App\Models\School;
use App\Models\StudentFaceProfile;
use App\Models\StudentFaceSample;
use App\Models\StudentPkl;
use App\Services\AuditLogService;
use App\Services\FaceCalibrationService;
use App\Services\FaceRecognitionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class FaceCalibrationController extends BaseAdminSekolahController
{
    public function index(Request $request, FaceRecognitionService $faceService)
    {
        $schoolId = $this->getSchoolId();
        $school = School::findOrFail($schoolId);

        if (! $school->isFaceRecognitionEntitled()) {
            return redirect()->route('adminsekolah.settings')
                ->with('error', 'Fitur AI Face Recognition belum diaktifkan untuk sekolah Anda oleh SuperAdmin.');
        }

        $statusFilter = trim((string) $request->query('status', 'all'));
        $search = trim((string) $request->query('search', ''));

        $totalPlacements = StudentPkl::where('school_id', $schoolId)->count();
        $readyCount = StudentFaceProfile::where('school_id', $schoolId)
            ->where('status', StudentFaceProfile::STATUS_READY)
            ->count();
        $reviewCount = StudentFaceProfile::where('school_id', $schoolId)
            ->where('status', StudentFaceProfile::STATUS_NEEDS_REVIEW)
            ->count();
        $uncalibratedCount = max(0, $totalPlacements - ($readyCount + $reviewCount));

        $totalSamples = StudentFaceSample::where('school_id', $schoolId)->count();
        $includedSamples = StudentFaceSample::where('school_id', $schoolId)
            ->where('is_included', true)
            ->count();

        $baseAttPhotoScope = Attendance::where('school_id', $schoolId)
            ->where(function ($q) {
                $q->whereNull('checkout_notes')
                    ->orWhere('checkout_notes', 'not like', '[SIMULASI]%');
            });

        $checkinPhotosCount = (clone $baseAttPhotoScope)
            ->whereNotNull('checkin_photo_path')
            ->count();
        $checkoutPhotosCount = (clone $baseAttPhotoScope)
            ->whereNotNull('checkout_photo_path')
            ->count();
        $totalAttendancePhotos = $checkinPhotosCount + $checkoutPhotosCount;

        $unanalyzedCheckin = (clone $baseAttPhotoScope)
            ->whereNotNull('checkin_photo_path')
            ->whereNotExists(function ($sub) {
                $sub->selectRaw('1')
                    ->from('student_face_samples as sfs')
                    ->whereColumn('sfs.student_pkl_id', 'attendances.student_pkl_id')
                    ->whereColumn('sfs.photo_path', 'attendances.checkin_photo_path');
            })
            ->count();

        $unanalyzedCheckout = (clone $baseAttPhotoScope)
            ->whereNotNull('checkout_photo_path')
            ->whereNotExists(function ($sub) {
                $sub->selectRaw('1')
                    ->from('student_face_samples as sfs')
                    ->whereColumn('sfs.student_pkl_id', 'attendances.student_pkl_id')
                    ->whereColumn('sfs.photo_path', 'attendances.checkout_photo_path');
            })
            ->count();

        $unanalyzedEstimate = $unanalyzedCheckin + $unanalyzedCheckout;

        // Bersihkan status run lama yang macet (> 30 menit) agar UI tidak tertahan di status running
        FaceCalibrationRun::where('school_id', $schoolId)
            ->whereIn('status', [FaceCalibrationRun::STATUS_QUEUED, FaceCalibrationRun::STATUS_RUNNING])
            ->where('created_at', '<', now()->subMinutes(30))
            ->update([
                'status' => FaceCalibrationRun::STATUS_FAILED,
                'finished_at' => now(),
                'error_message' => 'Waktu tunggu antrean habis (worker terhenti). Silakan jalankan ulang.',
            ]);

        $latestRun = FaceCalibrationRun::where('school_id', $schoolId)
            ->latest('id')
            ->first();

        $serviceHealth = $faceService->checkHealth();

        $placementsQuery = StudentPkl::where('school_id', $schoolId)
            ->with([
                'student.user',
                'student.class.major',
                'company',
                'faceProfile.anchorSample',
            ])
            ->withCount([
                'faceSamples as total_samples_count',
                'faceSamples as active_samples_count' => fn ($q) => $q->where('is_included', true),
                'faceSamples as outlier_samples_count' => fn ($q) => $q->where('excluded_reason', StudentFaceSample::REASON_OUTLIER),
            ]);

        if ($statusFilter === 'ready') {
            $placementsQuery->whereHas('faceProfile', fn ($q) => $q->where('status', StudentFaceProfile::STATUS_READY));
        } elseif ($statusFilter === 'needs_review') {
            $placementsQuery->whereHas('faceProfile', fn ($q) => $q->where('status', StudentFaceProfile::STATUS_NEEDS_REVIEW));
        } elseif ($statusFilter === 'uncalibrated') {
            $placementsQuery->where(function ($q) {
                $q->whereDoesntHave('faceProfile')
                    ->orWhereHas('faceProfile', fn ($pq) => $pq->whereIn('status', [
                        StudentFaceProfile::STATUS_UNCALIBRATED,
                        StudentFaceProfile::STATUS_NO_VALID_SAMPLE,
                    ]));
            });
        }

        if ($search !== '') {
            $placementsQuery->where(function ($q) use ($search) {
                $q->whereHas('student.user', fn ($uq) => $uq->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('student', fn ($sq) => $sq->where('nisn', 'like', "%{$search}%"))
                    ->orWhereHas('student.class', fn ($cq) => $cq->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('company', fn ($dq) => $dq->where('name', 'like', "%{$search}%"));
            });
        }

        $placements = $placementsQuery
            ->orderByDesc('total_samples_count')
            ->orderByDesc('active_samples_count')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('adminsekolah.face-calibration', compact(
            'school',
            'placements',
            'statusFilter',
            'search',
            'totalPlacements',
            'readyCount',
            'reviewCount',
            'uncalibratedCount',
            'totalSamples',
            'includedSamples',
            'totalAttendancePhotos',
            'unanalyzedEstimate',
            'latestRun',
            'serviceHealth'
        ));
    }

    public function startRun(Request $request, FaceCalibrationService $calibrationService)
    {
        $schoolId = $this->getSchoolId();
        $school = School::findOrFail($schoolId);
        abort_unless($school->isFaceRecognitionEntitled(), 403, 'Fitur Face Recognition belum diaktifkan oleh SuperAdmin.');

        $validated = $request->validate([
            'run_type' => [
                'required',
                'string',
                'in:'.implode(',', [
                    FaceCalibrationRun::TYPE_ANALYZE_NEW,
                    FaceCalibrationRun::TYPE_RECALCULATE,
                    FaceCalibrationRun::TYPE_FULL_RESCAN,
                ]),
            ],
        ]);

        FaceCalibrationRun::where('school_id', $schoolId)
            ->whereIn('status', [FaceCalibrationRun::STATUS_QUEUED, FaceCalibrationRun::STATUS_RUNNING])
            ->where('created_at', '<', now()->subMinutes(30))
            ->update([
                'status' => FaceCalibrationRun::STATUS_FAILED,
                'finished_at' => now(),
                'error_message' => 'Waktu tunggu antrean habis (worker terhenti). Silakan jalankan ulang.',
            ]);

        $activeRun = FaceCalibrationRun::where('school_id', $schoolId)
            ->whereIn('status', [FaceCalibrationRun::STATUS_QUEUED, FaceCalibrationRun::STATUS_RUNNING])
            ->first();

        if ($activeRun) {
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Proses analisis wajah masih sedang berlangsung. Mohon tunggu hingga selesai.',
                    'run_id' => $activeRun->id,
                ], 409);
            }

            return back()->with('error', 'Proses analisis wajah masih sedang berlangsung. Mohon tunggu hingga selesai.');
        }

        $runType = $validated['run_type'];

        $run = FaceCalibrationRun::create([
            'school_id' => $schoolId,
            'triggered_by' => Auth::id(),
            'run_type' => $runType,
            'status' => FaceCalibrationRun::STATUS_QUEUED,
        ]);

        AuditLogService::log(
            'face_calibration_started',
            'face_recognition',
            "Memulai proses kalibrasi wajah ({$run->run_type_label}).",
            $school
        );

        if ($runType === FaceCalibrationRun::TYPE_RECALCULATE) {
            // Kalkulasi ulang vektor di database tidak memanggil AI gambar — eksekusi langsung dalam hitungan milidetik.
            $calibrationService->executeCalibrationRun($run);
            $run->refresh();

            $msg = "Kalkulasi ulang seluruh sampel selesai! {$run->ready_students} profil siswa siap, {$run->flagged_students} siswa terdeteksi perlu review anomali.";
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $msg,
                    'run' => $this->serializeRun($run),
                ]);
            }

            return back()->with('success', $msg);
        }

        RunSchoolFaceCalibrationJob::dispatch($run->id);

        $msg = 'Proses analisis foto presensi (Hari 1 s.d. Hari Ini) telah dijadwalkan di antrean latar belakang.';
        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'run' => $this->serializeRun($run->fresh()),
            ]);
        }

        return back()->with('success', $msg);
    }

    public function runStatus(FaceCalibrationRun $run)
    {
        $schoolId = $this->getSchoolId();
        abort_unless((int) $run->school_id === $schoolId, 403);

        return response()->json([
            'success' => true,
            'run' => $this->serializeRun($run),
        ]);
    }

    public function studentSamples(StudentPkl $studentPkl)
    {
        $schoolId = $this->getSchoolId();
        abort_unless((int) $studentPkl->school_id === $schoolId, 403);

        $school = School::findOrFail($schoolId);
        abort_unless($school->isFaceRecognitionEntitled(), 403);

        $studentPkl->load(['student.user', 'student.class', 'company', 'faceProfile']);
        $profile = $studentPkl->faceProfile;

        $samples = StudentFaceSample::where('school_id', $schoolId)
            ->where('student_pkl_id', $studentPkl->id)
            ->orderByDesc('captured_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (StudentFaceSample $s) => [
                'id' => $s->id,
                'photo_url' => $s->photo_url,
                'photo_source' => $s->photo_source,
                'captured_date' => $s->captured_date?->format('d M Y') ?? '-',
                'face_count' => $s->face_count,
                'quality_score' => round((float) $s->quality_score, 1),
                'similarity_to_centroid' => $s->similarity_to_centroid !== null ? round((float) $s->similarity_to_centroid, 1) : null,
                'is_included' => (bool) $s->is_included,
                'is_anchor' => (bool) $s->is_anchor,
                'excluded_reason' => $s->excluded_reason,
                'excluded_reason_label' => $s->excluded_reason_label,
                'has_valid_vector' => is_array($s->embedding) && count($s->embedding) >= 64 && $s->face_count === 1,
            ]);

        return response()->json([
            'success' => true,
            'student' => [
                'spkl_id' => $studentPkl->id,
                'name' => $studentPkl->student?->user?->name ?? 'Siswa',
                'nisn' => $studentPkl->student?->nisn ?? '-',
                'class_name' => $studentPkl->student?->class?->name ?? '-',
                'company_name' => $studentPkl->company?->name ?? '-',
            ],
            'profile' => [
                'status' => $profile?->status ?? StudentFaceProfile::STATUS_UNCALIBRATED,
                'status_label' => $profile?->status_label ?? 'Belum Dikalibrasi',
                'samples_count' => $profile?->samples_count ?? 0,
                'outliers_count' => $profile?->outliers_count ?? 0,
                'consistency_score' => $profile?->consistency_score,
                'anchor_sample_id' => $profile?->anchor_sample_id,
                'last_calibrated_at' => $profile?->last_calibrated_at?->format('d M Y H:i'),
            ],
            'samples' => $samples,
        ]);
    }

    public function toggleSampleInclusion(Request $request, StudentFaceSample $sample, FaceCalibrationService $calibrationService)
    {
        $schoolId = $this->getSchoolId();
        abort_unless((int) $sample->school_id === $schoolId, 403);

        $school = School::findOrFail($schoolId);
        abort_unless($school->isFaceRecognitionEntitled(), 403);

        $action = $request->input('action'); // exclude | include
        if ($action === 'exclude' || ($action === null && $sample->excluded_reason !== StudentFaceSample::REASON_EXCLUDED_BY_ADMIN)) {
            $sample->update([
                'is_included' => false,
                'is_anchor' => false,
                'excluded_reason' => StudentFaceSample::REASON_EXCLUDED_BY_ADMIN,
            ]);
            $msg = 'Sampel foto berhasil dikecualikan dari perhitungan profil wajah siswa.';
        } else {
            $sample->update([
                'excluded_reason' => null,
            ]);
            $msg = 'Sampel foto disertakan kembali ke evaluasi kalibrasi profil wajah siswa.';
        }

        $spkl = StudentPkl::findOrFail($sample->student_pkl_id);
        $profile = $calibrationService->recalculateStudentProfile($spkl);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'profile_status' => $profile->status,
            ]);
        }

        return back()->with('success', $msg);
    }

    public function setAnchorSample(Request $request, StudentFaceSample $sample, FaceCalibrationService $calibrationService)
    {
        $schoolId = $this->getSchoolId();
        abort_unless((int) $sample->school_id === $schoolId, 403);

        $school = School::findOrFail($schoolId);
        abort_unless($school->isFaceRecognitionEntitled(), 403);

        if ($sample->face_count !== 1 || ! is_array($sample->embedding) || count($sample->embedding) < 64) {
            $errMsg = 'Hanya foto dengan tepat 1 wajah valid yang dapat dijadikan foto referensi utama (Anchor).';
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $errMsg], 422);
            }

            return back()->with('error', $errMsg);
        }

        $makeAnchor = ! $sample->is_anchor;

        StudentFaceSample::where('school_id', $schoolId)
            ->where('student_pkl_id', $sample->student_pkl_id)
            ->update(['is_anchor' => false]);

        if ($makeAnchor) {
            $sample->update([
                'is_anchor' => true,
                'excluded_reason' => null,
                'is_included' => true,
            ]);
        }

        $spkl = StudentPkl::findOrFail($sample->student_pkl_id);
        $calibrationService->recalculateStudentProfile($spkl);

        $msg = $makeAnchor
            ? 'Foto berhasil dikunci sebagai Foto Master (Anchor) siswa dan profil telah dihitung ulang.'
            : 'Kunci Foto Master (Anchor) dilepas; sistem memilih referensi terbaik secara otomatis.';

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => $msg]);
        }

        return back()->with('success', $msg);
    }

    public function recalculateStudent(Request $request, StudentPkl $studentPkl, FaceCalibrationService $calibrationService)
    {
        $schoolId = $this->getSchoolId();
        abort_unless((int) $studentPkl->school_id === $schoolId, 403);

        $school = School::findOrFail($schoolId);
        abort_unless($school->isFaceRecognitionEntitled(), 403);

        if ($request->boolean('scan_new')) {
            $attendances = Attendance::where('school_id', $schoolId)
                ->where('student_pkl_id', $studentPkl->id)
                ->where(function ($q) {
                    $q->whereNull('checkout_notes')
                        ->orWhere('checkout_notes', 'not like', '[SIMULASI]%');
                })
                ->where(function ($q) {
                    $q->whereNotNull('checkin_photo_path')
                        ->orWhereNotNull('checkout_photo_path');
                })
                ->orderBy('date', 'asc')
                ->get();

            $existingPaths = StudentFaceSample::where('student_pkl_id', $studentPkl->id)
                ->pluck('photo_path')
                ->flip();

            foreach ($attendances as $att) {
                $dateStr = $att->date?->toDateString();
                if ($att->checkin_photo_path && ! $existingPaths->has($att->checkin_photo_path)) {
                    $calibrationService->extractAndUpsertSample(
                        $schoolId,
                        $studentPkl->id,
                        $att->id,
                        $att->checkin_photo_path,
                        StudentFaceSample::SOURCE_CHECKIN,
                        $dateStr
                    );
                }
                if ($att->checkout_photo_path && ! $existingPaths->has($att->checkout_photo_path)) {
                    $calibrationService->extractAndUpsertSample(
                        $schoolId,
                        $studentPkl->id,
                        $att->id,
                        $att->checkout_photo_path,
                        StudentFaceSample::SOURCE_CHECKOUT,
                        $dateStr
                    );
                }
            }
        }

        $profile = $calibrationService->recalculateStudentProfile($studentPkl);

        $msg = "Profil wajah siswa berhasil dikalkulasi ulang ({$profile->samples_count} sampel aktif, status: {$profile->status_label}).";
        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'profile_status' => $profile->status,
            ]);
        }

        return back()->with('success', $msg);
    }

    protected function serializeRun(FaceCalibrationRun $run): array
    {
        return [
            'id' => $run->id,
            'run_type' => $run->run_type,
            'run_type_label' => $run->run_type_label,
            'status' => $run->status,
            'progress_percent' => $run->progress_percent,
            'total_photos' => $run->total_photos,
            'processed_photos' => $run->processed_photos,
            'valid_samples' => $run->valid_samples,
            'ready_students' => $run->ready_students,
            'flagged_students' => $run->flagged_students,
            'error_message' => $run->error_message,
            'started_at' => $run->started_at?->format('d M Y H:i:s'),
            'finished_at' => $run->finished_at?->format('d M Y H:i:s'),
        ];
    }
}
