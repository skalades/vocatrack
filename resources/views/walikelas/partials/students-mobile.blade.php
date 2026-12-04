@php
    $currentStatus = request('status', '');
    $currentClassId = request('class_id', '');
    $currentSearch = request('search', '');
@endphp

<div class="space-y-3 pb-10">

    {{-- Search & Status Filter --}}
    <form method="GET" action="{{ route('walikelas.students') }}" class="space-y-2">
        @if($currentClassId)<input type="hidden" name="class_id" value="{{ $currentClassId }}">@endif
        @if($currentStatus)<input type="hidden" name="status" value="{{ $currentStatus }}">@endif
        <div class="flex items-center gap-2">
            <div class="relative flex-1">
                <svg class="w-3.5 h-3.5 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
                <input type="text" name="search" value="{{ $currentSearch }}" placeholder="Cari nama atau NISN..."
                       class="w-full pl-9 pr-3 py-2 rounded-2xl bg-white border border-slate-200/80 text-xs font-medium text-slate-900 focus:outline-none focus:border-[#0B2B25]">
            </div>
            <button type="submit" class="px-3.5 py-2 rounded-2xl bg-[#0B2B25] text-[#C6F26B] text-xs font-extrabold shrink-0 cursor-pointer">
                Cari
            </button>
        </div>
    </form>

    {{-- Status & Class Filter Pills --}}
    <div class="flex items-center gap-1.5 overflow-x-auto py-0.5 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
        @foreach(['' => 'Semua (' . $students->total() . ')', 'plotted' => 'Aktif PKL', 'unplotted' => 'Belum Plotting'] as $val => $label)
            @php $isActive = $currentStatus === $val; @endphp
            <a href="{{ route('walikelas.students', array_filter(['search' => $currentSearch, 'class_id' => $currentClassId, 'status' => $val])) }}"
               class="shrink-0 px-3 py-1.5 rounded-full text-[11px] font-bold transition-all {{ $isActive ? 'bg-[#0B2B25] text-[#C6F26B] shadow-xs' : 'bg-white text-slate-600 border border-slate-200/80' }}">
                {{ $label }}
            </a>
        @endforeach
        @if($classes->count() > 1)
            @foreach($classes as $c)
                <a href="{{ route('walikelas.students', array_filter(['search' => $currentSearch, 'status' => $currentStatus, 'class_id' => $c->id])) }}"
                   class="shrink-0 px-3 py-1.5 rounded-full text-[11px] font-bold transition-all {{ (string) $currentClassId === (string) $c->id ? 'bg-teal-700 text-white shadow-xs' : 'bg-white text-slate-600 border border-slate-200/80' }}">
                    {{ $c->name }}
                </a>
            @endforeach
        @endif
    </div>

    {{-- Student Cards --}}
    <div class="space-y-2.5">
        @forelse($students as $s)
            @php
                $spkl = $s->activePkl;
                $isPlotted = (bool) $spkl;
                $sName = $s->user?->name ?? 'Siswa';
                $initial = collect(explode(' ', trim($sName)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
            @endphp
            <div class="bg-white rounded-2xl border border-slate-200/80 p-3 shadow-2xs space-y-2">
                <div class="flex items-start justify-between gap-2">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <div class="w-9 h-9 rounded-xl bg-[#0B2B25]/5 border border-[#0B2B25]/10 text-[#0B2B25] font-space font-bold text-xs flex items-center justify-center shrink-0">
                            {{ $initial }}
                        </div>
                        <div class="min-w-0">
                            <a href="{{ route('walikelas.students.show', $s) }}" class="font-bold text-slate-900 hover:text-emerald-700 text-xs truncate block">{{ $sName }}</a>
                            <p class="text-[10px] text-slate-400 font-mono truncate">{{ $s->schoolClass?->name ?? '-' }} &bull; NISN {{ $s->nisn ?? '-' }}</p>
                        </div>
                    </div>
                    <x-badge :variant="$isPlotted ? 'emerald' : 'amber'" size="xs">
                        {{ $isPlotted ? 'Aktif PKL' : 'Belum Plotting' }}
                    </x-badge>
                </div>

                <div class="flex items-center justify-between gap-2 pt-2 border-t border-slate-100 text-[11px]">
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-slate-700 truncate">
                            {{ $isPlotted && $spkl->company ? $spkl->company->name : 'Belum ada DU/DI' }}
                        </p>
                        <p class="text-[10px] text-slate-400 truncate">
                            Pembimbing: {{ $isPlotted && $spkl->teacher ? $spkl->teacher->user->name : 'Belum ditunjuk' }}
                        </p>
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0">
                        <a href="{{ route('walikelas.students.show', $s) }}" class="px-2.5 py-1.5 rounded-xl bg-[#0B2B25] text-[#C6F26B] font-extrabold text-[10.5px]">
                            Detail
                        </a>
                        <form method="POST" action="{{ route('walikelas.students.reset-password', $s) }}" class="shrink-0"
                              onsubmit="var p = prompt('Kata sandi sementara siswa (min. 8 karakter). Kosongkan untuk dibuatkan otomatis:'); if (p === null) return false; this.new_password.value = p; return confirm('Reset kata sandi siswa ini? Siswa wajib menggantinya saat login berikutnya.');">
                            @csrf
                            <input type="hidden" name="new_password" value="">
                            <button type="submit" class="px-2.5 py-1.5 rounded-xl border border-amber-200 bg-amber-50 hover:bg-amber-100 text-amber-900 font-bold text-[10.5px] cursor-pointer">
                                Reset Sandi
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        @empty
            <div class="bg-white rounded-2xl border border-slate-200/80 p-8 text-center">
                <p class="text-xs font-bold text-slate-700">Data Siswa Tidak Ditemukan</p>
                <p class="text-[11px] text-slate-400 mt-1">Tidak ada siswa yang sesuai dengan filter saat ini.</p>
            </div>
        @endforelse
    </div>

    @if($students->hasPages())
        <div class="pt-1">
            {{ $students->links() }}
        </div>
    @endif

</div>
