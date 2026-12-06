@props([
    'pendingJournals' => null,
    'pendingRequests' => null,
    'openIncidents' => null,
])

@php
    $currentRoute = request()->route() ? request()->route()->getName() : '';
    $isWaliKelasPortal = str_starts_with($currentRoute, 'walikelas.');
    $isKajurPortal = str_starts_with($currentRoute, 'kajur.');

    $portalPrefix = $isWaliKelasPortal ? 'walikelas' : ($isKajurPortal ? 'kajur' : 'guru');

    $homeRoute = route($portalPrefix . '.dashboard');
    $secondLabel = $isWaliKelasPortal || $isKajurPortal ? 'Siswa' : 'Presensi';
    $secondRoute = $isWaliKelasPortal
        ? route('walikelas.students')
        : ($isKajurPortal ? route('kajur.students') : route('guru.monitoring'));
    $thirdLabel = $isWaliKelasPortal || $isKajurPortal ? 'Presensi' : 'Jurnal';
    $thirdRoute = $isWaliKelasPortal
        ? route('walikelas.attendance')
        : ($isKajurPortal ? route('kajur.attendance') : route('guru.journals'));
    $fourthLabel = $isWaliKelasPortal || $isKajurPortal ? 'Jurnal' : 'Izin/Sakit';
    $fourthRoute = $isWaliKelasPortal
        ? route('walikelas.journals')
        : ($isKajurPortal ? route('kajur.journals') : route('guru.requests'));

    $isDashboard = $currentRoute === $portalPrefix . '.dashboard';
    $isSecond = $isWaliKelasPortal
        ? str_starts_with($currentRoute, 'walikelas.students')
        : ($isKajurPortal ? str_starts_with($currentRoute, 'kajur.students') : str_starts_with($currentRoute, 'guru.monitoring'));
    $isThird = $isWaliKelasPortal
        ? str_starts_with($currentRoute, 'walikelas.attendance')
        : ($isKajurPortal ? str_starts_with($currentRoute, 'kajur.attendance') : str_starts_with($currentRoute, 'guru.journals'));
    $isFourth = $isWaliKelasPortal
        ? str_starts_with($currentRoute, 'walikelas.journals')
        : ($isKajurPortal ? str_starts_with($currentRoute, 'kajur.journals') : str_starts_with($currentRoute, 'guru.requests'));
    $isMore = !$isDashboard && !$isSecond && !$isThird && !$isFourth;

    $teacher = auth()->user()?->teacher;
    if ($teacher && ($pendingJournals === null || $pendingRequests === null || $openIncidents === null)) {
        $spklIds = $teacher->studentPkls()->pluck('id');
        if ($spklIds->isNotEmpty()) {
            if ($pendingJournals === null) {
                $pendingJournals = \App\Models\Journal::whereIn('student_pkl_id', $spklIds)->where('status', 'review_guru')->count();
            }
            if ($pendingRequests === null) {
                $pendingRequests = \App\Models\AttendanceRequest::whereIn('student_pkl_id', $spklIds)->forTeacherReview()->where('status', 'pending')->count();
            }
            if ($openIncidents === null) {
                $openIncidents = \App\Models\IncidentReport::whereIn('student_pkl_id', $spklIds)->whereIn('status', ['submitted', 'in_progress'])->count();
            }
        }
    }
    // Hitung unread pesan hanya pada portal Guru Pembimbing (bukan Wali Kelas / Kajur yang tidak memiliki menu Pesan Siswa)
    $unreadMessages = (!$isWaliKelasPortal && !$isKajurPortal && $teacher)
        ? app(\App\Services\StaffMessageService::class)->countTotalUnreadForTeacher($teacher)
        : 0;
    $pendingJournals = (int) ($pendingJournals ?? 0);
    $pendingRequests = (int) ($pendingRequests ?? 0);
    $openIncidents = (int) ($openIncidents ?? 0);
    $moreBadgeTotal = $openIncidents + $unreadMessages;
@endphp

