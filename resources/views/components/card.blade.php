@props([
    'title' => null,
    'subtitle' => null,
    'headerActions' => null,
    'footer' => null,
    'noPadding' => false,
])

<div {{ $attributes->merge(['class' => 'bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden transition-all duration-200']) }}>
    @if($title || $headerActions || isset($header))
        <div class="px-4 py-3 sm:px-5 sm:py-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 sm:gap-3">
            @if(isset($header))
                {{ $header }}
            @else
                <div class="min-w-0">
                    @if($title)
                        <h3 class="text-sm font-bold text-slate-900 tracking-tight truncate">{{ $title }}</h3>
                    @endif
                    @if($subtitle)
                        <p class="text-[11px] sm:text-xs text-slate-500 mt-0.5 font-medium">{{ $subtitle }}</p>
                    @endif
                </div>
                @if($headerActions)
                    <div class="flex flex-wrap items-center gap-2">
                        {{ $headerActions }}
                    </div>
                @endif
            @endif
        </div>
    @endif

    <div class="{{ $noPadding ? '' : 'p-3.5 sm:p-5' }} min-w-0">
        {{ $slot }}
    </div>

    @if($footer || isset($cardFooter))
        <div class="px-4 py-3 sm:px-5 sm:py-3.5 bg-slate-50/70 border-t border-slate-100 text-xs text-slate-500">
            {{ $footer ?? $cardFooter }}
        </div>
    @endif
</div>
