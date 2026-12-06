@extends('layouts.student-mobile', ['title' => 'Leaderboard & Rekan DU/DI — VokaTrack Siswa'])

@section('content')
@php
    $companyName = $spkl?->company?->name ?? 'Perusahaan PKL';
    $summary = $todayPeers['summary'] ?? ['total' => 0, 'checked_in' => 0, 'checked_out' => 0, 'journal_filled' => 0, 'missing_checkin' => 0, 'missing_checkout' => 0, 'missing_journal' => 0, 'is_company_day_off' => false, 'company_day_off_reason' => null];
    $peers = $todayPeers['peers'] ?? collect();
    $entries = $leaderboard['entries'] ?? collect();
    $topThree = $leaderboard['top_three'] ?? collect();
    $myEntry = $leaderboard['my_entry'] ?? null;
    $nextEntry = $leaderboard['next_entry'] ?? null;
    $totalParticipants = $leaderboard['total_participants'] ?? 0;
    $periodLabel = $leaderboard['period_label'] ?? \Carbon\Carbon::today()->isoFormat('MMMM Y');
    $hasAnyPoints = (bool) ($leaderboard['has_any_points'] ?? false);
    $needsAttentionCount = $peers->filter(fn ($p) => !$p->is_me && ($p->needs_checkin_reminder || $p->needs_checkout_reminder || $p->needs_journal_reminder))->count();
    $isCompanyDayOff = (bool) ($summary['is_company_day_off'] ?? false);
@endphp

