@extends('layouts.app')

@section('page_title', 'Validasi Absensi Harian Siswa Magang')
@section('page_subtitle', 'Verifikasi bukti foto selfie dan status geofencing radius kantor')

@section('content')
<div class="w-full space-y-6">

    <!-- Enterprise Hero Banner -->
    <x-page-header 
        title="Validasi Presensi Harian Siswa Magang" 
        subtitle="Pantau foto selfie saat check-in, kepatuhan radius geofencing kantor DU/DI, jam kepulangan, dan validasi kehadiran harian."
        badge="PEMBIMBING INDUSTRI DU/DI"
    >
        <x-button type="button" variant="secondary" size="sm" onclick="window.location.href='{{ route('dudi.requests') }}'">
            <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
            <span>Dinas Luar & WFH</span>
        </x-button>
        <x-button type="button" variant="primary" size="sm" onclick="window.location.href='{{ route('dudi.journals') }}'">
            <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            <span>Approval Jurnal (Tingkat 1)</span>
        </x-button>
    </x-page-header>

    <!-- Top KPI Metrics -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <x-stat-card 
            title="Total Log Presensi" 
            :value="$stats['total'] ?? $attendances->total()" 
            subtitle="Rekaman presensi terdata"
            color="indigo"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card 
            title="Dalam Radius Geofence" 
            :value="$stats['in_radius'] ?? 0" 
            subtitle="Sesuai koordinat kantor DU/DI"
            color="emerald"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card 
            title="Di Luar Radius Kantor" 
            :value="$stats['out_radius'] ?? 0" 
            subtitle="Perlu pengecekan alasan"
            :color="($stats['out_radius'] ?? 0) > 0 ? 'rose' : 'indigo'"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card 
            title="Hadir Tepat Waktu" 
            :value="$stats['on_time'] ?? 0" 
            subtitle="Disiplin jam kerja industri"
            color="blue"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </x-slot:icon>
        </x-stat-card>
    </div>

    <!-- Filters Card -->
    <x-card noPadding class="p-4 sm:p-5 bg-white border border-slate-200/80">
        <form method="GET" class="flex flex-col sm:flex-row sm:items-end gap-3.5">
            <div class="flex-1 max-w-xs">
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Pilih Tanggal Presensi</label>
                <input type="date" name="date" value="{{ request('date', \Carbon\Carbon::today()->toDateString()) }}" 
                       class="w-full text-xs font-semibold px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 text-slate-800">
            </div>
            <div class="flex items-center gap-2">
                <x-button type="submit" variant="primary" size="md">
                    Filter Tanggal
                </x-button>
                <a href="{{ route('dudi.attendances') }}" class="px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 font-bold text-xs transition-colors">
                    Hari Ini
                </a>
            </div>
        </form>
    </x-card>

    <!-- Table Card -->
    <x-card noPadding>
        <div class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50/80 text-slate-500 border-b border-slate-200/80 font-extrabold uppercase text-[10px] tracking-wider">
                    <tr>
                        <th class="py-3 px-4">Identitas Siswa</th>
                        <th class="py-3 px-3">Waktu Presensi</th>
                        <th class="py-3 px-2.5 text-center">Selfie</th>
                        <th class="py-3 px-3">Geofencing GPS</th>
                        <th class="py-3 px-3">Status &amp; Catatan</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700 font-medium">
                    @forelse($attendances as $a)
                        @php
                            $detailPayload = [
                                'studentName' => $a->studentPkl->student->user->name ?? 'Siswa',
                                'studentNisn' => $a->studentPkl->student->nisn ?? '-',
                                'companyName' => $a->studentPkl->company->name ?? '-',
                                'date' => \Carbon\Carbon::parse($a->date)->format('d/m/Y'),
                                'checkinTime' => $a->checkin_time ? substr($a->checkin_time, 0, 5) : null,
                                'checkoutTime' => $a->checkout_time ? substr($a->checkout_time, 0, 5) : null,
                                'status' => $a->status,
                                'photoUrl' => $a->checkin_photo_path ? $a->checkin_photo_url : null,
                                'isWithinRadius' => $a->is_within_radius,
                                'studentLat' => $a->checkin_lat ? (float) $a->checkin_lat : null,
                                'studentLng' => $a->checkin_lng ? (float) $a->checkin_lng : null,
                                'companyLat' => $a->studentPkl->company->latitude ? (float) $a->studentPkl->company->latitude : null,
                                'companyLng' => $a->studentPkl->company->longitude ? (float) $a->studentPkl->company->longitude : null,
                                'radiusMeters' => $a->studentPkl->company->radius_meters ?? null,
                                'notes' => $a->checkout_notes ?? '',
                            ];
                        @endphp
                        <tr class="hover:bg-slate-50/70 transition-colors group">
                            <td class="py-3 px-4 max-w-[200px]">
                                <div class="flex items-center space-x-2.5">
                                    <div class="w-8 h-8 rounded-xl bg-indigo-50 border border-indigo-100 text-indigo-700 font-black text-xs flex items-center justify-center shrink-0 shadow-xs shadow-indigo-600/10">
                                        {{ substr($a->studentPkl->student->user->name, 0, 1) }}
                                    </div>
                                    <div class="min-w-0">
                                        <span class="font-bold text-slate-900 block truncate text-xs" title="{{ $a->studentPkl->student->user->name }}">{{ $a->studentPkl->student->user->name }}</span>
                                        <span class="text-[10.5px] text-slate-400 font-medium block truncate">{{ $a->studentPkl->student->class->name ?? 'Kelas' }}</span>
                                    </div>
                                </div>
                            </td>
                            <td class="py-3 px-3 font-mono text-[11px] text-slate-700 whitespace-nowrap space-y-0.5">
                                <div class="font-bold text-slate-800">{{ \Carbon\Carbon::parse($a->date)->format('d/m/Y') }}</div>
                                <div class="text-[10.5px]"><strong class="text-slate-600">In:</strong> {{ $a->checkin_time ? substr($a->checkin_time, 0, 5) : '-' }} &bull; <strong class="text-slate-600">Out:</strong> {{ $a->checkout_time ? substr($a->checkout_time, 0, 5) : '-' }}</div>
                            </td>
                            <td class="py-3 px-2.5 text-center whitespace-nowrap">
                                @if($a->checkin_photo_path)
                                    <button type="button" 
                                            onclick="openImageLightbox('{{ $a->checkin_photo_url }}')" 
                                            class="inline-block group cursor-pointer relative" 
                                            title="Klik untuk melihat foto selfie resolusi tinggi">
                                        <img src="{{ $a->checkin_photo_url }}" 
                                             class="w-9 h-9 rounded-xl object-cover border border-slate-200 shadow-2xs group-hover:scale-110 group-hover:border-indigo-400 transition-all" 
                                             alt="Selfie Siswa">
                                        <span class="absolute -bottom-1 -right-1 w-4 h-4 rounded-full bg-indigo-600 text-white flex items-center justify-center shadow-xs">
                                            <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                                        </span>
                                    </button>
                                @else
                                    <span class="inline-flex items-center gap-1 text-[10px] text-slate-400 font-medium italic bg-slate-100/80 px-1.5 py-1 rounded-lg">
                                        Tanpa Foto
                                    </span>
                                @endif
                            </td>
                            <td class="py-3 px-3 whitespace-nowrap">
                                <div class="space-y-1">
                                    <div>
                                        @if($a->is_within_radius === true)
                                            <x-badge variant="success" size="xs">
                                                Dalam Radius
                                            </x-badge>
                                        @elseif($a->is_within_radius === false)
                                            <div class="space-y-0.5">
                                                <x-badge variant="danger" size="xs">
                                                    Luar Radius
                                                </x-badge>
                                                @if($a->reason)
                                                    <span class="block text-[10px] text-slate-500 italic max-w-[140px] truncate" title="{{ $a->reason }}">
                                                        "{{ $a->reason }}"
                                                    </span>
                                                @endif
                                            </div>
                                        @else
                                            <span class="text-[10px] text-slate-400 font-mono">-</span>
                                        @endif
                                    </div>
                                    @if($a->checkin_lat && $a->checkin_lng)
                                        <div>
                                            <a href="https://www.google.com/maps?q={{ $a->checkin_lat }},{{ $a->checkin_lng }}" 
                                               target="_blank" 
                                               rel="noopener noreferrer" 
                                               class="inline-flex items-center gap-1 text-[10px] font-bold text-indigo-600 hover:text-indigo-800 hover:underline" 
                                               title="Buka titik koordinat presensi siswa di Google Maps">
                                                <svg class="w-3 h-3 text-rose-500 shrink-0" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5a2.5 2.5 0 010-5 2.5 2.5 0 010 5z"/></svg>
                                                <span>Peta GPS</span>
                                            </a>
                                        </div>
                                    @endif
                                </div>
                            </td>
                            <td class="py-3 px-3 max-w-[180px]">
                                <x-badge :variant="$a->status" size="xs">
                                    {{ strtoupper(str_replace('_', ' ', $a->status)) }}
                                </x-badge>
                                <x-shift-status-badge :attendance="$a" />
                                @if($a->checkout_notes)
                                    <span class="block text-[10.5px] text-slate-500 truncate mt-1" title="{{ $a->checkout_notes }}">
                                        {{ $a->checkout_notes }}
                                    </span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    @php
                                        $dudiActiveShifts = $a->studentPkl?->company?->workGroups?->where('is_active', true)->values() ?? collect();
                                        $canVerifyShiftDudi = $a->isPresentForJournal() && ($a->is_flexible_shift || ($a->studentPkl?->company?->isFlexibleShiftEnabled() && $dudiActiveShifts->isNotEmpty()));
                                        $shiftVerifyPayloadDudi = $canVerifyShiftDudi ? [
                                            'actionUrl' => route('dudi.attendances.verify-shift', $a),
                                            'studentName' => $a->studentPkl->student->user->name ?? 'Siswa',
                                            'companyName' => $a->studentPkl->company->name ?? '',
                                            'dateLabel' => \Carbon\Carbon::parse($a->date)->format('d/m/Y'),
                                            'checkinTime' => $a->checkin_time ? substr($a->checkin_time, 0, 5) : null,
                                            'currentShiftName' => $a->effective_shift_label ?? 'Default DU/DI',
                                            'currentStatus' => $a->status,
                                            'currentWorkGroupId' => $a->work_group_id,
                                            'verificationStatus' => $a->shift_verification_status,
                                            'verificationNotes' => $a->shift_verification_notes ?? '',
                                            'shifts' => $dudiActiveShifts->map(fn ($g) => [
                                                'id' => (int) $g->id,
                                                'name' => $g->name,
                                                'hours_label' => $g->override_hours && is_array($g->custom_work_hours)
                                                    ? substr((string) ($g->custom_work_hours['checkin_late'] ?? ''), 0, 5).'–'.substr((string) ($g->custom_work_hours['checkout_start'] ?? ''), 0, 5)
                                                    : 'Default DU/DI',
                                            ])->all(),
                                        ] : null;
                                    @endphp
                                    @if($canVerifyShiftDudi)
                                        <button type="button"
                                                onclick='openShiftVerifyModal(@json($shiftVerifyPayloadDudi))'
                                                class="py-1.5 px-2.5 rounded-xl border {{ $a->isShiftPendingVerification() ? 'border-amber-300 bg-amber-50 hover:bg-amber-100 text-amber-800' : 'border-emerald-200 bg-emerald-50/70 hover:bg-emerald-100 text-emerald-800' }} font-bold text-xs shadow-2xs transition-all cursor-pointer inline-flex items-center gap-1"
                                                title="Konfirmasi atau koreksi shift kerja siswa ini">
                                            <span>{{ $a->isShiftPendingVerification() ? 'ACC Shift' : 'Shift' }}</span>
                                        </button>
                                    @endif
                                    <button type="button" 
                                            onclick='showAttendanceDetail(@json($detailPayload))'
                                            class="py-1.5 px-2.5 rounded-xl border border-slate-200 bg-white hover:bg-indigo-50 hover:border-indigo-300 text-slate-700 hover:text-indigo-700 font-bold text-xs shadow-2xs transition-all cursor-pointer inline-flex items-center gap-1.5"
                                            title="Buka rincian lengkap foto swafoto, jam, dan titik lokasi presensi">
                                        <svg class="w-3.5 h-3.5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                        <span>Detail</span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-12">
                                <x-empty-state 
                                    title="Tidak Ada Catatan Presensi" 
                                    description="Tidak ditemukan rekaman presensi siswa magang pada tanggal yang dipilih."
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($attendances->hasPages())
            <div class="p-4 border-t border-slate-100 bg-slate-50/50">
                <x-pagination :paginator="$attendances" />
            </div>
        @endif
    </x-card>

    <!-- Modal Reusable Detail Presensi -->
    <x-attendance-detail-modal />
    <x-shift-verify-modal />

</div>
@endsection
