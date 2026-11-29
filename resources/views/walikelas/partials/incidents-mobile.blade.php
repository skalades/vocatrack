@php
    $currentStatus = request('status', '');
    $currentClassId = request('class_id', '');
@endphp

<div class="space-y-3 pb-10">

    {{-- Status Pills --}}
    <div class="flex items-center gap-1.5 overflow-x-auto py-0.5 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
        @foreach([
            '' => 'Semua (' . $incidents->total() . ')',
            'submitted' => 'Baru Masuk',
            'in_progress' => 'Ditangani',
            'resolved' => 'Selesai',
        ] as $val => $label)
            <a href="{{ route('walikelas.incidents', array_filter(['class_id' => $currentClassId, 'status' => $val])) }}"
               class="shrink-0 px-3 py-1.5 rounded-full text-[11px] font-bold transition-all {{ $currentStatus === $val ? 'bg-[#0B2B25] text-[#C6F26B] shadow-xs' : 'bg-white text-slate-600 border border-slate-200/80' }}">
                {{ $label }}
            </a>
        @endforeach
    </div>

    {{-- Incident Cards --}}
    <div class="space-y-2.5">
        @forelse($incidents as $inc)
            <div class="bg-white rounded-2xl border {{ $inc->urgency === 'critical' ? 'border-rose-300 bg-rose-50/20' : 'border-slate-200/80' }} p-3.5 shadow-2xs space-y-2">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <h4 class="font-bold text-slate-900 text-xs truncate">{{ $inc->studentPkl?->student?->user?->name ?? 'Siswa' }}</h4>
                        <p class="text-[10px] text-slate-400">{{ $inc->studentPkl?->student?->schoolClass?->name ?? '-' }} &bull; {{ $inc->created_at->diffForHumans() }}</p>
                    </div>
                    <div class="flex items-center gap-1 shrink-0">
                        <x-badge :variant="$inc->urgency === 'critical' ? 'rose' : ($inc->urgency === 'high' ? 'amber' : 'indigo')" size="xs">
                            {{ strtoupper($inc->urgency ?? 'medium') }}
                        </x-badge>
                        <x-badge :variant="$inc->status === 'resolved' ? 'emerald' : 'amber'" size="xs">
                            {{ strtoupper($inc->status) }}
                        </x-badge>
                    </div>
                </div>

                <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-100 space-y-1">
                    <p class="text-xs font-bold text-slate-800">{{ $inc->subject }}</p>
                    <p class="text-[11px] text-slate-600 leading-relaxed line-clamp-3">{{ $inc->description }}</p>
                </div>

                <div class="text-[10.5px] text-slate-500 flex flex-wrap gap-x-2 gap-y-0.5">
                    <span>DU/DI: <strong class="text-slate-700">{{ $inc->studentPkl?->company?->name ?? '-' }}</strong></span>
                    <span>&bull; Pembimbing: <strong class="text-slate-700">{{ $inc->studentPkl?->teacher?->user?->name ?? '-' }}</strong></span>
                </div>
            </div>
        @empty
            <div class="bg-white rounded-2xl border border-slate-200/80 p-8 text-center">
                <p class="text-xs font-bold text-slate-700">Tidak Ada Laporan Kendala</p>
                <p class="text-[11px] text-slate-400 mt-1">Kegiatan PKL siswa rombel berjalan lancar.</p>
            </div>
        @endforelse
    </div>

    @if($incidents->hasPages())
        <div class="pt-1">
            {{ $incidents->links() }}
        </div>
    @endif

</div>
