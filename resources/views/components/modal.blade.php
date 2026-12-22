@props([
    'id',
    'title' => '',
    'subtitle' => null,
    'maxWidth' => 'max-w-lg',
])

<div id="{{ $id }}" 
     class="fixed inset-0 z-50 hidden bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-3 sm:p-4 transition-all duration-200" 
     onclick="if(event.target === this) this.classList.add('hidden')"
     role="dialog" 
     aria-modal="true">
    <div class="bg-white rounded-2xl {{ $maxWidth }} w-full shadow-2xl border border-slate-200 overflow-hidden animate-in fade-in zoom-in-95 duration-200 my-0 max-h-[90dvh] flex flex-col">
        <!-- Modal Header -->
        <div class="px-4 py-3.5 sm:px-6 sm:py-4 bg-[#0B2B25] text-white flex items-center justify-between border-b border-[#12382F] shrink-0">
            <div class="min-w-0 pr-2">
                <h3 class="text-sm sm:text-base font-bold tracking-tight text-white truncate">{{ $title }}</h3>
                @if($subtitle)
                    <p class="text-[11px] sm:text-xs text-[#A9C2B9] mt-0.5 truncate">{{ $subtitle }}</p>
                @endif
            </div>
            <button type="button" 
                    aria-label="Tutup modal"
                    onclick="document.getElementById('{{ $id }}').classList.add('hidden')" 
                    class="p-1.5 text-slate-300 hover:text-white rounded-xl hover:bg-[#12382F] transition-colors cursor-pointer shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <!-- Modal Content Scrollable -->
        <div class="p-4 sm:p-6 overflow-y-auto flex-1 custom-scrollbar">
            {{ $slot }}
        </div>
    </div>
</div>
