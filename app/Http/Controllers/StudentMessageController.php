<?php

namespace App\Http\Controllers;

use App\Models\StudentMessage;
use App\Models\StudentPkl;
use App\Services\StudentMessageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class StudentMessageController extends Controller
{
    public function __construct(
        protected StudentMessageService $messageService
    ) {}

    /**
     * Halaman Kirim Pesan & Riwayat Percakapan Siswa (Mobile-First).
     */
    public function studentIndex()
    {
        $student = Auth::user()->student?->load('class.major');
        $spkl = $this->resolveStudentPklForCurrentStudent();

        $messages = collect();
        if ($spkl) {
            $spkl->loadMissing(['teacher.user', 'company']);
            $this->messageService->markReadByStudent($spkl);
            $this->messageService->markBellNotificationsReadForThread(Auth::user(), $spkl);
            $messages = $this->messageService->getMessagesForStudentPkl($spkl);
        }

        $templates = StudentMessage::TEMPLATES;

        return view('student.messages', compact('student', 'spkl', 'messages', 'templates'));
    }

    /**
     * Simpan pesan baru dari siswa ke Guru Pembimbing (dan dapat dibaca/dibalas Admin Sekolah).
     */
    public function studentStore(Request $request)
    {
        $spkl = $this->resolveStudentPklForCurrentStudent();
        if (!$spkl) {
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
            'body' => ['required', 'string', 'min:3', 'max:2000'],
            'attachment' => ['nullable', 'file', 'image', 'mimes:jpeg,jpg,png,webp,gif', 'max:5120'],
        ], [
            'body.required' => 'Isi pesan tidak boleh kosong.',
            'body.min' => 'Pesan minimal terdiri dari 3 karakter.',
            'body.max' => 'Pesan maksimal 2000 karakter.',
            'attachment.image' => 'Lampiran harus berupa berkas gambar (JPG, PNG, WebP).',
            'attachment.mimes' => 'Format lampiran harus JPG, PNG, WebP, atau GIF.',
            'attachment.max' => 'Ukuran lampiran maksimal 5 MB.',
        ]);

        $message = $this->messageService->sendMessage(
            $spkl,
            Auth::user(),
            $validated['body'],
            $validated['template_key'] ?? null,
            $request->file('attachment')
        );

        $flashMessage = $spkl->teacher_id
            ? 'Pesan Anda berhasil terkirim ke Guru Pembimbing.'
            : 'Pesan Anda berhasil terkirim ke Admin Sekolah.';

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'notice' => $flashMessage,
                'message' => (new \App\Events\StudentMessageSent($message))->broadcastWith(),
            ], 201);
        }

        return redirect()->route('student.messages')->with('success', $flashMessage);
    }

    /**
     * Halaman Inbox Pesan Siswa untuk Guru Pembimbing.
     */
    public function guruIndex(Request $request)
    {
        $teacher = Auth::user()->teacher;
        abort_unless($teacher, 403, 'Akun guru tidak ditemukan.');

        $filters = $request->only(['search', 'template', 'status']);
        $inbox = $this->messageService->getInboxForTeacher($teacher, $filters);
        $threads = $inbox['threads'];
        $stats = $inbox['stats'];

        // Semua siswa bimbingan aktif/terjadwal agar guru juga bisa memulai percakapan proaktif bila perlu
        $assignedSpkls = StudentPkl::where('teacher_id', $teacher->id)
            ->whereNotIn('status', ['withdrawn', 'canceled'])
            ->with(['student.user:id,name', 'student.class:id,name', 'company:id,name'])
            ->latest('id')
            ->get();

        $selectedSpklId = $request->integer('spkl');
        $selectedSpkl = null;
        $isMobileView = \App\Services\DeviceService::isTeacherMobile();

        if ($selectedSpklId > 0) {
            $selectedSpkl = StudentPkl::where('id', $selectedSpklId)
                ->where('teacher_id', $teacher->id)
                ->with(['student.user', 'student.class', 'company', 'teacher.user'])
                ->first();
        } elseif (!$isMobileView && $threads->isNotEmpty()) {
            // Di desktop split-pane, otomatis pilih thread pertama; di mobile tunggu guru mengetuk thread agar unread tidak hilang diam-diam
            $selectedSpkl = $threads->first()->spkl;
        }

        $messages = collect();
        if ($selectedSpkl) {
            $this->messageService->markReadByTeacher($selectedSpkl);
            $this->messageService->markBellNotificationsReadForThread(Auth::user(), $selectedSpkl);
            $messages = $this->messageService->getMessagesForStudentPkl($selectedSpkl);

            // Segarkan badge unread thread yang baru saja dibuka agar sinkron di sidebar daftar thread
            $threads->setCollection(
                $threads->getCollection()->map(function ($t) use ($selectedSpkl) {
                    if ((int) $t->student_pkl_id === (int) $selectedSpkl->id) {
                        $t->unread_count = 0;
                    }

                    return $t;
                })
            );
            $stats['unread_messages'] = $this->messageService->countUnreadForTeacher($teacher);
        }

        $templates = StudentMessage::TEMPLATES;

        return view('teacher.messages', compact(
            'threads',
            'stats',
            'selectedSpkl',
            'messages',
            'templates',
            'assignedSpkls',
            'filters'
        ));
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
            'body' => ['required', 'string', 'min:1', 'max:2000'],
            'attachment' => ['nullable', 'file', 'image', 'mimes:jpeg,jpg,png,webp,gif', 'max:5120'],
        ], [
            'body.required' => 'Isi balasan tidak boleh kosong.',
            'body.max' => 'Balasan maksimal 2000 karakter.',
            'attachment.image' => 'Lampiran harus berupa gambar.',
            'attachment.mimes' => 'Format lampiran harus JPG, PNG, WebP, atau GIF.',
            'attachment.max' => 'Ukuran lampiran maksimal 5 MB.',
        ]);

        $message = $this->messageService->sendMessage(
            $studentPkl,
            Auth::user(),
            $validated['body'],
            null,
            $request->file('attachment')
        );

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'notice' => 'Balasan berhasil dikirim ke siswa.',
                'message' => (new \App\Events\StudentMessageSent($message))->broadcastWith(),
            ], 201);
        }

        return redirect()
            ->route('guru.messages', ['spkl' => $studentPkl->id])
            ->with('success', 'Balasan berhasil dikirim ke siswa.');
    }

    /**
     * Tandai pesan masuk sebagai sudah dibaca oleh siswa (dipanggil real-time saat pesan diterima di thread aktif).
     */
    public function studentMarkRead()
    {
        $spkl = $this->resolveStudentPklForCurrentStudent();
        if (!$spkl) {
            return response()->json(['success' => true, 'marked' => 0]);
        }

        $marked = $this->messageService->markReadByStudent($spkl);
        $this->messageService->markBellNotificationsReadForThread(Auth::user(), $spkl);

        return response()->json([
            'success' => true,
            'marked' => $marked,
        ]);
    }

    /**
     * Tandai pesan masuk sebagai sudah dibaca oleh guru pembimbing (dipanggil real-time saat pesan diterima di thread aktif).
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

        return response()->json([
            'success' => true,
            'marked' => $marked,
        ]);
    }

    protected function resolveStudentPklForCurrentStudent(): ?StudentPkl
    {
        $student = Auth::user()->student;
        if (!$student) {
            return null;
        }

        return $student->resolveActivePkl()
            ?? $student->studentPkls()->latest('id')->first();
    }
}
