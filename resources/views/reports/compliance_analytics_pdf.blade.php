<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Komprehensif Analitik Kepatuhan PKL — {{ $school->name ?? 'SMK' }}</title>
    <style>
        @page {
            margin: 1.6cm 1.6cm 1.8cm 1.6cm;
            size: A4 portrait;
        }
        @page :first {
            margin: 0;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            font-size: 9.5pt;
            line-height: 1.4;
            color: #1e293b;
            margin: 0;
            padding: 0;
        }

        /* ================= COVER PAGE ================= */
        .cover-page {
            page-break-after: always;
            width: 100%;
            background-color: transparent;
        }
        .cover-banner {
            background-color: #0B2B25;
            color: #ffffff;
            padding: 32px 38px 28px 38px;
            border-bottom: 6px solid #C6F26B;
        }
        .cover-badge {
            display: inline-block;
            background-color: #C6F26B;
            color: #0B2B25;
            font-size: 8.5pt;
            font-weight: bold;
            letter-spacing: 1.2px;
            text-transform: uppercase;
            padding: 4px 12px;
            border-radius: 12px;
            margin-bottom: 16px;
        }
        .cover-school-table {
            width: 100%;
            border-collapse: collapse;
        }
        .cover-logo-cell {
            width: 96px;
            padding-right: 18px;
            vertical-align: middle;
        }
        .cover-logo-box {
            width: 80px;
            height: 80px;
            background-color: #ffffff;
            border-radius: 12px;
            border-collapse: separate;
        }
        .cover-logo-box td {
            vertical-align: middle;
            text-align: center;
            padding: 5px;
        }
        .cover-school-name {
            font-size: 14pt;
            font-weight: bold;
            color: #ffffff;
            margin: 0 0 3px 0;
            text-transform: uppercase;
        }
        .cover-school-meta {
            font-size: 8.5pt;
            color: #A9C2B9;
            margin: 0;
        }
        .cover-body {
            padding: 34px 40px 20px 40px;
        }
        .cover-kicker {
            font-size: 9pt;
            font-weight: bold;
            color: #166534;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            margin-bottom: 10px;
        }
        .cover-title {
            font-size: 23pt;
            font-weight: bold;
            color: #0B2B25;
            line-height: 1.2;
            margin: 0 0 14px 0;
        }
        .cover-subtitle {
            font-size: 10.5pt;
            color: #475569;
            line-height: 1.55;
            margin: 0 0 28px 0;
        }
        .cover-meta-box {
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-left: 5px solid #0B2B25;
            border-radius: 6px;
            padding: 16px 20px;
            margin-bottom: 26px;
        }
        .cover-meta-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 9.5pt;
        }
        .cover-meta-table td {
            padding: 5px 4px;
            vertical-align: top;
        }
        .cover-meta-label {
            width: 34%;
            font-weight: bold;
            color: #334155;
        }
        .cover-meta-val {
            width: 66%;
            color: #0f172a;
        }
        .cover-kpi-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 8px 0;
            margin: 0 -8px 26px -8px;
        }
        .cover-kpi-cell {
            width: 25%;
            background-color: #F1F5F2;
            border: 1px solid #d1fae5;
            border-radius: 6px;
            padding: 12px 10px;
            text-align: center;
        }
        .cover-kpi-num {
            font-size: 16pt;
            font-weight: bold;
            color: #0B2B25;
            margin-bottom: 3px;
        }
        .cover-kpi-lbl {
            font-size: 7.5pt;
            font-weight: bold;
            text-transform: uppercase;
            color: #475569;
        }
        .cover-toc {
            border-top: 1px solid #e2e8f0;
            padding-top: 16px;
        }
        .cover-toc-title {
            font-size: 9pt;
            font-weight: bold;
            text-transform: uppercase;
            color: #0B2B25;
            margin-bottom: 8px;
            letter-spacing: 0.5px;
        }
        .cover-toc-list {
            margin: 0;
            padding-left: 16px;
            font-size: 9pt;
            color: #334155;
            line-height: 1.65;
        }
        .cover-footer {
            margin: 26px 40px 0 40px;
            border-top: 1px solid #cbd5e1;
            padding-top: 10px;
            font-size: 8pt;
            color: #64748b;
        }

        /* ================= CONTENT PAGES ================= */
        .page-header-strip {
            width: 100%;
            border-bottom: 2px solid #0B2B25;
            padding-bottom: 6px;
            margin-bottom: 14px;
            font-size: 8pt;
            color: #475569;
        }
        .section-heading {
            font-size: 11.5pt;
            font-weight: bold;
            color: #0B2B25;
            margin: 14px 0 4px 0;
            padding: 5px 10px;
            background-color: #EEF6DF;
            border-left: 4px solid #0B2B25;
            page-break-after: avoid;
        }
        .section-desc {
            font-size: 8.5pt;
            color: #475569;
            margin: 0 0 10px 0;
            page-break-after: avoid;
        }
        .summary-grid-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px;
            margin: 0 -6px 12px -6px;
        }
        .summary-card {
            width: 50%;
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 5px;
            padding: 10px 12px;
            vertical-align: top;
        }
        .summary-card-title {
            font-size: 8pt;
            font-weight: bold;
            text-transform: uppercase;
            color: #64748b;
            margin-bottom: 4px;
        }
        .summary-card-main {
            font-size: 11pt;
            font-weight: bold;
            color: #0B2B25;
            margin-bottom: 2px;
        }
        .summary-card-sub {
            font-size: 8pt;
            color: #475569;
        }
        .method-box {
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 5px;
            padding: 10px 12px;
            font-size: 8.3pt;
            color: #334155;
            margin-bottom: 14px;
        }
        .method-box ul {
            margin: 4px 0 0 0;
            padding-left: 16px;
        }
        .method-box li {
            margin-bottom: 2px;
        }
        .data-table {
            width: 100%;
            table-layout: fixed;
            word-wrap: break-word;
            border-collapse: collapse;
            font-size: 7.6pt;
            margin-bottom: 14px;
        }
        .data-table thead {
            display: table-header-group;
        }
        .data-table tr {
            page-break-inside: avoid;
        }
        .data-table th, .data-table td {
            border: 1px solid #cbd5e1;
            padding: 5px 6px;
            vertical-align: top;
        }
        .data-table th {
            background-color: #0B2B25;
            color: #ffffff;
            font-weight: bold;
            text-align: left;
            font-size: 7.5pt;
        }
        .data-table tbody tr:nth-child(even) {
            background-color: #f8fafc;
        }
        .text-right {
            text-align: right !important;
        }
        .text-center {
            text-align: center !important;
        }
        .font-bold {
            font-weight: bold;
        }
        .muted {
            color: #64748b;
            font-size: 7pt;
        }
        .badge {
            display: inline-block;
            padding: 2px 6px;
            border-radius: 8px;
            font-size: 6.8pt;
            font-weight: bold;
            text-transform: uppercase;
        }
        .badge-success {
            background-color: #dcfce7;
            color: #166534;
        }
        .badge-warning {
            background-color: #fef3c7;
            color: #92400e;
        }
        .badge-danger {
            background-color: #fee2e2;
            color: #991b1b;
        }
        .badge-neutral {
            background-color: #e2e8f0;
            color: #334155;
        }
        .callout-warn {
            background-color: #fffbeb;
            border: 1px solid #fcd34d;
            border-left: 4px solid #d97706;
            padding: 8px 12px;
            border-radius: 4px;
            font-size: 8pt;
            margin-bottom: 14px;
            page-break-inside: avoid;
        }
        .page-break {
            page-break-before: always;
        }
        .signature-wrap {
            margin-top: 22px;
            page-break-inside: avoid;
        }
        .signature-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 9pt;
        }
        .signature-table td {
            width: 50%;
            text-align: center;
            vertical-align: top;
            padding: 6px;
        }
        .sig-space {
            height: 54px;
        }
        .math-symbol {
            font-family: 'DejaVu Sans', sans-serif;
        }
    </style>
