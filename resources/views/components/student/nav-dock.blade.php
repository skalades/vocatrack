@props(['active' => null])

@php
    $currentRoute = request()->route() ? request()->route()->getName() : '';
    // Sembunyikan bottom dock saat siswa berada di layar kamera presensi aktif
    if (str_starts_with($currentRoute, 'student.attendance') && empty($todayAttendance)) {
        return;
    }
    $isHome = $active === 'home' || $currentRoute === 'student.home';
    $isMessages = $active === 'messages' || str_starts_with($currentRoute, 'student.messages');
    $isJournal = $active === 'journal' || str_starts_with($currentRoute, 'student.journals');

    $unreadMessageCount = 0;
    $navStudent = auth()->user()?->student;
    if ($navStudent && !$isMessages) {
        $navSpkl = $navStudent->resolveActivePkl() ?? $navStudent->studentPkls()->latest('id')->first();
        if ($navSpkl) {
            $unreadMessageCount = app(\App\Services\StudentMessageService::class)->countUnreadForStudent($navSpkl);
        }
    }
@endphp

<!-- Modern Floating Bottom Dock (Fixed to mobile container width) -->
<nav aria-label="Navigasi Siswa" class="fixed bottom-4 left-1/2 -translate-x-1/2 w-[calc(100%-32px)] max-w-[360px] h-[68px] rounded-[34px] bg-[#0B2B25] flex items-center justify-between px-2.5 gap-1.5 shadow-[0_12px_30px_rgba(11,43,37,0.35)] z-40 border border-white/10 backdrop-blur-md">

    <!-- Beranda -->
    <a href="{{ route('student.home') }}"
       data-ripple class="flex-1 flex items-center justify-center gap-1.5 h-12 px-3 rounded-[24px] text-[13px] font-extrabold transition-all duration-200 {{ $isHome ? 'bg-[#C6F26B] text-[#0B2B25] shadow-xs' : 'text-[#B7CEC5] hover:text-white' }}"
       @if($isHome) aria-current="page" @endif>
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="shrink-0">
            <path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>
        </svg>
        <span>Beranda</span>
    </a>

    <!-- Kirim Pesan Center Button (Pengganti SOS) -->
    <a href="{{ route('student.messages') }}"
       data-ripple
       aria-label="Kirim Pesan ke Guru Pembimbing"
       class="relative flex-1 flex items-center justify-center gap-1.5 h-12 px-3 rounded-[24px] text-[13px] font-extrabold transition-all duration-200 {{ $isMessages ? 'bg-[#C6F26B] text-[#0B2B25] shadow-xs' : 'bg-[#14453B] text-white hover:bg-[#1B574B] border border-[#C6F26B]/25' }}"
       @if($isMessages) aria-current="page" @endif>
        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="shrink-0 {{ $isMessages ? 'text-[#0B2B25]' : 'text-[#C6F26B]' }}">
            <path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/>
        </svg>
        <span>Pesan</span>
        <span data-message-badge class="{{ $unreadMessageCount > 0 ? '' : 'hidden' }} absolute -top-1.5 right-1 min-w-[19px] h-[19px] px-1 rounded-full bg-rose-500 text-white text-[10px] font-black flex items-center justify-center border-2 border-[#0B2B25] shadow-xs">
            {{ $unreadMessageCount > 99 ? '99+' : $unreadMessageCount }}
        </span>
    </a>

    <!-- Jurnal -->
    <a href="{{ route('student.journals') }}"
       data-ripple class="flex-1 flex items-center justify-center gap-1.5 h-12 px-3 rounded-[24px] text-[13px] font-extrabold transition-all duration-200 {{ $isJournal ? 'bg-[#C6F26B] text-[#0B2B25] shadow-xs' : 'text-[#B7CEC5] hover:text-white' }}"
       @if($isJournal) aria-current="page" @endif>
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="shrink-0">
            <path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H19a1 1 0 0 1 1 1v18a1 1 0 0 1-1 1H6.5a2.5 2.5 0 0 1-2.5-2.5z"/>
            <path d="M8 7h8M8 11h8M8 15h5"/>
        </svg>
        <span>Jurnal</span>
    </a>
</nav>
