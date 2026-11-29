<div class="pt-3 mt-3 border-t border-slate-100 shrink-0">
    <div id="kajur-{{ $mode }}-footer-1" class="flex items-center justify-between gap-2.5">
        <x-button type="button" variant="secondary" size="md" class="flex-1 justify-center" onclick="document.getElementById('{{ $modalId }}').classList.add('hidden')">
            Batal
        </x-button>
        <button type="button"
                onclick="goToKajurCompanyWizardStep('{{ $mode }}', 2)"
                class="flex-1 inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl bg-[#0B2B25] text-[#C6F26B] text-xs font-extrabold shadow-sm active:scale-[0.98] transition-all cursor-pointer">
            <span>Lanjut</span>
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M9 5l7 7-7 7"/></svg>
        </button>
    </div>

    <div id="kajur-{{ $mode }}-footer-2" class="hidden flex items-center justify-between gap-2.5">
        <x-button type="button" variant="secondary" size="md" class="flex-1 justify-center" onclick="setKajurCompanyWizardStep('{{ $mode }}', 1)">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M15 19l-7-7 7-7"/></svg>
            <span>Kembali</span>
        </x-button>
        <x-button type="submit" variant="primary" size="md" class="flex-1 justify-center">
            {{ $submitLabel }}
        </x-button>
    </div>
</div>