</head>
<body>
@include('reports.partials.watermark')
@php
    $summary = $analytics['summary'];
    $window = $analytics['window'];
    $classes = $analytics['classes'];
    $companies = $analytics['companies'];
    $teachers = $analytics['teachers'];
    $dailyTrend = $analytics['daily_trend'];
    $studentsAtRisk = $analytics['students_at_risk'];
    $passiveTeachers = $teachers->whereIn('status', ['pasif'])->values();
    $resolvedLogoUri = $logoUri ?? ($logoPath ?? null);
@endphp

<!-- ==================== COVER PAGE ==================== -->
<div class="cover-page">
    <div class="cover-banner">
        <span class="cover-badge">Laporan Resmi Analitik PKL</span>
        <table class="cover-school-table">
            <tr>
                @if($resolvedLogoUri)
                    <td class="cover-logo-cell">
                        <table class="cover-logo-box">
                            <tr>
                                <td>
                                    <img src="{{ $resolvedLogoUri }}" alt="Logo Sekolah" style="width: {{ $logoWidth ?? 68 }}px; height: {{ $logoHeight ?? 68 }}px;">
                                </td>
                            </tr>
                        </table>
                    </td>
                @endif
                <td style="vertical-align: middle;">
                    <p class="cover-school-name">{{ $school->name ?? 'SMK Terpadu' }}</p>
                    <p class="cover-school-meta">
                        NPSN: {{ $school->npsn ?? '-' }} &bull; {{ $school->address ?? '-' }}
                    </p>
                    <p class="cover-school-meta">
                        Telp: {{ $school->phone ?? '-' }} &bull; Email: {{ $school->email ?? '-' }}
                    </p>
                </td>
            </tr>
        </table>
    </div>

    <div class="cover-body">
        <div class="cover-kicker">Dokumen Evaluasi &amp; Pengawasan Manajemen</div>
        <h1 class="cover-title">LAPORAN KOMPREHENSIF ANALITIK KEPATUHAN PKL</h1>
        <p class="cover-subtitle">
            Rekapitulasi menyeluruh mengenai tingkat kepatuhan kelas berdasarkan jadwal mulai PKL efektif per perusahaan,
            evaluasi keaktifan dan kepasifan guru pembimbing, status mitra DU/DI, serta deteksi dini siswa yang membutuhkan intervensi.
        </p>

        <div class="cover-meta-box">
            <table class="cover-meta-table">
                <tr>
                    <td class="cover-meta-label">Periode PKL</td>
                    <td class="cover-meta-val">: {{ $analytics['selected_period']?->name ?? 'Semua Periode Aktif' }}</td>
                </tr>
                <tr>
                    <td class="cover-meta-label">Cakupan Jurusan</td>
                    <td class="cover-meta-val">: {{ $majorLabel }}</td>
                </tr>
                <tr>
                    <td class="cover-meta-label">Rentang Tanggal Evaluasi</td>
                    <td class="cover-meta-val">: {{ $window['start']->isoFormat('D MMMM Y') }} s/d {{ $window['end']->isoFormat('D MMMM Y') }} ({{ $window['total_days'] }} hari)</td>
                </tr>
                <tr>
                    <td class="cover-meta-label">Filter Status Guru</td>
                    <td class="cover-meta-val">: {{ $teacherStatusLabel }}</td>
                </tr>
                <tr>
                    <td class="cover-meta-label">Tanggal &amp; Waktu Cetak</td>
                    <td class="cover-meta-val">: {{ $generatedAt->isoFormat('dddd, D MMMM Y HH:mm') }} WIB</td>
                </tr>
                <tr>
                    <td class="cover-meta-label">Dicetak Oleh</td>
                    <td class="cover-meta-val">: {{ $generatedBy }}</td>
                </tr>
            </table>
        </div>

        <table class="cover-kpi-table">
            <tr>
                <td class="cover-kpi-cell">
                    <div class="cover-kpi-num">{{ $summary['started_students_count'] }}</div>
                    <div class="cover-kpi-lbl">Siswa Wajib Aktif</div>
                </td>
                <td class="cover-kpi-cell">
                    <div class="cover-kpi-num">{{ $summary['overall_attendance_rate'] !== null ? $summary['overall_attendance_rate'] . '%' : '-' }}</div>
                    <div class="cover-kpi-lbl">Kehadiran Efektif</div>
                </td>
                <td class="cover-kpi-cell">
                    <div class="cover-kpi-num">{{ $summary['overall_journal_rate'] !== null ? $summary['overall_journal_rate'] . '%' : '-' }}</div>
                    <div class="cover-kpi-lbl">Kepatuhan Jurnal</div>
                </td>
                <td class="cover-kpi-cell">
                    <div class="cover-kpi-num">{{ $summary['compliant_teachers_count'] }} / {{ $summary['passive_teachers_count'] }}</div>
                    <div class="cover-kpi-lbl">Guru Patuh / Pasif</div>
                </td>
            </tr>
        </table>

        <div class="cover-toc">
            <div class="cover-toc-title">Daftar Isi Laporan</div>
            <ol class="cover-toc-list">
                <li>Ringkasan Eksekutif &amp; Metodologi Perhitungan Berbasis Jadwal Efektif Perusahaan</li>
                <li>Peringkat Kepatuhan per Kelas &amp; Rombongan Belajar ({{ $classes->count() }} Kelas)</li>
                <li>Evaluasi Kinerja Guru Pembimbing: Patuh vs Pasif ({{ $teachers->count() }} Guru)</li>
                <li>Jadwal Mulai Efektif, Pola Kerja, &amp; Kepatuhan Mitra DU/DI ({{ $companies->count() }} Perusahaan)</li>
                <li>Tren Kepatuhan Harian &amp; Daftar Siswa Membutuhkan Intervensi</li>
            </ol>
        </div>
    </div>

    <div class="cover-footer">
        <table style="width: 100%; border-collapse: collapse;">
            <tr>
                <td style="text-align: left; vertical-align: middle;">
                    Dihasilkan secara otomatis oleh Sistem Informasi PKL {{ $systemName ?? 'VokaTrack' }}
                </td>
                <td style="text-align: right; vertical-align: middle;">
                    <span style="color: #64748b; vertical-align: middle;">Aplikasi ini dibuat oleh</span>
                    <span style="display: inline-block; background-color: #0B2B25; color: #ffffff; padding: 3px 8px; border-radius: 6px; margin-left: 4px; vertical-align: middle;">
                        @if(!empty($nadirLogoPath))
                            <img src="{{ $nadirLogoPath }}" alt="Nadir Labs" style="height: 10px; width: auto; vertical-align: middle;">
                        @else
                            <strong style="font-size: 8pt; letter-spacing: 0.8px;">NADIR</strong>
                        @endif
                    </span>
                </td>
            </tr>
        </table>
    </div>
