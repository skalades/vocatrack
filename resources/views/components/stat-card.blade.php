@props([
    'title' => null,
    'label' => null,
    'value' => 0,
    'subtitle' => null,
    'description' => null,
    'color' => 'indigo',
    'badge' => null,
    'badgeVariant' => 'neutral',
])

@php
    $displayTitle = $title ?? $label ?? '';
    $displaySubtitle = $subtitle ?? $description ?? null;

    $colorMap = [
        'forest' => [
            'bg' => 'bg-[#0B2B25]/10',
            'text' => 'text-[#0B2B25]',
            'border' => 'border-[#0B2B25]/20',
            'glow' => 'group-hover:shadow-[#0B2B25]/10',
        ],
        'lime' => [
            'bg' => 'bg-[#EEF6DF]',
            'text' => 'text-[#0B2B25]',
            'border' => 'border-[#CDE4A3]',
            'glow' => 'group-hover:shadow-[#C6F26B]/20',
        ],
        'indigo' => [
            'bg' => 'bg-indigo-50/80',
            'text' => 'text-indigo-600',
            'border' => 'border-indigo-100',
            'glow' => 'group-hover:shadow-indigo-500/10',
        ],
        'emerald' => [
            'bg' => 'bg-emerald-50/80',
            'text' => 'text-emerald-600',
            'border' => 'border-emerald-100',
            'glow' => 'group-hover:shadow-emerald-500/10',
        ],
        'amber' => [
            'bg' => 'bg-amber-50/80',
            'text' => 'text-amber-600',
            'border' => 'border-amber-100',
            'glow' => 'group-hover:shadow-amber-500/10',
        ],
        'blue' => [
            'bg' => 'bg-blue-50/80',
            'text' => 'text-blue-600',
            'border' => 'border-blue-100',
            'glow' => 'group-hover:shadow-blue-500/10',
        ],
        'rose' => [
            'bg' => 'bg-rose-50/80',
            'text' => 'text-rose-600',
            'border' => 'border-rose-100',
            'glow' => 'group-hover:shadow-rose-500/10',
        ],
        'purple' => [
            'bg' => 'bg-purple-50/80',
            'text' => 'text-purple-600',
            'border' => 'border-purple-100',
            'glow' => 'group-hover:shadow-purple-500/10',
        ],
        'teal' => [
            'bg' => 'bg-teal-50/80',
            'text' => 'text-teal-600',
            'border' => 'border-teal-100',
            'glow' => 'group-hover:shadow-teal-500/10',
        ],
    ];

    $scheme = $colorMap[$color] ?? $colorMap['indigo'];
@endphp

<div {{ $attributes->merge(['class' => 'admin-stat-card group relative overflow-hidden bg-white rounded-2xl p-3 sm:p-5 border border-slate-200/80 shadow-2xs hover-lift hover:border-slate-300 hover:shadow-lg transition-all duration-300']) }}>
    <div class="flex items-start justify-between gap-2 sm:gap-4">
        <div class="flex-1 min-w-0">
            <span class="text-[9.5px] sm:text-[11px] font-bold text-slate-400 uppercase tracking-wider block mb-1 sm:mb-1.5 leading-tight line-clamp-1">
                {{ $displayTitle }}
            </span>
            <div class="flex items-baseline gap-1.5 sm:gap-2 flex-wrap">
                <span class="font-space text-base sm:text-2xl lg:text-3xl font-extrabold text-slate-900 tracking-tight stat-counter tabular-nums leading-tight truncate" data-target="{{ is_numeric($value) ? $value : '' }}">
                    {{ $value }}
                </span>
                @if($badge)
                    <x-badge :variant="$badgeVariant" size="xs">
                        {{ $badge }}
                    </x-badge>
                @endif
            </div>
            @if($displaySubtitle)
                <p class="text-[10px] sm:text-xs text-slate-500 mt-1 sm:mt-1.5 font-medium truncate">
                    {{ $displaySubtitle }}
                </p>
            @endif
        </div>

        @if(isset($icon))
            <div class="w-8 h-8 sm:w-12 sm:h-12 rounded-xl {{ $scheme['bg'] }} {{ $scheme['text'] }} border {{ $scheme['border'] }} flex items-center justify-center shrink-0 shadow-2xs group-hover:scale-110 group-hover:rotate-3 transition-transform duration-300 [&>svg]:w-4 [&>svg]:h-4 sm:[&>svg]:w-6 sm:[&>svg]:h-6">
                {{ $icon }}
            </div>
        @endif
    </div>
</div>
