@php
    $currentStatus = request('status', '');
    $currentClassId = request('class_id', '');
    $currentSearch = request('search', '');
    $currentTeacherId = request('teacher_id', 'all');
@endphp

<div class="space-y-3 pb-10">

    {{-- Search Bar --}}
    <form method="GET" action="{{ route('kajur.students') }}" class="flex items-center gap-2">
        @if($currentClassId)<input type="hidden" name="class_id" value="{{ $currentClassId }}">@endif
        @if($currentStatus)<input type="hidden" name="status" value="{{ $currentStatus }}">@endif
        @if($currentTeacherId !== 'all')<input type="hidden" name="teacher_id" value="{{ $currentTeacherId }}">@endif
        <div class="relative flex-1">
            <svg class="w-3.5 h-3.5 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            <input type="text" name="search" value="{{ $currentSearch }}" placeholder="Cari siswa, NISN, DU/DI, atau guru..."
                   class="w-full pl-9 pr-3 py-2 rounded-2xl bg-white border border-slate-200/80 text-xs font-medium text-slate-900 focus:outline-none focus:border-[#0B2B25]">
        </div>
        <button type="submit" class="px-3.5 py-2 rounded-2xl bg-[#0B2B25] text-[#C6F26B] text-xs font-extrabold shrink-0 cursor-pointer">Cari</button>
    </form>

    {{-- Status & Class Filter Pills --}}
    <div class="flex items-center gap-1.5 overflow-x-auto py-0.5 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
        @foreach(['' => 'Semua (' . $students->total() . ')', 'plotted' => 'Aktif PKL', 'unplotted' => 'Belum Plotting'] as $val => $label)
            <a href="{{ route('kajur.students', array_filter(['search' => $currentSearch, 'class_id' => $currentClassId, 'teacher_id' => $currentTeacherId !== 'all' ? $currentTeacherId : null, 'status' => $val])) }}"
               class="shrink-0 px-3 py-1.5 rounded-full text-[11px] font-bold transition-all {{ $currentStatus === $val ? 'bg-[#0B2B25] text-[#C6F26B] shadow-xs' : 'bg-white text-slate-600 border border-slate-200/80' }}">
                {{ $label }}
            </a>
        @endforeach
        @foreach($classes as $c)
            <a href="{{ route('kajur.students', array_filter(['search' => $currentSearch, 'status' => $currentStatus, 'teacher_id' => $currentTeacherId !== 'all' ? $currentTeacherId : null, 'class_id' => $c->id])) }}"
               class="shrink-0 px-3 py-1.5 rounded-full text-[11px] font-bold transition-all {{ (string) $currentClassId === (string) $c->id ? 'bg-teal-700 text-white shadow-xs' : 'bg-white text-slate-600 border border-slate-200/80' }}">
                {{ $c->name }}
            </a>
        @endforeach
    </div>

    {{-- Student Cards --}}
    <div class="space-y-2.5">
        @forelse($students as $s)
            @php
                $spkl = $s->studentPkl;
                $isPlotted = $spkl && $spkl->status === 'active';
                $sName = $s->user?->name ?? $s->name ?? 'Siswa';
                $initial = collect(explode(' ', trim($sName)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
            @endphp
            <div class="bg-white rounded-2xl border border-slate-200/80 p-3 shadow-2xs space-y-2">
                <div class="flex items-start justify-between gap-2">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <div class="w-9 h-9 rounded-xl bg-[#0B2B25]/5 border border-[#0B2B25]/10 text-[#0B2B25] font-space font-bold text-xs flex items-center justify-center shrink-0">
                            {{ $initial }}
                        </div>
                        <div class="min-w-0">
                            <a href="{{ route('kajur.students.show', $s) }}" class="font-bold text-slate-900 hover:text-emerald-700 text-xs truncate block">{{ $sName }}</a>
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
                            {{ $isPlotted && $spkl->company ? $spkl->company->name : 'Belum ditentukan' }}
                        </p>
                        <p class="text-[10px] text-slate-400 truncate">
                            Pembimbing: {{ $isPlotted && $spkl->teacher ? $spkl->teacher->user->name : 'Belum ditunjuk' }}
                        </p>
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0">
                        <a href="{{ route('kajur.students.show', $s) }}"
                           class="px-2.5 py-1.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 font-extrabold text-[10.5px]">
                            Detail
                        </a>
                        <button type="button"
                                onclick="openAssignPlottingModal({{ json_encode([
                                    'student_id' => $s->id,
                                    'student_name' => $sName,
                                    'class_name' => $s->schoolClass?->name ?? '-',
                                    'company_id' => $spkl?->company_id,
                                    'teacher_id' => $spkl?->teacher_id,
                                    'action_url' => route('kajur.students.assign', $s),
                                ]) }})"
                                class="px-3 py-1.5 rounded-xl bg-[#0B2B25] text-[#C6F26B] font-extrabold text-[10.5px] shrink-0 cursor-pointer">
                            Plotting
                        </button>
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
