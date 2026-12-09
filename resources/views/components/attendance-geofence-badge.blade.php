@props([
    'attendance',
    'outsideLabel' => 'Luar Radius',
    'showEmpty' => false,
    'includeCheckoutWarning' => false,
])

@php
    $geoMeta = $attendance?->resolveGeofenceMeta() ?? [
        'state' => 'no_gps',
        'short_label' => '—',
        'variant' => 'slate',
        'show_list_badge' => false,
    ];

    $pillClasses = match ($geoMeta['variant']) {
        'emerald' => 'bg-emerald-50 text-emerald-700 border border-emerald-200',
        'teal' => 'bg-teal-50 text-teal-700 border border-teal-200',
        'rose' => $geoMeta['state'] === 'mock_gps'
            ? 'bg-rose-600 text-white font-black'
            : 'bg-rose-50 text-rose-700 border border-rose-200',
        default => 'bg-slate-100 text-slate-700 border border-slate-200',
    };

    $displayLabel = $geoMeta['state'] === 'outside_radius'
        ? $outsideLabel
        : $geoMeta['short_label'];
@endphp

@if($geoMeta['show_list_badge'])
    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold {{ $pillClasses }}"
          title="{{ $geoMeta['label'] }}">
        {{ $displayLabel }}
    </span>
@elseif($showEmpty)
    <span class="text-[10px] text-slate-400 font-mono">-</span>
@endif

@if($includeCheckoutWarning && $attendance)
    @if($attendance->is_checkout_within_radius === false)
        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
            Luar Radius Pulang
        </span>
    @endif
    @if($attendance->is_checkout_mock_detected && !$attendance->is_mock_detected)
        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-black bg-rose-600 text-white">
            Fake GPS Pulang
        </span>
    @endif
@endif
