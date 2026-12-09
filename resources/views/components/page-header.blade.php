@props([
    'title',
    'subtitle' => null,
    'badge' => null,
    'badgeVariant' => 'indigo',
    'context' => null,
    'showClock' => true,
    'icon' => null,
])

@php
    $user = auth()->user();
    $roleName = match($user?->role ?? '') {
        'admin-sekolah' => 'ADMIN SEKOLAH',
        'guru-pembimbing' => 'GURU PEMBIMBING',
        'pembimbing-dudi' => 'PEMBIMBING INDUSTRI DU/DI',
        'kepala-sekolah' => 'KEPALA SEKOLAH',
        'super-admin' => 'SUPER ADMIN PLATFORM',
        'siswa' => 'SISWA PKL',
        default => strtoupper(str_replace('-', ' ', $user?->role ?? 'VOKATRACK'))
    };

    $displayBadge = $badge ?? $roleName;

    $displayContext = $context ?? (
        $user?->school?->name
        ?? ($user?->supervisor?->company?->name
        ?? ($user?->role === 'super-admin' ? 'VokaTrack Enterprise Cloud' : 'SMK Terpadu'))
    );

    // Varian forest (hijau tua + lime) — senada portal siswa & dashboard guru
    $isForest = in_array($user?->role, ['guru-pembimbing', 'super-admin', 'pembimbing-dudi', 'admin-sekolah', 'kepala-sekolah'], true);
    $isAdminSchool = $user?->role === 'admin-sekolah';
    $isTeacherRole = $user?->role === 'guru-pembimbing';
    $hasActionSlot = trim($slot) !== '';

    $wrapperClass = $isForest
        ? 'vt-hero relative z-20 bg-[#0B2B25] rounded-2xl sm:rounded-[28px] p-4 sm:p-6 lg:p-7 text-white shadow-xl shadow-[#0B2B25]/20 mb-4 sm:mb-6'
        : 'relative z-20 bg-gradient-to-br from-slate-900 via-indigo-950 to-slate-900 rounded-2xl sm:rounded-3xl p-4 sm:p-6 lg:p-7 text-white shadow-xl shadow-slate-950/20 border border-slate-800 mb-4 sm:mb-6';
    if ($isAdminSchool) {
        $wrapperClass .= ' admin-page-header-shell' . ($hasActionSlot ? '' : ' admin-page-header-empty');
    } elseif ($isTeacherRole) {
        $wrapperClass .= ' teacher-page-header-shell' . ($hasActionSlot ? '' : ' teacher-page-header-empty');
    }
    $heroChromeClass = $isAdminSchool ? 'admin-page-hero-chrome ' : ($isTeacherRole ? 'teacher-page-hero-chrome ' : '');
    $actionsSlotClass = $isAdminSchool ? 'admin-page-header-actions ' : ($isTeacherRole ? 'teacher-page-header-actions ' : '');
    $badgeClass = $isForest
        ? 'bg-[#C6F26B] text-[#0B2B25]'
        : 'bg-indigo-500/20 text-indigo-300 border border-indigo-400/30';
    $mutedText = $isForest ? 'text-[#A9C2B9]' : 'text-slate-300';
    $clockAccent = $isForest ? 'text-[#C6F26B]' : 'text-amber-300';
@endphp

