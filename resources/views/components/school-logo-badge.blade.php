@props([
    'logoUrl' => null,
    'schoolId' => null,
    'schoolName' => null,
    'fallback' => 'V',
    'size' => 'md',
    'imgRadius' => null,
    'tone' => 'accent',
    'onlyWhenLogo' => false,
])

@php
    if ($logoUrl === null) {
        $themeService = app(\App\Services\SchoolThemeService::class);
        $branding = $schoolId !== null
            ? $themeService->resolveBrandingForSchoolId((int) $schoolId)
            : $themeService->resolveBrandingForUser(auth()->user());

        $logoUrl = $branding['logo_url'] ?? null;
        $schoolName ??= ($branding['name'] ?? null);
    }

    $sizeClasses = match ($size) {
        'sm' => 'w-9 h-9 rounded-xl text-xs',
        'lg' => 'w-16 h-16 rounded-[20px] text-2xl',
        default => 'w-14 h-14 rounded-2xl text-base',
    };

    $imgRadiusClass = $imgRadius ?? match ($size) {
        'sm' => 'rounded-lg',
        'lg' => 'rounded-2xl',
        default => 'rounded-xl',
    };

    $toneClasses = match ($tone) {
        'white' => 'bg-white text-[#0B2B25] border border-white/20 shadow-sm',
        default => 'bg-[#C6F26B] text-[#0B2B25] ring-2 ring-white/15 shadow-sm',
    };
@endphp

@if(! $onlyWhenLogo || $logoUrl)
    <div {{ $attributes->merge([
        'class' => "{$sizeClasses} {$toneClasses} flex items-center justify-center font-space font-extrabold shrink-0 overflow-hidden" . ($logoUrl ? ' p-0.5' : ''),
    ]) }}>
        @if($logoUrl)
            <img src="{{ $logoUrl }}" alt="Logo {{ $schoolName ?? 'Sekolah' }}" class="w-full h-full object-contain {{ $imgRadiusClass }}">
        @else
            {{ $fallback }}
        @endif
    </div>
@endif
