@php
    $currentStatus = request('status', '');
    $currentClassId = request('class_id', '');
    $currentDate = request('date', '');
@endphp

<div class="space-y-3 pb-10">

    @if(($overrideableCount ?? 0) > 0)
        <div class="p-3 rounded-2xl bg-amber-50 border border-amber-200 text-amber-950 flex items-center justify-between gap-2">
            <span class="text-xs font-extrabold">{{ $overrideableCount }} Jurnal Dapat Di-Override</span>
            <span class="text-[10px] text-amber-800 font-semibold">Centang untuk massal</span>
        </div>
    @endif

    {{-- Date Filter --}}
    <form method="GET" action="{{ route('kajur.journals') }}" class="flex items-center gap-2">
        @if($currentStatus)<input type="hidden" name="status" value="{{ $currentStatus }}">@endif
        @if($currentClassId)<input type="hidden" name="class_id" value="{{ $currentClassId }}">@endif
        <input type="date" name="date" value="{{ $currentDate }}"
               class="flex-1 px-3 py-2 rounded-2xl bg-white border border-slate-200/80 text-xs font-mono text-slate-900 focus:outline-none focus:border-[#0B2B25]">
        <button type="submit" class="px-3.5 py-2 rounded-2xl bg-[#0B2B25] text-[#C6F26B] text-xs font-extrabold shrink-0 cursor-pointer">Filter</button>
        @if($currentDate || $currentStatus || $currentClassId)
            <a href="{{ route('kajur.journals') }}" class="px-3 py-2 rounded-2xl bg-white border border-slate-200 text-xs font-bold text-slate-600 shrink-0">Reset</a>
        @endif
    </form>

    {{-- Status & Class Filter Pills --}}
    <div class="flex items-center gap-1.5 overflow-x-auto py-0.5 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
        @foreach([
            '' => 'Semua (' . $journals->total() . ')',
            'pending_teacher' => 'Menunggu Guru',
            'pending_dudi' => 'Menunggu DU/DI',
            'approved' => 'Disetujui',
            'rejected' => 'Revisi',
        ] as $val => $label)
            <a href="{{ route('kajur.journals', array_filter(['date' => $currentDate, 'class_id' => $currentClassId, 'status' => $val])) }}"
               class="shrink-0 px-3 py-1.5 rounded-full text-[11px] font-bold transition-all {{ $currentStatus === $val ? 'bg-[#0B2B25] text-[#C6F26B] shadow-xs' : 'bg-white text-slate-600 border border-slate-200/80' }}">
                {{ $label }}
            </a>
        @endforeach
    </div>

    {{-- Journal Cards with Single & Bulk Override Approve --}}
    <div class="space-y-2.5">
        @forelse($journals as $j)
            @php
                $spkl = $j->studentPkl;
                $student = $spkl?->student ?? $j->student;
                $studentName = $student?->user?->name ?? $student?->name ?? 'Siswa';
                $canOverride = in_array($j->status, ['submitted', 'review_guru', 'revision'], true);
                $latestApproval = $j->approvals->first();
                $isKajurOverridden = $j->status === 'approved' && $latestApproval?->role_level === 'kajur';
                $statusVariant = match($j->status) {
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
                $singlePayload = [
                    'id' => $j->id,
                    'studentName' => $studentName,
                    'className' => $student?->schoolClass?->name ?? '-',
                    'date' => \Carbon\Carbon::parse($j->date)->isoFormat('dddd, D MMM Y'),
                    'statusLabel' => $statusLabel,
                    'activity' => \Illuminate\Support\Str::limit($j->activity_description ?? $j->activity ?? $j->content ?? '-', 180),
                    'actionUrl' => route('kajur.journals.override-approve', $j),
                ];
            @endphp
            <div class="bg-white rounded-2xl border border-slate-200/80 p-3 shadow-2xs space-y-2">
                <div class="flex items-start justify-between gap-2">
                    <div class="flex items-start gap-2 min-w-0">
                        @if($canOverride)
                            <input type="checkbox" value="{{ $j->id }}" class="bulk-checkbox-kajur-override mt-0.5 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 w-4 h-4 cursor-pointer shrink-0">
                        @endif
                        <div class="min-w-0">
                            <h4 class="font-bold text-slate-900 text-xs truncate">{{ $studentName }}</h4>
                            <p class="text-[10px] text-slate-400 font-mono truncate">
                                {{ \Carbon\Carbon::parse($j->date)->isoFormat('D MMM Y') }} &bull; {{ $student?->schoolClass?->name ?? '-' }}
                            </p>
                        </div>
                    </div>
                    <div class="flex flex-col items-end gap-1 shrink-0">
                        <x-badge :variant="$statusVariant" size="xs">{{ $statusLabel }}</x-badge>
                        @if($isKajurOverridden)
                            <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">Override Kajur</span>
                        @endif
                    </div>
                </div>

                <p class="text-xs text-slate-700 leading-relaxed line-clamp-3">
                    {{ $j->activity_description ?? $j->activity ?? $j->content ?? '-' }}
                </p>

                <div class="flex items-center justify-between pt-2 border-t border-slate-100 gap-2">
                    <span class="text-[10px] text-slate-500 truncate">Pembimbing: {{ $spkl?->teacher?->user->name ?? '-' }}</span>
                    @if($canOverride)
                        <button type="button"
                                data-journal='@json($singlePayload)'
                                onclick="openKajurOverrideSingle(JSON.parse(this.dataset.journal))"
                                class="px-3 py-1 rounded-xl bg-[#0B2B25] text-[#C6F26B] font-extrabold text-[10.5px] shrink-0 cursor-pointer">
                            Override Approve
                        </button>
                    @endif
                </div>
            </div>
        @empty
            <div class="bg-white rounded-2xl border border-slate-200/80 p-8 text-center">
                <p class="text-xs font-bold text-slate-700">Tidak Ada Data Jurnal</p>
                <p class="text-[11px] text-slate-400 mt-1">Belum ada catatan jurnal pada filter ini.</p>
            </div>
        @endforelse
    </div>

    @if($journals->hasPages())
        <div class="pt-1">
            {{ $journals->links() }}
        </div>
    @endif

</div>
