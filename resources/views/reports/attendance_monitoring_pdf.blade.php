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
        .kpi-cell-success {
            background-color: #f0fdf4;
            border-color: #bbf7d0;
        }
        .kpi-cell-violet {
            background-color: #f5f3ff;
            border-color: #ddd6fe;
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
        .kpi-cell-success .kpi-num {
            color: #166534;
        }
        .kpi-cell-violet .kpi-num {
            color: #5b21b6;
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
        .badge-violet {
            background-color: #ede9fe;
            color: #5b21b6;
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
    $compliance = $monitoring['compliance'] ?? 'needs_attention';
    $showSummaryPage = $majorSummary->count() > 1;
    $resolvedLogoUri = $logoUri ?? ($logoPath ?? null);

    $isCheckinOnly = $compliance === 'missing_checkin';
    $isCheckoutOnly = $compliance === 'missing_checkout';
    $isJournalOnly = $compliance === 'missing_journal';
    $isStaffOverriddenOnly = $compliance === 'overridden_staff';
    $isSingleFocus = $isCheckinOnly || $isCheckoutOnly || $isJournalOnly || $isStaffOverriddenOnly;

    $reportTitle = match ($compliance) {
        'missing_checkin' => 'Daftar Siswa Belum Absen Masuk PKL',
        'missing_checkout' => 'Daftar Siswa Belum Absen Pulang PKL',
        'missing_journal' => 'Daftar Siswa Belum Isi Jurnal Harian PKL',
        'overridden_staff' => 'Daftar Presensi Di-Override Kajur / Guru Pembimbing',
        'needs_attention' => 'Daftar Siswa Belum Absen & Belum Isi Jurnal PKL',
        'complete' => 'Daftar Siswa Lengkap Absensi & Jurnal Harian PKL',
        'pending_leave' => 'Daftar Pengajuan Sakit / Izin Menunggu ACC Guru',
        'pending_shift' => 'Daftar Presensi Menunggu Verifikasi Shift Fleksibel',
        'face_flagged' => 'Daftar Presensi Terdeteksi Flag Verifikasi Wajah AI',
        'exempt' => 'Daftar Siswa Izin / Sakit / Libur / Off Shift PKL',
        default => 'Daftar Kepatuhan Absensi & Jurnal Harian Siswa PKL',
    };

    $summaryHeading = match ($compliance) {
        'missing_checkin' => 'Ringkasan Belum Absen Masuk Per Jurusan',
        'missing_checkout' => 'Ringkasan Belum Absen Pulang Per Jurusan',
        'missing_journal' => 'Ringkasan Belum Isi Jurnal Harian Per Jurusan',
        'overridden_staff' => 'Ringkasan Override Kajur / Guru Pembimbing Per Jurusan',
        default => 'Ringkasan Kepatuhan Per Jurusan',
    };

    $emptyGlobalMessage = match ($compliance) {
        'missing_checkin' => 'Seluruh siswa wajib hadir telah melakukan absen masuk pada tanggal ' . $dateCarbon->isoFormat('D MMMM Y') . '.',
        'missing_checkout' => 'Seluruh siswa yang hadir telah melakukan absen pulang pada tanggal ' . $dateCarbon->isoFormat('D MMMM Y') . '.',
        'missing_journal' => 'Seluruh siswa wajib hadir telah mengisi jurnal harian pada tanggal ' . $dateCarbon->isoFormat('D MMMM Y') . '.',
        'overridden_staff' => 'Tidak ada presensi yang di-override oleh Kajur maupun Guru Pembimbing pada tanggal ' . $dateCarbon->isoFormat('D MMMM Y') . '.',
        'pending_leave' => 'Tidak ada pengajuan sakit atau izin yang sedang menunggu persetujuan guru pembimbing pada tanggal ' . $dateCarbon->isoFormat('D MMMM Y') . '.',
        'pending_shift' => 'Tidak ada presensi shift fleksibel yang sedang menunggu verifikasi pada tanggal ' . $dateCarbon->isoFormat('D MMMM Y') . '.',
        'face_flagged' => 'Tidak ditemukan indikasi ketidaksesuaian verifikasi wajah siswa pada tanggal ' . $dateCarbon->isoFormat('D MMMM Y') . '.',
        default => 'Seluruh siswa wajib hadir telah melakukan absensi dan pengisian jurnal harian pada tanggal ' . $dateCarbon->isoFormat('D MMMM Y') . '.',
    };

    $checkedInTotal = max(0, (int) $stats['expected'] - (int) $stats['missing_checkin']);
    $checkedOutTotal = max(0, $checkedInTotal - (int) $stats['missing_checkout']);
    $journalFilledTotal = max(0, (int) $stats['expected'] - (int) $stats['missing_journal']);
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
                <h1 class="header-title">{{ $reportTitle }}</h1>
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
        @if($isCheckinOnly)
            <td class="kpi-cell" style="width: 25%;">
                <div class="kpi-num">{{ $stats['expected'] }}</div>
                <div class="kpi-lbl">Wajib Hadir (Dari {{ $stats['total'] }})</div>
            </td>
            <td class="kpi-cell kpi-cell-success" style="width: 25%;">
                <div class="kpi-num">{{ $checkedInTotal }}</div>
                <div class="kpi-lbl">Sudah Absen Masuk</div>
            </td>
            <td class="kpi-cell {{ $stats['missing_checkin'] > 0 ? 'kpi-cell-danger' : '' }}" style="width: 25%;">
                <div class="kpi-num">{{ $stats['missing_checkin'] }}</div>
                <div class="kpi-lbl">Belum Absen Masuk</div>
            </td>
            <td class="kpi-cell" style="width: 25%;">
                <div class="kpi-num">{{ $monitoring['total_exported'] }}</div>
                <div class="kpi-lbl">Total Data Diekspor</div>
            </td>
        @elseif($isCheckoutOnly)
            <td class="kpi-cell" style="width: 25%;">
                <div class="kpi-num">{{ $stats['expected'] }}</div>
                <div class="kpi-lbl">Wajib Hadir (Dari {{ $stats['total'] }})</div>
            </td>
            <td class="kpi-cell kpi-cell-success" style="width: 25%;">
                <div class="kpi-num">{{ $checkedOutTotal }}</div>
                <div class="kpi-lbl">Sudah Absen Pulang</div>
            </td>
            <td class="kpi-cell {{ $stats['missing_checkout'] > 0 ? 'kpi-cell-warn' : '' }}" style="width: 25%;">
                <div class="kpi-num">{{ $stats['missing_checkout'] }}</div>
                <div class="kpi-lbl">Belum Absen Pulang</div>
            </td>
            <td class="kpi-cell" style="width: 25%;">
                <div class="kpi-num">{{ $monitoring['total_exported'] }}</div>
                <div class="kpi-lbl">Total Data Diekspor</div>
            </td>
        @elseif($isJournalOnly)
            <td class="kpi-cell" style="width: 25%;">
                <div class="kpi-num">{{ $stats['expected'] }}</div>
                <div class="kpi-lbl">Wajib Hadir (Dari {{ $stats['total'] }})</div>
            </td>
            <td class="kpi-cell kpi-cell-success" style="width: 25%;">
                <div class="kpi-num">{{ $journalFilledTotal }}</div>
                <div class="kpi-lbl">Sudah Isi Jurnal</div>
            </td>
            <td class="kpi-cell {{ $stats['missing_journal'] > 0 ? 'kpi-cell-warn' : '' }}" style="width: 25%;">
                <div class="kpi-num">{{ $stats['missing_journal'] }}</div>
                <div class="kpi-lbl">Belum Isi Jurnal</div>
            </td>
            <td class="kpi-cell" style="width: 25%;">
                <div class="kpi-num">{{ $monitoring['total_exported'] }}</div>
                <div class="kpi-lbl">Total Data Diekspor</div>
            </td>
        @elseif($isStaffOverriddenOnly)
            <td class="kpi-cell" style="width: 25%;">
                <div class="kpi-num">{{ $stats['total'] }}</div>
                <div class="kpi-lbl">Total Siswa Aktif</div>
            </td>
            <td class="kpi-cell" style="width: 25%;">
                <div class="kpi-num">{{ $stats['expected'] }}</div>
                <div class="kpi-lbl">Wajib Hadir</div>
            </td>
            <td class="kpi-cell {{ ($stats['overridden_staff'] ?? 0) > 0 ? 'kpi-cell-violet' : '' }}" style="width: 25%;">
                <div class="kpi-num">{{ $stats['overridden_staff'] ?? 0 }}</div>
                <div class="kpi-lbl">Override Kajur / Guru</div>
            </td>
            <td class="kpi-cell" style="width: 25%;">
                <div class="kpi-num">{{ $monitoring['total_exported'] }}</div>
                <div class="kpi-lbl">Total Data Diekspor</div>
            </td>
        @else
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
        @endif
    </tr>
</table>

@if($showSummaryPage)
    <div class="section-heading">{{ $summaryHeading }} ({{ $dateCarbon->isoFormat('D MMMM Y') }})</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 5%;" class="text-center">No</th>
                @if($isCheckinOnly)
                    <th style="width: 43%;">Jurusan</th>
                    <th style="width: 13%;" class="text-right">Siswa Aktif</th>
                    <th style="width: 13%;" class="text-right">Wajib Hadir</th>
                    <th style="width: 13%;" class="text-right">Sudah Masuk</th>
                    <th style="width: 13%;" class="text-right">Belum Masuk</th>
                @elseif($isCheckoutOnly)
                    <th style="width: 43%;">Jurusan</th>
                    <th style="width: 13%;" class="text-right">Siswa Aktif</th>
                    <th style="width: 13%;" class="text-right">Wajib Hadir</th>
                    <th style="width: 13%;" class="text-right">Sudah Pulang</th>
                    <th style="width: 13%;" class="text-right">Belum Pulang</th>
                @elseif($isJournalOnly)
                    <th style="width: 43%;">Jurusan</th>
                    <th style="width: 13%;" class="text-right">Siswa Aktif</th>
                    <th style="width: 13%;" class="text-right">Wajib Hadir</th>
                    <th style="width: 13%;" class="text-right">Sudah Jurnal</th>
                    <th style="width: 13%;" class="text-right">Belum Jurnal</th>
                @elseif($isStaffOverriddenOnly)
                    <th style="width: 52%;">Jurusan</th>
                    <th style="width: 13%;" class="text-right">Siswa Aktif</th>
                    <th style="width: 13%;" class="text-right">Wajib Hadir</th>
                    <th style="width: 17%;" class="text-right">Override Kajur / Guru</th>
                @else
                    <th style="width: 31%;">Jurusan</th>
                    <th style="width: 10%;" class="text-right">Siswa Aktif</th>
                    <th style="width: 10%;" class="text-right">Wajib Hadir</th>
                    <th style="width: 11%;" class="text-right">Belum Masuk</th>
                    <th style="width: 11%;" class="text-right">Belum Pulang</th>
                    <th style="width: 11%;" class="text-right">Belum Jurnal</th>
                    <th style="width: 11%;" class="text-right">Data Lampiran</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach($majorSummary as $index => $summaryGroup)
                @php
                    $ms = $summaryGroup['stats'];
                    $msCheckedIn = max(0, (int) $ms['expected'] - (int) $ms['missing_checkin']);
                    $msCheckedOut = max(0, $msCheckedIn - (int) $ms['missing_checkout']);
                    $msJournalFilled = max(0, (int) $ms['expected'] - (int) $ms['missing_journal']);
                @endphp
                <tr>
                    <td class="text-center">{{ $index + 1 }}</td>
                    <td class="font-bold">{{ $summaryGroup['major_label'] }}</td>
                    <td class="text-right">{{ $ms['total'] }}</td>
                    <td class="text-right">{{ $ms['expected'] }}</td>
                    @if($isCheckinOnly)
                        <td class="text-right" style="color: #166534;">{{ $msCheckedIn }}</td>
                        <td class="text-right font-bold" style="{{ $ms['missing_checkin'] > 0 ? 'color: #991b1b;' : '' }}">{{ $ms['missing_checkin'] }}</td>
                    @elseif($isCheckoutOnly)
                        <td class="text-right" style="color: #166534;">{{ $msCheckedOut }}</td>
                        <td class="text-right font-bold" style="{{ $ms['missing_checkout'] > 0 ? 'color: #92400e;' : '' }}">{{ $ms['missing_checkout'] }}</td>
                    @elseif($isJournalOnly)
                        <td class="text-right" style="color: #166534;">{{ $msJournalFilled }}</td>
                        <td class="text-right font-bold" style="{{ $ms['missing_journal'] > 0 ? 'color: #92400e;' : '' }}">{{ $ms['missing_journal'] }}</td>
                    @elseif($isStaffOverriddenOnly)
                        <td class="text-right font-bold" style="{{ ($ms['overridden_staff'] ?? 0) > 0 ? 'color: #5b21b6;' : '' }}">{{ $ms['overridden_staff'] ?? 0 }}</td>
                    @else
                        <td class="text-right font-bold" style="{{ $ms['missing_checkin'] > 0 ? 'color: #991b1b;' : '' }}">{{ $ms['missing_checkin'] }}</td>
                        <td class="text-right font-bold" style="{{ $ms['missing_checkout'] > 0 ? 'color: #92400e;' : '' }}">{{ $ms['missing_checkout'] }}</td>
                        <td class="text-right font-bold" style="{{ $ms['missing_journal'] > 0 ? 'color: #92400e;' : '' }}">{{ $ms['missing_journal'] }}</td>
                        <td class="text-right font-bold">{{ $ms['exported_count'] }}</td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

<!-- ==================== RINCIAN TERPISAH PER JURUSAN ==================== -->
@if($majorGroups->isEmpty())
    <div class="empty-box">
        <strong>Tidak Ada Data pada Filter Ini:</strong> {{ $emptyGlobalMessage }}
    </div>
@else
    @foreach($majorGroups as $group)
        @php
            $gs = $group['stats'];
            $gsCheckedIn = max(0, (int) $gs['expected'] - (int) $gs['missing_checkin']);
            $gsCheckedOut = max(0, $gsCheckedIn - (int) $gs['missing_checkout']);
            $gsJournalFilled = max(0, (int) $gs['expected'] - (int) $gs['missing_journal']);
        @endphp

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
                @if($isCheckinOnly)
                    Siswa Aktif: <strong>{{ $gs['total'] }}</strong> &bull;
                    Wajib Hadir: <strong>{{ $gs['expected'] }}</strong> &bull;
                    Sudah Absen Masuk: <strong>{{ $gsCheckedIn }}</strong> &bull;
                    Belum Absen Masuk: <strong>{{ $gs['missing_checkin'] }} siswa</strong>
                @elseif($isCheckoutOnly)
                    Siswa Aktif: <strong>{{ $gs['total'] }}</strong> &bull;
                    Wajib Hadir: <strong>{{ $gs['expected'] }}</strong> &bull;
                    Sudah Absen Pulang: <strong>{{ $gsCheckedOut }}</strong> &bull;
                    Belum Absen Pulang: <strong>{{ $gs['missing_checkout'] }} siswa</strong>
                @elseif($isJournalOnly)
                    Siswa Aktif: <strong>{{ $gs['total'] }}</strong> &bull;
                    Wajib Hadir: <strong>{{ $gs['expected'] }}</strong> &bull;
                    Sudah Isi Jurnal: <strong>{{ $gsJournalFilled }}</strong> &bull;
                    Belum Isi Jurnal: <strong>{{ $gs['missing_journal'] }} siswa</strong>
                @elseif($isStaffOverriddenOnly)
                    Siswa Aktif: <strong>{{ $gs['total'] }}</strong> &bull;
                    Wajib Hadir: <strong>{{ $gs['expected'] }}</strong> &bull;
                    Di-Override Kajur / Guru Pembimbing: <strong>{{ $gs['overridden_staff'] ?? 0 }} siswa</strong>
                @else
                    Siswa Aktif: <strong>{{ $gs['total'] }}</strong> &bull;
                    Wajib Hadir: <strong>{{ $gs['expected'] }}</strong> &bull;
                    Belum Absen Masuk: <strong>{{ $gs['missing_checkin'] }}</strong> &bull;
                    Belum Absen Pulang: <strong>{{ $gs['missing_checkout'] }}</strong> &bull;
                    Belum Isi Jurnal: <strong>{{ $gs['missing_journal'] }}</strong> &bull;
                    Ditampilkan pada Daftar: <strong>{{ $gs['exported_count'] }} siswa</strong>
                @endif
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
                        @if($isCheckinOnly)
                            <th style="width: 26%;">Siswa &amp; Kelas</th>
                            <th style="width: 28%;">Perusahaan (DU/DI)</th>
                            <th style="width: 24%;">Guru Pembimbing</th>
                            <th style="width: 18%;">Status Absen Masuk</th>
                        @elseif($isCheckoutOnly)
                            <th style="width: 24%;">Siswa &amp; Kelas</th>
                            <th style="width: 24%;">Perusahaan (DU/DI)</th>
                            <th style="width: 20%;">Guru Pembimbing</th>
                            <th style="width: 14%;">Absen Masuk</th>
                            <th style="width: 14%;">Absen Pulang</th>
                        @elseif($isJournalOnly)
                            <th style="width: 26%;">Siswa &amp; Kelas</th>
                            <th style="width: 28%;">Perusahaan (DU/DI)</th>
                            <th style="width: 24%;">Guru Pembimbing</th>
                            <th style="width: 18%;">Status Jurnal Harian</th>
                        @elseif($isStaffOverriddenOnly)
                            <th style="width: 20%;">Siswa &amp; Kelas</th>
                            <th style="width: 20%;">Perusahaan (DU/DI)</th>
                            <th style="width: 16%;">Guru Pembimbing</th>
                            <th style="width: 15%;">Status Presensi</th>
                            <th style="width: 25%;">Detail Override (Kajur / Guru)</th>
                        @else
                            <th style="width: 20%;">Siswa &amp; Kelas</th>
                            <th style="width: 20%;">Perusahaan (DU/DI)</th>
                            <th style="width: 17%;">Guru Pembimbing</th>
                            <th style="width: 11%;">Absen Masuk</th>
                            <th style="width: 11%;">Absen Pulang</th>
                            <th style="width: 17%;">Jurnal Harian</th>
                        @endif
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
                            @if($isCheckinOnly)
                                <td>
                                    <span class="badge {{ $checkinBadge }}">{{ $row['checkin_status_label'] }}</span>
                                </td>
                            @elseif($isCheckoutOnly)
                                <td>
                                    <span class="badge {{ $checkinBadge }}">{{ $row['checkin_status_label'] }}</span>
                                </td>
                                <td>
                                    <span class="badge {{ $checkoutBadge }}">{{ $row['is_exempt'] ? '-' : $row['checkout_status_label'] }}</span>
                                </td>
                            @elseif($isJournalOnly)
                                <td>
                                    <span class="badge {{ $journalBadge }}">{{ $row['is_exempt'] ? '-' : $row['journal_status_label'] }}</span>
                                    @if(!empty($row['journal_summary']))
                                        <div class="journal-snippet">"{{ $row['journal_summary'] }}"</div>
                                    @endif
                                </td>
                            @elseif($isStaffOverriddenOnly)
                                <td>
                                    <div><span class="badge {{ $checkinBadge }}">{{ $row['checkin_status_label'] }}</span></div>
                                    @if(!$row['is_exempt'] && !empty($row['checkout_time']))
                                        <div style="margin-top: 3px;"><span class="badge {{ $checkoutBadge }}">{{ $row['checkout_status_label'] }}</span></div>
                                    @endif
                                </td>
                                <td>
                                    <div>
                                        <span class="badge badge-violet">Override {{ $row['override_actor_role'] ?? 'Guru' }}</span>
                                        @if(!empty($row['override_scope_label']))
                                            <span class="muted">({{ $row['override_scope_label'] }})</span>
                                        @endif
                                    </div>
                                    <div class="font-bold" style="margin-top: 2px;">{{ $row['override_actor_name'] ?? '-' }}</div>
                                    @if(!empty($row['override_notes']))
                                        <div class="journal-snippet">{{ $row['override_notes'] }}</div>
                                    @endif
                                </td>
                            @else
                                <td>
                                    <span class="badge {{ $checkinBadge }}">{{ $row['checkin_status_label'] }}</span>
                                    @if(!empty($row['is_staff_overridden']))
                                        <div class="muted" style="color: #5b21b6; margin-top: 2px;">Override {{ $row['override_actor_role'] }}</div>
                                    @endif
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
                            @endif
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