</div>

<!-- ==================== HALAMAN 2: RINGKASAN & METODOLOGI ==================== -->
<div class="page-header-strip">
    <table style="width: 100%; border-collapse: collapse;">
        <tr>
            <td><strong>{{ $school->name ?? 'SMK' }}</strong> — Laporan Analitik Kepatuhan PKL</td>
            <td style="text-align: right;">Periode Evaluasi: {{ $window['start']->format('d/m/Y') }} – {{ $window['end']->format('d/m/Y') }}</td>
        </tr>
    </table>
</div>

<div class="section-heading">1. Ringkasan Eksekutif &amp; Metodologi Penilaian</div>
<p class="section-desc">
    Ikhtisar performa kepatuhan sekolah selama rentang evaluasi serta dasar perhitungan yang digunakan agar perbandingan antar kelas, perusahaan, dan guru pembimbing berlangsung adil.
</p>

<table class="summary-grid-table">
    <tr>
        <td class="summary-card">
            <div class="summary-card-title">Kelas Paling Patuh</div>
            @if($summary['top_class'])
                <div class="summary-card-main">{{ $summary['top_class']['class_name'] }} ({{ $summary['top_class']['compliance_score'] }}%)</div>
                <div class="summary-card-sub">
                    Hadir {{ $summary['top_class']['attendance_rate'] }}% &bull; Tepat Waktu {{ $summary['top_class']['punctuality_rate'] ?? '-' }}% &bull; Jurnal {{ $summary['top_class']['journal_rate'] }}%
                </div>
            @else
                <div class="summary-card-main">Belum Ada Data</div>
                <div class="summary-card-sub">Belum ada kelas dengan hari kerja wajib efektif pada rentang ini.</div>
            @endif
        </td>
        <td class="summary-card">
            <div class="summary-card-title">Kelas Prioritas Pendampingan</div>
            @if($summary['lowest_class'])
                <div class="summary-card-main">{{ $summary['lowest_class']['class_name'] }} ({{ $summary['lowest_class']['compliance_score'] }}%)</div>
                <div class="summary-card-sub">
                    Hadir {{ $summary['lowest_class']['attendance_rate'] }}% &bull; Jurnal {{ $summary['lowest_class']['journal_rate'] }}% &bull; {{ $summary['lowest_class']['alfa_count'] }} catatan Alfa
                </div>
            @else
                <div class="summary-card-main">-</div>
                <div class="summary-card-sub">Tidak ada kelas yang perlu ditandai.</div>
            @endif
        </td>
    </tr>
    <tr>
        <td class="summary-card">
            <div class="summary-card-title">Guru Pembimbing Paling Patuh</div>
            @if($summary['top_teacher'])
                <div class="summary-card-main">{{ $summary['top_teacher']['teacher_name'] }} ({{ $summary['top_teacher']['score'] }}%)</div>
                <div class="summary-card-sub">
                    Review jurnal {{ $summary['top_teacher']['journal_review_rate'] ?? '-' }}% &bull; Supervisi {{ $summary['top_teacher']['supervision_rate'] ?? '-' }}%
                </div>
            @else
                <div class="summary-card-main">Belum Ada Beban Aktif</div>
                <div class="summary-card-sub">Belum ada guru pembimbing dengan beban aktif di rentang ini.</div>
            @endif
        </td>
        <td class="summary-card">
            <div class="summary-card-title">Guru Indikasi Pasif / Skor Terendah</div>
            @if($summary['most_passive_teacher'])
                <div class="summary-card-main">{{ $summary['most_passive_teacher']['teacher_name'] }} ({{ $summary['most_passive_teacher']['score'] }}%)</div>
                <div class="summary-card-sub">
                    {{ $summary['most_passive_teacher']['passivity_reasons'][0] ?? 'Perlu peningkatan respon review jurnal & monitoring.' }}
                </div>
            @else
                <div class="summary-card-main">-</div>
                <div class="summary-card-sub">Tidak ada guru berstatus pasif.</div>
            @endif
        </td>
    </tr>
