@extends('layouts.app')

@section('page_title', $activeTab === 'guru' ? 'Pesan Guru Pembimbing' : 'Pusat Pesan Sekolah')
@section('page_subtitle', $activeTab === 'guru' ? 'Komunikasi privat 2 arah antara Admin Sekolah dan Guru Pembimbing PKL' : 'Pantau seluruh pesan siswa kepada guru pembimbing dan kirim balasan langsung bila diperlukan')

@section('content')
@php
    $hasSelectedChat = $activeTab === 'guru' ? ($selectedTeacher !== null) : ($selectedSpkl !== null);
    $activeAdvFiltersCount = collect([
        $filters['teacher_id'] ?? null,
        $filters['template'] ?? null,
        $filters['status'] ?? null,
    ])->filter()->count();
    $backToListUrl = route('adminsekolah.messages', array_merge(array_filter($filters), ['tab' => $activeTab, 'view' => 'list']));
@endphp

<div data-msg-shell data-no-reveal data-mobile-has-chat="{{ $hasSelectedChat ? '1' : '0' }}" class="w-full space-y-3.5 lg:space-y-6">

    <!-- Enterprise Hero Header (Desktop; tersembunyi di mobile saat sedang buka chat) -->
    <div class="msg-hide-when-chat-open">
        <x-page-header
            title="Pusat Pesan Sekolah"
            subtitle="Kelola percakapan siswa bimbingan serta kirim pesan privat langsung ke Guru Pembimbing. Admin Sekolah juga dapat menghapus pesan bila diperlukan."
            badge="ADMINISTRASI SEKOLAH"
        >
            <x-button type="button" variant="secondary" size="sm" onclick="window.location.href='{{ route('adminsekolah.incidents') }}'">
                <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                <span>Monitoring Kendala</span>
            </x-button>
        </x-page-header>
    </div>

    <!-- Tab Switcher: Pesan Siswa vs Pesan Guru (2-kolom penuh di mobile, pill bar di desktop) -->
    <div class="msg-hide-when-chat-open">
        <div class="msg-tabs bg-white rounded-2xl border border-slate-200/80 shadow-xs p-1.5 inline-flex items-center gap-1.5">
            <a href="{{ route('adminsekolah.messages', ['tab' => 'siswa']) }}"
               class="inline-flex items-center justify-center gap-2 px-3.5 sm:px-4 py-2.5 rounded-xl text-xs font-extrabold transition-all {{ $activeTab === 'siswa' ? 'bg-[#0B2B25] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100' }}">
                <svg class="w-4 h-4 shrink-0 {{ $activeTab === 'siswa' ? 'text-[#C6F26B]' : 'text-slate-400' }}" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                <span class="truncate">Pesan Siswa</span>
                <span data-tab-student-unread class="{{ ($studentUnreadTotal ?? 0) > 0 ? '' : 'hidden' }} min-w-[20px] h-5 px-1.5 rounded-full bg-rose-500 text-white text-[10px] font-black inline-flex items-center justify-center shrink-0">
                    {{ ($studentUnreadTotal ?? 0) > 99 ? '99+' : ($studentUnreadTotal ?? 0) }}
                </span>
            </a>

            <a href="{{ route('adminsekolah.messages', ['tab' => 'guru']) }}"
               class="inline-flex items-center justify-center gap-2 px-3.5 sm:px-4 py-2.5 rounded-xl text-xs font-extrabold transition-all {{ $activeTab === 'guru' ? 'bg-[#0B2B25] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100' }}">
                <svg class="w-4 h-4 shrink-0 {{ $activeTab === 'guru' ? 'text-[#C6F26B]' : 'text-slate-400' }}" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                <span class="truncate">Pesan Guru</span>
                <span data-tab-staff-unread class="{{ ($staffUnreadTotal ?? 0) > 0 ? '' : 'hidden' }} min-w-[20px] h-5 px-1.5 rounded-full bg-rose-500 text-white text-[10px] font-black inline-flex items-center justify-center shrink-0">
                    {{ ($staffUnreadTotal ?? 0) > 99 ? '99+' : ($staffUnreadTotal ?? 0) }}
                </span>
            </a>
        </div>
    </div>

    <!-- Compact Mobile KPI Strip (1 baris rapi di HP, menggantikan 4 kartu KPI tinggi) -->
    <div class="msg-mobile-only msg-hide-when-chat-open">
        <div class="grid grid-cols-3 gap-2">
            <div class="bg-white rounded-2xl border border-slate-200/80 px-3 py-2.5 text-center shadow-2xs">
                <p class="text-[10px] font-bold text-slate-500 truncate">{{ $activeTab === 'guru' ? 'Chat Guru' : 'Percakapan' }}</p>
                <p class="text-base font-black text-slate-900 tabular-nums mt-0.5">{{ $stats['total_threads'] }}</p>
            </div>
            <div class="bg-white rounded-2xl border {{ $stats['unread_messages'] > 0 ? 'border-rose-200 bg-rose-50/40' : 'border-slate-200/80' }} px-3 py-2.5 text-center shadow-2xs">
                <p class="text-[10px] font-bold {{ $stats['unread_messages'] > 0 ? 'text-rose-600' : 'text-slate-500' }} truncate">Belum Dibaca</p>
                <p class="text-base font-black {{ $stats['unread_messages'] > 0 ? 'text-rose-600' : 'text-emerald-700' }} tabular-nums mt-0.5">{{ $stats['unread_messages'] }}</p>
            </div>
            <div class="bg-white rounded-2xl border {{ $stats['waiting_reply'] > 0 ? 'border-amber-200 bg-amber-50/40' : 'border-slate-200/80' }} px-3 py-2.5 text-center shadow-2xs">
                <p class="text-[10px] font-bold {{ $stats['waiting_reply'] > 0 ? 'text-amber-700' : 'text-slate-500' }} truncate">Perlu Balas</p>
                <p class="text-base font-black {{ $stats['waiting_reply'] > 0 ? 'text-amber-700' : 'text-emerald-700' }} tabular-nums mt-0.5">{{ $stats['waiting_reply'] }}</p>
            </div>
        </div>
    </div>

    @if($activeTab === 'guru')
        <!-- Desktop KPI Metrics: Pesan Guru -->
        <div class="msg-desktop-only admin-kpi-grid grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4">
            <x-stat-card title="Guru Terhubung" :value="$stats['total_threads']" subtitle="Guru dengan riwayat chat" color="indigo">
                <x-slot:icon>
                    <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                </x-slot:icon>
            </x-stat-card>

            <x-stat-card title="Belum Dibaca" :value="$stats['unread_messages']" subtitle="Pesan baru dari guru" :color="$stats['unread_messages'] > 0 ? 'rose' : 'emerald'">
                <x-slot:icon>
                    <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                </x-slot:icon>
            </x-stat-card>

            <x-stat-card title="Menunggu Balasan" :value="$stats['waiting_reply']" subtitle="Pesan terakhir dari guru" :color="$stats['waiting_reply'] > 0 ? 'amber' : 'emerald'">
                <x-slot:icon>
                    <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </x-slot:icon>
            </x-stat-card>

            <x-stat-card title="Total Pesan Guru" :value="$stats['total_messages']" subtitle="Riwayat koordinasi internal" color="emerald">
                <x-slot:icon>
                    <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 8h2a2 2 0 012 2v6a2 2 0 01-2 2h-2v4l-4-4H9a1.994 1.994 0 01-1.414-.586m0 0L11 14h4a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2v4l.586-.586z"/></svg>
                </x-slot:icon>
            </x-stat-card>
        </div>

        <!-- Filter Bar Guru -->
        <form method="GET" action="{{ route('adminsekolah.messages') }}"
              class="msg-hide-when-chat-open bg-white rounded-2xl lg:rounded-3xl border border-slate-200/80 shadow-xs p-3 lg:p-4 space-y-2.5 lg:space-y-0 lg:flex lg:gap-3 lg:items-center">
            <input type="hidden" name="tab" value="guru">
            <div class="flex items-center gap-2 flex-1">
                <div class="relative flex-1">
                    <svg class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <input type="text" name="search" value="{{ $filters['search'] ?? '' }}"
                           placeholder="Cari nama guru pembimbing atau pesan..."
                           class="w-full text-xs pl-9 pr-3 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:border-[#0F7A66]">
                </div>
                <button type="button"
                        onclick="document.getElementById('admin-guru-adv-filters')?.classList.toggle('is-open')"
                        class="msg-mobile-flex items-center gap-1 px-3 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold shrink-0 cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
                    @if(!empty($filters['status']))
                        <span class="w-4 h-4 rounded-full bg-[#0B2B25] text-[#C6F26B] text-[9px] font-black flex items-center justify-center">1</span>
                    @endif
                </button>
            </div>

            <div id="admin-guru-adv-filters" class="msg-advanced-filters {{ !empty($filters['status']) ? 'is-open' : '' }} gap-2 lg:flex lg:items-center lg:gap-2.5">
                <select name="status" class="text-xs font-semibold rounded-xl bg-slate-50 border border-slate-200 px-3 py-2.5 text-slate-700">
                    <option value="">Semua Guru</option>
                    <option value="unread" @selected(($filters['status'] ?? '') === 'unread')>Belum Dibaca</option>
                    <option value="waiting" @selected(($filters['status'] ?? '') === 'waiting')>Menunggu Balasan</option>
                </select>

                <div class="flex items-center gap-2">
                    <button type="submit" class="flex-1 lg:flex-none px-4 py-2.5 rounded-xl bg-[#0B2B25] hover:bg-[#124037] text-white text-xs font-extrabold cursor-pointer transition-colors">
                        Terapkan
                    </button>
                    @if(!empty($filters['search']) || !empty($filters['status']))
                        <a href="{{ route('adminsekolah.messages', ['tab' => 'guru']) }}" class="px-3 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">
                            Reset
                        </a>
                    @endif
                </div>
            </div>
        </form>

        <!-- Split Inbox Guru + Chat Pane -->
        <div class="msg-split-grid grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
            <div class="msg-list-col msg-hide-when-chat-open lg:col-span-5 bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between">
                    <h2 class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Daftar Guru Pembimbing ({{ $staffThreads->count() }})</h2>
                </div>

                @if($staffThreads->isEmpty())
                    <div class="p-8 text-center space-y-2">
                        <p class="text-xs font-bold text-slate-700">Belum ada guru pembimbing ditemukan</p>
                        <p class="text-[11px] text-slate-500">Tambahkan guru pembimbing aktif terlebih dahulu untuk mulai berkirim pesan.</p>
                    </div>
                @else
                    <div data-staff-thread-list class="msg-list-scroll divide-y divide-slate-100 max-h-[680px] overflow-y-auto">
                        @foreach($staffThreads as $thread)
                            @php
                                $isSelected = $selectedTeacher && (int) $selectedTeacher->id === (int) $thread->teacher_id;
                                $tName = $thread->teacher->user?->name ?? 'Guru #' . $thread->teacher_id;
                                $tMeta = $thread->teacher->nip ? 'NIP: ' . $thread->teacher->nip : ($thread->teacher->user?->email ?? '');
                                $tInitials = collect(explode(' ', trim($tName)))->filter()->take(2)->map(fn ($w) => strtoupper(mb_substr($w, 0, 1)))->implode('') ?: 'GR';
                            @endphp
                            <a href="{{ route('adminsekolah.messages', array_merge(array_filter($filters), ['tab' => 'guru', 'teacher' => $thread->teacher_id])) }}#staff-chat-pane-anchor"
                               data-staff-thread-teacher="{{ $thread->teacher_id }}"
                               class="flex items-start gap-3 px-4 py-3.5 transition-colors {{ $isSelected ? 'bg-[#DDF3EC]/70 border-l-4 border-l-[#0B2B25]' : 'hover:bg-slate-50 active:bg-slate-100/80' }}">
                                <div class="w-10 h-10 rounded-2xl {{ $thread->unread_count > 0 ? 'bg-[#0B2B25] text-[#C6F26B]' : 'bg-[#EBF6F0] text-[#0B5E4E]' }} font-display font-extrabold text-xs flex items-center justify-center shrink-0 mt-0.5">
                                    {{ $tInitials }}
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="min-w-0 flex-1">
                                            <p class="text-xs font-extrabold text-slate-900 truncate">{{ $tName }}</p>
                                            @if($tMeta)
                                                <p class="text-[10.5px] text-slate-500 truncate">{{ $tMeta }}</p>
                                            @endif
                                        </div>
                                        <div class="flex flex-col items-end gap-1 shrink-0">
                                            <span data-thread-time class="text-[10px] text-slate-400 font-medium">
                                                {{ $thread->last_activity_at ? $thread->last_activity_at->diffForHumans(null, true) : '' }}
                                            </span>
                                            @if($thread->unread_count > 0)
                                                <span data-thread-unread class="min-w-[20px] h-5 px-1.5 rounded-full bg-rose-500 text-white text-[10px] font-black flex items-center justify-center">
                                                    {{ $thread->unread_count }}
                                                </span>
                                            @else
                                                <span data-thread-unread class="hidden min-w-[20px] h-5 px-1.5 rounded-full bg-rose-500 text-white text-[10px] font-black flex items-center justify-center">0</span>
                                                @if($thread->is_waiting_reply)
                                                    <span data-thread-waiting class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[9.5px] font-extrabold">
                                                        Perlu dibalas
                                                    </span>
                                                @endif
                                            @endif
                                        </div>
                                    </div>

                                    <p data-thread-snippet class="text-[11.5px] text-slate-600 line-clamp-2 mt-1 leading-relaxed">
                                        @if($thread->latest_message)
                                            @if($thread->latest_message->isFromAdmin())
                                                <span class="font-bold text-amber-800">Admin:</span>
                                            @endif
                                            {{ $thread->latest_message->body }}
                                        @else
                                            <span class="italic text-slate-400">Ketuk untuk mulai chat privat</span>
                                        @endif
                                    </p>
                                </div>
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="msg-chat-col lg:col-span-7">
                <x-messages.staff-chat-pane
                    :teacher="$selectedTeacher"
                    :messages="$staffMessages"
                    :replyRoute="$selectedTeacher ? route('adminsekolah.staff-messages.reply', $selectedTeacher) : null"
                    :markReadRoute="$selectedTeacher ? route('adminsekolah.staff-messages.mark-read', $selectedTeacher) : null"
                    :backUrl="$backToListUrl"
                    viewerRole="admin-sekolah"
                />
            </div>
        </div>
    @else
        <!-- Desktop KPI Metrics: Pesan Siswa -->
        <div class="msg-desktop-only admin-kpi-grid grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4">
            <x-stat-card title="Total Percakapan" :value="$stats['total_threads']" subtitle="Siswa yang menghubungi sekolah" color="indigo">
                <x-slot:icon>
                    <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                </x-slot:icon>
            </x-stat-card>

            <x-stat-card title="Belum Dibaca Admin" :value="$stats['unread_messages']" subtitle="Pesan siswa belum ditinjau" :color="$stats['unread_messages'] > 0 ? 'rose' : 'emerald'">
                <x-slot:icon>
                    <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                </x-slot:icon>
            </x-stat-card>

            <x-stat-card title="Menunggu Balasan" :value="$stats['waiting_reply']" subtitle="Belum dijawab guru/admin" :color="$stats['waiting_reply'] > 0 ? 'amber' : 'emerald'">
                <x-slot:icon>
                    <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </x-slot:icon>
            </x-stat-card>

            <x-stat-card title="Total Pesan Sekolah" :value="$stats['total_messages']" subtitle="Seluruh riwayat komunikasi" color="emerald">
                <x-slot:icon>
                    <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 8h2a2 2 0 012 2v6a2 2 0 01-2 2h-2v4l-4-4H9a1.994 1.994 0 01-1.414-.586m0 0L11 14h4a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2v4l.586-.586z"/></svg>
                </x-slot:icon>
            </x-stat-card>
        </div>

        <!-- Filter Bar (Ringkas 1-baris + toggle filter di mobile, grid penuh di desktop) -->
        <form method="GET" action="{{ route('adminsekolah.messages') }}"
              class="msg-hide-when-chat-open bg-white rounded-2xl lg:rounded-3xl border border-slate-200/80 shadow-xs p-3 lg:p-4 space-y-2.5 lg:space-y-0 lg:grid lg:grid-cols-12 lg:gap-3 lg:items-center">
            <input type="hidden" name="tab" value="siswa">
            <div class="flex items-center gap-2 lg:col-span-4">
                <div class="relative flex-1">
                    <svg class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <input type="text" name="search" value="{{ $filters['search'] ?? '' }}"
                           placeholder="Cari siswa, DU/DI, guru, atau pesan..."
                           class="w-full text-xs pl-9 pr-3 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:border-[#0F7A66]">
                </div>
                <button type="button"
                        onclick="document.getElementById('admin-siswa-adv-filters')?.classList.toggle('is-open')"
                        class="msg-mobile-flex items-center gap-1 px-3 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold shrink-0 cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
                    @if($activeAdvFiltersCount > 0)
                        <span class="w-4 h-4 rounded-full bg-[#0B2B25] text-[#C6F26B] text-[9px] font-black flex items-center justify-center">{{ $activeAdvFiltersCount }}</span>
                    @endif
                </button>
            </div>

            <div id="admin-siswa-adv-filters" class="msg-advanced-filters {{ $activeAdvFiltersCount > 0 ? 'is-open' : '' }} gap-2 lg:col-span-8 lg:grid lg:grid-cols-8 lg:gap-3 lg:items-center">
                <select name="teacher_id" class="lg:col-span-3 text-xs font-semibold rounded-xl bg-slate-50 border border-slate-200 px-3 py-2.5 text-slate-700">
                    <option value="">Semua Guru Pembimbing</option>
                    @foreach($teachers as $t)
                        <option value="{{ $t->id }}" @selected((string) ($filters['teacher_id'] ?? '') === (string) $t->id)>
                            {{ $t->user?->name ?? 'Guru #' . $t->id }}
                        </option>
                    @endforeach
                </select>

                <select name="template" class="lg:col-span-2 text-xs font-semibold rounded-xl bg-slate-50 border border-slate-200 px-3 py-2.5 text-slate-700">
                    <option value="">Semua Template</option>
                    @foreach($templates as $key => $tpl)
                        <option value="{{ $key }}" @selected(($filters['template'] ?? '') === $key)>{{ $tpl['short'] }}</option>
                    @endforeach
                </select>

                <select name="status" class="lg:col-span-2 text-xs font-semibold rounded-xl bg-slate-50 border border-slate-200 px-3 py-2.5 text-slate-700">
                    <option value="">Semua Status</option>
                    <option value="active" @selected(($filters['status'] ?? '') === 'active')>Sesi Aktif</option>
                    <option value="closed" @selected(($filters['status'] ?? '') === 'closed')>Sesi Selesai</option>
                    <option value="unread" @selected(($filters['status'] ?? '') === 'unread')>Belum Dibaca</option>
                    <option value="waiting" @selected(($filters['status'] ?? '') === 'waiting')>Menunggu Balasan</option>
                </select>

                <div class="lg:col-span-1 flex items-center gap-1.5">
                    <button type="submit" class="w-full px-3 py-2.5 rounded-xl bg-[#0B2B25] hover:bg-[#124037] text-white text-xs font-extrabold cursor-pointer transition-colors">
                        Filter
                    </button>
                </div>
            </div>
        </form>

        <!-- Split Inbox + Conversation -->
        <div class="msg-split-grid grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
            <!-- Daftar Semua Percakapan Sekolah -->
            <div class="msg-list-col msg-hide-when-chat-open lg:col-span-5 bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between">
                    <h2 class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Semua Percakapan ({{ method_exists($threads, 'total') ? $threads->total() : $threads->count() }})</h2>
                    @if(!empty($filters['search']) || !empty($filters['teacher_id']) || !empty($filters['template']) || !empty($filters['status']))
                        <a href="{{ route('adminsekolah.messages') }}" class="text-[11px] font-bold text-[#0B5E4E] hover:underline">Reset</a>
                    @endif
                </div>

                @if($threads->isEmpty())
                    <div class="p-8 text-center space-y-2">
                        <p class="text-xs font-bold text-slate-700">Belum ada percakapan siswa</p>
                        <p class="text-[11px] text-slate-500">Seluruh pesan yang dikirim siswa ke guru pembimbing akan muncul di sini.</p>
                    </div>
                @else
                    <div data-thread-list class="msg-list-scroll divide-y divide-slate-100 max-h-[680px] overflow-y-auto">
                        @foreach($threads as $thread)
                            @php
                                $isSelected = $selectedSpkl && (int) $selectedSpkl->id === (int) $thread->student_pkl_id;
                                $sName = $thread->spkl->student?->user?->name ?? 'Siswa PKL';
                                $sClass = $thread->spkl->student?->class?->name ?? '-';
                                $cName = $thread->spkl->company?->name ?? 'DU/DI';
                                $tName = $thread->spkl->teacher?->user?->name ?? 'Belum ada guru';
                                $sInitials = collect(explode(' ', trim($sName)))->filter()->take(2)->map(fn ($w) => strtoupper(mb_substr($w, 0, 1)))->implode('') ?: 'SW';
                            @endphp
                            <a href="{{ route('adminsekolah.messages', array_merge(array_filter($filters), ['tab' => 'siswa', 'spkl' => $thread->student_pkl_id])) }}#chat-pane-anchor"
                               data-thread-spkl="{{ $thread->student_pkl_id }}"
                               class="flex items-start gap-3 px-4 py-3.5 transition-colors {{ $isSelected ? 'bg-[#DDF3EC]/70 border-l-4 border-l-[#0B2B25]' : 'hover:bg-slate-50 active:bg-slate-100/80' }}">
                                <div class="w-10 h-10 rounded-2xl {{ $thread->unread_count > 0 ? 'bg-[#0B2B25] text-[#C6F26B]' : 'bg-[#EBF6F0] text-[#0B5E4E]' }} font-display font-extrabold text-xs flex items-center justify-center shrink-0 mt-0.5">
                                    {{ $sInitials }}
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                <span class="text-xs font-extrabold text-slate-900 truncate">{{ $sName }}</span>
                                                <span class="text-[10px] font-bold text-slate-500">({{ $sClass }})</span>
                                            </div>
                                            <p class="text-[10.5px] text-slate-500 truncate">
                                                {{ $cName }} · <span class="font-semibold text-slate-700">{{ $tName }}</span>
                                            </p>
                                        </div>
                                        <div class="flex flex-col items-end gap-1 shrink-0">
                                            <span data-thread-time class="text-[10px] text-slate-400 font-medium">
                                                {{ $thread->last_activity_at?->diffForHumans(null, true) }}
                                            </span>
                                            @if($thread->unread_count > 0)
                                                <span data-thread-unread class="min-w-[20px] h-5 px-1.5 rounded-full bg-rose-500 text-white text-[10px] font-black flex items-center justify-center">
                                                    {{ $thread->unread_count }}
                                                </span>
                                            @else
                                                <span data-thread-unread class="hidden min-w-[20px] h-5 px-1.5 rounded-full bg-rose-500 text-white text-[10px] font-black flex items-center justify-center">0</span>
                                                @if($thread->is_waiting_reply)
                                                    <span data-thread-waiting class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[9.5px] font-extrabold">
                                                        Perlu balas
                                                    </span>
                                                @endif
                                            @endif
                                        </div>
                                    </div>

                                    <div class="mt-1.5 flex items-center gap-1.5 flex-wrap">
                                        @if($thread->latest_session?->isClosed())
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[9.5px] font-extrabold bg-slate-100 text-slate-600 border border-slate-200">
                                                <svg class="w-2.5 h-2.5 text-emerald-700" fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                                <span>Selesai</span>
                                            </span>
                                        @else
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[9.5px] font-extrabold bg-emerald-50 text-emerald-800 border border-emerald-200/80">
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                                <span>Aktif</span>
                                            </span>
                                        @endif
                                        @if($thread->latest_template_meta)
                                            <span class="inline-flex px-2 py-0.5 rounded-full text-[9.5px] font-extrabold border {{ $thread->latest_template_meta['badge_class'] }}">
                                                {{ $thread->latest_template_meta['label'] }}
                                            </span>
                                        @endif
                                    </div>

                                    @if($thread->latest_session?->subject)
                                        <p class="text-[11px] font-extrabold text-slate-800 truncate mt-1">
                                            {{ $thread->latest_session->subject }}
                                        </p>
                                    @endif

                                    <p data-thread-snippet class="text-[11.5px] text-slate-600 line-clamp-2 mt-1 leading-relaxed">
                                        @if($thread->latest_message->isFromAdmin())
                                            <span class="font-bold text-amber-800">Admin:</span>
                                        @elseif($thread->latest_message->isFromTeacher())
                                            <span class="font-bold text-[#0B5E4E]">Guru:</span>
                                        @endif
                                        {{ $thread->latest_message->body }}
                                    </p>
                                </div>
                            </a>
                        @endforeach
                    </div>
                    @if(method_exists($threads, 'hasPages') && $threads->hasPages())
                        <div class="p-3 border-t border-slate-100 bg-slate-50/50">
                            {{ $threads->links() }}
                        </div>
                    @endif
                @endif
            </div>

            <!-- Panel Percakapan Aktif + Form Balas Admin -->
            <div class="msg-chat-col lg:col-span-7">
                <x-messages.chat-pane
                    :selectedSpkl="$selectedSpkl"
                    :sessions="$sessions ?? collect()"
                    :selectedSession="$selectedSession ?? null"
                    :messages="$messages"
                    :replyRoute="$selectedSpkl ? route('adminsekolah.messages.reply', $selectedSpkl) : null"
                    :markReadRoute="$selectedSpkl ? route('adminsekolah.messages.mark-read', $selectedSpkl) : null"
                    :closeSessionRoute="($selectedSession ?? null) && $selectedSession->isOpen() ? route('adminsekolah.messages.sessions.close', $selectedSession) : null"
                    :sessionSwitchBaseUrl="$selectedSpkl ? route('adminsekolah.messages', array_merge(array_filter($filters), ['tab' => 'siswa', 'spkl' => $selectedSpkl->id])) : null"
                    :backUrl="$backToListUrl"
                    viewerRole="admin-sekolah"
                />
            </div>
        </div>
    @endif

</div>
@endsection
