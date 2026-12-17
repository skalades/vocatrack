@props([
    'teacher' => null,
    'messages' => collect(),
    'replyRoute' => null,
    'markReadRoute' => null,
    'backUrl' => null,
    'viewerRole' => 'admin-sekolah',
])

@if(!$teacher)
    <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xs p-10 text-center flex flex-col items-center justify-center min-h-[420px] space-y-3">
        <div class="w-16 h-16 rounded-3xl bg-[#DDF3EC] text-[#0B5E4E] flex items-center justify-center">
            <svg class="w-8 h-8 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
            </svg>
        </div>
        <div class="space-y-1 max-w-sm">
            <h3 class="text-sm font-extrabold text-slate-900">Pilih Guru Pembimbing</h3>
            <p class="text-xs text-slate-500 leading-relaxed">
                Pilih salah satu guru pembimbing di sebelah kiri untuk mulai berkirim pesan internal secara privat (tidak terlihat oleh siswa).
            </p>
        </div>
    </div>
@else
    @php
        $isAdminViewer = $viewerRole === 'admin-sekolah';
        $teacherUser = $teacher->user;
        $teacherName = $teacherUser?->name ?? 'Guru Pembimbing';
        $teacherSub = $teacher->nip ? 'NIP: ' . $teacher->nip : ($teacherUser?->email ?? 'Guru Pembimbing PKL');
        $headerTitle = $isAdminViewer ? $teacherName : 'Admin Sekolah';
        $headerSubtitle = $isAdminViewer
            ? $teacherSub
            : (auth()->user()?->school?->name ?? 'Koordinasi Internal Pengelola PKL');
        $initials = collect(explode(' ', trim($headerTitle)))
            ->filter()
            ->take(2)
            ->map(fn ($w) => strtoupper(mb_substr($w, 0, 1)))
            ->implode('') ?: 'GR';
        $syncUrl = $isAdminViewer
            ? route('adminsekolah.messages', ['tab' => 'guru', 'teacher' => $teacher->id], false)
            : route('guru.messages', ['tab' => 'admin'], false);
        $deleteUrlTemplate = $isAdminViewer
            ? str_replace('999999999', '__ID__', route('adminsekolah.staff-messages.destroy', ['staffMessage' => 999999999], false))
            : '';
    @endphp

    <div id="staff-chat-pane-anchor"
         data-reverb-chat-teacher="{{ $teacher->id }}"
         data-chat-mode="direct-staff"
         data-viewer-role="{{ $viewerRole }}"
         data-mark-read-url="{{ $markReadRoute ?? '' }}"
         data-sync-url="{{ $syncUrl }}"
         @if($deleteUrlTemplate) data-delete-url-template="{{ $deleteUrlTemplate }}" @endif
         class="msg-chat-card bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden flex flex-col min-h-[540px] max-h-[760px] scroll-mt-20">
        <!-- Header Percakapan Privat Admin <-> Guru -->
        <div class="px-3.5 py-3 sm:px-5 sm:py-4 bg-[#0B2B25] text-white flex items-center justify-between gap-2.5 sm:gap-3 shrink-0">
            <div class="flex items-center gap-2.5 sm:gap-3 min-w-0 flex-1">
                @if($backUrl)
                    <a href="{{ $backUrl }}"
                       title="Kembali ke daftar guru"
                       class="msg-mobile-back-btn w-9 h-9 rounded-xl bg-white/10 hover:bg-white/20 border border-white/15 text-white items-center justify-center shrink-0 transition-colors">
                        <svg class="w-4 h-4 stroke-[2.4]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                    </a>
                @endif
                <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-2xl bg-[#C6F26B] text-[#0B2B25] font-display font-extrabold text-xs sm:text-sm flex items-center justify-center shrink-0">
                    {{ $initials }}
                </div>
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-1.5 sm:gap-2 flex-wrap">
                        <h3 class="text-[13px] sm:text-sm font-extrabold text-white truncate">{{ $headerTitle }}</h3>
                        <span class="px-1.5 sm:px-2 py-0.5 rounded-full bg-white/10 text-[#C6F26B] text-[9.5px] sm:text-[10px] font-bold shrink-0">
                            {{ $isAdminViewer ? 'Guru' : 'Admin Sekolah' }}
                        </span>
                    </div>
                    <p class="text-[10.5px] sm:text-[11px] text-[#A9C2B9] truncate mt-0.5">{{ $headerSubtitle }}</p>
                </div>
            </div>
            <div class="flex items-center gap-1.5 sm:gap-2 shrink-0">
                @if($isAdminViewer && $teacherUser)
                    <x-messages.impersonate-teacher-button :teacher-user="$teacherUser" />
                @endif
                <span class="msg-desktop-only hidden xl:inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-white/10 border border-white/15 text-[10px] font-bold text-[#C6F26B] shrink-0">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                    <span>Privat · Admin ↔ Guru</span>
                </span>
            </div>
        </div>

        <!-- Timeline Pesan -->
        <div id="direct-staff-chat-thread" class="flex-1 overflow-y-auto p-4 sm:p-5 bg-[#F6F9F7] space-y-3">
            @if($messages->isEmpty())
                <div data-chat-empty class="h-full flex flex-col items-center justify-center text-center py-10 space-y-2">
                    <span class="w-12 h-12 rounded-2xl bg-white border border-slate-200 text-slate-400 flex items-center justify-center">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 10h.01M12 10h.01M16 10h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
                        </svg>
                    </span>
                    <p class="text-xs font-bold text-slate-700">Belum ada pesan dengan {{ $headerTitle }}</p>
                    <p class="text-[11px] text-slate-500 max-w-xs">
                        Percakapan di sini bersifat privat hanya antara Admin Sekolah dan Guru Pembimbing (tidak terlihat siswa).
                    </p>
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
                        $isAdminMsg = $msg->isFromAdmin();
                        $deleteUrl = $isAdminViewer ? route('adminsekolah.staff-messages.destroy', $msg) : null;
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
                        <div data-msg-id="{{ $msg->id }}" data-msg-scope="staff" data-msg-date="{{ $msgDate }}" class="flex justify-end">
                            <div class="max-w-[82%] bg-[#0B2B25] text-white rounded-2xl rounded-br-sm px-4 py-3 shadow-xs space-y-1.5">
                                <div class="flex items-center justify-between gap-2 text-[10px]">
                                    <span class="font-extrabold text-[#C6F26B]">
                                        Anda ({{ $isAdminViewer ? 'Admin Sekolah' : 'Guru Pembimbing' }})
                                    </span>
                                    <div class="flex items-center gap-2">
                                        <span class="text-[#A9C2B9]">{{ $msg->created_at->format('H:i') }}</span>
                                        @if($isAdminViewer)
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
                                    @if($isAdminViewer)
                                        {{ $msg->read_by_teacher_at ? 'Dibaca guru' : 'Terkirim ke guru' }}
                                    @else
                                        {{ $msg->read_by_admin_at ? 'Dibaca admin' : 'Terkirim ke admin' }}
                                    @endif
                                </div>
                            </div>
                        </div>
                    @else
                        <!-- Pesan Lawan Bicara (Kiri) -->
                        <div data-msg-id="{{ $msg->id }}" data-msg-scope="staff" data-msg-date="{{ $msgDate }}" class="flex justify-start">
                            <div class="max-w-[84%] rounded-2xl rounded-bl-sm px-4 py-3 shadow-xs space-y-1.5 {{ $isAdminMsg ? 'bg-amber-50 border border-amber-200/90 text-slate-900' : 'bg-white border border-slate-200/90 text-slate-800' }}">
                                <div class="flex items-center justify-between gap-2 flex-wrap text-[10px]">
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <span class="text-[11px] font-extrabold {{ $isAdminMsg ? 'text-amber-900' : 'text-[#0B5E4E]' }}">
                                            {{ $msg->sender?->name ?? ($isAdminMsg ? 'Admin Sekolah' : $teacherName) }}
                                        </span>
                                        <span class="px-1.5 py-0.5 rounded-md text-[9.5px] font-extrabold {{ $isAdminMsg ? 'bg-amber-200/80 text-amber-950' : 'bg-[#DDF3EC] text-[#0B5E4E]' }}">
                                            {{ $isAdminMsg ? 'Admin Sekolah' : 'Guru Pembimbing' }}
                                        </span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span class="text-slate-400">{{ $msg->created_at->format('H:i') }}</span>
                                        @if($isAdminViewer)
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
                                        <img src="{{ $msg->attachment_url }}" alt="Lampiran pesan"
                                             class="rounded-xl max-h-48 w-auto object-cover border border-slate-200">
                                    </a>
                                @endif
                            </div>
                        </div>
                    @endif
                @endforeach
            @endif
        </div>

        <!-- Form Kirim Pesan -->
        @if($replyRoute)
            <form action="{{ $replyRoute }}" method="POST" enctype="multipart/form-data"
                  data-reverb-form data-chat-mode="direct-staff" data-viewer-role="{{ $viewerRole }}"
                  class="p-3 sm:p-4 bg-white border-t border-slate-200/80 space-y-2 shrink-0">
                @csrf
                <p data-chat-error class="hidden text-[11px] font-bold text-rose-700 bg-rose-50 border border-rose-200 rounded-xl px-3 py-2"></p>
                <div>
                    <label for="direct-staff-reply-body" class="sr-only">Tulis pesan</label>
                    <textarea id="direct-staff-reply-body"
                              name="body"
                              rows="2"
                              maxlength="2000"
                              required
                              placeholder="{{ $isAdminViewer ? 'Tulis pesan privat untuk ' . $teacherName . '...' : 'Tulis pesan privat untuk Admin Sekolah...' }}"
                              class="msg-composer-input w-full rounded-2xl bg-slate-50 border border-slate-200 px-3.5 py-2.5 text-xs text-slate-800 placeholder:text-slate-400 focus:outline-none focus:bg-white focus:border-[#0F7A66] focus:ring-2 focus:ring-[#0F7A66]/15 resize-none">{{ old('body') }}</textarea>
                </div>

                <div class="flex items-center justify-between gap-2">
                    <label class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200/80 text-slate-700 text-[11px] font-bold cursor-pointer transition-colors max-w-[52%] truncate">
                        <svg class="w-4 h-4 text-[#0F7A66] shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                        </svg>
                        <span id="direct-staff-reply-file-label" class="truncate">Lampirkan Foto</span>
                        <input type="file" name="attachment" accept="image/*" class="hidden"
                               onchange="document.getElementById('direct-staff-reply-file-label').textContent = this.files[0] ? this.files[0].name : 'Lampirkan Foto'">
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
            const el = document.getElementById('direct-staff-chat-thread');
            if (el) el.scrollTop = el.scrollHeight;
        })();
    </script>
@endif