<div class="relative w-full flex flex-col font-sans pb-8">
    <!-- Hero Header -->
    <header class="relative px-4 pt-4 pb-6 bg-[#0B2B25] text-white rounded-b-[30px] overflow-hidden shadow-sm">
        <svg viewBox="0 0 390 240" preserveAspectRatio="xMaxYMin slice" aria-hidden="true" class="hdr-rings absolute inset-0 w-full h-full pointer-events-none opacity-60">
            <g class="hdr-ring-group hdr-ring-group--a" style="transform-origin:340px 30px">
                <circle cx="340" cy="30" r="55" fill="none" stroke="#1C4A3E" stroke-width="2"/>
                <circle cx="340" cy="30" r="95" fill="none" stroke="#1C4A3E" stroke-width="2" stroke-dasharray="5 9"/>
            </g>
        </svg>

        <div class="relative space-y-4">
            <!-- Top Row -->
            <div class="flex items-center justify-between gap-2.5">
                <div class="flex items-center gap-2.5 min-w-0">
                    <a href="{{ route('student.home') }}" aria-label="Kembali ke Beranda"
                       class="w-9 h-9 rounded-full bg-white/10 hover:bg-white/20 flex items-center justify-center text-white shrink-0 transition-colors">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M19 12H5M12 19l-7-7 7-7"/>
                        </svg>
                    </a>
                    <div class="min-w-0">
                        <span class="text-[10px] font-extrabold text-[#C6F26B] uppercase tracking-[0.12em] block leading-none">Komunitas PKL</span>
                        <h1 class="text-[16px] font-space font-bold text-white leading-tight truncate mt-0.5">Leaderboard & Rekan</h1>
                        <p class="text-[11px] text-[#A9C2B9] font-medium truncate">{{ $companyName }}</p>
                    </div>
                </div>

                <button type="button" onclick="togglePointsRuleBox()" aria-label="Aturan poin leaderboard"
                        class="shrink-0 inline-flex items-center gap-1 px-2.5 py-1.5 rounded-full bg-white/10 hover:bg-white/20 border border-white/15 text-[10.5px] font-bold text-[#C6F26B] transition-colors cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span>Poin</span>
                </button>
            </div>

            @if($spkl)
                <!-- Live Strip Status Perusahaan Hari Ini -->
                <div class="grid grid-cols-3 gap-2">
                    <button type="button" onclick="switchLeaderboardTab('rekan')" class="text-left rounded-2xl bg-white/[0.08] hover:bg-white/[0.13] border border-white/10 px-3 py-2.5 transition-colors cursor-pointer">
                        <span class="text-[10px] font-bold text-[#A9C2B9] block">Masuk Hari Ini</span>
                        <span class="font-space text-lg font-bold text-white tabular-nums leading-tight mt-0.5 block">
                            {{ $summary['checked_in'] }}<span class="text-xs font-sans font-medium text-[#A9C2B9]">/{{ $summary['total'] }}</span>
                        </span>
                    </button>
                    <button type="button" onclick="switchLeaderboardTab('rekan')" class="text-left rounded-2xl bg-white/[0.08] hover:bg-white/[0.13] border border-white/10 px-3 py-2.5 transition-colors cursor-pointer">
                        <span class="text-[10px] font-bold text-[#A9C2B9] block">Pulang Hari Ini</span>
                        <span class="font-space text-lg font-bold text-white tabular-nums leading-tight mt-0.5 block">
                            {{ $summary['checked_out'] }}<span class="text-xs font-sans font-medium text-[#A9C2B9]">/{{ $summary['total'] }}</span>
                        </span>
                    </button>
                    <button type="button" onclick="switchLeaderboardTab('rekan')" class="text-left rounded-2xl bg-white/[0.08] hover:bg-white/[0.13] border border-white/10 px-3 py-2.5 transition-colors cursor-pointer">
                        <span class="text-[10px] font-bold text-[#A9C2B9] block">Jurnal Hari Ini</span>
                        <span class="font-space text-lg font-bold text-[#C6F26B] tabular-nums leading-tight mt-0.5 block">
                            {{ $summary['journal_filled'] }}<span class="text-xs font-sans font-medium text-[#A9C2B9]">/{{ $summary['total'] }}</span>
                        </span>
                    </button>
                </div>

                <!-- Segmented Main Tabs -->
                <div class="grid grid-cols-2 gap-1.5 p-1 rounded-2xl bg-white/[0.08] border border-white/10">
                    <button type="button" id="tab-btn-leaderboard" onclick="switchLeaderboardTab('leaderboard')"
                            class="h-10 rounded-xl text-xs font-extrabold flex items-center justify-center gap-1.5 transition-all cursor-pointer {{ $activeTab === 'leaderboard' ? 'bg-[#C6F26B] text-[#0B2B25] shadow-xs' : 'text-[#C8DCD4] hover:text-white' }}">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6m12 5h1.5a2.5 2.5 0 0 0 0-5H18M4 22h16M18 2H6v7a6 6 0 0 0 12 0V2Z"/>
                        </svg>
                        <span>Leaderboard</span>
                    </button>
                    <button type="button" id="tab-btn-rekan" onclick="switchLeaderboardTab('rekan')"
                            class="h-10 rounded-xl text-xs font-extrabold flex items-center justify-center gap-1.5 transition-all cursor-pointer {{ $activeTab === 'rekan' ? 'bg-[#C6F26B] text-[#0B2B25] shadow-xs' : 'text-[#C8DCD4] hover:text-white' }}">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                        </svg>
                        <span>Rekan Hari Ini</span>
                        @if($needsAttentionCount > 0)
                            <span class="min-w-[18px] h-[18px] px-1 rounded-full bg-amber-400 text-[#0B2B25] text-[10px] font-black flex items-center justify-center">
                                {{ $needsAttentionCount }}
                            </span>
                        @endif
                    </button>
                </div>
            @endif
        </div>
    </header>

    <div class="px-4 pt-4 space-y-4">
        <!-- Info Cara Hitung Poin (Collapsible) -->
        <div id="points-rule-box" class="hidden bg-white rounded-[22px] p-4 border border-[#DCE7E2] shadow-xs space-y-2">
            <div class="flex items-center justify-between">
                <h2 class="text-xs font-extrabold text-[#0B2B25] uppercase tracking-wider">Cara Perhitungan Poin</h2>
                <button type="button" onclick="togglePointsRuleBox()" class="text-[11px] font-bold text-slate-400 hover:text-slate-700 cursor-pointer">Tutup</button>
            </div>
            <div class="grid grid-cols-2 gap-2 text-[11px]">
                <div class="p-2.5 rounded-xl bg-[#F4F8F6] flex items-center justify-between">
                    <span class="font-semibold text-slate-700">Hadir tepat waktu</span>
                    <span class="font-space font-bold text-[#0F7A66]">+10</span>
                </div>
                <div class="p-2.5 rounded-xl bg-[#F4F8F6] flex items-center justify-between">
                    <span class="font-semibold text-slate-700">Hadir terlambat</span>
                    <span class="font-space font-bold text-amber-700">+5</span>
                </div>
                <div class="p-2.5 rounded-xl bg-[#F4F8F6] flex items-center justify-between">
                    <span class="font-semibold text-slate-700">Absen pulang</span>
                    <span class="font-space font-bold text-[#0F7A66]">+5</span>
                </div>
                <div class="p-2.5 rounded-xl bg-[#F4F8F6] flex items-center justify-between">
                    <span class="font-semibold text-slate-700">Isi jurnal (+acc)</span>
                    <span class="font-space font-bold text-[#0F7A66]">+10 (+3)</span>
                </div>
            </div>
        </div>

        @if(!$spkl)
            <div class="bg-white rounded-[24px] p-6 border border-[#E3ECE8] text-center space-y-2.5">
                <div class="w-14 h-14 rounded-2xl bg-amber-50 text-amber-600 mx-auto flex items-center justify-center">
                    <svg class="w-7 h-7" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                </div>
                <h2 class="text-sm font-extrabold text-[#10211D]">Belum Ada Penempatan PKL</h2>
                <p class="text-xs text-[#5A6B65] leading-relaxed">
                    Leaderboard dan daftar rekan satu perusahaan akan otomatis aktif setelah sekolah menetapkan penempatan DU/DI Anda.
                </p>
            </div>
        @else
            <!-- =========================================================
                 PANEL 1: LEADERBOARD KEDISIPLINAN
                 ========================================================= -->
            <section id="panel-leaderboard" class="{{ $activeTab === 'leaderboard' ? 'space-y-4' : 'hidden space-y-4' }}">
                <!-- Scope & Period Controls -->
                <div class="flex items-center justify-between gap-2 flex-wrap">
                    <div class="inline-flex items-center p-1 rounded-full bg-white border border-[#DCE7E2] shadow-2xs">
                        <a href="{{ route('student.leaderboard', ['tab' => 'leaderboard', 'scope' => 'company', 'period' => $period]) }}"
                           class="px-3 py-1.5 rounded-full text-[11px] font-extrabold transition-colors {{ $scope === 'company' ? 'bg-[#0B2B25] text-[#C6F26B]' : 'text-[#5A6B65] hover:text-[#10211D]' }}">
                            Satu Perusahaan
                        </a>
                        <a href="{{ route('student.leaderboard', ['tab' => 'leaderboard', 'scope' => 'school', 'period' => $period]) }}"
                           class="px-3 py-1.5 rounded-full text-[11px] font-extrabold transition-colors {{ $scope === 'school' ? 'bg-[#0B2B25] text-[#C6F26B]' : 'text-[#5A6B65] hover:text-[#10211D]' }}">
                            Satu Sekolah
                        </a>
                    </div>

                    <div class="inline-flex items-center p-1 rounded-full bg-white border border-[#DCE7E2] shadow-2xs">
                        <a href="{{ route('student.leaderboard', ['tab' => 'leaderboard', 'scope' => $scope, 'period' => 'month']) }}"
                           class="px-2.5 py-1 rounded-full text-[10.5px] font-bold transition-colors {{ $period === 'month' ? 'bg-[#DDF3EC] text-[#0B5E4E]' : 'text-[#5A6B65]' }}">
                            Bulan Ini
                        </a>
                        <a href="{{ route('student.leaderboard', ['tab' => 'leaderboard', 'scope' => $scope, 'period' => 'all']) }}"
                           class="px-2.5 py-1 rounded-full text-[10.5px] font-bold transition-colors {{ $period === 'all' ? 'bg-[#DDF3EC] text-[#0B5E4E]' : 'text-[#5A6B65]' }}">
                            Semua
                        </a>
                    </div>
                </div>

                <!-- Kartu Peringkat Saya -->
                @if($myEntry)
                    <div class="bg-[#0B2B25] text-white rounded-[24px] p-4 shadow-sm border border-white/10 space-y-3">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <span class="text-[10px] font-extrabold uppercase tracking-wider text-[#C6F26B]">
                                    Peringkat Kamu · {{ $periodLabel }}
                                </span>
                                <div class="flex items-baseline gap-2 mt-0.5">
                                    <span class="font-space text-3xl font-bold text-white tabular-nums">#{{ $myEntry->rank }}</span>
                                    <span class="text-xs text-[#A9C2B9] font-semibold">dari {{ $totalParticipants }} siswa</span>
                                </div>
                            </div>
                            <div class="text-right">
                                <span class="font-space text-2xl font-bold text-[#C6F26B] tabular-nums block leading-none">{{ $myEntry->points }}</span>
                                <span class="text-[10.5px] text-[#A9C2B9] font-bold">Total Poin</span>
                            </div>
                        </div>

                        <div class="grid grid-cols-3 gap-2 pt-2.5 border-t border-white/10 text-center">
                            <div class="rounded-xl bg-white/[0.06] py-1.5 px-2">
                                <span class="font-space text-sm font-bold text-white tabular-nums block">{{ $myEntry->present_days }}</span>
                                <span class="text-[10px] text-[#A9C2B9] font-semibold">Hari Hadir</span>
                            </div>
                            <div class="rounded-xl bg-white/[0.06] py-1.5 px-2">
                                <span class="font-space text-sm font-bold text-white tabular-nums block">{{ $myEntry->checkout_days }}</span>
                                <span class="text-[10px] text-[#A9C2B9] font-semibold">Pulang Lengkap</span>
                            </div>
                            <div class="rounded-xl bg-white/[0.06] py-1.5 px-2">
                                <span class="font-space text-sm font-bold text-[#C6F26B] tabular-nums block">{{ $myEntry->journal_days }}</span>
                                <span class="text-[10px] text-[#A9C2B9] font-semibold">Jurnal Terisi</span>
                            </div>
                        </div>

                        <p class="text-[11px] text-[#CBE0D7] font-medium">
                            @if(!$hasAnyPoints)
                                Belum ada poin tercatat pada periode ini. Mulai presensi tepat waktu & isi jurnal untuk memimpin!
                            @elseif($myEntry->rank === 1)
                                Kamu sedang memimpin peringkat! Pertahankan disiplin absen dan jurnalmu.
                            @elseif($nextEntry)
                                @php $gap = max(1, $nextEntry->points - $myEntry->points); @endphp
                                Selisih <strong class="text-[#C6F26B]">{{ $gap }} poin</strong> lagi untuk menyamai posisi <strong>#{{ $nextEntry->rank }}</strong>!
                            @endif
                        </p>
                    </div>
                @endif

                <!-- Podium Top 3 (hanya tampil bila sudah ada peserta yang mengumpulkan poin) -->
                @if($hasAnyPoints && $topThree->count() >= 2)
                    @php
                        $first = $topThree->get(0);
                        $second = $topThree->get(1);
                        $third = $topThree->get(2);
                    @endphp
                    <div class="bg-white rounded-[24px] p-4 border border-[#DCE7E2] shadow-2xs">
                        <div class="flex items-end justify-center gap-2 pt-2">
                            <!-- Rank 2 -->
                            @if($second)
                                <div class="flex-1 flex flex-col items-center text-center min-w-0">
                                    <div class="w-11 h-11 rounded-2xl bg-slate-100 border-2 border-slate-300 text-slate-800 font-space font-bold text-sm flex items-center justify-center shadow-2xs">
                                        {{ $second->initials }}
                                    </div>
                                    <span class="text-[11.5px] font-extrabold text-[#10211D] truncate max-w-full mt-1.5">{{ \Illuminate\Support\Str::words($second->name, 2, '') }}</span>
                                    <span class="font-space text-xs font-bold text-[#0F7A66] tabular-nums">{{ $second->points }} pt</span>
                                    <div class="w-full h-14 mt-1.5 rounded-t-2xl bg-slate-100 border border-slate-200 flex items-center justify-center">
                                        <span class="font-space font-bold text-lg text-slate-500">2</span>
                                    </div>
                                </div>
                            @endif

                            <!-- Rank 1 -->
                            @if($first)
                                <div class="flex-1 flex flex-col items-center text-center min-w-0">
                                    <span class="text-amber-500 mb-0.5" aria-hidden="true">
                                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M5 16L3 5l5.5 5L12 4l3.5 6L21 5l-2 11H5zm14 3c0 .6-.4 1-1 1H6c-.6 0-1-.4-1-1v-1h14v1z"/></svg>
                                    </span>
                                    <div class="w-13 h-13 rounded-2xl bg-[#0B2B25] border-2 border-[#C6F26B] text-[#C6F26B] font-space font-bold text-base flex items-center justify-center shadow-md">
                                        {{ $first->initials }}
                                    </div>
                                    <span class="text-xs font-extrabold text-[#10211D] truncate max-w-full mt-1.5">{{ \Illuminate\Support\Str::words($first->name, 2, '') }}</span>
                                    <span class="font-space text-xs font-bold text-[#0B2B25] tabular-nums">{{ $first->points }} pt</span>
                                    <div class="w-full h-20 mt-1.5 rounded-t-2xl bg-[#0B2B25] text-[#C6F26B] flex items-center justify-center shadow-xs">
                                        <span class="font-space font-bold text-2xl">1</span>
                                    </div>
                                </div>
                            @endif

                            <!-- Rank 3 -->
                            @if($third)
                                <div class="flex-1 flex flex-col items-center text-center min-w-0">
                                    <div class="w-11 h-11 rounded-2xl bg-amber-50 border-2 border-amber-300 text-amber-900 font-space font-bold text-sm flex items-center justify-center shadow-2xs">
                                        {{ $third->initials }}
                                    </div>
                                    <span class="text-[11.5px] font-extrabold text-[#10211D] truncate max-w-full mt-1.5">{{ \Illuminate\Support\Str::words($third->name, 2, '') }}</span>
                                    <span class="font-space text-xs font-bold text-[#0F7A66] tabular-nums">{{ $third->points }} pt</span>
                                    <div class="w-full h-11 mt-1.5 rounded-t-2xl bg-amber-50 border border-amber-200 flex items-center justify-center">
                                        <span class="font-space font-bold text-lg text-amber-700">3</span>
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                @endif

                <!-- Daftar Peringkat Lengkap -->
                <div class="bg-white rounded-[24px] border border-[#DCE7E2] shadow-2xs overflow-hidden">
                    <div class="px-4 py-3 border-b border-[#EEF3F1] flex items-center justify-between">
                        <h2 class="text-xs font-extrabold text-[#10211D]">
                            Peringkat {{ $scope === 'school' ? 'Sekolah (Top 30)' : ($totalParticipants > $entries->count() ? 'Satu Perusahaan (Top ' . $entries->count() . ')' : 'Satu Perusahaan') }}
                        </h2>
                        <span class="text-[10.5px] font-bold text-[#5A6B65]">{{ $periodLabel }}</span>
                    </div>

                    @if($entries->isEmpty())
                        <div class="p-6 text-center text-xs text-[#5A6B65]">
                            Belum ada data peringkat untuk periode ini.
                        </div>
                    @else
                        <div class="divide-y divide-[#EEF3F1]">
                            @foreach($entries as $entry)
                                <div class="px-4 py-3 flex items-center gap-3 {{ $entry->is_me ? 'bg-[#DDF3EC]/55' : '' }}">
                                    <span class="w-7 text-center font-space font-bold text-sm tabular-nums shrink-0 {{ $entry->rank === 1 ? 'text-amber-600' : ($entry->rank <= 3 ? 'text-[#0B5E4E]' : 'text-slate-400') }}">
                                        #{{ $entry->rank }}
                                    </span>

                                    <div class="w-9 h-9 rounded-xl flex items-center justify-center font-space font-bold text-xs shrink-0 {{ $entry->is_me ? 'bg-[#0B2B25] text-[#C6F26B]' : 'bg-[#F1F5F3] text-[#10211D]' }}">
                                        {{ $entry->initials }}
                                    </div>

                                    <div class="flex-1 min-w-0">
                                        <div class="flex items-center gap-1.5">
                                            <span class="text-xs font-extrabold text-[#10211D] truncate">{{ $entry->name }}</span>
                                            @if($entry->is_me)
                                                <span class="px-1.5 py-0.5 rounded-md bg-[#0B2B25] text-[#C6F26B] text-[9.5px] font-extrabold shrink-0">Anda</span>
                                            @endif
                                        </div>
                                        <p class="text-[10.5px] text-[#5A6B65] truncate">
                                            {{ $entry->class_name }}@if($scope === 'school') · {{ $entry->company_name }}@endif
                                        </p>
                                        <div class="flex items-center gap-2 text-[10px] font-semibold text-[#5A6B65] mt-0.5">
                                            <span>Hadir: <strong class="text-[#10211D]">{{ $entry->present_days }}</strong></span>
                                            <span>·</span>
                                            <span>Pulang: <strong class="text-[#10211D]">{{ $entry->checkout_days }}</strong></span>
                                            <span>·</span>
                                            <span>Jurnal: <strong class="text-[#0F7A66]">{{ $entry->journal_days }}</strong></span>
                                        </div>
                                    </div>

                                    <div class="text-right shrink-0">
                                        <span class="font-space text-sm font-bold text-[#0B2B25] tabular-nums block">{{ $entry->points }}</span>
                                        <span class="text-[9.5px] font-bold text-[#5A6B65]">poin</span>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </section>

            <!-- =========================================================
                 PANEL 2: STATUS HARIAN REKAN SATU PERUSAHAAN
                 ========================================================= -->
            <section id="panel-rekan" class="{{ $activeTab === 'rekan' ? 'space-y-3.5' : 'hidden space-y-3.5' }}">
                <!-- Banner Saling Mengingatkan / Info Hari Libur -->
                @if($isCompanyDayOff)
                    <div class="p-3.5 rounded-2xl bg-slate-100 border border-slate-200/90 text-slate-700 text-[11.5px] leading-relaxed flex items-start gap-2.5">
                        <svg class="w-4 h-4 text-slate-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                        </svg>
                        <span>
                            Hari ini ({{ \Carbon\Carbon::today()->isoFormat('dddd, D MMM Y') }}) adalah <strong>{{ $summary['company_day_off_reason'] ?? 'Hari Libur / Non-Hari Kerja' }}</strong> untuk <strong>{{ $companyName }}</strong>. Pengingat absen & jurnal dinonaktifkan.
                        </span>
                    </div>
                @else
                    <div class="p-3.5 rounded-2xl bg-[#DDF3EC]/80 border border-[#B5E3D4] text-[#0B4A3E] text-[11.5px] leading-relaxed flex items-start gap-2.5">
                        <svg class="w-4 h-4 text-[#0F7A66] shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                        </svg>
                        <span>
                            Status hari ini ({{ \Carbon\Carbon::today()->isoFormat('dddd, D MMM Y') }}) untuk rekan di <strong>{{ $companyName }}</strong>. Yuk saling ingatkan bila ada teman yang belum absen atau isi jurnal!
                        </span>
                    </div>
                @endif

                <!-- Quick Filter Pills -->
                <div class="flex items-center gap-1.5 overflow-x-auto no-scrollbar pb-0.5">
                    <button type="button" data-peer-filter="all" onclick="filterPeers('all')"
                            class="peer-filter-pill shrink-0 px-3 py-1.5 rounded-full text-[11px] font-extrabold border bg-[#0B2B25] text-[#C6F26B] border-[#0B2B25] cursor-pointer transition-colors">
                        Semua ({{ $summary['total'] }})
                    </button>
                    <button type="button" data-peer-filter="missing_checkin" onclick="filterPeers('missing_checkin')"
                            class="peer-filter-pill shrink-0 px-3 py-1.5 rounded-full text-[11px] font-extrabold border bg-white text-slate-600 border-slate-200 cursor-pointer transition-colors">
                        Belum Masuk ({{ $summary['missing_checkin'] }})
                    </button>
                    <button type="button" data-peer-filter="missing_checkout" onclick="filterPeers('missing_checkout')"
                            class="peer-filter-pill shrink-0 px-3 py-1.5 rounded-full text-[11px] font-extrabold border bg-white text-slate-600 border-slate-200 cursor-pointer transition-colors">
                        Belum Pulang ({{ $summary['missing_checkout'] }})
                    </button>
                    <button type="button" data-peer-filter="missing_journal" onclick="filterPeers('missing_journal')"
                            class="peer-filter-pill shrink-0 px-3 py-1.5 rounded-full text-[11px] font-extrabold border bg-white text-slate-600 border-slate-200 cursor-pointer transition-colors">
                        Belum Jurnal ({{ $summary['missing_journal'] }})
                    </button>
                </div>

                <!-- Peer Cards List -->
                <div id="peer-cards-container" class="space-y-2.5">
                    @foreach($peers as $peer)
                        @php
                            $missingItems = [];
                            if ($peer->needs_checkin_reminder) $missingItems[] = 'absen masuk';
                            if ($peer->needs_checkout_reminder) $missingItems[] = 'absen pulang';
                            if ($peer->needs_journal_reminder) $missingItems[] = 'isi jurnal';

                            $reminderText = !empty($missingItems)
                                ? "Halo {$peer->name}, jangan lupa " . implode(' & ', $missingItems) . " PKL hari ini di VokaTrack ya!"
                                : '';
                        @endphp
                        <article class="peer-status-card bg-white rounded-[22px] p-3.5 border shadow-2xs space-y-2.5 {{ $peer->is_me ? 'border-[#0F7A66] ring-1 ring-[#0F7A66]/20' : 'border-[#DCE7E2]' }}"
                                 data-missing-checkin="{{ $peer->needs_checkin_reminder ? '1' : '0' }}"
                                 data-missing-checkout="{{ $peer->needs_checkout_reminder ? '1' : '0' }}"
                                 data-missing-journal="{{ $peer->needs_journal_reminder ? '1' : '0' }}">
                            <!-- Header Bar -->
                            <div class="flex items-center justify-between gap-2.5">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <div class="w-9 h-9 rounded-xl font-space font-bold text-xs flex items-center justify-center shrink-0 {{ $peer->is_me ? 'bg-[#0B2B25] text-[#C6F26B]' : 'bg-[#F1F5F3] text-[#10211D]' }}">
                                        {{ $peer->initials }}
                                    </div>
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5">
                                            <h3 class="text-xs font-extrabold text-[#10211D] truncate">{{ $peer->name }}</h3>
                                            @if($peer->is_me)
                                                <span class="px-1.5 py-0.5 rounded-md bg-[#0B2B25] text-[#C6F26B] text-[9.5px] font-extrabold shrink-0">Anda</span>
                                            @endif
                                        </div>
                                        <p class="text-[10.5px] text-[#5A6B65] truncate">{{ $peer->class_name }}</p>
                                    </div>
                                </div>

                                @if($peer->is_day_off)
                                    <span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-600 text-[10px] font-extrabold shrink-0">
                                        Libur / Off
                                    </span>
                                @elseif($peer->is_non_working)
                                    <span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-600 text-[10px] font-extrabold shrink-0 uppercase">
                                        {{ $peer->attendance_status }}
                                    </span>
                                @elseif($peer->completed_steps === 3)
                                    <span class="px-2.5 py-0.5 rounded-full bg-[#DDF3EC] text-[#0B5E4E] text-[10px] font-extrabold shrink-0">
                                        Lengkap 3/3
                                    </span>
                                @else
                                    <span class="px-2.5 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-200/80 text-[10px] font-extrabold shrink-0">
                                        {{ $peer->completed_steps }}/3 Selesai
                                    </span>
                                @endif
                            </div>

                            <!-- 3 Status Indicators: Absen Masuk, Absen Pulang, Jurnal -->
                            <div class="grid grid-cols-3 gap-1.5">
                                <!-- Absen Masuk -->
                                <div class="rounded-xl px-2.5 py-2 border text-center {{ $peer->has_checkin ? ($peer->is_late ? 'bg-amber-50/80 border-amber-200/80' : 'bg-emerald-50/80 border-emerald-200/80') : ($peer->is_day_off || $peer->is_non_working ? 'bg-slate-50 border-slate-200/70' : 'bg-rose-50/60 border-rose-200/70') }}">
                                    <span class="block text-[9.5px] font-bold text-slate-500">Absen Masuk</span>
                                    @if($peer->has_checkin)
                                        <span class="inline-flex items-center justify-center gap-1 text-[11px] font-extrabold mt-0.5 {{ $peer->is_late ? 'text-amber-800' : 'text-emerald-800' }}">
                                            <svg class="w-3 h-3 shrink-0" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                            <span class="tabular-nums">{{ $peer->checkin_time }}</span>
                                        </span>
                                    @elseif($peer->is_day_off)
                                        <span class="block text-[11px] font-bold text-slate-400 mt-0.5">Libur</span>
                                    @elseif($peer->is_non_working)
                                        <span class="block text-[11px] font-bold text-slate-500 mt-0.5 uppercase">{{ $peer->attendance_status }}</span>
                                    @else
                                        <span class="block text-[11px] font-extrabold text-rose-700 mt-0.5">Belum</span>
                                    @endif
                                </div>

                                <!-- Absen Pulang -->
                                <div class="rounded-xl px-2.5 py-2 border text-center {{ $peer->has_checkout ? 'bg-emerald-50/80 border-emerald-200/80' : ($peer->needs_checkout_reminder ? 'bg-amber-50/70 border-amber-200/80' : 'bg-slate-50 border-slate-200/70') }}">
                                    <span class="block text-[9.5px] font-bold text-slate-500">Absen Pulang</span>
                                    @if($peer->has_checkout)
                                        <span class="inline-flex items-center justify-center gap-1 text-[11px] font-extrabold text-emerald-800 mt-0.5">
                                            <svg class="w-3 h-3 shrink-0" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                            <span class="tabular-nums">{{ $peer->checkout_time }}</span>
                                        </span>
                                    @elseif($peer->needs_checkout_reminder)
                                        <span class="block text-[11px] font-extrabold text-amber-800 mt-0.5">Belum</span>
                                    @else
                                        <span class="block text-[11px] font-bold text-slate-400 mt-0.5">—</span>
                                    @endif
                                </div>

                                <!-- Jurnal -->
                                <div class="rounded-xl px-2.5 py-2 border text-center {{ $peer->has_journal ? 'bg-emerald-50/80 border-emerald-200/80' : ($peer->has_incomplete_journal ? 'bg-amber-50/80 border-amber-200/80' : ($peer->is_day_off || $peer->is_non_working ? 'bg-slate-50 border-slate-200/70' : 'bg-rose-50/60 border-rose-200/70')) }}">
                                    <span class="block text-[9.5px] font-bold text-slate-500">Jurnal</span>
                                    @if($peer->has_journal)
                                        <span class="inline-flex items-center justify-center gap-1 text-[11px] font-extrabold text-emerald-800 mt-0.5">
                                            <svg class="w-3 h-3 shrink-0" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                            <span class="truncate">{{ $peer->journal_status_label }}</span>
                                        </span>
                                    @elseif($peer->has_incomplete_journal)
                                        <span class="block text-[11px] font-extrabold text-amber-800 mt-0.5 truncate">{{ $peer->journal_status_label }}</span>
                                    @elseif($peer->is_day_off || $peer->is_non_working)
                                        <span class="block text-[11px] font-bold text-slate-400 mt-0.5">—</span>
                                    @else
                                        <span class="block text-[11px] font-extrabold text-rose-700 mt-0.5">Belum</span>
                                    @endif
                                </div>
                            </div>

                            <!-- Tombol Salin Teks Pengingat (untuk rekan yang belum lengkap) -->
                            @if(!$peer->is_me && !empty($missingItems))
                                <div class="pt-2 border-t border-[#EEF3F1] flex items-center justify-between gap-2">
                                    <span class="text-[10.5px] text-[#5A6B65] truncate">
                                        Belum: <strong class="text-slate-700">{{ implode(', ', $missingItems) }}</strong>
                                    </span>
                                    <button type="button"
                                            data-reminder-text="{{ $reminderText }}"
                                            onclick="copyPeerReminder(this)"
                                            class="shrink-0 inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-[#F4F8F6] hover:bg-[#DDF3EC] border border-[#DCE7E2] text-[#0B5E4E] text-[10.5px] font-extrabold active:scale-95 transition-all cursor-pointer">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                        <span>Salin Pengingat</span>
                                    </button>
                                </div>
                            @endif
                        </article>
                    @endforeach
                </div>

                <div id="peer-filter-empty" class="hidden bg-white rounded-[22px] p-6 border border-[#DCE7E2] text-center space-y-1">
                    <p class="text-xs font-extrabold text-[#0B5E4E]">Semua rekan sudah beres!</p>
                    <p class="text-[11px] text-[#5A6B65]">Tidak ada rekan pada kategori filter ini.</p>
                </div>
            </section>
        @endif
    </div>
