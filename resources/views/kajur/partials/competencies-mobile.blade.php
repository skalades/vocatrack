<div class="space-y-3 pb-10">

    {{-- Top Add Button --}}
    <button type="button" onclick="document.getElementById('modal-add-cp').classList.remove('hidden')"
            class="w-full py-2.5 px-4 rounded-2xl bg-[#0B2B25] text-[#C6F26B] text-xs font-extrabold flex items-center justify-center gap-1.5 shadow-2xs active:scale-[0.99] transition-all cursor-pointer">
        <svg class="w-4 h-4 stroke-[2.2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
        <span>Tambah Capaian Pembelajaran ({{ $major->code }})</span>
    </button>

    {{-- 3-Box Compact Stats --}}
    <div class="grid grid-cols-3 gap-1.5 text-center bg-white rounded-2xl border border-slate-200/80 p-2.5 shadow-2xs">
        <div class="bg-emerald-50 rounded-xl py-1.5">
            <span class="font-space text-sm font-extrabold text-emerald-700 block leading-tight">{{ $learningObjectives->count() }}</span>
            <span class="text-[9px] font-bold text-emerald-600 uppercase">Total CP</span>
        </div>
        <div class="bg-indigo-50 rounded-xl py-1.5">
            <span class="font-space text-sm font-extrabold text-indigo-700 block leading-tight">{{ $learningObjectives->where('is_active', true)->count() }}</span>
            <span class="text-[9px] font-bold text-indigo-600 uppercase">Aktif</span>
        </div>
        <div class="bg-amber-50 rounded-xl py-1.5">
            <span class="font-space text-sm font-extrabold text-amber-700 block leading-tight">{{ $learningObjectives->sum('journals_count') }}</span>
            <span class="text-[9px] font-bold text-amber-600 uppercase">Jurnal</span>
        </div>
    </div>

    {{-- CP Cards --}}
    <div class="space-y-2.5">
        @forelse($learningObjectives as $lo)
            <div class="bg-white rounded-2xl border border-slate-200/80 p-3.5 shadow-2xs space-y-2">
                <div class="flex items-start justify-between gap-2">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="px-2 py-0.5 rounded-md font-mono font-black text-[11px] bg-emerald-50 text-emerald-800 border border-emerald-200 shrink-0">
                            {{ $lo->code }}
                        </span>
                        <span class="text-[10px] font-semibold text-slate-500 truncate">
                            {{ $lo->element_name ?? 'Keterampilan Teknis' }}
                        </span>
                    </div>
                    <span class="px-2 py-0.5 rounded-full text-[9.5px] font-bold border shrink-0 {{ $lo->is_active ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-100 text-slate-500 border-slate-200' }}">
                        {{ $lo->is_active ? 'Aktif' : 'Nonaktif' }}
                    </span>
                </div>

                <div>
                    <h4 class="font-bold text-slate-900 text-xs leading-snug">{{ $lo->title }}</h4>
                    @if($lo->description)
                        <p class="text-[11px] text-slate-500 line-clamp-2 mt-0.5 leading-relaxed">{{ $lo->description }}</p>
                    @endif
                </div>

                <div class="flex items-center justify-between pt-2 border-t border-slate-100 text-[10.5px]">
                    <span class="text-slate-500 font-mono">
                        {{ $lo->target_hours > 0 ? $lo->target_hours . ' JP' : '-' }} &bull; {{ $lo->journals_count }} aktivitas
                    </span>
                    <div class="flex items-center gap-1.5">
                        <button type="button"
                                data-cp="{{ json_encode([
                                    'id' => $lo->id,
                                    'code' => $lo->code,
                                    'title' => $lo->title,
                                    'element_name' => $lo->element_name,
                                    'description' => $lo->description,
                                    'target_hours' => $lo->target_hours,
                                    'sort_order' => $lo->sort_order,
                                    'is_active' => (bool) $lo->is_active,
                                    'update_url' => route('kajur.competencies.update', $lo),
                                ]) }}"
                                onclick="openEditCpModal(JSON.parse(this.dataset.cp))"
                                class="px-2.5 py-1 rounded-xl bg-slate-100 text-slate-700 font-bold text-[10.5px] cursor-pointer">
                            Edit
                        </button>
                        <form action="{{ route('kajur.competencies.destroy', $lo) }}" method="POST" onsubmit="return confirm('Hapus Capaian Pembelajaran ini?');" class="inline">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="px-2.5 py-1 rounded-xl bg-rose-50 text-rose-700 font-bold text-[10.5px] cursor-pointer">
                                Hapus
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        @empty
            <div class="bg-white rounded-2xl border border-slate-200/80 p-8 text-center">
                <p class="text-xs font-bold text-slate-700">Belum Ada Capaian Pembelajaran</p>
                <p class="text-[11px] text-slate-400 mt-1">Tambahkan butir CP/TP untuk jurusan {{ $major->name }}.</p>
            </div>
        @endforelse
    </div>

</div>
