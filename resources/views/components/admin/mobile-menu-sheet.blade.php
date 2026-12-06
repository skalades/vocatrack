@php
    $user = auth()->user();
    $school = $user?->school;
    $schoolId = $user?->school_id;
    $adminViewMode = \App\Services\DeviceService::adminViewMode();

    $openIncidents = $schoolId
        ? \App\Models\IncidentReport::where('school_id', $schoolId)->whereIn('status', ['submitted', 'in_progress'])->count()
        : 0;
    $unreadMessages = $schoolId
        ? \App\Models\StudentMessage::where('school_id', $schoolId)->where('sender_role', 'siswa')->whereNull('read_by_admin_at')->count()
        : 0;

    $desktopSwitchUrl = $adminViewMode === 'mobile'
        ? request()->fullUrlWithQuery(['view' => 'auto'])
        : request()->fullUrlWithQuery(['view' => 'desktop']);

    $sheetGroups = [
        'Operasional Harian' => [
            ['adminsekolah.dashboard', 'adminsekolah.dashboard', 'Beranda', 'dashboard ringkasan', 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6', 'bg-emerald-50 text-emerald-700', 0],
            ['adminsekolah.attendance-monitoring', 'adminsekolah.attendance-monitoring*', 'Absensi', 'monitoring jurnal harian', 'M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z', 'bg-teal-50 text-teal-700', 0],
            ['adminsekolah.messages', 'adminsekolah.messages*', 'Pesan Siswa', 'chat pesan komunikasi kendala', 'M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z', 'bg-emerald-50 text-emerald-700', $unreadMessages],
            ['adminsekolah.incidents', 'adminsekolah.incidents*', 'Kendala SOS', 'darurat aduan', 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z', 'bg-rose-50 text-rose-700', $openIncidents],
            ['adminsekolah.announcements', 'adminsekolah.announcements*', 'Pengumuman', 'siaran berita', 'M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z', 'bg-amber-50 text-amber-700', 0],
        ],
        'Master Data & Plotting' => [
            ['adminsekolah.students', 'adminsekolah.students*', 'Siswa', 'peserta excel impor', 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z', 'bg-indigo-50 text-indigo-700', 0],
            ['adminsekolah.teachers', 'adminsekolah.teachers*', 'Guru', 'pembimbing kajur wali', 'M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z', 'bg-emerald-50 text-emerald-700', 0],
            ['adminsekolah.companies', 'adminsekolah.companies*', 'Mitra DU/DI', 'perusahaan gps lokasi', 'M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z', 'bg-sky-50 text-sky-700', 0],
            ['adminsekolah.plotting', 'adminsekolah.plotting*', 'Plotting', 'penugasan penempatan', 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4', 'bg-violet-50 text-violet-700', 0],
            ['adminsekolah.majors', 'adminsekolah.majors*', 'Jurusan', 'kelas rombel kenaikan', 'M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253', 'bg-orange-50 text-orange-700', 0],
        ],
        'Evaluasi & Dokumen' => [
            ['adminsekolah.compliance-analytics', 'adminsekolah.compliance-analytics*', 'Analitik', 'kepatuhan statistik grafik', 'M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z', 'bg-cyan-50 text-cyan-700', 0],
            ['adminsekolah.supervisions', 'adminsekolah.supervisions*', 'Supervisi', 'monitoring kunjungan tugas', 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z', 'bg-blue-50 text-blue-700', 0],
            ['adminsekolah.certificates', 'adminsekolah.certificates*', 'E-Sertifikat', 'transkrip pdf qr', 'M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z', 'bg-emerald-50 text-emerald-700', 0],
            ['adminsekolah.parent-links', 'adminsekolah.parent-links*', 'Link Ortu', 'orang tua portal token', 'M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1', 'bg-pink-50 text-pink-700', 0],
            ['adminsekolah.map', 'adminsekolah.map*', 'Peta DU/DI', 'map sebaran wilayah', 'M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7', 'bg-lime-100 text-lime-800', 0],
        ],
        'Pengaturan & Utilitas' => [
            ['adminsekolah.settings', 'adminsekolah.settings*', 'Konfigurasi', 'jam kerja kop bobot periode', 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z', 'bg-slate-100 text-slate-700', 0],
            ['adminsekolah.holidays', 'adminsekolah.holidays*', 'Hari Libur', 'kalender nasional cuti', 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z', 'bg-amber-50 text-amber-800', 0],
            ['adminsekolah.student-archive', 'adminsekolah.student-archive*', 'Migrasi ZIP', 'export import arsip', 'M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4', 'bg-indigo-50 text-indigo-700', 0],
            ['adminsekolah.billing', 'adminsekolah.billing*', 'Langganan', 'tagihan lisensi kuota', 'M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2zM10 8h4', 'bg-emerald-50 text-emerald-800', 0],
        ],
    ];
@endphp

<!-- ====================================================================== -->
<!-- ADMIN SEKOLAH INTERACTIVE BOTTOM SHEET APP LAUNCHER                    -->
<!-- ====================================================================== -->
<div id="admin-menu-sheet-backdrop"
     onclick="closeAdminMenuSheet()"
     class="fixed inset-0 z-[65] bg-slate-950/60 backdrop-blur-xs hidden opacity-0 transition-opacity duration-250">
</div>

<div id="admin-menu-sheet"
     role="dialog"
     aria-modal="true"
     aria-label="Menu Lengkap Admin Sekolah"
     class="fixed bottom-0 inset-x-0 z-[68] mx-auto w-full max-w-[440px] bg-[#F8FAF9] rounded-t-[28px] shadow-[0_-16px_48px_rgba(7,30,26,0.35)] border-t border-white/60 translate-y-full transition-transform duration-300 ease-out flex flex-col max-h-[86dvh] hidden">

    <!-- Drag Handle & Top Header -->
    <div class="px-4 pt-3 pb-3 bg-white rounded-t-[28px] border-b border-slate-200/70 shrink-0 space-y-3">
        <div class="w-10 h-1 rounded-full bg-slate-300 mx-auto"></div>

        <div class="flex items-center justify-between gap-2">
            <div class="min-w-0">
                <h3 class="font-display text-sm font-extrabold text-[#0B2B25] leading-tight">Menu Admin Sekolah</h3>
                <p class="text-[11px] text-slate-500 truncate">{{ $school?->name ?? 'VokaTrack' }} &bull; 19 Modul</p>
            </div>
            <button type="button"
                    onclick="closeAdminMenuSheet()"
                    class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-600 flex items-center justify-center transition-colors cursor-pointer shrink-0"
                    aria-label="Tutup Menu">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <!-- Instant Search Bar -->
        <div class="relative">
            <svg class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
            </svg>
            <input type="text"
                   id="admin-menu-sheet-search"
                   oninput="filterAdminMenuSheet(this.value)"
                   placeholder="Cari menu (mis. siswa, sertifikat, libur)..."
                   autocomplete="off"
                   class="w-full text-xs font-semibold pl-9.5 pr-4 py-2.5 rounded-2xl bg-slate-100/90 border border-slate-200/80 text-slate-800 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0B2B25]/15 focus:border-[#0B2B25]">
        </div>
    </div>

    <!-- Scrollable App Tile Grid -->
    <div id="admin-menu-sheet-body" class="flex-1 overflow-y-auto px-4 py-3.5 space-y-4">
        @foreach($sheetGroups as $groupName => $items)
            <div class="admin-sheet-group space-y-2">
                <div class="flex items-center justify-between px-0.5">
                    <span class="text-[10px] font-extrabold uppercase tracking-[0.12em] text-slate-400">{{ $groupName }}</span>
                </div>
                <div class="grid grid-cols-3 gap-2">
                    @foreach($items as [$routeName, $pattern, $label, $keywords, $iconPath, $iconTone, $badgeCount])
                        @php $isActive = request()->routeIs($pattern); @endphp
                        <a href="{{ route($routeName) }}"
                           data-sheet-search="{{ strtolower($label . ' ' . $keywords . ' ' . $groupName) }}"
                           class="admin-sheet-item relative flex flex-col items-center justify-center gap-1.5 p-2.5 rounded-2xl border transition-all active:scale-95 text-center {{ $isActive ? 'bg-[#0B2B25] border-[#0B2B25] text-[#C6F26B] shadow-md shadow-[#0B2B25]/20' : 'bg-white border-slate-200/80 text-slate-800 hover:border-[#0B2B25]/40 shadow-2xs' }}">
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

        <div id="admin-menu-sheet-empty" class="hidden py-8 text-center text-xs text-slate-400 font-semibold">
            Menu tidak ditemukan. Coba kata kunci lain.
        </div>
    </div>

    <!-- Account & Quick Actions Footer -->
    <div class="px-4 py-3 bg-white border-t border-slate-200/80 shrink-0 space-y-2.5" style="padding-bottom: max(0.85rem, env(safe-area-inset-bottom));">
        <div class="grid grid-cols-4 gap-1.5">
            <button type="button"
                    onclick="closeAdminMenuSheet(); openWhatsAppContactModal();"
                    class="flex flex-col items-center justify-center gap-1 py-2 px-1 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200/80 text-[10px] font-extrabold cursor-pointer active:scale-95 transition-all">
                <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24">
                    <path d="M12.04 2c-5.46 0-9.91 4.45-9.91 9.91 0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38c1.45.79 3.08 1.21 4.74 1.21 5.46 0 9.91-4.45 9.91-9.91 0-2.65-1.03-5.14-2.9-7.01A9.816 9.816 0 0 0 12.04 2zm.01 1.67c4.54 0 8.24 3.7 8.24 8.24 0 2.2-.86 4.28-2.42 5.84a8.19 8.19 0 0 1-5.82 2.41c-1.46 0-2.9-.38-4.17-1.11l-.3-.17-3.1.81.83-3.02-.2-.31a8.16 8.16 0 0 1-1.25-4.45c0-4.54 3.7-8.24 8.24-8.24z"/>
                </svg>
                <span>WA SOS</span>
            </button>

            <button type="button"
                    onclick="closeAdminMenuSheet(); openChangePasswordModal();"
                    class="flex flex-col items-center justify-center gap-1 py-2 px-1 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 text-[10px] font-extrabold cursor-pointer active:scale-95 transition-all">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/>
                </svg>
                <span>Sandi</span>
            </button>

            <a href="{{ $desktopSwitchUrl }}"
               class="flex flex-col items-center justify-center gap-1 py-2 px-1 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200 text-[10px] font-extrabold active:scale-95 transition-all">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                </svg>
                <span>Desktop</span>
            </a>

            <form action="{{ route('logout') }}" method="POST" class="contents" onsubmit="return confirm('Apakah Anda yakin ingin keluar dari sistem?');">
                @csrf
                <button type="submit"
                        class="flex flex-col items-center justify-center gap-1 py-2 px-1 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200/80 text-[10px] font-extrabold cursor-pointer active:scale-95 transition-all">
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
    function openAdminMenuSheet() {
        const sheet = document.getElementById('admin-menu-sheet');
        const backdrop = document.getElementById('admin-menu-sheet-backdrop');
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

    function closeAdminMenuSheet() {
        const sheet = document.getElementById('admin-menu-sheet');
        const backdrop = document.getElementById('admin-menu-sheet-backdrop');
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

    function toggleAdminMenuSheet() {
        const sheet = document.getElementById('admin-menu-sheet');
        if (!sheet) return;
        if (sheet.classList.contains('hidden')) {
            openAdminMenuSheet();
        } else {
            closeAdminMenuSheet();
        }
    }

    function filterAdminMenuSheet(query) {
        const q = (query || '').trim().toLowerCase();
        let totalVisible = 0;
        document.querySelectorAll('#admin-menu-sheet-body .admin-sheet-group').forEach(function (group) {
            let groupVisible = 0;
            group.querySelectorAll('.admin-sheet-item').forEach(function (item) {
                const match = !q || (item.dataset.sheetSearch || '').includes(q);
                item.style.display = match ? 'flex' : 'none';
                if (match) {
                    groupVisible++;
                    totalVisible++;
                }
            });
            group.style.display = groupVisible > 0 ? 'block' : 'none';
        });
        const emptyEl = document.getElementById('admin-menu-sheet-empty');
        if (emptyEl) {
            emptyEl.classList.toggle('hidden', totalVisible > 0);
        }
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeAdminMenuSheet();
        }
    });
</script>