<!-- Responsive Bottom Navigation Dock (Visible inside Teacher Mobile Shell & Mobile Screens) -->
<nav aria-label="Navigasi Cepat Guru"
     style="bottom: max(0.75rem, env(safe-area-inset-bottom));"
     class="teacher-mobile-dock fixed inset-x-3 sm:inset-x-auto sm:left-1/2 sm:-translate-x-1/2 sm:w-[416px] h-[64px] rounded-[32px] bg-[#0B2B25]/96 backdrop-blur-xl flex items-center justify-between px-2 shadow-[0_14px_38px_rgba(7,30,26,0.48)] z-40 border border-white/12 lg:hidden transition-all duration-300">
    
    <!-- 1. Beranda / Dashboard -->
    <a href="{{ $homeRoute }}" 
       data-ripple
       class="flex-1 flex flex-col items-center justify-center h-12 rounded-[24px] text-[10.5px] font-bold transition-all duration-200 active:scale-95 {{ $isDashboard ? 'bg-[#C6F26B] text-[#0B2B25] shadow-xs font-extrabold' : 'text-[#A9C2B9] hover:text-white' }}"
       @if($isDashboard) aria-current="page" @endif
       title="Beranda">
        <svg class="w-5 h-5 {{ $isDashboard ? 'stroke-[2.4]' : 'stroke-[1.8]' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
        </svg>
        <span class="mt-0.5 tracking-tight">Beranda</span>
    </a>

    <!-- 2. Presensi (Guru) / Siswa (Wali Kelas & Kajur) -->
    <a href="{{ $secondRoute }}" 
       data-ripple
       class="flex-1 flex flex-col items-center justify-center h-12 rounded-[24px] text-[10.5px] font-bold transition-all duration-200 active:scale-95 {{ $isSecond ? 'bg-[#C6F26B] text-[#0B2B25] shadow-xs font-extrabold' : 'text-[#A9C2B9] hover:text-white' }}"
       @if($isSecond) aria-current="page" @endif
       title="{{ $secondLabel }}">
        @if($isWaliKelasPortal || $isKajurPortal)
            <svg class="w-5 h-5 {{ $isSecond ? 'stroke-[2.4]' : 'stroke-[1.8]' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/>
            </svg>
        @else
            <svg class="w-5 h-5 {{ $isSecond ? 'stroke-[2.4]' : 'stroke-[1.8]' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
            </svg>
        @endif
        <span class="mt-0.5 tracking-tight">{{ $secondLabel }}</span>
    </a>

    <!-- 3. Jurnal (Guru) / Presensi (Wali Kelas & Kajur) -->
    <a href="{{ $thirdRoute }}" 
       data-ripple
       class="flex-1 flex flex-col items-center justify-center h-12 rounded-[24px] text-[10.5px] font-bold relative transition-all duration-200 active:scale-95 {{ $isThird ? 'bg-[#C6F26B] text-[#0B2B25] shadow-xs font-extrabold' : 'text-[#A9C2B9] hover:text-white' }}"
       @if($isThird) aria-current="page" @endif
       title="{{ $thirdLabel }}">
        <div class="relative">
            @if($isWaliKelasPortal || $isKajurPortal)
                <svg class="w-5 h-5 {{ $isThird ? 'stroke-[2.4]' : 'stroke-[1.8]' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                </svg>
            @else
                <svg class="w-5 h-5 {{ $isThird ? 'stroke-[2.4]' : 'stroke-[1.8]' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                @if($pendingJournals > 0)
                    <span class="absolute -top-1 -right-2 min-w-[16px] h-4 px-1 rounded-full bg-rose-500 text-white text-[9px] font-black flex items-center justify-center border border-[#0B2B25] animate-pulse">
                        {{ $pendingJournals > 99 ? '99+' : $pendingJournals }}
                    </span>
                @endif
            @endif
        </div>
        <span class="mt-0.5 tracking-tight">{{ $thirdLabel }}</span>
    </a>

    <!-- 4. Izin/Sakit (Guru) / Jurnal (Wali Kelas & Kajur) -->
    <a href="{{ $fourthRoute }}" 
       data-ripple
       class="flex-1 flex flex-col items-center justify-center h-12 rounded-[24px] text-[10.5px] font-bold relative transition-all duration-200 active:scale-95 {{ $isFourth ? 'bg-[#C6F26B] text-[#0B2B25] shadow-xs font-extrabold' : 'text-[#A9C2B9] hover:text-white' }}"
       @if($isFourth) aria-current="page" @endif
       title="{{ $fourthLabel }}">
        <div class="relative">
            @if($isWaliKelasPortal || $isKajurPortal)
                <svg class="w-5 h-5 {{ $isFourth ? 'stroke-[2.4]' : 'stroke-[1.8]' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
            @else
                <svg class="w-5 h-5 {{ $isFourth ? 'stroke-[2.4]' : 'stroke-[1.8]' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                </svg>
                @if($pendingRequests > 0)
                    <span class="absolute -top-1 -right-2 min-w-[16px] h-4 px-1 rounded-full bg-amber-400 text-amber-950 text-[9px] font-black flex items-center justify-center border border-[#0B2B25]">
                        {{ $pendingRequests > 99 ? '99+' : $pendingRequests }}
                    </span>
                @endif
            @endif
        </div>
        <span class="mt-0.5 tracking-tight">{{ $fourthLabel }}</span>
    </a>

    <!-- 5. Menu / Lebih Banyak (Membuka Bottom Sheet App Launcher di Mobile Shell / Drawer di Desktop) -->
    <button type="button" 
            onclick="toggleMobileSidebar()" 
            class="flex-1 flex flex-col items-center justify-center h-12 rounded-[24px] text-[10.5px] font-bold relative transition-all duration-200 active:scale-95 cursor-pointer {{ $isMore ? 'bg-[#C6F26B] text-[#0B2B25] shadow-sm font-extrabold' : 'text-[#A9C2B9] hover:text-white' }}"
            title="Menu & Fitur Lainnya">
        <div class="relative">
            <svg class="w-5 h-5 {{ $isMore ? 'stroke-[2.4]' : 'stroke-[1.8]' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/>
            </svg>
            @if($moreBadgeTotal > 0)
                <span class="absolute -top-1 -right-2 min-w-[16px] h-4 px-1 rounded-full bg-rose-500 text-white text-[9px] font-black flex items-center justify-center border border-[#0B2B25]">
                    {{ $moreBadgeTotal > 9 ? '9+' : $moreBadgeTotal }}
                </span>
            @endif
        </div>
        <span class="mt-0.5 tracking-tight">Menu</span>
    </button>

</nav>
