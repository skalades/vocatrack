@props([
    'analytics',
    'portal' => 'admin',
    'majors' => collect(),
    'scopedMajor' => null,
    'headedMajors' => null,
])

@php
    $isKajur = $portal === 'kajur';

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

    $indexRoute = $isKajur ? 'kajur.compliance-analytics' : 'adminsekolah.compliance-analytics';
    $exportRoute = $isKajur ? 'kajur.compliance-analytics.export' : 'adminsekolah.compliance-analytics.export';
    $pdfRoute = $isKajur ? 'kajur.compliance-analytics.pdf' : 'adminsekolah.compliance-analytics.pdf';
    $studentRecapPdfRoute = $isKajur ? 'kajur.compliance-analytics.student-recap-pdf' : 'adminsekolah.compliance-analytics.student-recap-pdf';
    $monitoringRoute = $isKajur ? 'kajur.attendance' : 'adminsekolah.attendance-monitoring';
    $monitoringButtonLabel = $isKajur ? 'Monitoring Presensi' : 'Monitoring Harian';
    $interventionLinkLabel = $isKajur ? 'Monitoring Presensi' : 'Eskalasi Harian';

    $resolvedHeadedMajors = $headedMajors ?? ($headedMajorsList ?? collect([$scopedMajor])->filter());
    $majorDisplay = $scopedMajor
        ? (($scopedMajor->code ? $scopedMajor->code . ' — ' : '') . $scopedMajor->name)
        : 'Jurusan';

    $headerTitle = $isKajur
        ? 'Analitik Kepatuhan Kelas & Guru Jurusan ' . ($scopedMajor?->code ?: ($scopedMajor?->name ?? ''))
        : 'Analitik Kepatuhan Kelas & Guru Pembimbing';
    $headerSubtitle = $isKajur
        ? 'Audit kepatuhan kelas jurusan ' . ($scopedMajor?->name ?? '') . ' secara adil berdasarkan tanggal mulai PKL efektif tiap perusahaan, pola shift/libur, serta evaluasi keaktifan guru pembimbing.'
        : 'Audit kepatuhan kelas secara adil berdasarkan tanggal mulai PKL efektif tiap perusahaan, pola shift/libur, serta deteksi guru pembimbing yang paling patuh maupun pasif.';
    $headerBadge = $isKajur ? 'ANALITIK JURUSAN' : 'ANALITIK EKSEKUTIF';
    $attendanceKpiTitle = $isKajur ? 'Kehadiran Efektif Jurusan' : 'Kehadiran Efektif Sekolah';

    $exportParams = $isKajur
        ? array_filter(
            request()->only(['pkl_period_id', 'headed_major_id', 'range_preset', 'start_date', 'end_date', 'teacher_status']),
            fn ($v) => $v !== null && $v !== ''
        )
        : request()->only(['pkl_period_id', 'major_id', 'range_preset', 'start_date', 'end_date', 'teacher_status']);

    $resetParams = ($isKajur && request()->filled('headed_major_id'))
        ? ['headed_major_id' => request('headed_major_id')]
        : [];

    $defaultTab = ($analytics['teacher_status'] ?? 'all') !== 'all' ? 'teachers' : 'classes';
@endphp