</table>

<div class="method-box">
    <strong>Metodologi &amp; Rumus Penilaian Resmi:</strong>
    <ul>
        <li><strong>Jadwal Mulai Efektif Perusahaan:</strong> Hanya siswa pada perusahaan berstatus <em>Mulai PKL</em> dengan tanggal mulai efektif <span class="math-symbol">&le;</span> tanggal akhir evaluasi yang dihitung wajib absen dan jurnal. Hari libur sekolah, hari off shift grup, dan izin/sakit sah dikecualikan.</li>
        <li><strong>Skor Kepatuhan Kelas (0–100%):</strong> 40% Kehadiran Efektif + 25% Ketepatan Waktu + 25% Jurnal Harian + 10% Absen Pulang. Kategori: <em>Patuh</em> (<span class="math-symbol">&ge;</span>85%), <em>Cukup</em> (70–84,9%), <em>Perhatian</em> (&lt;70%).</li>
        <li><strong>Skor Keaktifan Guru (0–100%):</strong> 35% Ketuntasan Review Jurnal Siap-Guru + 25% Realisasi Supervisi + 15% Respon Izin/Sakit + 25% Kepatuhan Siswa Bimbingan (dikurangi penalti bila jurnal menumpuk tanpa aksi review, SOS terbuka, atau eskalasi berulang).</li>
    </ul>
