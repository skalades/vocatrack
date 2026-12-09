<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Rekap &amp; Histori Siswa PKL — {{ $majorLabel ?? 'Semua Jurusan' }} — {{ $recap['selected_period']?->name ?? 'Semua Periode' }} ({{ $recap['window']['start']->format('d/m/Y') }} - {{ $recap['window']['end']->format('d/m/Y') }})</title>
    <style>
        @page {
            margin: 1.5cm 1.4cm 1.7cm 1.4cm;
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
            font-size: 9pt;
            line-height: 1.38;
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
            font-size: 21pt;
            font-weight: bold;
            color: #0B2B25;
            line-height: 1.22;
            margin: 0 0 14px 0;
        }
        .cover-subtitle {
            font-size: 10pt;
            color: #475569;
            line-height: 1.55;
            margin: 0 0 26px 0;
        }
        .cover-meta-box {
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-left: 5px solid #0B2B25;
            border-radius: 6px;
            padding: 15px 18px;
            margin-bottom: 24px;
        }
        .cover-meta-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 9.2pt;
        }
        .cover-meta-table td {
            padding: 4.5px 4px;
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
            margin: 0 -8px 24px -8px;
        }
        .cover-kpi-cell {
            width: 25%;
            background-color: #F1F5F2;
            border: 1px solid #d1fae5;
            border-radius: 6px;
            padding: 12px 8px;
            text-align: center;
        }
        .cover-kpi-num {
            font-size: 15pt;
            font-weight: bold;
            color: #0B2B25;
            margin-bottom: 3px;
        }
        .cover-kpi-lbl {
            font-size: 7.2pt;
            font-weight: bold;
            text-transform: uppercase;
            color: #475569;
        }
        .cover-toc {
            border-top: 1px solid #e2e8f0;
            padding-top: 15px;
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
            padding-bottom: 5px;
            margin-bottom: 12px;
            font-size: 7.8pt;
            color: #475569;
        }
        .section-heading {
            font-size: 11pt;
            font-weight: bold;
            color: #0B2B25;
            margin: 10px 0 4px 0;
            padding: 5px 10px;
            background-color: #EEF6DF;
            border-left: 4px solid #0B2B25;
            page-break-after: avoid;
        }
        .section-desc {
            font-size: 8.2pt;
            color: #475569;
            margin: 0 0 10px 0;
            page-break-after: avoid;
        }
        .data-table {
            width: 100%;
            table-layout: fixed;
            word-wrap: break-word;
            border-collapse: collapse;
            font-size: 7.4pt;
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
            padding: 4.5px 5px;
            vertical-align: top;
        }
        .data-table th {
            background-color: #0B2B25;
            color: #ffffff;
            font-weight: bold;
            text-align: left;
            font-size: 7.2pt;
        }
        .data-table tr.company-band-even td {
            background-color: #f8fafc;
        }
        .data-table tr.company-band-odd td {
            background-color: #ffffff;
        }
        .data-table tr.company-group-first td {
            border-top: 1.4px solid #0B2B25;
        }
        .data-table td.company-merged-cell {
            background-color: #f3f7f4 !important;
            border-right: 1.2px solid #94a3b8;
        }
        .data-table tr.company-band-even td.company-merged-cell {
            background-color: #eaf2ec !important;
        }
        .data-table td.company-cell-top {
            border-bottom: 0 none transparent !important;
        }
        .data-table td.company-cell-mid {
            border-top: 0 none transparent !important;
            border-bottom: 0 none transparent !important;
            padding-top: 0;
            padding-bottom: 0;
        }
        .data-table td.company-cell-bot {
            border-top: 0 none transparent !important;
            padding-top: 0;
        }
        .company-count-pill {
            display: inline-block;
            margin-top: 3px;
            padding: 1px 6px;
            border-radius: 6px;
            background-color: #0B2B25;
            color: #C6F26B;
            font-size: 6.5pt;
            font-weight: bold;
        }
        .total-row td {
            background-color: #EEF6DF !important;
            color: #0B2B25;
            font-weight: bold;
            border-top: 2px solid #0B2B25;
        }

        /* ================= STUDENT BREAKDOWN BLOCKS ================= */
        .company-section-banner {
            width: 100%;
            border-collapse: collapse;
            background-color: #0B2B25;
            color: #ffffff;
            margin-top: 10px;
            margin-bottom: 6px;
            border-left: 5px solid #C6F26B;
            page-break-after: avoid;
        }
        .company-section-banner td {
            padding: 5px 9px;
            vertical-align: middle;
        }
        .student-block {
            margin-bottom: 14px;
        }
        .student-card-header {
            width: 100%;
            border-collapse: collapse;
            background-color: #f1f5f9;
            border: 1px solid #cbd5e1;
            border-left: 4px solid #0B2B25;
            margin-bottom: 0;
            page-break-after: avoid;
        }
        .student-card-header td {
            padding: 6px 8px;
            vertical-align: middle;
        }
        .student-history-table {
            width: 100%;
            table-layout: fixed;
            word-wrap: break-word;
            border-collapse: collapse;
            font-size: 7.2pt;
        }
        .student-history-table thead {
            display: table-header-group;
        }
        .student-history-table tr {
            page-break-inside: avoid;
        }
        .student-history-table th, .student-history-table td {
            border: 1px solid #cbd5e1;
            padding: 4px 5px;
            vertical-align: top;
        }
        .student-history-table th {
            background-color: #1e3a34;
            color: #ffffff;
            font-weight: bold;
            font-size: 7pt;
            text-align: left;
        }
        .student-history-table tbody tr:nth-child(even) {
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
            font-size: 6.8pt;
        }
        .badge {
            display: inline-block;
            padding: 1.5px 5px;
            border-radius: 6px;
            font-size: 6.6pt;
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
        .badge-info {
            background-color: #e0f2fe;
            color: #075985;
        }
        .badge-teal {
            background-color: #ccfbf1;
            color: #115e59;
        }
        .badge-neutral {
            background-color: #e2e8f0;
            color: #334155;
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
            font-size: 8.8pt;
        }
        .signature-table td {
            width: 50%;
            text-align: center;
            vertical-align: top;
            padding: 6px;
        }
        .sig-space {
            height: 52px;
        }
    </style>
</head>
<body>
@include('reports.partials.watermark')
@php
    $window = $recap['window'];
    $students = $recap['students'];
    $totals = $recap['totals'];
    $resolvedLogoUri = $logoUri ?? ($logoPath ?? null);
@endphp

<!-- ==================== COVER PAGE ==================== -->
<div class="cover-page">
    <div class="cover-banner">
        <span class="cover-badge">Laporan Resmi Rekapitulasi &amp; Histori Siswa PKL</span>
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
        <div class="cover-kicker">Dokumen Audit Kehadiran &amp; Jurnal Harian PKL</div>
        <h1 class="cover-title">REKAPITULASI PERUSAHAAN, SISWA, PEMBIMBING &amp; HISTORI LENGKAP PER SISWA</h1>
        <p class="cover-subtitle">
            Laporan rekapitulasi terpadu yang memuat daftar penempatan perusahaan (DU/DI), identitas siswa, guru pembimbing,
            akumulasi presensi masuk, presensi pulang, izin/sakit, dan jurnal harian, disertai rincian kronologis histori harian masing-masing siswa.
        </p>

        <div class="cover-meta-box">
            <table class="cover-meta-table">
                <tr>
                    <td class="cover-meta-label">Periode PKL</td>
                    <td class="cover-meta-val">: {{ $recap['selected_period']?->name ?? 'Semua Periode Aktif' }}</td>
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
                    <td class="cover-meta-label">Filter Status Pembimbing</td>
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
                    <div class="cover-kpi-num">{{ $totals['students_count'] }} / {{ $totals['companies_count'] }}</div>
                    <div class="cover-kpi-lbl">Siswa / Mitra DU/DI</div>
                </td>
                <td class="cover-kpi-cell">
                    <div class="cover-kpi-num">{{ $totals['checkin_count'] }}</div>
                    <div class="cover-kpi-lbl">Total Absen Masuk</div>
                </td>
                <td class="cover-kpi-cell">
                    <div class="cover-kpi-num">{{ $totals['checkout_count'] }}</div>
                    <div class="cover-kpi-lbl">Total Absen Pulang</div>
                </td>
                <td class="cover-kpi-cell">
                    <div class="cover-kpi-num">{{ $totals['journal_count'] }} / {{ $totals['izin_sakit_count'] }}</div>
                    <div class="cover-kpi-lbl">Jurnal / Izin-Sakit</div>
                </td>
            </tr>
        </table>

        <div class="cover-toc">
            <div class="cover-toc-title">Struktur Isi Laporan</div>
            <ol class="cover-toc-list">
                <li>Ringkasan Rekapitulasi Per Perusahaan, Siswa, Pembimbing, Presensi Masuk/Pulang, Izin/Sakit, &amp; Jurnal ({{ $totals['students_count'] }} Siswa)</li>
                <li>Breakdown Lengkap Histori Kehadiran &amp; Jurnal Harian Per Siswa ({{ $window['start']->format('d/m/Y') }} – {{ $window['end']->format('d/m/Y') }})</li>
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

<!-- ==================== BAGIAN 1: RINGKASAN REKAPITULASI PER SISWA ==================== -->
<div class="page-header-strip">
    <table style="width: 100%; border-collapse: collapse;">
        <tr>
            <td><strong>{{ $school->name ?? 'SMK' }}</strong> — Ringkasan Rekapitulasi Kehadiran &amp; Jurnal Siswa PKL</td>
            <td style="text-align: right;">Periode Evaluasi: {{ $window['start']->format('d/m/Y') }} – {{ $window['end']->format('d/m/Y') }}</td>
        </tr>
    </table>
</div>

<div class="section-heading">1. Ringkasan Rekapitulasi Perusahaan, Siswa, Pembimbing, Presensi &amp; Jurnal</div>
<p class="section-desc">
    Rekapitulasi jumlah absen masuk, absen pulang, izin/sakit, alfa, dan pengisian jurnal harian masing-masing siswa beserta perusahaan (DU/DI) dan pembimbingnya selama rentang evaluasi.
</p>

<table class="data-table">
    <thead>
        <tr>
            <th style="width: 4%;" class="text-center">No</th>
            <th style="width: 19%;">Perusahaan (DU/DI)</th>
            <th style="width: 21%;">Siswa &amp; Kelas</th>
            <th style="width: 18%;">Pembimbing</th>
            <th style="width: 8%;" class="text-right">Absen Masuk</th>
            <th style="width: 8%;" class="text-right">Absen Pulang</th>
            <th style="width: 8%;" class="text-right">Izin / Sakit</th>
            <th style="width: 6%;" class="text-right">Alfa</th>
            <th style="width: 8%;" class="text-right">Jumlah Jurnal</th>
        </tr>
    </thead>
    <tbody>
        @forelse($students as $index => $row)
            @php
                $isFirstInCompany = (bool) ($row['is_company_group_first'] ?? true);
                $isLastInCompany = (bool) ($row['is_company_group_last'] ?? true);
                $companyGroupSize = (int) ($row['company_group_size'] ?? 1);
                $companyOrder = (int) ($row['company_order'] ?? 1);

                $rowClasses = [
                    $companyOrder % 2 === 0 ? 'company-band-even' : 'company-band-odd',
                ];
                if ($isFirstInCompany) {
                    $rowClasses[] = 'company-group-first';
                }

                if ($companyGroupSize <= 1) {
                    $companyCellClass = 'company-merged-cell company-cell-single';
                } elseif ($isFirstInCompany) {
                    $companyCellClass = 'company-merged-cell company-cell-top';
                } elseif ($isLastInCompany) {
                    $companyCellClass = 'company-merged-cell company-cell-bot';
                } else {
                    $companyCellClass = 'company-merged-cell company-cell-mid';
                }
            @endphp
            <tr class="{{ implode(' ', $rowClasses) }}">
                <td class="text-center font-bold">{{ $index + 1 }}</td>
                <td class="{{ $companyCellClass }}">
                    @if($isFirstInCompany)
                        <div class="font-bold" style="color: #0B2B25;">{{ $row['company_name'] }}</div>
                        <div>
                            <span class="company-count-pill">{{ $companyGroupSize }} Siswa</span>
                            <span class="muted">&bull; {{ $row['company_is_started'] ? 'PKL Aktif' : 'Belum Mulai' }}</span>
                        </div>
                    @endif
                </td>
                <td>
                    <div class="font-bold">{{ $row['student_name'] }}</div>
                    <div class="muted">
                        NISN: {{ $row['student_nisn'] }} &bull; {{ $row['class_name'] }}
                        @if($row['company_is_started'])
                            &bull; {{ $row['effective_work_days'] }} hr wajib
                        @endif
                    </div>
                </td>
                <td>
                    <div class="font-bold">{{ $row['teacher_name'] }}</div>
                    @if(!empty($row['supervisor_name']))
                        <div class="muted">DU/DI: {{ $row['supervisor_name'] }}</div>
                    @endif
                </td>
                <td class="text-right">
                    <div class="font-bold">{{ $row['checkin_count'] }}</div>
                    @if($row['terlambat_count'] > 0 || $row['dinas_count'] > 0)
                        <div class="muted">
                            @if($row['terlambat_count'] > 0){{ $row['terlambat_count'] }} telat @endif
                            @if($row['dinas_count'] > 0){{ $row['dinas_count'] }} dinas @endif
                        </div>
                    @endif
                    @if(($row['belum_absen_count'] ?? 0) > 0)
                        <div class="muted" style="color: #b45309; font-weight: bold;">Belum absen hr ini</div>
                    @endif
                </td>
                <td class="text-right font-bold">{{ $row['checkout_count'] }}</td>
                <td class="text-right">
                    <div class="font-bold">{{ $row['izin_sakit_count'] }}</div>
                    @if($row['izin_sakit_count'] > 0)
                        <div class="muted">{{ $row['izin_count'] }}I / {{ $row['sakit_count'] }}S</div>
                    @endif
                </td>
                <td class="text-right font-bold" style="{{ $row['alfa_count'] > 0 ? 'color: #991b1b;' : '' }}">
                    {{ $row['alfa_count'] }}
                </td>
                <td class="text-right">
                    <div class="font-bold">{{ $row['journal_count'] }}</div>
                    @if($row['journal_count'] > 0)
                        <div class="muted">{{ $row['journal_approved_count'] }} ACC</div>
                    @endif
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="9" class="text-center muted">Tidak ditemukan data penempatan siswa pada filter yang dipilih.</td>
            </tr>
        @endforelse
        @if($students->isNotEmpty())
            <tr class="total-row">
                <td colspan="4" class="text-right">TOTAL AKUMULASI ({{ $totals['students_count'] }} Siswa &bull; {{ $totals['companies_count'] }} Perusahaan)</td>
                <td class="text-right">{{ $totals['checkin_count'] }}</td>
                <td class="text-right">{{ $totals['checkout_count'] }}</td>
                <td class="text-right">{{ $totals['izin_sakit_count'] }}</td>
                <td class="text-right">{{ $totals['alfa_count'] }}</td>
                <td class="text-right">{{ $totals['journal_count'] }}</td>
            </tr>
        @endif
    </tbody>
</table>

<!-- ==================== BAGIAN 2: BREAKDOWN LENGKAP HISTORI PER SISWA ==================== -->
<div class="page-break"></div>
<div class="page-header-strip">
    <table style="width: 100%; border-collapse: collapse;">
        <tr>
            <td><strong>{{ $school->name ?? 'SMK' }}</strong> — Breakdown Lengkap Histori Harian Per Siswa</td>
            <td style="text-align: right;">Periode Evaluasi: {{ $window['start']->format('d/m/Y') }} – {{ $window['end']->format('d/m/Y') }}</td>
        </tr>
    </table>
</div>

<div class="section-heading">2. Breakdown Lengkap Histori Presensi &amp; Jurnal Per Siswa</div>
<p class="section-desc">
    Rincian kronologis harian untuk setiap siswa yang mencakup tanggal, status kehadiran, jam masuk, jam pulang, status geofence, status verifikasi jurnal, serta ringkasan isi jurnal atau keterangan presensi.
</p>

@forelse($students as $index => $row)
    @if($row['is_company_group_first'] ?? false)
        <table class="company-section-banner">
            <tr>
                <td style="width: 72%; font-size: 8.3pt; font-weight: bold;">
                    <span style="color: #C6F26B;">MITRA DU/DI {{ $row['company_order'] ?? '' }}:</span>
                    {{ $row['company_name'] }}
                </td>
                <td style="width: 28%; text-align: right; font-size: 7.4pt; color: #e2e8f0;">
                    <strong>{{ $row['company_group_size'] ?? 1 }} Siswa</strong>
                    &bull; {{ $row['company_is_started'] ? 'PKL Aktif' : 'Belum Mulai' }}
                </td>
            </tr>
        </table>
    @endif
    <div class="student-block">
        <table class="student-card-header">
            <tr>
                <td style="width: 62%;">
                    <div style="font-size: 8.5pt; font-weight: bold; color: #0B2B25;">
                        {{ $index + 1 }}. {{ $row['student_name'] }}
                        <span style="font-weight: normal; color: #475569;">({{ $row['class_name'] }} &bull; NISN: {{ $row['student_nisn'] }})</span>
                    </div>
                    <div style="font-size: 7.4pt; color: #334155; margin-top: 2px;">
                        <strong>Perusahaan:</strong> {{ $row['company_name'] }}
                        &nbsp;&bull;&nbsp;
                        <strong>Pembimbing:</strong> {{ $row['teacher_name'] }}{{ !empty($row['supervisor_name']) ? ' / DU/DI: ' . $row['supervisor_name'] : '' }}
                    </div>
                </td>
                <td style="width: 38%; text-align: right; font-size: 7.3pt; color: #0f172a;">
                    <div>
                        <strong>Masuk:</strong> {{ $row['checkin_count'] }}
                        &bull; <strong>Pulang:</strong> {{ $row['checkout_count'] }}
                        &bull; <strong>Izin/Sakit:</strong> {{ $row['izin_sakit_count'] }}
                    </div>
                    <div style="margin-top: 2px;">
                        <strong>Alfa:</strong> <span style="{{ $row['alfa_count'] > 0 ? 'color: #991b1b; font-weight: bold;' : '' }}">{{ $row['alfa_count'] }}</span>
                        @if(($row['belum_absen_count'] ?? 0) > 0)
                            &bull; <strong style="color: #b45309;">Hari Ini: Belum Absen</strong>
                        @endif
                        &bull; <strong>Jurnal:</strong> {{ $row['journal_count'] }} ({{ $row['journal_approved_count'] }} ACC)
                        &bull; <strong>Hari Wajib:</strong> {{ $row['effective_work_days'] }}
                    </div>
                </td>
            </tr>
        </table>

        <table class="student-history-table">
            <thead>
                <tr>
                    <th style="width: 13%;">Tanggal</th>
                    <th style="width: 14%;">Status Presensi</th>
                    <th style="width: 9%;" class="text-center">Jam Masuk</th>
                    <th style="width: 11%;" class="text-center">Jam Pulang</th>
                    <th style="width: 12%;">Geofence</th>
                    <th style="width: 13%;">Status Jurnal</th>
                    <th style="width: 28%;">Ringkasan Jurnal / Keterangan</th>
                </tr>
            </thead>
            <tbody>
                @forelse($row['history_rows'] as $h)
                    @php
                        $stClass = match ($h['status_variant']) {
                            'success' => 'badge-success',
                            'warning' => 'badge-warning',
                            'danger' => 'badge-danger',
                            'info' => 'badge-info',
                            'teal' => 'badge-teal',
                            default => 'badge-neutral',
                        };
                        $jClass = match ($h['journal_variant']) {
                            'success' => 'badge-success',
                            'warning' => 'badge-warning',
                            'danger' => 'badge-danger',
                            'info' => 'badge-info',
                            default => 'badge-neutral',
                        };
                    @endphp
                    <tr>
                        <td class="font-bold">{{ $h['date_label'] }}</td>
                        <td><span class="badge {{ $stClass }}">{{ $h['status_label'] }}</span></td>
                        <td class="text-center font-bold" style="{{ $h['checkin_time'] === 'Belum Masuk' ? 'color: #b45309;' : '' }}">{{ $h['checkin_time'] }}</td>
                        <td class="text-center" style="{{ $h['checkout_time'] === 'Belum Pulang' ? 'color: #b45309; font-weight: bold;' : '' }}">
                            {{ $h['checkout_time'] }}
                        </td>
                        <td>{{ $h['geofence_label'] }}</td>
                        <td><span class="badge {{ $jClass }}">{{ $h['journal_label'] }}</span></td>
                        <td>{{ $h['detail_text'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center muted">
                            {{ $row['company_is_started'] ? 'Belum ada catatan histori kehadiran atau jurnal pada rentang tanggal ini.' : 'Pelaksanaan PKL pada perusahaan ini belum dimulai pada rentang evaluasi.' }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@empty
    <p class="muted">Tidak ada data histori siswa untuk ditampilkan.</p>
@endforelse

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
