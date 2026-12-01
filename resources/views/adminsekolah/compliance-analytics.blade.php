@extends('layouts.app')

@section('page_title', 'Analitik Kepatuhan PKL')
@section('page_subtitle', 'Pemantauan kepatuhan kelas berbasis jadwal mulai efektif perusahaan serta evaluasi keaktifan guru pembimbing')

@section('content')
@php
    $summary = $analytics['summary'];
    $window = $analytics['window'];
    $classes = $analytics['classes'];
    $companies = $analytics['companies'];
    $teachers = $analytics['teachers'];
    $allTeachers = $analytics['all_teachers'];
    $topTeachers = $analytics['top_compliant_teachers'];
    $passiveTeachers = $analytics['passive_teachers'];
    $dailyTrend = $analytics['daily_trend'];
    $studentsAtRisk = $analytics['students_at_risk'];

    $scoredClasses = $classes->filter(fn ($c) => $c['compliance_score'] !== null)->values();
    $topClasses = $scoredClasses->take(3);
    $attentionClasses = $scoredClasses->reverse()->take(3)->values();

    $exportParams = request()->only(['pkl_period_id', 'major_id', 'range_preset', 'start_date', 'end_date', 'teacher_status']);
    $defaultTab = ($analytics['teacher_status'] ?? 'all') !== 'all' ? 'teachers' : 'classes';
@endphp

