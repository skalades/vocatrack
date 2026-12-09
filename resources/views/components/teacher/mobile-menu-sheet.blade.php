@php
    $user = auth()->user();
    $teacher = $user?->teacher;
    $school = $user?->school;
    $spklIds = $teacher ? $teacher->studentPkls()->pluck('id') : collect();

    $pendingResets = $teacher ? \App\Models\StudentPasswordResetRequest::where('teacher_id', $teacher->id)->where('status', 'pending')->count() : 0;
    $pendingJournals = $spklIds->isNotEmpty() ? \App\Models\Journal::whereIn('student_pkl_id', $spklIds)->where('status', 'review_guru')->count() : 0;
    $pendingRequests = $spklIds->isNotEmpty() ? \App\Models\AttendanceRequest::whereIn('student_pkl_id', $spklIds)->forTeacherReview()->where('status', 'pending')->count() : 0;
    $openIncidents = $spklIds->isNotEmpty() ? \App\Models\IncidentReport::whereIn('student_pkl_id', $spklIds)->whereIn('status', ['submitted', 'in_progress'])->count() : 0;
    $unreadMessages = $teacher ? app(\App\Services\StaffMessageService::class)->countTotalUnreadForTeacher($teacher) : 0;

    $isKajurPortal = $user?->isKajur() && request()->is('kajur*');
    $isWaliKelasPortal = $user?->isWaliKelas() && request()->is('wali-kelas*');

    if ($isKajurPortal) {
        $portalTitle = 'Menu Kepala Jurusan';
        $portalSub = ($user->headedMajor()?->code ?? 'Jurusan') . ' • 9 Modul';
        $sheetGroups = [
            'Manajemen Jurusan' => [
                ['kajur.dashboard', 'kajur.dashboard', 'Beranda', 'dashboard ringkasan jurusan', 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6', 'bg-emerald-50 text-emerald-700', 0],
                ['kajur.companies', 'kajur.companies*', 'Mitra DU/DI', 'perusahaan gps industri', 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4', 'bg-sky-50 text-sky-700', 0],
                ['kajur.students', 'kajur.students*', 'Siswa & Plot', 'plotting penempatan', 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z', 'bg-indigo-50 text-indigo-700', 0],
                ['kajur.competencies', 'kajur.competencies*', 'Capaian CP', 'kompetensi kurikulum', 'M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253', 'bg-orange-50 text-orange-700', 0],
            ],
            'Monitoring & Evaluasi' => [
                ['kajur.compliance-analytics', 'kajur.compliance-analytics*', 'Analitik PKL', 'analitik kepatuhan kelas guru dudi pdf csv', 'M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z', 'bg-emerald-50 text-emerald-800', 0],
                ['kajur.attendance', 'kajur.attendance*', 'Presensi', 'absensi kehadiran', 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z', 'bg-teal-50 text-teal-700', 0],
                ['kajur.journals', 'kajur.journals*', 'Jurnal', 'logbook override', 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z', 'bg-amber-50 text-amber-700', 0],
                ['kajur.supervisions', 'kajur.supervisions*', 'Supervisi', 'monitoring kunjungan', 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2', 'bg-blue-50 text-blue-700', 0],
                ['kajur.grades', 'kajur.grades*', 'Rekap Nilai', 'nilai rapor sertifikat', 'M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z', 'bg-purple-50 text-purple-700', 0],
            ],
        ];
    } elseif ($isWaliKelasPortal) {
        $portalTitle = 'Menu Wali Kelas';
        $portalSub = ($user->primaryHomeroomClass()?->name ?? 'Rombel') . ' • 7 Modul';
        $sheetGroups = [
            'Pemantauan Rombel' => [
                ['walikelas.dashboard', 'walikelas.dashboard', 'Beranda', 'dashboard kelas ringkasan', 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6', 'bg-emerald-50 text-emerald-700', 0],
                ['walikelas.students', 'walikelas.students*', 'Siswa', 'plotting status pkl', 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z', 'bg-indigo-50 text-indigo-700', 0],
                ['walikelas.attendance', 'walikelas.attendance*', 'Presensi', 'absensi rombel', 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z', 'bg-teal-50 text-teal-700', 0],
                ['walikelas.journals', 'walikelas.journals*', 'Jurnal', 'logbook harian', 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z', 'bg-amber-50 text-amber-700', 0],
            ],
            'Pembinaan & Orang Tua' => [
                ['walikelas.incidents', 'walikelas.incidents*', 'Kendala', 'aduan pembinaan sos', 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z', 'bg-rose-50 text-rose-700', 0],
                ['walikelas.parent-links', 'walikelas.parent-links*', 'Link Ortu', 'orang tua portal', 'M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1', 'bg-pink-50 text-pink-700', 0],
                ['walikelas.grades', 'walikelas.grades*', 'Rekap Nilai', 'nilai kelas', 'M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z', 'bg-purple-50 text-purple-700', 0],
            ],
        ];
    } else {
        $portalTitle = 'Menu Guru Pembimbing';
        $portalSub = ($school?->name ?? 'VokaTrack') . ' • 13 Modul';
        $sheetGroups = [
            'Bimbingan Harian' => [
                ['guru.dashboard', 'guru.dashboard', 'Beranda', 'dashboard ringkasan', 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6', 'bg-emerald-50 text-emerald-700', 0],
                ['guru.monitoring', 'guru.monitoring*', 'Presensi', 'monitoring absensi harian', 'M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z', 'bg-teal-50 text-teal-700', 0],
                ['guru.journals', 'guru.journals*', 'Jurnal', 'review logbook validasi', 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z', 'bg-amber-50 text-amber-700', $pendingJournals],
                ['guru.requests', 'guru.requests*', 'Izin/Sakit', 'permohonan dispensasi', 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z', 'bg-sky-50 text-sky-700', $pendingRequests],
                ['guru.messages', 'guru.messages*', 'Pesan Siswa', 'chat pesan komunikasi kendala', 'M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z', 'bg-emerald-50 text-emerald-700', $unreadMessages],
                ['guru.students', 'guru.students*', 'Siswa', 'binaan reset sandi', 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z', 'bg-indigo-50 text-indigo-700', $pendingResets],
                ['guru.incidents', 'guru.incidents*', 'Kendala', 'aduan laporan', 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z', 'bg-rose-50 text-rose-700', $openIncidents],
            ],
            'Supervisi, Nilai & Komunikasi' => [
                ['guru.assessments', 'guru.assessments*', 'Penilaian', 'nilai akhir laporan', 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2', 'bg-purple-50 text-purple-700', 0],
                ['guru.supervisions', 'guru.supervisions*', 'Supervisi', 'kunjungan berita acara', 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z', 'bg-blue-50 text-blue-700', 0],
                ['guru.reports', 'guru.reports*', 'Laporan PDF', 'ekspor unduh cetak', 'M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z', 'bg-emerald-50 text-emerald-800', 0],
                ['guru.announcements', 'guru.announcements*', 'Pengumuman', 'siaran berita arahan', 'M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z', 'bg-amber-50 text-amber-800', 0],
                ['guru.parent-links', 'guru.parent-links*', 'Link Ortu', 'orang tua portal token', 'M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1', 'bg-pink-50 text-pink-700', 0],
                ['guru.map', 'guru.map*', 'Peta PKL', 'map sebaran dudi', 'M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7', 'bg-lime-100 text-lime-800', 0],
            ],
        ];
    }
@endphp

<!-- ====================================================================== -->
<!-- GURU / WALI KELAS / KAJUR INTERACTIVE BOTTOM SHEET APP LAUNCHER        -->
<!-- ====================================================================== -->
<div id="teacher-menu-sheet-backdrop"
     onclick="closeTeacherMenuSheet()"
     class="fixed inset-0 z-[65] bg-slate-950/60 backdrop-blur-xs hidden opacity-0 transition-opacity duration-250">
</div>

<div id="teacher-menu-sheet"
     role="dialog"
     aria-modal="true"
     aria-label="Menu Lengkap Portal Guru"
     class="fixed bottom-0 inset-x-0 z-[68] mx-auto w-full max-w-[440px] bg-[#F8FAF9] rounded-t-[28px] shadow-[0_-16px_48px_rgba(7,30,26,0.35)] border-t border-white/60 translate-y-full transition-transform duration-300 ease-out flex flex-col max-h-[86dvh] hidden">

    <!-- Drag Handle & Top Header -->
    <div class="px-4 pt-3 pb-3 bg-white rounded-t-[28px] border-b border-slate-200/70 shrink-0 space-y-3">
        <div class="w-10 h-1 rounded-full bg-slate-300 mx-auto"></div>

        <div class="flex items-center justify-between gap-2">
            <div class="min-w-0">
                <h3 class="font-display text-sm font-extrabold text-[#0B2B25] leading-tight">{{ $portalTitle }}</h3>
                <p class="text-[11px] text-slate-500 truncate">{{ $portalSub }}</p>
            </div>
            <button type="button"
                    onclick="closeTeacherMenuSheet()"
                    class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-600 flex items-center justify-center transition-colors cursor-pointer shrink-0"
                    aria-label="Tutup Menu">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        @if($user && ($user->isWaliKelas() || $user->isKajur()))
            <!-- Quick Portal Switcher inside Sheet -->
            <div class="flex items-center gap-1.5 p-1 rounded-2xl bg-slate-100 border border-slate-200/80">
                <a href="{{ route('guru.dashboard') }}"
                   class="flex-1 py-1.5 px-2 rounded-xl text-[11px] text-center truncate transition-colors {{ !$isWaliKelasPortal && !$isKajurPortal ? 'bg-[#0B2B25] text-[#C6F26B] font-extrabold shadow-xs' : 'text-slate-600 font-bold hover:text-slate-900' }}">
                    Bimbingan
                </a>
                @if($user->isWaliKelas())
                    <a href="{{ route('walikelas.dashboard') }}"
                       class="flex-1 py-1.5 px-2 rounded-xl text-[11px] text-center truncate transition-colors {{ $isWaliKelasPortal ? 'bg-[#0B2B25] text-[#C6F26B] font-extrabold shadow-xs' : 'text-slate-600 font-bold hover:text-slate-900' }}">
                        Wali {{ $user->primaryHomeroomClass()?->name }}
                    </a>
                @endif
                @if($user->isKajur())
                    <a href="{{ route('kajur.dashboard') }}"
                       class="flex-1 py-1.5 px-2 rounded-xl text-[11px] text-center truncate transition-colors {{ $isKajurPortal ? 'bg-[#0B2B25] text-[#C6F26B] font-extrabold shadow-xs' : 'text-slate-600 font-bold hover:text-slate-900' }}">
                        Kajur {{ $user->headedMajor()?->code }}
                    </a>
                @endif
            </div>
        @endif

        <!-- Instant Search Bar -->
        <div class="relative">
            <svg class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
            </svg>
            <input type="text"
                   id="teacher-menu-sheet-search"
                   oninput="filterTeacherMenuSheet(this.value)"
                   placeholder="Cari fitur (mis. jurnal, nilai, supervisi, pdf)..."
                   autocomplete="off"
                   class="w-full text-xs font-semibold pl-9.5 pr-4 py-2.5 rounded-2xl bg-slate-100/90 border border-slate-200/80 text-slate-800 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0B2B25]/15 focus:border-[#0B2B25]">
        </div>
    </div>

    <!-- Scrollable App Tile Grid -->
    <div id="teacher-menu-sheet-body" class="flex-1 overflow-y-auto px-4 py-3.5 space-y-4">
        @foreach($sheetGroups as $groupName => $items)
            <div class="teacher-sheet-group space-y-2">
                <div class="flex items-center justify-between px-0.5">
                    <span class="text-[10px] font-extrabold uppercase tracking-[0.12em] text-slate-400">{{ $groupName }}</span>
                </div>
                <div class="grid grid-cols-3 gap-2">
                    @foreach($items as [$routeName, $pattern, $label, $keywords, $iconPath, $iconTone, $badgeCount])
                        @php $isActive = request()->routeIs($pattern); @endphp
                        <a href="{{ route($routeName) }}"
                           data-sheet-search="{{ strtolower($label . ' ' . $keywords . ' ' . $groupName) }}"
                           class="teacher-sheet-item relative flex flex-col items-center justify-center gap-1.5 p-2.5 rounded-2xl border transition-all active:scale-95 text-center {{ $isActive ? 'bg-[#0B2B25] border-[#0B2B25] text-[#C6F26B] shadow-md shadow-[#0B2B25]/20' : 'bg-white border-slate-200/80 text-slate-800 hover:border-[#0B2B25]/40 shadow-2xs' }}">
                            <div class="relative w-10 h-10 rounded-xl flex items-center justify-center {{ $isActive ? 'bg-[#C6F26B] text-[#0B2B25]' : $iconTone }}">
                                <svg class="w-5 h-5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="{{ $iconPath }}"/>
                                </svg>
                                @if($badgeCount > 0)
                                    <span class="absolute -top-1.5 -right-1.5 min-w-[18px] h-[18px] px-1 rounded-full bg-rose-500 text-white text-[9px] font-black flex items-center justify-center shadow-xs border border-white">
                                        {{ $badgeCount > 99 ? '99+' : $badgeCount }}
                                    </span>
                                @endif
                            </div>
                            <span class="text-[11px] font-extrabold leading-tight line-clamp-1 {{ $isActive ? 'text-[#C6F26B]' : 'text-slate-800' }}">{{ $label }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        @endforeach

        <div id="teacher-menu-sheet-empty" class="hidden py-8 text-center text-xs text-slate-400 font-semibold">
            Menu tidak ditemukan. Coba kata kunci lain.
        </div>
    </div>

    <!-- Account & Quick Actions Footer -->
    <div class="px-4 py-3 bg-white border-t border-slate-200/80 shrink-0 space-y-2.5" style="padding-bottom: max(0.85rem, env(safe-area-inset-bottom));">
        <div class="grid grid-cols-5 gap-1.5">
            <button type="button"
                    onclick="closeTeacherMenuSheet(); openTeacherProfileModal();"
                    class="flex flex-col items-center justify-center gap-1 py-2 px-1 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 text-[9.5px] font-extrabold cursor-pointer active:scale-95 transition-all">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <circle cx="12" cy="8" r="4"/>
                    <path stroke-linecap="round" d="M20 21a8 8 0 1 0-16 0"/>
                </svg>
                <span>Profil</span>
            </button>

            <button type="button"
                    onclick="closeTeacherMenuSheet(); openWhatsAppContactModal();"
                    class="flex flex-col items-center justify-center gap-1 py-2 px-1 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200/80 text-[9.5px] font-extrabold cursor-pointer active:scale-95 transition-all">
                <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24">
                    <path d="M12.04 2c-5.46 0-9.91 4.45-9.91 9.91 0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38c1.45.79 3.08 1.21 4.74 1.21 5.46 0 9.91-4.45 9.91-9.91 0-2.65-1.03-5.14-2.9-7.01A9.816 9.816 0 0 0 12.04 2zm.01 1.67c4.54 0 8.24 3.7 8.24 8.24 0 2.2-.86 4.28-2.42 5.84a8.19 8.19 0 0 1-5.82 2.41c-1.46 0-2.9-.38-4.17-1.11l-.3-.17-3.1.81.83-3.02-.2-.31a8.16 8.16 0 0 1-1.25-4.45c0-4.54 3.7-8.24 8.24-8.24z"/>
                </svg>
                <span>WA SOS</span>
            </button>

            <button type="button"
                    onclick="closeTeacherMenuSheet(); openChangePasswordModal();"
                    class="flex flex-col items-center justify-center gap-1 py-2 px-1 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 text-[9.5px] font-extrabold cursor-pointer active:scale-95 transition-all">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/>
                </svg>
                <span>Sandi</span>
            </button>

            <a href="{{ request()->fullUrlWithQuery(['view' => 'desktop']) }}"
               class="flex flex-col items-center justify-center gap-1 py-2 px-1 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 text-[9.5px] font-extrabold active:scale-95 transition-all">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                </svg>
                <span>Desktop</span>
            </a>

            <form action="{{ route('logout') }}" method="POST" class="contents" data-confirm="Keluar dari akun Guru?" data-confirm-ok="Ya, keluar">
                @csrf
                <button type="submit"
                        class="flex flex-col items-center justify-center gap-1 py-2 px-1 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200/80 text-[9.5px] font-extrabold cursor-pointer active:scale-95 transition-all">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                    </svg>
                    <span>Keluar</span>
                </button>
            </form>
        </div>
    </div>
</div>

<script>
    function openTeacherMenuSheet() {
        const sheet = document.getElementById('teacher-menu-sheet');
        const backdrop = document.getElementById('teacher-menu-sheet-backdrop');
        if (!sheet || !backdrop) return;
        backdrop.classList.remove('hidden');
        sheet.classList.remove('hidden');
        requestAnimationFrame(() => {
            backdrop.classList.remove('opacity-0');
            backdrop.classList.add('opacity-100');
            sheet.classList.remove('translate-y-full');
        });
        document.body.classList.add('overflow-hidden');
    }

    function closeTeacherMenuSheet() {
        const sheet = document.getElementById('teacher-menu-sheet');
        const backdrop = document.getElementById('teacher-menu-sheet-backdrop');
        if (!sheet || !backdrop || sheet.classList.contains('hidden')) return;
        sheet.classList.add('translate-y-full');
        backdrop.classList.remove('opacity-100');
        backdrop.classList.add('opacity-0');
        setTimeout(() => {
            sheet.classList.add('hidden');
            backdrop.classList.add('hidden');
        }, 260);
        document.body.classList.remove('overflow-hidden');
    }

    function toggleTeacherMenuSheet() {
        const sheet = document.getElementById('teacher-menu-sheet');
        if (!sheet) return;
        if (sheet.classList.contains('hidden')) {
            openTeacherMenuSheet();
        } else {
            closeTeacherMenuSheet();
        }
    }

    function filterTeacherMenuSheet(query) {
        const q = (query || '').trim().toLowerCase();
        let totalVisible = 0;
        document.querySelectorAll('#teacher-menu-sheet-body .teacher-sheet-group').forEach(function (group) {
            let groupVisible = 0;
            group.querySelectorAll('.teacher-sheet-item').forEach(function (item) {
                const match = !q || (item.dataset.sheetSearch || '').includes(q);
                item.style.display = match ? 'flex' : 'none';
                if (match) {
                    groupVisible++;
                    totalVisible++;
                }
            });
            group.style.display = groupVisible > 0 ? 'block' : 'none';
        });
        const emptyEl = document.getElementById('teacher-menu-sheet-empty');
        if (emptyEl) {
            emptyEl.classList.toggle('hidden', totalVisible > 0);
        }
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeTeacherMenuSheet();
        }
    });
</script>