<div class="w-full space-y-6">

    <x-page-header
        :title="$headerTitle"
        :subtitle="$headerSubtitle"
        :badge="$headerBadge"
    >
        <x-button type="button" variant="secondary" size="sm" onclick="window.location.href='{{ route($monitoringRoute) }}'">
            {{ $monitoringButtonLabel }}
        </x-button>

        <div class="relative inline-block" id="pdf-export-dropdown-wrap" data-header-dropdown>
            <x-button type="button" variant="secondary" size="sm" onclick="document.getElementById('export-menu')?.classList.add('hidden'); document.getElementById('pdf-export-menu').classList.toggle('hidden')">
                <span>Unduh Laporan PDF</span>
                <svg class="w-3.5 h-3.5 opacity-70" fill="none" stroke="currentColor" stroke-width="2.3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
            </x-button>
            <div id="pdf-export-menu" class="hidden absolute left-0 sm:left-auto sm:right-0 mt-2 w-72 max-w-[calc(100vw-2rem)] rounded-2xl bg-white border border-slate-200 shadow-2xl py-1.5 z-50 text-slate-700 text-left whitespace-normal">
                <a href="{{ route($studentRecapPdfRoute, $exportParams) }}"
                   class="block px-4 py-2.5 hover:bg-emerald-50/70 transition-colors border-b border-slate-100">
                    <span class="block text-xs font-extrabold text-[#0B2B25]">Rekap &amp; Histori Lengkap Siswa (PDF)</span>
                    <span class="block text-[10.5px] text-slate-500 mt-0.5 leading-snug">Perusahaan, siswa, pembimbing, absen masuk/pulang, izin/sakit, jurnal + breakdown histori per siswa</span>
                </a>
                <a href="{{ route($pdfRoute, $exportParams) }}"
                   class="block px-4 py-2.5 hover:bg-slate-50 transition-colors">
                    <span class="block text-xs font-bold text-slate-800">Laporan Analitik Eksekutif (PDF)</span>
                    <span class="block text-[10.5px] text-slate-500 mt-0.5 leading-snug">Peringkat kepatuhan kelas, evaluasi guru pembimbing &amp; mitra DU/DI</span>
                </a>
            </div>
        </div>

        <div class="relative inline-block" id="export-dropdown-wrap" data-header-dropdown>
            <x-button type="button" variant="lime" size="sm" onclick="document.getElementById('pdf-export-menu')?.classList.add('hidden'); document.getElementById('export-menu').classList.toggle('hidden')">
                Ekspor CSV
            </x-button>
            <div id="export-menu" class="hidden absolute right-0 mt-2 w-56 rounded-2xl bg-white border border-slate-200 shadow-2xl py-1.5 z-50 text-slate-700 text-left whitespace-normal">
                <a href="{{ route($exportRoute, array_merge($exportParams, ['scope' => 'classes'])) }}"
                   class="block px-4 py-2 text-xs font-semibold hover:bg-slate-50">
                    Rekap Kepatuhan Kelas
                </a>
                <a href="{{ route($exportRoute, array_merge($exportParams, ['scope' => 'teachers'])) }}"
                   class="block px-4 py-2 text-xs font-semibold hover:bg-slate-50">
                    Evaluasi Guru Pembimbing
                </a>
                <a href="{{ route($exportRoute, array_merge($exportParams, ['scope' => 'companies'])) }}"
                   class="block px-4 py-2 text-xs font-semibold hover:bg-slate-50">
                    Jadwal &amp; Kepatuhan DU/DI
                </a>
            </div>
        </div>
    </x-page-header>

    <!-- Filter Bar -->
    <div class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 p-3 sm:p-4 shadow-xs space-y-2.5 sm:space-y-3">
        <div class="admin-mobile-flex items-center justify-between gap-2">
            <div class="min-w-0 text-[11px] font-semibold text-slate-600 truncate">
                Rentang: <strong class="text-slate-900">{{ $window['start']->isoFormat('D MMM') }} – {{ $window['end']->isoFormat('D MMM Y') }}</strong>
            </div>
            <button type="button"
                    onclick="document.getElementById('analytics-filter-form').classList.toggle('is-open')"
                    class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-bold shrink-0 cursor-pointer">
                Filter &amp; Periode
            </button>
        </div>

        <form id="analytics-filter-form" method="GET" action="{{ route($indexRoute) }}" class="admin-filter-panel grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5 sm:gap-3 items-end">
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

            @if($isKajur)
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Cakupan Jurusan</label>
                    @if($resolvedHeadedMajors->count() > 1)
                        <select name="headed_major_id" onchange="this.form.submit()" class="w-full text-xs font-extrabold px-3 py-2 rounded-xl border border-emerald-200 bg-emerald-50/70 text-[#0B2B25] focus:bg-white focus:border-emerald-600 focus:ring-emerald-600">
                            @foreach($resolvedHeadedMajors as $hm)
                                <option value="{{ $hm->id }}" {{ (int) ($scopedMajor?->id) === (int) $hm->id ? 'selected' : '' }}>
                                    {{ $hm->code ? $hm->code . ' — ' : '' }}{{ $hm->name }}
                                </option>
                            @endforeach
                        </select>
                    @else
                        <div class="w-full text-xs font-extrabold px-3 py-2 rounded-xl border border-emerald-200 bg-emerald-50/70 text-[#0B2B25] truncate" title="{{ $majorDisplay }}">
                            {{ $majorDisplay }}
                        </div>
                    @endif
                </div>
            @else
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Jurusan</label>
                    <select name="major_id" onchange="this.form.submit()" class="w-full text-xs font-semibold px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="all">Semua Jurusan</option>
                        @foreach($majors as $majorItem)
                            <option value="{{ $majorItem->id }}" {{ (string) $analytics['major_id'] === (string) $majorItem->id ? 'selected' : '' }}>
                                {{ $majorItem->code ? $majorItem->code . ' — ' : '' }}{{ $majorItem->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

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
                <a href="{{ route($indexRoute, $resetParams) }}" class="px-3 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50">
                    Reset
                </a>
            </div>
        </form>

        <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100 text-[11px] text-slate-600">
            <div>
                Rentang aktif: <strong>{{ $window['start']->isoFormat('D MMM Y') }}</strong> s/d <strong>{{ $window['end']->isoFormat('D MMM Y') }}</strong> ({{ $window['total_days'] }} hari).
                Perhitungan hanya mengikutsertakan siswa pada DU/DI yang sudah berstatus <strong>Mulai PKL</strong>.
            </div>
            <div class="font-bold text-slate-700">
                {{ $summary['started_companies_count'] }}/{{ $summary['total_companies_count'] }} Perusahaan Sudah Mulai PKL
            </div>
        </div>
    </div>

    <!-- KPI Cards (Clean typographic cards without decorative icon boxes) -->
    <div class="admin-kpi-grid grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4">
        <x-stat-card
            title="Kelas Paling Patuh"
            :value="$summary['top_class'] ? $summary['top_class']['class_name'] : 'Belum Ada'"
            :subtitle="$summary['top_class'] ? ('Skor ' . $summary['top_class']['compliance_score'] . '% • Hadir ' . $summary['top_class']['attendance_rate'] . '% • Jurnal ' . $summary['top_class']['journal_rate'] . '%') : 'Menunggu jadwal mulai efektif perusahaan'"
            color="forest"
        />

        <x-stat-card
            :title="$attendanceKpiTitle"
            :value="$summary['overall_attendance_rate'] !== null ? ($summary['overall_attendance_rate'] . '%') : '-'"
            :subtitle="$summary['started_students_count'] . ' siswa wajib aktif • ' . $summary['not_started_students_count'] . ' belum mulai PKL'"
            color="emerald"
        />

        <x-stat-card
            title="Kepatuhan Jurnal Harian"
            :value="$summary['overall_journal_rate'] !== null ? ($summary['overall_journal_rate'] . '%') : '-'"
            :subtitle="'Ketepatan waktu masuk: ' . ($summary['overall_punctuality_rate'] !== null ? $summary['overall_punctuality_rate'] . '%' : '-')"
            color="blue"
        />

        <x-stat-card
            title="Guru Patuh vs Pasif"
            :value="$summary['compliant_teachers_count'] . ' / ' . $summary['passive_teachers_count']"
            :subtitle="'Dari ' . $summary['active_workload_teachers_count'] . ' guru yang memiliki beban bimbingan aktif'"
            :color="$summary['passive_teachers_count'] > 0 ? 'amber' : 'emerald'"
        />
    </div>

    <!-- Panduan & Metodologi Perhitungan -->
    <details class="group bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <summary class="px-3.5 sm:px-5 py-3 sm:py-3.5 cursor-pointer list-none flex items-center justify-between gap-2.5 sm:gap-3 hover:bg-slate-50/70 transition-colors">
            <div class="min-w-0">
                <span class="text-xs font-extrabold text-slate-900 block sm:inline">Panduan &amp; Rumus Penilaian Analitik</span>
                <span class="text-[11px] sm:text-xs text-slate-500 sm:ml-2 block sm:inline line-clamp-1 sm:line-clamp-none">Klik untuk melihat cara sistem menghitung jadwal mulai efektif perusahaan, skor kelas, dan kategori guru patuh/pasif.</span>
            </div>
            <span class="text-[11px] font-bold text-[#0B2B25] bg-[#EEF6DF] border border-[#CDE4A3] px-2.5 py-1 rounded-lg shrink-0 group-open:hidden">
                Lihat Penjelasan
            </span>
            <span class="text-[11px] font-bold text-slate-600 bg-slate-100 px-2.5 py-1 rounded-lg shrink-0 hidden group-open:inline-block">
                Tutup
            </span>
        </summary>
        <div class="ca-spotlight-grid px-5 pb-5 pt-2 border-t border-slate-100 grid grid-cols-1 md:grid-cols-3 gap-4 text-xs text-slate-600 leading-relaxed">
            <div class="p-3.5 rounded-xl bg-slate-50/80 border border-slate-200/70 space-y-1.5">
                <h4 class="font-extrabold text-slate-900">1. Jadwal Mulai Efektif Perusahaan</h4>
                <p>
                    Setiap siswa hanya diwajibkan absen dan mengisi jurnal jika perusahaannya sudah berstatus <strong>Mulai PKL</strong>.
                    Tanggal mulai efektif dihitung berurutan dari: <em>Tanggal Mulai Khusus Siswa &rarr; Tanggal Mulai Default Perusahaan &rarr; Awal Periode PKL</em>.
                </p>
                <p class="text-[11px] text-slate-500">
                    Hari libur sekolah, hari off shift/grup kerja, dan izin/sakit yang disetujui otomatis dikecualikan dari pembagi agar perbandingan antar kelas adil.
                </p>
            </div>

            <div class="p-3.5 rounded-xl bg-slate-50/80 border border-slate-200/70 space-y-1.5">
                <h4 class="font-extrabold text-slate-900">2. Rumus Skor Kepatuhan Kelas (0–100%)</h4>
                <ul class="space-y-1 text-[11px]">
                    <li><strong>40% Kehadiran Efektif:</strong> Hadir/terlambat/dinas dibagi total hari wajib non-izin.</li>
                    <li><strong>25% Ketepatan Waktu:</strong> Proporsi hadir tepat waktu dibanding terlambat.</li>
                    <li><strong>25% Jurnal Harian:</strong> Jurnal terkirim (non-draft) pada hari kerja wajib.</li>
                    <li><strong>10% Absen Pulang:</strong> Siswa yang melakukan check-out setelah check-in.</li>
                </ul>
                <p class="text-[11px] text-slate-500">
                    Kategori: <strong>Patuh</strong> (&ge; 85%), <strong>Cukup</strong> (70–84,9%), <strong>Perhatian</strong> (&lt; 70%).
                </p>
            </div>

            <div class="p-3.5 rounded-xl bg-slate-50/80 border border-slate-200/70 space-y-1.5">
                <h4 class="font-extrabold text-slate-900">3. Kriteria Guru Patuh vs Pasif</h4>
                <ul class="space-y-1 text-[11px]">
                    <li><strong>35% Review Jurnal:</strong> Ketuntasan review jurnal yang sudah masuk tahap guru (jurnal yang masih tertahan di DU/DI tidak membebani guru).</li>
                    <li><strong>25% Supervisi:</strong> Realisasi target kunjungan monitoring lapangan.</li>
                    <li><strong>15% Respon Izin/Sakit:</strong> Persentase permohonan izin/sakit yang telah diproses.</li>
                    <li><strong>25% Kepatuhan Siswa:</strong> Rata-rata skor kepatuhan siswa bimbingannya.</li>
                </ul>
                <p class="text-[11px] text-slate-500">
                    Penalti diberikan jika ada jurnal menumpuk tanpa aksi review, kendala SOS terbengkalai, atau eskalasi admin berulang. Guru dengan siswa yang belum mulai PKL ditandai <strong>Belum Ada Beban Aktif</strong>.
                </p>
            </div>
        </div>
    </details>

    <!-- Spotlight Grid: Kelas & Guru -->
    <div class="ca-spotlight-grid grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Spotlight Kelas -->
        <x-card
            title="Ringkasan Peringkat Kelas"
            subtitle="Kelas dengan kepatuhan tertinggi dan kelas yang perlu pendampingan wali kelas / pembimbing"
        >
            <x-slot:headerActions>
                <button type="button" onclick="switchAnalyticsTab('classes')" class="text-xs font-bold text-indigo-600 hover:text-indigo-700 cursor-pointer">
                    Lihat Tabel Lengkap &rarr;
                </button>
            </x-slot:headerActions>

            @if($scoredClasses->isEmpty())
                <x-empty-state
                    title="Belum Ada Kelas dengan PKL Efektif Berjalan"
                    description="Skor kepatuhan kelas otomatis muncul setelah perusahaan mitra menandai PKL sudah dimulai dan memiliki hari kerja efektif."
                />
            @else
                <div class="ca-spotlight-grid grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="rounded-2xl border border-emerald-200/80 bg-emerald-50/40 p-4 space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-extrabold uppercase tracking-wider text-emerald-800">Top 3 Paling Patuh</span>
                            <x-badge variant="success" size="xs" :dot="false">Terbaik</x-badge>
                        </div>
                        <div class="space-y-2.5">
                            @foreach($topClasses as $idx => $cls)
                                <div class="bg-white rounded-xl p-3 border border-emerald-100 shadow-2xs">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="min-w-0">
                                            <p class="text-xs font-extrabold text-slate-900 truncate">#{{ $idx + 1 }} {{ $cls['class_name'] }}</p>
                                            <p class="text-[10px] text-slate-500 truncate">{{ $cls['major_code'] }} &bull; {{ $cls['started_students_count'] }} siswa aktif &bull; {{ $cls['effective_work_days'] }} hari wajib</p>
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
                            <x-badge variant="danger" size="xs" :dot="false">Prioritas</x-badge>
                        </div>
                        <div class="space-y-2.5">
                            @foreach($attentionClasses as $cls)
                                @php $isLow = $cls['compliance_score'] < 75; @endphp
                                <div class="bg-white rounded-xl p-3 border {{ $isLow ? 'border-rose-200' : 'border-slate-200' }} shadow-2xs">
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
            title="Ringkasan Guru Pembimbing (Patuh vs Pasif)"
            subtitle="Menampilkan guru paling responsif dan guru dengan antrean tugas / kepasifan pembimbingan"
        >
            <x-slot:headerActions>
                <button type="button" onclick="switchAnalyticsTab('teachers')" class="text-xs font-bold text-indigo-600 hover:text-indigo-700 cursor-pointer">
                    Lihat Semua Guru &rarr;
                </button>
            </x-slot:headerActions>

            @if($allTeachers->where('status', '!=', 'belum_aktif')->isEmpty())
                <x-empty-state
                    title="Belum Ada Aktivitas Beban Guru"
                    description="Evaluasi keaktifan guru pembimbing aktif setelah siswa bimbingannya mulai PKL atau mendapat penugasan supervisi."
                />
            @else
                <div class="ca-spotlight-grid grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="rounded-2xl border border-emerald-200/80 bg-emerald-50/40 p-4 space-y-2.5">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-extrabold uppercase tracking-wider text-emerald-800">Paling Patuh &amp; Aktif</span>
                            <x-badge variant="success" size="xs" :dot="false">{{ $topTeachers->count() }} Guru</x-badge>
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
                            <x-badge variant="warning" size="xs" :dot="false">{{ $passiveTeachers->count() }} Guru</x-badge>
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
                                        {{ $t['passivity_reasons'][0] }}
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
    <div class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="px-3 sm:px-5 pt-3 sm:pt-4 pb-2.5 sm:pb-3 border-b border-slate-100 flex items-center justify-between gap-2 bg-slate-50/60">
            <div class="flex lg:flex-wrap items-center gap-1.5 sm:gap-2 overflow-x-auto no-scrollbar w-full" role="tablist">
                <button type="button" data-tab-btn="classes" onclick="switchAnalyticsTab('classes')"
                        class="tab-btn shrink-0 px-3 py-1.5 sm:px-3.5 sm:py-2 rounded-xl text-[11px] sm:text-xs font-bold transition-all cursor-pointer">
                    Kelas
                    <span class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] bg-black/10">{{ $classes->count() }}</span>
                </button>
                <button type="button" data-tab-btn="teachers" onclick="switchAnalyticsTab('teachers')"
                        class="tab-btn shrink-0 px-3 py-1.5 sm:px-3.5 sm:py-2 rounded-xl text-[11px] sm:text-xs font-bold transition-all cursor-pointer">
                    Guru
                    <span class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] bg-black/10">{{ $teachers->count() }}</span>
                </button>
                <button type="button" data-tab-btn="companies" onclick="switchAnalyticsTab('companies')"
                        class="tab-btn shrink-0 px-3 py-1.5 sm:px-3.5 sm:py-2 rounded-xl text-[11px] sm:text-xs font-bold transition-all cursor-pointer">
                    DU/DI
                    <span class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] bg-black/10">{{ $companies->count() }}</span>
                </button>
                <button type="button" data-tab-btn="risk" onclick="switchAnalyticsTab('risk')"
                        class="tab-btn shrink-0 px-3 py-1.5 sm:px-3.5 sm:py-2 rounded-xl text-[11px] sm:text-xs font-bold transition-all cursor-pointer">
                    Tren &amp; Risiko
                    @if($studentsAtRisk->count() > 0)
                        <span class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] bg-rose-500 text-white">{{ $studentsAtRisk->count() }}</span>
                    @endif
                </button>
            </div>
        </div>

        <!-- TAB 1: Kelas -->
        <div id="tab-panel-classes" class="tab-panel p-5 space-y-4">
            <div class="rounded-2xl bg-slate-50 border border-slate-200/70 px-4 py-3 text-xs text-slate-600 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                    <strong class="text-slate-900">Cara Membaca Tabel Kelas:</strong>
                    Kolom <em>Hari Wajib</em> adalah total akumulasi hari kerja efektif seluruh siswa yang perusahaannya sudah mulai PKL di kelas tersebut.
                    Kelas dengan perusahaan yang belum mulai PKL tidak dianggap alfa.
                </div>
            </div>

            @if($classes->isEmpty())
                <x-empty-state title="Tidak Ada Data Kelas" description="Belum ada kelas yang terdaftar pada cakupan jurusan ini." />
            @else
                <div class="admin-mobile-grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    @foreach($classes as $index => $cls)
                        @php
                            $tierBadge = match ($cls['tier']) {
                                'patuh' => ['variant' => 'success', 'label' => 'Patuh'],
                                'cukup' => ['variant' => 'warning', 'label' => 'Cukup'],
                                'perlu_perhatian' => ['variant' => 'danger', 'label' => 'Perhatian'],
                                default => ['variant' => 'neutral', 'label' => 'Belum Mulai'],
                            };
                        @endphp
                        <div class="rounded-2xl border border-slate-200/80 bg-white p-3 space-y-2 shadow-2xs">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="text-xs font-extrabold text-slate-900 truncate">
                                        {{ $cls['compliance_score'] !== null ? '#' . ($index + 1) . ' ' : '' }}{{ $cls['class_name'] }}
                                    </div>
                                    <div class="text-[10.5px] text-slate-500 truncate">{{ $cls['major_code'] }} &bull; Wali: {{ $cls['homeroom_teacher_name'] }}</div>
                                </div>
                                <div class="flex items-center gap-1.5 shrink-0">
                                    @if($cls['compliance_score'] !== null)
                                        <span class="text-xs font-black text-slate-900">{{ $cls['compliance_score'] }}%</span>
                                    @endif
                                    <x-badge :variant="$tierBadge['variant']" size="xs" :dot="false">{{ $tierBadge['label'] }}</x-badge>
                                </div>
                            </div>
                            <div class="grid grid-cols-4 gap-1 text-center text-[10px]">
                                <div class="rounded-lg bg-slate-50 p-1.5">
                                    <span class="text-slate-400 block">Hadir</span>
                                    <strong class="text-emerald-700">{{ $cls['attendance_rate'] !== null ? $cls['attendance_rate'] . '%' : '-' }}</strong>
                                </div>
                                <div class="rounded-lg bg-slate-50 p-1.5">
                                    <span class="text-slate-400 block">Tepat</span>
                                    <strong class="text-slate-700">{{ $cls['punctuality_rate'] !== null ? $cls['punctuality_rate'] . '%' : '-' }}</strong>
                                </div>
                                <div class="rounded-lg bg-slate-50 p-1.5">
                                    <span class="text-slate-400 block">Jurnal</span>
                                    <strong class="text-blue-700">{{ $cls['journal_rate'] !== null ? $cls['journal_rate'] . '%' : '-' }}</strong>
                                </div>
                                <div class="rounded-lg bg-slate-50 p-1.5">
                                    <span class="text-slate-400 block">Alfa</span>
                                    <strong class="{{ $cls['alfa_count'] > 0 ? 'text-rose-600' : 'text-slate-500' }}">{{ $cls['alfa_count'] }}</strong>
                                </div>
                            </div>
                            <div class="text-[10px] text-slate-500 flex items-center justify-between">
                                <span>{{ $cls['started_students_count'] }}/{{ $cls['total_placed'] }} siswa mulai</span>
                                <span>{{ $cls['effective_work_days'] }} hari wajib</span>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="admin-desktop-only">
                <x-table-container>
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50/80 text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                <th class="py-3 px-3">#</th>
                                <th class="py-3 px-3">Kelas &amp; Wali Kelas</th>
                                <th class="py-3 px-3">Siswa &amp; Mulai Efektif</th>
                                <th class="py-3 px-3 text-right" title="Total hari kerja wajib seluruh siswa aktif mulai di kelas ini">Hari Wajib</th>
                                <th class="py-3 px-3 text-right" title="Persentase hadir/terlambat/dinas dari hari wajib">Kehadiran</th>
                                <th class="py-3 px-3 text-right" title="Persentase absen masuk tepat waktu (tidak terlambat)">Tepat Waktu</th>
                                <th class="py-3 px-3 text-right" title="Persentase hari wajib yang diisi jurnal non-draft">Jurnal</th>
                                <th class="py-3 px-3 text-right" title="Persentase siswa yang melengkapi absen pulang">Absen Pulang</th>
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
                                                Mulai efektif: {{ \Carbon\Carbon::parse($cls['earliest_effective_start'])->format('d/m/Y') }}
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
                                            <x-badge :variant="$tierBadge['variant']" size="xs" :dot="false">{{ $tierBadge['label'] }}</x-badge>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-table-container>
                </div>
            @endif
        </div>

        <!-- TAB 2: Guru Pembimbing -->
        <div id="tab-panel-teachers" class="tab-panel hidden p-5 space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 rounded-2xl bg-slate-50 border border-slate-200/70 px-4 py-3">
                <div class="text-xs text-slate-600">
                    <strong class="text-slate-900">Evaluasi Guru Pembimbing:</strong>
                    Kolom <em>Jurnal Pending</em> hanya menghitung jurnal yang sudah siap direview guru (jurnal yang masih menunggu pembimbing DU/DI tidak dihitung sebagai tunggakan guru).
                </div>

                <form method="GET" action="{{ route($indexRoute) }}" class="flex items-center gap-2 shrink-0">
                    @foreach(request()->except(['teacher_status', $isKajur ? 'major_id' : null]) as $k => $v)
                        @if(!is_array($v))
                            <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                        @endif
                    @endforeach
                    <select name="teacher_status" onchange="this.form.submit()" class="text-xs font-semibold px-3 py-2 rounded-xl border border-slate-200 bg-white">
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
                <div class="admin-mobile-grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    @foreach($teachers as $t)
                        @php
                            $tVariant = match ($t['status']) {
                                'patuh' => 'success',
                                'cukup' => 'warning',
                                'pasif' => 'danger',
                                default => 'neutral',
                            };
                        @endphp
                        <div class="rounded-2xl border border-slate-200/80 bg-white p-3 space-y-2 shadow-2xs">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="text-xs font-extrabold text-slate-900 truncate">{{ $t['teacher_name'] }}</div>
                                    <div class="text-[10.5px] text-slate-500 truncate">{{ $t['majors_label'] }} &bull; {{ $t['started_students_count'] }}/{{ $t['students_count'] }} siswa</div>
                                </div>
                                <div class="flex items-center gap-1.5 shrink-0">
                                    @if($t['score'] !== null)
                                        <span class="text-xs font-black text-slate-900">{{ $t['score'] }}%</span>
                                    @endif
                                    <x-badge :variant="$tVariant" size="xs" :dot="false">{{ $t['status_label'] }}</x-badge>
                                </div>
                            </div>
                            <div class="grid grid-cols-4 gap-1 text-center text-[10px]">
                                <div class="rounded-lg bg-slate-50 p-1.5">
                                    <span class="text-slate-400 block">Review</span>
                                    <strong class="text-slate-800">{{ $t['journal_review_rate'] !== null ? $t['journal_review_rate'] . '%' : '-' }}</strong>
                                </div>
                                <div class="rounded-lg bg-slate-50 p-1.5">
                                    <span class="text-slate-400 block">Pending</span>
                                    <strong class="{{ $t['pending_journals'] > 0 ? 'text-amber-600' : 'text-slate-500' }}">{{ $t['pending_journals'] }}</strong>
                                </div>
                                <div class="rounded-lg bg-slate-50 p-1.5">
                                    <span class="text-slate-400 block">Supervisi</span>
                                    <strong class="text-slate-800">{{ $t['supervision_rate'] !== null ? $t['supervision_rate'] . '%' : '-' }}</strong>
                                </div>
                                <div class="rounded-lg bg-slate-50 p-1.5">
                                    <span class="text-slate-400 block">Esk/SOS</span>
                                    <strong class="{{ ($t['escalations_count'] + $t['open_incidents']) > 0 ? 'text-rose-600' : 'text-slate-500' }}">{{ $t['escalations_count'] }}/{{ $t['open_incidents'] }}</strong>
                                </div>
                            </div>
                            @if(!empty($t['passivity_reasons']))
                                <p class="text-[10.5px] text-rose-700 bg-rose-50/60 px-2.5 py-1.5 rounded-lg border border-rose-100">{{ $t['passivity_reasons'][0] }}</p>
                            @endif
                            @if($t['teacher_wa_url'])
                                <a href="{{ $t['teacher_wa_url'] }}" target="_blank" rel="noopener"
                                   class="block text-center py-1.5 px-2.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-[11px] font-bold">
                                    Hubungi via WhatsApp
                                </a>
                            @endif
                        </div>
                    @endforeach
                </div>

                <div class="admin-desktop-only">
                <x-table-container>
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50/80 text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                <th class="py-3 px-3">Guru Pembimbing</th>
                                <th class="py-3 px-3 text-right">Siswa Mulai</th>
                                <th class="py-3 px-3 text-right">Review Jurnal</th>
                                <th class="py-3 px-3 text-right">Jurnal Pending</th>
                                <th class="py-3 px-3 text-right">Izin/Sakit Pending</th>
                                <th class="py-3 px-3 text-right">Supervisi</th>
                                <th class="py-3 px-3 text-right">Eskalasi / SOS</th>
                                <th class="py-3 px-3">Diagnosis Kepatuhan</th>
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
                                            <x-badge :variant="$tVariant" size="xs" :dot="false">{{ $t['status_label'] }}</x-badge>
                                        </div>
                                    </td>
                                    <td class="py-3 px-3 text-right">
                                        @if($t['teacher_wa_url'])
                                            <a href="{{ $t['teacher_wa_url'] }}" target="_blank" rel="noopener"
                                               class="inline-flex items-center px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-[11px] font-bold">
                                                WhatsApp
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
                </div>
            @endif
        </div>

        <!-- TAB 3: Perusahaan DU/DI & Jadwal Mulai Efektif -->
        <div id="tab-panel-companies" class="tab-panel hidden p-5 space-y-4">
            <div class="rounded-2xl bg-slate-50 border border-slate-200/70 px-4 py-3 text-xs text-slate-600">
                <strong class="text-slate-900">Jadwal Mulai Efektif &amp; Antrean DU/DI:</strong>
                Menunjukkan perusahaan mana yang sudah menandai PKL dimulai, tanggal mulai efektif siswa di perusahaan tersebut, serta berapa jurnal yang masih tertahan di pembimbing industri (<em>Antrean DU/DI</em>).
            </div>

            @if($companies->isEmpty())
                <x-empty-state title="Belum Ada Penempatan Perusahaan" description="Belum ada perusahaan DU/DI dengan siswa PKL pada filter yang dipilih." />
            @else
                <div class="admin-mobile-grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    @foreach($companies as $c)
                        <div class="rounded-2xl border border-slate-200/80 bg-white p-3 space-y-2 shadow-2xs">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="text-xs font-extrabold text-slate-900 truncate">{{ $c['company_name'] }}</div>
                                    <div class="text-[10.5px] text-slate-500 truncate">{{ $c['work_days_label'] }} &bull; {{ $c['students_count'] }} siswa</div>
                                </div>
                                @if($c['is_pkl_started'])
                                    <x-badge variant="success" size="xs" :dot="false">Mulai</x-badge>
                                @else
                                    <x-badge variant="warning" size="xs" :dot="false">Belum</x-badge>
                                @endif
                            </div>
                            <div class="grid grid-cols-4 gap-1 text-center text-[10px]">
                                <div class="rounded-lg bg-slate-50 p-1.5">
                                    <span class="text-slate-400 block">Hadir</span>
                                    <strong class="text-emerald-700">{{ $c['attendance_rate'] !== null ? $c['attendance_rate'] . '%' : '-' }}</strong>
                                </div>
                                <div class="rounded-lg bg-slate-50 p-1.5">
                                    <span class="text-slate-400 block">Jurnal</span>
                                    <strong class="text-blue-700">{{ $c['journal_rate'] !== null ? $c['journal_rate'] . '%' : '-' }}</strong>
                                </div>
                                <div class="rounded-lg bg-slate-50 p-1.5">
                                    <span class="text-slate-400 block">Antrean</span>
                                    <strong class="{{ $c['pending_dudi_journals'] > 0 ? 'text-amber-600' : 'text-slate-500' }}">{{ $c['requires_industry_approval'] ? $c['pending_dudi_journals'] : 'Bypass' }}</strong>
                                </div>
                                <div class="rounded-lg bg-slate-50 p-1.5">
                                    <span class="text-slate-400 block">Skor</span>
                                    <strong class="text-slate-900">{{ $c['compliance_score'] !== null ? $c['compliance_score'] . '%' : '-' }}</strong>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="admin-desktop-only">
                <x-table-container>
                    <table class="w-full text-left border-collapse">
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
                                            <x-badge variant="success" size="xs" :dot="false">Sudah Mulai</x-badge>
                                        @else
                                            <x-badge variant="warning" size="xs" :dot="false">Belum Mulai</x-badge>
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
                </div>
            @endif
        </div>

        <!-- TAB 4: Tren Harian & Siswa Berisiko -->
        <div id="tab-panel-risk" class="tab-panel hidden p-5 space-y-6">
            <div class="ca-spotlight-grid grid grid-cols-1 lg:grid-cols-2 gap-6">
                <!-- Tren Harian -->
                <div class="space-y-3">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900">Tren Kepatuhan Harian (Maks. 14 Hari Terakhir di Rentang)</h3>
                        <p class="text-xs text-slate-500">Perbandingan jumlah siswa wajib masuk terhadap realisasi kehadiran &amp; pengisian jurnal tiap hari.</p>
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
                            <p class="text-xs text-slate-500">Siswa yang sudah mulai PKL dengan catatan alfa terbanyak atau skor kepatuhan &lt; 75%.</p>
                        </div>
                        <a href="{{ route($monitoringRoute) }}" class="text-xs font-bold text-indigo-600 hover:text-indigo-700 shrink-0">
                            {{ $interventionLinkLabel }} &rarr;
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
                                @php
                                    $studentDetailRoute = !empty($s['student_id'])
                                        ? route($isKajur ? 'kajur.students.show' : 'adminsekolah.students.show', $s['student_id'])
                                        : null;
                                @endphp
                                <div class="p-3 bg-white flex items-center justify-between gap-3 text-xs">
                                    <div class="min-w-0">
                                        @if($studentDetailRoute)
                                            <a href="{{ $studentDetailRoute }}" class="font-extrabold text-slate-900 hover:text-emerald-800 hover:underline truncate block">
                                                {{ $s['student_name'] }} <span class="text-slate-400 font-normal">({{ $s['class_name'] }})</span>
                                            </a>
                                        @else
                                            <p class="font-extrabold text-slate-900 truncate">{{ $s['student_name'] }} <span class="text-slate-400 font-normal">({{ $s['class_name'] }})</span></p>
                                        @endif
                                        <p class="text-[11px] text-slate-500 truncate">{{ $s['company_name'] }} &bull; Pembimbing: {{ $s['teacher_name'] }}</p>
                                    </div>
                                    <div class="flex items-center gap-2 shrink-0">
                                        @if($s['alfa_count'] > 0)
                                            <x-badge variant="danger" size="xs" :dot="false">{{ $s['alfa_count'] }} Alfa</x-badge>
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

            const pdfWrap = document.getElementById('pdf-export-dropdown-wrap');
            const pdfMenu = document.getElementById('pdf-export-menu');
            if (pdfWrap && pdfMenu && !pdfWrap.contains(event.target)) {
                pdfMenu.classList.add('hidden');
            }
        });
    });
</script>
