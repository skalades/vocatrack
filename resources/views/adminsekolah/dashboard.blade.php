@extends('layouts.app')

@section('title', 'Dashboard Admin Sekolah — VokaTrack')
@section('hide_header', true)

@section('content')
<div class="w-full space-y-4 sm:space-y-6">

    <h1 class="sr-only">Dashboard Admin Sekolah</h1>

    <!-- Hero Welcome Banner (Desktop only; Mobile uses unified Forest Mobile Header) -->
    <div data-reveal data-spotlight class="admin-desktop-only vt-hero relative overflow-hidden bg-[#0B2B25] rounded-2xl sm:rounded-[28px] p-4 sm:p-6 lg:p-7 text-white shadow-xl shadow-[#0B2B25]/20">
        <x-theme.hero-backdrop variant="desktop-hero" />
        <div class="absolute -left-16 -bottom-24 w-72 h-72 rounded-full bg-[#C6F26B]/10 blur-3xl pointer-events-none"></div>

        <div class="relative space-y-3 sm:space-y-4">
            <!-- Top Banner Meta: Badge + School + Live Date & Time -->
            <div class="flex flex-wrap items-center justify-between gap-2 pb-2.5 sm:pb-3 border-b border-white/10">
                <div class="flex items-center gap-1.5 sm:gap-2 flex-wrap min-w-0">
                    <span class="inline-flex items-center px-2 sm:px-2.5 py-0.5 rounded-full text-[9.5px] sm:text-[10px] font-extrabold bg-[#C6F26B] text-[#0B2B25] uppercase tracking-wider">
                        ADMIN SEKOLAH
                    </span>
                    <span class="text-xs text-white/30 hidden sm:inline">&bull;</span>
                    <span class="text-[11px] sm:text-xs font-semibold text-[#A9C2B9] truncate max-w-[180px] sm:max-w-none">{{ auth()->user()->school->name ?? 'SMK Terpadu' }}</span>
                </div>

                <!-- Live Date & Clock Widget -->
                <div class="inline-flex items-center gap-2 px-2.5 sm:px-3.5 py-1 sm:py-1.5 rounded-xl sm:rounded-2xl bg-white/[0.06] border border-white/10 text-[10.5px] sm:text-xs text-white/80">
                    <div class="hidden sm:flex items-center gap-1.5 font-semibold text-slate-200">
                        <svg class="w-3.5 h-3.5 text-[#C6F26B] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        <span id="banner-live-date">{{ \Carbon\Carbon::now()->isoFormat('dddd, D MMMM Y') }}</span>
                    </div>
                    <span class="text-white/30 hidden sm:inline">&bull;</span>
                    <div class="flex items-center gap-1.5 font-mono font-bold text-[#C6F26B]">
                        <svg class="w-3 h-3 sm:w-3.5 sm:h-3.5 text-[#C6F26B] shrink-0 animate-pulse" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span id="banner-live-clock">{{ \Carbon\Carbon::now()->format('H:i:s') }} WIB</span>
                    </div>
                </div>
            </div>

            <!-- Main Greeting & Action Buttons -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-3 sm:gap-5">
                <div class="flex items-center gap-3.5 min-w-0">
                    <x-school-logo-badge size="md" :only-when-logo="true" />
                    <div class="space-y-1 sm:space-y-1.5 min-w-0">
                        <h2 class="font-display text-lg sm:text-2xl lg:text-[28px] font-bold tracking-tight leading-tight text-white">
                            Halo, {{ auth()->user()->name }}
                        </h2>
                        <p class="text-[11px] sm:text-sm text-[#A9C2B9] font-medium max-w-2xl leading-relaxed line-clamp-2 sm:line-clamp-none">
                            Selamat datang di panel kontrol operasional PKL. Pantau presensi harian, plotting penugasan siswa, dan kemitraan industri.
                        </p>
                    </div>
                </div>

                <!-- Header Quick Actions (hidden on mobile where 4-grid quick strip appears below) -->
                <div class="hidden sm:flex flex-wrap items-center gap-2.5 shrink-0">
                    <x-button type="button" variant="secondary" size="sm" onclick="window.location.href='{{ route('adminsekolah.settings') }}'">
                        <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        <span>Konfigurasi Jam Kerja</span>
                    </x-button>
                    <x-button type="button" variant="primary" size="sm" onclick="window.location.href='{{ route('adminsekolah.students') }}'">
                        <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                        <span>Kelola Siswa</span>
                    </x-button>
                </div>
            </div>
        </div>
    </div>

    <!-- Unread Student Messages Alert Banner (Desktop & Mobile) -->
    @php
        $adminSchoolId = auth()->user()?->school_id;
        $unreadStudentMessages = $adminSchoolId
            ? app(\App\Services\StaffMessageService::class)->countTotalUnreadForAdmin($adminSchoolId)
            : 0;
    @endphp
    @if($unreadStudentMessages > 0)
        <section class="flex items-center justify-between gap-3 p-3.5 sm:p-4 rounded-2xl bg-gradient-to-r from-[#0B2B25] to-[#12453B] text-white shadow-md border border-[#C6F26B]/25">
            <div class="flex items-center gap-3 min-w-0">
                <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-[#C6F26B]/15 border border-[#C6F26B]/30 text-[#C6F26B] flex items-center justify-center shrink-0 relative">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/>
                    </svg>
                    <span class="absolute -top-1 -right-1 w-2.5 h-2.5 rounded-full bg-rose-500 animate-ping"></span>
                    <span class="absolute -top-1 -right-1 w-2.5 h-2.5 rounded-full bg-rose-500"></span>
                </div>
                <div class="min-w-0">
                    <h4 class="text-xs sm:text-sm font-extrabold leading-tight text-white">
                        {{ $unreadStudentMessages }} Pesan Baru dari Siswa PKL
                    </h4>
                    <p class="text-[10.5px] sm:text-xs text-[#A9C2B9] truncate mt-0.5">
                        Ada pesan siswa belum ditinjau di Pusat Pesan Sekolah.
                    </p>
                </div>
            </div>
            <a href="{{ route('adminsekolah.messages') }}" class="px-3.5 py-2 rounded-xl bg-[#C6F26B] hover:bg-[#b5e458] text-[#0B2B25] font-extrabold text-[11px] sm:text-xs shrink-0 shadow-xs active:scale-95 transition-all">
                Buka Pesan
            </a>
        </section>
    @endif

    <!-- Mobile Urgent SOS Alert Banner (Only when critical incidents exist) -->
    @if(($criticalIncidentsCount ?? 0) > 0)
        <section class="admin-mobile-flex items-center justify-between gap-3 p-3.5 rounded-2xl bg-gradient-to-r from-[#B42318] to-rose-700 text-white shadow-md">
            <div class="flex items-center gap-2.5 min-w-0">
                <div class="w-9 h-9 rounded-xl bg-white/20 flex items-center justify-center shrink-0">
                    <svg class="w-4.5 h-4.5 text-white animate-pulse" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                </div>
                <div class="min-w-0">
                    <h4 class="text-xs font-extrabold leading-tight">Laporan Darurat SOS</h4>
                    <p class="text-[10.5px] text-white/85 truncate mt-0.5">{{ $criticalIncidentsCount }} laporan kritis butuh tindak lanjut</p>
                </div>
            </div>
            <a href="{{ route('adminsekolah.incidents', ['urgency' => 'critical']) }}" class="px-3 py-1.5 rounded-xl bg-white text-[#B42318] font-extrabold text-[11px] shrink-0 shadow-xs active:scale-95 transition-transform">
                Tangani
            </a>
        </section>
    @endif

    <!-- Mobile Quick Actions 4-Tile Strip (Consistent with Guru & Kajur Mobile) -->
    <section class="admin-mobile-grid grid-cols-4 gap-2">
        <a href="{{ route('adminsekolah.attendance-monitoring') }}" class="flex flex-col items-center justify-center gap-1.5 p-2.5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs hover:border-[#0B2B25]/35 active:scale-95 transition-all">
            <div class="w-10 h-10 rounded-xl bg-[#0B2B25]/8 text-[#0B2B25] border border-[#0B2B25]/15 flex items-center justify-center">
                <svg class="w-5 h-5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            </div>
            <span class="text-[10px] font-extrabold text-slate-800 text-center leading-tight">Absensi</span>
        </a>
        <a href="{{ route('adminsekolah.companies') }}" class="flex flex-col items-center justify-center gap-1.5 p-2.5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs hover:border-[#0B2B25]/35 active:scale-95 transition-all">
            <div class="w-10 h-10 rounded-xl bg-[#DDF3EC] text-[#0B5E4E] border border-[#0F7A66]/20 flex items-center justify-center">
                <svg class="w-5 h-5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
            </div>
            <span class="text-[10px] font-extrabold text-slate-800 text-center leading-tight">DU/DI</span>
        </a>
        <a href="{{ route('adminsekolah.compliance-analytics') }}" class="flex flex-col items-center justify-center gap-1.5 p-2.5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs hover:border-[#0B2B25]/35 active:scale-95 transition-all">
            <div class="w-10 h-10 rounded-xl bg-[#EEF6DF] text-[#0B2B25] border border-[#CDE4A3] flex items-center justify-center">
                <svg class="w-5 h-5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/></svg>
            </div>
            <span class="text-[10px] font-extrabold text-slate-800 text-center leading-tight">Analitik</span>
        </a>
        <a href="{{ route('adminsekolah.settings') }}" class="flex flex-col items-center justify-center gap-1.5 p-2.5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs hover:border-[#0B2B25]/35 active:scale-95 transition-all">
            <div class="w-10 h-10 rounded-xl bg-amber-50 text-amber-700 border border-amber-200/70 flex items-center justify-center">
                <svg class="w-5 h-5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/></svg>
            </div>
            <span class="text-[10px] font-extrabold text-slate-800 text-center leading-tight">Aturan</span>
        </a>
    </section>

    <!-- Primary Stat Metric Cards (2-col compact on mobile, 4-col on desktop) -->
    <div class="admin-kpi-grid grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4">
        
        <x-stat-card 
            title="Siswa Terdaftar" 
            :value="$totalStudents" 
            :subtitle="$activePkl . ' Sedang Aktif PKL'"
            color="indigo"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/>
                </svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card 
            title="Guru Pembimbing" 
            :value="$totalTeachers" 
            subtitle="Pembimbing Sekolah Aktif"
            color="emerald"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                </svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card 
            title="Mitra Industri DU/DI" 
            :value="$totalCompanies" 
            subtitle="Perusahaan Rekanan Aktif"
            color="blue"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                </svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card 
            title="Presensi Masuk Hari Ini" 
            :value="$attendanceStats['hadir'] + $attendanceStats['terlambat']" 
            subtitle="Total Siswa Telah Masuk"
            color="amber"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
            </x-slot:icon>
        </x-stat-card>

    </div>

    <!-- Attendance Today Status Matrix -->
    <x-card 
        title="Ringkasan Presensi Siswa Hari Ini" 
        :subtitle="\Carbon\Carbon::today()->isoFormat('dddd, D MMMM Y')"
    >
        <x-slot:headerActions>
            <a href="{{ route('adminsekolah.attendance-monitoring') }}" class="text-[11px] sm:text-xs font-bold text-[#0B2B25] hover:underline flex items-center gap-1">
                <span>Monitoring Harian</span>
                <svg class="w-3.5 h-3.5 stroke-[2.5]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            </a>
        </x-slot:headerActions>
        <!-- Mobile 2-Row Legible Attendance Breakdown -->
        <div class="admin-mobile-only space-y-2">
            <div class="grid grid-cols-2 gap-2">
                <a href="{{ route('adminsekolah.attendance-monitoring', ['compliance' => 'complete']) }}" class="relative overflow-hidden p-3 rounded-2xl bg-slate-50/80 hover:bg-white border border-slate-200/80 flex items-center justify-between gap-2 active:scale-[0.98] transition-all">
                    <span class="absolute top-0 inset-x-0 h-[3px] bg-[#0B2B25]"></span>
                    <div>
                        <span class="inline-flex items-center gap-1.5 text-[10px] font-extrabold text-slate-700 uppercase tracking-wider">
                            <span class="w-1.5 h-1.5 rounded-full bg-[#0B2B25]"></span>
                            Hadir
                        </span>
                        <span class="block text-[10px] text-slate-500 font-medium mt-0.5">Tepat Waktu</span>
                    </div>
                    <span class="font-space text-2xl font-black text-[#0B2B25] tabular-nums">{{ $attendanceStats['hadir'] }}</span>
                </a>
                <a href="{{ route('adminsekolah.attendance-monitoring') }}" class="relative overflow-hidden p-3 rounded-2xl bg-slate-50/80 hover:bg-white border border-slate-200/80 flex items-center justify-between gap-2 active:scale-[0.98] transition-all">
                    <span class="absolute top-0 inset-x-0 h-[3px] bg-amber-400"></span>
                    <div>
                        <span class="inline-flex items-center gap-1.5 text-[10px] font-extrabold text-slate-700 uppercase tracking-wider">
                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                            Terlambat
                        </span>
                        <span class="block text-[10px] text-slate-500 font-medium mt-0.5">Lewat Batas</span>
                    </div>
                    <span class="font-space text-2xl font-black text-amber-700 tabular-nums">{{ $attendanceStats['terlambat'] }}</span>
                </a>
            </div>
            <div class="grid grid-cols-3 gap-2 text-center">
                <a href="{{ route('adminsekolah.attendance-monitoring', ['compliance' => 'exempt']) }}" class="relative overflow-hidden py-2.5 px-2 rounded-xl bg-slate-50/80 hover:bg-white border border-slate-200/80 active:scale-95 transition-all">
                    <span class="absolute top-0 inset-x-0 h-[3px] bg-sky-500"></span>
                    <span class="font-space text-lg font-black text-sky-700 block leading-none tabular-nums mt-0.5">{{ $attendanceStats['izin'] }}</span>
                    <span class="inline-flex items-center gap-1 text-[9.5px] font-bold text-slate-600 uppercase tracking-wider mt-1">
                        <span class="w-1.5 h-1.5 rounded-full bg-sky-500"></span>
                        Izin
                    </span>
                </a>
                <a href="{{ route('adminsekolah.attendance-monitoring', ['compliance' => 'exempt']) }}" class="relative overflow-hidden py-2.5 px-2 rounded-xl bg-slate-50/80 hover:bg-white border border-slate-200/80 active:scale-95 transition-all">
                    <span class="absolute top-0 inset-x-0 h-[3px] bg-purple-500"></span>
                    <span class="font-space text-lg font-black text-purple-700 block leading-none tabular-nums mt-0.5">{{ $attendanceStats['sakit'] }}</span>
                    <span class="inline-flex items-center gap-1 text-[9.5px] font-bold text-slate-600 uppercase tracking-wider mt-1">
                        <span class="w-1.5 h-1.5 rounded-full bg-purple-500"></span>
                        Sakit
                    </span>
                </a>
                <a href="{{ route('adminsekolah.attendance-monitoring', ['compliance' => 'missing_checkin']) }}" class="relative overflow-hidden py-2.5 px-2 rounded-xl bg-slate-50/80 hover:bg-white border border-slate-200/80 active:scale-95 transition-all">
                    <span class="absolute top-0 inset-x-0 h-[3px] bg-rose-500"></span>
                    <span class="font-space text-lg font-black text-rose-700 block leading-none tabular-nums mt-0.5">{{ $attendanceStats['alfa'] }}</span>
                    <span class="inline-flex items-center gap-1 text-[9.5px] font-bold text-slate-600 uppercase tracking-wider mt-1">
                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                        Alfa
                    </span>
                </a>
            </div>
        </div>

        <!-- Desktop 5-Column Attendance Matrix -->
        <div class="admin-desktop-only">
            <div class="grid grid-cols-5 gap-3.5">
                <a href="{{ route('adminsekolah.attendance-monitoring', ['compliance' => 'complete']) }}" class="group relative overflow-hidden p-3 sm:p-4 rounded-xl sm:rounded-2xl bg-slate-50/80 hover:bg-white border border-slate-200/80 hover:border-[#0B2B25]/35 flex flex-col items-center justify-center text-center hover-lift transition-all">
                    <span class="absolute top-0 inset-x-0 h-[3px] bg-[#0B2B25]"></span>
                    <span class="inline-flex items-center gap-1.5 text-[9px] sm:text-xs font-bold text-slate-700 tracking-wider uppercase mb-1 truncate max-w-full">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#0B2B25] shrink-0"></span>
                        Hadir
                    </span>
                    <span class="font-space text-lg sm:text-3xl font-black text-[#0B2B25] tracking-tight stat-counter tabular-nums" data-target="{{ $attendanceStats['hadir'] }}">{{ $attendanceStats['hadir'] }}</span>
                    <span class="hidden sm:block text-[10px] text-slate-500 font-semibold mt-1">Tepat Waktu</span>
                </a>

                <a href="{{ route('adminsekolah.attendance-monitoring') }}" class="group relative overflow-hidden p-3 sm:p-4 rounded-xl sm:rounded-2xl bg-slate-50/80 hover:bg-white border border-slate-200/80 hover:border-amber-300 flex flex-col items-center justify-center text-center hover-lift transition-all">
                    <span class="absolute top-0 inset-x-0 h-[3px] bg-amber-400"></span>
                    <span class="inline-flex items-center gap-1.5 text-[9px] sm:text-xs font-bold text-slate-700 tracking-wider uppercase mb-1 truncate max-w-full">
                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500 shrink-0"></span>
                        Telat
                    </span>
                    <span class="font-space text-lg sm:text-3xl font-black text-amber-700 tracking-tight stat-counter tabular-nums" data-target="{{ $attendanceStats['terlambat'] }}">{{ $attendanceStats['terlambat'] }}</span>
                    <span class="hidden sm:block text-[10px] text-slate-500 font-semibold mt-1">Lewat Jam Masuk</span>
                </a>

                <a href="{{ route('adminsekolah.attendance-monitoring', ['compliance' => 'exempt']) }}" class="group relative overflow-hidden p-3 sm:p-4 rounded-xl sm:rounded-2xl bg-slate-50/80 hover:bg-white border border-slate-200/80 hover:border-sky-300 flex flex-col items-center justify-center text-center hover-lift transition-all">
                    <span class="absolute top-0 inset-x-0 h-[3px] bg-sky-500"></span>
                    <span class="inline-flex items-center gap-1.5 text-[9px] sm:text-xs font-bold text-slate-700 tracking-wider uppercase mb-1 truncate max-w-full">
                        <span class="w-1.5 h-1.5 rounded-full bg-sky-500 shrink-0"></span>
                        Izin
                    </span>
                    <span class="font-space text-lg sm:text-3xl font-black text-sky-700 tracking-tight stat-counter tabular-nums" data-target="{{ $attendanceStats['izin'] }}">{{ $attendanceStats['izin'] }}</span>
                    <span class="hidden sm:block text-[10px] text-slate-500 font-semibold mt-1">Permohonan Izin</span>
                </a>

                <a href="{{ route('adminsekolah.attendance-monitoring', ['compliance' => 'exempt']) }}" class="group relative overflow-hidden p-3 sm:p-4 rounded-xl sm:rounded-2xl bg-slate-50/80 hover:bg-white border border-slate-200/80 hover:border-purple-300 flex flex-col items-center justify-center text-center hover-lift transition-all">
                    <span class="absolute top-0 inset-x-0 h-[3px] bg-purple-500"></span>
                    <span class="inline-flex items-center gap-1.5 text-[9px] sm:text-xs font-bold text-slate-700 tracking-wider uppercase mb-1 truncate max-w-full">
                        <span class="w-1.5 h-1.5 rounded-full bg-purple-500 shrink-0"></span>
                        Sakit
                    </span>
                    <span class="font-space text-lg sm:text-3xl font-black text-purple-700 tracking-tight stat-counter tabular-nums" data-target="{{ $attendanceStats['sakit'] }}">{{ $attendanceStats['sakit'] }}</span>
                    <span class="hidden sm:block text-[10px] text-slate-500 font-semibold mt-1">Surat Dokter</span>
                </a>

                <a href="{{ route('adminsekolah.attendance-monitoring', ['compliance' => 'missing_checkin']) }}" class="group relative overflow-hidden p-3 sm:p-4 rounded-xl sm:rounded-2xl bg-slate-50/80 hover:bg-white border border-slate-200/80 hover:border-rose-300 flex flex-col items-center justify-center text-center hover-lift transition-all">
                    <span class="absolute top-0 inset-x-0 h-[3px] bg-rose-500"></span>
                    <span class="inline-flex items-center gap-1.5 text-[9px] sm:text-xs font-bold text-slate-700 tracking-wider uppercase mb-1 truncate max-w-full">
                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500 shrink-0"></span>
                        Alfa
                    </span>
                    <span class="font-space text-lg sm:text-3xl font-black text-rose-700 tracking-tight stat-counter tabular-nums" data-target="{{ $attendanceStats['alfa'] }}">{{ $attendanceStats['alfa'] }}</span>
                    <span class="hidden sm:block text-[10px] text-slate-500 font-semibold mt-1">Tanpa Keterangan</span>
                </a>
            </div>
        </div>
    </x-card>

    <!-- Papan Pengumuman Aktif -->
    <x-card 
        title="Pengumuman & Siaran Terkini" 
        subtitle="Siaran informasi aktif yang sedang ditayangkan untuk civitas sekolah"
    >
        <x-slot:headerActions>
            <a href="{{ route('adminsekolah.announcements') }}" class="text-xs font-bold text-indigo-600 hover:text-indigo-700 flex items-center gap-1">
                <span>Kelola Semua</span>
                <svg class="w-3.5 h-3.5 stroke-[2.5]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            </a>
        </x-slot:headerActions>

        @if(isset($recentAnnouncements) && $recentAnnouncements->count() > 0)
            <div class="admin-preview-stack grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4">
                @foreach($recentAnnouncements as $ann)
                    <div class="rounded-2xl border border-slate-200/80 p-3 sm:p-3.5 bg-slate-50/50 hover:bg-white hover:shadow-xs transition-all flex flex-col justify-between">
                        <div>
                            @if($ann->image_path)
                                <div class="w-full h-20 sm:h-24 rounded-xl overflow-hidden mb-2 bg-slate-100 border border-slate-200">
                                    <img src="{{ $ann->image_url }}" alt="{{ $ann->title }}" class="w-full h-full object-cover">
                                </div>
                            @endif
                            <div class="flex items-center justify-between gap-1 mb-1">
                                <x-badge :variant="$ann->category_badge_variant" size="xs">
                                    {{ $ann->category_label }}
                                </x-badge>
                                @if($ann->is_pinned)
                                    <span class="inline-flex items-center gap-1 text-[9px] font-extrabold text-amber-700 bg-amber-50 px-1.5 py-0.5 rounded-full border border-amber-200/80">
                                        Pinned
                                    </span>
                                @endif
                            </div>
                            <h4 class="text-xs font-extrabold text-slate-900 line-clamp-2 leading-snug">{{ $ann->title }}</h4>
                            <p class="text-[11px] text-slate-500 line-clamp-1 sm:line-clamp-2 mt-1 leading-relaxed">{{ Str::limit(strip_tags($ann->content), 70) }}</p>
                        </div>
                        <div class="pt-2 mt-2 border-t border-slate-100 flex items-center justify-between text-[10px] text-slate-400">
                            <span class="truncate font-semibold">{{ $ann->target_role_label }}</span>
                            <span class="shrink-0">{{ $ann->published_at ? $ann->published_at->diffForHumans() : $ann->created_at->diffForHumans() }}</span>
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <div class="py-5 text-center text-slate-400 text-xs">
                Belum ada pengumuman yang diterbitkan. <a href="{{ route('adminsekolah.announcements') }}" class="font-bold text-indigo-600 hover:underline">Buat pengumuman pertama</a>.
            </div>
        @endif
    </x-card>

    <!-- Quick Navigation Shortcuts (Desktop only; Mobile uses Top 4-Tile Strip + Floating Dock + App Sheet) -->
    <div class="admin-desktop-only">
        <h3 class="text-[11px] sm:text-xs font-extrabold uppercase tracking-wider text-slate-400 mb-2.5 sm:mb-3 px-1">Navigasi Operasional Cepat</h3>
        <div class="grid grid-cols-2 md:grid-cols-3 gap-2.5 sm:gap-4">
            
            <a href="{{ route('adminsekolah.students') }}" class="p-3.5 sm:p-5 rounded-2xl bg-white border border-slate-200/80 shadow-xs hover:border-[#0B2B25]/35 hover:shadow-md transition-all group flex flex-col sm:flex-row items-start gap-2.5 sm:space-x-3.5">
                <div class="w-9 h-9 sm:w-11 sm:h-11 rounded-xl bg-[#0B2B25]/8 border border-[#0B2B25]/15 text-[#0B2B25] flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-4.5 h-4.5 sm:w-5 sm:h-5 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/>
                    </svg>
                </div>
                <div class="min-w-0">
                    <span class="text-xs sm:text-sm font-bold text-slate-800 group-hover:text-[#0B2B25] transition-colors block">Kelola Siswa & Impor</span>
                    <span class="hidden sm:block text-xs text-slate-500 mt-0.5 leading-relaxed">Tambah siswa baru atau impor massal via file Excel/CSV sesuai template resmi.</span>
                </div>
            </a>

            <a href="{{ route('adminsekolah.companies') }}" class="p-3.5 sm:p-5 rounded-2xl bg-white border border-slate-200/80 shadow-xs hover:border-[#0B2B25]/35 hover:shadow-md transition-all group flex flex-col sm:flex-row items-start gap-2.5 sm:space-x-3.5">
                <div class="w-9 h-9 sm:w-11 sm:h-11 rounded-xl bg-[#DDF3EC] border border-[#0F7A66]/20 text-[#0B5E4E] flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-4.5 h-4.5 sm:w-5 sm:h-5 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                    </svg>
                </div>
                <div class="min-w-0">
                    <span class="text-xs sm:text-sm font-bold text-slate-800 group-hover:text-[#0B5E4E] transition-colors block">Mitra DU/DI & GPS</span>
                    <span class="hidden sm:block text-xs text-slate-500 mt-0.5 leading-relaxed">Kelola data mitra industri rekanan, atur koordinat GPS kantor dan radius toleransi presensi.</span>
                </div>
            </a>

            <a href="{{ route('adminsekolah.plotting') }}" class="col-span-2 md:col-span-1 p-3.5 sm:p-5 rounded-2xl bg-white border border-slate-200/80 shadow-xs hover:border-[#0B2B25]/35 hover:shadow-md transition-all group flex flex-row items-center sm:items-start gap-3 sm:space-x-3.5">
                <div class="w-9 h-9 sm:w-11 sm:h-11 rounded-xl bg-amber-50 border border-amber-200/70 text-amber-700 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                    <svg class="w-4.5 h-4.5 sm:w-5 sm:h-5 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/>
                    </svg>
                </div>
                <div class="min-w-0">
                    <span class="text-xs sm:text-sm font-bold text-slate-800 group-hover:text-[#0B2B25] transition-colors block">Plotting Penugasan PKL</span>
                    <span class="hidden sm:block text-xs text-slate-500 mt-0.5 leading-relaxed">Petakan siswa ke perusahaan rekanan dan tugaskan guru pembimbing sekolah terkait.</span>
                </div>
            </a>

        </div>
    </div>

    <!-- Aktivasi Notifikasi Push Web (Pesan Siswa & Kendala Real-Time) -->
    <x-pwa-install-card
        cardId="admin-pwa-card"
        :title="'Notifikasi Real-Time ' . ($systemName ?? 'VokaTrack') . ' Admin'"
        subtitle="Aktifkan notifikasi perangkat agar pesan baru dari siswa PKL dan laporan kendala langsung muncul di layar Anda."
        feature1="Peringatan pesan siswa masuk"
        feature2="Notifikasi kendala & monitoring"
        pushDescription="Pesan baru dari siswa PKL dan laporan kendala akan muncul langsung di browser maupun layar HP Anda."
        containerClass="mt-0"
    />

</div>

@push('scripts')
<script>
    function updateDashboardClock() {
        const clockElem = document.getElementById('banner-live-clock');
        const dateElem = document.getElementById('banner-live-date');
        if (!clockElem) return;

        const now = new Date();
        const hours = String(now.getHours()).padStart(2, '0');
        const minutes = String(now.getMinutes()).padStart(2, '0');
        const seconds = String(now.getSeconds()).padStart(2, '0');
        clockElem.textContent = `${hours}:${minutes}:${seconds} WIB`;

        if (dateElem) {
            const days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
            const months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
            const dayName = days[now.getDay()];
            const dateNum = now.getDate();
            const monthName = months[now.getMonth()];
            const year = now.getFullYear();
            dateElem.textContent = `${dayName}, ${dateNum} ${monthName} ${year}`;
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        updateDashboardClock();
        setInterval(updateDashboardClock, 1000);
    });
</script>
@endpush
@endsection