</div>

<!-- ==================== BAGIAN 2: PERINGKAT KELAS ==================== -->
<div class="section-heading">2. Peringkat Kepatuhan per Kelas</div>
<p class="section-desc">
    Menampilkan seluruh kelas beserta jumlah siswa yang sudah mulai efektif pada rentang evaluasi, total akumulasi hari kerja wajib, dan skor kepatuhan.
</p>

<table class="data-table">
    <thead>
        <tr>
            <th style="width: 4%;" class="text-center">#</th>
            <th style="width: 18%;">Kelas &amp; Wali Kelas</th>
            <th style="width: 18%;">Siswa &amp; Mulai Efektif</th>
            <th style="width: 8%;" class="text-right">Hari Wajib</th>
            <th style="width: 9%;" class="text-right">Hadir</th>
            <th style="width: 9%;" class="text-right">Tepat Waktu</th>
            <th style="width: 8%;" class="text-right">Jurnal</th>
            <th style="width: 8%;" class="text-right">Pulang</th>
            <th style="width: 6%;" class="text-right">Alfa</th>
            <th style="width: 12%;" class="text-right">Skor &amp; Status</th>
        </tr>
    </thead>
    <tbody>
        @forelse($classes as $idx => $cls)
            @php
                $badgeCls = match ($cls['tier']) {
                    'patuh' => 'badge-success',
                    'cukup' => 'badge-warning',
                    'perlu_perhatian' => 'badge-danger',
                    default => 'badge-neutral',
                };
                $tierLbl = match ($cls['tier']) {
                    'patuh' => 'Patuh',
                    'cukup' => 'Cukup',
                    'perlu_perhatian' => 'Perhatian',
                    default => 'Belum Mulai',
                };
            @endphp
            <tr>
                <td class="text-center font-bold">{{ $cls['compliance_score'] !== null ? ($idx + 1) : '-' }}</td>
                <td>
                    <div class="font-bold">{{ $cls['class_name'] }}</div>
                    <div class="muted">{{ $cls['major_code'] }} &bull; {{ $cls['homeroom_teacher_name'] }}</div>
                </td>
                <td>
                    <div>{{ $cls['started_students_count'] }}/{{ $cls['total_placed'] }} siswa mulai</div>
                    <div class="muted">
                        @if($cls['earliest_effective_start'])
                            {{ \Carbon\Carbon::parse($cls['earliest_effective_start'])->format('d/m/y') }}
                            @if($cls['latest_effective_start'] && $cls['latest_effective_start'] !== $cls['earliest_effective_start'])
                                - {{ \Carbon\Carbon::parse($cls['latest_effective_start'])->format('d/m/y') }}
                            @endif
                        @else
                            Belum plotting
                        @endif
                    </div>
                </td>
                <td class="text-right font-bold">{{ $cls['effective_work_days'] }}</td>
                <td class="text-right">{{ $cls['attendance_rate'] !== null ? $cls['attendance_rate'] . '%' : '-' }}</td>
                <td class="text-right">{{ $cls['punctuality_rate'] !== null ? $cls['punctuality_rate'] . '%' : '-' }}</td>
                <td class="text-right">{{ $cls['journal_rate'] !== null ? $cls['journal_rate'] . '%' : '-' }}</td>
                <td class="text-right">{{ $cls['checkout_rate'] !== null ? $cls['checkout_rate'] . '%' : '-' }}</td>
                <td class="text-right font-bold">{{ $cls['alfa_count'] }}</td>
                <td class="text-right">
                    @if($cls['compliance_score'] !== null)
                        <div class="font-bold">{{ $cls['compliance_score'] }}%</div>
                    @endif
                    <div><span class="badge {{ $badgeCls }}">{{ $tierLbl }}</span></div>
                </td>
            </tr>
        @empty
            <tr><td colspan="10" class="text-center muted">Tidak ada data kelas pada filter terpilih.</td></tr>
        @endforelse
    </tbody>