<div {{ $attributes->merge(['class' => $wrapperClass]) }} @if($isForest) data-reveal data-spotlight @endif>
    <div class="absolute inset-0 overflow-hidden {{ $isForest ? 'rounded-2xl sm:rounded-[28px]' : 'rounded-2xl sm:rounded-3xl' }} pointer-events-none" aria-hidden="true">
        @if($isForest)
            <div class="{{ $heroChromeClass }}absolute -right-24 -top-24 w-96 h-96 rounded-full border border-white/[0.07]"></div>
            <div class="{{ $heroChromeClass }}absolute -right-6 -top-6 w-60 h-60 rounded-full border border-white/[0.07]"></div>
            <div class="{{ $heroChromeClass }}absolute -left-16 -bottom-24 w-72 h-72 rounded-full bg-[#C6F26B]/10 blur-3xl"></div>
        @else
            <!-- Radial Glow Light Orb -->
            <div class="absolute -right-10 -bottom-10 w-64 h-64 rounded-full bg-indigo-500/15 blur-3xl"></div>
        @endif
    </div>

    <div class="relative z-10 space-y-2.5 sm:space-y-4">
        <!-- Top Meta Bar: Role / Module Badge + Context / School / Company + Synchronized Live Clock & Date -->
        <div class="{{ $heroChromeClass }}flex flex-wrap items-center justify-between gap-2 pb-2.5 sm:pb-3 border-b border-white/10">
            <div class="flex items-center gap-1.5 sm:gap-2 flex-wrap min-w-0">
                <span class="inline-flex items-center px-2 sm:px-2.5 py-0.5 rounded-full text-[9.5px] sm:text-[10px] font-extrabold uppercase tracking-wider {{ $badgeClass }}">
                    {{ $displayBadge }}
                </span>
                <span class="text-xs {{ $isForest ? 'text-white/30' : 'text-slate-500' }} hidden sm:inline">&bull;</span>
                <span class="text-[11px] sm:text-xs font-semibold {{ $mutedText }} truncate max-w-[200px] sm:max-w-sm">{{ $displayContext }}</span>
            </div>

            @if($showClock)
                <!-- Synchronized Live Date & Clock Widget -->
                <div class="inline-flex items-center gap-1.5 sm:gap-2.5 px-2.5 sm:px-3.5 py-1 sm:py-1.5 rounded-xl sm:rounded-2xl {{ $isForest ? 'bg-white/[0.06] border border-white/10' : 'bg-white/10 backdrop-blur-md border border-white/15 shadow-inner' }} text-[10.5px] sm:text-xs text-slate-200">
                    <div class="hidden sm:flex items-center gap-1.5 font-semibold {{ $isForest ? 'text-white/80' : 'text-slate-200' }}">
                        <svg class="w-3.5 h-3.5 {{ $isForest ? 'text-[#C6F26B]' : 'text-indigo-300' }} shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        <span class="live-clock-date">{{ \Carbon\Carbon::now()->isoFormat('dddd, D MMMM Y') }}</span>
                    </div>
                    <span class="text-white/30 hidden sm:inline">&bull;</span>
                    <div class="flex items-center gap-1.5 font-mono font-bold {{ $clockAccent }}">
                        <svg class="w-3 h-3 sm:w-3.5 sm:h-3.5 {{ $clockAccent }} shrink-0 animate-pulse" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span class="live-clock-time">{{ \Carbon\Carbon::now()->format('H:i:s') }} WIB</span>
                    </div>
                </div>
            @endif
        </div>

        <!-- Main Title & Action Buttons -->
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-3 sm:gap-5">
            <div class="{{ $heroChromeClass }}space-y-1 sm:space-y-1.5 min-w-0">
                <h1 class="{{ $isForest ? 'font-display text-lg sm:text-2xl lg:text-[26px] font-bold' : 'text-lg sm:text-2xl font-black' }} tracking-tight text-white flex items-center gap-2">
                    @if($icon)
                        <span class="shrink-0">{!! $icon !!}</span>
                    @endif
                    <span class="leading-snug">{{ $title }}</span>
                </h1>
                @if($subtitle)
                    <p class="text-[11px] sm:text-sm {{ $mutedText }} font-medium max-w-3xl leading-relaxed line-clamp-2 sm:line-clamp-none">
                        {{ $subtitle }}
                    </p>
                @endif
            </div>

            @if($hasActionSlot)
                <!-- Header Quick Actions Slot -->
                <div class="{{ $actionsSlotClass }}flex flex-wrap items-center gap-2 shrink-0">
                    {{ $slot }}
                </div>
            @endif
        </div>
    </div>
</div>
