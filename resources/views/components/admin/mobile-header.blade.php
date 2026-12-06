@php
    $user = auth()->user();
    $school = $user?->school;
    $schoolId = $user?->school_id;
    $currentRoute = request()->route()?->getName() ?? '';
    $adminViewMode = \App\Services\DeviceService::adminViewMode();

    $nameParts = preg_split('/\s+/', trim($user?->name ?? 'Admin')) ?: ['Admin'];
    $firstName = $nameParts[0] ?? 'Admin';
    $initials = strtoupper(substr($nameParts[0] ?? 'A', 0, 1) . (isset($nameParts[1]) ? substr($nameParts[1], 0, 1) : ''));

    $isDashboard = $currentRoute === 'adminsekolah.dashboard';
    $isStudentDetail = $currentRoute === 'adminsekolah.students.show';
    $detailStudent = $isStudentDetail ? ($__env->getShared()['student'] ?? null) : null;

    // Route metadata for clean native mobile page headers
    $routeMeta = match (true) {
        $isDashboard => [
            'eyebrow' => 'Portal Admin Sekolah',
            'title' => 'Halo, ' . $firstName,
            'subtitle' => $school?->name ?? 'SMK Terpadu',
            'back' => null,
        ],
        str_starts_with($currentRoute, 'adminsekolah.attendance-monitoring') => [
            'eyebrow' => 'Operasional Harian',
            'title' => 'Absensi & Jurnal',
            'subtitle' => 'Audit kepatuhan & eskalasi pembimbing',
            'back' => route('adminsekolah.dashboard'),
        ],
        str_starts_with($currentRoute, 'adminsekolah.messages') => [
            'eyebrow' => 'Komunikasi Bimbingan',
            'title' => 'Pusat Pesan Siswa',
            'subtitle' => 'Pantau & balas percakapan siswa PKL',
            'back' => route('adminsekolah.dashboard'),
        ],
        str_starts_with($currentRoute, 'adminsekolah.incidents') => [
            'eyebrow' => 'Perlindungan Siswa',
            'title' => 'Kendala & SOS',
            'subtitle' => 'Tindak lanjut laporan darurat industri',
            'back' => route('adminsekolah.dashboard'),
        ],
        str_starts_with($currentRoute, 'adminsekolah.announcements') => [
            'eyebrow' => 'Komunikasi Sekolah',
            'title' => 'Pengumuman & Siaran',
            'subtitle' => 'Publikasi informasi resmi PKL',
            'back' => route('adminsekolah.dashboard'),
        ],
        $currentRoute === 'adminsekolah.students.show' => [
            'eyebrow' => 'Profil 360° Siswa',
            'title' => $detailStudent?->user?->name ?? 'Detail Siswa PKL',
            'subtitle' => ($detailStudent?->class?->name ? $detailStudent->class->name . ' • ' : '') . 'Biodata, presensi, jurnal & nilai',
            'back' => route('adminsekolah.students'),
        ],
        str_starts_with($currentRoute, 'adminsekolah.students') => [
            'eyebrow' => 'Master Data',
            'title' => 'Data Siswa PKL',
            'subtitle' => 'Manajemen akun, rombel & impor Excel',
            'back' => route('adminsekolah.dashboard'),
        ],
        str_starts_with($currentRoute, 'adminsekolah.teachers') => [
            'eyebrow' => 'Master Data',
            'title' => 'Guru Pembimbing',
            'subtitle' => 'Akun pembimbing, Kajur & Wali Kelas',
            'back' => route('adminsekolah.dashboard'),
        ],
        $currentRoute === 'adminsekolah.companies.schedule' => [
            'eyebrow' => 'Jadwal Industri',
            'title' => 'Jadwal Shift DU/DI',
            'subtitle' => 'Pengaturan grup shift & hari kerja',
            'back' => route('adminsekolah.companies'),
        ],
        str_starts_with($currentRoute, 'adminsekolah.companies') => [
            'eyebrow' => 'Kemitraan Industri',
            'title' => 'Mitra DU/DI & GPS',
            'subtitle' => 'Lokasi perusahaan, geofencing & mentor',
            'back' => route('adminsekolah.dashboard'),
        ],
        str_starts_with($currentRoute, 'adminsekolah.plotting') => [
            'eyebrow' => 'Penempatan PKL',
            'title' => 'Plotting Siswa',
            'subtitle' => 'Alokasi DU/DI, pembimbing & periode',
            'back' => route('adminsekolah.dashboard'),
        ],
        str_starts_with($currentRoute, 'adminsekolah.majors') => [
            'eyebrow' => 'Struktur Akademik',
            'title' => 'Jurusan & Kelas',
            'subtitle' => 'Kompetensi keahlian & rombongan belajar',
            'back' => route('adminsekolah.dashboard'),
        ],
        str_starts_with($currentRoute, 'adminsekolah.compliance-analytics') => [
            'eyebrow' => 'Analitik Eksekutif',
            'title' => 'Analitik Kepatuhan',
            'subtitle' => 'Evaluasi kelas, DU/DI & guru pembimbing',
            'back' => route('adminsekolah.dashboard'),
        ],
        str_starts_with($currentRoute, 'adminsekolah.supervisions') => [
            'eyebrow' => 'Monitoring Lapangan',
            'title' => 'Supervisi Industri',
            'subtitle' => 'Surat tugas & berita acara kunjungan',
            'back' => route('adminsekolah.dashboard'),
        ],
        str_starts_with($currentRoute, 'adminsekolah.certificates') => [
            'eyebrow' => 'Luaran Resmi',
            'title' => 'E-Sertifikat PKL',
            'subtitle' => 'Penerbitan sertifikat & validasi QR',
            'back' => route('adminsekolah.dashboard'),
        ],
        str_starts_with($currentRoute, 'adminsekolah.parent-links') => [
            'eyebrow' => 'Keterlibatan Orang Tua',
            'title' => 'Link Portal Ortu',
            'subtitle' => 'Distribusi tautan pantau orang tua',
            'back' => route('adminsekolah.dashboard'),
        ],
        str_starts_with($currentRoute, 'adminsekolah.map') => [
            'eyebrow' => 'Pemetaan Wilayah',
            'title' => 'Peta Sebaran DU/DI',
            'subtitle' => 'Status lokasi & kehadiran real-time',
            'back' => route('adminsekolah.dashboard'),
        ],
        str_starts_with($currentRoute, 'adminsekolah.settings') => [
            'eyebrow' => 'Pengaturan Sistem',
            'title' => 'Konfigurasi & Jam Kerja',
            'subtitle' => 'Kop surat, aturan presensi & periode',
            'back' => route('adminsekolah.dashboard'),
        ],
        str_starts_with($currentRoute, 'adminsekolah.holidays') => [
            'eyebrow' => 'Kalender Presensi',
            'title' => 'Hari Libur Sekolah',
            'subtitle' => 'Libur nasional & pengecualian alfa',
            'back' => route('adminsekolah.dashboard'),
        ],
        str_starts_with($currentRoute, 'adminsekolah.student-archive') => [
            'eyebrow' => 'Utilitas Migrasi',
            'title' => 'Migrasi Siswa (ZIP)',
            'subtitle' => 'Export & import riwayat aktivitas siswa',
            'back' => route('adminsekolah.dashboard'),
        ],
        str_starts_with($currentRoute, 'adminsekolah.billing') => [
            'eyebrow' => 'Portal Lisensi',
            'title' => 'Langganan & Tagihan',
            'subtitle' => 'Paket aktif, kuota siswa & penyimpanan',
            'back' => route('adminsekolah.dashboard'),
        ],
        default => [
            'eyebrow' => 'Portal Admin Sekolah',
            'title' => trim(View::yieldContent('page_title', 'Admin Sekolah')),
            'subtitle' => $school?->name ?? 'VokaTrack',
            'back' => route('adminsekolah.dashboard'),
        ],
    };

    // Lightweight live counters for dashboard hero & badge
    $openIncidents = $schoolId
        ? \App\Models\IncidentReport::where('school_id', $schoolId)->whereIn('status', ['submitted', 'in_progress'])->count()
        : 0;

    $dashActivePkl = 0;
    $dashPresentToday = 0;
    $dashAttendancePct = 0;
    $dashUnplotted = 0;

    if ($isDashboard && $schoolId) {
        $shared = $__env->getShared();
        $dashActivePkl = (int) ($activePkl ?? $shared['activePkl'] ?? \App\Models\StudentPkl::where('school_id', $schoolId)->where('status', 'active')->count());
        $dashTotalStudents = (int) ($totalStudents ?? $shared['totalStudents'] ?? \App\Models\Student::whereHas('user', fn ($q) => $q->where('school_id', $schoolId))->count());
        $dashUnplotted = max(0, $dashTotalStudents - $dashActivePkl);

        $attStats = $attendanceStats ?? $shared['attendanceStats'] ?? null;
        if (is_array($attStats)) {
            $dashPresentToday = (int) (($attStats['hadir'] ?? 0) + ($attStats['terlambat'] ?? 0));
        } else {
            $dashPresentToday = \App\Models\Attendance::where('school_id', $schoolId)
                ->where('date', \Carbon\Carbon::today()->toDateString())
                ->whereIn('status', ['hadir', 'terlambat', 'dinas_luar', 'luar_kantor'])
                ->count();
        }
        $dashAttendancePct = $dashActivePkl > 0 ? min(100, (int) round(($dashPresentToday / $dashActivePkl) * 100)) : 0;
    }

    $desktopSwitchUrl = $adminViewMode === 'mobile'
        ? request()->fullUrlWithQuery(['view' => 'auto'])
        : request()->fullUrlWithQuery(['view' => 'desktop']);
