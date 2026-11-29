@php
    $currentStatus = request('status', '');
    $currentClassId = request('class_id', '');
    $currentDate = request('date', '');
@endphp

<div class="space-y-3 pb-10">

    {{-- Date Filter --}}
    <form method="GET" action="{{ route('walikelas.journals') }}" class="flex items-center gap-2">
        @if($currentStatus)<input type="hidden" name="status" value="{{ $currentStatus }}">@endif
        @if($currentClassId)<input type="hidden" name="class_id" value="{{ $currentClassId }}">@endif
        <input type="date" name="date" value="{{ $currentDate }}"
               class="flex-1 px-3 py-2 rounded-2xl bg-white border border-slate-200/80 text-xs font-mono text-slate-900 focus:outline-none focus:border-[#0B2B25]">
        <button type="submit" class="px-3.5 py-2 rounded-2xl bg-[#0B2B25] text-[#C6F26B] text-xs font-extrabold shrink-0 cursor-pointer">
            Filter
        </button>
        @if($currentDate || $currentStatus || $currentClassId)
            <a href="{{ route('walikelas.journals') }}" class="px-3 py-2 rounded-2xl bg-white border border-slate-200 text-xs font-bold text-slate-600 shrink-0">
                Reset
            </a>
        @endif
    </form>

    {{-- Status Pills --}}
    <div class="flex items-center gap-1.5 overflow-x-auto py-0.5 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
        @foreach([
            '' => 'Semua (' . $journals->total() . ')',
            'pending_teacher' => 'Menunggu Guru',
            'pending_dudi' => 'Menunggu DU/DI',
            'approved' => 'Disetujui',
            'rejected' => 'Revisi',
        ] as $val => $label)
            <a href="{{ route('walikelas.journals', array_filter(['date' => $currentDate, 'class_id' => $currentClassId, 'status' => $val])) }}"
               class="shrink-0 px-3 py-1.5 rounded-full text-[11px] font-bold transition-all {{ $currentStatus === $val ? 'bg-[#0B2B25] text-[#C6F26B] shadow-xs' : 'bg-white text-slate-600 border border-slate-200/80' }}">
                {{ $label }}
            </a>
        @endforeach
    </div>

    {{-- Journal Cards --}}
    <div class="space-y-2.5">
        @forelse($journals as $j)
            @php
                $spkl = $j->studentPkl;
                $student = $spkl?->student;
                $studentName = $student?->user?->name ?? 'Siswa';
                $badgeVariant = match($j->status) {
                    'approved' => 'emerald',
                    'review_guru', 'pending_teacher' => 'amber',
                    'submitted', 'pending_dudi' => 'blue',
                    'revision' => 'rose',
                    default => 'slate'
                };
                $statusLabel = match($j->status) {
                    'approved' => 'Disetujui',
                    'review_guru', 'pending_teacher' => 'Menunggu Guru',
                    'submitted', 'pending_dudi' => 'Menunggu DU/DI',
                    'revision' => 'Perlu Revisi',
                    'draft' => 'Draft',
                    default => ucfirst($j->status)
                };
            @endphp
            <div class="bg-white rounded-2xl border border-slate-200/80 p-3 shadow-2xs space-y-2">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <h4 class="font-bold text-slate-900 text-xs truncate">{{ $studentName }}</h4>
                        <p class="text-[10px] text-slate-400 font-mono">
                            {{ \Carbon\Carbon::parse($j->date)->isoFormat('ddd, D MMM Y') }} &bull; {{ $student?->schoolClass?->name ?? '-' }}
                        </p>
                    </div>
                    <x-badge :variant="$badgeVariant" size="xs">{{ $statusLabel }}</x-badge>
                </div>

                <p class="text-xs text-slate-700 leading-relaxed line-clamp-3">
                    {{ $j->activity_description ?? $j->activity ?? $j->content ?? '-' }}
                </p>

                <div class="pt-1.5 border-t border-slate-100 text-[10.5px] text-slate-500 flex items-center justify-between">
                    <span class="truncate">Pembimbing: <strong class="text-slate-700">{{ $spkl?->teacher?->user?->name ?? '-' }}</strong></span>
                </div>
            </div>
        @empty
            <div class="bg-white rounded-2xl border border-slate-200/80 p-8 text-center">
                <p class="text-xs font-bold text-slate-700">Tidak Ada Data Jurnal</p>
                <p class="text-[11px] text-slate-400 mt-1">Belum ada catatan jurnal kerja pada filter ini.</p>
            </div>
        @endforelse
    </div>

    @if($journals->hasPages())
        <div class="pt-1">
            {{ $journals->links() }}
        </div>
    @endif

</div>
