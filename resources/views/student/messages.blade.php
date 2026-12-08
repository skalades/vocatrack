@extends('layouts.student-mobile', ['title' => 'Pesan ke Guru Pembimbing — VokaTrack Siswa'])

@section('content')
@php
    $teacherName = $spkl?->teacher?->user?->name ?? 'Guru Pembimbing';
    $companyName = $spkl?->company?->name ?? 'Belum ditempatkan di DU/DI';
    $teacherInitials = collect(explode(' ', trim($teacherName)))
        ->filter()
        ->take(2)
        ->map(fn ($w) => strtoupper(mb_substr($w, 0, 1)))
        ->implode('') ?: 'GP';
    $sessions = $sessions ?? collect();
    $activeSession = $activeSession ?? null;
    $selectedSession = $selectedSession ?? null;
    $isViewingClosed = $selectedSession !== null && $selectedSession->isClosed();
    $isViewingOpen = $selectedSession !== null && $selectedSession->isOpen();
    $isPreChatMode = $selectedSession === null;
    $syncUrl = $selectedSession
        ? route('student.messages', ['session' => $selectedSession->id], false)
        : route('student.messages', [], false);
@endphp

<div data-no-reveal class="flex flex-col">
    <!-- Sticky Header Percakapan -->
    <header class="sticky top-0 z-30 bg-[#0B2B25] text-white px-4 pt-3.5 pb-3.5 shadow-sm">
        <div class="flex items-center justify-between gap-2.5">
            <div class="flex items-center gap-2.5 min-w-0">
                <a href="{{ route('student.home') }}" aria-label="Kembali ke Beranda"
                   class="w-9 h-9 rounded-full bg-white/10 hover:bg-white/20 flex items-center justify-center text-white shrink-0 transition-colors">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M19 12H5M12 19l-7-7 7-7"/>
                    </svg>
                </a>
                <div class="w-10 h-10 rounded-2xl bg-[#C6F26B] text-[#0B2B25] font-space font-bold text-sm flex items-center justify-center shrink-0 shadow-xs">
                    {{ $teacherInitials }}
                </div>
                <div class="min-w-0">
                    <h1 class="text-[14px] font-extrabold text-white leading-tight truncate">{{ $teacherName }}</h1>
                    <p class="text-[11px] text-[#A9C2B9] font-medium truncate mt-0.5">
                        Guru Pembimbing · {{ $companyName }}
                    </p>
                </div>
            </div>
            <span class="shrink-0 inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-white/10 border border-white/15 text-[10px] font-bold text-[#C6F26B]">
                <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                <span>Privat</span>
            </span>
        </div>
    </header>

    <div class="flex flex-col px-4 pt-3.5 pb-6 gap-3.5">
        <!-- Banner Informasi Privasi & Monitoring Sekolah -->
        <div class="p-3 rounded-2xl bg-[#DDF3EC]/80 border border-[#B5E3D4] text-[#0B4A3E] text-[11px] leading-relaxed flex items-start gap-2.5">
            <svg class="w-4 h-4 text-[#0F7A66] shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            <span>
                Pesan diteruskan ke <strong>Guru Pembimbing</strong> dan dapat dibaca/dibalas oleh <strong>Admin Sekolah</strong>. Pihak DU/DI tidak dapat melihat percakapan ini.
            </span>
        </div>

        @if(!$spkl)
            <div class="bg-white rounded-[24px] p-6 border border-[#E3ECE8] text-center space-y-2.5">
                <div class="w-14 h-14 rounded-2xl bg-amber-50 text-amber-600 mx-auto flex items-center justify-center">
                    <svg class="w-7 h-7" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                    </svg>
                </div>
                <h2 class="text-sm font-extrabold text-[#10211D]">Belum Ada Penugasan PKL</h2>
                <p class="text-xs text-[#5A6B65] leading-relaxed">
                    Anda belum terdaftar pada penugasan PKL aktif sehingga belum terhubung ke Guru Pembimbing. Silakan hubungi Admin Sekolah.
                </p>
            </div>
        @else
            <div data-reverb-chat-spkl="{{ $spkl->id }}"
                 data-reverb-session-id="{{ $selectedSession?->id ?? '' }}"
                 data-chat-mode="student"
                 data-viewer-role="siswa"
                 data-mark-read-url="{{ route('student.messages.mark-read') }}"
                 data-sync-url="{{ $syncUrl }}"
                 class="space-y-3.5">

                <!-- Strip Switcher Riwayat Sesi (muncul bila sudah pernah memiliki sesi) -->
                @if($sessions->isNotEmpty())
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between px-0.5">
                            <span class="text-[10.5px] font-extrabold uppercase tracking-wider text-[#5A6B65]">
                                Sesi Percakapan ({{ $sessions->count() }})
                            </span>
                            @if(!$activeSession && !$isPreChatMode)
                                <a href="{{ route('student.messages', ['new' => 1]) }}"
                                   class="text-[11px] font-extrabold text-[#0B5E4E] hover:underline">
                                    + Topik Baru
                                </a>
                            @endif
                        </div>
                        <div class="flex items-center gap-1.5 overflow-x-auto pb-1 no-scrollbar">
                            @if(!$activeSession)
                                <a href="{{ route('student.messages', ['new' => 1]) }}"
                                   class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-[11px] font-extrabold border transition-all {{ $isPreChatMode ? 'bg-[#0B2B25] text-[#C6F26B] border-[#0B2B25] shadow-2xs' : 'bg-white text-[#0B5E4E] border-[#B5E3D4] hover:bg-[#EBF6F0]' }}">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                                    <span>Topik Baru</span>
                                </a>
                            @endif

                            @foreach($sessions as $sess)
                                @php
                                    $isCurrentSess = $selectedSession && (int) $selectedSession->id === (int) $sess->id;
                                    $sessOpen = $sess->isOpen();
                                @endphp
                                <a href="{{ route('student.messages', ['session' => $sess->id]) }}"
                                   class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-[11px] font-bold border transition-all max-w-[210px] {{ $isCurrentSess ? 'bg-[#0B2B25] text-white border-[#0B2B25] shadow-2xs' : 'bg-white text-[#233934] border-[#DCE7E2] hover:border-[#0F7A66]/50' }}">
                                    @if($sessOpen)
                                        <span class="w-2 h-2 rounded-full {{ $isCurrentSess ? 'bg-[#C6F26B]' : 'bg-emerald-500' }} shrink-0"></span>
                                    @else
                                        <svg class="w-3 h-3 shrink-0 {{ $isCurrentSess ? 'text-[#C6F26B]' : 'text-slate-400' }}" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    @endif
                                    <span class="truncate">{{ $sess->display_title }}</span>
                                    <span class="text-[9.5px] {{ $isCurrentSess ? 'text-[#A9C2B9]' : 'text-slate-400' }} shrink-0">
                                        {{ $sessOpen ? 'Aktif' : 'Selesai' }}
                                    </span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if($isPreChatMode)
                    <!-- MODE A: Form Pra-Chat Ringan (Hybrid) untuk Memulai Sesi Keluhan / Konsultasi Baru -->
                    <form action="{{ route('student.messages.store') }}" method="POST" enctype="multipart/form-data"
                          data-reverb-form data-reload-on-new-session="1" data-chat-mode="student" data-viewer-role="siswa"
                          class="bg-white rounded-[24px] p-4 border border-[#DCE7E2] shadow-sm space-y-3.5">
                        @csrf
                        <p data-chat-error class="hidden text-[11px] font-bold text-rose-700 bg-rose-50 border border-rose-200 rounded-xl px-3 py-2"></p>
                        <input type="hidden" name="template_key" id="student-msg-template-key" value="{{ old('template_key') }}">

                        <div class="flex items-start gap-3 pb-1 border-b border-[#EDF4F1]">
                            <div class="w-10 h-10 rounded-2xl bg-[#DDF3EC] text-[#0B5E4E] shrink-0 flex items-center justify-center">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/>
                                </svg>
                            </div>
                            <div class="min-w-0">
                                <h2 class="text-[13.5px] font-extrabold text-[#10211D]">Mulai Topik / Keluhan Baru</h2>
                                <p class="text-[11px] text-[#5A6B65] leading-snug mt-0.5">
                                    Pilih kategori agar Guru Pembimbing langsung memahami konteks pesan Anda, lalu mulai chat seperti biasa.
                                </p>
                            </div>
                        </div>

                        <!-- 1. Kategori Keluhan / Template -->
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between">
                                <span class="text-[11px] font-extrabold text-[#10211D]">1. Kategori Kendala / Pesan</span>
                                <span id="student-msg-template-clear" class="hidden">
                                    <button type="button" onclick="clearMessageTemplate()" class="text-[10.5px] font-bold text-slate-400 hover:text-slate-700 cursor-pointer">
                                        Reset pilihan
                                    </button>
                                </span>
                            </div>
                            <div class="grid grid-cols-2 gap-1.5">
                                @foreach($templates as $key => $tpl)
                                    <button type="button"
                                            data-template-btn="{{ $key }}"
                                            data-template-prefill="{{ $tpl['prefill'] }}"
                                            data-template-desc="{{ $tpl['description'] }}"
                                            data-active-class="{{ $tpl['pill_active_class'] }}"
                                            onclick="toggleMessageTemplate('{{ $key }}')"
                                            class="student-template-btn text-left px-3 py-2 rounded-2xl border border-slate-200 bg-[#F7FAF8] hover:border-[#0F7A66]/50 text-[#10211D] text-[11.5px] font-bold transition-all active:scale-[0.98] cursor-pointer leading-snug">
                                        {{ $tpl['label'] }}
                                    </button>
                                @endforeach
                            </div>
                            <p id="student-msg-template-hint" class="hidden text-[11px] text-[#0B5E4E] font-medium bg-[#DDF3EC]/60 px-3 py-1.5 rounded-xl"></p>
                        </div>

                        <!-- 2. Topik / Judul Singkat (Opsional) -->
                        <div class="space-y-1">
                            <label for="student-msg-subject" class="flex items-center justify-between text-[11px] font-extrabold text-[#10211D]">
                                <span>2. Topik Singkat</span>
                                <span class="text-[10px] font-semibold text-[#7E928C]">Opsional</span>
                            </label>
                            <input type="text"
                                   id="student-msg-subject"
                                   name="subject"
                                   maxlength="140"
                                   value="{{ old('subject') }}"
                                   placeholder="Contoh: GPS error saat presensi / Perubahan shift kerja"
                                   class="w-full rounded-2xl bg-[#F4F8F6] border border-[#DCE7E2] px-3.5 py-2.5 text-[12px] text-[#10211D] placeholder:text-[#7E928C] focus:outline-none focus:bg-white focus:border-[#0F7A66] focus:ring-2 focus:ring-[#0F7A66]/15">
                        </div>

                        <!-- 3. Detail Pesan -->
                        <div class="space-y-1">
                            <label for="student-msg-body" class="text-[11px] font-extrabold text-[#10211D]">3. Tulis Pesan Anda</label>
                            <textarea id="student-msg-body"
                                      name="body"
                                      rows="3"
                                      minlength="3"
                                      maxlength="2000"
                                      required
                                      placeholder="Ceritakan kendala atau pertanyaan Anda secara jelas dan sopan..."
                                      oninput="updateMsgCharCount(this)"
                                      class="w-full rounded-2xl bg-[#F4F8F6] border border-[#DCE7E2] px-3.5 py-2.5 text-[12.5px] text-[#10211D] placeholder:text-[#7E928C] focus:outline-none focus:bg-white focus:border-[#0F7A66] focus:ring-2 focus:ring-[#0F7A66]/15 resize-none">{{ old('body') }}</textarea>
                            <div class="flex items-center justify-between text-[10.5px] text-[#6A7F78] px-1">
                                <span id="student-msg-file-label" class="truncate max-w-[200px]">Lampiran foto opsional (maks 5 MB)</span>
                                <span><span id="student-msg-char-count">{{ mb_strlen((string) old('body', '')) }}</span>/2000</span>
                            </div>
                        </div>

                        <!-- Action Row: Lampiran + Mulai Sesi -->
                        <div class="flex items-center gap-2">
                            <label for="student-msg-attachment"
                                   class="inline-flex items-center justify-center gap-1.5 h-11 px-3.5 rounded-2xl bg-[#F4F8F6] hover:bg-[#E7F0EC] border border-[#DCE7E2] text-[#10211D] text-xs font-bold cursor-pointer active:scale-95 transition-all shrink-0">
                                <svg class="w-4 h-4 text-[#0F7A66]" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                </svg>
                                <span>Foto</span>
                                <input type="file" id="student-msg-attachment" name="attachment" accept="image/*" class="hidden" onchange="onMsgAttachmentChange(this)">
                            </label>

                            <button type="submit"
                                    class="flex-1 h-11 rounded-2xl bg-[#0B2B25] hover:bg-[#124037] text-white font-extrabold text-xs flex items-center justify-center gap-2 shadow-sm active:scale-[0.98] transition-all cursor-pointer">
                                <svg class="w-4 h-4 text-[#C6F26B]" fill="none" stroke="currentColor" stroke-width="2.3" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z"/>
                                </svg>
                                <span>Mulai Sesi &amp; Kirim</span>
                            </button>
                        </div>
                    </form>
                @else
                    <!-- Kartu Status Sesi Aktif / Selesai -->
                    <div class="rounded-2xl p-3.5 border {{ $isViewingOpen ? 'bg-white border-[#C8E4DA]' : 'bg-slate-50 border-slate-200' }} shadow-2xs flex items-center justify-between gap-2.5">
                        <div class="min-w-0 flex-1 space-y-1">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                @if($isViewingOpen)
                                    <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200 text-[10px] font-extrabold">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                        <span>Sesi Aktif</span>
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-slate-200/80 text-slate-700 text-[10px] font-extrabold">
                                        <svg class="w-3 h-3 text-emerald-700" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                        <span>Sesi Selesai</span>
                                    </span>
                                @endif
                                @if($selectedSession->category_meta)
                                    <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-extrabold border {{ $selectedSession->category_meta['badge_class'] }}">
                                        {{ $selectedSession->category_meta['label'] }}
                                    </span>
                                @endif
                            </div>
                            @if($selectedSession->subject)
                                <p class="text-[12.5px] font-extrabold text-[#10211D] leading-snug break-words">
                                    {{ $selectedSession->subject }}
                                </p>
                            @endif
                            @if($isViewingClosed)
                                <p class="text-[10.5px] text-slate-500">
                                    Ditutup oleh <strong>{{ $selectedSession->closed_by_role_label ?? 'Pengguna' }}</strong>
                                    @if($selectedSession->closed_at)
                                        · {{ $selectedSession->closed_at->isoFormat('D MMM Y, HH:mm') }}
                                    @endif
                                </p>
                            @endif
                        </div>

                        @if($isViewingOpen)
                            <form action="{{ route('student.messages.sessions.close', $selectedSession) }}" method="POST"
                                  onsubmit="return confirm('Apakah kendala atau pertanyaan Anda sudah terselesaikan? Setelah sesi ditutup, percakapan ini akan diarsipkan dan Anda dapat memulai topik baru kapan saja.');"
                                  class="shrink-0">
                                @csrf
                                <button type="submit"
                                        class="inline-flex items-center gap-1 px-3 py-2 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-900 border border-emerald-200 text-[11px] font-extrabold active:scale-95 transition-all cursor-pointer">
                                    <svg class="w-3.5 h-3.5 text-emerald-700" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    <span>Tutup Sesi</span>
                                </button>
                            </form>
                        @endif
                    </div>

                    <!-- Area Riwayat Chat 2-Arah dalam Sesi Terpilih -->
                    @if($messages->isEmpty())
                        <div id="student-chat-thread" class="space-y-3">
                            <div data-chat-empty class="bg-white rounded-[24px] p-4 border border-[#E3ECE8] text-center text-xs text-[#5A6B65]">
                                Belum ada pesan pada sesi ini.
                            </div>
                        </div>
                    @else
                        <div id="student-chat-thread" class="space-y-3 overflow-y-auto max-h-[46vh] pr-0.5">
                            @php $lastDate = null; @endphp
                            @foreach($messages as $msg)
                                @php
                                    $msgDate = $msg->created_at->format('Y-m-d');
                                    $dateLabel = $msg->created_at->isToday()
                                        ? 'Hari ini'
                                        : ($msg->created_at->isYesterday() ? 'Kemarin' : $msg->created_at->isoFormat('D MMM Y'));
                                @endphp

                                @if($lastDate !== $msgDate)
                                    @php $lastDate = $msgDate; @endphp
                                    <div class="flex justify-center py-1">
                                        <span class="px-3 py-0.5 rounded-full bg-[#E2EAE6] text-[#4A615B] text-[10px] font-bold">
                                            {{ $dateLabel }}
                                        </span>
                                    </div>
                                @endif

                                @if($msg->isFromStudent())
                                    <!-- Bubble Siswa (Kanan) -->
                                    <div data-msg-id="{{ $msg->id }}" data-msg-date="{{ $msgDate }}" class="flex justify-end">
                                        <div class="max-w-[85%] bg-[#0B2B25] text-white rounded-[20px] rounded-br-md px-3.5 py-2.5 shadow-xs space-y-1.5">
                                            @if($msg->template_label)
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-[#C6F26B]/20 text-[#C6F26B] border border-[#C6F26B]/30 text-[10px] font-extrabold">
                                                    <span>{{ $msg->template_label }}</span>
                                                </span>
                                            @endif

                                            <p class="text-[12.5px] leading-relaxed whitespace-pre-line break-words">{{ $msg->body }}</p>

                                            @if($msg->attachment_path)
                                                <a href="{{ $msg->attachment_url }}" target="_blank" class="block pt-1">
                                                    <img src="{{ $msg->attachment_url }}" alt="Lampiran pesan"
                                                         class="rounded-xl max-h-44 w-auto object-cover border border-white/15">
                                                </a>
                                            @endif

                                            <div class="flex items-center justify-end gap-1.5 text-[10px] text-[#A9C2B9] pt-0.5">
                                                <span>{{ $msg->created_at->format('H:i') }}</span>
                                                <span>·</span>
                                                @if($msg->read_by_teacher_at)
                                                    <span class="text-[#C6F26B] font-bold">Dibaca guru</span>
                                                @elseif($msg->read_by_admin_at)
                                                    <span class="text-[#C6F26B] font-bold">Dibaca admin</span>
                                                @else
                                                    <span>Terkirim</span>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                @else
                                    <!-- Bubble Guru Pembimbing / Admin Sekolah (Kiri) -->
                                    @php $isAdminSender = $msg->isFromAdmin(); @endphp
                                    <div data-msg-id="{{ $msg->id }}" data-msg-date="{{ $msgDate }}" class="flex justify-start">
                                        <div class="max-w-[86%] rounded-[20px] rounded-bl-md px-3.5 py-2.5 shadow-xs space-y-1.5 {{ $isAdminSender ? 'bg-amber-50 border border-amber-200/90 text-[#10211D]' : 'bg-white border border-[#DCE7E2] text-[#10211D]' }}">
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                <span class="text-[11px] font-extrabold {{ $isAdminSender ? 'text-amber-900' : 'text-[#0B5E4E]' }}">
                                                    {{ $msg->sender?->name ?? ($isAdminSender ? 'Admin Sekolah' : 'Guru Pembimbing') }}
                                                </span>
                                                <span class="px-1.5 py-0.5 rounded-md text-[9.5px] font-extrabold {{ $isAdminSender ? 'bg-amber-200/80 text-amber-950' : 'bg-[#DDF3EC] text-[#0B5E4E]' }}">
                                                    {{ $isAdminSender ? 'Admin Sekolah' : 'Guru Pembimbing' }}
                                                </span>
                                            </div>

                                            <p class="text-[12.5px] leading-relaxed whitespace-pre-line break-words text-slate-800">{{ $msg->body }}</p>

                                            @if($msg->attachment_path)
                                                <a href="{{ $msg->attachment_url }}" target="_blank" class="block pt-1">
                                                    <img src="{{ $msg->attachment_url }}" alt="Lampiran balasan"
                                                         class="rounded-xl max-h-44 w-auto object-cover border border-slate-200">
                                                </a>
                                            @endif

                                            <div class="text-[10px] text-slate-400 text-right pt-0.5">
                                                {{ $msg->created_at->format('H:i') }}
                                            </div>
                                        </div>
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    @endif

                    @if($isViewingOpen)
                        <!-- MODE B: Composer Chat Ringan (saat sesi sudah aktif) -->
                        <form action="{{ route('student.messages.store') }}" method="POST" enctype="multipart/form-data"
                              data-reverb-form data-chat-mode="student" data-viewer-role="siswa"
                              class="bg-white rounded-[24px] p-4 border border-[#DCE7E2] shadow-sm space-y-3">
                            @csrf
                            <input type="hidden" name="session_id" value="{{ $selectedSession->id }}">
                            <input type="hidden" name="template_key" id="student-msg-template-key" value="{{ old('template_key') }}">
                            <p data-chat-error class="hidden text-[11px] font-bold text-rose-700 bg-rose-50 border border-rose-200 rounded-xl px-3 py-2"></p>

                            <!-- Textarea Pesan -->
                            <div class="space-y-1">
                                <label for="student-msg-body" class="sr-only">Tulis balasan</label>
                                <textarea id="student-msg-body"
                                          name="body"
                                          rows="3"
                                          minlength="3"
                                          maxlength="2000"
                                          required
                                          placeholder="Tulis balasan atau informasi tambahan untuk Guru Pembimbing..."
                                          oninput="updateMsgCharCount(this)"
                                          class="w-full rounded-2xl bg-[#F4F8F6] border border-[#DCE7E2] px-3.5 py-2.5 text-[12.5px] text-[#10211D] placeholder:text-[#7E928C] focus:outline-none focus:bg-white focus:border-[#0F7A66] focus:ring-2 focus:ring-[#0F7A66]/15 resize-none">{{ old('body') }}</textarea>
                                <div class="flex items-center justify-between text-[10.5px] text-[#6A7F78] px-1">
                                    <span id="student-msg-file-label" class="truncate max-w-[200px]">Lampiran foto opsional (maks 5 MB)</span>
                                    <span><span id="student-msg-char-count">{{ mb_strlen((string) old('body', '')) }}</span>/2000</span>
                                </div>
                            </div>

                            <!-- Action Row: Lampiran + Kirim -->
                            <div class="flex items-center gap-2">
                                <label for="student-msg-attachment"
                                       class="inline-flex items-center justify-center gap-1.5 h-11 px-3.5 rounded-2xl bg-[#F4F8F6] hover:bg-[#E7F0EC] border border-[#DCE7E2] text-[#10211D] text-xs font-bold cursor-pointer active:scale-95 transition-all shrink-0">
                                    <svg class="w-4 h-4 text-[#0F7A66]" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                    </svg>
                                    <span>Foto</span>
                                    <input type="file" id="student-msg-attachment" name="attachment" accept="image/*" class="hidden" onchange="onMsgAttachmentChange(this)">
                                </label>

                                <button type="submit"
                                        class="flex-1 h-11 rounded-2xl bg-[#0B2B25] hover:bg-[#124037] text-white font-extrabold text-xs flex items-center justify-center gap-2 shadow-sm active:scale-[0.98] transition-all cursor-pointer">
                                    <svg class="w-4 h-4 text-[#C6F26B]" fill="none" stroke="currentColor" stroke-width="2.3" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z"/>
                                    </svg>
                                    <span>Kirim Pesan</span>
                                </button>
                            </div>
                        </form>
                    @else
                        <!-- MODE C: Banner Sesi Selesai (Read-Only) + CTA Mulai Sesi Baru -->
                        <div class="bg-white rounded-[24px] p-4 border border-[#DCE7E2] shadow-xs text-center space-y-3">
                            <div class="w-11 h-11 rounded-2xl bg-[#DDF3EC] text-[#0B5E4E] mx-auto flex items-center justify-center">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </div>
                            <div class="space-y-1">
                                <h3 class="text-[13px] font-extrabold text-[#10211D]">Sesi Percakapan Telah Selesai</h3>
                                <p class="text-[11.5px] text-[#5A6B65] leading-relaxed">
                                    Riwayat pesan di atas tetap tersimpan sebagai arsip bimbingan PKL Anda.
                                </p>
                            </div>
                            @if($activeSession)
                                <a href="{{ route('student.messages', ['session' => $activeSession->id]) }}"
                                   class="inline-flex items-center justify-center gap-2 w-full h-11 rounded-2xl bg-[#0B2B25] hover:bg-[#124037] text-white font-extrabold text-xs shadow-sm transition-all">
                                    <span>Kembali ke Sesi Aktif</span>
                                </a>
                            @else
                                <a href="{{ route('student.messages', ['new' => 1]) }}"
                                   class="inline-flex items-center justify-center gap-2 w-full h-11 rounded-2xl bg-[#0B2B25] hover:bg-[#124037] text-white font-extrabold text-xs shadow-sm transition-all">
                                    <svg class="w-4 h-4 text-[#C6F26B]" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                                    <span>Mulai Topik / Keluhan Baru</span>
                                </a>
                            @endif
                        </div>
                    @endif
                @endif
            </div>
        @endif
    </div>
</div>

@push('scripts')
<script>
    (function () {
        const thread = document.getElementById('student-chat-thread');
        if (thread) {
            thread.scrollTop = thread.scrollHeight;
        }

        const prefills = @json(collect($templates)->mapWithKeys(fn ($t, $k) => [$k => $t['prefill']])->all());
        const allPrefillValues = Object.values(prefills).filter(Boolean);

        function applyTemplateVisuals(selectedKey) {
            document.querySelectorAll('.student-template-btn').forEach(btn => {
                const key = btn.dataset.templateBtn;
                const activeClasses = (btn.dataset.activeClass || 'bg-[#0B2B25] text-white border-[#0B2B25]').split(' ');
                const baseInactive = ['border-slate-200', 'bg-[#F7FAF8]', 'text-[#10211D]', 'hover:border-[#0F7A66]/50'];

                btn.classList.remove(...activeClasses, ...baseInactive, 'shadow-xs');
                if (key === selectedKey) {
                    btn.classList.add(...activeClasses, 'shadow-xs');
                } else {
                    btn.classList.add(...baseInactive);
                }
            });

            const clearWrap = document.getElementById('student-msg-template-clear');
            const hint = document.getElementById('student-msg-template-hint');
            if (selectedKey) {
                const activeBtn = document.querySelector(`[data-template-btn="${selectedKey}"]`);
                if (clearWrap) clearWrap.classList.remove('hidden');
                if (hint && activeBtn) {
                    hint.textContent = activeBtn.dataset.templateDesc || '';
                    hint.classList.remove('hidden');
                }
            } else {
                if (clearWrap) clearWrap.classList.add('hidden');
                if (hint) hint.classList.add('hidden');
            }
        }

        window.toggleMessageTemplate = function (key) {
            const hiddenInput = document.getElementById('student-msg-template-key');
            const textarea = document.getElementById('student-msg-body');
            if (!hiddenInput || !textarea) return;

            if (hiddenInput.value === key) {
                window.clearMessageTemplate();
                return;
            }

            hiddenInput.value = key;
            applyTemplateVisuals(key);

            const currentVal = textarea.value.trim();
            const isDefaultOrEmpty = currentVal === '' || allPrefillValues.some(p => p.trim() === currentVal);
            if (isDefaultOrEmpty && prefills[key]) {
                textarea.value = prefills[key];
                window.updateMsgCharCount(textarea);
            }
            textarea.focus();
            textarea.setSelectionRange(textarea.value.length, textarea.value.length);
        };

        window.clearMessageTemplate = function () {
            const hiddenInput = document.getElementById('student-msg-template-key');
            const textarea = document.getElementById('student-msg-body');
            if (hiddenInput) hiddenInput.value = '';
            applyTemplateVisuals('');
            if (textarea) {
                const currentVal = textarea.value.trim();
                if (allPrefillValues.some(p => p.trim() === currentVal)) {
                    textarea.value = '';
                    window.updateMsgCharCount(textarea);
                }
            }
        };

        window.updateMsgCharCount = function (el) {
            const counter = document.getElementById('student-msg-char-count');
            if (counter) counter.textContent = el.value.length;
        };

        window.onMsgAttachmentChange = function (input) {
            const label = document.getElementById('student-msg-file-label');
            if (!label) return;
            if (input.files && input.files[0]) {
                label.textContent = 'Terpilih: ' + input.files[0].name;
                label.classList.add('text-[#0B5E4E]', 'font-bold');
            } else {
                label.textContent = 'Lampiran foto opsional (maks 5 MB)';
                label.classList.remove('text-[#0B5E4E]', 'font-bold');
            }
        };

        const initialKey = document.getElementById('student-msg-template-key')?.value || '';
        if (initialKey) {
            applyTemplateVisuals(initialKey);
        }
    })();
</script>
@endpush
@endsection
