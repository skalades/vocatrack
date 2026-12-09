@props(['attendance'])

@php
    $shiftLabel = $attendance?->effective_shift_label;
    $verStatus = $attendance?->shift_verification_status;
    $isFlexible = (bool) ($attendance?->is_flexible_shift ?? false);

    $pillStyle = match ($verStatus) {
        \App\Models\Attendance::SHIFT_VERIFICATION_PENDING => 'bg-amber-50 text-amber-800 border-amber-200',
        \App\Models\Attendance::SHIFT_VERIFICATION_VERIFIED => 'bg-emerald-50 text-emerald-800 border-emerald-200',
        \App\Models\Attendance::SHIFT_VERIFICATION_CORRECTED => 'bg-sky-50 text-sky-800 border-sky-200',
        default => 'bg-slate-100 text-slate-700 border-slate-200',
    };

    $verShort = match ($verStatus) {
        \App\Models\Attendance::SHIFT_VERIFICATION_PENDING => 'Perlu ACC',
        \App\Models\Attendance::SHIFT_VERIFICATION_VERIFIED => 'Sesuai',
        \App\Models\Attendance::SHIFT_VERIFICATION_CORRECTED => 'Dikoreksi',
        default => null,
    };
@endphp

@if($shiftLabel)
    <div class="mt-1 flex flex-wrap items-center gap-1">
        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold border {{ $pillStyle }}"
              title="{{ $attendance->shift_verification_notes ? 'Catatan verifikasi: ' . $attendance->shift_verification_notes : ($isFlexible ? 'Shift Fleksibel dipilih siswa saat check-in' : 'Shift kerja tercatat') }}">
            <span>{{ $shiftLabel }}</span>
            @if($verShort)
                <span class="opacity-60">&bull;</span>
                <span>{{ $verShort }}</span>
            @endif
        </span>
    </div>
@endif
