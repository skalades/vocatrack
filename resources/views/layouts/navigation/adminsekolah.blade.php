@php
    $schoolId = auth()->user()?->school_id;
    $adminOpenIncidents = $schoolId
        ? \App\Models\IncidentReport::where('school_id', $schoolId)->whereIn('status', ['submitted', 'in_progress'])->count()
        : 0;
    $adminUnreadMessages = $schoolId
        ? app(\App\Services\StaffMessageService::class)->countTotalUnreadForAdmin($schoolId)
        : 0;
    $adminSchoolModel = $schoolId ? \App\Models\School::find($schoolId) : null;
    $faceEntitled = $adminSchoolModel?->isFaceRecognitionEntitled() ?? false;
    $faceNeedsReviewCount = ($faceEntitled && $schoolId)
        ? \App\Models\StudentFaceProfile::where('school_id', $schoolId)
            ->where('status', \App\Models\StudentFaceProfile::STATUS_NEEDS_REVIEW)
            ->count()
        : 0;

    $utilityItems = [
        ['adminsekolah.settings', 'adminsekolah.settings*', 'Konfigurasi & Jam Kerja', 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z', 0],
        ['adminsekolah.student-simulator', 'adminsekolah.student-simulator*', 'Simulator Aplikasi Siswa', 'M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z', 0],
    ];
    if ($faceEntitled) {
        $utilityItems[] = ['adminsekolah.face-calibration', 'adminsekolah.face-calibration*', 'Analisis & Kalibrasi Wajah', 'M15 12a3 3 0 11-6 0 3 3 0 016 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z', $faceNeedsReviewCount];
    }
    $utilityItems[] = ['adminsekolah.holidays', 'adminsekolah.holidays*', 'Kalender Hari Libur', 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z', 0];
    $utilityItems[] = ['adminsekolah.student-archive', 'adminsekolah.student-archive*', 'Migrasi Siswa (ZIP)', 'M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4', 0];
    $utilityItems[] = ['adminsekolah.billing', 'adminsekolah.billing*', 'Langganan & Tagihan', 'M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2zM10 8h4', 0];

    $adminGroups = [
        'Operasional Harian' => [
            ['adminsekolah.dashboard', 'adminsekolah.dashboard', 'Dashboard', 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6', 0],
            ['adminsekolah.attendance-monitoring', 'adminsekolah.attendance-monitoring*', 'Monitoring Absensi & Jurnal', 'M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z', 0],
            ['adminsekolah.messages', 'adminsekolah.messages*', 'Pusat Pesan', 'M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z', $adminUnreadMessages],
            ['adminsekolah.incidents', 'adminsekolah.incidents*', 'Monitoring Kendala & SOS', 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z', $adminOpenIncidents],
            ['adminsekolah.announcements', 'adminsekolah.announcements*', 'Pengumuman & Siaran', 'M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z', 0],
        ],
        'Master Data & Plotting' => [
            ['adminsekolah.students', 'adminsekolah.students*', 'Siswa & Impor Excel', 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z', 0],
            ['adminsekolah.teachers', 'adminsekolah.teachers*', 'Guru Pembimbing', 'M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z', 0],
            ['adminsekolah.companies', 'adminsekolah.companies*', 'Mitra DU/DI & GPS', 'M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z', 0],
            ['adminsekolah.plotting', 'adminsekolah.plotting*', 'Plotting Penugasan PKL', 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4', 0],
            ['adminsekolah.majors', 'adminsekolah.majors*', 'Jurusan & Kelas', 'M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253', 0],
        ],
        'Evaluasi & Dokumen' => [
            ['adminsekolah.compliance-analytics', 'adminsekolah.compliance-analytics*', 'Analitik Kepatuhan PKL', 'M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z', 0],
            ['adminsekolah.supervisions', 'adminsekolah.supervisions*', 'Penugasan & Supervisi', 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z', 0],
            ['adminsekolah.certificates', 'adminsekolah.certificates*', 'E-Sertifikat & Transkrip', 'M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z', 0],
            ['adminsekolah.parent-links', 'adminsekolah.parent-links*', 'Link Portal Orang Tua', 'M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1', 0],
            ['adminsekolah.map', 'adminsekolah.map*', 'Peta Sebaran DU/DI', 'M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7', 0],
        ],
        'Pengaturan & Utilitas' => $utilityItems,
    ];
@endphp

<div class="px-1 pb-2">
    <div class="relative">
        <svg class="w-3.5 h-3.5 text-[#A9C2B9] absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
        </svg>
        <input type="text"
               id="admin-nav-quick-filter"
               oninput="filterAdminSidebarNav(this.value)"
               placeholder="Cari menu admin..."
               class="w-full text-xs pl-8.5 pr-3 py-2 rounded-xl bg-white/10 border border-white/10 text-white placeholder-[#A9C2B9]/80 focus:outline-none focus:bg-white/15 focus:border-[#C6F26B]/60">
    </div>
</div>

<div id="admin-nav-groups" class="space-y-1">
    @foreach($adminGroups as $groupLabel => $items)
        <div class="admin-nav-group" data-group="{{ $groupLabel }}">
            <div class="text-[10px] font-extrabold text-[#A9C2B9] uppercase tracking-widest px-3 pt-3 pb-1 flex items-center justify-between">
                <span>{{ $groupLabel }}</span>
                @if($loop->first)
                    <span class="w-1.5 h-1.5 rounded-full bg-[#C6F26B]"></span>
                @endif
            </div>
            <div class="space-y-0.5">
                @foreach($items as [$routeName, $pattern, $text, $iconPath, $badgeCount])
                    <a href="{{ route($routeName) }}"
                       data-nav-label="{{ strtolower($text) }}"
                       class="admin-nav-link flex items-center space-x-3 px-3 py-2 rounded-xl text-xs transition-colors {{ request()->routeIs($pattern) ? $activeClass : $inactiveClass }}">
                        <svg class="w-4 h-4 shrink-0 transition-transform group-hover:scale-110" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $iconPath }}"/>
                        </svg>
                        <span class="flex-1 truncate">{{ $text }}</span>
                        @if($badgeCount > 0)
                            <span class="min-w-[20px] h-5 px-1.5 rounded-full bg-rose-500 text-white text-[10px] font-extrabold flex items-center justify-center shrink-0">
                                {{ $badgeCount > 99 ? '99+' : $badgeCount }}
                            </span>
                        @endif
                    </a>
                @endforeach
            </div>
        </div>
    @endforeach
</div>

<script>
    function filterAdminSidebarNav(query) {
        const q = (query || '').trim().toLowerCase();
        document.querySelectorAll('#admin-nav-groups .admin-nav-group').forEach(function (group) {
            let visibleInGroup = 0;
            group.querySelectorAll('.admin-nav-link').forEach(function (link) {
                const match = !q || (link.dataset.navLabel || '').includes(q);
                link.style.display = match ? 'flex' : 'none';
                if (match) visibleInGroup++;
            });
            group.style.display = visibleInGroup > 0 ? 'block' : 'none';
        });
    }
</script>
