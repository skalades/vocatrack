<?php

namespace App\Http\Controllers\AdminSekolah;

use App\Events\StaffMessageSent;
use App\Events\StudentMessageSent;
use App\Events\StudentMessageSessionClosed;
use App\Models\StaffMessage;
use App\Models\StudentMessage;
use App\Models\StudentMessageSession;
use App\Models\StudentPkl;
use App\Models\Teacher;
use App\Services\DeviceService;
use App\Services\StaffMessageService;
use App\Services\StudentMessageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MessageController extends BaseAdminSekolahController
{
    public function __construct(
        protected StudentMessageService $messageService,
        protected StaffMessageService $staffMessageService
    ) {}

    /**
     * Pusat Pesan Sekolah:
     * - Tab "siswa": baca seluruh percakapan siswa & guru, balas, atau hapus pesan.
     * - Tab "guru": chat privat 2-arah Admin Sekolah <-> Guru Pembimbing (tidak terlihat siswa).
     */
    public function index(Request $request)
    {
        $schoolId = $this->getSchoolId();
        $activeTab = $request->query('tab') === 'guru' ? 'guru' : 'siswa';
        $filters = $request->only(['search', 'teacher_id', 'template', 'status']);

        if (($request->wantsJson() || $request->ajax()) && $request->has('after_id')) {
            $afterId = max(0, $request->integer('after_id'));

            if ($activeTab === 'guru') {
                $teacherId = $request->integer('teacher');
                $selectedTeacher = $teacherId > 0
                    ? Teacher::where('id', $teacherId)
                        ->whereHas('user', fn ($q) => $q->where('school_id', $schoolId))
                        ->first()
                    : null;

                if (! $selectedTeacher) {
                    return response()->json(['messages' => []]);
                }

                $newer = $this->staffMessageService->getMessagesForTeacher($selectedTeacher, 50)
                    ->filter(fn (StaffMessage $m) => (int) $m->id > $afterId)
                    ->values();

                return response()->json([
                    'messages' => $newer->map(fn (StaffMessage $m) => (new StaffMessageSent($m))->broadcastWith())->all(),
                ]);
            }

            $spklId = $request->integer('spkl');
            $spkl = $spklId > 0
                ? StudentPkl::where('id', $spklId)->where('school_id', $schoolId)->first()
                : null;

            if (! $spkl) {
                return response()->json(['messages' => []]);
            }

            $syncSessionId = $request->integer('session');
            $syncSession = $syncSessionId > 0
                ? StudentMessageSession::where('id', $syncSessionId)->where('student_pkl_id', $spkl->id)->first()
                : null;

            $newer = $this->messageService->getMessagesForStudentPkl($spkl, 50, $syncSession)
                ->filter(fn (StudentMessage $m) => (int) $m->id > $afterId)
                ->values();

            return response()->json([
                'messages' => $newer->map(fn (StudentMessage $m) => (new StudentMessageSent($m))->broadcastWith())->all(),
                'session_status' => $syncSession?->status,
            ]);
        }

        $isMobileRequest = DeviceService::isAdminMobilePreview()
            || (bool) preg_match('/(android|iphone|ipad|ipod|mobile|phone)/i', $request->userAgent() ?? '');
        $forceListView = $request->query('view') === 'list';

        $teachers = Teacher::whereHas('user', fn ($q) => $q->where('school_id', $schoolId))
            ->with('user:id,name,email')
            ->get()
            ->sortBy(fn ($t) => strtolower($t->user?->name ?? ''))
            ->values();

        // Hitung unread badge untuk kedua tab
        $studentUnreadTotal = $this->messageService->countUnreadForAdmin($schoolId);
        $staffUnreadTotal = $this->staffMessageService->countUnreadForAdmin($schoolId);

        if ($activeTab === 'guru') {
            $staffInbox = $this->staffMessageService->getInboxForSchool($schoolId, $filters);
            $staffThreads = $staffInbox['threads'];
            $stats = $staffInbox['stats'];

            $selectedTeacherId = $request->integer('teacher');
            $selectedTeacher = null;

            if ($selectedTeacherId > 0) {
                $selectedTeacher = Teacher::where('id', $selectedTeacherId)
                    ->whereHas('user', fn ($q) => $q->where('school_id', $schoolId))
                    ->with('user:id,name,email,role,school_id,is_active')
                    ->first();
            } elseif (! $isMobileRequest && ! $forceListView && $staffThreads->isNotEmpty()) {
                $selectedTeacher = $staffThreads->first()->teacher;
            }

            $staffMessages = collect();
            if ($selectedTeacher) {
                $this->staffMessageService->markReadByAdmin($selectedTeacher);
                $this->staffMessageService->markBellNotificationsReadForTeacher(Auth::user(), $selectedTeacher);
                $staffMessages = $this->staffMessageService->getMessagesForTeacher($selectedTeacher);

                $staffThreads = $staffThreads->map(function ($item) use ($selectedTeacher) {
                    if ((int) $item->teacher_id === (int) $selectedTeacher->id) {
                        $item->unread_count = 0;
                    }

                    return $item;
                });
                $staffUnreadTotal = $this->staffMessageService->countUnreadForAdmin($schoolId);
                $stats['unread_messages'] = $staffUnreadTotal;
            }

            return view('adminsekolah.messages', [
                'activeTab' => 'guru',
                'threads' => collect(),
                'staffThreads' => $staffThreads,
                'stats' => $stats,
                'teachers' => $teachers,
                'selectedSpkl' => null,
                'sessions' => collect(),
                'selectedSession' => null,
                'selectedTeacher' => $selectedTeacher,
                'messages' => collect(),
                'staffMessages' => $staffMessages,
                'templates' => StudentMessage::TEMPLATES,
                'filters' => $filters,
                'studentUnreadTotal' => $studentUnreadTotal,
                'staffUnreadTotal' => $staffUnreadTotal,
            ]);
        }

        // Default tab: "siswa"
        $inbox = $this->messageService->getInboxForSchool($schoolId, $filters);
        $threads = $inbox['threads'];
        $stats = $inbox['stats'];

        $selectedSpklId = $request->integer('spkl');
        $selectedSpkl = null;

        if ($selectedSpklId > 0) {
            $selectedSpkl = StudentPkl::where('id', $selectedSpklId)
                ->where('school_id', $schoolId)
                ->with(['student.user', 'student.class', 'company', 'teacher.user'])
                ->first();
        } elseif (! $isMobileRequest && ! $forceListView && $threads->isNotEmpty()) {
            $selectedSpkl = $threads->first()->spkl;
        }

        $messages = collect();
        $sessions = collect();
        $selectedSession = null;
        if ($selectedSpkl) {
            $this->messageService->markReadByAdmin($selectedSpkl);
            $this->messageService->markBellNotificationsReadForThread(Auth::user(), $selectedSpkl);
            $sessions = $this->messageService->getSessionsForStudentPkl($selectedSpkl);
            $requestedSessionId = $request->integer('session');
            $selectedSession = $requestedSessionId > 0
                ? ($sessions->firstWhere('id', $requestedSessionId) ?? $sessions->first())
                : $sessions->first();
            $messages = $this->messageService->getMessagesForStudentPkl($selectedSpkl, 100, $selectedSession);

            $threads->setCollection(
                $threads->getCollection()->map(function ($t) use ($selectedSpkl) {
                    if ((int) $t->student_pkl_id === (int) $selectedSpkl->id) {
                        $t->unread_count = 0;
                    }

                    return $t;
                })
            );
            $teacherFilterId = ! empty($filters['teacher_id']) ? (int) $filters['teacher_id'] : null;
            $stats['unread_messages'] = $this->messageService->countUnreadForAdmin($schoolId, $teacherFilterId);
            $studentUnreadTotal = $this->messageService->countUnreadForAdmin($schoolId);
        }

        return view('adminsekolah.messages', [
            'activeTab' => 'siswa',
            'threads' => $threads,
            'staffThreads' => collect(),
            'stats' => $stats,
            'teachers' => $teachers,
            'selectedSpkl' => $selectedSpkl,
            'sessions' => $sessions,
            'selectedSession' => $selectedSession,
            'selectedTeacher' => null,
            'messages' => $messages,
            'staffMessages' => collect(),
            'templates' => StudentMessage::TEMPLATES,
            'filters' => $filters,
            'studentUnreadTotal' => $studentUnreadTotal,
            'staffUnreadTotal' => $staffUnreadTotal,
        ]);
    }

    /**
     * Admin Sekolah membalas percakapan siswa secara langsung.
     */
    public function reply(Request $request, StudentPkl $studentPkl)
    {
        $schoolId = $this->getSchoolId();
        abort_if((int) $studentPkl->school_id !== (int) $schoolId, 403, 'Akses ditolak.');

        $validated = $request->validate([
            'session_id' => ['nullable', 'integer'],
            'body' => ['required', 'string', 'min:1', 'max:2000'],
            'attachment' => ['nullable', 'file', 'image', 'mimes:jpeg,jpg,png,webp,gif', 'max:5120'],
        ], [
            'body.required' => 'Isi balasan tidak boleh kosong.',
            'body.max' => 'Balasan maksimal 2000 karakter.',
            'attachment.image' => 'Lampiran harus berupa gambar.',
            'attachment.mimes' => 'Format lampiran harus JPG, PNG, WebP, atau GIF.',
            'attachment.max' => 'Ukuran lampiran maksimal 5 MB.',
        ]);

        $targetSession = null;
        if (! empty($validated['session_id'])) {
            $targetSession = StudentMessageSession::where('id', (int) $validated['session_id'])
                ->where('student_pkl_id', $studentPkl->id)
                ->first();
            abort_unless($targetSession, 403, 'Sesi percakapan tidak valid.');
        }

        $hadActiveSession = $this->messageService->getActiveSession($studentPkl) !== null;

        $message = $this->messageService->sendMessage(
            $studentPkl,
            Auth::user(),
            $validated['body'],
            null,
            $request->file('attachment'),
            null,
            $targetSession
        );

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'notice' => 'Balasan Admin Sekolah berhasil dikirim ke siswa.',
                'is_new_session' => ! $hadActiveSession,
                'session_id' => $message->session_id ? (int) $message->session_id : null,
                'redirect_url' => route('adminsekolah.messages', ['spkl' => $studentPkl->id]),
                'message' => (new StudentMessageSent($message))->broadcastWith(),
            ], 201);
        }

        return redirect()
            ->route('adminsekolah.messages', ['spkl' => $studentPkl->id])
            ->with('success', 'Balasan Admin Sekolah berhasil dikirim ke siswa.');
    }

    /**
     * Admin Sekolah menandai sesi percakapan siswa sebagai selesai / ditutup.
     */
    public function closeSession(Request $request, StudentMessageSession $session)
    {
        $schoolId = $this->getSchoolId();
        abort_if((int) $session->school_id !== (int) $schoolId, 403, 'Akses ditolak.');

        $closed = $this->messageService->closeSession($session, Auth::user());

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'notice' => 'Sesi percakapan berhasil ditandai selesai.',
                'redirect_url' => route('adminsekolah.messages', ['spkl' => $closed->student_pkl_id, 'session' => $closed->id]),
                'session' => (new StudentMessageSessionClosed($closed))->broadcastWith(),
            ]);
        }

        return redirect()
            ->route('adminsekolah.messages', ['spkl' => $closed->student_pkl_id, 'session' => $closed->id])
            ->with('success', 'Sesi percakapan siswa berhasil ditandai selesai.');
    }

    /**
     * Tandai pesan masuk siswa sebagai sudah dibaca oleh Admin Sekolah.
     */
    public function markRead(StudentPkl $studentPkl)
    {
        $schoolId = $this->getSchoolId();
        abort_if((int) $studentPkl->school_id !== (int) $schoolId, 403, 'Akses ditolak.');

        $marked = $this->messageService->markReadByAdmin($studentPkl);
        $this->messageService->markBellNotificationsReadForThread(Auth::user(), $studentPkl);
        $studentUnread = $this->messageService->countUnreadForAdmin($schoolId);
        $staffUnread = $this->staffMessageService->countUnreadForAdmin($schoolId);

        return response()->json([
            'success' => true,
            'marked' => $marked,
            'unread_total' => $studentUnread + $staffUnread,
            'student_unread' => $studentUnread,
            'staff_unread' => $staffUnread,
            'bell_unread' => Auth::user()->unreadNotifications()->count(),
        ]);
    }

    /**
     * Hapus 1 pesan pada percakapan siswa (KHUSUS Admin Sekolah).
     */
    public function destroyStudentMessage(Request $request, StudentMessage $studentMessage)
    {
        $schoolId = $this->getSchoolId();
        abort_if((int) $studentMessage->school_id !== (int) $schoolId, 403, 'Akses ditolak.');

        $spklId = (int) $studentMessage->student_pkl_id;
        $messageId = (int) $studentMessage->id;

        $this->messageService->deleteMessage($studentMessage, Auth::user());

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'scope' => 'student',
                'message_id' => $messageId,
                'notice' => 'Pesan berhasil dihapus.',
            ]);
        }

        return redirect()
            ->route('adminsekolah.messages', ['spkl' => $spklId])
            ->with('success', 'Pesan berhasil dihapus.');
    }

    /**
     * Admin Sekolah mengirim pesan privat langsung ke Guru Pembimbing.
     */
    public function replyTeacher(Request $request, Teacher $teacher)
    {
        $schoolId = $this->getSchoolId();
        $teacher->loadMissing('user:id,school_id,name');
        abort_if((int) ($teacher->user?->school_id ?? 0) !== (int) $schoolId, 403, 'Akses ditolak.');

        $validated = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:2000'],
            'attachment' => ['nullable', 'file', 'image', 'mimes:jpeg,jpg,png,webp,gif', 'max:5120'],
        ], [
            'body.required' => 'Isi pesan tidak boleh kosong.',
            'body.max' => 'Pesan maksimal 2000 karakter.',
            'attachment.image' => 'Lampiran harus berupa gambar.',
            'attachment.mimes' => 'Format lampiran harus JPG, PNG, WebP, atau GIF.',
            'attachment.max' => 'Ukuran lampiran maksimal 5 MB.',
        ]);

        $message = $this->staffMessageService->sendMessage(
            $teacher,
            Auth::user(),
            $validated['body'],
            $request->file('attachment')
        );

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'notice' => 'Pesan berhasil dikirim ke Guru Pembimbing.',
                'message' => (new StaffMessageSent($message))->broadcastWith(),
            ], 201);
        }

        return redirect()
            ->route('adminsekolah.messages', ['tab' => 'guru', 'teacher' => $teacher->id])
            ->with('success', 'Pesan berhasil dikirim ke Guru Pembimbing.');
    }

    /**
     * Tandai pesan dari Guru Pembimbing sebagai sudah dibaca oleh Admin Sekolah.
     */
    public function markReadTeacher(Teacher $teacher)
    {
        $schoolId = $this->getSchoolId();
        $teacher->loadMissing('user:id,school_id');
        abort_if((int) ($teacher->user?->school_id ?? 0) !== (int) $schoolId, 403, 'Akses ditolak.');

        $marked = $this->staffMessageService->markReadByAdmin($teacher);
        $this->staffMessageService->markBellNotificationsReadForTeacher(Auth::user(), $teacher);
        $studentUnread = $this->messageService->countUnreadForAdmin($schoolId);
        $staffUnread = $this->staffMessageService->countUnreadForAdmin($schoolId);

        return response()->json([
            'success' => true,
            'marked' => $marked,
            'unread_total' => $studentUnread + $staffUnread,
            'student_unread' => $studentUnread,
            'staff_unread' => $staffUnread,
            'bell_unread' => Auth::user()->unreadNotifications()->count(),
        ]);
    }

    /**
     * Hapus 1 pesan pada percakapan privat Admin Sekolah <-> Guru Pembimbing (KHUSUS Admin Sekolah).
     */
    public function destroyStaffMessage(Request $request, StaffMessage $staffMessage)
    {
        $schoolId = $this->getSchoolId();
        abort_if((int) $staffMessage->school_id !== (int) $schoolId, 403, 'Akses ditolak.');

        $teacherId = (int) $staffMessage->teacher_id;
        $messageId = (int) $staffMessage->id;

        $this->staffMessageService->deleteMessage($staffMessage, Auth::user());

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'scope' => 'staff',
                'message_id' => $messageId,
                'notice' => 'Pesan berhasil dihapus.',
            ]);
        }

        return redirect()
            ->route('adminsekolah.messages', ['tab' => 'guru', 'teacher' => $teacherId])
            ->with('success', 'Pesan berhasil dihapus.');
    }
}