</table>

<!-- ==================== BAGIAN 3: GURU PEMBIMBING ==================== -->
<div class="page-break"></div>
<div class="page-header-strip">
    <table style="width: 100%; border-collapse: collapse;">
        <tr>
            <td><strong>{{ $school->name ?? 'SMK' }}</strong> — Evaluasi Guru Pembimbing</td>
            <td style="text-align: right;">Periode Evaluasi: {{ $window['start']->format('d/m/Y') }} – {{ $window['end']->format('d/m/Y') }}</td>
        </tr>
    </table>
</div>

<div class="section-heading">3. Evaluasi Kepatuhan &amp; Keaktifan Guru Pembimbing</div>
<p class="section-desc">
    Daftar guru pembimbing diurutkan dari skor keaktifan tertinggi hingga terendah, beserta tunggakan review jurnal siap-guru, supervisi, dan catatan indikasi kepasifan.
</p>

@if($passiveTeachers->isNotEmpty())
    <div class="callout-warn">
        <strong>Perhatian Manajemen ({{ $passiveTeachers->count() }} Guru Terindikasi Pasif):</strong>
        @foreach($passiveTeachers->take(6) as $pt)
            <div style="margin-top: 2px;">
                &bull; <strong>{{ $pt['teacher_name'] }}</strong> ({{ $pt['score'] }}%): {{ implode('; ', $pt['passivity_reasons']) ?: 'Aktivitas monitoring rendah' }}.
            </div>
        @endforeach
    </div>
@endif

<table class="data-table">
    <thead>
        <tr>
            <th style="width: 22%;">Guru Pembimbing</th>
            <th style="width: 9%;" class="text-right">Siswa Mulai</th>
            <th style="width: 11%;" class="text-right">Review Jurnal</th>
            <th style="width: 8%;" class="text-right">Pending</th>
            <th style="width: 8%;" class="text-right">Izin Pend.</th>
            <th style="width: 11%;" class="text-right">Supervisi</th>
            <th style="width: 9%;" class="text-right">Esk / SOS</th>
            <th style="width: 22%;">Skor, Status &amp; Diagnosis</th>
        </tr>
    </thead>
    <tbody>
        @forelse($teachers as $t)
            @php
                $tBadge = match ($t['status']) {
                    'patuh' => 'badge-success',
                    'cukup' => 'badge-warning',
                    'pasif' => 'badge-danger',
                    default => 'badge-neutral',
                };
            @endphp
            <tr>
                <td>
                    <div class="font-bold">{{ $t['teacher_name'] }}</div>
                    <div class="muted">NIP: {{ $t['teacher_nip'] }} &bull; {{ $t['majors_label'] }}</div>
                </td>
                <td class="text-right">{{ $t['started_students_count'] }}/{{ $t['students_count'] }}</td>
                <td class="text-right">
                    <div>{{ $t['journal_review_rate'] !== null ? $t['journal_review_rate'] . '%' : '-' }}</div>
                    <div class="muted">{{ $t['reviewed_journals_window'] }} aksi</div>
                </td>
                <td class="text-right font-bold">{{ $t['pending_journals'] }}</td>
                <td class="text-right">{{ $t['pending_requests'] }}</td>
                <td class="text-right">
                    <div>{{ $t['supervision_rate'] !== null ? $t['supervision_rate'] . '%' : '-' }}</div>
                    <div class="muted">{{ $t['completed_supervision_targets'] }}/{{ $t['assigned_supervision_targets'] }}</div>
                </td>
                <td class="text-right">{{ $t['escalations_count'] }} / {{ $t['open_incidents'] }}</td>
                <td>
                    <div>
                        @if($t['score'] !== null)
                            <span class="font-bold">{{ $t['score'] }}%</span>
                        @endif
                        <span class="badge {{ $tBadge }}">{{ $t['status_label'] }}</span>
                    </div>
                    @if(!empty($t['passivity_reasons']))
                        <div class="muted" style="color: #991b1b; margin-top: 2px;">{{ $t['passivity_reasons'][0] }}</div>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="8" class="text-center muted">Tidak ada data guru pembimbing.</td></tr>
        @endforelse
    </tbody>
