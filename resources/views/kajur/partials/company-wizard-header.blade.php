@php($step2Label = $step2Label ?? 'GPS & Kebijakan')

<div id="kajur-{{ $mode }}-wizard-tabs" class="grid grid-cols-2 gap-1.5 p-1 rounded-2xl bg-[#EEF3EF] border border-slate-200/70 mb-3 shrink-0">
    <button type="button"
            id="kajur-{{ $mode }}-tab-1"
            onclick="setKajurCompanyWizardStep('{{ $mode }}', 1)"
            class="flex items-center justify-center gap-1.5 py-2 px-2.5 rounded-xl text-[11px] font-extrabold transition-all cursor-pointer bg-[#0B2B25] text-[#C6F26B] shadow-2xs">
        <span class="w-4 h-4 rounded-full bg-[#C6F26B] text-[#0B2B25] text-[10px] font-black flex items-center justify-center shrink-0">1</span>
        <span class="truncate">Profil &amp; Jadwal</span>
    </button>
    <button type="button"
            id="kajur-{{ $mode }}-tab-2"
            onclick="goToKajurCompanyWizardStep('{{ $mode }}', 2)"
            class="flex items-center justify-center gap-1.5 py-2 px-2.5 rounded-xl text-[11px] font-bold transition-all cursor-pointer text-slate-600 hover:text-slate-900">
        <span class="w-4 h-4 rounded-full bg-slate-200 text-slate-600 text-[10px] font-black flex items-center justify-center shrink-0">2</span>
        <span class="truncate">{{ $step2Label }}</span>
    </button>
</div>
