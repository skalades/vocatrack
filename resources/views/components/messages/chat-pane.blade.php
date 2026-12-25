@props([
    'selectedSpkl' => null,
    'sessions' => collect(),
    'selectedSession' => null,
    'messages' => collect(),
    'replyRoute' => null,
    'markReadRoute' => null,
    'closeSessionRoute' => null,
    'sessionSwitchBaseUrl' => null,
    'backUrl' => null,
    'studentProfileUrl' => null,
    'editCompanyUrl' => null,
    'editShiftUrl' => null,
    'viewerRole' => 'guru-pembimbing',
])

@if(!$selectedSpkl)
    <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xs p-10 text-center flex flex-col items-center justify-center min-h-[420px] space-y-3">
        <div class="w-16 h-16 rounded-3xl bg-[#DDF3EC] text-[#0B5E4E] flex items-center justify-center">
            <svg class="w-8 h-8 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/>
            </svg>
        </div>
        <div class="space-y-1 max-w-sm">
            <h3 class="text-sm font-extrabold text-slate-900">Pilih Percakapan Siswa</h3>
            <p class="text-xs text-slate-500 leading-relaxed">
                Pilih salah satu siswa dari daftar percakapan di sebelah kiri untuk membaca isi pesan dan mengirimkan balasan secara langsung.
            </p>
        </div>
    </div>