<div class="w-full space-y-6">

    <x-page-header
        title="Analitik Kepatuhan Kelas & Guru Pembimbing"
        subtitle="Audit kepatuhan kelas secara adil berdasarkan tanggal mulai PKL efektif tiap perusahaan, pola shift/libur, serta deteksi guru pembimbing yang paling patuh maupun pasif."
        badge="ANALITIK EKSEKUTIF"
    >
        <x-button type="button" variant="secondary" size="sm" onclick="window.location.href='{{ route('adminsekolah.attendance-monitoring') }}'">
            <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            <span>Monitoring Harian</span>
        </x-button>

        <div class="relative inline-block" id="export-dropdown-wrap">
            <x-button type="button" variant="lime" size="sm" onclick="document.getElementById('export-menu').classList.toggle('hidden')">
                <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                <span>Ekspor CSV</span>
                <svg class="w-3.5 h-3.5 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
            </x-button>
            <div id="export-menu" class="hidden absolute right-0 mt-2 w-52 rounded-2xl bg-white border border-slate-200 shadow-xl py-1.5 z-30 text-slate-700">
                <a href="{{ route('adminsekolah.compliance-analytics.export', array_merge($exportParams, ['scope' => 'classes'])) }}"
                   class="block px-4 py-2 text-xs font-semibold hover:bg-slate-50">
                    Rekap Kepatuhan Kelas
                </a>
                <a href="{{ route('adminsekolah.compliance-analytics.export', array_merge($exportParams, ['scope' => 'teachers'])) }}"
                   class="block px-4 py-2 text-xs font-semibold hover:bg-slate-50">
                    Evaluasi Guru Pembimbing
                </a>
                <a href="{{ route('adminsekolah.compliance-analytics.export', array_merge($exportParams, ['scope' => 'companies'])) }}"
                   class="block px-4 py-2 text-xs font-semibold hover:bg-slate-50">
                    Jadwal &amp; Kepatuhan DU/DI
                </a>
            </div>
        </div>
    </x-page-header>

    <!-- Filter Bar -->
    <div class="bg-white rounded-3xl border border-slate-200/80 p-4 shadow-xs space-y-3">
        <form method="GET" action="{{ route('adminsekolah.compliance-analytics') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Periode PKL</label>
                <select name="pkl_period_id" onchange="this.form.submit()" class="w-full text-xs font-semibold px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="all" {{ $analytics['selected_period_param'] === 'all' ? 'selected' : '' }}>Semua Periode</option>
                    @foreach($analytics['periods'] as $period)
                        <option value="{{ $period->id }}" {{ (string) $analytics['selected_period_param'] === (string) $period->id ? 'selected' : '' }}>
                            {{ $period->name }} {{ $period->is_active ? '(Aktif)' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Jurusan</label>
                <select name="major_id" onchange="this.form.submit()" class="w-full text-xs font-semibold px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="all">Semua Jurusan</option>
                    @foreach($majors as $major)
                        <option value="{{ $major->id }}" {{ (string) $analytics['major_id'] === (string) $major->id ? 'selected' : '' }}>
                            {{ $major->code ? $major->code . ' — ' : '' }}{{ $major->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Rentang Evaluasi</label>
                <select name="range_preset" id="range-preset-select" onchange="toggleCustomDateRange(this)" class="w-full text-xs font-semibold px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="7d" {{ $window['preset'] === '7d' ? 'selected' : '' }}>7 Hari Terakhir</option>
                    <option value="14d" {{ $window['preset'] === '14d' ? 'selected' : '' }}>14 Hari Terakhir</option>
                    <option value="30d" {{ $window['preset'] === '30d' ? 'selected' : '' }}>30 Hari Terakhir</option>
                    <option value="month" {{ $window['preset'] === 'month' ? 'selected' : '' }}>Bulan Ini</option>
                    <option value="period" {{ $window['preset'] === 'period' ? 'selected' : '' }}>Sejak Awal Periode</option>
                    <option value="custom" {{ $window['preset'] === 'custom' ? 'selected' : '' }}>Pilih Tanggal Manual</option>
                </select>
            </div>

            <div class="grid grid-cols-2 gap-2 lg:col-span-2 {{ $window['preset'] === 'custom' ? '' : 'opacity-75' }}" id="custom-date-inputs">
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Dari Tanggal</label>
                    <input type="date" name="start_date" id="input-start-date" value="{{ $window['start_str'] }}"
                           oninput="document.getElementById('range-preset-select').value='custom'; toggleCustomDateRange('custom');"
                           class="w-full text-xs font-semibold px-2.5 py-2 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:border-indigo-500 focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Sampai Tanggal</label>
                    <input type="date" name="end_date" id="input-end-date" value="{{ $window['end_str'] }}"
                           oninput="document.getElementById('range-preset-select').value='custom'; toggleCustomDateRange('custom');"
                           class="w-full text-xs font-semibold px-2.5 py-2 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:border-indigo-500 focus:ring-indigo-500">
                </div>
            </div>

            <div class="flex items-center gap-2">
                <x-button type="submit" variant="primary" size="sm" class="flex-1 justify-center">
                    Terapkan
                </x-button>
                <a href="{{ route('adminsekolah.compliance-analytics') }}" class="px-3 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50">
                    Reset
                </a>
            </div>
        </form>

        <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100 text-[11px] text-slate-500">
            <div class="flex items-center gap-2">
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-[#EEF6DF] text-[#0B2B25] font-bold border border-[#CDE4A3]">
                    Basis Jadwal Efektif
                </span>
                <span>
                    Evaluasi periode <strong>{{ $window['start']->isoFormat('D MMM Y') }}</strong> s/d <strong>{{ $window['end']->isoFormat('D MMM Y') }}</strong> ({{ $window['total_days'] }} hari).
                    Hanya menghitung hari kerja pada perusahaan yang sudah berstatus <strong>Mulai PKL</strong> serta menghormati tanggal mulai efektif siswa, shift grup, dan hari libur.
                </span>
            </div>
            <div class="font-semibold text-slate-600">
                {{ $summary['started_companies_count'] }}/{{ $summary['total_companies_count'] }} DU/DI Sudah Mulai
            </div>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <x-stat-card
            title="Kelas Paling Patuh"
            :value="$summary['top_class'] ? $summary['top_class']['class_name'] : 'Belum Ada'"
            :subtitle="$summary['top_class'] ? ('Skor ' . $summary['top_class']['compliance_score'] . '% • Hadir ' . $summary['top_class']['attendance_rate'] . '%') : 'Menunggu jadwal mulai efektif perusahaan'"
            color="forest"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Kehadiran Efektif Sekolah"
            :value="$summary['overall_attendance_rate'] !== null ? ($summary['overall_attendance_rate'] . '%') : '-'"
            :subtitle="$summary['started_students_count'] . ' siswa aktif mulai • ' . $summary['not_started_students_count'] . ' menunggu mulai'"
            color="emerald"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Kepatuhan Jurnal Harian"
            :value="$summary['overall_journal_rate'] !== null ? ($summary['overall_journal_rate'] . '%') : '-'"
            :subtitle="'Ketepatan waktu hadir: ' . ($summary['overall_punctuality_rate'] !== null ? $summary['overall_punctuality_rate'] . '%' : '-')"
            color="blue"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Guru Patuh vs Pasif"
            :value="$summary['compliant_teachers_count'] . ' / ' . $summary['passive_teachers_count']"
            :subtitle="$summary['active_workload_teachers_count'] . ' guru memiliki beban aktif'"
            :color="$summary['passive_teachers_count'] > 0 ? 'amber' : 'emerald'"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
            </x-slot:icon>
        </x-stat-card>
    </div>

    <!-- Spotlight Grid: Kelas & Guru -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Spotlight Kelas -->
        <x-card
            title="Sorotan Kepatuhan Kelas"
            subtitle="Perbandingan kelas paling patuh dan kelas yang perlu pendampingan ekstra"
        >
            <x-slot:headerActions>
                <button type="button" onclick="switchAnalyticsTab('classes')" class="text-xs font-bold text-indigo-600 hover:text-indigo-700">
                    Lihat Tabel Kelas &rarr;
                </button>
            </x-slot:headerActions>

            @if($scoredClasses->isEmpty())
                <x-empty-state
                    title="Belum Ada Kelas dengan PKL Efektif Berjalan"
                    description="Skor kepatuhan kelas otomatis muncul setelah perusahaan mitra menandai PKL sudah dimulai dan memiliki hari kerja efektif."
                />
            @else
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="rounded-2xl border border-emerald-200/80 bg-emerald-50/40 p-4 space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-extrabold uppercase tracking-wider text-emerald-800">Top 3 Paling Patuh</span>
                            <x-badge variant="success" size="xs">Terbaik</x-badge>
                        </div>
                        <div class="space-y-2.5">
                            @foreach($topClasses as $idx => $cls)
                                <div class="bg-white rounded-xl p-2.5 border border-emerald-100 shadow-2xs">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="min-w-0">
                                            <p class="text-xs font-extrabold text-slate-900 truncate">#{{ $idx + 1 }} {{ $cls['class_name'] }}</p>
                                            <p class="text-[10px] text-slate-500 truncate">{{ $cls['major_code'] }} &bull; {{ $cls['started_students_count'] }} siswa aktif</p>
                                        </div>
                                        <span class="text-sm font-black text-emerald-700 shrink-0">{{ $cls['compliance_score'] }}%</span>
                                    </div>
                                    <div class="mt-2 h-1.5 w-full rounded-full bg-emerald-100 overflow-hidden">
                                        <div class="h-full rounded-full bg-emerald-500" style="width: {{ min(100, $cls['compliance_score']) }}%"></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="rounded-2xl border border-rose-200/80 bg-rose-50/40 p-4 space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-extrabold uppercase tracking-wider text-rose-800">Butuh Perhatian</span>
                            <x-badge variant="danger" size="xs">Prioritas</x-badge>
                        </div>
                        <div class="space-y-2.5">
                            @foreach($attentionClasses as $cls)
                                @php $isLow = $cls['compliance_score'] < 75; @endphp
                                <div class="bg-white rounded-xl p-2.5 border {{ $isLow ? 'border-rose-200' : 'border-slate-200' }} shadow-2xs">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="min-w-0">
                                            <p class="text-xs font-extrabold text-slate-900 truncate">{{ $cls['class_name'] }}</p>
                                            <p class="text-[10px] text-slate-500 truncate">
                                                Hadir {{ $cls['attendance_rate'] }}% &bull; Jurnal {{ $cls['journal_rate'] }}% &bull; {{ $cls['alfa_count'] }} Alfa
                                            </p>
                                        </div>
                                        <span class="text-sm font-black {{ $isLow ? 'text-rose-600' : 'text-amber-600' }} shrink-0">{{ $cls['compliance_score'] }}%</span>
                                    </div>
                                    <div class="mt-2 h-1.5 w-full rounded-full bg-slate-100 overflow-hidden">
                                        <div class="h-full rounded-full {{ $isLow ? 'bg-rose-500' : 'bg-amber-500' }}" style="width: {{ min(100, $cls['compliance_score']) }}%"></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif
        </x-card>

        <!-- Spotlight Guru Pembimbing -->
        <x-card
            title="Sorotan Guru Pembimbing (Patuh vs Pasif)"
            subtitle="Diukur dari review jurnal, respon izin/sakit, realisasi supervisi, dan kendala siswa"
        >
            <x-slot:headerActions>
                <button type="button" onclick="switchAnalyticsTab('teachers')" class="text-xs font-bold text-indigo-600 hover:text-indigo-700">
                    Lihat Semua Guru &rarr;
                </button>
            </x-slot:headerActions>

            @if($allTeachers->where('status', '!=', 'belum_aktif')->isEmpty())
                <x-empty-state
                    title="Belum Ada Aktivitas Beban Guru"
                    description="Evaluasi keaktifan guru pembimbing aktif setelah siswa bimbingannya mulai PKL atau mendapat penugasan supervisi."
                />
            @else
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="rounded-2xl border border-emerald-200/80 bg-emerald-50/40 p-4 space-y-2.5">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-extrabold uppercase tracking-wider text-emerald-800">Paling Patuh &amp; Aktif</span>
                            <x-badge variant="success" size="xs">{{ $topTeachers->count() }}</x-badge>
                        </div>
                        @forelse($topTeachers->take(4) as $t)
                            <div class="bg-white rounded-xl p-2.5 border border-emerald-100 flex items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="text-xs font-extrabold text-slate-900 truncate">{{ $t['teacher_name'] }}</p>
                                    <p class="text-[10px] text-slate-500 truncate">
                                        {{ $t['reviewed_journals_window'] }} review &bull; Supervisi {{ $t['supervision_rate'] !== null ? $t['supervision_rate'] . '%' : '-' }}
                                    </p>
                                </div>
                                <span class="px-2 py-0.5 rounded-lg bg-emerald-50 text-emerald-700 text-xs font-black shrink-0">{{ $t['score'] }}%</span>
                            </div>
                        @empty
                            <p class="text-xs text-slate-500 py-4 text-center">Belum ada guru dengan skor patuh (&ge; 80%).</p>
                        @endforelse
                    </div>

                    <div class="rounded-2xl border border-amber-200/80 bg-amber-50/40 p-4 space-y-2.5">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-extrabold uppercase tracking-wider text-amber-900">Indikasi Pasif / Perlu Follow-up</span>
                            <x-badge variant="warning" size="xs">{{ $passiveTeachers->count() }}</x-badge>
                        </div>
                        @forelse($passiveTeachers->take(4) as $t)
                            <div class="bg-white rounded-xl p-2.5 border border-amber-200/70 space-y-1">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="text-xs font-extrabold text-slate-900 truncate">{{ $t['teacher_name'] }}</p>
                                    <span class="px-2 py-0.5 rounded-lg {{ $t['status'] === 'pasif' ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-700' }} text-xs font-black shrink-0">
                                        {{ $t['score'] }}%
                                    </span>
                                </div>
                                @if(!empty($t['passivity_reasons']))
                                    <p class="text-[10px] text-rose-700 font-medium leading-snug">
                                        &bull; {{ $t['passivity_reasons'][0] }}
                                    </p>
                                @endif
                            </div>
                        @empty
                            <p class="text-xs text-emerald-700 font-semibold py-4 text-center">Seluruh guru pembimbing aktif menjalankan monitoring.</p>
                        @endforelse
                    </div>
                </div>
            @endif
        </x-card>
    </div>

    <!-- Navigation Tabs for Detailed Tables -->
    <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="px-5 pt-4 pb-3 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3 bg-slate-50/60">
            <div class="flex flex-wrap items-center gap-2" role="tablist">
                <button type="button" data-tab-btn="classes" onclick="switchAnalyticsTab('classes')"
                        class="tab-btn px-3.5 py-2 rounded-xl text-xs font-bold transition-all cursor-pointer">
                    Peringkat Kepatuhan Kelas
                    <span class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] bg-black/10">{{ $classes->count() }}</span>
                </button>
                <button type="button" data-tab-btn="teachers" onclick="switchAnalyticsTab('teachers')"
                        class="tab-btn px-3.5 py-2 rounded-xl text-xs font-bold transition-all cursor-pointer">
                    Guru Pembimbing (Patuh &amp; Pasif)
                    <span class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] bg-black/10">{{ $teachers->count() }}</span>
                </button>
                <button type="button" data-tab-btn="companies" onclick="switchAnalyticsTab('companies')"
                        class="tab-btn px-3.5 py-2 rounded-xl text-xs font-bold transition-all cursor-pointer">
                    Jadwal Mulai Efektif &amp; DU/DI
                    <span class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] bg-black/10">{{ $companies->count() }}</span>
                </button>
                <button type="button" data-tab-btn="risk" onclick="switchAnalyticsTab('risk')"
                        class="tab-btn px-3.5 py-2 rounded-xl text-xs font-bold transition-all cursor-pointer">
                    Tren Harian &amp; Siswa Berisiko
                    @if($studentsAtRisk->count() > 0)
                        <span class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] bg-rose-500 text-white">{{ $studentsAtRisk->count() }}</span>
                    @endif
                </button>
            </div>
        </div>

        <!-- TAB 1: Kelas -->
        <div id="tab-panel-classes" class="tab-panel p-5 space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                    <h3 class="text-sm font-extrabold text-slate-900">Peringkat Kepatuhan per Kelas</h3>
                    <p class="text-xs text-slate-500">
                        Bobot skor komposit: 40% Kehadiran Efektif + 25% Ketepatan Waktu + 25% Jurnal Harian + 10% Absen Pulang.
                    </p>
                </div>
            </div>

            @if($classes->isEmpty())
                <x-empty-state title="Tidak Ada Data Kelas" description="Belum ada kelas yang sesuai dengan filter jurusan terpilih." />
            @else
                <x-table-container>
                    <table class="w-full text-left border-collapse min-w-[920px]">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50/80 text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                <th class="py-3 px-3">#</th>
                                <th class="py-3 px-3">Kelas &amp; Wali Kelas</th>
                                <th class="py-3 px-3">Siswa &amp; Mulai Efektif</th>
                                <th class="py-3 px-3 text-right">Hari Wajib</th>
                                <th class="py-3 px-3 text-right">Kehadiran</th>
                                <th class="py-3 px-3 text-right">Tepat Waktu</th>
                                <th class="py-3 px-3 text-right">Jurnal</th>
                                <th class="py-3 px-3 text-right">Absen Pulang</th>
                                <th class="py-3 px-3 text-right">Alfa</th>
                                <th class="py-3 px-3 text-right">Skor Kepatuhan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-xs">
                            @foreach($classes as $index => $cls)
                                @php
                                    $tierBadge = match ($cls['tier']) {
                                        'patuh' => ['variant' => 'success', 'label' => 'Patuh'],
                                        'cukup' => ['variant' => 'warning', 'label' => 'Cukup'],
                                        'perlu_perhatian' => ['variant' => 'danger', 'label' => 'Perhatian'],
                                        default => ['variant' => 'neutral', 'label' => 'Belum Mulai'],
                                    };
                                @endphp
                                <tr class="hover:bg-slate-50/80 transition-colors">
                                    <td class="py-3 px-3 font-mono font-bold text-slate-500">
                                        {{ $cls['compliance_score'] !== null ? ($index + 1) : '-' }}
                                    </td>
                                    <td class="py-3 px-3">
                                        <div class="font-extrabold text-slate-900">{{ $cls['class_name'] }}</div>
                                        <div class="text-[11px] text-slate-500">
                                            {{ $cls['major_code'] }} &bull; Wali: {{ $cls['homeroom_teacher_name'] }}
                                        </div>
                                    </td>
                                    <td class="py-3 px-3">
                                        <div class="font-semibold text-slate-800">
                                            {{ $cls['started_students_count'] }}/{{ $cls['total_placed'] }} siswa mulai PKL
                                        </div>
                                        <div class="text-[11px] text-slate-500">
                                            @if($cls['earliest_effective_start'])
                                                Efektif: {{ \Carbon\Carbon::parse($cls['earliest_effective_start'])->format('d/m/Y') }}
                                                @if($cls['latest_effective_start'] && $cls['latest_effective_start'] !== $cls['earliest_effective_start'])
                                                    – {{ \Carbon\Carbon::parse($cls['latest_effective_start'])->format('d/m/Y') }}
                                                @endif
                                            @else
                                                Belum ada plotting PKL
                                            @endif
                                        </div>
                                    </td>
                                    <td class="py-3 px-3 text-right font-mono font-bold text-slate-700">{{ $cls['effective_work_days'] }}</td>
                                    <td class="py-3 px-3 text-right font-mono font-bold text-emerald-700">{{ $cls['attendance_rate'] !== null ? $cls['attendance_rate'] . '%' : '-' }}</td>
                                    <td class="py-3 px-3 text-right font-mono font-semibold text-slate-700">{{ $cls['punctuality_rate'] !== null ? $cls['punctuality_rate'] . '%' : '-' }}</td>
                                    <td class="py-3 px-3 text-right font-mono font-bold text-blue-700">{{ $cls['journal_rate'] !== null ? $cls['journal_rate'] . '%' : '-' }}</td>
                                    <td class="py-3 px-3 text-right font-mono font-semibold text-slate-700">{{ $cls['checkout_rate'] !== null ? $cls['checkout_rate'] . '%' : '-' }}</td>
                                    <td class="py-3 px-3 text-right font-mono font-bold {{ $cls['alfa_count'] > 0 ? 'text-rose-600' : 'text-slate-400' }}">{{ $cls['alfa_count'] }}</td>
                                    <td class="py-3 px-3 text-right">
                                        <div class="inline-flex items-center gap-2 justify-end">
                                            @if($cls['compliance_score'] !== null)
                                                <span class="font-black text-slate-900">{{ $cls['compliance_score'] }}%</span>
                                            @endif
                                            <x-badge :variant="$tierBadge['variant']" size="xs">{{ $tierBadge['label'] }}</x-badge>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-table-container>
            @endif
        </div>

        <!-- TAB 2: Guru Pembimbing -->
        <div id="tab-panel-teachers" class="tab-panel hidden p-5 space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h3 class="text-sm font-extrabold text-slate-900">Evaluasi Kepatuhan &amp; Keaktifan Guru Pembimbing</h3>
                    <p class="text-xs text-slate-500">
                        Menggabungkan ketuntasan review jurnal siap-guru, persetujuan izin/sakit, realisasi supervisi, penanganan kendala, dan kepatuhan siswa bimbingan.
                    </p>
                </div>

                <form method="GET" action="{{ route('adminsekolah.compliance-analytics') }}" class="flex items-center gap-2">
                    @foreach(request()->except(['teacher_status']) as $k => $v)
                        <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                    @endforeach
                    <select name="teacher_status" onchange="this.form.submit()" class="text-xs font-semibold px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white">
                        <option value="all" {{ $analytics['teacher_status'] === 'all' ? 'selected' : '' }}>Semua Status Guru</option>
                        <option value="patuh" {{ $analytics['teacher_status'] === 'patuh' ? 'selected' : '' }}>Patuh &amp; Aktif</option>
                        <option value="cukup" {{ $analytics['teacher_status'] === 'cukup' ? 'selected' : '' }}>Cukup Aktif</option>
                        <option value="pasif" {{ $analytics['teacher_status'] === 'pasif' ? 'selected' : '' }}>Pasif / Perlu Perhatian</option>
                        <option value="belum_aktif" {{ $analytics['teacher_status'] === 'belum_aktif' ? 'selected' : '' }}>Belum Ada Beban Aktif</option>
                    </select>
                </form>
            </div>

            @if($teachers->isEmpty())
                <x-empty-state title="Tidak Ada Data Guru Pembimbing" description="Tidak ada guru pembimbing yang cocok dengan filter status terpilih." />
            @else
                <x-table-container>
                    <table class="w-full text-left border-collapse min-w-[1020px]">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50/80 text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                <th class="py-3 px-3">Guru Pembimbing</th>
                                <th class="py-3 px-3 text-right">Siswa Mulai</th>
                                <th class="py-3 px-3 text-right">Review Jurnal</th>
                                <th class="py-3 px-3 text-right">Jurnal Pending</th>
                                <th class="py-3 px-3 text-right">Izin/Sakit Pending</th>
                                <th class="py-3 px-3 text-right">Supervisi</th>
                                <th class="py-3 px-3 text-right">Eskalasi / SOS</th>
                                <th class="py-3 px-3">Catatan Kepatuhan</th>
                                <th class="py-3 px-3 text-right">Skor &amp; Status</th>
                                <th class="py-3 px-3 text-right">Kontak</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-xs">
                            @foreach($teachers as $t)
                                @php
                                    $tVariant = match ($t['status']) {
                                        'patuh' => 'success',
                                        'cukup' => 'warning',
                                        'pasif' => 'danger',
                                        default => 'neutral',
                                    };
                                @endphp
                                <tr class="hover:bg-slate-50/80 transition-colors">
                                    <td class="py-3 px-3">
                                        <div class="font-extrabold text-slate-900">{{ $t['teacher_name'] }}</div>
                                        <div class="text-[11px] text-slate-500">
                                            NIP: {{ $t['teacher_nip'] }} &bull; {{ $t['majors_label'] }}
                                        </div>
                                    </td>
                                    <td class="py-3 px-3 text-right">
                                        <div class="font-bold text-slate-800">{{ $t['started_students_count'] }}/{{ $t['students_count'] }}</div>
                                        <div class="text-[10px] text-slate-400">{{ $t['companies_count'] }} DU/DI</div>
                                    </td>
                                    <td class="py-3 px-3 text-right">
                                        <div class="font-mono font-bold text-slate-800">{{ $t['journal_review_rate'] !== null ? $t['journal_review_rate'] . '%' : '-' }}</div>
                                        <div class="text-[10px] text-slate-500">{{ $t['reviewed_journals_window'] }} di rentang ini</div>
                                    </td>
                                    <td class="py-3 px-3 text-right font-mono font-bold {{ $t['pending_journals'] > 0 ? 'text-amber-600' : 'text-slate-400' }}">
                                        {{ $t['pending_journals'] }}
                                    </td>
                                    <td class="py-3 px-3 text-right font-mono font-bold {{ $t['pending_requests'] > 0 ? 'text-amber-600' : 'text-slate-400' }}">
                                        {{ $t['pending_requests'] }}
                                    </td>
                                    <td class="py-3 px-3 text-right">
                                        <div class="font-mono font-bold text-slate-800">{{ $t['supervision_rate'] !== null ? $t['supervision_rate'] . '%' : '-' }}</div>
                                        <div class="text-[10px] text-slate-500">{{ $t['completed_supervision_targets'] }}/{{ $t['assigned_supervision_targets'] }} target ({{ $t['supervision_visits_count'] }} visit)</div>
                                    </td>
                                    <td class="py-3 px-3 text-right font-mono">
                                        <span class="{{ $t['escalations_count'] > 0 ? 'text-rose-600 font-bold' : 'text-slate-400' }}">{{ $t['escalations_count'] }} esk</span>
                                        <span class="text-slate-300">/</span>
                                        <span class="{{ $t['open_incidents'] > 0 ? 'text-rose-600 font-bold' : 'text-slate-400' }}">{{ $t['open_incidents'] }} SOS</span>
                                    </td>
                                    <td class="py-3 px-3 max-w-[230px]">
                                        @if(!empty($t['passivity_reasons']))
                                            <ul class="space-y-0.5 text-[11px] text-rose-700">
                                                @foreach(array_slice($t['passivity_reasons'], 0, 2) as $reason)
                                                    <li>&bull; {{ $reason }}</li>
                                                @endforeach
                                            </ul>
                                        @else
                                            <span class="text-[11px] text-emerald-700 font-semibold">Responsif &amp; tidak ada backlog tertunda</span>
                                        @endif
                                    </td>
                                    <td class="py-3 px-3 text-right">
                                        <div class="inline-flex flex-col items-end gap-1">
                                            @if($t['score'] !== null)
                                                <span class="font-black text-slate-900">{{ $t['score'] }}%</span>
                                            @endif
                                            <x-badge :variant="$tVariant" size="xs">{{ $t['status_label'] }}</x-badge>
                                        </div>
                                    </td>
                                    <td class="py-3 px-3 text-right">
                                        @if($t['teacher_wa_url'])
                                            <a href="{{ $t['teacher_wa_url'] }}" target="_blank" rel="noopener"
                                               class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-[11px] font-bold">
                                                WA
                                            </a>
                                        @else
                                            <span class="text-[11px] text-slate-400">-</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-table-container>
            @endif
        </div>

        <!-- TAB 3: Perusahaan DU/DI & Jadwal Mulai Efektif -->
        <div id="tab-panel-companies" class="tab-panel hidden p-5 space-y-4">
            <div>
                <h3 class="text-sm font-extrabold text-slate-900">Jadwal Mulai Efektif &amp; Kepatuhan per Perusahaan (DU/DI)</h3>
                <p class="text-xs text-slate-500">
                    Memantau status aktif mulai PKL per mitra DU/DI, tanggal mulai efektif, pola hari kerja, kepatuhan siswa, dan antrean review jurnal di pembimbing industri.
                </p>
            </div>

            @if($companies->isEmpty())
                <x-empty-state title="Belum Ada Penempatan Perusahaan" description="Belum ada perusahaan DU/DI dengan siswa PKL pada filter yang dipilih." />
            @else
                <x-table-container>
                    <table class="w-full text-left border-collapse min-w-[920px]">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50/80 text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                <th class="py-3 px-3">Perusahaan (DU/DI)</th>
                                <th class="py-3 px-3">Status Mulai PKL</th>
                                <th class="py-3 px-3">Mulai Efektif &amp; Pola</th>
                                <th class="py-3 px-3 text-right">Siswa</th>
                                <th class="py-3 px-3 text-right">Hari Wajib</th>
                                <th class="py-3 px-3 text-right">Kehadiran</th>
                                <th class="py-3 px-3 text-right">Jurnal</th>
                                <th class="py-3 px-3 text-right">Antrean DU/DI</th>
                                <th class="py-3 px-3 text-right">Skor</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-xs">
                            @foreach($companies as $c)
                                <tr class="hover:bg-slate-50/80 transition-colors">
                                    <td class="py-3 px-3">
                                        <div class="font-extrabold text-slate-900">{{ $c['company_name'] }}</div>
                                        <div class="text-[11px] text-slate-500 truncate max-w-[220px]">Kelas: {{ $c['classes_list'] ?: '-' }}</div>
                                    </td>
                                    <td class="py-3 px-3">
                                        @if($c['is_pkl_started'])
                                            <x-badge variant="success" size="xs">Sudah Mulai</x-badge>
                                        @else
                                            <x-badge variant="warning" size="xs">Belum Mulai</x-badge>
                                        @endif
                                    </td>
                                    <td class="py-3 px-3">
                                        <div class="font-semibold text-slate-800">
                                            {{ $c['effective_start_date'] ? \Carbon\Carbon::parse($c['effective_start_date'])->format('d/m/Y') : 'Mengikuti Periode' }}
                                        </div>
                                        <div class="text-[11px] text-slate-500">{{ $c['work_days_label'] }}</div>
                                    </td>
                                    <td class="py-3 px-3 text-right font-mono font-bold text-slate-800">{{ $c['students_count'] }}</td>
                                    <td class="py-3 px-3 text-right font-mono text-slate-700">{{ $c['effective_work_days'] }}</td>
                                    <td class="py-3 px-3 text-right font-mono font-bold text-emerald-700">{{ $c['attendance_rate'] !== null ? $c['attendance_rate'] . '%' : '-' }}</td>
                                    <td class="py-3 px-3 text-right font-mono font-bold text-blue-700">{{ $c['journal_rate'] !== null ? $c['journal_rate'] . '%' : '-' }}</td>
                                    <td class="py-3 px-3 text-right font-mono font-bold {{ $c['pending_dudi_journals'] > 0 ? 'text-amber-600' : 'text-slate-400' }}">
                                        {{ $c['requires_industry_approval'] ? $c['pending_dudi_journals'] : 'Bypass' }}
                                    </td>
                                    <td class="py-3 px-3 text-right font-black text-slate-900">
                                        {{ $c['compliance_score'] !== null ? $c['compliance_score'] . '%' : '-' }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-table-container>
            @endif
        </div>

        <!-- TAB 4: Tren Harian & Siswa Berisiko -->
        <div id="tab-panel-risk" class="tab-panel hidden p-5 space-y-6">
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <!-- Tren Harian -->
                <div class="space-y-3">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900">Tren Kepatuhan Harian (Maks. 14 Hari Terakhir di Rentang)</h3>
                        <p class="text-xs text-slate-500">Persentase siswa wajib masuk yang hadir dan mengisi jurnal harian.</p>
                    </div>
                    <div class="space-y-2.5">
                        @foreach($dailyTrend->reverse()->take(14)->reverse() as $day)
                            <div>
                                <div class="flex items-center justify-between text-xs mb-1">
                                    <span class="font-semibold text-slate-700">{{ $day['label'] }}</span>
                                    <span class="font-mono text-[11px] text-slate-500">
                                        @if($day['expected'] > 0)
                                            Hadir {{ $day['present'] }}/{{ $day['expected'] }} ({{ $day['attendance_rate'] }}%) &bull; Jurnal {{ $day['journal_rate'] }}%
                                        @else
                                            Libur / Tidak Ada Jadwal Wajib
                                        @endif
                                    </span>
                                </div>
                                <div class="h-2 w-full bg-slate-100 rounded-full overflow-hidden flex">
                                    @if($day['expected'] > 0)
                                        <div class="bg-emerald-500" style="width: {{ min(100, $day['attendance_rate']) }}%"></div>
                                        <div class="bg-rose-400" style="width: {{ max(0, 100 - $day['attendance_rate']) }}%"></div>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <!-- Siswa Berisiko -->
                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-sm font-extrabold text-slate-900">Top 10 Siswa Butuh Intervensi</h3>
                            <p class="text-xs text-slate-500">Siswa yang sudah mulai PKL dengan catatan alfa terbanyak atau kepatuhan &lt; 75%.</p>
                        </div>
                        <a href="{{ route('adminsekolah.attendance-monitoring') }}" class="text-xs font-bold text-indigo-600 hover:text-indigo-700">
                            Eskalasi Harian &rarr;
                        </a>
                    </div>

                    @if($studentsAtRisk->isEmpty())
                        <div class="p-6 rounded-2xl border border-emerald-200 bg-emerald-50/40 text-center">
                            <p class="text-xs font-bold text-emerald-800">Disiplin Siswa Terjaga Baik</p>
                            <p class="text-[11px] text-emerald-600 mt-1">Tidak ditemukan siswa dengan catatan alfa atau skor kepatuhan di bawah 75% pada rentang ini.</p>
                        </div>
                    @else
                        <div class="divide-y divide-slate-100 border border-slate-200 rounded-2xl overflow-hidden">
                            @foreach($studentsAtRisk as $s)
                                <div class="p-3 bg-white flex items-center justify-between gap-3 text-xs">
                                    <div class="min-w-0">
                                        <p class="font-extrabold text-slate-900 truncate">{{ $s['student_name'] }} <span class="text-slate-400 font-normal">({{ $s['class_name'] }})</span></p>
                                        <p class="text-[11px] text-slate-500 truncate">{{ $s['company_name'] }} &bull; Pembimbing: {{ $s['teacher_name'] }}</p>
                                    </div>
                                    <div class="flex items-center gap-2 shrink-0">
                                        @if($s['alfa_count'] > 0)
                                            <x-badge variant="danger" size="xs">{{ $s['alfa_count'] }} Alfa</x-badge>
                                        @endif
                                        <span class="font-mono font-bold text-slate-700">{{ $s['compliance_score'] ?? '-' }}%</span>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

</div>

<script>
    function toggleCustomDateRange(selectOrPreset) {
        const preset = typeof selectOrPreset === 'string' ? selectOrPreset : selectOrPreset.value;
        const container = document.getElementById('custom-date-inputs');
        if (container) {
            if (preset === 'custom') {
                container.classList.remove('opacity-75');
            } else {
                container.classList.add('opacity-75');
            }
        }
        if (typeof selectOrPreset !== 'string' && preset !== 'custom' && selectOrPreset.form) {
            selectOrPreset.form.submit();
        }
    }

    function switchAnalyticsTab(tabName) {
        document.querySelectorAll('.tab-panel').forEach((panel) => {
            panel.classList.add('hidden');
        });
        document.querySelectorAll('.tab-btn').forEach((btn) => {
            btn.classList.remove('bg-[#0B2B25]', 'text-[#C6F26B]', 'shadow-xs');
            btn.classList.add('bg-white', 'text-slate-600', 'border', 'border-slate-200', 'hover:bg-slate-50');
        });

        const targetPanel = document.getElementById('tab-panel-' + tabName);
        const targetBtn = document.querySelector('[data-tab-btn="' + tabName + '"]');
        if (targetPanel) targetPanel.classList.remove('hidden');
        if (targetBtn) {
            targetBtn.classList.remove('bg-white', 'text-slate-600', 'border', 'border-slate-200', 'hover:bg-slate-50');
            targetBtn.classList.add('bg-[#0B2B25]', 'text-[#C6F26B]', 'shadow-xs');
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        switchAnalyticsTab(@json($defaultTab));
        document.addEventListener('click', (event) => {
            const wrap = document.getElementById('export-dropdown-wrap');
            const menu = document.getElementById('export-menu');
            if (wrap && menu && !wrap.contains(event.target)) {
                menu.classList.add('hidden');
            }
        });
    });
</script>
@endsection