</div>

@push('scripts')
<script>
    window.switchLeaderboardTab = function (tab) {
        const isRekan = tab === 'rekan';
        const pBoard = document.getElementById('panel-leaderboard');
        const pRekan = document.getElementById('panel-rekan');
        const btnBoard = document.getElementById('tab-btn-leaderboard');
        const btnRekan = document.getElementById('tab-btn-rekan');

        if (pBoard) pBoard.classList.toggle('hidden', isRekan);
        if (pRekan) pRekan.classList.toggle('hidden', !isRekan);

        const activeCls = ['bg-[#C6F26B]', 'text-[#0B2B25]', 'shadow-xs'];
        const inactiveCls = ['text-[#C8DCD4]', 'hover:text-white'];

        if (btnBoard && btnRekan) {
            btnBoard.classList.remove(...activeCls, ...inactiveCls);
            btnRekan.classList.remove(...activeCls, ...inactiveCls);
            if (isRekan) {
                btnRekan.classList.add(...activeCls);
                btnBoard.classList.add(...inactiveCls);
            } else {
                btnBoard.classList.add(...activeCls);
                btnRekan.classList.add(...inactiveCls);
            }
        }

        const url = new URL(window.location.href);
        url.searchParams.set('tab', isRekan ? 'rekan' : 'leaderboard');
        window.history.replaceState({}, '', url);
    };

    window.togglePointsRuleBox = function () {
        const box = document.getElementById('points-rule-box');
        if (box) box.classList.toggle('hidden');
    };

    window.filterPeers = function (filter) {
        document.querySelectorAll('.peer-filter-pill').forEach(btn => {
            const active = btn.dataset.peerFilter === filter;
            btn.className = 'peer-filter-pill shrink-0 px-3 py-1.5 rounded-full text-[11px] font-extrabold border cursor-pointer transition-colors ' + (
                active
                    ? 'bg-[#0B2B25] text-[#C6F26B] border-[#0B2B25]'
                    : 'bg-white text-slate-600 border-slate-200'
            );
        });

        let visible = 0;
        document.querySelectorAll('.peer-status-card').forEach(card => {
            let show = true;
            if (filter === 'missing_checkin') show = card.dataset.missingCheckin === '1';
            if (filter === 'missing_checkout') show = card.dataset.missingCheckout === '1';
            if (filter === 'missing_journal') show = card.dataset.missingJournal === '1';
            card.classList.toggle('hidden', !show);
            if (show) visible++;
        });

        const emptyEl = document.getElementById('peer-filter-empty');
        if (emptyEl) emptyEl.classList.toggle('hidden', visible > 0);
    };

    window.copyPeerReminder = function (btn) {
        const text = btn.dataset.reminderText || '';
        if (!text) return;
        const label = btn.querySelector('span');
        const original = label ? label.textContent : 'Salin Pengingat';

        const onCopied = () => {
            if (label) label.textContent = 'Tersalin!';
            setTimeout(() => {
                if (label) label.textContent = original;
            }, 1800);
        };

        const fallbackCopy = () => {
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            try {
                document.execCommand('copy');
                onCopied();
            } finally {
                document.body.removeChild(ta);
            }
        };

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(onCopied).catch(fallbackCopy);
        } else {
            fallbackCopy();
        }
    };
</script>
@endpush
@endsection
