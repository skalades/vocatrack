<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Monitoring Absensi &amp; Jurnal Harian PKL — {{ $school->name ?? 'SMK' }}</title>
    <style>
        @page {
            margin: 1.2cm 1.2cm 1.4cm 1.2cm;
            size: A4 landscape;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            font-size: 8.5pt;
            line-height: 1.35;
            color: #1e293b;
            margin: 0;
            padding: 0;
        }
        .header-banner {
            background-color: #0B2B25;
            color: #ffffff;
            padding: 14px 18px;
            border-bottom: 4px solid #C6F26B;
            border-radius: 6px;
            margin-bottom: 12px;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
        }
        .header-logo-cell {
            width: 84px;
            padding-right: 14px;
            vertical-align: middle;
        }
        .header-logo-box {
            width: 70px;
            height: 70px;
            background-color: #ffffff;
            border-radius: 10px;
            border-collapse: separate;
        }
        .header-logo-box td {
            vertical-align: middle;
            text-align: center;
            padding: 4px;
        }
        .header-badge {
            display: inline-block;
            background-color: #C6F26B;
            color: #0B2B25;
            font-size: 7pt;
            font-weight: bold;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            padding: 2px 8px;
            border-radius: 10px;
            margin-bottom: 4px;
        }
        .header-title {
            font-size: 13pt;
            font-weight: bold;
            color: #ffffff;
            margin: 0 0 2px 0;
            text-transform: uppercase;
        }
        .header-school {
            font-size: 8.5pt;
            color: #A9C2B9;
            margin: 0;
        }
        .meta-box {
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-left: 4px solid #0B2B25;
            border-radius: 4px;
            padding: 8px 12px;
            margin-bottom: 10px;
        }
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 8pt;
        }
        .meta-table td {
            padding: 2px 4px;
            vertical-align: top;
        }
        .meta-label {
            width: 15%;
            font-weight: bold;
            color: #334155;
        }
        .meta-val {
            width: 35%;
            color: #0f172a;
        }
        .kpi-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px 0;
            margin: 0 -6px 12px -6px;
        }
        .kpi-cell {
            width: 20%;
            background-color: #F1F5F2;
            border: 1px solid #d1fae5;
            border-radius: 5px;
            padding: 7px 8px;
            text-align: center;
        }
        .kpi-cell-danger {
            background-color: #fef2f2;
            border-color: #fecaca;
        }
        .kpi-cell-warn {
            background-color: #fffbeb;
            border-color: #fde68a;
        }
        .kpi-num {
            font-size: 13pt;
            font-weight: bold;
            color: #0B2B25;
            margin-bottom: 1px;
        }
        .kpi-cell-danger .kpi-num {
            color: #991b1b;
        }
        .kpi-cell-warn .kpi-num {
            color: #92400e;
        }
        .kpi-lbl {
            font-size: 6.8pt;
            font-weight: bold;
            text-transform: uppercase;
            color: #475569;
        }
        .section-heading {
            font-size: 10pt;
            font-weight: bold;
            color: #0B2B25;
            margin: 10px 0 6px 0;
            padding: 5px 10px;
            background-color: #EEF6DF;
            border-left: 4px solid #0B2B25;
            page-break-after: avoid;
        }
        .major-banner {
            background-color: #EEF6DF;
            border: 1px solid #bbf7d0;
            border-left: 5px solid #0B2B25;
            border-radius: 4px;
            padding: 8px 12px;
            margin-bottom: 8px;
            page-break-after: avoid;
        }
        .major-banner-title {
            font-size: 11pt;
            font-weight: bold;
            color: #0B2B25;
            margin: 0 0 2px 0;
        }
        .major-banner-stats {
            font-size: 7.8pt;
            color: #334155;
            margin: 0;
        }
        .page-header-strip {
            width: 100%;
            border-bottom: 1.5px solid #0B2B25;
            padding-bottom: 4px;
            margin-bottom: 8px;
            font-size: 7.5pt;
            color: #475569;
        }
        .data-table {
            width: 100%;
            table-layout: fixed;
            word-wrap: break-word;
            border-collapse: collapse;
            font-size: 7.5pt;
            margin-bottom: 10px;
        }
        .data-table thead {
            display: table-header-group;
        }
        .data-table tr {
            page-break-inside: avoid;
        }
        .data-table th,
        .data-table td {
            border: 1px solid #cbd5e1;
            padding: 5px 6px;
            vertical-align: top;
        }
        .data-table th {
            background-color: #0B2B25;
            color: #ffffff;
            font-weight: bold;
            text-align: left;
            font-size: 7.3pt;
            text-transform: uppercase;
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
            font-size: 6.8pt;
        }
        .journal-snippet {
            margin-top: 3px;
            padding: 3px 5px;
            background-color: #f1f5f9;
            border-left: 2px solid #94a3b8;
            font-size: 6.8pt;
            color: #334155;
            font-style: italic;
        }
        .badge {
            display: inline-block;
            padding: 2px 6px;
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
        .badge-neutral {
            background-color: #e2e8f0;
            color: #334155;
        }
        .empty-box {
            background-color: #f0fdf4;
            border: 1px solid #bbf7d0;
            border-left: 4px solid #16a34a;
            border-radius: 4px;
            padding: 10px 14px;
            font-size: 8.5pt;
            color: #166534;
            margin-bottom: 10px;
        }
        .holiday-note {
            background-color: #eff6ff;
            border: 1px solid #bfdbfe;
            border-left: 4px solid #2563eb;
            border-radius: 4px;
            padding: 6px 10px;
            font-size: 7.8pt;
            color: #1e40af;
            margin-bottom: 10px;
        }
        .page-break {
            page-break-before: always;
        }
        .footer-sign {
            margin-top: 12px;
            font-size: 7.5pt;
            color: #64748b;
            border-top: 1px solid #cbd5e1;
            padding-top: 6px;
            page-break-inside: avoid;
        }
    </style>
</head>
<body>
@include('reports.partials.watermark')
@php
    $stats = $monitoring['stats'];
    $dateCarbon = $monitoring['date_carbon'];
    $majorSummary = $monitoring['major_summary'];
    $majorGroups = $monitoring['major_groups'];
    $showSummaryPage = $majorSummary->count() > 1;
    $resolvedLogoUri = $logoUri ?? ($logoPath ?? null);
@endphp

<!-- ==================== HEADER & RINGKASAN ==================== -->
<div class="header-banner">
    <table class="header-table">
        <tr>
            @if($resolvedLogoUri)
                <td class="header-logo-cell">
                    <table class="header-logo-box">
                        <tr>
                            <td>
                                <img src="{{ $resolvedLogoUri }}" alt="Logo Sekolah" style="width: {{ $logoWidth ?? 60 }}px; height: {{ $logoHeight ?? 60 }}px;">
                            </td>
                        </tr>
                    </table>
                </td>
            @endif
            <td style="vertical-align: middle;">
                <span class="header-badge">Laporan Monitoring Harian PKL &bull; Per Jurusan</span>
                <h1 class="header-title">Daftar Kepatuhan Absensi &amp; Jurnal Harian Siswa PKL</h1>
                <p class="header-school">
                    <strong>{{ $school->name ?? 'SMK Terpadu' }}</strong>
                    @if($school?->npsn) &bull; NPSN: {{ $school->npsn }} @endif
                    @if($school?->address) &bull; {{ $school->address }} @endif
                </p>
            </td>
        </tr>
    </table>
</div>

<div class="meta-box">
    <table class="meta-table">
        <tr>
            <td class="meta-label">Tanggal Pantau</td>
            <td class="meta-val">: <strong>{{ $dateCarbon->isoFormat('dddd, D MMMM Y') }}</strong></td>
            <td class="meta-label">Filter Status</td>
            <td class="meta-val">: <strong>{{ $complianceLabel }}</strong></td>
        </tr>
        <tr>
            <td class="meta-label">Cakupan Jurusan</td>
            <td class="meta-val">: {{ $majorLabel }}</td>
            <td class="meta-label">Perusahaan (DU/DI)</td>
            <td class="meta-val">: {{ $companyLabel }}</td>
        </tr>
        <tr>
            <td class="meta-label">Guru Pembimbing</td>
            <td class="meta-val">: {{ $teacherLabel }}</td>
            <td class="meta-label">Dicetak Oleh / Pada</td>
            <td class="meta-val">: {{ $generatedBy }} ({{ $generatedAt->isoFormat('D MMM Y HH:mm') }} WIB)</td>
        </tr>
        @if($searchQuery !== '')
            <tr>
                <td class="meta-label">Pencarian</td>
                <td class="meta-val" colspan="3">: "{{ $searchQuery }}"</td>
            </tr>
        @endif
    </table>
</div>

@if($monitoring['is_school_holiday'])
    <div class="holiday-note">
        <strong>Catatan Hari Libur:</strong> Tanggal {{ $dateCarbon->isoFormat('dddd, D MMMM Y') }} tercatat sebagai Hari Libur Sekolah (kecuali perusahaan 7 hari kerja / On-Project).
    </div>
@endif

<table class="kpi-table">
    <tr>
        <td class="kpi-cell">
            <div class="kpi-num">{{ $stats['expected'] }}</div>
            <div class="kpi-lbl">Wajib Hadir (Dari {{ $stats['total'] }})</div>
        </td>
        <td class="kpi-cell {{ $stats['missing_checkin'] > 0 ? 'kpi-cell-danger' : '' }}">
            <div class="kpi-num">{{ $stats['missing_checkin'] }}</div>
            <div class="kpi-lbl">Belum Absen Masuk</div>
        </td>
        <td class="kpi-cell {{ $stats['missing_checkout'] > 0 ? 'kpi-cell-warn' : '' }}">
            <div class="kpi-num">{{ $stats['missing_checkout'] }}</div>
            <div class="kpi-lbl">Belum Absen Pulang</div>
        </td>
        <td class="kpi-cell {{ $stats['missing_journal'] > 0 ? 'kpi-cell-warn' : '' }}">
            <div class="kpi-num">{{ $stats['missing_journal'] }}</div>
            <div class="kpi-lbl">Belum Isi Jurnal</div>
        </td>
        <td class="kpi-cell">
            <div class="kpi-num">{{ $monitoring['total_exported'] }}</div>
            <div class="kpi-lbl">Total Data Diekspor</div>
        </td>
    </tr>
</table>

@if($showSummaryPage)
    <div class="section-heading">Ringkasan Kepatuhan Per Jurusan ({{ $dateCarbon->isoFormat('D MMMM Y') }})</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 5%;" class="text-center">No</th>
                <th style="width: 31%;">Jurusan</th>
                <th style="width: 10%;" class="text-right">Siswa Aktif</th>
                <th style="width: 10%;" class="text-right">Wajib Hadir</th>
                <th style="width: 11%;" class="text-right">Belum Masuk</th>
                <th style="width: 11%;" class="text-right">Belum Pulang</th>
                <th style="width: 11%;" class="text-right">Belum Jurnal</th>
                <th style="width: 11%;" class="text-right">Data Lampiran</th>
            </tr>
        </thead>
        <tbody>
            @foreach($majorSummary as $index => $summaryGroup)
                @php $ms = $summaryGroup['stats']; @endphp
                <tr>
                    <td class="text-center">{{ $index + 1 }}</td>
                    <td class="font-bold">{{ $summaryGroup['major_label'] }}</td>
                    <td class="text-right">{{ $ms['total'] }}</td>
                    <td class="text-right">{{ $ms['expected'] }}</td>
                    <td class="text-right font-bold" style="{{ $ms['missing_checkin'] > 0 ? 'color: #991b1b;' : '' }}">{{ $ms['missing_checkin'] }}</td>
                    <td class="text-right font-bold" style="{{ $ms['missing_checkout'] > 0 ? 'color: #92400e;' : '' }}">{{ $ms['missing_checkout'] }}</td>
                    <td class="text-right font-bold" style="{{ $ms['missing_journal'] > 0 ? 'color: #92400e;' : '' }}">{{ $ms['missing_journal'] }}</td>
                    <td class="text-right font-bold">{{ $ms['exported_count'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

<!-- ==================== RINCIAN TERPISAH PER JURUSAN ==================== -->
@if($majorGroups->isEmpty())
    <div class="empty-box">
        <strong>Tidak Ada Siswa Bermasalah pada Filter Ini:</strong> Seluruh siswa wajib hadir telah melakukan absensi dan pengisian jurnal harian pada tanggal {{ $dateCarbon->isoFormat('D MMMM Y') }}.
    </div>
@else
    @foreach($majorGroups as $group)
        @php $gs = $group['stats']; @endphp

        @if($showSummaryPage)
            <div class="page-break"></div>
            <div class="page-header-strip">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td><strong>{{ $school->name ?? 'SMK' }}</strong> &mdash; Lampiran Jurusan: <strong>{{ $group['major_label'] }}</strong></td>
                        <td style="text-align: right;">Tanggal Pantau: {{ $dateCarbon->isoFormat('dddd, D MMMM Y') }} &bull; {{ $complianceLabel }}</td>
                    </tr>
                </table>
            </div>
        @endif

        <div class="major-banner">
            <p class="major-banner-title">JURUSAN: {{ $group['major_label'] }}</p>
            <p class="major-banner-stats">
                Siswa Aktif: <strong>{{ $gs['total'] }}</strong> &bull;
                Wajib Hadir: <strong>{{ $gs['expected'] }}</strong> &bull;
                Belum Absen Masuk: <strong>{{ $gs['missing_checkin'] }}</strong> &bull;
                Belum Absen Pulang: <strong>{{ $gs['missing_checkout'] }}</strong> &bull;
                Belum Isi Jurnal: <strong>{{ $gs['missing_journal'] }}</strong> &bull;
                Ditampilkan pada Daftar: <strong>{{ $gs['exported_count'] }} siswa</strong>
            </p>
        </div>

        @if($group['rows']->isEmpty())
            <div class="empty-box">
                Seluruh siswa pada jurusan <strong>{{ $group['major_label'] }}</strong> telah memenuhi kriteria kepatuhan pada filter ini.
            </div>
        @else
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width: 4%;" class="text-center">No</th>
                        <th style="width: 20%;">Siswa &amp; Kelas</th>
                        <th style="width: 20%;">Perusahaan (DU/DI)</th>
                        <th style="width: 17%;">Guru Pembimbing</th>
                        <th style="width: 11%;">Absen Masuk</th>
                        <th style="width: 11%;">Absen Pulang</th>
                        <th style="width: 17%;">Jurnal Harian</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($group['rows'] as $rowIndex => $row)
                        @php
                            $checkinBadge = match (true) {
                                $row['is_exempt'] => 'badge-neutral',
                                $row['missing_checkin'] => 'badge-danger',
                                $row['attendance_status'] === 'terlambat' => 'badge-warning',
                                default => 'badge-success',
                            };
                            $checkoutBadge = match (true) {
                                $row['is_exempt'] => 'badge-neutral',
                                $row['missing_checkout'] => 'badge-warning',
                                !empty($row['checkout_time']) => 'badge-success',
                                default => 'badge-neutral',
                            };
                            $journalBadge = match (true) {
                                $row['is_exempt'] => 'badge-neutral',
                                $row['missing_journal'] => 'badge-warning',
                                default => 'badge-success',
                            };
                        @endphp
                        <tr>
                            <td class="text-center">{{ $rowIndex + 1 }}</td>
                            <td>
                                <div class="font-bold">{{ $row['student_name'] }}</div>
                                <div class="muted">{{ $row['class_name'] }} &bull; NISN: {{ $row['student_nisn'] }}</div>
                                @if($row['student_phone'] !== '-')
                                    <div class="muted">HP: {{ $row['student_phone'] }}</div>
                                @endif
                            </td>
                            <td>
                                <div class="font-bold">{{ $row['company_name'] }}</div>
                                @if($row['company_address'] !== '-')
                                    <div class="muted">{{ \Illuminate\Support\Str::limit($row['company_address'], 55) }}</div>
                                @endif
                                @if($row['company_phone'] !== '-')
                                    <div class="muted">Telp: {{ $row['company_phone'] }}</div>
                                @endif
                            </td>
                            <td>
                                <div class="font-bold">{{ $row['teacher_name'] }}</div>
                                @if($row['teacher_phone'] !== '-')
                                    <div class="muted">WA/HP: {{ $row['teacher_phone'] }}</div>
                                @endif
                                @if($row['teacher_nip'] !== '-')
                                    <div class="muted">NIP: {{ $row['teacher_nip'] }}</div>
                                @endif
                            </td>
                            <td>
                                <span class="badge {{ $checkinBadge }}">{{ $row['checkin_status_label'] }}</span>
                            </td>
                            <td>
                                <span class="badge {{ $checkoutBadge }}">{{ $row['is_exempt'] ? '-' : $row['checkout_status_label'] }}</span>
                            </td>
                            <td>
                                <span class="badge {{ $journalBadge }}">{{ $row['is_exempt'] ? '-' : $row['journal_status_label'] }}</span>
                                @if(!empty($row['journal_summary']))
                                    <div class="journal-snippet">"{{ $row['journal_summary'] }}"</div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endforeach
@endif

<div class="footer-sign">
    <table style="width: 100%; border-collapse: collapse;">
        <tr>
            <td>Dicetak otomatis oleh sistem VokaTrack &bull; {{ $school->name ?? 'SMK' }}</td>
            <td style="text-align: right;">{{ $generatedAt->isoFormat('dddd, D MMMM Y HH:mm') }} WIB &bull; Oleh {{ $generatedBy }}</td>
        </tr>
    </table>
</div>

</body>
</html>