</table>

<!-- ==================== BAGIAN 4: PERUSAHAAN DU/DI ==================== -->
<div class="page-break"></div>
<div class="page-header-strip">
    <table style="width: 100%; border-collapse: collapse;">
        <tr>
            <td><strong>{{ $school->name ?? 'SMK' }}</strong> — Jadwal Efektif &amp; Kepatuhan Mitra DU/DI</td>
            <td style="text-align: right;">Periode Evaluasi: {{ $window['start']->format('d/m/Y') }} – {{ $window['end']->format('d/m/Y') }}</td>
        </tr>
    </table>
</div>

<div class="section-heading">4. Jadwal Mulai Efektif &amp; Kepatuhan per Perusahaan (DU/DI)</div>
<p class="section-desc">
    Memantau status mulai PKL pada masing-masing mitra industri, pola hari kerja, kepatuhan siswa, dan antrean jurnal yang belum diverifikasi pembimbing DU/DI.
</p>

<table class="data-table">
    <thead>
        <tr>
            <th style="width: 25%;">Perusahaan (DU/DI)</th>
            <th style="width: 11%;">Status PKL</th>
            <th style="width: 18%;">Mulai Efektif &amp; Pola</th>
            <th style="width: 7%;" class="text-right">Siswa</th>
            <th style="width: 8%;" class="text-right">Hari Wajib</th>
            <th style="width: 8%;" class="text-right">Hadir</th>
            <th style="width: 8%;" class="text-right">Jurnal</th>
            <th style="width: 8%;" class="text-right">Antrean DU/DI</th>
            <th style="width: 7%;" class="text-right">Skor</th>
        </tr>
    </thead>
    <tbody>
        @forelse($companies as $c)
            <tr>
                <td>
                    <div class="font-bold">{{ $c['company_name'] }}</div>
                    <div class="muted">{{ \Illuminate\Support\Str::limit($c['classes_list'] ?: '-', 48) }}</div>
                </td>
                <td>
                    <span class="badge {{ $c['is_pkl_started'] ? 'badge-success' : 'badge-warning' }}">
                        {{ $c['is_pkl_started'] ? 'Sudah Mulai' : 'Belum Mulai' }}
                    </span>
                </td>
                <td>
                    <div>{{ $c['effective_start_date'] ? \Carbon\Carbon::parse($c['effective_start_date'])->format('d/m/Y') : 'Ikut Periode' }}</div>
                    <div class="muted">{{ $c['work_days_label'] }}</div>
                </td>
                <td class="text-right font-bold">{{ $c['students_count'] }}</td>
                <td class="text-right">{{ $c['effective_work_days'] }}</td>
                <td class="text-right">{{ $c['attendance_rate'] !== null ? $c['attendance_rate'] . '%' : '-' }}</td>
                <td class="text-right">{{ $c['journal_rate'] !== null ? $c['journal_rate'] . '%' : '-' }}</td>
                <td class="text-right">{{ $c['requires_industry_approval'] ? $c['pending_dudi_journals'] : 'Bypass' }}</td>
                <td class="text-right font-bold">{{ $c['compliance_score'] !== null ? $c['compliance_score'] . '%' : '-' }}</td>
            </tr>
        @empty
            <tr><td colspan="9" class="text-center muted">Tidak ada penempatan perusahaan pada filter terpilih.</td></tr>
        @endforelse
    </tbody>
