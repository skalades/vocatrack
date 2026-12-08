<?php

namespace App\Http\Controllers;

use App\Events\StaffMessageSent;
use App\Events\StudentMessageSent;
use App\Events\StudentMessageSessionClosed;
use App\Models\StudentMessage;
use App\Models\StudentMessageSession;
use App\Models\StudentPkl;
use App\Services\DeviceService;
use App\Services\StaffMessageService;
use App\Services\StudentMessageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class StudentMessageController extends Controller
{
    public function __construct(
        protected StudentMessageService $messageService,
        protected StaffMessageService $staffMessageService
    ) {}

    /**
     * Halaman Kirim Pesan & Riwayat Percakapan Siswa (Mobile-First).
     */
    public function studentIndex(Request $request)
    {
        $student = Auth::user()->student?->load('class.major');
        $spkl = $this->resolveStudentPklForCurrentStudent();

        if (($request->wantsJson() || $request->ajax()) && $request->has('after_id')) {
            if (! $spkl) {
                return response()->json(['messages' => []]);
            }

            $afterId = max(0, $request->integer('after_id'));
            $syncSessionId = $request->integer('session');
            $syncSession = $syncSessionId > 0
                ? StudentMessageSession::where('id', $syncSessionId)->where('student_pkl_id', $spkl->id)->first()
                : $this->messageService->getActiveSession($spkl);

            $newer = $this->messageService->getMessagesForStudentPkl($spkl, 50, $syncSession)
                ->filter(fn (StudentMessage $m) => (int) $m->id > $afterId)
                ->values();

            return response()->json([
                'messages' => $newer->map(fn (StudentMessage $m) => (new StudentMessageSent($m))->broadcastWith())->all(),
                'session_status' => $syncSession?->status,
            ]);
        }

        $messages = collect();
        $sessions = collect();
        $activeSession = null;
        $selectedSession = null;

        if ($spkl) {
            $spkl->loadMissing(['teacher.user', 'company']);
            $this->messageService->markReadByStudent($spkl);
            $this->messageService->markBellNotificationsReadForThread(Auth::user(), $spkl);

            $sessions = $this->messageService->getSessionsForStudentPkl($spkl);
            $activeSession = $sessions->firstWhere('status', StudentMessageSession::STATUS_OPEN);
            $requestedSessionId = $request->integer('session');
            $isStartingNew = $request->boolean('new') && ! $activeSession;

            if ($requestedSessionId > 0) {
                $selectedSession = $sessions->firstWhere('id', $requestedSessionId);
            } elseif (! $isStartingNew && $activeSession) {
                $selectedSession = $activeSession;
            }

            if ($selectedSession) {
                $messages = $this->messageService->getMessagesForStudentPkl($spkl, 100, $selectedSession);
            }
        }

        $templates = StudentMessage::TEMPLATES;

        return view('student.messages', compact(
            'student',
            'spkl',
            'messages',
            'templates',
            'sessions',
            'activeSession',
            'selectedSession'
        ));
    }

    /**
     * Simpan pesan baru dari siswa ke Guru Pembimbing (dan dapat dibaca/dibalas Admin Sekolah).
     */
    public function studentStore(Request $request)
    {
        $spkl = $this->resolveStudentPklForCurrentStudent();
        if (! $spkl) {
            $errMsg = 'Anda belum memiliki penugasan PKL aktif sehingga belum dapat mengirim pesan.';
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $errMsg,
                ], 422);
            }

            return back()->with('error', $errMsg);
        }

        $validated = $request->validate([
            'template_key' => ['nullable', 'string', Rule::in(StudentMessage::templateKeys())],
            'subject' => ['nullable', 'string', 'max:140'],
            'session_id' => ['nullable', 'integer'],
            'body' => ['required', 'string', 'min:3', 'max:2000'],
            'attachment' => ['nullable', 'file', 'image', 'mimes:jpeg,jpg,png,webp,gif', 'max:5120'],
        ], [
            'subject.max' => 'Topik singkat maksimal 140 karakter.',
            'body.required' => 'Isi pesan tidak boleh kosong.',
            'body.min' => 'Pesan minimal terdiri dari 3 karakter.',
            'body.max' => 'Pesan maksimal 2000 karakter.',
            'attachment.image' => 'Lampiran harus berupa berkas gambar (JPG, PNG, WebP).',
            'attachment.mimes' => 'Format lampiran harus JPG, PNG, WebP, atau GIF.',
            'attachment.max' => 'Ukuran lampiran maksimal 5 MB.',
        ]);

        $targetSession = null;
        if (! empty($validated['session_id'])) {
            $targetSession = StudentMessageSession::where('id', (int) $validated['session_id'])
                ->where('student_pkl_id', $spkl->id)
                ->first();

            abort_unless($targetSession, 403, 'Sesi percakapan tidak valid.');
        }

        $hadActiveSession = $this->messageService->getActiveSession($spkl) !== null;

        $message = $this->messageService->sendMessage(
            $spkl,
            Auth::user(),
            $validated['body'],
            $validated['template_key'] ?? null,
            $request->file('attachment'),
            $validated['subject'] ?? null,
            $targetSession
        );

        $flashMessage = $spkl->teacher_id
            ? 'Pesan Anda berhasil terkirim ke Guru Pembimbing.'
            : 'Pesan Anda berhasil terkirim ke Admin Sekolah.';

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'notice' => $flashMessage,
                'is_new_session' => ! $hadActiveSession,
                'session_id' => $message->session_id ? (int) $message->session_id : null,
                'redirect_url' => route('student.messages'),
                'message' => (new StudentMessageSent($message))->broadcastWith(),
            ], 201);
        }

        return redirect()->route('student.messages')->with('success', $flashMessage);
    }

    /**
     * Siswa menutup sesi percakapan ketika keluhan/pertanyaan sudah terselesaikan.
     */
    public function studentCloseSession(Request $request, StudentMessageSession $session)
    {
        $spkl = $this->resolveStudentPklForCurrentStudent();
        abort_unless(
            $spkl && (int) $session->student_pkl_id === (int) $spkl->id,
            403,
            'Anda tidak berwenang menutup sesi percakapan ini.'
        );

        $closed = $this->messageService->closeSession($session, Auth::user());

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'notice' => 'Sesi percakapan telah ditutup.',
                'redirect_url' => route('student.messages', ['session' => $closed->id]),
                'session' => (new StudentMessageSessionClosed($closed))->broadcastWith(),
            ]);
        }

        return redirect()
            ->route('student.messages', ['session' => $closed->id])
            ->with('success', 'Sesi percakapan telah ditutup. Anda dapat memulai topik baru kapan saja.');
    }

    /**
     * Halaman Inbox Pesan untuk Guru Pembimbing:
     * - Tab "siswa": pesan 2-arah siswa bimbingan
     * - Tab "admin": pesan privat 2-arah dengan Admin Sekolah (tidak terlihat siswa)
     */
    public function guruIndex(Request $request)
    {
        $teacher = Auth::user()->teacher;
        abort_unless($teacher, 403, 'Akun guru tidak ditemukan.');

        $activeTab = $request->query('tab') === 'admin' ? 'admin' : 'siswa';
        $filters = $request->only(['search', 'template', 'status']);

        if (($request->wantsJson() || $request->ajax()) && $request->has('after_id')) {
            $afterId = max(0, $request->integer('after_id'));

            if ($activeTab === 'admin') {
                $newer = $this->staffMessageService->getMessagesForTeacher($teacher, 50)
                    ->filter(fn ($m) => (int) $m->id > $afterId)
                    ->values();

                return response()->json([
                    'messages' => $newer->map(fn ($m) => (new StaffMessageSent($m))->broadcastWith())->all(),
                ]);
            }

            $spklId = $request->integer('spkl');
            $spkl = $spklId > 0
                ? StudentPkl::where('id', $spklId)->where('teacher_id', $teacher->id)->first()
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

        $studentUnreadTotal = $this->messageService->countUnreadForTeacher($teacher);
        $adminUnreadTotal = $this->staffMessageService->countUnreadForTeacher($teacher);

        if ($activeTab === 'admin') {
            $this->staffMessageService->markReadByTeacher($teacher);
            $this->staffMessageService->markBellNotificationsReadForTeacher(Auth::user(), $teacher);
            $staffMessages = $this->staffMessageService->getMessagesForTeacher($teacher);
            $adminUnreadTotal = $this->staffMessageService->countUnreadForTeacher($teacher);

            return view('teacher.messages', [
                'activeTab' => 'admin',
                'teacher' => $teacher->loadMissing('user:id,name,school_id'),
                'threads' => collect(),
                'stats' => [
                    'total_threads' => 1,
                    'unread_messages' => $adminUnreadTotal,
                    'waiting_reply' => 0,
                    'total_messages' => $staffMessages->count(),
                ],
                'selectedSpkl' => null,
                'sessions' => collect(),
                'selectedSession' => null,
                'messages' => collect(),
                'staffMessages' => $staffMessages,
                'templates' => StudentMessage::TEMPLATES,
                'assignedSpkls' => collect(),
                'filters' => $filters,
                'studentUnreadTotal' => $studentUnreadTotal,
                'adminUnreadTotal' => $adminUnreadTotal,
            ]);
        }

        $inbox = $this->messageService->getInboxForTeacher($teacher, $filters);
        $threads = $inbox['threads'];
        $stats = $inbox['stats'];

        $assignedSpkls = StudentPkl::where('teacher_id', $teacher->id)
            ->whereNotIn('status', ['withdrawn', 'canceled'])
            ->with(['student.user:id,name', 'student.class:id,name', 'company:id,name'])
            ->latest('id')
            ->get();

        $selectedSpklId = $request->integer('spkl');
        $selectedSpkl = null;
        $isMobileView = DeviceService::isTeacherMobile();

        if ($selectedSpklId > 0) {
            $selectedSpkl = StudentPkl::where('id', $selectedSpklId)
                ->where('teacher_id', $teacher->id)
                ->with(['student.user', 'student.class', 'company', 'teacher.user'])
                ->first();
        } elseif (! $isMobileView && $threads->isNotEmpty()) {
            $selectedSpkl = $threads->first()->spkl;
        }

        $messages = collect();
        $sessions = collect();
        $selectedSession = null;
        if ($selectedSpkl) {
            $this->messageService->markReadByTeacher($selectedSpkl);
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
            $stats['unread_messages'] = $this->messageService->countUnreadForTeacher($teacher);
            $studentUnreadTotal = $stats['unread_messages'];
        }

        return view('teacher.messages', [
            'activeTab' => 'siswa',
            'teacher' => $teacher->loadMissing('user:id,name,school_id'),
            'threads' => $threads,
            'stats' => $stats,
            'selectedSpkl' => $selectedSpkl,
            'sessions' => $sessions,
            'selectedSession' => $selectedSession,
            'messages' => $messages,
            'staffMessages' => collect(),
            'templates' => StudentMessage::TEMPLATES,
            'assignedSpkls' => $assignedSpkls,
            'filters' => $filters,
            'studentUnreadTotal' => $studentUnreadTotal,
            'adminUnreadTotal' => $adminUnreadTotal,
        ]);
    }

    /**
     * Balasan Guru Pembimbing pada percakapan siswa bimbingannya.
     */
    public function guruReply(Request $request, StudentPkl $studentPkl)
    {
        $teacher = Auth::user()->teacher;
        abort_unless(
            $teacher && (int) $studentPkl->teacher_id === (int) $teacher->id && (int) $studentPkl->school_id === (int) Auth::user()->school_id,
            403,
            'Anda tidak berwenang membalas pesan siswa ini.'
        );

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
                'notice' => 'Balasan berhasil dikirim ke siswa.',
                'is_new_session' => ! $hadActiveSession,
                'session_id' => $message->session_id ? (int) $message->session_id : null,
                'redirect_url' => route('guru.messages', ['spkl' => $studentPkl->id]),
                'message' => (new StudentMessageSent($message))->broadcastWith(),
            ], 201);
        }

        return redirect()
            ->route('guru.messages', ['spkl' => $studentPkl->id])
            ->with('success', 'Balasan berhasil dikirim ke siswa.');
    }

    /**
     * Guru Pembimbing menandai sesi percakapan siswa sebagai selesai / ditutup.
     */
    public function guruCloseSession(Request $request, StudentMessageSession $session)
    {
        $teacher = Auth::user()->teacher;
        $session->loadMissing('studentPkl');
        abort_unless(
            $teacher
                && $session->studentPkl
                && (int) $session->studentPkl->teacher_id === (int) $teacher->id
                && (int) $session->school_id === (int) Auth::user()->school_id,
            403,
            'Anda tidak berwenang menutup sesi percakapan siswa ini.'
        );

        $closed = $this->messageService->closeSession($session, Auth::user());

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'notice' => 'Sesi percakapan berhasil ditandai selesai.',
                'redirect_url' => route('guru.messages', ['spkl' => $closed->student_pkl_id, 'session' => $closed->id]),
                'session' => (new StudentMessageSessionClosed($closed))->broadcastWith(),
            ]);
        }

        return redirect()
            ->route('guru.messages', ['spkl' => $closed->student_pkl_id, 'session' => $closed->id])
            ->with('success', 'Sesi percakapan siswa berhasil ditandai selesai.');
    }

    /**
     * Guru Pembimbing mengirim / membalas pesan privat ke Admin Sekolah.
     */
    public function guruReplyAdmin(Request $request)
    {
        $teacher = Auth::user()->teacher;
        abort_unless($teacher, 403, 'Akun guru tidak ditemukan.');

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
                'notice' => 'Pesan berhasil dikirim ke Admin Sekolah.',
                'message' => (new StaffMessageSent($message))->broadcastWith(),
            ], 201);
        }

        return redirect()
            ->route('guru.messages', ['tab' => 'admin'])
            ->with('success', 'Pesan berhasil dikirim ke Admin Sekolah.');
    }

    /**
     * Tandai pesan dari Admin Sekolah sebagai sudah dibaca oleh Guru Pembimbing.
     */
    public function guruMarkReadAdmin()
    {
        $teacher = Auth::user()->teacher;
        abort_unless($teacher, 403, 'Akun guru tidak ditemukan.');

        $marked = $this->staffMessageService->markReadByTeacher($teacher);
        $this->staffMessageService->markBellNotificationsReadForTeacher(Auth::user(), $teacher);
        $studentUnread = $this->messageService->countUnreadForTeacher($teacher);
        $staffUnread = $this->staffMessageService->countUnreadForTeacher($teacher);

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
     * Tandai pesan masuk sebagai sudah dibaca oleh siswa.
     */
    public function studentMarkRead()
    {
        $spkl = $this->resolveStudentPklForCurrentStudent();
        if (! $spkl) {
            return response()->json(['success' => true, 'marked' => 0]);
        }

        $marked = $this->messageService->markReadByStudent($spkl);
        $this->messageService->markBellNotificationsReadForThread(Auth::user(), $spkl);
        $unread = $this->messageService->countUnreadForStudent($spkl);

        return response()->json([
            'success' => true,
            'marked' => $marked,
            'unread_total' => $unread,
            'bell_unread' => Auth::user()->unreadNotifications()->count(),
        ]);
    }

    /**
     * Tandai pesan masuk siswa sebagai sudah dibaca oleh guru pembimbing.
     */
    public function guruMarkRead(StudentPkl $studentPkl)
    {
        $teacher = Auth::user()->teacher;
        abort_unless(
            $teacher && (int) $studentPkl->teacher_id === (int) $teacher->id && (int) $studentPkl->school_id === (int) Auth::user()->school_id,
            403,
            'Anda tidak berwenang mengakses percakapan siswa ini.'
        );

        $marked = $this->messageService->markReadByTeacher($studentPkl);
        $this->messageService->markBellNotificationsReadForThread(Auth::user(), $studentPkl);
        $studentUnread = $this->messageService->countUnreadForTeacher($teacher);
        $staffUnread = $this->staffMessageService->countUnreadForTeacher($teacher);

        return response()->json([
            'success' => true,
            'marked' => $marked,
            'unread_total' => $studentUnread + $staffUnread,
            'student_unread' => $studentUnread,
            'staff_unread' => $staffUnread,
            'bell_unread' => Auth::user()->unreadNotifications()->count(),
        ]);
    }

    protected function resolveStudentPklForCurrentStudent(): ?StudentPkl
    {
        $student = Auth::user()->student;
        if (! $student) {
            return null;
        }

        return $student->resolveActivePkl()
            ?? $student->studentPkls()->latest('id')->first();
    }
}
