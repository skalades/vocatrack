@extends('layouts.app')

@section('title', 'Dashboard Eksekutif PKL — VokaTrack')
@section('hide_header', true)

@section('content')
@php
    $maxTrendTotal = max(1, (int) ($weeklyTrend->max('total') ?? 1));
@endphp
<div class="w-full space-y-6 pb-6">

    <h1 class="sr-only">Dashboard Eksekutif PKL</h1>

    {{-- Executive Hero Banner + Live Today's Pulse --}}
    <div data-reveal data-spotlight class="vt-hero relative overflow-hidden bg-[#0B2B25] rounded-[28px] p-5 sm:p-7 text-white shadow-xl shadow-[#0B2B25]/20">
        <x-theme.hero-backdrop variant="desktop-hero" />
        <div class="absolute -left-16 -bottom-24 w-72 h-72 rounded-full bg-[#C6F26B]/10 blur-3xl pointer-events-none"></div>

        <div class="relative space-y-5">
            {{-- Top Banner Meta: Badge + School + Live Date & Time --}}
            <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-white/10">
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-[#C6F26B] text-[#0B2B25] uppercase tracking-wider">
                        KEPALA SEKOLAH
                    </span>
                    <span class="text-xs text-white/30">&bull;</span>
                    <span class="text-xs font-semibold text-[#A9C2B9] truncate">{{ auth()->user()->school->name ?? 'SMK Terpadu' }}</span>
                </div>

                <div class="inline-flex items-center gap-2.5 px-3.5 py-1.5 rounded-2xl bg-white/[0.06] border border-white/10 text-xs text-white/80">
                    <div class="flex items-center gap-1.5 font-semibold text-slate-200">
                        <svg class="w-3.5 h-3.5 text-[#C6F26B] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        <span id="banner-live-date">{{ \Carbon\Carbon::now()->isoFormat('dddd, D MMMM Y') }}</span>
                    </div>
                    <span class="text-white/30">&bull;</span>
                    <div class="flex items-center gap-1.5 font-mono font-bold text-[#C6F26B]">
                        <svg class="w-3.5 h-3.5 text-[#C6F26B] shrink-0 animate-pulse" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span id="banner-live-clock">{{ \Carbon\Carbon::now()->format('H:i:s') }} WIB</span>
                    </div>
                </div>
            </div>

            {{-- Greeting & Quick Action Buttons --}}
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div class="flex items-center gap-3.5 min-w-0">
                    <x-school-logo-badge size="md" :only-when-logo="true" />
                    <div class="space-y-1.5 min-w-0">
                        <h2 class="font-display text-2xl sm:text-[28px] font-bold tracking-tight leading-tight text-white">
                            Halo, {{ auth()->user()->name }}
                        </h2>
                        <p class="text-xs sm:text-sm text-[#A9C2B9] font-medium max-w-2xl leading-relaxed">
                            Pantau performa PKL seluruh jurusan secara langsung, deteksi siswa berisiko sejak dini, dan telusuri profil lengkap hingga foto absensi serta jurnal setiap siswa.
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <a href="{{ route('kepsek.students') }}"
                       class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-[#C6F26B] hover:bg-[#b8e858] text-[#0B2B25] font-extrabold text-xs shadow-md transition-colors">
                        <svg class="w-4 h-4 stroke-[2.2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        <span>Direktori Siswa</span>
                    </a>
                    <a href="{{ route('kepsek.rekap') }}"
                       class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-white/10 hover:bg-white/15 border border-white/15 text-white font-bold text-xs transition-colors">
                        <svg class="w-4 h-4 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                        <span>Rekap Matriks</span>
                    </a>
                    <a href="{{ route('kepsek.map') }}"
                       class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-white/10 hover:bg-white/15 border border-white/15 text-white font-bold text-xs transition-colors">
                        <svg class="w-4 h-4 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/></svg>
                        <span>Peta Sebaran</span>
                    </a>
                </div>
            </div>

            {{-- Real-Time Today's Pulse Strip --}}
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2.5 pt-2">
                <a href="{{ route('kepsek.students', ['status' => 'active']) }}" class="rounded-2xl bg-white/[0.07] hover:bg-white/[0.11] border border-white/10 p-3 transition-colors block">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-[#A9C2B9] block">Hadir Hari Ini</span>
                    <div class="flex items-baseline gap-1.5 mt-1">
                        <span class="text-xl font-black text-[#C6F26B] font-mono">{{ $todayStats['present'] }}</span>
                        <span class="text-[11px] text-white/60 font-mono">/ {{ $todayStats['active_pkl'] }}</span>
                    </div>
                    <span class="text-[10px] text-white/70 block mt-0.5">{{ $todayStats['rate'] }}% siswa aktif</span>
                </a>

                <div class="rounded-2xl bg-white/[0.07] border border-white/10 p-3">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-[#A9C2B9] block">Terlambat</span>
                    <span class="text-xl font-black text-amber-300 font-mono block mt-1">{{ $todayStats['terlambat'] }}</span>
                    <span class="text-[10px] text-white/60 block mt-0.5">{{ $todayStats['hadir'] }} tepat waktu</span>
                </div>

                <div class="rounded-2xl bg-white/[0.07] border border-white/10 p-3">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-[#A9C2B9] block">Izin / Sakit</span>
                    <span class="text-xl font-black text-sky-300 font-mono block mt-1">{{ $todayStats['izin_sakit'] }}</span>
                    <span class="text-[10px] text-white/60 block mt-0.5">{{ $todayStats['dinas'] }} dinas/WFH</span>
                </div>

                <a href="{{ route('kepsek.students', ['risk' => 'missing_today']) }}" class="rounded-2xl bg-white/[0.07] hover:bg-white/[0.11] border border-white/10 p-3 transition-colors block">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-[#A9C2B9] block">Belum Absen / Alfa</span>
                    <span class="text-xl font-black {{ ($todayStats['unrecorded'] + $todayStats['alfa']) > 0 ? 'text-rose-300' : 'text-emerald-300' }} font-mono block mt-1">
                        {{ $todayStats['unrecorded'] + $todayStats['alfa'] }}
                    </span>
                    <span class="text-[10px] text-white/60 block mt-0.5">{{ $todayStats['alfa'] }} alfa tercatat</span>
                </a>

                <div class="rounded-2xl bg-white/[0.07] border border-white/10 p-3">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-[#A9C2B9] block">Jurnal Hari Ini</span>
                    <span class="text-xl font-black text-white font-mono block mt-1">{{ $todayStats['journals_today'] }}</span>
                    <span class="text-[10px] text-white/60 block mt-0.5">{{ $pendingJournals }} tunggu verifikasi</span>
                </div>

                <a href="{{ route('kepsek.students', ['risk' => 'has_incident']) }}" class="rounded-2xl {{ $openIncidentsCount > 0 ? 'bg-rose-500/20 border-rose-400/40' : 'bg-white/[0.07] border-white/10' }} hover:bg-white/[0.12] border p-3 transition-colors block">
                    <span class="text-[10px] font-bold uppercase tracking-wider {{ $openIncidentsCount > 0 ? 'text-rose-200' : 'text-[#A9C2B9]' }} block">Kendala / SOS Aktif</span>
                    <span class="text-xl font-black {{ $openIncidentsCount > 0 ? 'text-rose-200' : 'text-emerald-300' }} font-mono block mt-1">{{ $openIncidentsCount }}</span>
                    <span class="text-[10px] text-white/70 block mt-0.5">{{ $openIncidentsCount > 0 ? 'Perlu perhatian' : 'Semua terkendali' }}</span>
                </a>
            </div>
        </div>
    </div>

    {{-- Executive Filter Bar (Jurusan & Periode) --}}
    <form method="GET" action="{{ route('kepsek.dashboard') }}" class="bg-white rounded-2xl border border-slate-200/80 p-3.5 sm:px-5 shadow-2xs flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2 text-xs font-extrabold text-slate-800">
            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
            <span>Filter Cakupan Analitik</span>
        </div>
        <div class="flex flex-wrap items-center gap-2.5 flex-1 sm:flex-none justify-end">
            <select name="major_id" onchange="this.form.submit()"
                    class="text-xs font-semibold px-3.5 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 focus:bg-white focus:outline-none focus:border-emerald-600 cursor-pointer">
                <option value="all" {{ !$selectedMajorId ? 'selected' : '' }}>Semua Kompetensi Keahlian</option>
                @foreach($allMajors as $m)
                    <option value="{{ $m->id }}" {{ $selectedMajorId === $m->id ? 'selected' : '' }}>
                        {{ $m->code }} — {{ $m->name }}
                    </option>
                @endforeach
            </select>

            @if($periods->isNotEmpty())
                <select name="period_id" onchange="this.form.submit()"
                        class="text-xs font-semibold px-3.5 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 focus:bg-white focus:outline-none focus:border-emerald-600 cursor-pointer">
                    <option value="all" {{ !$selectedPeriodId ? 'selected' : '' }}>Semua Periode PKL</option>
                    @foreach($periods as $p)
                        <option value="{{ $p->id }}" {{ $selectedPeriodId === $p->id ? 'selected' : '' }}>
                            {{ $p->name }} {{ $p->is_active ? '(Aktif)' : '' }}
                        </option>
                    @endforeach
                </select>
            @endif

            @if($selectedMajorId || $selectedPeriodId)
                <a href="{{ route('kepsek.dashboard') }}" class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-bold transition-colors">
                    Reset
                </a>
            @endif
        </div>
    </form>

    {{-- Executive KPI Cards (Clickable Drill-Down) --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <a href="{{ route('kepsek.students', array_filter(['major_id' => $selectedMajorId, 'status' => 'active'])) }}" class="block group">
            <x-stat-card
                title="Siswa Aktif PKL"
                :value="$totalActivePkl"
                :subtitle="'Dari total ' . $totalStudents . ' siswa terdaftar'"
                color="indigo"
            >
                <x-slot:icon>
                    <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/>
                    </svg>
                </x-slot:icon>
            </x-stat-card>
        </a>

        <a href="{{ route('kepsek.map') }}" class="block group">
            <x-stat-card
                title="Mitra Industri DU/DI"
                :value="$totalCompanies"
                :subtitle="$activeCompaniesCount . ' perusahaan sedang menampung siswa'"
                color="blue"
            >
                <x-slot:icon>
                    <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                    </svg>
                </x-slot:icon>
            </x-stat-card>
        </a>

        <a href="{{ route('kepsek.rekap') }}" class="block group">
            <x-stat-card
                title="Tingkat Kehadiran"
                :value="$attendanceRate . '%'"
                subtitle="Kedisiplinan presensi kumulatif"
                color="emerald"
            >
                <x-slot:icon>
                    <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/>
                    </svg>
                </x-slot:icon>
            </x-stat-card>
        </a>

        <a href="{{ route('kepsek.students', array_filter(['major_id' => $selectedMajorId])) }}" class="block group">
            <x-stat-card
                title="Jurnal Terverifikasi"
                :value="$journalApprovalRate . '%'"
                :subtitle="$approvedJournals . '/' . $totalJournals . ' jurnal' . ($averageFinalScore !== null ? ' • Rerata Nilai ' . $averageFinalScore : '')"
                color="purple"
            >
                <x-slot:icon>
                    <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/>
                    </svg>
                </x-slot:icon>
            </x-stat-card>
        </a>
    </div>

    {{-- Row 2: 7-Day Visual Attendance Trend & Clickable Students At Risk --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        {{-- Tren Kehadiran 7 Hari Terakhir --}}
        <div class="lg:col-span-2">
            <x-card
                title="Tren Kehadiran 7 Hari Terakhir"
                subtitle="Proporsi harian hadir, terlambat, izin/sakit, dan alfa siswa PKL"
            >
                {{-- Vertical Bar Overview --}}
                <div class="grid grid-cols-7 gap-2 items-end h-36 pt-3 pb-2 px-1 bg-slate-50/70 rounded-2xl border border-slate-100 mb-4">
                    @foreach($weeklyTrend as $day)
                        @php
                            $barHeightPct = $day['total'] > 0 ? max(14, round(($day['total'] / $maxTrendTotal) * 100)) : 6;
                            $hShare = $day['total'] > 0 ? round(($day['hadir'] / $day['total']) * 100) : 0;
                            $iShare = $day['total'] > 0 ? round(($day['izin'] / $day['total']) * 100) : 0;
                            $aShare = $day['total'] > 0 ? max(0, 100 - $hShare - $iShare) : 0;
                        @endphp
                        <div class="flex flex-col items-center justify-end h-full gap-1.5 group"
                             title="{{ $day['date'] }}: {{ $day['hadir'] }} Hadir, {{ $day['izin'] }} Izin/Sakit, {{ $day['alfa'] }} Alfa">
                            <span class="text-[10px] font-mono font-extrabold text-slate-600">{{ $day['total'] > 0 ? $day['rate'] . '%' : '—' }}</span>
                            <div class="w-full max-w-[34px] rounded-t-xl overflow-hidden bg-slate-200/70 flex flex-col justify-end transition-all group-hover:scale-x-105"
                                 style="height: {{ $barHeightPct }}%">
                                @if($day['total'] > 0)
                                    @if($aShare > 0)
                                        <div style="height: {{ $aShare }}%" class="w-full bg-rose-500"></div>
                                    @endif
                                    @if($iShare > 0)
                                        <div style="height: {{ $iShare }}%" class="w-full bg-amber-400"></div>
                                    @endif
                                    @if($hShare > 0)
                                        <div style="height: {{ $hShare }}%" class="w-full bg-emerald-500"></div>
                                    @endif
                                @endif
                            </div>
                            <span class="text-[10px] font-bold text-slate-500 truncate">{{ $day['day_short'] }}</span>
                        </div>
                    @endforeach
                </div>

                {{-- Detailed Daily Breakdown Bars --}}
                <div class="space-y-2.5">
                    @foreach($weeklyTrend as $day)
                        @php
                            $total = max(1, $day['total']);
                            $pctHadir = round(($day['hadir'] / $total) * 100);
                            $pctIzin = round(($day['izin'] / $total) * 100);
                            $pctAlfa = round(($day['alfa'] / $total) * 100);
                        @endphp
                        <div>
                            <div class="flex items-center justify-between text-xs font-semibold mb-1">
                                <span class="text-slate-700 w-24 shrink-0 font-medium">{{ $day['date'] }}</span>
                                <div class="flex items-center gap-2.5 text-[11px] font-mono">
                                    <span class="text-emerald-700 font-bold">{{ $day['hadir'] }} Hadir</span>
                                    @if($day['terlambat'] > 0)
                                        <span class="text-amber-600">({{ $day['terlambat'] }} Telat)</span>
                                    @endif
                                    @if($day['izin'] > 0)
                                        <span class="text-sky-700">{{ $day['izin'] }} Izin/Sakit</span>
                                    @endif
                                    @if($day['alfa'] > 0)
                                        <span class="text-rose-700 font-bold">{{ $day['alfa'] }} Alfa</span>
                                    @endif
                                    <span class="text-slate-400">({{ $day['total'] }})</span>
                                </div>
                            </div>
                            <div class="h-1.5 w-full bg-slate-100 rounded-full overflow-hidden flex">
                                <div style="width: {{ $pctHadir }}%" class="bg-emerald-500"></div>
                                <div style="width: {{ $pctIzin }}%" class="bg-amber-400"></div>
                                <div style="width: {{ $pctAlfa }}%" class="bg-rose-500"></div>
                            </div>
                        </div>
                    @endforeach

                    <div class="pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-500">
                        <a href="{{ route('kepsek.rekap') }}" class="font-bold text-emerald-700 hover:underline">Buka Matriks Bulanan &rarr;</a>
                        <div class="flex items-center gap-4">
                            <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span> Hadir/Terlambat</span>
                            <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-amber-400"></span> Izin/Sakit/Dinas</span>
                            <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-rose-500"></span> Alfa</span>
                        </div>
                    </div>
                </div>
            </x-card>
        </div>

        {{-- Siswa Butuh Perhatian (Clickable to Student 360° Detail) --}}
        <div>
            <x-card
                title="Siswa Butuh Perhatian"
                subtitle="Klik nama siswa untuk memeriksa histori, foto absensi & jurnal"
            >
                @if(isset($studentsAtRisk) && $studentsAtRisk->isNotEmpty())
                    <div class="divide-y divide-slate-100">
                        @foreach($studentsAtRisk as $spkl)
                            <a href="{{ route('kepsek.students.show', $spkl->student_id) }}"
                               class="py-2.5 first:pt-0 last:pb-0 flex items-center justify-between gap-2 text-xs hover:bg-slate-50 -mx-2 px-2 rounded-xl transition-colors group">
                                <div class="min-w-0">
                                    <span class="font-bold text-slate-900 group-hover:text-emerald-700 block truncate">
                                        {{ $spkl->student->user?->name ?? 'Siswa' }}
                                    </span>
                                    <span class="text-[11px] text-slate-500 truncate block">
                                        {{ $spkl->student->class?->name ?? '-' }} &bull; {{ $spkl->company->name ?? 'DU/DI' }}
                                    </span>
                                </div>
                                <div class="text-right shrink-0 flex items-center gap-1.5">
                                    @if(($spkl->late_count ?? 0) > 0)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                            {{ $spkl->late_count }} Telat
                                        </span>
                                    @endif
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                        {{ $spkl->alfa_count }} Alfa
                                    </span>
                                </div>
                            </a>
                        @endforeach
                    </div>

                    <div class="mt-3 pt-2.5 border-t border-slate-100">
                        <a href="{{ route('kepsek.students', ['risk' => 'alfa']) }}" class="text-xs font-bold text-rose-700 hover:underline inline-flex items-center gap-1">
                            <span>Lihat Semua Siswa Berisiko</span>
                            <span>&rarr;</span>
                        </a>
                    </div>
                @else
                    <div class="text-center py-6 text-slate-400">
                        <svg class="w-8 h-8 mx-auto mb-2 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <p class="text-xs font-semibold text-slate-700">Disiplin Presensi Terjaga</p>
                        <p class="text-[11px] text-slate-400 mt-0.5">Tidak ada siswa aktif dengan catatan alfa.</p>
                    </div>
                @endif

                <div class="mt-4 pt-3 border-t border-slate-100 space-y-1.5">
                    <div class="flex items-center justify-between text-xs text-slate-600">
                        <span class="font-medium">Kunjungan Supervisi Guru:</span>
                        <span class="font-bold text-slate-900">{{ $supervisionThisMonth }} bulan ini ({{ $supervisionCount }} total)</span>
                    </div>
                    <div class="flex items-center justify-between text-xs text-slate-600">
                        <span class="font-medium">Progres Penilaian Akhir:</span>
                        <span class="font-bold text-slate-900">{{ $gradedCount }} siswa dinilai</span>
                    </div>
                </div>
            </x-card>
        </div>

    </div>

    {{-- Row 3: Perbandingan Performa Per Kompetensi Keahlian (Jurusan) --}}
    <x-card
        title="Perbandingan Performa Per Kompetensi Keahlian"
        subtitle="Ringkasan jumlah siswa aktif, persentase kehadiran, kelengkapan jurnal, dan rata-rata nilai antar jurusan"
        noPadding
    >
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs border-collapse">
                <thead class="bg-slate-50/80 text-slate-500 border-b border-slate-200/80 font-extrabold uppercase text-[10px] tracking-wider">
                    <tr>
                        <th class="py-3 px-5">Kompetensi Keahlian</th>
                        <th class="py-3 px-4 text-center">Rombel</th>
                        <th class="py-3 px-4 text-center">Siswa Aktif PKL</th>
                        <th class="py-3 px-4 min-w-[160px]">Tingkat Kehadiran</th>
                        <th class="py-3 px-4 min-w-[150px]">Jurnal Disetujui</th>
                        <th class="py-3 px-4 text-center">Catatan Alfa</th>
                        <th class="py-3 px-4 text-center">Rerata Nilai</th>
                        <th class="py-3 px-5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700 font-medium">
                    @forelse($majorAnalytics as $row)
                        @php
                            $m = $row['major'];
                            $attRate = $row['attendance_rate'];
                            $jRate = $row['journal_rate'];
                        @endphp
                        <tr class="hover:bg-slate-50/70 transition-colors">
                            <td class="py-3.5 px-5">
                                <div class="flex items-center gap-3">
                                    <div class="w-9 h-9 rounded-xl bg-[#0B2B25] text-[#C6F26B] font-extrabold text-[11px] flex items-center justify-center shrink-0">
                                        {{ $m->code }}
                                    </div>
                                    <div class="min-w-0">
                                        <span class="font-bold text-slate-900 block">{{ $m->name }}</span>
                                        <span class="text-[10.5px] text-slate-400">{{ $row['students_count'] }} total peserta didik</span>
                                    </div>
                                </div>
                            </td>
                            <td class="py-3.5 px-4 text-center font-mono font-bold text-slate-700">
                                {{ $row['classes_count'] }}
                            </td>
                            <td class="py-3.5 px-4 text-center">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200 font-mono">
                                    {{ $row['active_pkl_count'] }}
                                </span>
                            </td>
                            <td class="py-3.5 px-4">
                                @if($attRate !== null)
                                    <div class="flex items-center gap-2">
                                        <div class="flex-1 h-2 bg-slate-100 rounded-full overflow-hidden">
                                            <div class="h-full rounded-full {{ $attRate >= 85 ? 'bg-emerald-500' : ($attRate >= 70 ? 'bg-amber-400' : 'bg-rose-500') }}"
                                                 style="width: {{ min(100, $attRate) }}%"></div>
                                        </div>
                                        <span class="font-mono font-extrabold text-slate-800 w-11 text-right">{{ $attRate }}%</span>
                                    </div>
                                @else
                                    <span class="text-slate-400 text-[11px]">Belum ada data</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4">
                                @if($jRate !== null)
                                    <div class="flex items-center gap-2">
                                        <div class="flex-1 h-2 bg-slate-100 rounded-full overflow-hidden">
                                            <div class="h-full rounded-full bg-indigo-500" style="width: {{ min(100, $jRate) }}%"></div>
                                        </div>
                                        <span class="font-mono font-extrabold text-slate-800 w-11 text-right">{{ $jRate }}%</span>
                                    </div>
                                @else
                                    <span class="text-slate-400 text-[11px]">Belum ada jurnal</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-center">
                                @if($row['alfa_count'] > 0)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-extrabold bg-rose-50 text-rose-700 border border-rose-200 font-mono">
                                        {{ $row['alfa_count'] }}
                                    </span>
                                @else
                                    <span class="text-emerald-600 font-bold font-mono">0</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-center font-mono font-extrabold text-slate-900">
                                {{ $row['avg_score'] !== null ? number_format($row['avg_score'], 1) : '—' }}
                            </td>
                            <td class="py-3.5 px-5 text-right whitespace-nowrap">
                                <a href="{{ route('kepsek.students', ['major_id' => $m->id]) }}"
                                   class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-[#0B2B25] text-slate-700 hover:text-[#C6F26B] text-[11px] font-bold transition-colors">
                                    <span>Pantau Siswa</span>
                                    <span>&rarr;</span>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-10 text-center text-slate-400 text-xs">Belum ada kompetensi keahlian terdaftar.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-card>

    {{-- Row 4: Top Mitra DU/DI & Laporan Kendala/SOS Terbaru --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

        {{-- Mitra DU/DI Rekanan Utama --}}
        <x-card
            title="Mitra Industri DU/DI Utama"
            subtitle="Perusahaan rekanan dengan penempatan siswa PKL terbanyak"
        >
            @if($topCompanies->isNotEmpty())
                <div class="divide-y divide-slate-100">
                    @foreach($topCompanies as $comp)
                        @php
                            $sharePct = $totalActivePkl > 0 ? round(($comp->active_students_count / $totalActivePkl) * 100) : 0;
                        @endphp
                        <a href="{{ route('kepsek.students', ['company_id' => $comp->id]) }}"
                           class="py-3 first:pt-0 last:pb-0 flex items-center justify-between gap-3 hover:bg-slate-50 -mx-2 px-2 rounded-xl transition-colors group">
                            <div class="min-w-0 flex-1 space-y-1">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-bold text-xs text-slate-900 group-hover:text-emerald-700 truncate">{{ $comp->name }}</span>
                                    <span class="text-[11px] font-extrabold font-mono text-emerald-700 shrink-0">{{ $comp->active_students_count }} siswa</span>
                                </div>
                                <div class="h-1.5 w-full bg-slate-100 rounded-full overflow-hidden">
                                    <div class="h-full bg-[#0B2B25] rounded-full" style="width: {{ max(4, $sharePct) }}%"></div>
                                </div>
                                <span class="text-[10.5px] text-slate-400 block truncate">
                                    {{ $comp->contact_person ? 'PIC: ' . $comp->contact_person : '' }}{{ $comp->address ? ' • ' . $comp->address : '' }}
                                </span>
                            </div>
                        </a>
                    @endforeach
                </div>
            @else
                <p class="text-xs text-slate-400 text-center py-6">Belum ada data perusahaan mitra DU/DI.</p>
            @endif
        </x-card>

        {{-- Laporan Kendala & SOS Terbaru --}}
        <x-card
            title="Laporan Kendala & SOS Siswa"
            subtitle="Pantauan langsung insiden lapangan beserta akses ke profil siswa terkait"
        >
            @if($recentIncidents->isNotEmpty())
                <div class="divide-y divide-slate-100">
                    @foreach($recentIncidents as $inc)
                        @php
                            $incStudent = $inc->studentPkl?->student;
                        @endphp
                        <div class="py-3 first:pt-0 last:pb-0 flex items-start justify-between gap-3 text-xs">
                            <div class="min-w-0 space-y-0.5">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    @if($incStudent)
                                        <a href="{{ route('kepsek.students.show', ['student' => $incStudent->id, 'tab' => 'lainnya']) }}"
                                           class="font-bold text-slate-900 hover:text-emerald-700 hover:underline truncate">
                                            {{ $incStudent->user?->name ?? 'Siswa' }}
                                        </a>
                                    @else
                                        <span class="font-bold text-slate-900">Siswa</span>
                                    @endif
                                    <span class="px-1.5 py-0.5 rounded-full text-[9.5px] font-extrabold uppercase {{ in_array($inc->urgency, ['darurat', 'high', 'critical'], true) ? 'bg-rose-600 text-white' : 'bg-amber-100 text-amber-800' }}">
                                        {{ $inc->urgency ?? 'Normal' }}
                                    </span>
                                </div>
                                <p class="font-semibold text-slate-700 truncate">{{ $inc->subject }}</p>
                                <p class="text-[10.5px] text-slate-400 truncate">
                                    {{ $inc->studentPkl?->company?->name ?? '-' }} &bull; {{ $inc->created_at?->diffForHumans() }}
                                </p>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border shrink-0 {{ $inc->status === 'resolved' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200' }}">
                                {{ $inc->status === 'resolved' ? 'Selesai' : 'Aktif' }}
                            </span>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="text-center py-6 text-slate-400">
                    <svg class="w-8 h-8 mx-auto mb-2 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <p class="text-xs font-semibold text-slate-700">Tidak Ada Insiden Lapangan</p>
                    <p class="text-[11px] text-slate-400 mt-0.5">Pelaksanaan PKL berjalan aman tanpa laporan kendala atau SOS.</p>
                </div>
            @endif
        </x-card>

    </div>

    {{-- Pengumuman Terbaru --}}
    <x-recent-announcements-card
        :announcements="$recentAnnouncements ?? collect()"
        :view-all-url="route('kepsek.announcements')"
        subtitle="Informasi resmi yang ditujukan kepada pimpinan sekolah"
        empty-message="Belum ada pengumuman aktif."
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
            dateElem.textContent = `${days[now.getDay()]}, ${now.getDate()} ${months[now.getMonth()]} ${now.getFullYear()}`;
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        updateDashboardClock();
        setInterval(updateDashboardClock, 1000);
    });
</script>
@endpush
<x-announcement-detail-modal />
@endsection
