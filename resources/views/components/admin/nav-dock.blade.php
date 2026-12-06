@php
    $currentRoute = request()->route() ? request()->route()->getName() : '';
    $schoolId = auth()->user()?->school_id;
    $openIncidents = $schoolId
        ? \App\Models\IncidentReport::where('school_id', $schoolId)->whereIn('status', ['submitted', 'in_progress'])->count()
        : 0;
    $unreadMessages = $schoolId
        ? \App\Models\StudentMessage::where('school_id', $schoolId)->where('sender_role', 'siswa')->whereNull('read_by_admin_at')->count()
        : 0;
    $menuBadgeTotal = $openIncidents + $unreadMessages;

    $isDashboard = $currentRoute === 'adminsekolah.dashboard';
    $isAttendance = str_starts_with($currentRoute, 'adminsekolah.attendance-monitoring') || str_starts_with($currentRoute, 'adminsekolah.compliance-analytics');
    $isStudents = str_starts_with($currentRoute, 'adminsekolah.students') || str_starts_with($currentRoute, 'adminsekolah.student-archive');
    $isPlotting = str_starts_with($currentRoute, 'adminsekolah.plotting');
    $isMore = !$isDashboard && !$isAttendance && !$isStudents && !$isPlotting;

    $navItems = [
        [
            'label' => 'Beranda',
            'route' => route('adminsekolah.dashboard'),
            'active' => $isDashboard,
            'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6',
        ],
        [
            'label' => 'Absensi',
            'route' => route('adminsekolah.attendance-monitoring'),
            'active' => $isAttendance,
            'icon' => 'M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
        ],
        [
            'label' => 'Siswa',
            'route' => route('adminsekolah.students'),
            'active' => $isStudents,
            'icon' => 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z',
        ],
        [
            'label' => 'Plotting',
            'route' => route('adminsekolah.plotting'),
            'active' => $isPlotting,
            'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4',
        ],
    ];
@endphp

<!-- Adaptive Floating Bottom Navigation Dock (Admin Sekolah: < lg & Mobile Preview) -->
<nav aria-label="Navigasi Cepat Admin"
     style="bottom: max(0.75rem, env(safe-area-inset-bottom));"
     class="fixed inset-x-3 sm:inset-x-auto sm:left-1/2 sm:-translate-x-1/2 sm:w-[416px] h-[64px] rounded-[32px] bg-[#0B2B25]/96 backdrop-blur-xl flex items-center justify-between px-2 shadow-[0_14px_38px_rgba(7,30,26,0.48)] z-40 border border-white/12 lg:hidden transition-all duration-300">
    @foreach($navItems as $item)
        <a href="{{ $item['route'] }}"
           data-ripple
           class="flex-1 min-w-0 flex flex-col items-center justify-center h-12 rounded-[24px] text-[10px] font-bold transition-all duration-200 active:scale-95 {{ $item['active'] ? 'bg-[#C6F26B] text-[#0B2B25] shadow-sm font-extrabold' : 'text-[#A9C2B9] hover:text-white' }}"
           @if($item['active']) aria-current="page" @endif
           title="{{ $item['label'] }}">
            <svg class="w-5 h-5 shrink-0 {{ $item['active'] ? 'stroke-[2.4]' : 'stroke-[1.8]' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}"/>
            </svg>
            <span class="mt-0.5 tracking-tight truncate max-w-full px-0.5">{{ $item['label'] }}</span>
        </a>
    @endforeach

    <button type="button"
            onclick="toggleAdminMenuSheet()"
            class="flex-1 min-w-0 flex flex-col items-center justify-center h-12 rounded-[24px] text-[10px] font-bold relative transition-all duration-200 active:scale-95 cursor-pointer {{ $isMore ? 'bg-[#C6F26B] text-[#0B2B25] shadow-sm font-extrabold' : 'text-[#A9C2B9] hover:text-white' }}"
            title="Menu Lengkap Admin Sekolah">
        <div class="relative">
            <svg class="w-5 h-5 {{ $isMore ? 'stroke-[2.4]' : 'stroke-[1.8]' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/>
            </svg>
            @if($menuBadgeTotal > 0)
                <span class="absolute -top-1 -right-2 min-w-[16px] h-4 px-1 rounded-full bg-rose-500 text-white text-[9px] font-black flex items-center justify-center border border-[#0B2B25]">
                    {{ $menuBadgeTotal > 9 ? '9+' : $menuBadgeTotal }}
                </span>
            @endif
        </div>
        <span class="mt-0.5 tracking-tight">Menu</span>
    </button>
</nav>
