@php
    $currentClassId = request('class_id', '');
@endphp

<div class="space-y-3 pb-10">

    {{-- Top Export Action & Class Filter --}}
    <div class="flex items-center justify-between gap-2">
        <span class="text-xs font-extrabold text-slate-800">{{ $records->total() }} Peserta Terdata</span>
        <a href="{{ route('walikelas.grades', array_merge(request()->query(), ['export' => 'csv'])) }}"
           class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-[11px] font-extrabold text-[#0B2B25] bg-[#C6F26B] hover:bg-[#b8e858] shadow-2xs shrink-0">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            <span>Ekspor CSV</span>
        </a>
    </div>

    @if($classes->count() > 1)
        <div class="flex items-center gap-1.5 overflow-x-auto py-0.5 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
            <a href="{{ route('walikelas.grades') }}"
               class="shrink-0 px-3 py-1.5 rounded-full text-[11px] font-bold {{ empty($currentClassId) ? 'bg-[#0B2B25] text-[#C6F26B]' : 'bg-white text-slate-600 border border-slate-200/80' }}">
                Semua ({{ $classes->count() }})
            </a>
            @foreach($classes as $c)
                <a href="{{ route('walikelas.grades', ['class_id' => $c->id]) }}"
                   class="shrink-0 px-3 py-1.5 rounded-full text-[11px] font-bold {{ (string) $currentClassId === (string) $c->id ? 'bg-[#0B2B25] text-[#C6F26B]' : 'bg-white text-slate-600 border border-slate-200/80' }}">
                    {{ $c->name }}
                </a>
            @endforeach
        </div>
    @endif

    {{-- Grade Cards --}}
    <div class="space-y-2.5">
        @forelse($records as $r)
            @php
                $ass = $r->assessment;
                $scoreDudi = $ass ? round(($ass->score_dudi_discipline + $ass->score_dudi_technical + $ass->score_dudi_initiative) / 3, 1) : null;
                $scoreGuru = $ass ? $ass->score_teacher_report : null;
                $finalScore = $ass ? $ass->final_score : null;
            @endphp
            <div class="bg-white rounded-2xl border border-slate-200/80 p-3 shadow-2xs space-y-2">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <h4 class="font-bold text-slate-900 text-xs truncate">{{ $r->student?->user?->name ?? 'Siswa' }}</h4>
                        <p class="text-[10px] text-slate-500 truncate">{{ $r->company?->name ?? '-' }} &bull; {{ $r->student?->schoolClass?->name ?? '-' }}</p>
                    </div>
                    <div class="flex items-center gap-1 shrink-0">
                        <x-badge :variant="$ass ? 'emerald' : 'amber'" size="xs">
                            {{ $ass ? 'Dinilai' : 'Belum' }}
                        </x-badge>
                        @if($r->certificate)
                            <x-badge variant="indigo" size="xs">Sertifikat</x-badge>
                        @endif
                    </div>
                </div>

                <div class="grid grid-cols-3 gap-1.5 text-center bg-slate-50 rounded-xl p-2 border border-slate-100">
                    <div>
                        <span class="text-[9px] text-slate-400 font-bold uppercase block">DU/DI (60%)</span>
                        <span class="font-space font-bold text-xs text-slate-800">{{ $scoreDudi ?? '—' }}</span>
                    </div>
                    <div>
                        <span class="text-[9px] text-slate-400 font-bold uppercase block">Guru (40%)</span>
                        <span class="font-space font-bold text-xs text-slate-800">{{ $scoreGuru ?? '—' }}</span>
                    </div>
                    <div>
                        <span class="text-[9px] text-slate-400 font-bold uppercase block">Nilai Akhir</span>
                        <span class="font-space font-extrabold text-xs {{ $finalScore >= 75 ? 'text-emerald-700' : 'text-slate-900' }}">{{ $finalScore ?? '—' }}</span>
                    </div>
                </div>
            </div>
        @empty
            <div class="bg-white rounded-2xl border border-slate-200/80 p-8 text-center">
                <p class="text-xs font-bold text-slate-700">Belum Ada Rekap Nilai</p>
                <p class="text-[11px] text-slate-400 mt-1">Siswa rombel Anda belum memiliki data penilaian.</p>
            </div>
        @endforelse
    </div>

    @if($records->hasPages())
        <div class="pt-1">
            {{ $records->links() }}
        </div>
    @endif

</div>
