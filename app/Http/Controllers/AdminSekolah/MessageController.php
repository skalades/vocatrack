<?php

namespace App\Http\Controllers\AdminSekolah;

use App\Models\StudentMessage;
use App\Models\StudentPkl;
use App\Models\Teacher;
use App\Services\StudentMessageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MessageController extends BaseAdminSekolahController
{
    public function __construct(
        protected StudentMessageService $messageService
    ) {}

    /**
     * Pusat Pesan Siswa Sekolah: Admin Sekolah dapat membaca seluruh percakapan & ikut membalas.
     */
    public function index(Request $request)
    {
        $schoolId = $this->getSchoolId();
        $filters = $request->only(['search', 'teacher_id', 'template', 'status']);

        $inbox = $this->messageService->getInboxForSchool($schoolId, $filters);
        $threads = $inbox['threads'];
        $stats = $inbox['stats'];

        $teachers = Teacher::whereHas('user', fn ($q) => $q->where('school_id', $schoolId))
            ->with('user:id,name')
            ->get()
            ->sortBy(fn ($t) => strtolower($t->user?->name ?? ''))
            ->values();

        $selectedSpklId = $request->integer('spkl');
        $selectedSpkl = null;
        $isMobileRequest = \App\Services\DeviceService::isAdminMobilePreview()
            || (bool) preg_match('/(android|iphone|ipad|ipod|mobile|phone)/i', $request->userAgent() ?? '');

        if ($selectedSpklId > 0) {
            $selectedSpkl = StudentPkl::where('id', $selectedSpklId)
                ->where('school_id', $schoolId)
                ->with(['student.user', 'student.class', 'company', 'teacher.user'])
                ->first();
        } elseif (!$isMobileRequest && $threads->isNotEmpty()) {
            $selectedSpkl = $threads->first()->spkl;
        }

        $messages = collect();
        if ($selectedSpkl) {
            $this->messageService->markReadByAdmin($selectedSpkl);
            $this->messageService->markBellNotificationsReadForThread(Auth::user(), $selectedSpkl);
            $messages = $this->messageService->getMessagesForStudentPkl($selectedSpkl);

            $threads->setCollection(
                $threads->getCollection()->map(function ($t) use ($selectedSpkl) {
                    if ((int) $t->student_pkl_id === (int) $selectedSpkl->id) {
                        $t->unread_count = 0;
                    }

                    return $t;
                })
            );
            $teacherFilterId = !empty($filters['teacher_id']) ? (int) $filters['teacher_id'] : null;
            $stats['unread_messages'] = $this->messageService->countUnreadForAdmin($schoolId, $teacherFilterId);
        }

        $templates = StudentMessage::TEMPLATES;

        return view('adminsekolah.messages', compact(
            'threads',
            'stats',
            'teachers',
            'selectedSpkl',
            'messages',
            'templates',
            'filters'
        ));
    }

    /**
     * Admin Sekolah membalas percakapan siswa secara langsung.
     */
    public function reply(Request $request, StudentPkl $studentPkl)
    {
        $schoolId = $this->getSchoolId();
        abort_if((int) $studentPkl->school_id !== (int) $schoolId, 403, 'Akses ditolak.');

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
                'notice' => 'Balasan Admin Sekolah berhasil dikirim ke siswa.',
                'message' => (new \App\Events\StudentMessageSent($message))->broadcastWith(),
            ], 201);
        }

        return redirect()
            ->route('adminsekolah.messages', ['spkl' => $studentPkl->id])
            ->with('success', 'Balasan Admin Sekolah berhasil dikirim ke siswa.');
    }

    /**
     * Tandai pesan masuk sebagai sudah dibaca oleh Admin Sekolah (dipanggil real-time saat thread aktif).
     */
    public function markRead(StudentPkl $studentPkl)
    {
        $schoolId = $this->getSchoolId();
        abort_if((int) $studentPkl->school_id !== (int) $schoolId, 403, 'Akses ditolak.');

        $marked = $this->messageService->markReadByAdmin($studentPkl);
        $this->messageService->markBellNotificationsReadForThread(Auth::user(), $studentPkl);

        return response()->json([
            'success' => true,
            'marked' => $marked,
        ]);
    }
}
