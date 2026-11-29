<div class="space-y-3 pb-10">

    {{-- Top Action Button --}}
    <button type="button" onclick="document.getElementById('modal-kajur-assignment').classList.remove('hidden')"
            class="w-full py-2.5 px-4 rounded-2xl bg-[#0B2B25] text-[#C6F26B] text-xs font-extrabold flex items-center justify-center gap-1.5 shadow-2xs active:scale-[0.99] transition-all cursor-pointer">
        <svg class="w-4 h-4 stroke-[2.2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
        <span>Tugaskan Monitoring Jurusan</span>
    </button>

    {{-- Stage Filter Pills --}}
    <div class="flex items-center gap-1.5 overflow-x-auto py-0.5 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
        @foreach(['' => 'Semua', 'monitoring_1' => 'Monitoring 1', 'monitoring_2' => 'Monitoring 2', 'insidental' => 'Insidental'] as $val => $label)
            <a href="{{ route('kajur.supervisions', array_filter(['pkl_period_id' => $selectedPeriodId, 'company_id' => request('company_id'), 'stage' => $val])) }}"
               class="shrink-0 px-3 py-1.5 rounded-full text-[11px] font-bold transition-all {{ request('stage', '') === $val ? 'bg-[#0B2B25] text-[#C6F26B] shadow-xs' : 'bg-white text-slate-600 border border-slate-200/80' }}">
                {{ $label }}
            </a>
        @endforeach
    </div>

    {{-- Penugasan Monitoring Aktif --}}
    <section class="space-y-2">
        <h3 class="text-xs font-extrabold text-slate-900 px-0.5">Penugasan Monitoring ({{ $assignments->total() }})</h3>
        @forelse($assignments as $assignment)
            @php
                $totalItems = $assignment->items->count();
                $completedItems = $assignment->items->whereNotNull('completed_at')->count();
                $hasPending = $completedItems < $totalItems;
                $groupedCompanies = $assignment->items->groupBy('company_id');
            @endphp
            <div class="bg-white rounded-2xl border border-slate-200/80 p-3.5 shadow-2xs space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <span class="inline-flex items-center px-2 py-0.5 rounded-lg text-[10px] font-bold border {{ $assignment->stage_badge_class }}">
                        {{ $assignment->stage_label }}
                    </span>
                    <span class="text-[10px] font-extrabold px-2 py-0.5 rounded-full {{ $hasPending ? 'bg-amber-50 text-amber-800 border border-amber-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200' }}">
                        {{ $hasPending ? "{$completedItems}/{$totalItems} Selesai" : 'Semua Selesai' }}
                    </span>
                </div>

                <div>
                    <h4 class="text-xs font-bold text-slate-900">Petugas: {{ $assignment->teacher->user->name ?? '-' }}</h4>
                    <p class="text-[10px] text-slate-400">
                        {{ $assignment->pklPeriod->name ?? '-' }}
                        @if($assignment->scheduled_date) &bull; Target {{ $assignment->scheduled_date->translatedFormat('d M Y') }} @endif
                    </p>
                </div>

                <div class="flex flex-wrap gap-1">
                    @foreach($groupedCompanies as $items)
                        @php $comp = $items->first()->company; @endphp
                        <span class="px-2 py-0.5 rounded-lg bg-slate-100 text-slate-700 text-[10px] font-semibold">
                            {{ $comp->name ?? 'DU/DI' }}
                        </span>
                    @endforeach
                </div>

                @if($hasPending)
                    <div class="pt-1.5 border-t border-slate-100 flex justify-end">
                        <form action="{{ route('kajur.supervisions.assignments.destroy', $assignment->id) }}" method="POST" onsubmit="return confirm('Batalkan target siswa yang belum selesai?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="px-2.5 py-1 rounded-xl text-[10.5px] font-bold text-rose-700 bg-rose-50 border border-rose-200 cursor-pointer">
                                Batalkan
                            </button>
                        </form>
                    </div>
                @endif
            </div>
        @empty
            <div class="bg-white rounded-2xl border border-slate-200/80 p-5 text-center text-[11px] text-slate-500">
                Belum ada penugasan monitoring khusus.
            </div>
        @endforelse
    </section>

    {{-- Riwayat Kunjungan & Berita Acara --}}
    <section class="space-y-2 pt-1">
        <h3 class="text-xs font-extrabold text-slate-900 px-0.5">Kunjungan Supervisi ({{ $supervisions->total() }})</h3>
        @forelse($supervisions as $visit)
            <div class="bg-white rounded-2xl border border-slate-200/80 p-3.5 shadow-2xs space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <span class="inline-flex items-center px-2 py-0.5 rounded-lg text-[10px] font-bold border {{ $visit->stage_badge_class }}">
                        {{ $visit->stage_label }}
                    </span>
                    <span class="text-[10px] text-slate-400 font-mono">
                        {{ $visit->visit_date ? $visit->visit_date->translatedFormat('d M Y') : '-' }}
                    </span>
                </div>

                <div>
                    <h4 class="text-xs font-bold text-slate-900 truncate">{{ $visit->company->name ?? 'Perusahaan Mitra' }}</h4>
                    <p class="text-[10px] text-slate-500 truncate">Petugas: {{ $visit->teacher->user->name ?? '-' }} &bull; {{ $visit->studentPkls->count() }} siswa</p>
                </div>

                <p class="text-[11px] text-slate-600 line-clamp-2 leading-relaxed bg-slate-50 p-2 rounded-xl border border-slate-100">
                    {{ $visit->student_progress_summary }}
                </p>

                <div class="pt-1 border-t border-slate-100 flex justify-end">
                    <a href="{{ route('kajur.supervisions.pdf', $visit->id) }}"
                       class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-rose-50 text-rose-700 border border-rose-200 text-[10.5px] font-bold">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        <span>Berita Acara PDF</span>
                    </a>
                </div>
            </div>
        @empty
            <div class="bg-white rounded-2xl border border-slate-200/80 p-6 text-center text-[11px] text-slate-500">
                Belum ada catatan kunjungan supervisi.
            </div>
        @endforelse
    </section>

    @if($supervisions->hasPages())
        <div class="pt-1">
            {{ $supervisions->links() }}
        </div>
    @endif

</div>
