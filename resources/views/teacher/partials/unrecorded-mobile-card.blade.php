@php
    $subState = $item['sub_state'] ?? 'waiting';
    $badgeMeta = match ($subState) {
        'overdue' => [
            'label' => 'Lewat Jam Masuk',
            'class' => 'bg-rose-50 text-rose-800 border-rose-200/80',
            'dot'   => 'bg-rose-500',
            'card'  => 'border-rose-200/90 bg-rose-50/15',
        ],
        'pending_request' => [
            'label' => 'Menunggu ' . ucfirst((string) ($item['pending_request_type'] ?? 'Izin')),
            'class' => 'bg-sky-50 text-sky-800 border-sky-200/80',
            'dot'   => 'bg-sky-500',
            'card'  => 'border-sky-200/80',
        ],
        default => [
            'label' => 'Belum Absen',
            'class' => 'bg-amber-50 text-amber-800 border-amber-200/80',
            'dot'   => 'bg-amber-500',
            'card'  => 'border-amber-200/80',
        ],
    };

    $studentName = $item['student_name'] ?? 'Siswa';
    $companyName = $item['company_name'] ?? 'Mitra DU/DI';
    $initial = strtoupper(substr($studentName, 0, 1));
@endphp

<div class="bg-white rounded-[22px] border {{ $badgeMeta['card'] }} p-3.5 shadow-2xs space-y-2.5 hover:border-[#0B2B25]/30 transition-all">
    <div class="flex items-start justify-between gap-2.5">
        <div class="flex items-center space-x-2.5 min-w-0">
            <div class="w-9 h-9 rounded-xl bg-rose-50 border border-rose-200/70 text-rose-700 font-space font-bold text-xs flex items-center justify-center shrink-0">
                {{ $initial }}
            </div>
            <div class="min-w-0">
                <h4 class="font-bold text-slate-900 text-xs truncate leading-snug">{{ $studentName }}</h4>
                <p class="text-[10px] text-slate-500 font-mono truncate mt-0.5">{{ $companyName }}</p>
            </div>
        </div>

        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10px] font-bold border shrink-0 {{ $badgeMeta['class'] }}">
            <span class="w-1.5 h-1.5 rounded-full {{ $badgeMeta['dot'] }}"></span>
            <span>{{ $badgeMeta['label'] }}</span>
        </span>
    </div>

    <div class="grid grid-cols-2 gap-2 text-[11px] bg-slate-50/80 rounded-xl p-2.5 border border-slate-100">
        <div class="flex items-center gap-1.5">
            <span class="text-[9.5px] font-bold text-slate-400 uppercase tracking-wider">Masuk:</span>
            <span class="font-mono font-bold text-slate-800">{{ $item['checkin_start'] ?? '07:30' }} WIB</span>
        </div>
        <div class="flex items-center gap-1.5 justify-end">
            <span class="text-[9.5px] font-bold text-slate-400 uppercase tracking-wider">Batas:</span>
            <span class="font-mono font-bold text-slate-800">{{ $item['checkin_late'] ?? '08:00' }} WIB</span>
        </div>
    </div>

    <div class="flex items-center justify-between pt-1 border-t border-slate-100">
        <span class="text-[10px] text-slate-400 font-mono">
            {{ \Carbon\Carbon::parse($item['date'])->isoFormat('dddd, D MMM') }}
        </span>

        <button type="button"
                onclick='openOverrideAttendanceModal({{ $item["student_pkl_id"] }}, "{{ $item["date"] }}", "hadir", "{{ $item["checkin_start"] ?? "07:30" }}", "", "checkin")'
                class="px-3 py-1.5 rounded-xl bg-[#0B2B25] hover:bg-[#12382F] text-[#C6F26B] font-extrabold text-[11px] inline-flex items-center gap-1 transition-all cursor-pointer shadow-xs active:scale-95">
            <span>+ Override Masuk</span>
        </button>
    </div>
</div>