@endphp

<!-- ====================================================================== -->
<!-- ADMIN SEKOLAH NATIVE MOBILE FOREST HEADER (Mobile < lg & ?view=mobile) -->
<!-- ====================================================================== -->
<header id="admin-mobile-header"
        class="admin-mobile-only relative bg-[#0B2B25] text-white {{ $isDashboard ? 'rounded-b-[30px] px-4 pt-5 pb-5' : 'rounded-b-[24px] px-4 pt-4 pb-4' }} overflow-hidden shadow-lg shadow-[#0B2B25]/20 select-none z-20">
    <!-- Animated Decorative Concentric Rings (Consistent with Student & Teacher Mobile) -->
    <svg viewBox="0 0 390 220" preserveAspectRatio="xMaxYMin slice" aria-hidden="true" class="hdr-rings absolute inset-0 w-full h-full pointer-events-none">
        <g class="hdr-ring-group hdr-ring-group--a" style="transform-origin:350px 30px">
            <circle cx="350" cy="30" r="55" fill="none" stroke="#1C4A3E" stroke-width="2"/>
            <circle cx="350" cy="30" r="95" fill="none" stroke="#1C4A3E" stroke-width="2"/>
            <circle cx="350" cy="30" r="135" fill="none" stroke="#1C4A3E" stroke-width="2" stroke-dasharray="6 10"/>
            <circle class="hdr-ring-wave" cx="350" cy="30" r="55" fill="none" stroke="#C6F26B" stroke-width="1.5"/>
        </g>
        <g class="hdr-ring-group hdr-ring-group--b" style="transform-origin:35px 210px">
            <circle cx="35" cy="210" r="70" fill="none" stroke="#1C4A3E" stroke-width="2"/>
            <circle cx="35" cy="210" r="110" fill="none" stroke="#1C4A3E" stroke-width="2" stroke-dasharray="4 12"/>
            <circle class="hdr-ring-wave hdr-ring-wave--late" cx="35" cy="210" r="70" fill="none" stroke="#C6F26B" stroke-width="1.5"/>
        </g>
    </svg>

    <div class="relative flex flex-col gap-3.5">
        <!-- Primary Top Row: Back/Avatar + Title + Glass Action Capsule -->
        <div class="flex items-center gap-2.5">
            @if($routeMeta['back'])
                <a href="{{ $routeMeta['back'] }}"
                   class="w-9 h-9 rounded-full bg-white/10 hover:bg-white/20 active:scale-95 flex items-center justify-center text-white shrink-0 border border-white/10 transition-all"
                   title="Kembali"
                   aria-label="Kembali">
                    <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 12H5M12 19l-7-7 7-7"/>
                    </svg>
                </a>
            @else
                <div class="w-10 h-10 rounded-2xl bg-[#C6F26B] text-[#0B2B25] flex items-center justify-center font-space font-extrabold text-sm shrink-0 shadow-sm ring-2 ring-white/15">
                    @if($school?->logo_path)
                        <img src="{{ asset('storage/' . $school->logo_path) }}" alt="{{ $school->name }}" class="w-7 h-7 object-contain">
                    @else
                        {{ $initials }}
                    @endif
                </div>
            @endif

            <div class="flex-1 min-w-0">
                <span class="text-[9.5px] font-extrabold text-[#C6F26B] uppercase tracking-[0.12em] block leading-none truncate">
                    {{ $routeMeta['eyebrow'] }}
                </span>
                <span class="font-display font-bold text-[16px] leading-tight text-white block truncate mt-0.5">
                    {{ $routeMeta['title'] }}
                </span>
                <span class="text-[11px] leading-tight text-[#A9C2B9] block truncate mt-0.5">
                    {{ $routeMeta['subtitle'] }}
                </span>
            </div>

            <!-- Glass Action Capsule -->
            <div class="flex items-center gap-0.5 p-1 rounded-full bg-white/[0.08] border border-white/10 shrink-0">
                <a href="{{ $desktopSwitchUrl }}"
                   title="Mode Desktop"
                   aria-label="Mode Desktop"
                   class="flex items-center justify-center w-8 h-8 rounded-full text-white/85 hover:bg-white/15 hover:text-[#C6F26B] transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                    </svg>
                    <span class="sr-only">Mode Desktop</span>
                </a>

                <div class="flex items-center justify-center">
                    <x-notification-center :isMobile="true" />
                </div>

                <button type="button"
                        onclick="toggleAdminMenuSheet()"
                        title="Semua Menu Admin"
                        aria-label="Buka Menu Admin"
                        class="relative flex items-center justify-center w-8 h-8 rounded-full text-white/85 hover:bg-white/15 hover:text-[#C6F26B] transition-colors cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/>
                    </svg>
                    @if($openIncidents > 0)
                        <span class="absolute top-1 right-1 w-2 h-2 rounded-full bg-rose-500 ring-2 ring-[#0B2B25]"></span>
                    @endif
                </button>
            </div>
        </div>

        @if($isDashboard)
            <!-- Dashboard Live Attendance Rate Strip inside Forest Hero -->
            <div class="rounded-2xl bg-white/[0.07] border border-white/10 p-3 space-y-2 backdrop-blur-xs">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-1.5 min-w-0">
                        <span class="w-2 h-2 rounded-full bg-[#C6F26B] vt-live-dot shrink-0"></span>
                        <span class="text-[11px] font-bold text-white/90 truncate">Presensi Aktif Hari Ini</span>
                    </div>
                    <div class="flex items-center gap-1.5 text-[10.5px] font-mono font-bold text-[#C6F26B] shrink-0">
                        <span class="live-clock-time">{{ \Carbon\Carbon::now()->format('H:i:s') }} WIB</span>
                    </div>
                </div>

                <div class="flex items-end justify-between gap-2">
                    <div class="flex items-baseline gap-1.5">
                        <span class="font-space text-2xl font-extrabold text-white leading-none tabular-nums">{{ $dashAttendancePct }}%</span>
                        <span class="text-[11px] text-[#A9C2B9] font-medium">
                            <strong class="text-[#C6F26B] font-space">{{ $dashPresentToday }}</strong> / {{ $dashActivePkl }} siswa aktif
                        </span>
                    </div>
                    <a href="{{ route('adminsekolah.attendance-monitoring') }}"
                       class="px-2.5 py-1 rounded-full bg-[#C6F26B] text-[#0B2B25] text-[10.5px] font-extrabold hover:brightness-95 active:scale-95 transition-all shrink-0">
                        Pantau &rarr;
                    </a>
                </div>

                <div class="h-1.5 rounded-full bg-white/12 overflow-hidden">
                    <div class="h-full rounded-full bg-[#C6F26B] transition-all duration-700" style="width: {{ $dashAttendancePct }}%"></div>
                </div>
            </div>

            <!-- Quick Status Chips (SOS & Unplotted) -->
            <div class="grid grid-cols-2 gap-2">
                <a href="{{ route('adminsekolah.incidents') }}"
                   class="flex items-center justify-between px-3 py-2 rounded-xl bg-white/[0.06] hover:bg-white/10 border border-white/10 transition-colors">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="w-2 h-2 rounded-full shrink-0 {{ $openIncidents > 0 ? 'bg-rose-400 animate-pulse' : 'bg-emerald-400' }}"></span>
                        <span class="text-[11px] text-[#A9C2B9] font-medium truncate">Kendala &amp; SOS</span>
                    </div>
                    <span class="font-space font-bold text-xs shrink-0 {{ $openIncidents > 0 ? 'text-rose-300' : 'text-[#C6F26B]' }}">{{ $openIncidents }}</span>
                </a>

                <a href="{{ route('adminsekolah.plotting') }}"
                   class="flex items-center justify-between px-3 py-2 rounded-xl bg-white/[0.06] hover:bg-white/10 border border-white/10 transition-colors">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="w-2 h-2 rounded-full shrink-0 {{ $dashUnplotted > 0 ? 'bg-amber-400' : 'bg-emerald-400' }}"></span>
                        <span class="text-[11px] text-[#A9C2B9] font-medium truncate">Belum Plotting</span>
                    </div>
                    <span class="font-space font-bold text-xs shrink-0 {{ $dashUnplotted > 0 ? 'text-amber-300' : 'text-[#C6F26B]' }}">{{ $dashUnplotted }}</span>
                </a>
            </div>
        @elseif(!$isStudentDetail)
            <!-- Compact Subpage Meta Strip (Date & Live Clock) -->
            <div class="flex items-center justify-between gap-2 pt-2 border-t border-white/10 text-[10.5px]">
                <span class="text-[#A9C2B9] font-medium truncate">{{ $school?->name ?? 'SMK Terpadu' }}</span>
                <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-white/[0.07] border border-white/10 font-mono font-bold text-[#C6F26B] shrink-0">
                    <span class="w-1.5 h-1.5 rounded-full bg-[#C6F26B] animate-pulse"></span>
                    <span class="live-clock-time">{{ \Carbon\Carbon::now()->format('H:i:s') }} WIB</span>
                </div>
            </div>
        @endif
    </div>
</header>