</table>

<!-- ==================== BAGIAN 5: TREN & SISWA BERISIKO + PENGESAHAN ==================== -->
<div class="page-break"></div>
<div class="page-header-strip">
    <table style="width: 100%; border-collapse: collapse;">
        <tr>
            <td><strong>{{ $school->name ?? 'SMK' }}</strong> — Tren Harian &amp; Siswa Butuh Intervensi</td>
            <td style="text-align: right;">Periode Evaluasi: {{ $window['start']->format('d/m/Y') }} – {{ $window['end']->format('d/m/Y') }}</td>
        </tr>
    </table>
</div>

<div class="section-heading">5. Tren Kepatuhan Harian &amp; Siswa Butuh Intervensi</div>
<p class="section-desc">
    Ringkasan tren harian (maksimal 14 hari terakhir dalam rentang) serta daftar siswa aktif dengan catatan alfa tertinggi atau skor kepatuhan di bawah 75%.
</p>

<table class="data-table">
    <thead>
        <tr>
            <th style="width: 22%;">Tanggal</th>
            <th style="width: 14%;" class="text-right">Wajib Hadir</th>
            <th style="width: 14%;" class="text-right">Hadir / Telat</th>
            <th style="width: 14%;" class="text-right">Alfa</th>
            <th style="width: 18%;" class="text-right">% Kehadiran</th>
            <th style="width: 18%;" class="text-right">% Jurnal Harian</th>
        </tr>
    </thead>
    <tbody>
        @foreach($dailyTrend->reverse()->take(14)->reverse() as $day)
            <tr>
                <td class="font-bold">{{ $day['label'] }}</td>
                <td class="text-right">{{ $day['expected'] }}</td>
                <td class="text-right">{{ $day['present'] }}</td>
                <td class="text-right">{{ $day['alfa'] }}</td>
                <td class="text-right font-bold">{{ $day['attendance_rate'] !== null ? $day['attendance_rate'] . '%' : '-' }}</td>
                <td class="text-right">{{ $day['journal_rate'] !== null ? $day['journal_rate'] . '%' : '-' }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

@if($studentsAtRisk->isNotEmpty())
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 24%;">Nama Siswa</th>
                <th style="width: 14%;">Kelas</th>
                <th style="width: 26%;">Perusahaan (DU/DI)</th>
                <th style="width: 20%;">Guru Pembimbing</th>
                <th style="width: 8%;" class="text-right">Alfa</th>
                <th style="width: 8%;" class="text-right">Skor</th>
            </tr>
        </thead>
        <tbody>
            @foreach($studentsAtRisk as $s)
                <tr>
                    <td class="font-bold">{{ $s['student_name'] }}</td>
                    <td>{{ $s['class_name'] }}</td>
                    <td>{{ $s['company_name'] }}</td>
                    <td>{{ $s['teacher_name'] }}</td>
                    <td class="text-right font-bold" style="color: #991b1b;">{{ $s['alfa_count'] }}</td>
                    <td class="text-right font-bold">{{ $s['compliance_score'] ?? '-' }}%</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@else
    <div class="method-box" style="border-left: 4px solid #16a34a; background-color: #f0fdf4;">
        <strong>Disiplin Siswa Terjaga Baik:</strong> Tidak ditemukan siswa aktif dengan catatan alfa atau skor kepatuhan di bawah 75% pada rentang evaluasi ini.
    </div>
@endif

<div class="signature-wrap">
    <table class="signature-table">
        <tr>
            <td>
                Mengetahui,<br>
                <strong>Kepala {{ $school->name ?? 'Sekolah' }}</strong>
                <div class="sig-space"></div>
                <strong>{{ $kepsekName ?? 'Kepala Sekolah' }}</strong><br>
                <span class="muted">NIP. {{ $kepsekNip ?? '-' }}</span>
            </td>
            <td>
                {{ $generatedAt->isoFormat('D MMMM Y') }}<br>
                <strong>{{ $signatoryRoleLabel ?? 'Waka Hubin / Admin PKL Sekolah' }}</strong>
                <div class="sig-space"></div>
                <strong>{{ $generatedBy }}</strong><br>
                @if(!empty($generatedByNip))
                    <span class="muted">NIP. {{ $generatedByNip }}</span>
                @else
                    <span class="muted">Dokumen Resmi {{ $systemName ?? 'VokaTrack' }}</span>
                @endif
            </td>
        </tr>
    </table>
</div>

</body>
</html>
