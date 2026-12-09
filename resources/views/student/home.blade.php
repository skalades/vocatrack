@extends('layouts.student-mobile')

@section('title', 'Beranda Presensi — VokaTrack Siswa')

@push('styles')
<style>
    .leaflet-control-attribution { display: none !important; }
    .custom-company-pin, .custom-student-pin { background: transparent !important; border: none !important; }</style>
@endpush

@php
    $studentName = auth()->user()->name ?? 'Siswa PKL';
    $nameParts = explode(' ', trim($studentName));
    $initials = mb_strtoupper(mb_substr($nameParts[0], 0, 1) . (isset($nameParts[1]) ? mb_substr($nameParts[1], 0, 1) : ''));
    $firstName = $nameParts[0];
    $className = $student->class->name ?? 'Kelas Siswa';
    $companyName = $spkl->company->name ?? 'PT Mitra Industri';

    $school = $spkl?->school;
    $isSchoolCheckinGeofence = $school ? $school->isFeatureEnabled('feature_checkin_geofence', true) : true;
    $isTestStudent = (bool) ($spkl?->isTestStudent());
    $isFieldDuty = (bool) ($hasApprovedFieldDuty ?? ($todayAttendance && $todayAttendance->isFieldDuty()));
    $isGpsEnabled = $isSchoolCheckinGeofence && (bool) ($spkl?->company?->gps_enabled ?? false);
    if ($isTestStudent || $isFieldDuty) {
        $isGpsEnabled = false;
    }

    $hasCompanyCoords = (bool) ($spkl?->company?->hasValidCoordinates());
    $companyLat = $hasCompanyCoords ? (float) $spkl->company->latitude : null;
    $companyLng = $hasCompanyCoords ? (float) $spkl->company->longitude : null;
    $companyRadius = (int) ($spkl?->company?->radius_meters ?? 100);
@endphp

