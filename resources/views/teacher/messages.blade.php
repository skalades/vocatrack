@extends(\App\Services\DeviceService::teacherLayout())

@section('page_title', $activeTab === 'admin' ? 'Pesan Admin Sekolah' : 'Pesan Siswa Bimbingan')
@section('page_subtitle', $activeTab === 'admin' ? 'Koordinasi privat 2 arah dengan Admin Sekolah' : 'Komunikasi 2 arah dengan siswa bimbingan PKL terkait kendala kerja, aplikasi, maupun jadwal')

@section('content')
@php
    $hasSelectedStudentChat = $activeTab === 'siswa' && $selectedSpkl !== null;
    $activeAdvFiltersCount = collect([
        $filters['template'] ?? null,
        $filters['status'] ?? null,
    ])->filter()->count();
    $backToStudentListUrl = route('guru.messages', array_merge(array_filter($filters), ['tab' => 'siswa']));
@endphp

<div data-msg-shell data-no-reveal data-mobile-has-chat="{{ $hasSelectedStudentChat ? '1' : '0' }}" class="w-full space-y-3.5 lg:space-y-6">

    <!-- Hero Header -->
    <div class="msg-hide-when-chat-open">
        <x-page-header
            :title="$activeTab === 'admin' ? 'Pesan Admin Sekolah' : 'Pesan Siswa Bimbingan'"
            :subtitle="$activeTab === 'admin' ? 'Ruang komunikasi privat 2 arah antara Anda dan Admin Sekolah untuk koordinasi internal PKL (tidak terlihat siswa).' : 'Baca dan balas pesan dari siswa bimbingan Anda secara langsung. Percakapan bersifat privat antara siswa, guru pembimbing, dan admin sekolah.'"
            badge="KOMUNIKASI BIMBINGAN"
        >
            @if($activeTab === 'siswa' && $assignedSpkls->isNotEmpty())
                <form method="GET" action="{{ route('guru.messages') }}" class="flex items-center gap-2">
                    <input type="hidden" name="tab" value="siswa">
                    <select name="spkl" onchange="if(this.value) this.form.submit()"
                            class="text-xs font-bold rounded-xl border border-white/20 bg-white/10 text-white px-3 py-2 focus:outline-none focus:bg-[#0B2B25]">
                        <option value="" class="text-slate-800">+ Buka Chat Siswa...</option>
                        @foreach($assignedSpkls as $item)
                            <option value="{{ $item->id }}" class="text-slate-800" @selected($selectedSpkl && $selectedSpkl->id === $item->id)>
                                {{ $item->student?->user?->name ?? 'Siswa' }} ({{ $item->student?->class?->name ?? '-' }})
                            </option>
                        @endforeach
                    </select>
                </form>
            @endif
        </x-page-header>
    </div>

    <!-- Tab Switcher: Pesan Siswa vs Pesan Admin Sekolah -->
    <div class="msg-hide-when-chat-open">
        <div class="msg-tabs bg-white rounded-2xl border border-slate-200/80 shadow-xs p-1.5 inline-flex items-center gap-1.5">
            <a href="{{ route('guru.messages', ['tab' => 'siswa']) }}"
               class="inline-flex items-center justify-center gap-2 px-3.5 sm:px-4 py-2.5 rounded-xl text-xs font-extrabold transition-all {{ $activeTab === 'siswa' ? 'bg-[#0B2B25] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100' }}">
                <svg class="w-4 h-4 shrink-0 {{ $activeTab === 'siswa' ? 'text-[#C6F26B]' : 'text-slate-400' }}" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                <span class="truncate">Pesan Siswa</span>
                <span data-tab-student-unread class="{{ ($studentUnreadTotal ?? 0) > 0 ? '' : 'hidden' }} min-w-[20px] h-5 px-1.5 rounded-full bg-rose-500 text-white text-[10px] font-black inline-flex items-center justify-center shrink-0">
                    {{ ($studentUnreadTotal ?? 0) > 99 ? '99+' : ($studentUnreadTotal ?? 0) }}
                </span>
            </a>

            <a href="{{ route('guru.messages', ['tab' => 'admin']) }}"
               class="inline-flex items-center justify-center gap-2 px-3.5 sm:px-4 py-2.5 rounded-xl text-xs font-extrabold transition-all {{ $activeTab === 'admin' ? 'bg-[#0B2B25] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100' }}">
                <svg class="w-4 h-4 shrink-0 {{ $activeTab === 'admin' ? 'text-[#C6F26B]' : 'text-slate-400' }}" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                <span class="truncate">Pesan Admin</span>
                <span data-tab-staff-unread class="{{ ($adminUnreadTotal ?? 0) > 0 ? '' : 'hidden' }} min-w-[20px] h-5 px-1.5 rounded-full bg-rose-500 text-white text-[10px] font-black inline-flex items-center justify-center shrink-0">
                    {{ ($adminUnreadTotal ?? 0) > 99 ? '99+' : ($adminUnreadTotal ?? 0) }}
                </span>
            </a>
        </div>
    </div>

    @if($activeTab === 'admin')
        <div class="max-w-4xl">
            <x-messages.staff-chat-pane
                :teacher="$teacher"
                :messages="$staffMessages"
                :replyRoute="route('guru.staff-messages.reply')"
                :markReadRoute="route('guru.staff-messages.mark-read')"
                viewerRole="guru-pembimbing"
            />
        </div>
    @else
        <!-- Compact Mobile KPI Strip -->
        <div class="msg-mobile-only msg-hide-when-chat-open">
            <div class="grid grid-cols-3 gap-2">
                <div class="bg-white rounded-2xl border border-slate-200/80 px-3 py-2.5 text-center shadow-2xs">
                    <p class="text-[10px] font-bold text-slate-500 truncate">Percakapan</p>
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

        <!-- Desktop KPI Metrics -->
        <div class="msg-desktop-only teacher-kpi-grid grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4">
            <x-stat-card title="Total Percakapan" :value="$stats['total_threads']" subtitle="Siswa yang mengirim pesan" color="indigo">
                <x-slot:icon>
                    <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                </x-slot:icon>
            </x-stat-card>

            <x-stat-card title="Belum Dibaca" :value="$stats['unread_messages']" subtitle="Pesan baru dari siswa" :color="$stats['unread_messages'] > 0 ? 'rose' : 'emerald'">
                <x-slot:icon>
                    <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                </x-slot:icon>
            </x-stat-card>

            <x-stat-card title="Menunggu Balasan" :value="$stats['waiting_reply']" subtitle="Pesan terakhir dari siswa" :color="$stats['waiting_reply'] > 0 ? 'amber' : 'emerald'">
                <x-slot:icon>
                    <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </x-slot:icon>
            </x-stat-card>

            <x-stat-card title="Total Pesan" :value="$stats['total_messages']" subtitle="Seluruh riwayat komunikasi" color="emerald">
                <x-slot:icon>
                    <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 8h2a2 2 0 012 2v6a2 2 0 01-2 2h-2v4l-4-4H9a1.994 1.994 0 01-1.414-.586m0 0L11 14h4a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2v4l.586-.586z"/></svg>
                </x-slot:icon>
            </x-stat-card>
        </div>

        <!-- Filter Bar -->
        <form method="GET" action="{{ route('guru.messages') }}"
              class="msg-hide-when-chat-open bg-white rounded-2xl lg:rounded-3xl border border-slate-200/80 shadow-xs p-3 lg:p-4 space-y-2.5 lg:space-y-0 lg:flex lg:gap-3 lg:items-center">
            <input type="hidden" name="tab" value="siswa">
            <div class="flex items-center gap-2 flex-1">
                <div class="relative flex-1">
                    <svg class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <input type="text" name="search" value="{{ $filters['search'] ?? '' }}"
                           placeholder="Cari nama siswa, DU/DI, atau pesan..."
                           class="w-full text-xs pl-9 pr-3 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:border-[#0F7A66]">
                </div>
                <button type="button"
                        onclick="document.getElementById('guru-siswa-adv-filters')?.classList.toggle('is-open')"
                        class="msg-mobile-flex items-center gap-1 px-3 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold shrink-0 cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
                    @if($activeAdvFiltersCount > 0)
                        <span class="w-4 h-4 rounded-full bg-[#0B2B25] text-[#C6F26B] text-[9px] font-black flex items-center justify-center">{{ $activeAdvFiltersCount }}</span>
                    @endif
                </button>
            </div>

            <div id="guru-siswa-adv-filters" class="msg-advanced-filters {{ $activeAdvFiltersCount > 0 ? 'is-open' : '' }} gap-2 lg:flex lg:items-center lg:gap-2.5">
                <select name="template" class="text-xs font-semibold rounded-xl bg-slate-50 border border-slate-200 px-3 py-2.5 text-slate-700">
                    <option value="">Semua Kategori Template</option>
                    @foreach($templates as $key => $tpl)
                        <option value="{{ $key }}" @selected(($filters['template'] ?? '') === $key)>{{ $tpl['label'] }}</option>
                    @endforeach
                </select>

                <select name="status" class="text-xs font-semibold rounded-xl bg-slate-50 border border-slate-200 px-3 py-2.5 text-slate-700">
                    <option value="">Semua Status</option>
                    <option value="active" @selected(($filters['status'] ?? '') === 'active')>Sesi Aktif</option>
                    <option value="closed" @selected(($filters['status'] ?? '') === 'closed')>Sesi Selesai</option>
                    <option value="unread" @selected(($filters['status'] ?? '') === 'unread')>Belum Dibaca</option>
                    <option value="waiting" @selected(($filters['status'] ?? '') === 'waiting')>Menunggu Balasan</option>
                </select>

                <div class="flex items-center gap-2">
                    <button type="submit" class="flex-1 lg:flex-none px-4 py-2.5 rounded-xl bg-[#0B2B25] hover:bg-[#124037] text-white text-xs font-extrabold cursor-pointer transition-colors">
                        Filter
                    </button>
                    @if(!empty($filters['search']) || !empty($filters['template']) || !empty($filters['status']))
                        <a href="{{ route('guru.messages', ['tab' => 'siswa']) }}" class="px-3 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">
                            Reset
                        </a>
                    @endif
                </div>
            </div>
        </form>

        <!-- Split Inbox + Conversation -->
        <div class="msg-split-grid grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
            <!-- Daftar Percakapan -->
            <div class="msg-list-col msg-hide-when-chat-open lg:col-span-5 bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between">
                    <h2 class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Daftar Percakapan ({{ method_exists($threads, 'total') ? $threads->total() : $threads->count() }})</h2>
                </div>

                @if($threads->isEmpty())
                    <div class="p-8 text-center space-y-2">
                        <p class="text-xs font-bold text-slate-700">Belum ada pesan masuk</p>
                        <p class="text-[11px] text-slate-500">Pesan dari siswa bimbingan Anda akan muncul di sini secara otomatis.</p>
                    </div>
                @else
                    <div data-thread-list class="msg-list-scroll divide-y divide-slate-100 max-h-[680px] overflow-y-auto">
                        @foreach($threads as $thread)
                            @php
                                $isSelected = $selectedSpkl && (int) $selectedSpkl->id === (int) $thread->student_pkl_id;
                                $sName = $thread->spkl->student?->user?->name ?? 'Siswa PKL';
                                $sClass = $thread->spkl->student?->class?->name ?? '-';
                                $cName = $thread->spkl->company?->name ?? 'DU/DI';
                                $sInitials = collect(explode(' ', trim($sName)))->filter()->take(2)->map(fn ($w) => strtoupper(mb_substr($w, 0, 1)))->implode('') ?: 'SW';
                            @endphp
                            <a href="{{ route('guru.messages', array_merge(array_filter($filters), ['tab' => 'siswa', 'spkl' => $thread->student_pkl_id])) }}#chat-pane-anchor"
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
                                            <p class="text-[11px] text-slate-500 truncate">{{ $cName }}</p>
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
                                        @if(!$thread->latest_message->isFromStudent())
                                            @php
                                                $staffLabel = $thread->latest_message->isFromAdmin()
                                                    ? 'Admin:'
                                                    : ((int) $thread->latest_message->sender_id === (int) auth()->id() ? 'Anda:' : ($thread->latest_message->sender?->name . ':'));
                                            @endphp
                                            <span class="font-bold text-[#0B5E4E]">{{ $staffLabel }}</span>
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

            <!-- Panel Percakapan Aktif -->
            <div class="msg-chat-col lg:col-span-7">
                <x-messages.chat-pane
                    :selectedSpkl="$selectedSpkl"
                    :sessions="$sessions ?? collect()"
                    :selectedSession="$selectedSession ?? null"
                    :messages="$messages"
                    :replyRoute="$selectedSpkl ? route('guru.messages.reply', $selectedSpkl) : null"
                    :markReadRoute="$selectedSpkl ? route('guru.messages.mark-read', $selectedSpkl) : null"
                    :closeSessionRoute="($selectedSession ?? null) && $selectedSession->isOpen() ? route('guru.messages.sessions.close', $selectedSession) : null"
                    :sessionSwitchBaseUrl="$selectedSpkl ? route('guru.messages', array_merge(array_filter($filters), ['tab' => 'siswa', 'spkl' => $selectedSpkl->id])) : null"
                    :backUrl="$backToStudentListUrl"
                    viewerRole="guru-pembimbing"
                />
            </div>
        </div>
    @endif

</div>
@endsection
