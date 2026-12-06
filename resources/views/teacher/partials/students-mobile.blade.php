@php
    $currentStatus = $status ?? '';
    $currentSearch = $search ?? '';
    $pendingResetStudentIds = isset($pendingResetRequests)
        ? $pendingResetRequests->pluck('student_id')->flip()
        : collect();
@endphp

<div class="space-y-3 pb-10">

    {{-- Search Form --}}
    <form method="GET" action="{{ route('guru.students') }}" class="space-y-2">
        @if($currentStatus !== '')<input type="hidden" name="status" value="{{ $currentStatus }}">@endif
        <div class="flex items-center gap-2">
            <div class="relative flex-1">
                <svg class="w-3.5 h-3.5 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
                <input type="text" name="search" value="{{ $currentSearch }}" placeholder="Cari nama siswa, NISN, atau DU/DI..."
                       class="w-full pl-9 pr-3 py-2 rounded-2xl bg-white border border-slate-200/80 text-xs font-medium text-slate-900 focus:outline-none focus:border-[#0B2B25]">
            </div>
            <button type="submit" class="px-3.5 py-2 rounded-2xl bg-[#0B2B25] text-[#C6F26B] text-xs font-extrabold shrink-0 cursor-pointer">
                Cari
            </button>
        </div>
    </form>

    {{-- Status Filter Pills --}}
    <div class="flex items-center gap-1.5 overflow-x-auto py-0.5 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
        @foreach([
            '' => 'Semua (' . ($stats['total'] ?? 0) . ')',
            'started' => 'Sudah Mulai (' . ($stats['started'] ?? 0) . ')',
            'not_started' => 'Belum Mulai (' . ($stats['not_started'] ?? 0) . ')',
        ] as $val => $label)
            @php $isActive = $currentStatus === $val; @endphp
            <a href="{{ route('guru.students', array_filter(['search' => $currentSearch, 'status' => $val])) }}"
               class="shrink-0 px-3 py-1.5 rounded-full text-[11px] font-bold transition-all {{ $isActive ? 'bg-[#0B2B25] text-[#C6F26B] shadow-xs' : 'bg-white text-slate-600 border border-slate-200/80' }}">
                {{ $label }}
            </a>
        @endforeach
    </div>

    {{-- Student Cards --}}
    <div class="space-y-2.5">
        @forelse($placements as $sp)
            @php
                $student = $sp->student;
                $studentUser = $student?->user;
                $sName = $studentUser?->name ?? 'Siswa';
                $initial = collect(explode(' ', trim($sName)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
                $computedStatus = $sp->computed_status;
                $badgeVariant = match ($computedStatus) {
                    'active' => 'emerald',
                    'completed' => 'indigo',
                    'withdrawn', 'canceled' => 'rose',
                    default => 'amber',
                };
                $statusText = match ($computedStatus) {
                    'active' => 'Sudah Mulai',
                    'completed' => 'Selesai',
                    'withdrawn', 'canceled' => 'Dibatalkan',
                    default => 'Belum Mulai',
                };
                $cardBorderAccent = match ($computedStatus) {
                    'active' => 'border-l-emerald-500',
                    'completed' => 'border-l-indigo-500',
                    'withdrawn', 'canceled' => 'border-l-rose-500',
                    default => 'border-l-amber-400',
                };
                $hasPendingReset = $student && $pendingResetStudentIds->has($student->id);
            @endphp
            <div class="bg-white rounded-2xl border border-l-4 {{ $cardBorderAccent }} border-slate-200/80 p-3.5 shadow-2xs space-y-2.5">
                <div class="flex items-start justify-between gap-2">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <div class="w-9 h-9 rounded-xl bg-[#0B2B25]/5 border border-[#0B2B25]/10 text-[#0B2B25] font-space font-bold text-xs flex items-center justify-center shrink-0">
                            {{ $initial }}
                        </div>
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5">
                                @if($student)
                                    <a href="{{ route('guru.students.show', $student) }}" class="font-bold text-slate-900 hover:text-emerald-700 text-xs truncate">{{ $sName }}</a>
                                @else
                                    <h4 class="font-bold text-slate-900 text-xs truncate">{{ $sName }}</h4>
                                @endif
                                @if($hasPendingReset)
                                    <span class="px-1.5 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[9px] font-bold shrink-0">Minta Reset</span>
                                @endif
                            </div>
                            <p class="text-[10px] text-slate-400 font-mono truncate">{{ $student?->class?->name ?? '-' }} &bull; NISN {{ $student?->nisn ?? '-' }}</p>
                        </div>
                    </div>
                    <x-badge :variant="$badgeVariant" size="xs">
                        {{ $statusText }}
                    </x-badge>
                </div>

                <div class="flex items-center justify-between gap-2 pt-2 border-t border-slate-100 text-[11px]">
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-slate-700 truncate">
                            {{ $sp->company?->name ?? 'Belum ada DU/DI' }}
                        </p>
                        <p class="text-[10px] text-slate-400 truncate">
                            {{ $studentUser?->email ?? '-' }}
                        </p>
                    </div>
                    @if($student)
                        <div class="flex items-center gap-1.5 shrink-0">
                            <a href="{{ route('guru.students.show', $student) }}" class="px-3 py-1.5 rounded-xl bg-[#0B2B25] hover:bg-[#071E1A] text-[#C6F26B] font-extrabold text-[11px] active:scale-95 transition-all">
                                Detail 360°
                            </a>
                            <form method="POST" action="{{ route('guru.students.reset-password', $student) }}" class="shrink-0"
                                  onsubmit="var p = prompt('Kata sandi baru sementara siswa (min. 8 karakter). Kosongkan untuk dibuatkan otomatis:'); if (p === null) return false; this.new_password.value = p; return confirm('Reset kata sandi siswa {{ addslashes($sName) }} sekarang? Siswa wajib menggantinya saat login berikutnya.');">
                                @csrf
                                <input type="hidden" name="new_password" value="">
                                <button type="submit" class="px-2.5 py-1.5 rounded-xl border border-amber-200 bg-amber-50 hover:bg-amber-100 text-amber-900 font-bold text-[11px] cursor-pointer active:scale-95 transition-all">
                                    Reset Password
                                </button>
                            </form>
                        </div>
                    @endif
                </div>
            </div>
        @empty
            <div class="bg-white rounded-2xl border border-slate-200/80 p-8 text-center">
                <p class="text-xs font-bold text-slate-700">Belum Ada Siswa Binaan</p>
                <p class="text-[11px] text-slate-400 mt-1">Tidak ada siswa bimbingan yang sesuai dengan filter saat ini.</p>
            </div>
        @endforelse
    </div>

    @if($placements->hasPages())
        <div class="pt-1">
            {{ $placements->links() }}
        </div>
    @endif

</div>