@section('content')
<div class="relative w-full flex flex-col font-sans select-none animate-fade-in pb-16">

    @if(!$spkl)
        <!-- Siswa Belum Di-Plotting -->
        <div class="p-5 pt-8 text-center bg-white rounded-[26px] m-5 border border-amber-200 shadow-sm">
            <div class="w-16 h-16 rounded-full bg-[#FFF1D6] text-[#7A4B00] flex items-center justify-center mx-auto shadow-xs">
                <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </div>
            <span class="text-[11px] font-bold text-[#0F7A66] uppercase tracking-wider block mt-3">Portal Siswa PKL</span>
            <h2 class="font-space font-bold text-lg text-[#10211D] mt-1">Belum Memiliki Penempatan PKL</h2>
            <p class="text-xs text-[#5A6B65] mt-1 max-w-[280px] mx-auto leading-relaxed">
                Anda belum memiliki penugasan PKL aktif. Modul presensi kamera selfie dan geofence akan terbuka setelah sekolah memetakan penempatan DU/DI Anda.
            </p>
            <a href="{{ route('student.profile') }}" class="inline-block mt-4 px-5 py-2.5 rounded-full bg-[#0B2B25] text-white text-xs font-bold">
                Lihat Profil Siswa
            </a>
        </div>
    @else
        <!-- Main Content Container with relative positioning -->
        <div data-reveal-stagger class="relative z-10 flex flex-col px-5 box-border">

            <!-- Header Banner (self-contained, content-sized) -->
            <header class="relative -mx-5 px-5 pt-6 pb-14 bg-[#0B2B25] rounded-b-[32px] overflow-hidden">
                <svg viewBox="0 0 390 260" preserveAspectRatio="xMaxYMin slice" aria-hidden="true" class="hdr-rings absolute inset-0 w-full h-full pointer-events-none">
                    <g class="hdr-ring-group hdr-ring-group--a" style="transform-origin:350px 40px">
                        <circle cx="350" cy="40" r="60" fill="none" stroke="#1C4A3E" stroke-width="2"/>
                        <circle cx="350" cy="40" r="100" fill="none" stroke="#1C4A3E" stroke-width="2"/>
                        <circle cx="350" cy="40" r="140" fill="none" stroke="#1C4A3E" stroke-width="2" stroke-dasharray="6 10"/>
                        <circle class="hdr-ring-wave" cx="350" cy="40" r="60" fill="none" stroke="#C6F26B" stroke-width="1.5"/>
                    </g>
                    <g class="hdr-ring-group hdr-ring-group--b" style="transform-origin:40px 240px">
                        <circle cx="40" cy="240" r="80" fill="none" stroke="#1C4A3E" stroke-width="2"/>
                        <circle cx="40" cy="240" r="120" fill="none" stroke="#1C4A3E" stroke-width="2" stroke-dasharray="4 12"/>
                        <circle class="hdr-ring-wave hdr-ring-wave--late" cx="40" cy="240" r="80" fill="none" stroke="#C6F26B" stroke-width="1.5"/>
                    </g>
                </svg>

                <div class="relative flex flex-col gap-4">
                    <!-- Profile Row -->
                    <div class="flex items-center gap-3">
                        <a href="{{ route('student.profile') }}" title="Lihat Profil Siswa"
                           class="w-11 h-11 rounded-full bg-[#C6F26B] text-[#0B2B25] flex items-center justify-center font-space font-bold text-base shrink-0 shadow-sm ring-2 ring-white/10 hover:ring-[#C6F26B]/50 active:scale-95 transition-all" aria-label="Profil {{ $studentName }}">
                            {{ $initials }}
                        </a>

                        <a href="{{ route('student.profile') }}" class="flex-1 min-w-0 group" title="Lihat Profil Siswa">
                            <span class="text-[10px] font-extrabold text-[#C6F26B] uppercase tracking-[0.12em] block leading-none">Portal Siswa PKL</span>
                            <span class="font-bold text-[17px] leading-tight text-white block truncate mt-1 group-hover:text-[#C6F26B] transition-colors">Halo, {{ $firstName }}</span>
                            <span class="text-[11.5px] leading-tight text-[#A9C2B9] block truncate mt-0.5">{{ $className }} · {{ $companyName }}</span>
                        </a>

                        <!-- Header actions: leaderboard · notifikasi · profil · keluar -->
                        <div class="flex items-center gap-0.5 p-1 rounded-full bg-white/[0.08] border border-white/10 shrink-0">
                            <a href="{{ route('student.leaderboard') }}" aria-label="Leaderboard dan rekan satu perusahaan" title="Leaderboard & Rekan DU/DI"
                               class="flex items-center justify-center w-9 h-9 rounded-full text-[#C6F26B] hover:bg-white/15 transition-colors">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"/>
                                    <path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"/>
                                    <path d="M4 22h16"/>
                                    <path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"/>
                                    <path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"/>
                                    <path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"/>
                                </svg>
                            </a>
                            <a href="{{ route('student.announcements') }}" aria-label="Notifikasi pengumuman" title="Papan Pengumuman"
                               class="relative flex items-center justify-center w-9 h-9 rounded-full text-white hover:bg-white/15 transition-colors">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/>
                                    <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>
                                </svg>
                                <span class="absolute top-1.5 right-1.5 w-2.5 h-2.5 rounded-full bg-[#C6F26B] border-2 border-[#0B2B25]"></span>
                            </a>
                            <a href="{{ route('student.profile') }}" aria-label="Profil Siswa" title="Profil Siswa"
                               class="flex items-center justify-center w-9 h-9 rounded-full text-white hover:bg-white/15 hover:text-[#C6F26B] transition-colors">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="8" r="4"/>
                                    <path d="M20 21a8 8 0 1 0-16 0"/>
                                </svg>
                            </a>
                            <form action="{{ route('logout') }}" method="POST" class="contents"
                                  data-confirm="Anda perlu masuk kembali untuk presensi dan mengisi jurnal." data-confirm-title="Keluar dari akun Siswa?" data-confirm-ok="Ya, keluar" data-confirm-tone="logout">
                                @csrf
                                <button type="submit" aria-label="Keluar" title="Keluar"
                                        class="flex items-center justify-center w-9 h-9 rounded-full text-white/75 hover:bg-white/15 hover:text-white transition-colors cursor-pointer">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                                        <path d="m16 17 5-5-5-5M21 12H9"/>
                                    </svg>
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- Clock + Shift Card -->
                    @php
                        $nowCarbon = \Carbon\Carbon::now();
                        $wh = $dayStatus['work_hours'] ?? null;
                        $shiftStartStr = $wh['checkin_start'] ?? '06:00:00';
                        $shiftLateStr = $wh['checkin_late'] ?? '08:00:00';
                        $shiftOutStr = $wh['checkout_start'] ?? '16:00:00';
                        $shiftStartLabel = str_replace(':', '.', substr($shiftLateStr, 0, 5));
                        $shiftOutLabel = str_replace(':', '.', substr($shiftOutStr, 0, 5));
                        $isCrossDay = (bool) ($dayStatus['is_cross_day'] ?? ($shiftOutStr < $shiftStartStr));
                        $isActiveUnclosedSession = $todayAttendance && !$todayAttendance->checkout_time;
                        $isFlexibleShiftEnabled = (bool) ($dayStatus['is_flexible_shift_enabled'] ?? false);
                        $flexibleShifts = $dayStatus['flexible_shifts'] ?? [];
                        $recommendedFlexShift = collect($flexibleShifts)->firstWhere('id', $dayStatus['recommended_work_group_id'] ?? null)
                            ?? ($flexibleShifts[0] ?? null);
                        $isDayOff = !$isActiveUnclosedSession && !$isFlexibleShiftEnabled && (($dayStatus['is_holiday'] ?? false) || !($dayStatus['is_work_day'] ?? true));
                        $activeGroupName = $dayStatus['work_group']['name'] ?? null;

                        $shiftAnchorDate = $todayAttendance?->date
                            ? \Carbon\Carbon::parse($todayAttendance->date)->toDateString()
                            : $nowCarbon->toDateString();
                        $winStart = \Carbon\Carbon::parse("{$shiftAnchorDate} {$shiftStartStr}");
                        $winOut = \Carbon\Carbon::parse("{$shiftAnchorDate} {$shiftOutStr}");
                        if ($isCrossDay) {
                            $winOut->addDay();
                        }

                        $isBeforeShift = !$isDayOff && $nowCarbon->lt($winStart);
                        $isAfterShift = !$isDayOff && $nowCarbon->gte($winOut);
                        $isShiftRunning = !$isDayOff && !$isBeforeShift && !$isAfterShift;
                    @endphp
                    <div class="flex items-stretch rounded-[22px] bg-white/[0.07] border border-white/10 backdrop-blur-xs">
                        <div class="flex-1 min-w-0 px-4 py-3">
                            <span id="live-date-header" class="text-[12px] leading-tight text-[#A9C2B9] font-medium block truncate">
                                {{ \Carbon\Carbon::now()->isoFormat('dddd, D MMMM Y') }}
                            </span>
                            <div class="flex items-baseline gap-1.5 mt-1">
                                <span id="live-clock-digits" class="font-space font-semibold text-[44px] leading-none text-white tracking-tight tabular-nums">
                                    {{ \Carbon\Carbon::now()->format('H.i') }}
                                </span>
                                <span class="text-[11px] font-bold text-[#C6F26B]">WIB</span>
                            </div>
                        </div>
                        <div class="w-px my-3 bg-white/10"></div>
                        <div class="shrink-0 px-4 py-3 flex flex-col justify-center gap-0.5 max-w-[165px]">
                            <span class="text-[11px] text-[#A9C2B9] font-bold truncate">
                                @if($isFlexibleShiftEnabled && !$todayAttendance)
                                    Shift Fleksibel
                                @else
                                    {{ $activeGroupName ? $activeGroupName : 'Shift hari ini' }}
                                @endif
                            </span>
                            @if($isFlexibleShiftEnabled && !$todayAttendance)
                                @if($recommendedFlexShift)
                                    <span class="text-[14px] font-bold text-white leading-tight truncate">{{ $recommendedFlexShift['name'] }}</span>
                                    <span class="inline-flex items-center gap-1.5 text-[11px] font-bold text-[#C6F26B] tabular-nums">
                                        <span class="w-1.5 h-1.5 rounded-full bg-[#C6F26B] animate-pulse"></span>
                                        {{ str_replace(':', '.', $recommendedFlexShift['checkin_late']) }}–{{ str_replace(':', '.', $recommendedFlexShift['checkout_start']) }}
                                    </span>
                                @else
                                    <span class="text-[14px] font-bold text-white leading-tight">Pilih saat absen</span>
                                    <span class="text-[11px] font-bold text-[#C6F26B]">{{ $shiftStartLabel }} – {{ $shiftOutLabel }}</span>
                                @endif
                            @elseif($isDayOff)
                                <span class="text-[15px] font-bold text-white leading-tight">Jadwal Libur</span>
                                <span class="inline-flex items-center gap-1.5 text-[11px] font-bold text-amber-300 truncate">
                                    <span class="w-1.5 h-1.5 rounded-full bg-amber-300 shrink-0"></span>
                                    {{ $dayStatus['is_holiday'] ? 'Tanggal Merah' : 'Off Shift' }}
                                </span>
                            @else
                                <span class="text-[15px] font-bold text-white leading-tight tabular-nums">{{ $shiftStartLabel }} – {{ $shiftOutLabel }}</span>
                                <span class="inline-flex items-center gap-1.5 text-[11.5px] font-bold text-[#C6F26B]">
                                    <span class="w-1.5 h-1.5 rounded-full bg-[#C6F26B] {{ $isShiftRunning ? 'animate-pulse' : 'opacity-60' }}"></span>
                                    @if($isBeforeShift)
                                        Mulai {{ max(1, (int) $nowCarbon->diffInMinutes($winStart)) }} mnt lagi
                                    @elseif($isAfterShift)
                                        Shift selesai
                                    @else
                                        Berlangsung
                                    @endif
                                </span>
                            @endif
                        </div>
                    </div>

                    <!-- Geofence Distance Live Badge -->
                    <div class="flex">
                        <button type="button" id="geofence-status-pill" onclick="handleHomeGeofencePillClick()"
                                class="inline-flex items-center gap-2 min-h-8 rounded-full bg-[#C6F26B] text-[#0B2B25] px-3.5 py-1 text-[13px] font-bold shadow-xs cursor-pointer active:scale-95 transition-transform text-left">
                            <svg width="14" height="14" class="shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 2a8 8 0 0 0-8 8c0 5.25 8 12 8 12s8-6.75 8-12a8 8 0 0 0-8-8z"/>
                                <circle cx="12" cy="10" r="3"/>
                            </svg>
                            <span id="geofence-text">{{ $isGpsEnabled ? 'Mengunci sinyal GPS...' : 'Bebas Radius · Siap Presensi' }}</span>
                        </button>
                    </div>
                </div>
            </header>

            <!-- Geofence Map Card -->
            <div class="relative -mt-10 bg-white rounded-[26px] p-2 shadow-[0_10px_30px_rgba(11,43,37,0.12)] border border-slate-100">
                <!-- Map Preview Container -->
                <div class="relative h-[185px] rounded-[19px] overflow-hidden bg-[#1E2922]">
                    <!-- Interactive Leaflet Map Container -->
                    <div id="student-live-map" class="w-full h-full rounded-[19px] z-0"></div>

                    <!-- GPS Asli Badge -->
                    <div class="absolute left-2.5 top-2.5 inline-flex items-center gap-1.5 bg-[#0B2B25]/90 backdrop-blur-xs text-white rounded-full py-1 px-2.5 text-[11px] font-bold shadow-md z-10 pointer-events-none border border-white/10">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#C6F26B" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                            <path d="m9 12 2 2 4-4"/>
                        </svg>
                        <span>GPS asli</span>
                    </div>

                    <!-- Accuracy Badge -->
                    <div id="accuracy-badge" class="absolute right-2.5 top-2.5 bg-white/95 backdrop-blur-xs text-[#10211D] rounded-full py-1 px-2.5 text-[11px] font-bold shadow-md z-10 pointer-events-none border border-slate-200">
                        Akurasi ±... m
                    </div>

                    <!-- Mode Toggle Button (Satelit / Peta Jalan) -->
                    <button type="button" onclick="toggleStudentMapLayer()" id="btn-map-layer-toggle" aria-label="Ganti tampilan satelit atau jalan" title="Ganti tampilan peta"
                            class="absolute left-2.5 bottom-2.5 h-8 px-2.5 rounded-full bg-white/95 backdrop-blur-xs text-[#0B2B25] flex items-center gap-1.5 shadow-md hover:bg-white active:scale-95 transition-all cursor-pointer z-10 border border-slate-200">
                        <span id="layer-toggle-icon" class="flex items-center text-xs">
                            <svg class="w-3.5 h-3.5 text-[#0B2B25]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <circle cx="12" cy="12" r="10"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 2a14.5 14.5 0 0 0 0 20M12 2a14.5 14.5 0 0 1 0 20M2 12h20"/>
                            </svg>
                        </span>
                        <span id="layer-toggle-text" class="text-[11px] font-extrabold tracking-tight">Satelit</span>
                    </button>

                    <!-- Recenter Button -->
                    <button type="button" onclick="recenterStudentMap()" aria-label="Pusatkan peta ke lokasi saya" title="Pusatkan ke lokasi saya"
                            class="absolute right-2.5 bottom-2.5 w-9 h-9 rounded-full bg-white/95 backdrop-blur-xs text-[#10211D] flex items-center justify-center shadow-md hover:bg-white active:scale-90 transition-all cursor-pointer z-10 border border-slate-200">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="10"/>
                            <line x1="22" y1="12" x2="18" y2="12"/><line x1="6" y1="12" x2="2" y2="12"/>
                            <line x1="12" y1="6" x2="12" y2="2"/><line x1="12" y1="22" x2="12" y2="18"/>
                        </svg>
                    </button>
                </div>

                <!-- Stepper Indicators -->
                <div class="flex items-center px-2.5 pt-3 pb-1.5 text-xs font-bold">
                    <div class="flex items-center gap-2" id="step-lokasi-container">
                        <span id="step-lokasi-badge" class="w-6 h-6 rounded-full bg-[#C6F26B] text-[#0B2B25] flex items-center justify-center transition-colors">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        </span>
                        <span id="step-lokasi-text" class="text-[12.5px] text-[#0B2B25] transition-colors">Lokasi</span>
                    </div>
                    <div id="step-line-1" class="flex-1 h-0.5 bg-[#C6F26B] mx-2 rounded-full transition-colors"></div>
                    <div class="flex items-center gap-2">
                        <span class="w-6 h-6 rounded-full border-2 border-[#0B2B25] text-[#0B2B25] flex items-center justify-center font-extrabold text-[11px]">
                            2
                        </span>
                        <span class="text-[12.5px] text-[#0B2B25]">Selfie</span>
                    </div>
                    <div class="flex-1 h-0.5 bg-[#DCE3DB] mx-2 rounded-full"></div>
                    <div class="flex items-center gap-2">
                        <span class="w-6 h-6 rounded-full border-2 border-[#A9B5AF] text-[#5A6B65] flex items-center justify-center font-extrabold text-[11px]">
                            3
                        </span>
                        <span class="text-[12.5px] text-[#5A6B65]">Kirim</span>
                    </div>
                </div>
            </div>

            <!-- Primary Action CTA Button -->
            @if($spkl && !$isPklStarted)
                <!-- Banner Status PKL Belum Dimulai -->
                <div class="mt-3.5 p-4 rounded-3xl bg-[#F4FAF6] border border-[#D5EADB] text-[#0B2B25] flex flex-col gap-2.5">
                    <div class="flex items-center justify-between">
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-[#E0EBF5] text-[#1E5680] text-xs font-extrabold">
                            <span class="w-2 h-2 rounded-full bg-[#1E5680]"></span>
                            PKL Belum Dimulai
                        </span>
                        <span class="text-[11px] font-bold text-[#0F7A66] bg-[#DDF3EC] px-2.5 py-0.5 rounded-full">Bebas Presensi</span>
                    </div>
                    <p class="text-xs leading-relaxed text-[#36504A]">
                        Jadwal PKL di <strong>{{ $spkl->company->name }}</strong> belum resmi dimulai oleh pihak sekolah/industri. Anda <strong>dianulir dari seluruh kewajiban presensi & jurnal</strong>, dan status kehadiran Anda aman (tidak tercatat sebagai alfa).
                    </p>
                    <div class="h-11 rounded-2xl bg-[#EEF3F1] border border-[#CBD5CA]/60 flex items-center justify-center text-xs font-bold text-[#5A6B65] select-none">
                        Kewajiban Presensi & Jurnal Belum Aktif
                    </div>
                </div>
            @elseif(!$todayAttendance && !$spkl?->isTestStudent() && !$isFieldDuty && !($dayStatus['can_checkin_on_off_day'] ?? false) && (($dayStatus['is_holiday'] ?? false) || !($dayStatus['is_work_day'] ?? true)))
                <!-- Banner Status Hari Libur / Off Shift -->
                <div class="mt-3.5 p-4 rounded-3xl bg-[#FFFDF6] border border-[#F3E2BA] text-[#0B2B25] flex flex-col gap-2">
                    <div class="flex items-center justify-between gap-2">
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-[#FFF1D6] text-[#7A4B00] text-xs font-extrabold">
                            <span class="w-2 h-2 rounded-full bg-[#D97706]"></span>
                            {{ ($dayStatus['is_holiday'] ?? false) ? 'Hari Libur' : 'Off Shift Hari Ini' }}
                        </span>
                        @if(!empty($dayStatus['work_group']['name']))
                            <span class="text-[11px] font-bold text-[#5A6B65] bg-white px-2.5 py-0.5 rounded-full border border-slate-200">
                                {{ $dayStatus['work_group']['name'] }}
                            </span>
                        @endif
                    </div>
                    <p class="text-xs leading-relaxed text-[#5A4B2C]">
                        {{ $dayStatus['schedule_reason'] ?? 'Hari ini bukan jadwal masuk Anda di ' . ($spkl->company->name ?? 'DU/DI') . '.' }} Anda tidak diwajibkan presensi dan tidak tercatat alfa.
                    </p>
                </div>
            @elseif(!$todayAttendance || ($todayAttendance->isFieldDuty() && !$todayAttendance->checkin_time))
                <!-- Button to open Camera Verification -->
                <a href="{{ route('student.attendance') }}" 
                   class="mt-3.5 flex items-center justify-between h-[60px] rounded-[30px] bg-[#0B2B25] hover:bg-[#12382F] text-white px-2 pl-6 shadow-[0_8px_20px_rgba(11,43,37,0.25)] active:scale-95 transition-all group">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="font-bold text-base tracking-wide truncate">
                            {{ $isFieldDuty ? 'Presensi Masuk (Bebas Radius)' : 'Presensi Masuk' }}
                        </span>
                        @if($spkl?->isTestStudent())
                            <span class="px-2 py-0.5 rounded-full bg-amber-400 text-[#0B2B25] text-[10px] font-extrabold uppercase tracking-wide">Uji Coba</span>
                        @elseif($isFieldDuty)
                            <span class="px-2 py-0.5 rounded-full bg-[#C6F26B] text-[#0B2B25] text-[10px] font-extrabold uppercase tracking-wide shrink-0">
                                {{ $todayAttendance?->status === 'luar_kantor' ? 'WFH' : 'Dinas Luar' }}
                            </span>
                        @elseif(!empty($dayStatus['is_flexible_shift_enabled']))
                            <span class="px-2 py-0.5 rounded-full bg-[#C6F26B]/20 border border-[#C6F26B]/40 text-[#C6F26B] text-[10px] font-extrabold uppercase tracking-wide shrink-0">
                                Shift Fleksibel
                            </span>
                        @endif
                    </div>
                    <span class="w-11 h-11 rounded-full bg-[#C6F26B] text-[#0B2B25] flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M5 12h14M12 5l7 7-7 7"/>
                        </svg>
                    </span>
                </a>
            @elseif($todayAttendance->isNonWorkingStatus())
                @php
                    $nonWorkLabel = match ($todayAttendance->status) {
                        'izin' => 'Izin Resmi Tercatat',
                        'sakit' => 'Sakit Tercatat',
                        'alfa' => 'Tercatat Alfa',
                        default => 'Status: ' . ucfirst($todayAttendance->status),
                    };
                @endphp
                <div class="mt-3.5 rounded-[22px] bg-[#F7F9F5] border border-[#CBD5CA] px-4 py-3 text-left">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-extrabold uppercase tracking-wider text-[#0B2B25]">{{ $nonWorkLabel }}</span>
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-white border border-[#CBD5CA] text-[#5A6B65]">
                            {{ strtoupper($todayAttendance->status) }}
                        </span>
                    </div>
                    <p class="text-[11.5px] text-[#5A6B65] mt-1 leading-relaxed">
                        @if(in_array($todayAttendance->status, ['izin', 'sakit'], true))
                            Anda tidak berkewajiban melakukan presensi masuk/pulang maupun mengisi jurnal harian pada hari ini.
                        @else
                            Anda tercatat tidak hadir (alfa) pada hari ini.
                        @endif
                    </p>
                </div>
            @else
                <!-- Already checked in today: Show status & checkout option -->
                <div class="mt-3.5 flex flex-col gap-2">
                    @if(!$todayAttendance->checkout_time)
                        @if(!empty($dayStatus['can_checkout']))
                            <a href="{{ route('student.attendance', ['mode' => 'checkout']) }}" 
                               onclick="return window.handleStudentCheckoutClick ? window.handleStudentCheckoutClick(event, this.href) : true;"
                               class="flex items-center justify-between h-[60px] rounded-[30px] bg-[#0B2B25] hover:bg-[#12382F] text-white px-2 pl-6 shadow-[0_8px_20px_rgba(11,43,37,0.25)] active:scale-95 transition-all group">
                                <div class="flex flex-col text-left">
                                    <span class="font-bold text-sm text-[#C6F26B]">Presensi Pulang (Dibuka)</span>
                                    <span class="text-xs text-white/80 font-medium">
                                        {{ ($todayAttendance->isFieldDuty() || !empty($hasApprovedFieldDuty)) ? 'Bebas radius · Ambil swafoto kepulangan' : 'Ambil swafoto & verifikasi GPS kepulangan' }}
                                    </span>
                                </div>
                                <span class="w-11 h-11 rounded-full bg-[#C6F26B] text-[#0B2B25] flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/>
                                    </svg>
                                </span>
                            </a>
                        @else
                            <a href="{{ route('student.attendance') }}" 
                               class="flex items-center justify-between h-[60px] rounded-[30px] bg-[#0F7A66] hover:bg-[#0B5E4E] text-white px-2 pl-6 shadow-[0_8px_20px_rgba(15,122,102,0.25)] active:scale-95 transition-all group">
                                <div class="flex flex-col text-left">
                                    <span class="font-bold text-sm">Presensi Masuk Tercatat</span>
                                    <span class="text-xs text-[#C6F26B] font-space">{{ $todayAttendance->checkin_time ? \Carbon\Carbon::parse($todayAttendance->checkin_time)->format('H.i') : '-' }} WIB · Pulang Buka {{ $dayStatus['checkout_start_time'] ?? '16.00' }} WIB</span>
                                </div>
                                <span class="w-11 h-11 rounded-full bg-white text-[#0B2B25] flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round">
                                        <polyline points="20 6 9 17 4 12"/>
                                    </svg>
                                </span>
                            </a>
                        @endif
                    @else
                        <a href="{{ route('student.attendance') }}" 
                           class="flex items-center justify-between h-[60px] rounded-[30px] bg-[#0B2B25] hover:bg-[#12382F] text-white px-2 pl-6 shadow-[0_8px_20px_rgba(11,43,37,0.25)] active:scale-95 transition-all group">
                            <div class="flex flex-col text-left">
                                <span class="font-bold text-sm text-[#C6F26B]">Presensi Hari Ini Selesai</span>
                                <span class="text-xs text-white/80 font-space">Masuk: {{ $todayAttendance->checkin_time ? \Carbon\Carbon::parse($todayAttendance->checkin_time)->format('H.i') : '-' }} · Pulang: {{ \Carbon\Carbon::parse($todayAttendance->checkout_time)->format('H.i') }} WIB</span>
                            </div>
                            <span class="w-11 h-11 rounded-full bg-[#C6F26B] text-[#0B2B25] flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round">
                                    <polyline points="20 6 9 17 4 12"/>
                                </svg>
                            </span>
                        </a>
                    @endif
                </div>
            @endif

            <!-- Sub-Action Row: Izin, Sakit & Dinas Luar / Absen Luar Lokasi -->
            <div class="mt-2.5 flex items-center gap-2">
                <!-- Simbol Izin (Approval Guru) -->
                <button type="button" onclick="openRequestModal('izin')" title="Ajukan Izin (Verifikator: Guru)"
                        class="flex-1 h-11 rounded-full bg-white hover:bg-[#DDF3EC]/50 border border-[#CBD5CA]/70 hover:border-[#0B2B25] flex items-center justify-center gap-1.5 px-2 text-[#0B2B25] font-bold text-xs shadow-2xs active:scale-95 transition-all group cursor-pointer">
                    <span class="w-6 h-6 rounded-full bg-[#DDF3EC] text-[#0B5E4E] flex items-center justify-center group-hover:bg-[#0B2B25] group-hover:text-[#C6F26B] transition-colors shrink-0">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                            <polyline points="14 2 14 8 20 8"/>
                            <line x1="16" y1="13" x2="8" y2="13"/>
                            <line x1="16" y1="17" x2="8" y2="17"/>
                        </svg>
                    </span>
                    <span class="truncate">Izin</span>
                </button>

                <!-- Simbol Sakit (Approval Guru) -->
                <button type="button" onclick="openRequestModal('sakit')" title="Ajukan Sakit (Verifikator: Guru)"
                        class="flex-1 h-11 rounded-full bg-white hover:bg-[#FFF1D6]/50 border border-[#CBD5CA]/70 hover:border-[#0B2B25] flex items-center justify-center gap-1.5 px-2 text-[#0B2B25] font-bold text-xs shadow-2xs active:scale-95 transition-all group cursor-pointer">
                    <span class="w-6 h-6 rounded-full bg-[#FFF1D6] text-[#7A4B00] flex items-center justify-center group-hover:bg-[#0B2B25] group-hover:text-[#C6F26B] transition-colors shrink-0">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 5v14M5 12h14"/>
                        </svg>
                    </span>
                    <span class="truncate">Sakit</span>
                </button>

                <!-- Simbol Dinas Luar / Absen Luar Lokasi (Approval Perusahaan DU/DI) -->
                <button type="button" onclick="openRequestModal('dinas_luar')" title="Tugas Dinas Luar / Absen Luar Kantor (Approval: Perusahaan DU/DI)"
                        class="flex-1 h-11 rounded-full bg-white hover:bg-[#EBF3FB]/60 border border-[#CBD5CA]/70 hover:border-[#0B2B25] flex items-center justify-center gap-1.5 px-2 text-[#0B2B25] font-bold text-xs shadow-2xs active:scale-95 transition-all group cursor-pointer">
                    <span class="w-6 h-6 rounded-full bg-[#E0EBF5] text-[#1E5680] flex items-center justify-center group-hover:bg-[#0B2B25] group-hover:text-[#C6F26B] transition-colors shrink-0">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round">
                            <rect width="18" height="13" x="3" y="6" rx="2"/>
                            <path d="M16 6V4a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/>
                        </svg>
                    </span>
                    <span class="truncate">Dinas Luar</span>
                </button>
            </div>

            <!-- Quick 2-Column Metrics Grid -->
            <div class="mt-3 grid grid-cols-2 gap-3">
                <!-- Attendance Rate Card -->
                <div class="bg-white rounded-[20px] p-3 px-3.5 flex items-center gap-3 shadow-sm border border-slate-100">
                    <svg width="52" height="52" viewBox="0 0 52 52" role="img" aria-label="Persentase kehadiran {{ $attendanceRate }}%" class="shrink-0">
                        <circle cx="26" cy="26" r="22" fill="none" stroke="#E3E9E0" stroke-width="5"/>
                        <circle data-ring cx="26" cy="26" r="22" fill="none" stroke="#0F7A66" stroke-width="5" stroke-linecap="round"
                                stroke-dasharray="138" stroke-dashoffset="{{ 138 - (138 * ($attendanceRate / 100)) }}"/>
                    </svg>
                    <div class="flex flex-col min-w-0">
                        <span class="text-xs text-[#5A6B65] font-semibold">Kehadiran</span>
                        <span data-counter class="font-space text-2xl font-bold leading-tight text-[#10211D]">{{ $attendanceRate }}%</span>
                        @if(($stats['scheduled_elapsed_days'] ?? 0) > 0)
                            <span class="text-[10px] font-semibold text-[#5A6B65] truncate">{{ $stats['total_masuk'] ?? 0 }}/{{ $stats['scheduled_elapsed_days'] }} hari jadwal</span>
                        @endif
                    </div>
                </div>

                <!-- Journals Progress Card -->
                <div class="bg-white rounded-[20px] p-3 px-3.5 flex flex-col justify-center gap-1.5 shadow-sm border border-slate-100">
                    <div class="flex items-baseline justify-between">
                        <span class="text-xs text-[#5A6B65] font-semibold">Jurnal terisi</span>
                        <span class="font-space text-[22px] font-bold leading-tight text-[#10211D]">
                            <span data-counter>{{ $completedJournalsCount }}</span><span class="text-sm font-sans font-normal text-[#5A6B65]">/{{ $targetJournalsCount }}</span>
                        </span>
                    </div>
                    <div class="h-2 rounded-full bg-[#E3E9E0] overflow-hidden">
                        @php $journalPct = min(100, round(($completedJournalsCount / max(1, $targetJournalsCount)) * 100)); @endphp
                        <div data-grow-x class="h-2 rounded-full bg-[#0F7A66]" style="width: {{ $journalPct }}%"></div>
                    </div>
                </div>
            </div>

            <!-- Journal Reminder Card -->
            @php
                $isCrossDayJournal = (bool) ($journalContext['is_cross_day_session'] ?? false);
                $crossDayDateLabel = $isCrossDayJournal && !empty($journalContext['target_date'])
                    ? \Carbon\Carbon::parse($journalContext['target_date'])->isoFormat('dddd, D MMM')
                    : null;
            @endphp
            @if(!$todayJournal)
                @if($isCrossDayJournal)
                    <a href="{{ route('student.journals') }}" class="mt-3 bg-white rounded-[20px] p-3 px-3.5 flex items-center gap-3 shadow-sm border border-amber-200 hover:border-amber-300 transition-colors">
                        <span class="w-11 h-11 rounded-[14px] bg-[#FFF1D6] text-[#7A4B00] flex items-center justify-center shrink-0">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 20h9"/>
                                <path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/>
                            </svg>
                        </span>
                        <span class="flex-1 flex flex-col min-w-0">
                            <span class="text-sm font-bold text-[#10211D] truncate">Jurnal Shift Malam belum diisi</span>
                            <span class="text-xs text-[#5A6B65] truncate">
                                {{ $crossDayDateLabel }}{{ !empty($journalContext['shift_hours_label']) ? ' · ' . $journalContext['shift_hours_label'] . ' WIB' : '' }}
                            </span>
                        </span>
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#5A6B65" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="shrink-0">
                            <path d="m9 18 6-6-6-6"/>
                        </svg>
                    </a>
                @elseif(!$todayAttendance)
                    <a href="{{ route('student.attendance') }}" class="mt-3 bg-white rounded-[20px] p-3 px-3.5 flex items-center gap-3 shadow-sm border border-slate-100 hover:border-amber-300 transition-colors">
                        <span class="w-11 h-11 rounded-[14px] bg-[#FFF1D6] text-[#7A4B00] flex items-center justify-center shrink-0">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 20h9"/>
                                <path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/>
                            </svg>
                        </span>
                        <span class="flex-1 flex flex-col min-w-0">
                            <span class="text-sm font-bold text-[#10211D] truncate">Presensi masuk diperlukan</span>
                            <span class="text-xs text-[#5A6B65] truncate">Absen masuk dulu sebelum mengisi jurnal</span>
                        </span>
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#5A6B65" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="shrink-0">
                            <path d="m9 18 6-6-6-6"/>
                        </svg>
                    </a>
                @elseif(!$todayAttendance->isPresentForJournal())
                    <a href="{{ route('student.journals') }}" class="mt-3 bg-white rounded-[20px] p-3 px-3.5 flex items-center gap-3 shadow-sm border border-slate-100 hover:border-slate-300 transition-colors">
                        <span class="w-11 h-11 rounded-[14px] bg-slate-100 text-slate-600 flex items-center justify-center shrink-0">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="10"/>
                                <path d="M12 16v-4M12 8h.01"/>
                            </svg>
                        </span>
                        <span class="flex-1 flex flex-col min-w-0">
                            <span class="text-sm font-bold text-[#10211D] truncate">Status hari ini: {{ ucfirst($todayAttendance->status) }}</span>
                            <span class="text-xs text-[#5A6B65] truncate">Tidak perlu mengisi jurnal harian</span>
                        </span>
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#5A6B65" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="shrink-0">
                            <path d="m9 18 6-6-6-6"/>
                        </svg>
                    </a>
                @else
                    <a href="{{ route('student.journals') }}" class="mt-3 bg-white rounded-[20px] p-3 px-3.5 flex items-center gap-3 shadow-sm border border-slate-100 hover:border-amber-300 transition-colors">
                        <span class="w-11 h-11 rounded-[14px] bg-[#FFF1D6] text-[#7A4B00] flex items-center justify-center shrink-0">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 20h9"/>
                                <path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/>
                            </svg>
                        </span>
                        <span class="flex-1 flex flex-col min-w-0">
                            <span class="text-sm font-bold text-[#10211D] truncate">Jurnal hari ini belum diisi</span>
                            <span class="text-xs text-[#5A6B65] truncate">Isi sebelum presensi pulang</span>
                        </span>
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#5A6B65" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="shrink-0">
                            <path d="m9 18 6-6-6-6"/>
                        </svg>
                    </a>
                @endif
            @else
                <a href="{{ route('student.journals') }}" class="mt-3 bg-white rounded-[20px] p-3 px-3.5 flex items-center gap-3 shadow-sm border border-slate-100 hover:border-emerald-300 transition-colors">
                    <span class="w-11 h-11 rounded-[14px] bg-[#DDF3EC] text-[#0B5E4E] flex items-center justify-center shrink-0">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M20 6 9 17l-5-5"/>
                        </svg>
                    </span>
                    <span class="flex-1 flex flex-col min-w-0">
                        <span class="text-sm font-bold text-[#10211D] truncate">{{ $isCrossDayJournal ? 'Jurnal Shift Malam telah disimpan' : 'Jurnal hari ini telah disimpan' }}</span>
                        <span class="text-xs text-[#5A6B65] truncate">{{ $isCrossDayJournal && $crossDayDateLabel ? $crossDayDateLabel . ' · ' : '' }}Status: {{ ucfirst($todayJournal->status) }}</span>
                    </span>
                    <span class="text-xs font-bold text-[#0B5E4E] bg-[#DDF3EC] px-2 py-0.5 rounded-full">Lihat</span>
                </a>
            @endif

            @if(!empty($leaderboardTeaser))
                <!-- Leaderboard & Rekan Satu Perusahaan Card -->
                <div class="mt-3 bg-white rounded-[22px] p-3.5 shadow-sm border border-[#DCE7E2] space-y-2.5">
                    <a href="{{ route('student.leaderboard') }}" class="flex items-center gap-3 group">
                        <span class="w-11 h-11 rounded-[15px] bg-[#0B2B25] text-[#C6F26B] flex items-center justify-center shrink-0 shadow-xs group-hover:scale-105 transition-transform">
                            <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"/>
                                <path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"/>
                                <path d="M4 22h16"/>
                                <path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"/>
                                <path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"/>
                                <path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"/>
                            </svg>
                        </span>
                        <div class="flex-1 min-w-0">
                            <div class="flex items-center gap-1.5">
                                <span class="text-sm font-extrabold text-[#10211D] truncate group-hover:text-[#0F7A66] transition-colors">Leaderboard & Rekan DU/DI</span>
                                @if(!empty($leaderboardTeaser['my_rank']))
                                    <span class="px-2 py-0.5 rounded-full bg-[#DDF3EC] text-[#0B5E4E] text-[10px] font-extrabold shrink-0">
                                        #{{ $leaderboardTeaser['my_rank'] }}
                                    </span>
                                @endif
                            </div>
                            <span class="text-[11.5px] text-[#5A6B65] block truncate mt-0.5">
                                Cek status harian rekan satu perusahaan & saling ingatkan
                            </span>
                        </div>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#5A6B65" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" class="shrink-0">
                            <path d="m9 18 6-6-6-6"/>
                        </svg>
                    </a>

                    <div class="grid grid-cols-3 gap-1.5 pt-2 border-t border-[#EEF3F1]">
                        <a href="{{ route('student.leaderboard', ['tab' => 'rekan']) }}" class="rounded-xl bg-[#F5F9F7] hover:bg-[#E7F3EE] px-2.5 py-2 text-center transition-colors">
                            <span class="block text-[10px] font-bold text-[#5A6B65]">Masuk</span>
                            <span class="font-space text-sm font-bold text-[#0B2B25] tabular-nums">{{ $leaderboardTeaser['checked_in'] }}/{{ $leaderboardTeaser['total'] }}</span>
                        </a>
                        <a href="{{ route('student.leaderboard', ['tab' => 'rekan']) }}" class="rounded-xl bg-[#F5F9F7] hover:bg-[#E7F3EE] px-2.5 py-2 text-center transition-colors">
                            <span class="block text-[10px] font-bold text-[#5A6B65]">Pulang</span>
                            <span class="font-space text-sm font-bold text-[#0B2B25] tabular-nums">{{ $leaderboardTeaser['checked_out'] }}/{{ $leaderboardTeaser['total'] }}</span>
                        </a>
                        <a href="{{ route('student.leaderboard', ['tab' => 'rekan']) }}" class="rounded-xl bg-[#F5F9F7] hover:bg-[#E7F3EE] px-2.5 py-2 text-center transition-colors">
                            <span class="block text-[10px] font-bold text-[#5A6B65]">Jurnal</span>
                            <span class="font-space text-sm font-bold text-[#0B2B25] tabular-nums">{{ $leaderboardTeaser['journal_filled'] }}/{{ $leaderboardTeaser['total'] }}</span>
                        </a>
                    </div>
                </div>
            @endif

            <!-- PWA Card: Pasang Aplikasi & Akses Offline di Layar Utama HP -->
            <x-student.pwa-card />

        </div>
    @endif

    <!-- Accessible announcement data for screen-readers & test assertions -->
    <div class="sr-only" aria-hidden="true">
        @if(isset($announcements))
            @foreach($announcements as $ann)
                <span>{{ $ann->title }}</span>
                <span>{{ $ann->content }}</span>
            @endforeach
        @endif
    </div>
</div>

<!-- Modal Detail Pengumuman Popup Otomatis (Queue Chaining) -->
<x-student.announcement-modal />

<!-- Popup Interaktif Quotes Pengingat Jurnal Sebelum Presensi Pulang -->
<x-student.attendance-quote-popup :pre-checkout-payload="$preCheckoutQuotePayload ?? null" />

@push('scripts')
<x-leaflet-assets />
<script>
    // Live Clock updater
    function updateLiveClock() {
        const now = new Date();
        const hours = String(now.getHours()).padStart(2, '0');
        const minutes = String(now.getMinutes()).padStart(2, '0');
        const el = document.getElementById('live-clock-digits');
        if (el) el.textContent = `${hours}.${minutes}`;
    }
    setInterval(updateLiveClock, 1000);

    // Geolocation & Interactive Map Calculation (powered by modular window.VokaGeo)
    const isHomeGpsEnabled = {{ $isGpsEnabled ? 'true' : 'false' }};
    const isHomeFieldDuty = {{ $isFieldDuty ? 'true' : 'false' }};
    const hasCompanyCoords = {{ $hasCompanyCoords ? 'true' : 'false' }};
    const targetLat = {{ $hasCompanyCoords ? $companyLat : 'null' }};
    const targetLng = {{ $hasCompanyCoords ? $companyLng : 'null' }};
    const targetRadius = {{ $companyRadius }};
    const companyName = @json($companyName ?? 'Kantor PKL');
    const DEFAULT_MAP_CENTER = [-6.9175, 107.6191];

    let studentMap = null;
    let companyCircle = null;
    let companyMarker = null;
    let studentMarker = null;
    let studentAccuracyCircle = null;
    let userCoords = null;
    let homeGeoState = isHomeGpsEnabled ? 'searching' : 'free'; // 'searching' | 'locked' | 'weak_accuracy' | 'denied' | 'unavailable' | 'misconfigured' | 'free'
    let homeGeoTracker = null;
    let currentMapMode = 'satellite'; // 'satellite' | 'street'
    let activeTileLayer = null;

    function getGeoLib() {
        return window.VokaGeo || null;
    }

    function calculateDistance(lat1, lon1, lat2, lon2) {
        const lib = getGeoLib();
        if (lib) return lib.calculateDistanceM(lat1, lon1, lat2, lon2);
        const R = 6371000;
        const dLat = (lat2 - lat1) * Math.PI / 180;
        const dLon = (lon2 - lon1) * Math.PI / 180;
        const a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
                  Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
                  Math.sin(dLon / 2) * Math.sin(dLon / 2);
        return Math.round(R * (2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a))));
    }

    function setHomePill(tone, label) {
        const pill = document.getElementById('geofence-status-pill');
        const text = document.getElementById('geofence-text');
        if (!pill || !text) return;

        const base = 'inline-flex items-center gap-2 min-h-8 rounded-full px-3.5 py-1 text-[13px] font-bold shadow-xs cursor-pointer active:scale-95 transition-transform text-left ';
        if (tone === 'ok') {
            pill.className = base + 'bg-[#C6F26B] text-[#0B2B25]';
        } else if (tone === 'danger') {
            pill.className = base + 'bg-rose-500 text-white';
        } else {
            pill.className = base + 'bg-[#FFF1D6] text-[#7A4B00]';
        }
        text.textContent = label;
    }

    function setHomeStepper(isOk) {
        const stepBadge = document.getElementById('step-lokasi-badge');
        const stepText = document.getElementById('step-lokasi-text');
        const stepLine = document.getElementById('step-line-1');
        if (!stepBadge || !stepText || !stepLine) return;

        if (isOk) {
            stepBadge.className = 'w-6 h-6 rounded-full bg-[#C6F26B] text-[#0B2B25] flex items-center justify-center transition-colors';
            stepBadge.innerHTML = '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>';
            stepText.className = 'text-[12.5px] text-[#0B2B25] transition-colors';
            stepLine.className = 'flex-1 h-0.5 bg-[#C6F26B] mx-2 rounded-full transition-colors';
        } else {
            stepBadge.className = 'w-6 h-6 rounded-full bg-[#FFF1D6] text-[#7A4B00] flex items-center justify-center font-extrabold text-[11px] transition-colors';
            stepBadge.textContent = '!';
            stepText.className = 'text-[12.5px] text-[#7A4B00] transition-colors';
            stepLine.className = 'flex-1 h-0.5 bg-[#CBD5CA] mx-2 rounded-full transition-colors';
        }
    }

    function applyTileLayer(mode) {
        if (!studentMap) return;

        if (activeTileLayer) {
            studentMap.removeLayer(activeTileLayer);
        }

        const iconEl = document.getElementById('layer-toggle-icon');
        const textEl = document.getElementById('layer-toggle-text');

        if (mode === 'satellite') {
            // Google Hybrid: High-Res Satellite + Street Names & Landmarks in Indonesian
            activeTileLayer = L.tileLayer('https://mt{s}.google.com/vt/lyrs=y&x={x}&y={y}&z={z}', {
                subdomains: '0123',
                maxZoom: 20,
                attribution: ''
            });

            // Resilient fallback to Esri World Imagery if Google is unreachable
            activeTileLayer.on('tileerror', function() {
                if (activeTileLayer && activeTileLayer._fallbackTried) return;
                activeTileLayer._fallbackTried = true;
                if (studentMap) {
                    studentMap.removeLayer(activeTileLayer);
                    activeTileLayer = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
                        maxZoom: 19
                    }).addTo(studentMap);
                }
            });

            if (iconEl) iconEl.innerHTML = '<svg class="w-3.5 h-3.5 text-[#0B2B25]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><circle cx="12" cy="12" r="10"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 2a14.5 14.5 0 0 0 0 20M12 2a14.5 14.5 0 0 1 0 20M2 12h20"/></svg>';
            if (textEl) textEl.textContent = 'Satelit';
        } else {
            // OpenStreetMap Standard Streets
            activeTileLayer = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: ''
            });
            if (iconEl) iconEl.innerHTML = '<svg class="w-3.5 h-3.5 text-[#0B2B25]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><polygon points="1 6 1 22 8 18 16 22 23 18 23 2 16 6 8 2 1 6"/><line x1="8" y1="2" x2="8" y2="18"/><line x1="16" y1="6" x2="16" y2="22"/></svg>';
            if (textEl) textEl.textContent = 'Jalan';
        }

        activeTileLayer.addTo(studentMap);
    }

    function toggleStudentMapLayer() {
        currentMapMode = currentMapMode === 'satellite' ? 'street' : 'satellite';
        applyTileLayer(currentMapMode);
    }

    function initStudentLiveMap() {
        const mapContainer = document.getElementById('student-live-map');
        if (!mapContainer || typeof L === 'undefined') return;

        if (studentMap) {
            studentMap.remove();
        }

        try {
            const initialCenter = hasCompanyCoords ? [targetLat, targetLng] : DEFAULT_MAP_CENTER;
            studentMap = L.map('student-live-map', {
                center: initialCenter,
                zoom: hasCompanyCoords ? 16 : 12,
                zoomControl: false,
                attributionControl: false,
                scrollWheelZoom: false,
                dragging: true,
                touchZoom: true
            });

            // Set satellite layer as default
            applyTileLayer(currentMapMode);

            if (hasCompanyCoords) {
                // Geofence Circle: Vibrant lime highlight visible against satellite terrain
                companyCircle = L.circle([targetLat, targetLng], {
                    radius: targetRadius,
                    color: '#C6F26B',
                    weight: 2.5,
                    dashArray: '5, 5',
                    fillColor: '#C6F26B',
                    fillOpacity: 0.22
                }).addTo(studentMap);

                // Company Location Pin: Pill with dark background, neon lime border & pulsing beacon
                const safeCompanyName = String(companyName).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
                const companyIcon = L.divIcon({
                    className: 'custom-company-pin',
                    html: `
                        <div style="display:flex;align-items:center;gap:6px;background:#0B2B25;padding:4px 9px;border-radius:14px;box-shadow:0 3px 10px rgba(0,0,0,0.5);border:1.5px solid #C6F26B;white-space:nowrap;">
                            <span style="width:8px;height:8px;border-radius:50%;background:#C6F26B;box-shadow:0 0 8px #C6F26B;display:inline-block;flex-shrink:0;"></span>
                            <span style="font-size:11px;font-weight:800;color:#FFFFFF;font-family:'Plus Jakarta Sans',sans-serif;letter-spacing:-0.2px;">${safeCompanyName}</span>
                        </div>`,
                    iconSize: [130, 28],
                    iconAnchor: [12, 14]
                });
                companyMarker = L.marker([targetLat, targetLng], { icon: companyIcon }).addTo(studentMap);
            }

            setTimeout(() => {
                if (studentMap) studentMap.invalidateSize();
            }, 250);
        } catch(err) {
            console.warn('Map initialization failed:', err);
        }
    }

    function updateHomeMapStudentPin(lat, lng, acc, isInside) {
        if (!studentMap) return;

        const studentIcon = L.divIcon({
            className: 'custom-student-pin',
            html: `
                <div style="position:relative;width:28px;height:28px;display:flex;align-items:center;justify-content:center;">
                    <div style="position:absolute;width:28px;height:28px;border-radius:50%;background:rgba(59,130,246,0.35);animation:ping 1.5s cubic-bezier(0,0,0.2,1) infinite;"></div>
                    <div style="width:13px;height:13px;border-radius:50%;background:#0066FF;border:2.5px solid white;box-shadow:0 2px 8px rgba(0,0,0,0.55);"></div>
                </div>`,
            iconSize: [28, 28],
            iconAnchor: [14, 14]
        });

        if (studentMarker) {
            studentMarker.setLatLng([lat, lng]);
        } else {
            studentMarker = L.marker([lat, lng], { icon: studentIcon }).addTo(studentMap);
        }

        // Visualisasi lingkaran ketidakpastian GPS saat akurasi > 25m agar siswa tahu kapan sinyal masih melebar
        if (acc > 25 && acc <= 5000) {
            if (studentAccuracyCircle) {
                studentAccuracyCircle.setLatLng([lat, lng]).setRadius(acc);
            } else {
                studentAccuracyCircle = L.circle([lat, lng], {
                    radius: acc,
                    color: '#3B82F6',
                    weight: 1.2,
                    fillColor: '#3B82F6',
                    fillOpacity: 0.12
                }).addTo(studentMap);
            }
        } else if (studentAccuracyCircle) {
            studentMap.removeLayer(studentAccuracyCircle);
            studentAccuracyCircle = null;
        }

        if (hasCompanyCoords) {
            if (!isInside) {
                const bounds = L.latLngBounds([[lat, lng], [targetLat, targetLng]]);
                studentMap.fitBounds(bounds, { padding: [30, 30], maxZoom: 16 });
            } else {
                studentMap.setView([targetLat, targetLng], 17);
            }
        } else {
            studentMap.setView([lat, lng], 16);
        }
    }

    function applyHomeGeoFix(fix) {
        const lib = getGeoLib();
        const accBadge = document.getElementById('accuracy-badge');
        const lat = fix.latitude;
        const lng = fix.longitude;
        const acc = fix.accuracy;

        userCoords = { lat, lng, acc };

        if (accBadge) {
            accBadge.textContent = `Akurasi ${lib ? lib.formatAccuracy(acc) : `±${acc} m`}`;
        }

        if (!isHomeGpsEnabled) {
            homeGeoState = 'free';
            const freeLabel = isHomeFieldDuty ? 'Dinas Luar · Bebas Radius' : 'Bebas Radius';
            if (hasCompanyCoords) {
                const dist = calculateDistance(lat, lng, targetLat, targetLng);
                const distText = lib ? lib.formatDistance(dist) : `${dist} m`;
                setHomePill('ok', `${freeLabel} · ${distText}`);
            } else {
                setHomePill('ok', `${freeLabel} · Siap Presensi`);
            }
            setHomeStepper(true);
            updateHomeMapStudentPin(lat, lng, acc, true);
            return;
        }

        if (!hasCompanyCoords) {
            homeGeoState = 'misconfigured';
            setHomePill('warning', 'Koordinat DU/DI belum diatur');
            setHomeStepper(false);
            updateHomeMapStudentPin(lat, lng, acc, false);
            return;
        }

        // Jangan langsung vonis "Di luar radius" ketika HP masih mengirim fix kasar BTS/Approximate (> 80m)
        if (fix.isWeakAccuracy) {
            homeGeoState = 'weak_accuracy';
            const accText = lib ? lib.formatAccuracy(acc) : `±${acc} m`;
            setHomePill('warning', `Akurasi lemah (${accText}) · Ketuk bantuan`);
            setHomeStepper(false);
            updateHomeMapStudentPin(lat, lng, acc, false);
            return;
        }

        homeGeoState = 'locked';
        const evalRes = lib
            ? lib.evaluateRadius(lat, lng, targetLat, targetLng, targetRadius, acc)
            : { distance: calculateDistance(lat, lng, targetLat, targetLng), isWithin: false, effectiveRadius: targetRadius };
        const distText = lib ? lib.formatDistance(evalRes.distance) : `${evalRes.distance} m`;

        if (evalRes.isWithin) {
            setHomePill('ok', `Di dalam area PKL · ${distText}`);
            setHomeStepper(true);
        } else {
            setHomePill('warning', `Di luar radius PKL · ${distText}`);
            setHomeStepper(false);
        }

        updateHomeMapStudentPin(lat, lng, acc, evalRes.isWithin);
    }

    function handleHomeGeofencePillClick() {
        const lib = getGeoLib();
        const env = lib ? lib.detectEnvironment() : { warningHint: null };

        if (homeGeoState === 'denied') {
            if (window.showPermissionGuideModal) window.showPermissionGuideModal('location');
            return;
        }
        if (homeGeoState === 'weak_accuracy') {
            if (window.showPermissionGuideModal) window.showPermissionGuideModal('location-accuracy');
            return;
        }
        if (homeGeoState === 'misconfigured') {
            window.vtAlert({
                tone: 'warning',
                eyebrow: 'Konfigurasi lokasi',
                title: 'Koordinat DU/DI belum diatur',
                message: 'Titik lokasi GPS perusahaan belum diatur oleh sekolah. Hubungi admin sekolah atau guru pembimbing agar koordinat DU/DI dilengkapi.',
            });
            return;
        }
        if (!userCoords) {
            recenterStudentMap();
            return;
        }

        const details = [
            ['Akurasi GPS', lib ? lib.formatAccuracy(userCoords.acc) : `±${userCoords.acc} m`],
            ['Koordinat Anda', lib ? lib.formatCoords(userCoords.lat, userCoords.lng) : `${userCoords.lat.toFixed(6)}, ${userCoords.lng.toFixed(6)}`],
        ];
        let isInside = true;
        if (hasCompanyCoords) {
            const evalRes = lib
                ? lib.evaluateRadius(userCoords.lat, userCoords.lng, targetLat, targetLng, targetRadius, userCoords.acc)
                : { distance: calculateDistance(userCoords.lat, userCoords.lng, targetLat, targetLng), effectiveRadius: targetRadius, isWithin: false };
            isInside = !isHomeGpsEnabled || evalRes.isWithin;
            details.unshift(
                ['Jarak ke DU/DI', lib ? lib.formatDistance(evalRes.distance) : `${evalRes.distance} m`],
                ['Batas Radius', `${Number(targetRadius).toLocaleString('id-ID')} m`]
            );
        }

        window.vtDialog({
            tone: isInside ? 'location' : 'warning',
            eyebrow: 'Diagnosa GPS',
            title: !isHomeGpsEnabled ? 'Mode Bebas Radius Aktif' : (isInside ? 'Posisi di dalam radius DU/DI' : 'Posisi terdeteksi di luar radius'),
            message: isInside
                ? 'Sinyal GPS Anda terkunci dengan baik dan siap untuk presensi.'
                : 'Jika Anda sudah berada di lokasi kerja namun jarak masih jauh, coba kalibrasi ulang GPS atau cek izin Lokasi Tepat pada browser.',
            details,
            hint: env.warningHint || (isInside ? null : 'Tips: nyalakan "Lokasi Tepat" di Chrome/Safari, matikan Hemat Baterai/VPN, atau melangkah sebentar ke dekat pintu/jendela.'),
            actionText: 'Cek titik saya di Google Maps',
            onAction: () => {
                const url = lib ? lib.googleMapsUrl(userCoords.lat, userCoords.lng) : null;
                if (url) window.open(url, '_blank', 'noopener,noreferrer');
            },
            confirmText: 'Kalibrasi Ulang GPS',
            cancelText: 'Tutup',
        }).then((shouldRecalibrate) => {
            if (shouldRecalibrate) recenterStudentMap();
        });
    }

    function startHomeLocationTracker() {
        const lib = getGeoLib();
        if (!isHomeGpsEnabled && !hasCompanyCoords) {
            setHomePill('ok', isHomeFieldDuty ? 'Dinas Luar · Bebas Radius' : 'Bebas Radius · Siap Presensi');
            setHomeStepper(true);
        } else if (isHomeGpsEnabled && !hasCompanyCoords) {
            homeGeoState = 'misconfigured';
            setHomePill('warning', 'Koordinat DU/DI belum diatur');
            setHomeStepper(false);
        }

        if (!lib) {
            // Fallback bila modul Vite belum tersedia
            if (navigator.geolocation) {
                navigator.geolocation.getCurrentPosition(
                    (pos) => applyHomeGeoFix({
                        latitude: pos.coords.latitude,
                        longitude: pos.coords.longitude,
                        accuracy: Math.round(pos.coords.accuracy || 0),
                        isWeakAccuracy: Math.round(pos.coords.accuracy || 0) > 80,
                    }),
                    () => { if (isHomeGpsEnabled) setHomePill('warning', 'Mengunci sinyal GPS...'); },
                    { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
                );
            }
            return;
        }

        if (homeGeoTracker) {
            homeGeoTracker.stop();
        }

        homeGeoTracker = lib.createLocationTracker({
            enableAntiMock: true,
            onCalibrating() {
                if (!isHomeGpsEnabled) return;
                if (!hasCompanyCoords) return;
                homeGeoState = 'searching';
                setHomePill('warning', 'Mengunci sinyal satelit GPS...');
            },
            onFix(fix) {
                applyHomeGeoFix(fix);
            },
            onMock(evalResult) {
                if (window.openFakeGpsModal) window.openFakeGpsModal(evalResult.reason);
            },
            onError(err) {
                if (!isHomeGpsEnabled) return;
                if (err.type === 'denied') {
                    homeGeoState = 'denied';
                    setHomePill('danger', 'Izin lokasi ditolak · Ketuk bantuan');
                    setHomeStepper(false);
                } else if (!err.hasExistingFix) {
                    homeGeoState = err.type === 'unavailable' ? 'unavailable' : 'searching';
                    setHomePill('warning', err.type === 'unavailable' ? 'GPS perangkat tidak aktif' : 'Mengunci sinyal satelit GPS...');
                    setHomeStepper(false);
                }
            },
        });

        homeGeoTracker.start();
    }

    function recenterStudentMap() {
        if (!studentMap) {
            initStudentLiveMap();
        }
        if (studentMap) {
            studentMap.invalidateSize();
            if (userCoords && hasCompanyCoords) {
                const dist = calculateDistance(userCoords.lat, userCoords.lng, targetLat, targetLng);
                if (dist > targetRadius) {
                    const bounds = L.latLngBounds([[userCoords.lat, userCoords.lng], [targetLat, targetLng]]);
                    studentMap.fitBounds(bounds, { padding: [30, 30], maxZoom: 16 });
                } else {
                    studentMap.setView([targetLat, targetLng], 17);
                }
            } else if (hasCompanyCoords) {
                studentMap.setView([targetLat, targetLng], 16);
            }
        }

        if (homeGeoTracker) {
            homeGeoTracker.recalibrate();
        } else {
            startHomeLocationTracker();
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        initStudentLiveMap();
        startHomeLocationTracker();
    });

    window.addEventListener('pagehide', function() {
        if (homeGeoTracker) homeGeoTracker.stop();
    });

    // Auto-popup unread announcements queue for student homepage
    document.addEventListener('DOMContentLoaded', function() {
        const rawUnread = @json($unreadAnnouncements ?? []);
        const studentUserId = {{ Auth::id() }};
        const storageKey = 'vt_read_announcements_' + studentUserId;

        if (!rawUnread || rawUnread.length === 0) {
            return;
        }

        let storedReadIds = [];
        try {
            storedReadIds = JSON.parse(localStorage.getItem(storageKey) || '[]');
        } catch (e) {
            storedReadIds = [];
        }

        // Double safeguard: filter out announcements already read according to localStorage
        const activeQueue = rawUnread.filter(item => !storedReadIds.includes(item.id));
        if (activeQueue.length === 0) {
            return;
        }

        let currentIndex = 0;

        const catStyles = {
            penting:  { text: 'text-[#BA1A1A]', bg: 'bg-[#FFEDEA]', dot: 'bg-[#BA1A1A]' },
            kegiatan: { text: 'text-[#0F7A66]', bg: 'bg-[#DDF3EC]', dot: 'bg-[#0F7A66]' },
            akademik: { text: 'text-[#555F71]', bg: 'bg-[#EEF3F1]', dot: 'bg-[#555F71]' },
            libur:    { text: 'text-[#7A4B00]', bg: 'bg-[#FFF1D6]', dot: 'bg-[#7A4B00]' },
            dudi:     { text: 'text-[#2D4DB3]', bg: 'bg-[#E3EAFF]', dot: 'bg-[#2D4DB3]' },
            umum:     { text: 'text-[#36504A]', bg: 'bg-[#EEF3F1]', dot: 'bg-[#36504A]' }
        };

        function renderQueueModal(item, idx, total) {
            const modal = document.getElementById('announcement-modal');
            const titleEl = document.getElementById('modal-title');
            const contentEl = document.getElementById('modal-content');
            const authorEl = document.getElementById('modal-author');
            const targetEl = document.getElementById('modal-target');
            const dateEl = document.getElementById('modal-date');
            const majorBadge = document.getElementById('modal-major-badge');
            const catBadge = document.getElementById('modal-category-badge');
            const queueIndicator = document.getElementById('modal-queue-indicator');
            const imgContainer = document.getElementById('modal-image-container');
            const img = document.getElementById('modal-image');

            if (!modal) return;

            if (titleEl) titleEl.textContent = item.title;
            if (contentEl) contentEl.textContent = item.content;
            if (authorEl) authorEl.textContent = item.author_name;
            if (targetEl) targetEl.textContent = item.target_scope;
            if (dateEl) dateEl.textContent = item.published_at;

            if (majorBadge) {
                if (item.major_name) {
                    majorBadge.textContent = item.major_name;
                    majorBadge.classList.remove('hidden');
                } else {
                    majorBadge.classList.add('hidden');
                }
            }

            if (catBadge) {
                const style = catStyles[item.category] || catStyles.umum;
                catBadge.className = `inline-flex items-center gap-1.5 h-6 px-2.5 rounded-full text-[11px] font-bold ${style.bg} ${style.text}`;
                catBadge.innerHTML = `<span class="w-1.5 h-1.5 rounded-full ${style.dot}"></span><span>${item.category_label || 'Umum'}</span>`;
            }

            if (window.renderStudentAnnouncementImages) {
                window.renderStudentAnnouncementImages(item.image_urls, item.image_url, item.title);
            } else if (imgContainer && img) {
                if (item.image_url) {
                    img.src = item.image_url;
                    imgContainer.classList.remove('hidden');
                } else {
                    imgContainer.classList.add('hidden');
                    img.removeAttribute('src');
                }
            }

            if (queueIndicator) {
                if (total > 1) {
                    queueIndicator.textContent = `${idx + 1} dari ${total}`;
                    queueIndicator.classList.remove('hidden');
                } else {
                    queueIndicator.classList.add('hidden');
                }
            }

            modal.classList.remove('hidden');
            document.body.style.overflow = 'hidden';
        }

        window.handleAnnouncementModalClose = function() {
            if (currentIndex < activeQueue.length) {
                const currentItem = activeQueue[currentIndex];

                // 1. Mark in localStorage immediately
                try {
                    const currentRead = JSON.parse(localStorage.getItem(storageKey) || '[]');
                    if (!currentRead.includes(currentItem.id)) {
                        currentRead.push(currentItem.id);
                        localStorage.setItem(storageKey, JSON.stringify(currentRead));
                    }
                } catch (e) {}

                // 2. Mark on server in background
                fetch(`/siswa/pengumuman/${currentItem.id}/read`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    }
                }).catch(err => console.warn('Failed to mark announcement read:', err));

                currentIndex++;
            }

            if (currentIndex < activeQueue.length) {
                // Open next announcement in queue immediately
                renderQueueModal(activeQueue[currentIndex], currentIndex, activeQueue.length);
            } else {
                // All announcements in queue finished
                const modal = document.getElementById('announcement-modal');
                if (modal) modal.classList.add('hidden');
                document.body.style.overflow = '';
            }
        };

        // Trigger opening of first announcement
        renderQueueModal(activeQueue[0], 0, activeQueue.length);
    });
</script>
@endpush
@endsection
