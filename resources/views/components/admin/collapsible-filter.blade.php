@props([
    'id' => 'admin-filter-panel',
    'activeCount' => 0,
    'resetUrl' => null,
    'summaryText' => null,
])

<div class="bg-white rounded-2xl border border-slate-200/80 p-3 sm:p-4 shadow-xs space-y-2.5">
    {{-- Always-visible Primary Bar (Search + Toggle Filter on mobile/tablet) --}}
    <div class="flex items-center gap-2">
        <div class="flex-1 min-w-0">
            {{ $primary ?? '' }}
        </div>

        <button type="button"
                onclick="var p = document.getElementById('{{ $id }}'); p.classList.toggle('hidden'); this.setAttribute('aria-expanded', String(!p.classList.contains('hidden')));"
                aria-expanded="false"
                aria-controls="{{ $id }}"
                class="admin-mobile-flex items-center gap-1.5 px-3 py-2.5 rounded-xl border text-xs font-bold shrink-0 cursor-pointer transition-colors {{ $activeCount > 0 ? 'bg-[#0B2B25] text-[#C6F26B] border-[#0B2B25]' : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100' }}">
            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/>
            </svg>
            <span>Filter</span>
            @if($activeCount > 0)
                <span class="px-1.5 py-0.2 rounded-full text-[10px] font-black bg-[#C6F26B] text-[#0B2B25]">{{ $activeCount }}</span>
            @endif
        </button>

        @if($activeCount > 0 && $resetUrl)
            <a href="{{ $resetUrl }}" class="admin-mobile-flex items-center justify-center p-2.5 rounded-xl bg-rose-50 text-rose-600 border border-rose-200 shrink-0" title="Reset Filter">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </a>
        @endif
    </div>

    {{-- Secondary Filters (Collapsed by default on mobile/tablet, always open on desktop unless forced mobile) --}}
    <div id="{{ $id }}" class="hidden lg:block pt-2 lg:pt-0 border-t lg:border-t-0 border-slate-100">
        {{ $slot }}
    </div>

    @if($summaryText || isset($extra))
        <div class="pt-1 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-500">
            @if($summaryText)
                <span>{{ $summaryText }}</span>
            @endif
            {{ $extra ?? '' }}
        </div>
    @endif
</div>