@else
    @php
        $studentName = $selectedSpkl->student?->user?->name ?? 'Siswa PKL';
        $studentClass = $selectedSpkl->student?->class?->name ?? '-';
        $studentNis = $selectedSpkl->student?->nis ?? '-';
        $companyName = $selectedSpkl->company?->name ?? 'Belum ditempatkan';
        $teacherUser = $selectedSpkl->teacher?->user;
        $teacherName = $teacherUser?->name ?? 'Belum dialokasikan';
        $initials = collect(explode(' ', trim($studentName)))
            ->filter()
            ->take(2)
            ->map(fn ($w) => strtoupper(mb_substr($w, 0, 1)))
            ->implode('') ?: 'SW';
        $syncParams = ['spkl' => $selectedSpkl->id];
        if ($selectedSession) {
            $syncParams['session'] = $selectedSession->id;
        }
        $syncUrl = $viewerRole === 'admin-sekolah'
            ? route('adminsekolah.messages', $syncParams, false)
            : route('guru.messages', $syncParams, false);
        $openSession = $sessions->firstWhere('status', \App\Models\StudentMessageSession::STATUS_OPEN);
        $isSelectedSessionClosed = $selectedSession !== null && $selectedSession->isClosed();
        $isSelectedSessionOpen = $selectedSession !== null && $selectedSession->isOpen();
        $sessionSwitchBase = $sessionSwitchBaseUrl ?: (
            $viewerRole === 'admin-sekolah'
                ? route('adminsekolah.messages', ['tab' => 'siswa', 'spkl' => $selectedSpkl->id])
                : route('guru.messages', ['tab' => 'siswa', 'spkl' => $selectedSpkl->id])
        );
        $resolvedProfileUrl = $studentProfileUrl ?: ($selectedSpkl->student
            ? ($viewerRole === 'admin-sekolah'
                ? route('adminsekolah.students.show', $selectedSpkl->student)
                : route('guru.students.show', $selectedSpkl->student))
            : null);
        $resolvedEditCompanyUrl = $editCompanyUrl ?: (
            $viewerRole === 'admin-sekolah' && $selectedSpkl->company
                ? route('adminsekolah.companies', ['edit_company' => $selectedSpkl->company->id])
                : null
        );
        $returnToChatUrl = $viewerRole === 'admin-sekolah'
            ? route('adminsekolah.messages', array_filter([
                'tab' => 'siswa',
                'spkl' => $selectedSpkl->id,
                'session' => $selectedSession?->id,
            ]), false)
            : null;
        $resolvedEditShiftUrl = $editShiftUrl ?: (
            $viewerRole === 'admin-sekolah' && $selectedSpkl->company
                ? route('adminsekolah.companies.schedule', [
                    'company' => $selectedSpkl->company->id,
                    'return_to' => $returnToChatUrl,
                ])
                : null
        );
        $deleteUrlTemplate = $viewerRole === 'admin-sekolah'
            ? str_replace('999999999', '__ID__', route('adminsekolah.messages.destroy', ['studentMessage' => 999999999], false))
            : '';
    @endphp

    <div id="chat-pane-anchor" data-reverb-chat-spkl="{{ $selectedSpkl->id }}" data-reverb-session-id="{{ $selectedSession?->id ?? '' }}" data-chat-mode="staff" data-viewer-role="{{ $viewerRole }}" data-mark-read-url="{{ $markReadRoute ?? '' }}" data-sync-url="{{ $syncUrl }}" @if($deleteUrlTemplate) data-delete-url-template="{{ $deleteUrlTemplate }}" @endif class="msg-chat-card bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden flex flex-col min-h-[540px] max-h-[760px] scroll-mt-20">
        <!-- Header Percakapan -->
        <div class="px-3.5 py-3 sm:px-5 sm:py-4 bg-[#0B2B25] text-white flex items-center justify-between gap-2.5 sm:gap-3 shrink-0">
            <div class="flex items-center gap-2.5 sm:gap-3 min-w-0 flex-1">
                @if($backUrl)
                    <a href="{{ $backUrl }}"
                       title="Kembali ke daftar percakapan"
                       class="msg-mobile-back-btn w-9 h-9 rounded-xl bg-white/10 hover:bg-white/20 border border-white/15 text-white items-center justify-center shrink-0 transition-colors">
                        <svg class="w-4 h-4 stroke-[2.4]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                    </a>
                @endif
                @if($resolvedProfileUrl)
                    <a href="{{ $resolvedProfileUrl }}" title="Lihat profil lengkap {{ $studentName }}"
                       class="w-9 h-9 sm:w-10 sm:h-10 rounded-2xl bg-[#C6F26B] text-[#0B2B25] font-display font-extrabold text-xs sm:text-sm flex items-center justify-center shrink-0 hover:opacity-90 transition-opacity">
                        {{ $initials }}
                    </a>
                @else
                    <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-2xl bg-[#C6F26B] text-[#0B2B25] font-display font-extrabold text-xs sm:text-sm flex items-center justify-center shrink-0">
                        {{ $initials }}
                    </div>
                @endif
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-1.5 sm:gap-2 flex-wrap">
                        @if($resolvedProfileUrl)
                            <a href="{{ $resolvedProfileUrl }}" title="Lihat profil lengkap {{ $studentName }}"
                               class="text-[13px] sm:text-sm font-extrabold text-white hover:text-[#C6F26B] hover:underline truncate transition-colors">
                                {{ $studentName }}
                            </a>
                        @else
                            <h3 class="text-[13px] sm:text-sm font-extrabold text-white truncate">{{ $studentName }}</h3>
                        @endif
                        <span class="px-1.5 sm:px-2 py-0.5 rounded-full bg-white/10 text-[#C6F26B] text-[9.5px] sm:text-[10px] font-bold shrink-0">
                            {{ $studentClass }}
                        </span>
                    </div>
                    <p class="text-[10.5px] sm:text-[11px] text-[#A9C2B9] truncate mt-0.5">
                        @if($resolvedEditCompanyUrl)
                            <a href="{{ $resolvedEditCompanyUrl }}" title="Edit DU/DI {{ $companyName }}"
                               class="hover:text-[#C6F26B] hover:underline transition-colors">{{ $companyName }}</a>
                        @else
                            {{ $companyName }}
                        @endif
                        · {{ $teacherName }}
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-1.5 sm:gap-2 shrink-0">
                @if($viewerRole === 'admin-sekolah' && $teacherUser)
                    <x-messages.impersonate-teacher-button :teacher-user="$teacherUser" />
                @endif
                @if($resolvedEditCompanyUrl)
                    <a href="{{ $resolvedEditCompanyUrl }}"
                       title="Edit DU/DI: {{ $companyName }}"
                       class="inline-flex items-center gap-1.5 px-2 sm:px-3 py-1.5 rounded-xl bg-white/10 hover:bg-white/20 border border-white/20 text-white text-[10.5px] sm:text-[11px] font-extrabold transition-colors shrink-0">
                        <svg class="w-3.5 h-3.5 shrink-0 text-[#C6F26B]" fill="none" stroke="currentColor" stroke-width="2.1" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                        <span class="hidden sm:inline">Edit DU/DI</span>
                    </a>
                @endif
                @if($resolvedEditShiftUrl)
                    <a href="{{ $resolvedEditShiftUrl }}"
                       title="Edit Jadwal / Shift: {{ $companyName }}"
                       class="inline-flex items-center gap-1.5 px-2 sm:px-3 py-1.5 rounded-xl bg-white/10 hover:bg-white/20 border border-white/20 text-white text-[10.5px] sm:text-[11px] font-extrabold transition-colors shrink-0">
                        <svg class="w-3.5 h-3.5 shrink-0 text-[#C6F26B]" fill="none" stroke="currentColor" stroke-width="2.1" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span class="hidden sm:inline">Edit Shift</span>
                    </a>
                @endif
                @if($resolvedProfileUrl)
                    <a href="{{ $resolvedProfileUrl }}"
                       title="Lihat Profil 360° {{ $studentName }}"
                       class="inline-flex items-center gap-1.5 px-2.5 sm:px-3 py-1.5 rounded-xl bg-[#C6F26B] hover:bg-[#b8e85c] text-[#0B2B25] text-[10.5px] sm:text-[11px] font-extrabold transition-colors shrink-0 shadow-2xs">
                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                        <span class="hidden sm:inline">Lihat Profil</span>
                        <span class="sm:hidden">Profil</span>
                    </a>
                @endif
                <span class="msg-desktop-only hidden 2xl:inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-white/10 border border-white/15 text-[10px] font-bold text-[#C6F26B] shrink-0">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                    <span>Privat · Non-DU/DI</span>
                </span>
            </div>
        </div>

        @if($selectedSession)
            <!-- Bar Status Sesi & Switcher Riwayat Sesi -->
            <div class="px-3.5 py-2.5 sm:px-5 bg-[#F4FAF7] border-b border-[#DCECE5] flex flex-wrap items-center justify-between gap-2 shrink-0">
                <div class="flex items-center gap-1.5 flex-wrap min-w-0">
                    @if($isSelectedSessionOpen)
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-900 border border-emerald-200 text-[10px] font-extrabold shrink-0">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-600 animate-pulse"></span>
                            <span>Sesi Aktif</span>
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-slate-200/80 text-slate-700 text-[10px] font-extrabold shrink-0">
                            <svg class="w-3 h-3 text-emerald-700" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            <span>Sesi Selesai</span>
                        </span>
                    @endif

                    @if($selectedSession->category_meta)
                        <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-extrabold border {{ $selectedSession->category_meta['badge_class'] }} shrink-0">
                            {{ $selectedSession->category_meta['label'] }}
                        </span>
                    @endif

                    @if($selectedSession->subject)
                        <span class="text-[11.5px] font-extrabold text-slate-800 truncate max-w-[260px]" title="{{ $selectedSession->subject }}">
                            {{ $selectedSession->subject }}
                        </span>
                    @endif
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    @if($sessions->count() > 1)
                        <select onchange="if(this.value) window.location.href = this.value"
                                aria-label="Pilih riwayat sesi percakapan"
                                class="text-[11px] font-bold rounded-xl bg-white border border-slate-200 px-2.5 py-1.5 text-slate-700 max-w-[190px] focus:outline-none focus:border-[#0F7A66]">
                            @foreach($sessions as $idx => $sess)
                                @php
                                    $sep = str_contains($sessionSwitchBase, '?') ? '&' : '?';
                                    $sessUrl = $sessionSwitchBase . $sep . 'session=' . $sess->id . '#chat-pane-anchor';
                                @endphp
                                <option value="{{ $sessUrl }}" @selected((int) $sess->id === (int) $selectedSession->id)>
                                    [{{ $sess->isOpen() ? 'Aktif' : 'Selesai' }}] {{ \Illuminate\Support\Str::limit($sess->display_title, 28) }}
                                </option>
                            @endforeach
                        </select>
                    @endif

                    @if($isSelectedSessionOpen && $closeSessionRoute)
                        <form action="{{ $closeSessionRoute }}" method="POST"
                              onsubmit="return confirm('Tandai sesi percakapan ini sebagai selesai / ditutup? Siswa tetap dapat membuka sesi baru kapan saja.');">
                            @csrf
                            <button type="submit"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-white hover:bg-emerald-50 text-emerald-900 border border-emerald-200 text-[11px] font-extrabold shadow-2xs transition-colors cursor-pointer">
                                <svg class="w-3.5 h-3.5 text-emerald-700" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                <span>Tandai Selesai</span>
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        @endif

        <!-- Timeline Pesan -->
        <div id="staff-chat-thread" class="flex-1 overflow-y-auto p-4 sm:p-5 bg-[#F6F9F7] space-y-3">
            @if($messages->isEmpty())
                <div data-chat-empty class="h-full flex flex-col items-center justify-center text-center py-10 space-y-2">
                    <span class="w-12 h-12 rounded-2xl bg-white border border-slate-200 text-slate-400 flex items-center justify-center">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 10h.01M12 10h.01M16 10h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
                        </svg>
                    </span>
                    <p class="text-xs font-bold text-slate-700">Belum ada pesan dengan {{ $studentName }}</p>
                    <p class="text-[11px] text-slate-500 max-w-xs">Anda dapat memulai percakapan langsung melalui kolom balasan di bawah.</p>
                </div>
            @else
                @php $lastDate = null; @endphp
                @foreach($messages as $msg)
                    @php
                        $msgDate = $msg->created_at->format('Y-m-d');
                        $dateLabel = $msg->created_at->isToday()
                            ? 'Hari ini'
                            : ($msg->created_at->isYesterday() ? 'Kemarin' : $msg->created_at->isoFormat('D MMMM Y'));
                        $isOwnMessage = (int) $msg->sender_id === (int) auth()->id();
                        $isStudentMsg = $msg->isFromStudent();
                        $isAdminMsg = $msg->isFromAdmin();
                        $canDelete = $viewerRole === 'admin-sekolah';
                        $deleteUrl = $canDelete ? route('adminsekolah.messages.destroy', $msg) : null;
                    @endphp

                    @if($lastDate !== $msgDate)
                        @php $lastDate = $msgDate; @endphp
                        <div class="flex justify-center py-1">
                            <span class="px-3 py-0.5 rounded-full bg-slate-200/80 text-slate-600 text-[10px] font-bold">
                                {{ $dateLabel }}
                            </span>
                        </div>
                    @endif

                    @if($isOwnMessage)
                        <!-- Pesan Saya (Kanan) -->
                        <div data-msg-id="{{ $msg->id }}" data-msg-date="{{ $msgDate }}" class="flex justify-end">
                            <div class="max-w-[82%] bg-[#0B2B25] text-white rounded-2xl rounded-br-sm px-4 py-3 shadow-xs space-y-1.5">
                                <div class="flex items-center justify-between gap-2 text-[10px]">
                                    <span class="font-extrabold text-[#C6F26B]">
                                        Anda ({{ $viewerRole === 'admin-sekolah' ? 'Admin Sekolah' : 'Guru Pembimbing' }})
                                    </span>
                                    <div class="flex items-center gap-2">
                                        <span class="text-[#A9C2B9]">{{ $msg->created_at->format('H:i') }}</span>
                                        @if($canDelete)
                                            <button type="button"
                                                    data-delete-msg-url="{{ $deleteUrl }}"
                                                    data-delete-msg-id="{{ $msg->id }}"
                                                    title="Hapus pesan"
                                                    class="text-white/50 hover:text-rose-300 transition-colors cursor-pointer p-0.5 rounded">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                            </button>
                                        @endif
                                    </div>
                                </div>

                                <p class="text-xs leading-relaxed whitespace-pre-line break-words">{{ $msg->body }}</p>

                                @if($msg->attachment_path)
                                    <a href="{{ $msg->attachment_url }}" target="_blank" class="block pt-1">
                                        <img src="{{ $msg->attachment_url }}" alt="Lampiran pesan"
                                             class="rounded-xl max-h-48 w-auto object-cover border border-white/15">
                                    </a>
                                @endif

                                <div class="text-[10px] text-right text-[#A9C2B9]">
                                    {{ $msg->read_by_student_at ? 'Dibaca siswa' : 'Terkirim ke siswa' }}
                                </div>
                            </div>
                        </div>
                    @elseif($isStudentMsg)
                        <!-- Pesan Siswa (Kiri) -->
                        <div data-msg-id="{{ $msg->id }}" data-msg-date="{{ $msgDate }}" class="flex justify-start">
                            <div class="max-w-[84%] bg-white border border-slate-200/90 text-slate-800 rounded-2xl rounded-bl-sm px-4 py-3 shadow-xs space-y-1.5">
                                <div class="flex items-center justify-between gap-2 flex-wrap">
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <span class="text-[11px] font-extrabold text-slate-900">{{ $msg->sender?->name ?? $studentName }}</span>
                                        <span class="px-1.5 py-0.5 rounded-md bg-slate-100 text-slate-600 text-[9.5px] font-bold">Siswa</span>
                                        @if($msg->template_meta)
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold border {{ $msg->template_meta['badge_class'] }}">
                                                {{ $msg->template_meta['label'] }}
                                            </span>
                                        @endif
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span class="text-[10px] text-slate-400">{{ $msg->created_at->format('H:i') }}</span>
                                        @if($canDelete)
                                            <button type="button"
                                                    data-delete-msg-url="{{ $deleteUrl }}"
                                                    data-delete-msg-id="{{ $msg->id }}"
                                                    title="Hapus pesan"
                                                    class="text-slate-400 hover:text-rose-600 transition-colors cursor-pointer p-0.5 rounded">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                            </button>
                                        @endif
                                    </div>
                                </div>

                                <p class="text-xs leading-relaxed whitespace-pre-line break-words text-slate-700">{{ $msg->body }}</p>

                                @if($msg->attachment_path)
                                    <a href="{{ $msg->attachment_url }}" target="_blank" class="block pt-1">
                                        <img src="{{ $msg->attachment_url }}" alt="Lampiran siswa"
                                             class="rounded-xl max-h-48 w-auto object-cover border border-slate-200">
                                    </a>
                                @endif
                            </div>
                        </div>
                    @else
                        <!-- Balasan Staf Lain (Admin di view Guru, atau Guru di view Admin) -->
                        <div data-msg-id="{{ $msg->id }}" data-msg-date="{{ $msgDate }}" class="flex justify-end">
                            <div class="max-w-[82%] rounded-2xl rounded-br-sm px-4 py-3 shadow-xs space-y-1.5 {{ $isAdminMsg ? 'bg-amber-50 border border-amber-200/90 text-slate-900' : 'bg-[#DDF3EC] border border-[#A3DFC8] text-slate-900' }}">
                                <div class="flex items-center justify-between gap-2 flex-wrap text-[10px]">
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-extrabold {{ $isAdminMsg ? 'text-amber-900' : 'text-[#0B5E4E]' }}">
                                            {{ $msg->sender?->name ?? ($isAdminMsg ? 'Admin Sekolah' : 'Guru Pembimbing') }}
                                        </span>
                                        <span class="px-1.5 py-0.5 rounded-md font-extrabold {{ $isAdminMsg ? 'bg-amber-200/80 text-amber-950' : 'bg-white/80 text-[#0B5E4E]' }}">
                                            {{ $isAdminMsg ? 'Admin Sekolah' : 'Guru Pembimbing' }}
                                        </span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span class="text-slate-500">{{ $msg->created_at->format('H:i') }}</span>
                                        @if($canDelete)
                                            <button type="button"
                                                    data-delete-msg-url="{{ $deleteUrl }}"
                                                    data-delete-msg-id="{{ $msg->id }}"
                                                    title="Hapus pesan"
                                                    class="text-slate-400 hover:text-rose-600 transition-colors cursor-pointer p-0.5 rounded">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                            </button>
                                        @endif
                                    </div>
                                </div>

                                <p class="text-xs leading-relaxed whitespace-pre-line break-words text-slate-800">{{ $msg->body }}</p>

                                @if($msg->attachment_path)
                                    <a href="{{ $msg->attachment_url }}" target="_blank" class="block pt-1">
                                        <img src="{{ $msg->attachment_url }}" alt="Lampiran staf"
                                             class="rounded-xl max-h-48 w-auto object-cover border border-slate-200">
                                    </a>
                                @endif
                            </div>
                        </div>
                    @endif
                @endforeach
            @endif
        </div>

        <!-- Form Balasan 2-Arah / Banner Sesi Selesai -->
        @if($isSelectedSessionClosed && $openSession)
            @php
                $sep = str_contains($sessionSwitchBase, '?') ? '&' : '?';
                $openSessUrl = $sessionSwitchBase . $sep . 'session=' . $openSession->id . '#chat-pane-anchor';
            @endphp
            <div class="p-3.5 sm:p-4 bg-slate-50 border-t border-slate-200/80 flex flex-wrap items-center justify-between gap-2.5 shrink-0">
                <p class="text-[11.5px] text-slate-600">
                    Sesi arsip ini ditutup oleh <strong>{{ $selectedSession->closed_by_role_label ?? 'Pengguna' }}</strong>
                    @if($selectedSession->closed_at)
                        pada {{ $selectedSession->closed_at->isoFormat('D MMM Y, HH:mm') }}
                    @endif
                    .
                </p>
                <a href="{{ $openSessUrl }}"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#0B2B25] hover:bg-[#124037] text-white text-xs font-extrabold transition-colors">
                    <span>Buka Sesi Aktif</span>
                </a>
            </div>
        @elseif($replyRoute)
            @if($isSelectedSessionClosed)
                <div class="px-3.5 sm:px-4 py-2 bg-amber-50/80 border-t border-amber-200/70 text-[11px] text-amber-900 flex items-center justify-between gap-2 shrink-0">
                    <span>
                        Sesi ini telah ditutup oleh <strong>{{ $selectedSession->closed_by_role_label ?? 'Pengguna' }}</strong>
                        @if($selectedSession->closed_at)
                            ({{ $selectedSession->closed_at->isoFormat('D MMM Y, HH:mm') }})
                        @endif
                        . Mengirim pesan di bawah akan membuka <strong>sesi baru</strong>.
                    </span>
                </div>
            @endif
            <form action="{{ $replyRoute }}" method="POST" enctype="multipart/form-data"
                  data-reverb-form
                  @if($isSelectedSessionClosed || !$selectedSession) data-reload-on-new-session="1" @endif
                  data-chat-mode="staff" data-viewer-role="{{ $viewerRole }}"
                  class="p-3 sm:p-4 bg-white border-t border-slate-200/80 space-y-2 shrink-0">
                @csrf
                @if($isSelectedSessionOpen)
                    <input type="hidden" name="session_id" value="{{ $selectedSession->id }}">
                @endif
                <p data-chat-error class="hidden text-[11px] font-bold text-rose-700 bg-rose-50 border border-rose-200 rounded-xl px-3 py-2"></p>
                <div id="staff-reply-preview-wrap" style="display: none;" class="items-center gap-2.5 p-2 rounded-xl bg-slate-50 border border-slate-200">
                    <img id="staff-reply-preview-img" src="" alt="Pratinjau lampiran" class="w-12 h-12 rounded-lg object-cover border border-slate-200 shrink-0">
                    <div class="min-w-0 flex-1">
                        <p id="staff-reply-preview-name" class="text-[11px] font-bold text-slate-800 truncate"></p>
                        <p id="staff-reply-preview-meta" class="text-[10px] text-slate-500">Siap dikirim bersama balasan</p>
                    </div>
                    <button type="button"
                            id="staff-reply-preview-clear"
                            title="Hapus lampiran"
                            class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <div>
                    <label for="staff-reply-body" class="sr-only">Tulis balasan</label>
                    <textarea id="staff-reply-body"
                              name="body"
                              rows="2"
                              maxlength="2000"
                              required
                              placeholder="{{ $viewerRole === 'admin-sekolah' ? 'Tulis balasan Admin Sekolah... (Ctrl+V untuk paste screenshot)' : 'Tulis balasan untuk siswa... (Ctrl+V untuk paste screenshot)' }}"
                              class="msg-composer-input w-full rounded-2xl bg-slate-50 border border-slate-200 px-3.5 py-2.5 text-xs text-slate-800 placeholder:text-slate-400 focus:outline-none focus:bg-white focus:border-[#0F7A66] focus:ring-2 focus:ring-[#0F7A66]/15 resize-none">{{ old('body') }}</textarea>
                </div>

                <div class="flex items-center justify-between gap-2">
                    <label class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200/80 text-slate-700 text-[11px] font-bold cursor-pointer transition-colors max-w-[52%] truncate">
                        <svg class="w-4 h-4 text-[#0F7A66] shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                        </svg>
                        <span id="staff-reply-file-label" class="truncate">Lampirkan Foto</span>
                        <input id="staff-reply-attachment" type="file" name="attachment" accept="image/*" class="hidden">
                    </label>

                    <button type="submit"
                            class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-[#0B2B25] hover:bg-[#124037] text-white text-xs font-extrabold shadow-xs active:scale-95 transition-all cursor-pointer shrink-0">
                        <svg class="w-4 h-4 text-[#C6F26B]" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z"/>
                        </svg>
                        <span>Kirim</span>
                    </button>
                </div>
            </form>
        @endif
    </div>

    <script>
        (function () {
            const el = document.getElementById('staff-chat-thread');
            if (el) el.scrollTop = el.scrollHeight;

            const textarea = document.getElementById('staff-reply-body');
            const fileInput = document.getElementById('staff-reply-attachment');
            const fileLabel = document.getElementById('staff-reply-file-label');
            const previewWrap = document.getElementById('staff-reply-preview-wrap');
            const previewImg = document.getElementById('staff-reply-preview-img');
            const previewName = document.getElementById('staff-reply-preview-name');
            const previewMeta = document.getElementById('staff-reply-preview-meta');
            const previewClear = document.getElementById('staff-reply-preview-clear');
            const form = textarea ? textarea.closest('form') : null;

            if (!textarea || !fileInput) return;

            let objectUrl = null;

            function formatBytes(bytes) {
                if (!bytes) return '';
                if (bytes < 1024) return bytes + ' B';
                if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
                return (bytes / (1024 * 1024)).toFixed(2) + ' MB';
            }

            function renderPreview(file) {
                if (objectUrl) {
                    URL.revokeObjectURL(objectUrl);
                    objectUrl = null;
                }
                if (!file) {
                    if (fileLabel) fileLabel.textContent = 'Lampirkan Foto';
                    if (previewWrap) previewWrap.style.display = 'none';
                    if (previewImg) previewImg.src = '';
                    return;
                }

                if (fileLabel) fileLabel.textContent = file.name;
                if (previewWrap && previewImg) {
                    objectUrl = URL.createObjectURL(file);
                    previewImg.src = objectUrl;
                    if (previewName) previewName.textContent = file.name;
                    if (previewMeta) previewMeta.textContent = (formatBytes(file.size) ? formatBytes(file.size) + ' · ' : '') + 'Siap dikirim bersama balasan';
                    previewWrap.style.display = 'flex';
                }
            }

            function clearAttachment() {
                fileInput.value = '';
                renderPreview(null);
            }

            fileInput.addEventListener('change', function () {
                renderPreview(fileInput.files && fileInput.files[0] ? fileInput.files[0] : null);
            });

            if (previewClear) {
                previewClear.addEventListener('click', clearAttachment);
            }

            if (form) {
                form.addEventListener('reset', function () {
                    setTimeout(clearAttachment, 0);
                });
            }

            textarea.addEventListener('paste', function (e) {
                const items = (e.clipboardData && e.clipboardData.items) ? Array.from(e.clipboardData.items) : [];
                const imageItem = items.find((item) => item.kind === 'file' && item.type && item.type.startsWith('image/'));
                if (!imageItem) return;

                const blob = imageItem.getAsFile();
                if (!blob) return;

                e.preventDefault();

                const ext = (blob.type.split('/')[1] || 'png').replace(/[^a-z0-9]/gi, '').toLowerCase() || 'png';
                const now = new Date();
                const stamp = [
                    String(now.getHours()).padStart(2, '0'),
                    String(now.getMinutes()).padStart(2, '0'),
                    String(now.getSeconds()).padStart(2, '0'),
                ].join('');
                const file = new File([blob], `screenshot-${stamp}.${ext === 'jpeg' ? 'jpg' : ext}`, { type: blob.type || 'image/png' });

                const dt = new DataTransfer();
                dt.items.add(file);
                fileInput.files = dt.files;
                renderPreview(file);
            });
        })();
    </script>
@endif
