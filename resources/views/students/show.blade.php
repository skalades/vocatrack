@extends($portalMeta['layout'] ?? 'layouts.app')

@section('title', 'Profil Lengkap Siswa: ' . ($student->user?->name ?? 'Siswa') . ' — VokaTrack')
@section('page_title', 'Profil & Riwayat Lengkap Siswa')
@section('page_subtitle', 'Informasi biodata, penempatan PKL, histori presensi beserta foto masuk/pulang, jurnal, izin, kendala, dan penilaian')
@section('hide_header', true)

@section('content')
@php
    use App\Services\StudentDetailService;
    use Carbon\Carbon;

    $studentUser = $student->user;
    $studentName = $studentUser?->name ?? 'Siswa';
    $profile = $studentUser?->profile;
    $class = $student->class;
    $major = $class?->major;
    $homeroomTeacher = $class?->homeroomTeacher?->user?->name;
    $waNumber = $studentUser?->formatted_wa_number;
    $activeTab = $filters['tab'] ?? 'presensi';
    $showRoute = route($portalMeta['showRouteName'], $student);

    $statusBadgeMap = [
        'hadir' => ['label' => 'Hadir', 'class' => 'bg-emerald-50 text-emerald-700 border-emerald-200'],
        'terlambat' => ['label' => 'Terlambat', 'class' => 'bg-amber-50 text-amber-700 border-amber-200'],
        'izin' => ['label' => 'Izin', 'class' => 'bg-sky-50 text-sky-700 border-sky-200'],
        'sakit' => ['label' => 'Sakit', 'class' => 'bg-purple-50 text-purple-700 border-purple-200'],
        'dinas_luar' => ['label' => 'Dinas Luar', 'class' => 'bg-teal-50 text-teal-700 border-teal-200'],
        'luar_kantor' => ['label' => 'WFH / Luar Kantor', 'class' => 'bg-indigo-50 text-indigo-700 border-indigo-200'],
        'alfa' => ['label' => 'Alfa', 'class' => 'bg-rose-50 text-rose-700 border-rose-200'],
    ];

    $journalStatusMap = [
        'approved' => ['label' => 'Disetujui', 'class' => 'bg-emerald-50 text-emerald-700 border-emerald-200'],
        'review_guru' => ['label' => 'Menunggu Guru', 'class' => 'bg-amber-50 text-amber-700 border-amber-200'],
        'pending_teacher' => ['label' => 'Menunggu Guru', 'class' => 'bg-amber-50 text-amber-700 border-amber-200'],
        'submitted' => ['label' => 'Menunggu DU/DI', 'class' => 'bg-sky-50 text-sky-700 border-sky-200'],
        'pending_dudi' => ['label' => 'Menunggu DU/DI', 'class' => 'bg-sky-50 text-sky-700 border-sky-200'],
        'revision' => ['label' => 'Perlu Revisi', 'class' => 'bg-rose-50 text-rose-700 border-rose-200'],
        'rejected' => ['label' => 'Ditolak / Revisi', 'class' => 'bg-rose-50 text-rose-700 border-rose-200'],
        'draft' => ['label' => 'Draft', 'class' => 'bg-slate-100 text-slate-600 border-slate-200'],
    ];

    $todayStatusInfo = $todayAttendance
        ? ($statusBadgeMap[$todayAttendance->status] ?? ['label' => ucfirst($todayAttendance->status), 'class' => 'bg-slate-100 text-slate-700 border-slate-200'])
        : null;

    $activeFilterCount = 0;
    if (($filters['placement_id'] ?? 'all') !== 'all') { $activeFilterCount++; }
    if (($filters['month'] ?? '') !== '') { $activeFilterCount++; }
    if (($filters['status'] ?? '') !== '') { $activeFilterCount++; }
    if (($filters['journal_status'] ?? '') !== '') { $activeFilterCount++; }

    $hasQuickActions = ($student->parent_monitoring_url && $student->is_parent_portal_active)
        || (($portalMeta['canDownloadPdf'] ?? false) && $activePlacement)
        || (($portalMeta['canImpersonate'] ?? false) && $studentUser)
        || !empty($waNumber);
@endphp

<div class="w-full space-y-4 lg:space-y-6 pb-8">

    {{-- Top Navigation & Horizontal Scrollable Quick Action Strip --}}
    <div class="flex flex-wrap items-center justify-between gap-2">
        <a href="{{ $portalMeta['backUrl'] }}"
           class="s360-back-btn inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200/80 text-xs font-bold text-slate-700 shadow-2xs transition-colors">
            <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
            <span>Kembali ke {{ $portalMeta['backLabel'] }}</span>
        </a>

        @if($hasQuickActions)
            <div class="flex items-center gap-2 overflow-x-auto no-scrollbar max-w-full py-0.5">
                @if($waNumber)
                    <a href="https://wa.me/{{ $waNumber }}" target="_blank" rel="noopener noreferrer"
                       class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200/90 text-xs font-bold transition-colors shrink-0 whitespace-nowrap">
                        <svg class="w-3.5 h-3.5 text-emerald-600" fill="currentColor" viewBox="0 0 24 24"><path d="M12.04 2c-5.46 0-9.91 4.45-9.91 9.91 0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38c1.45.79 3.08 1.21 4.74 1.21 5.46 0 9.91-4.45 9.91-9.91 0-2.65-1.03-5.14-2.9-7.01A9.816 9.816 0 0 0 12.04 2zm.01 1.67c4.54 0 8.24 3.7 8.24 8.24 0 2.2-.86 4.28-2.42 5.84a8.19 8.19 0 0 1-5.82 2.41c-1.46 0-2.9-.38-4.17-1.11l-.3-.17-3.1.81.83-3.02-.2-.31a8.16 8.16 0 0 1-1.25-4.45c0-4.54 3.7-8.24 8.24-8.24zm4.51 11.66c-.25-.13-1.47-.72-1.7-.81-.23-.08-.39-.13-.56.13-.17.25-.64.81-.79.97-.14.17-.29.19-.54.06-.25-.13-1.06-.39-2.02-1.24-.75-.67-1.26-1.49-1.41-1.74-.15-.25-.02-.39.11-.51.11-.11.25-.29.37-.43.13-.15.17-.25.25-.42.08-.17.04-.32-.02-.45-.06-.13-.56-1.35-.77-1.84-.2-.48-.41-.42-.56-.43h-.48c-.17 0-.44.06-.67.31-.23.25-.88.86-.88 2.1 0 1.24.9 2.44 1.03 2.61.13.17 1.77 2.7 4.29 3.79.6.26 1.07.41 1.43.53.6.19 1.15.16 1.58.1.48-.07 1.47-.6 1.68-1.18.21-.58.21-1.07.15-1.18-.06-.11-.22-.18-.47-.31z"/></svg>
                        <span>WhatsApp</span>
                    </a>
                @endif

                @if($student->parent_monitoring_url && $student->is_parent_portal_active)
                    <a href="{{ $student->parent_monitoring_url }}" target="_blank" rel="noopener noreferrer"
                       class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-white hover:bg-slate-50 text-slate-800 border border-slate-200/90 text-xs font-bold shadow-2xs transition-colors shrink-0 whitespace-nowrap">
                        <svg class="w-3.5 h-3.5 text-[#0B2B25]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        <span>Portal Ortu</span>
                    </a>
                @endif

                @if(($portalMeta['canDownloadPdf'] ?? false) && $activePlacement)
                    <a href="{{ route('guru.reports.download', $activePlacement->id) }}"
                       class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-[#0B2B25] hover:bg-[#071E1A] text-[#C6F26B] text-xs font-extrabold shadow-xs transition-colors shrink-0 whitespace-nowrap">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        <span>Unduh Laporan PDF</span>
                    </a>
                @endif

                @if(($portalMeta['canImpersonate'] ?? false) && $studentUser)
                    <form action="{{ route('impersonate.start', $studentUser) }}" method="POST" class="inline shrink-0" onsubmit="return confirm('Masuk sebagai {{ addslashes($studentName) }} (Mode Impersonasi)?')">
                        @csrf
                        <button type="submit" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 text-xs font-bold transition-colors cursor-pointer whitespace-nowrap">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"/></svg>
                            <span>Login As Siswa</span>
                        </button>
                    </form>
                @endif
            </div>
        @endif
    </div>

    {{-- Hero Profile Banner --}}
    <div class="s360-hero-card relative overflow-hidden bg-[#0B2B25] rounded-[24px] lg:rounded-[26px] p-4 sm:p-6 lg:p-7 text-white shadow-xl shadow-[#0B2B25]/15">
        <div class="absolute -right-24 -top-24 w-72 h-72 rounded-full border border-white/[0.07] pointer-events-none"></div>
        <div class="absolute -left-20 -bottom-24 w-64 h-64 rounded-full bg-[#C6F26B]/10 blur-3xl pointer-events-none"></div>

        <div class="relative space-y-4">
            {{-- Top Status Row --}}
            <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-white/10">
                <div class="flex flex-wrap items-center gap-2 min-w-0">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-[#C6F26B] text-[#0B2B25] uppercase tracking-wider shrink-0">
                        {{ $portalMeta['badge'] }}
                    </span>
                    <span class="s360-desktop-only items-center gap-2">
                        <span class="text-xs text-white/30">&bull;</span>
                        <span class="text-xs font-semibold text-[#A9C2B9]">Profil Lengkap 360&deg; Siswa PKL</span>
                    </span>
                </div>

                <div class="flex flex-wrap items-center gap-1.5">
                    @if($todayAttendance && $todayStatusInfo)
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10.5px] font-bold bg-white/10 border border-white/15 text-white">
                            <span class="w-1.5 h-1.5 rounded-full bg-[#C6F26B] animate-pulse shrink-0"></span>
                            <span>Hari Ini: {{ $todayStatusInfo['label'] }}</span>
                            @if($todayAttendance->checkin_time)
                                <span class="font-mono text-[#C6F26B]">({{ substr((string) $todayAttendance->checkin_time, 0, 5) }}{{ $todayAttendance->checkout_time ? ' – ' . substr((string) $todayAttendance->checkout_time, 0, 5) : '' }})</span>
                            @endif
                        </span>
                    @elseif($activePlacement)
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10.5px] font-bold bg-amber-400/15 border border-amber-300/30 text-amber-200">
                            <span class="w-1.5 h-1.5 rounded-full bg-amber-300 shrink-0"></span>
                            <span>Hari Ini: Belum Presensi</span>
                        </span>
                    @endif
                </div>
            </div>

            {{-- Student Identity Row --}}
            <div class="flex items-start gap-3.5 min-w-0">
                <div class="w-14 h-14 lg:w-20 lg:h-20 rounded-2xl bg-[#C6F26B] text-[#0B2B25] font-display font-black text-xl lg:text-3xl flex items-center justify-center shrink-0 shadow-lg shadow-[#C6F26B]/20">
                    {{ strtoupper(mb_substr($studentName, 0, 1)) }}
                </div>
                <div class="min-w-0 flex-1 space-y-1.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="font-display text-lg sm:text-xl lg:text-2xl font-bold tracking-tight text-white leading-tight">
                            {{ $studentName }}
                        </h1>
                        @if($activePlacement)
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-400/20 text-[#C6F26B] border border-[#C6F26B]/30 uppercase tracking-wider">
                                {{ $activePlacement->computed_status_label }}
                            </span>
                        @else
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-400/20 text-amber-200 border border-amber-300/30 uppercase tracking-wider">
                                Belum Plotting PKL
                            </span>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1 text-[11.5px] lg:text-xs text-[#D1E3DC] font-medium">
                        <span class="font-mono">NISN: <strong class="text-white">{{ $student->nisn ?? '-' }}</strong></span>
                        <span class="text-white/25">&bull;</span>
                        <span class="font-mono">NIS: <strong class="text-white">{{ $student->nis ?? '-' }}</strong></span>
                        <span class="text-white/25">&bull;</span>
                        <span>Kelas <strong class="text-white">{{ $class?->name ?? '-' }}</strong></span>
                        @if($major)
                            <span class="text-white/25">&bull;</span>
                            <span>{{ $major->name }}</span>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1 text-[11px] text-[#A9C2B9]">
                        <span>{{ ($profile?->gender ?? 'L') === 'P' ? 'Perempuan' : 'Laki-Laki' }}</span>
                        <span class="text-white/25">&bull;</span>
                        <span class="font-mono break-all">{{ $studentUser?->email ?? '-' }}</span>
                        @if($waNumber)
                            <span class="text-white/25">&bull;</span>
                            <a href="https://wa.me/{{ $waNumber }}" target="_blank" rel="noopener noreferrer"
                               class="inline-flex items-center gap-1 text-[#C6F26B] hover:underline font-semibold">
                                <span>WA: {{ $profile?->phone ?? $studentUser?->wa_number }}</span>
                            </a>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Active Placement Metadata Grid (2x2 crisp bento on mobile/440px, 4-col on desktop) --}}
            <div class="s360-shell-2col grid grid-cols-2 lg:grid-cols-4 gap-2 sm:gap-3 pt-0.5">
                <div class="rounded-2xl bg-white/[0.06] border border-white/10 p-2.5 lg:p-3.5 min-w-0">
                    <span class="text-[9.5px] font-bold uppercase tracking-wider text-[#A9C2B9] block truncate">Mitra DU/DI Aktif</span>
                    <span class="text-xs lg:text-sm font-bold text-white block mt-1 truncate" title="{{ $activePlacement?->company?->name ?? 'Belum Ditempatkan' }}">
                        {{ $activePlacement?->company?->name ?? 'Belum Ditempatkan' }}
                    </span>
                    <span class="text-[10.5px] text-[#A9C2B9] block mt-0.5 truncate">
                        @if($activePlacement?->effective_start_date && $activePlacement?->effective_end_date)
                            {{ $activePlacement->effective_start_date->format('d M Y') }} – {{ $activePlacement->effective_end_date->format('d M Y') }}
                        @else
                            {{ $activePlacement?->pklPeriod?->name ?? 'Belum ada periode' }}
                        @endif
                    </span>
                </div>

                <div class="rounded-2xl bg-white/[0.06] border border-white/10 p-2.5 lg:p-3.5 min-w-0">
                    <span class="text-[9.5px] font-bold uppercase tracking-wider text-[#A9C2B9] block truncate">Guru Pembimbing</span>
                    <span class="text-xs lg:text-sm font-bold text-white block mt-1 truncate">
                        {{ $activePlacement?->teacher?->user?->name ?? 'Belum Ditunjuk' }}
                    </span>
                    <span class="text-[10.5px] text-[#A9C2B9] block mt-0.5 truncate">
                        {{ $activePlacement?->teacher?->nip ? 'NIP: ' . $activePlacement->teacher->nip : 'Pembimbing Sekolah' }}
                    </span>
                </div>

                <div class="rounded-2xl bg-white/[0.06] border border-white/10 p-2.5 lg:p-3.5 min-w-0">
                    <span class="text-[9.5px] font-bold uppercase tracking-wider text-[#A9C2B9] block truncate">Pembimbing DU/DI</span>
                    <span class="text-xs lg:text-sm font-bold text-white block mt-1 truncate">
                        {{ $activePlacement?->supervisor?->user?->name ?? ($activePlacement?->company?->contact_person ?? 'Belum Terdata') }}
                    </span>
                    <span class="text-[10.5px] text-[#A9C2B9] block mt-0.5 truncate">
                        {{ $activePlacement?->company?->phone ? 'Kontak: ' . $activePlacement->company->phone : 'Supervisor Lapangan' }}
                    </span>
                </div>

                <div class="rounded-2xl bg-white/[0.06] border border-white/10 p-2.5 lg:p-3.5 min-w-0">
                    <span class="text-[9.5px] font-bold uppercase tracking-wider text-[#A9C2B9] block truncate">Wali Kelas &amp; Shift</span>
                    <span class="text-xs lg:text-sm font-bold text-white block mt-1 truncate">
                        {{ $homeroomTeacher ?? 'Belum Diatur' }}
                    </span>
                    <span class="text-[10.5px] text-[#C6F26B] font-semibold block mt-0.5 truncate">
                        Shift: {{ $activeWorkGroupName }}
                    </span>
                </div>
            </div>
        </div>
    </div>

    {{-- 5-Card Executive KPI Strip (2+2+1 bento on mobile/440px, 5-col on xl desktop) --}}
    <div class="s360-shell-2col grid grid-cols-2 md:grid-cols-3 xl:grid-cols-5 gap-2.5 sm:gap-4">
        <div class="s360-kpi-card bg-white rounded-2xl border border-slate-200/80 p-3.5 lg:p-4 shadow-2xs">
            <span class="text-[10px] font-extrabold text-slate-500 uppercase tracking-wider block truncate">Tingkat Kehadiran</span>
            <div class="flex items-baseline gap-1.5 mt-1.5">
                <span class="font-space text-xl lg:text-2xl font-black tabular-nums {{ $attendanceStats['rate'] >= 85 ? 'text-emerald-700' : ($attendanceStats['rate'] >= 70 ? 'text-amber-700' : 'text-rose-700') }}">
                    {{ $attendanceStats['rate'] }}%
                </span>
                <span class="text-[10.5px] font-semibold text-slate-400 tabular-nums">
                    {{ $attendanceStats['present_total'] }}/{{ $attendanceStats['scheduled_days'] ?? $attendanceStats['total_recorded'] }} hr
                </span>
            </div>
            <p class="text-[10.5px] text-slate-500 mt-1 truncate">
                {{ $attendanceStats['hadir'] }} Hadir &bull; {{ $attendanceStats['terlambat'] }} Telat
            </p>
        </div>

        <div class="s360-kpi-card bg-white rounded-2xl border border-slate-200/80 p-3.5 lg:p-4 shadow-2xs">
            <span class="text-[10px] font-extrabold text-slate-500 uppercase tracking-wider block truncate">Foto Masuk &amp; Pulang</span>
            <div class="flex items-baseline gap-1.5 mt-1.5">
                <span class="font-space text-xl lg:text-2xl font-black tabular-nums text-indigo-700">{{ $attendanceStats['checkin_photos'] }}</span>
                <span class="text-xs font-bold text-slate-400">/</span>
                <span class="font-space text-lg lg:text-xl font-black tabular-nums text-emerald-700">{{ $attendanceStats['checkout_photos'] }}</span>
            </div>
            <p class="text-[10.5px] text-slate-500 mt-1 truncate">
                Swafoto Masuk &bull; Pulang
            </p>
        </div>

        <div class="s360-kpi-card bg-white rounded-2xl border border-slate-200/80 p-3.5 lg:p-4 shadow-2xs">
            <span class="text-[10px] font-extrabold text-slate-500 uppercase tracking-wider block truncate">Jurnal &amp; Dokumentasi</span>
            <div class="flex items-baseline gap-1.5 mt-1.5">
                <span class="font-space text-xl lg:text-2xl font-black tabular-nums text-slate-900">{{ $journalStats['approved'] }}</span>
                <span class="text-[10.5px] font-semibold text-slate-400">dari {{ $journalStats['total'] }}</span>
            </div>
            <p class="text-[10.5px] text-slate-500 mt-1 truncate">
                {{ $journalStats['photos_count'] }} foto &bull; {{ $journalStats['pending'] }} menunggu
            </p>
        </div>

        <div class="s360-kpi-card bg-white rounded-2xl border border-slate-200/80 p-3.5 lg:p-4 shadow-2xs">
            <span class="text-[10px] font-extrabold text-slate-500 uppercase tracking-wider block truncate">Disiplin &amp; Geofence</span>
            <div class="flex items-baseline gap-1.5 mt-1.5">
                <span class="font-space text-xl lg:text-2xl font-black tabular-nums {{ $attendanceStats['alfa'] > 0 ? 'text-rose-700' : 'text-emerald-700' }}">
                    {{ $attendanceStats['alfa'] }}
                </span>
                <span class="text-[10.5px] font-bold text-rose-600">Alfa</span>
            </div>
            <p class="text-[10.5px] text-slate-500 mt-1 truncate">
                {{ $attendanceStats['izin'] + $attendanceStats['sakit'] }} Izin/Sakit &bull; {{ $attendanceStats['outside_radius'] }} Luar
            </p>
        </div>

        <div class="s360-kpi-card s360-shell-span2 col-span-2 md:col-span-1 bg-white rounded-2xl border border-slate-200/80 p-3.5 lg:p-4 shadow-2xs flex items-center justify-between gap-3 md:block">
            <div class="min-w-0">
                <span class="text-[10px] font-extrabold text-slate-500 uppercase tracking-wider block truncate">Nilai Akhir &amp; Kendala</span>
                <div class="flex items-baseline gap-2 mt-1">
                    <span class="font-space text-xl lg:text-2xl font-black tabular-nums text-slate-900">
                        {{ $primaryAssessment && $primaryAssessment->final_score !== null ? number_format($primaryAssessment->final_score, 1) : '—' }}
                    </span>
                    @if($primaryCertificate)
                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">Tersertifikasi</span>
                    @endif
                </div>
            </div>
            <p class="text-[11px] md:mt-1 shrink-0 {{ $openIncidentsCount > 0 ? 'text-rose-600 font-bold bg-rose-50 px-2.5 py-1 rounded-full border border-rose-200 md:bg-transparent md:p-0 md:border-0' : 'text-slate-500' }}">
                {{ $openIncidentsCount > 0 ? $openIncidentsCount . ' kendala/SOS aktif' : $incidents->count() . ' riwayat kendala' }}
            </p>
        </div>
    </div>

    {{-- 14-Day Visual Attendance Strip (Guaranteed 2x7 grid on mobile & 440px preview) --}}
    <div class="bg-white rounded-2xl border border-slate-200/80 p-3.5 sm:p-5 shadow-2xs space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-xs sm:text-sm font-extrabold text-slate-900">Rekam Kehadiran 14 Hari Terakhir</h2>
                <p class="text-[11px] text-slate-500">Tap tanggal berstatus untuk buka foto masuk/pulang &amp; peta GPS.</p>
            </div>
            <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1 text-[10px] font-bold text-slate-500">
                <span class="inline-flex items-center gap-1"><span class="w-2 h-2 rounded bg-emerald-500"></span> Hadir</span>
                <span class="inline-flex items-center gap-1"><span class="w-2 h-2 rounded bg-amber-400"></span> Telat</span>
                <span class="inline-flex items-center gap-1"><span class="w-2 h-2 rounded bg-sky-400"></span> Izin/Sakit</span>
                <span class="inline-flex items-center gap-1"><span class="w-2 h-2 rounded bg-rose-500"></span> Alfa</span>
            </div>
        </div>

        <div class="s360-strip-7col grid grid-cols-7 sm:grid-cols-14 gap-1.5">
            @foreach($recentStrip as $day)
                @php
                    $att = $day['attendance'];
                    $boxClass = match ($day['status']) {
                        'hadir' => 'bg-emerald-500 text-white border-emerald-600 hover:bg-emerald-600',
                        'terlambat' => 'bg-amber-400 text-amber-950 border-amber-500 hover:bg-amber-500',
                        'izin', 'sakit', 'dinas_luar', 'luar_kantor' => 'bg-sky-500 text-white border-sky-600 hover:bg-sky-600',
                        'alfa' => 'bg-rose-500 text-white border-rose-600 hover:bg-rose-600',
                        default => $day['is_weekend']
                            ? 'bg-slate-100/80 text-slate-400 border-slate-200/70'
                            : 'bg-slate-50 text-slate-400 border-slate-200/80',
                    };
                    $shortCode = match ($day['status']) {
                        'hadir' => 'H',
                        'terlambat' => 'T',
                        'izin' => 'I',
                        'sakit' => 'S',
                        'dinas_luar' => 'DL',
                        'luar_kantor' => 'LK',
                        'alfa' => 'A',
                        default => '·',
                    };
                @endphp
                @if($att)
                    <button type="button"
                            onclick='showAttendanceDetail(@json(StudentDetailService::buildAttendanceModalPayload($att, $student)))'
                            title="{{ Carbon::parse($day['date'])->isoFormat('dddd, D MMM Y') }} — {{ ucfirst(str_replace('_', ' ', $att->status)) }}"
                            class="min-h-[50px] rounded-xl border p-1.5 text-center transition-all active:scale-95 cursor-pointer shadow-2xs {{ $boxClass }}">
                        <span class="block text-[9px] font-semibold opacity-85 leading-none">{{ $day['day_short'] }}</span>
                        <span class="block text-xs font-black font-mono mt-0.5 leading-tight">{{ $day['day_num'] }}</span>
                        <span class="block text-[9px] font-black mt-0.5 leading-none">{{ $shortCode }}</span>
                    </button>
                @else
                    <div title="{{ Carbon::parse($day['date'])->isoFormat('dddd, D MMM Y') }} — Tidak ada catatan"
                         class="min-h-[50px] rounded-xl border p-1.5 text-center flex flex-col justify-center {{ $boxClass }}">
                        <span class="block text-[9px] font-semibold opacity-75 leading-none">{{ $day['day_short'] }}</span>
                        <span class="block text-xs font-bold font-mono mt-0.5 leading-tight">{{ $day['day_num'] }}</span>
                        <span class="block text-[9px] font-bold mt-0.5 leading-none">{{ $shortCode }}</span>
                    </div>
                @endif
            @endforeach
        </div>
    </div>

    {{-- Global Filter Bar + Tabs --}}
    <div class="bg-white rounded-3xl border border-slate-200/80 shadow-2xs overflow-hidden">

        {{-- Scrollable Native-Feel Tab Navigation --}}
        <div class="px-2.5 sm:px-5 pt-2.5 border-b border-slate-200/80 bg-slate-50/80">
            <div class="flex items-center gap-1 overflow-x-auto no-scrollbar -mb-px" role="tablist">
                <button type="button" data-tab-btn="presensi" onclick="switchStudentTab('presensi')"
                        class="student-tab-btn inline-flex items-center gap-1.5 px-3 lg:px-4 py-2.5 lg:py-3 text-xs font-extrabold border-b-2 transition-colors whitespace-nowrap shrink-0 cursor-pointer {{ $activeTab === 'presensi' ? 'border-[#0B2B25] text-[#0B2B25] bg-white rounded-t-xl' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
                    <svg class="w-3.5 h-3.5 lg:w-4 lg:h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><circle cx="12" cy="13" r="4"/></svg>
                    <span>Presensi &amp; Foto</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-mono {{ $activeTab === 'presensi' ? 'bg-[#0B2B25] text-[#C6F26B]' : 'bg-slate-200/70 text-slate-700' }}">{{ $attendances->count() }}</span>
                </button>

                <button type="button" data-tab-btn="jurnal" onclick="switchStudentTab('jurnal')"
                        class="student-tab-btn inline-flex items-center gap-1.5 px-3 lg:px-4 py-2.5 lg:py-3 text-xs font-extrabold border-b-2 transition-colors whitespace-nowrap shrink-0 cursor-pointer {{ $activeTab === 'jurnal' ? 'border-[#0B2B25] text-[#0B2B25] bg-white rounded-t-xl' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
                    <svg class="w-3.5 h-3.5 lg:w-4 lg:h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                    <span>Jurnal</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-mono {{ $activeTab === 'jurnal' ? 'bg-[#0B2B25] text-[#C6F26B]' : 'bg-slate-200/70 text-slate-700' }}">{{ $journals->count() }}</span>
                </button>

                <button type="button" data-tab-btn="penempatan" onclick="switchStudentTab('penempatan')"
                        class="student-tab-btn inline-flex items-center gap-1.5 px-3 lg:px-4 py-2.5 lg:py-3 text-xs font-extrabold border-b-2 transition-colors whitespace-nowrap shrink-0 cursor-pointer {{ $activeTab === 'penempatan' ? 'border-[#0B2B25] text-[#0B2B25] bg-white rounded-t-xl' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
                    <svg class="w-3.5 h-3.5 lg:w-4 lg:h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                    <span>PKL &amp; Supervisi</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-mono {{ $activeTab === 'penempatan' ? 'bg-[#0B2B25] text-[#C6F26B]' : 'bg-slate-200/70 text-slate-700' }}">{{ $placements->count() }}</span>
                </button>

                <button type="button" data-tab-btn="lainnya" onclick="switchStudentTab('lainnya')"
                        class="student-tab-btn inline-flex items-center gap-1.5 px-3 lg:px-4 py-2.5 lg:py-3 text-xs font-extrabold border-b-2 transition-colors whitespace-nowrap shrink-0 cursor-pointer {{ $activeTab === 'lainnya' ? 'border-[#0B2B25] text-[#0B2B25] bg-white rounded-t-xl' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
                    <svg class="w-3.5 h-3.5 lg:w-4 lg:h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <span>Izin, Kendala &amp; Nilai</span>
                    @if($openIncidentsCount > 0)
                        <span class="px-1.5 py-0.5 rounded-full text-[10px] font-black bg-rose-100 text-rose-700">{{ $openIncidentsCount }}</span>
                    @else
                        <span class="px-1.5 py-0.5 rounded-full text-[10px] font-mono {{ $activeTab === 'lainnya' ? 'bg-[#0B2B25] text-[#C6F26B]' : 'bg-slate-200/70 text-slate-700' }}">{{ $attendanceRequests->count() + $incidents->count() }}</span>
                    @endif
                </button>
            </div>
        </div>

        {{-- Mobile Collapsible Filter Trigger Bar --}}
        <div class="s360-mobile-flex items-center justify-between gap-2 px-3.5 py-2.5 bg-slate-50/60 border-b border-slate-100">
            <button type="button" onclick="toggleS360Filters()" id="s360-filter-toggle-btn"
                    class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl bg-white border border-slate-200/90 text-xs font-bold text-slate-800 shadow-2xs active:scale-95 transition-all cursor-pointer">
                <svg class="w-3.5 h-3.5 text-[#0B2B25]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
                <span>Filter Riwayat</span>
                @if($activeFilterCount > 0)
                    <span class="px-1.5 py-0.5 rounded-full bg-[#0B2B25] text-[#C6F26B] text-[10px] font-extrabold font-mono leading-none">{{ $activeFilterCount }}</span>
                @endif
                <svg id="s360-filter-chevron" class="w-3.5 h-3.5 text-slate-400 transition-transform duration-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
            </button>

            <div class="flex items-center gap-1.5 min-w-0">
                @if($activeFilterCount > 0)
                    <a href="{{ $showRoute }}" class="px-2.5 py-1.5 rounded-xl bg-rose-50 text-rose-700 border border-rose-200 text-[11px] font-bold whitespace-nowrap">
                        Reset Filter
                    </a>
                @else
                    <span class="text-[11px] font-medium text-slate-400 truncate">Semua periode &amp; status</span>
                @endif
            </div>
        </div>

        {{-- Filter Bar (Always visible on Desktop, collapsible on Mobile/440px Shell) --}}
        <form method="GET" action="{{ $showRoute }}" id="student-detail-filter-form"
              class="s360-filter-panel p-3.5 sm:px-6 bg-slate-50/40 border-b border-slate-100 flex-wrap items-end gap-3 {{ $activeFilterCount > 0 ? 'is-open' : '' }}">
            <input type="hidden" name="tab" id="filter-tab-input" value="{{ $activeTab }}">

            @if($placements->count() > 1)
                <div class="min-w-[180px] flex-1 sm:flex-none">
                    <label class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1">Penempatan DU/DI</label>
                    <select name="placement_id" onchange="this.form.submit()" class="w-full text-xs font-semibold px-3 py-2 rounded-xl bg-white border border-slate-200 text-slate-800">
                        <option value="all" {{ $filters['placement_id'] === 'all' ? 'selected' : '' }}>Semua Penempatan ({{ $placements->count() }})</option>
                        @foreach($placements as $pl)
                            <option value="{{ $pl->id }}" {{ $filters['placement_id'] === (string) $pl->id ? 'selected' : '' }}>
                                {{ $pl->company?->name ?? 'DU/DI' }} ({{ $pl->pklPeriod?->name ?? 'Periode' }})
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="min-w-[150px]">
                <label class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1">Filter Bulan</label>
                <select name="month" onchange="this.form.submit()" class="w-full text-xs font-semibold px-3 py-2 rounded-xl bg-white border border-slate-200 text-slate-800">
                    <option value="">Semua Bulan</option>
                    @foreach($availableMonths as $mStr)
                        <option value="{{ $mStr }}" {{ $filters['month'] === $mStr ? 'selected' : '' }}>
                            {{ Carbon::parse($mStr . '-01')->translatedFormat('F Y') }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="min-w-[165px]">
                <label class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1">Status Presensi</label>
                <select name="status" onchange="this.form.submit()" class="w-full text-xs font-semibold px-3 py-2 rounded-xl bg-white border border-slate-200 text-slate-800">
                    <option value="">Semua Status</option>
                    <option value="hadir" {{ $filters['status'] === 'hadir' ? 'selected' : '' }}>Hadir</option>
                    <option value="terlambat" {{ $filters['status'] === 'terlambat' ? 'selected' : '' }}>Terlambat</option>
                    <option value="izin_sakit" {{ $filters['status'] === 'izin_sakit' ? 'selected' : '' }}>Izin / Sakit / Dinas</option>
                    <option value="alfa" {{ $filters['status'] === 'alfa' ? 'selected' : '' }}>Alfa</option>
                    <option value="with_photo" {{ $filters['status'] === 'with_photo' ? 'selected' : '' }}>Ada Foto Masuk/Pulang</option>
                    <option value="outside_radius" {{ $filters['status'] === 'outside_radius' ? 'selected' : '' }}>Luar Radius GPS</option>
                </select>
            </div>

            <div class="min-w-[155px]">
                <label class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1">Status Jurnal</label>
                <select name="journal_status" onchange="this.form.submit()" class="w-full text-xs font-semibold px-3 py-2 rounded-xl bg-white border border-slate-200 text-slate-800">
                    <option value="">Semua Jurnal</option>
                    <option value="approved" {{ $filters['journal_status'] === 'approved' ? 'selected' : '' }}>Disetujui</option>
                    <option value="pending" {{ $filters['journal_status'] === 'pending' ? 'selected' : '' }}>Menunggu Verifikasi</option>
                    <option value="revision" {{ $filters['journal_status'] === 'revision' ? 'selected' : '' }}>Perlu Revisi</option>
                    <option value="draft" {{ $filters['journal_status'] === 'draft' ? 'selected' : '' }}>Draft</option>
                </select>
            </div>

            @if($activeFilterCount > 0)
                <a href="{{ $showRoute }}" class="px-3 py-2 rounded-xl bg-slate-200/80 hover:bg-slate-200 text-slate-700 text-xs font-bold text-center transition-colors">
                    Reset Filter
                </a>
            @endif
        </form>

        {{-- TAB 1: HISTORI PRESENSI & FOTO MASUK / PULANG --}}
        <div id="tab-panel-presensi" class="student-tab-panel p-3.5 sm:p-6 {{ $activeTab === 'presensi' ? '' : 'hidden' }}">
            @if($attendances->isEmpty())
                <x-empty-state
                    title="Belum Ada Data Presensi"
                    description="Tidak ada catatan presensi siswa untuk filter yang dipilih."
                />
            @else
                <div class="space-y-3">
                    @foreach($attendances as $att)
                        @php
                            $stBadge = $statusBadgeMap[$att->status] ?? ['label' => ucfirst($att->status), 'class' => 'bg-slate-100 text-slate-700 border-slate-200'];
                            $modalPayload = StudentDetailService::buildAttendanceModalPayload($att, $student);
                            $attDateObj = Carbon::parse($att->date);
                        @endphp
                        <div class="s360-shell-stack rounded-2xl border border-slate-200/80 bg-white hover:border-slate-300 transition-all p-3.5 lg:p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-3 lg:gap-4 shadow-2xs">
                            {{-- Left: Date + Status + Times + Geofence --}}
                            <div class="flex items-start gap-3 min-w-0 flex-1">
                                <div class="w-12 lg:w-14 rounded-2xl bg-slate-50 border border-slate-200/80 py-2 px-1 text-center shrink-0">
                                    <span class="block text-[9.5px] font-extrabold uppercase text-slate-400">{{ $attDateObj->isoFormat('ddd') }}</span>
                                    <span class="block text-base lg:text-lg font-black font-mono text-slate-900 leading-tight">{{ $attDateObj->format('d') }}</span>
                                    <span class="block text-[9.5px] font-bold text-slate-500">{{ $attDateObj->isoFormat('MMM YY') }}</span>
                                </div>

                                <div class="min-w-0 flex-1 space-y-2">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10.5px] font-extrabold border {{ $stBadge['class'] }}">
                                            {{ $stBadge['label'] }}
                                        </span>

                                        @if($att->is_within_radius === true)
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                Dalam Radius
                                            </span>
                                        @elseif($att->is_within_radius === false)
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                                Luar Radius Masuk
                                            </span>
                                        @endif

                                        @if($att->is_checkout_within_radius === false)
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                                Luar Radius Pulang
                                            </span>
                                        @endif

                                        @if($att->isCheckinOverridden() || $att->isCheckoutOverridden())
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                                Override Pembimbing
                                            </span>
                                        @endif

                                        @if($att->is_mock_detected || $att->is_checkout_mock_detected)
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-black bg-rose-600 text-white">
                                                Fake GPS Terdeteksi
                                            </span>
                                        @endif
                                    </div>

                                    <div class="s360-shell-2col grid grid-cols-2 sm:grid-cols-3 gap-2 text-xs">
                                        <div class="rounded-xl bg-slate-50 px-2.5 py-1.5 border border-slate-100">
                                            <span class="text-[10px] text-slate-400 font-semibold block">Jam Masuk</span>
                                            <span class="font-mono font-extrabold text-indigo-700">{{ $att->checkin_time ? substr((string) $att->checkin_time, 0, 5) . ' WIB' : '—' }}</span>
                                        </div>
                                        <div class="rounded-xl bg-slate-50 px-2.5 py-1.5 border border-slate-100">
                                            <span class="text-[10px] text-slate-400 font-semibold block">Jam Pulang</span>
                                            <span class="font-mono font-extrabold {{ $att->checkout_time ? 'text-emerald-700' : 'text-amber-600' }}">
                                                {{ $att->checkout_time ? substr((string) $att->checkout_time, 0, 5) . ' WIB' : ($att->isPresentForJournal() ? 'Belum Pulang' : '—') }}
                                            </span>
                                        </div>
                                        <div class="s360-shell-span2 col-span-2 sm:col-span-1 rounded-xl bg-slate-50 px-2.5 py-1.5 border border-slate-100">
                                            <span class="text-[10px] text-slate-400 font-semibold block">Mitra DU/DI</span>
                                            <span class="font-bold text-slate-800 truncate block">{{ $att->studentPkl?->company?->name ?? '-' }}</span>
                                        </div>
                                    </div>

                                    @if($att->checkout_notes)
                                        <p class="text-[11px] text-slate-600 bg-slate-50/80 border border-slate-100 rounded-xl px-3 py-2 leading-relaxed">
                                            <strong class="text-slate-700">Catatan:</strong> {{ $att->checkout_notes }}
                                        </p>
                                    @endif
                                </div>
                            </div>

                            {{-- Right/Bottom: Side-by-side Check-in & Check-out Photos + Detail Button --}}
                            <div class="flex items-end gap-2.5 shrink-0 pt-2.5 lg:pt-0 border-t lg:border-t-0 border-slate-100">
                                {{-- Foto Masuk --}}
                                <div class="text-center space-y-1 shrink-0">
                                    <span class="block text-[9.5px] font-bold text-slate-500">Foto Masuk</span>
                                    @if($att->checkin_photo_url)
                                        <button type="button"
                                                onclick="openImageLightbox('{{ $att->checkin_photo_url }}', 'Foto Masuk — {{ addslashes($studentName) }} ({{ $attDateObj->format('d/m/Y') }})')"
                                                class="group relative w-16 h-16 lg:w-20 lg:h-20 rounded-xl lg:rounded-2xl overflow-hidden border border-slate-200 bg-slate-100 block cursor-pointer shadow-2xs">
                                            <img src="{{ $att->checkin_photo_url }}" alt="Foto Masuk" loading="lazy" class="w-full h-full object-cover group-hover:scale-105 transition-transform">
                                            <span class="absolute inset-0 bg-slate-950/35 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center text-white text-[10px] font-bold">
                                                Perbesar
                                            </span>
                                        </button>
                                    @else
                                        <div class="w-16 h-16 lg:w-20 lg:h-20 rounded-xl lg:rounded-2xl border border-dashed border-slate-200 bg-slate-50 flex flex-col items-center justify-center text-slate-400 text-[9.5px] font-semibold">
                                            <svg class="w-4 h-4 mb-0.5 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                            <span>Kosong</span>
                                        </div>
                                    @endif
                                </div>

                                {{-- Foto Pulang --}}
                                <div class="text-center space-y-1 shrink-0">
                                    <span class="block text-[9.5px] font-bold text-slate-500">Foto Pulang</span>
                                    @if($att->checkout_photo_url)
                                        <button type="button"
                                                onclick="openImageLightbox('{{ $att->checkout_photo_url }}', 'Foto Pulang — {{ addslashes($studentName) }} ({{ $attDateObj->format('d/m/Y') }})')"
                                                class="group relative w-16 h-16 lg:w-20 lg:h-20 rounded-xl lg:rounded-2xl overflow-hidden border border-emerald-200 bg-slate-100 block cursor-pointer shadow-2xs">
                                            <img src="{{ $att->checkout_photo_url }}" alt="Foto Pulang" loading="lazy" class="w-full h-full object-cover group-hover:scale-105 transition-transform">
                                            <span class="absolute inset-0 bg-slate-950/35 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center text-white text-[10px] font-bold">
                                                Perbesar
                                            </span>
                                        </button>
                                    @else
                                        <div class="w-16 h-16 lg:w-20 lg:h-20 rounded-xl lg:rounded-2xl border border-dashed border-slate-200 bg-slate-50 flex flex-col items-center justify-center text-slate-400 text-[9.5px] font-semibold">
                                            <svg class="w-4 h-4 mb-0.5 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                            <span>Kosong</span>
                                        </div>
                                    @endif
                                </div>

                                {{-- Open Detail & GPS Map Modal + Admin Delete --}}
                                <div class="flex-1 min-w-0 flex flex-col gap-1.5">
                                    <button type="button"
                                            onclick='showAttendanceDetail(@json($modalPayload))'
                                            class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2.5 h-16 lg:h-auto rounded-xl bg-[#0B2B25] hover:bg-[#071E1A] active:scale-[0.98] text-[#C6F26B] text-xs font-extrabold transition-all shadow-xs cursor-pointer">
                                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><circle cx="12" cy="11" r="2"/></svg>
                                        <span class="truncate">Detail &amp; Peta</span>
                                    </button>
                                    @if($portalMeta['canDeleteAttendance'] ?? false)
                                        @php
                                            $deleteAttPayload = [
                                                'delete_url' => route('adminsekolah.attendance-monitoring.destroy', $att),
                                                'student_name' => $studentName,
                                                'date_label' => $attDateObj->isoFormat('dddd, D MMMM Y'),
                                                'status_label' => $stBadge['label']
                                                    . ($att->checkin_time ? ' • Masuk ' . substr((string) $att->checkin_time, 0, 5) . ' WIB' : '')
                                                    . ($att->checkout_time ? ' • Pulang ' . substr((string) $att->checkout_time, 0, 5) . ' WIB' : ''),
                                            ];
                                        @endphp
                                        <button type="button"
                                                onclick='openDeleteAttendanceModal(@json($deleteAttPayload))'
                                                class="w-full inline-flex items-center justify-center gap-1 px-3 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-[11px] font-bold transition-colors cursor-pointer">
                                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                            <span>Hapus Presensi</span>
                                        </button>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- TAB 2: JURNAL & DOKUMENTASI KEGIATAN --}}
        <div id="tab-panel-jurnal" class="student-tab-panel p-3.5 sm:p-6 {{ $activeTab === 'jurnal' ? '' : 'hidden' }}">
            @if($journals->isEmpty())
                <x-empty-state
                    title="Belum Ada Jurnal Kegiatan"
                    description="Tidak ada catatan jurnal harian yang sesuai dengan filter saat ini."
                />
            @else
                <div class="space-y-3.5">
                    @foreach($journals as $journal)
                        @php
                            $jBadge = $journalStatusMap[$journal->status] ?? ['label' => ucfirst($journal->status), 'class' => 'bg-slate-100 text-slate-600 border-slate-200'];
                            $jDate = Carbon::parse($journal->date);
                        @endphp
                        <div class="rounded-2xl border border-slate-200/80 bg-white p-3.5 sm:p-5 space-y-3 shadow-2xs">
                            <div class="flex items-start justify-between gap-2 pb-2.5 border-b border-slate-100">
                                <div class="min-w-0">
                                    <span class="font-mono text-xs font-extrabold text-slate-900 block">
                                        {{ $jDate->isoFormat('dddd, D MMMM Y') }}
                                    </span>
                                    <span class="text-[11px] font-semibold text-slate-500 block truncate mt-0.5">
                                        {{ $journal->studentPkl?->company?->name ?? '-' }}
                                    </span>
                                </div>
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10.5px] font-extrabold border shrink-0 {{ $jBadge['class'] }}">
                                    {{ $jBadge['label'] }}
                                </span>
                            </div>

                            <p class="text-xs sm:text-sm text-slate-700 leading-relaxed whitespace-pre-line">
                                {{ $journal->activity_description }}
                            </p>

                            @if($journal->learningObjectives->isNotEmpty())
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 mr-1">Kompetensi / CP:</span>
                                    @foreach($journal->learningObjectives as $lo)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-lg text-[11px] font-semibold bg-indigo-50 text-indigo-700 border border-indigo-100">
                                            {{ $lo->code ? $lo->code . ' — ' : '' }}{{ $lo->title }}
                                        </span>
                                    @endforeach
                                </div>
                            @endif

                            {{-- Galeri Foto Jurnal --}}
                            @if($journal->photos->isNotEmpty())
                                <div class="pt-1">
                                    <span class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 block mb-2">
                                        Dokumentasi Foto ({{ $journal->photos->count() }})
                                    </span>
                                    <div class="flex items-center gap-2 overflow-x-auto no-scrollbar pb-0.5">
                                        @foreach($journal->photos as $photo)
                                            @if($photo->photo_url)
                                                <button type="button"
                                                        onclick="openImageLightbox('{{ $photo->photo_url }}', 'Foto Jurnal — {{ addslashes($studentName) }} ({{ $jDate->format('d/m/Y') }})')"
                                                        class="group relative w-22 h-22 sm:w-28 sm:h-28 rounded-2xl overflow-hidden border border-slate-200 bg-slate-100 cursor-pointer shadow-2xs shrink-0">
                                                    <img src="{{ $photo->photo_url }}" alt="Foto Jurnal" loading="lazy" class="w-full h-full object-cover group-hover:scale-105 transition-transform">
                                                    <span class="absolute inset-0 bg-slate-950/35 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center text-white text-[10px] font-bold">
                                                        Perbesar
                                                    </span>
                                                </button>
                                            @endif
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            {{-- Riwayat Approval Jurnal --}}
                            @if($journal->approvals->isNotEmpty())
                                <div class="pt-2 border-t border-slate-100 space-y-1.5">
                                    <span class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 block">Riwayat Verifikasi</span>
                                    @foreach($journal->approvals as $approval)
                                        <div class="text-[11px] bg-slate-50 rounded-xl px-3 py-2 border border-slate-100 flex flex-wrap items-center justify-between gap-1.5">
                                            <div class="min-w-0">
                                                <span class="font-bold text-slate-800">{{ $approval->approver?->name ?? ucfirst($approval->role_level ?? 'Verifikator') }}</span>
                                                <span class="text-slate-400 mx-1">&bull;</span>
                                                <span class="font-semibold {{ $approval->status === 'approved' ? 'text-emerald-700' : 'text-rose-700' }}">{{ ucfirst($approval->status) }}</span>
                                                @if($approval->notes)
                                                    <span class="text-slate-600 block mt-0.5 italic">"{{ $approval->notes }}"</span>
                                                @endif
                                            </div>
                                            <span class="text-[10px] text-slate-400 font-mono shrink-0">
                                                {{ $approval->created_at?->isoFormat('D MMM Y, HH:mm') }}
                                            </span>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- TAB 3: RIWAYAT PENEMPATAN PKL, SHIFT & SUPERVISI --}}
        <div id="tab-panel-penempatan" class="student-tab-panel p-3.5 sm:p-6 space-y-5 {{ $activeTab === 'penempatan' ? '' : 'hidden' }}">
            <div class="space-y-3">
                <h3 class="text-sm font-extrabold text-slate-900">Riwayat Penempatan DU/DI ({{ $placements->count() }})</h3>
                @if($placements->isEmpty())
                    <x-empty-state title="Belum Pernah Diplot PKL" description="Siswa ini belum memiliki riwayat penugasan ke perusahaan mitra DU/DI." />
                @else
                    <div class="s360-shell-1col grid grid-cols-1 lg:grid-cols-2 gap-3.5">
                        @foreach($placements as $pl)
                            <div class="rounded-2xl border border-slate-200/80 bg-white p-3.5 sm:p-5 space-y-3 shadow-2xs">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <h4 class="font-extrabold text-sm text-slate-900 truncate">{{ $pl->company?->name ?? 'DU/DI' }}</h4>
                                        <p class="text-[11px] text-slate-500 mt-0.5 line-clamp-2">{{ $pl->company?->address ?? '-' }}</p>
                                    </div>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-extrabold border {{ $pl->computed_status === 'active' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : ($pl->computed_status === 'completed' ? 'bg-indigo-50 text-indigo-700 border-indigo-200' : 'bg-amber-50 text-amber-700 border-amber-200') }} shrink-0">
                                        {{ $pl->computed_status_label }}
                                    </span>
                                </div>

                                <div class="grid grid-cols-2 gap-2.5 text-xs bg-slate-50 rounded-xl p-3 border border-slate-100">
                                    <div class="min-w-0">
                                        <span class="text-[10px] text-slate-400 font-semibold block">Periode PKL</span>
                                        <span class="font-bold text-slate-800 block truncate">{{ $pl->pklPeriod?->name ?? '-' }}</span>
                                    </div>
                                    <div class="min-w-0">
                                        <span class="text-[10px] text-slate-400 font-semibold block">Rentang Tanggal</span>
                                        <span class="font-mono font-bold text-slate-800 text-[11px] block">
                                            {{ $pl->effective_start_date?->format('d/m/Y') ?? '-' }} – {{ $pl->effective_end_date?->format('d/m/Y') ?? '-' }}
                                        </span>
                                    </div>
                                    <div class="min-w-0">
                                        <span class="text-[10px] text-slate-400 font-semibold block">Guru Pembimbing</span>
                                        <span class="font-bold text-slate-800 block truncate">{{ $pl->teacher?->user?->name ?? '-' }}</span>
                                    </div>
                                    <div class="min-w-0">
                                        <span class="text-[10px] text-slate-400 font-semibold block">Pembimbing DU/DI</span>
                                        <span class="font-bold text-slate-800 block truncate">{{ $pl->supervisor?->user?->name ?? ($pl->company?->contact_person ?? '-') }}</span>
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-500">
                                    <span>Radius Geofence: <strong class="font-mono text-slate-800">{{ $pl->company?->radius_meters ?? 100 }} m</strong></span>
                                    @if($pl->company?->latitude && $pl->company?->longitude)
                                        <a href="https://www.google.com/maps?q={{ $pl->company->latitude }},{{ $pl->company->longitude }}" target="_blank" rel="noopener noreferrer"
                                           class="inline-flex items-center gap-1 font-bold text-[#0B2B25] hover:underline">
                                            <span>Buka Lokasi DU/DI &rarr;</span>
                                        </a>
                                    @endif
                                </div>

                                @if($pl->workGroupAssignments->isNotEmpty())
                                    <div class="pt-2 border-t border-slate-100">
                                        <span class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 block mb-1">Riwayat Grup Shift</span>
                                        <div class="flex flex-wrap gap-1.5">
                                            @foreach($pl->workGroupAssignments as $wga)
                                                <span class="px-2 py-0.5 rounded-lg bg-slate-100 text-slate-700 text-[11px] font-semibold">
                                                    {{ $wga->workGroup?->name ?? 'Shift' }} ({{ $wga->start_date?->format('d/m/Y') ?? '-' }}{{ $wga->end_date ? ' – ' . $wga->end_date->format('d/m/Y') : ' – sekarang' }})
                                                </span>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Riwayat Kunjungan Supervisi --}}
            <div class="space-y-3 pt-2 border-t border-slate-100">
                <h3 class="text-sm font-extrabold text-slate-900">Riwayat Supervisi Lapangan ({{ $supervisionVisits->count() }})</h3>
                @if($supervisionVisits->isEmpty())
                    <p class="text-xs text-slate-500 bg-slate-50 rounded-2xl p-4 border border-slate-100">Belum ada berita acara kunjungan supervisi yang tercatat mencakup siswa ini.</p>
                @else
                    <div class="space-y-2.5">
                        @foreach($supervisionVisits as $visit)
                            <div class="rounded-2xl border border-slate-200/80 bg-white p-3.5 sm:p-4 space-y-1.5 text-xs">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <span class="font-bold text-slate-900 block">{{ Carbon::parse($visit->visit_date)->isoFormat('D MMMM Y') }}</span>
                                        <span class="text-[11px] font-semibold text-emerald-700 block truncate">{{ $visit->company?->name ?? '-' }}</span>
                                    </div>
                                    <span class="px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 text-[10px] font-extrabold uppercase shrink-0">
                                        {{ str_replace('_', ' ', $visit->stage ?? 'Monitoring') }}
                                    </span>
                                </div>
                                <p class="text-slate-600"><strong class="text-slate-700">Guru:</strong> {{ $visit->teacher?->user?->name ?? '-' }}</p>
                                @if($visit->student_progress_summary)
                                    <p class="text-slate-600 leading-relaxed"><strong class="text-slate-700">Progres:</strong> {{ $visit->student_progress_summary }}</p>
                                @endif
                                @if($visit->company_feedback)
                                    <p class="text-slate-600 leading-relaxed"><strong class="text-slate-700">Masukan DU/DI:</strong> {{ $visit->company_feedback }}</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        {{-- TAB 4: PERMOHONAN IZIN, KENDALA/SOS, PENILAIAN & SERTIFIKAT --}}
        <div id="tab-panel-lainnya" class="student-tab-panel p-3.5 sm:p-6 space-y-5 {{ $activeTab === 'lainnya' ? '' : 'hidden' }}">

            {{-- Penilaian & E-Sertifikat --}}
            <div class="space-y-3">
                <h3 class="text-sm font-extrabold text-slate-900">Penilaian &amp; E-Sertifikat PKL</h3>
                @if($primaryAssessment)
                    <div class="rounded-2xl border border-emerald-200/80 bg-emerald-50/40 p-3.5 sm:p-5 space-y-3.5">
                        <div class="s360-shell-2col grid grid-cols-2 sm:grid-cols-5 gap-2.5">
                            <div class="bg-white rounded-xl p-3 border border-slate-200/70">
                                <span class="text-[10px] font-bold text-slate-400 uppercase block truncate">Disiplin DU/DI</span>
                                <span class="font-space text-lg font-black text-slate-900 tabular-nums">{{ $primaryAssessment->score_dudi_discipline ?? '—' }}</span>
                            </div>
                            <div class="bg-white rounded-xl p-3 border border-slate-200/70">
                                <span class="text-[10px] font-bold text-slate-400 uppercase block truncate">Teknis DU/DI</span>
                                <span class="font-space text-lg font-black text-slate-900 tabular-nums">{{ $primaryAssessment->score_dudi_technical ?? '—' }}</span>
                            </div>
                            <div class="bg-white rounded-xl p-3 border border-slate-200/70">
                                <span class="text-[10px] font-bold text-slate-400 uppercase block truncate">Inisiatif DU/DI</span>
                                <span class="font-space text-lg font-black text-slate-900 tabular-nums">{{ $primaryAssessment->score_dudi_initiative ?? '—' }}</span>
                            </div>
                            <div class="bg-white rounded-xl p-3 border border-slate-200/70">
                                <span class="text-[10px] font-bold text-slate-400 uppercase block truncate">Laporan Guru</span>
                                <span class="font-space text-lg font-black text-slate-900 tabular-nums">{{ $primaryAssessment->score_teacher_report ?? '—' }}</span>
                            </div>
                            <div class="s360-shell-span2 col-span-2 sm:col-span-1 bg-[#0B2B25] text-white rounded-xl p-3 flex items-center justify-between sm:block">
                                <span class="text-[10px] font-bold text-[#A9C2B9] uppercase block">Nilai Akhir</span>
                                <span class="font-space text-xl font-black text-[#C6F26B] tabular-nums">
                                    {{ $primaryAssessment->final_score !== null ? number_format($primaryAssessment->final_score, 1) : '—' }}
                                </span>
                            </div>
                        </div>

                        @if($primaryAssessment->notes_dudi || $primaryAssessment->notes_teacher)
                            <div class="s360-shell-1col grid grid-cols-1 md:grid-cols-2 gap-2.5 text-xs">
                                @if($primaryAssessment->notes_dudi)
                                    <div class="bg-white rounded-xl p-3 border border-slate-200/70">
                                        <span class="font-bold text-slate-700 block mb-1">Catatan Pembimbing DU/DI:</span>
                                        <p class="text-slate-600 leading-relaxed">{{ $primaryAssessment->notes_dudi }}</p>
                                    </div>
                                @endif
                                @if($primaryAssessment->notes_teacher)
                                    <div class="bg-white rounded-xl p-3 border border-slate-200/70">
                                        <span class="font-bold text-slate-700 block mb-1">Catatan Guru Pembimbing:</span>
                                        <p class="text-slate-600 leading-relaxed">{{ $primaryAssessment->notes_teacher }}</p>
                                    </div>
                                @endif
                            </div>
                        @endif

                        @if($primaryCertificate)
                            <div class="s360-shell-stack flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 bg-white rounded-xl p-3.5 border border-emerald-200">
                                <div class="text-xs min-w-0">
                                    <span class="font-extrabold text-slate-900 block truncate">E-Sertifikat No. {{ $primaryCertificate->certificate_number }}</span>
                                    <span class="text-[11px] text-slate-500">
                                        Predikat: <strong>{{ $primaryCertificate->final_predicate }}</strong> &bull; Terbit {{ $primaryCertificate->issued_date?->isoFormat('D MMM Y') }}
                                    </span>
                                </div>
                                <a href="{{ $primaryCertificate->verification_url }}" target="_blank" rel="noopener noreferrer"
                                   class="inline-flex items-center justify-center px-3 py-2 rounded-xl bg-[#0B2B25] hover:bg-[#071E1A] text-[#C6F26B] text-xs font-extrabold transition-colors shrink-0">
                                    Verifikasi Sertifikat &rarr;
                                </a>
                            </div>
                        @endif
                    </div>
                @else
                    <p class="text-xs text-slate-500 bg-slate-50 rounded-2xl p-4 border border-slate-100">Belum ada penilaian PKL yang diinputkan untuk siswa ini.</p>
                @endif
            </div>

            {{-- Permohonan Izin / Sakit / Dinas Luar --}}
            <div class="space-y-3 pt-2 border-t border-slate-100">
                <h3 class="text-sm font-extrabold text-slate-900">Permohonan Izin, Sakit &amp; Dinas Luar ({{ $attendanceRequests->count() }})</h3>
                @if($attendanceRequests->isEmpty())
                    <p class="text-xs text-slate-500 bg-slate-50 rounded-2xl p-4 border border-slate-100">Tidak ada riwayat permohonan izin, sakit, atau dinas luar.</p>
                @else
                    <div class="space-y-2.5">
                        @foreach($attendanceRequests as $req)
                            <div class="s360-shell-stack rounded-2xl border border-slate-200/80 bg-white p-3.5 sm:p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 text-xs">
                                <div class="space-y-1.5 min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase bg-sky-50 text-sky-700 border border-sky-200">
                                            {{ str_replace('_', ' ', $req->type) }}
                                        </span>
                                        <span class="font-mono font-bold text-slate-800 text-[11px]">
                                            {{ $req->start_date?->format('d/m/Y') }} – {{ $req->end_date?->format('d/m/Y') }}
                                        </span>
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold border {{ $req->status === 'approved' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : ($req->status === 'rejected' ? 'bg-rose-50 text-rose-700 border-rose-200' : 'bg-amber-50 text-amber-700 border-amber-200') }}">
                                            {{ ucfirst($req->status) }}
                                        </span>
                                    </div>
                                    <p class="text-slate-700 leading-relaxed">{{ $req->reason }}</p>
                                    @if($req->destination_location)
                                        <p class="text-[11px] text-slate-500">Lokasi Tujuan: <strong>{{ $req->destination_location }}</strong></p>
                                    @endif
                                    @if($req->reviewer_notes)
                                        <p class="text-[11px] text-slate-500 italic">Catatan Reviewer ({{ $req->reviewer?->name ?? '-' }}): "{{ $req->reviewer_notes }}"</p>
                                    @endif
                                </div>
                                @if($req->attachment_url)
                                    <a href="{{ $req->attachment_url }}" target="_blank" rel="noopener noreferrer"
                                       class="inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold text-xs shrink-0">
                                        <span>Lihat Lampiran</span>
                                    </a>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Laporan Kendala & SOS --}}
            <div class="space-y-3 pt-2 border-t border-slate-100">
                <h3 class="text-sm font-extrabold text-slate-900">Laporan Kendala &amp; SOS ({{ $incidents->count() }})</h3>
                @if($incidents->isEmpty())
                    <p class="text-xs text-slate-500 bg-slate-50 rounded-2xl p-4 border border-slate-100">Tidak ada laporan kendala atau SOS dari siswa ini.</p>
                @else
                    <div class="space-y-3">
                        @foreach($incidents as $inc)
                            @php
                                $isUrgentIncident = in_array($inc->urgency, ['darurat', 'high', 'critical'], true);
                            @endphp
                            <div class="rounded-2xl border {{ $isUrgentIncident ? 'border-rose-200 bg-rose-50/30' : 'border-slate-200/80 bg-white' }} p-3.5 sm:p-4 space-y-2 text-xs">
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div class="space-y-1 min-w-0">
                                        <span class="font-extrabold text-slate-900 block">{{ $inc->subject }}</span>
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase {{ $isUrgentIncident ? 'bg-rose-600 text-white' : 'bg-amber-100 text-amber-800' }}">
                                                {{ $inc->urgency ?? 'Normal' }}
                                            </span>
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border {{ $inc->status === 'resolved' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-700 border-amber-200' }}">
                                                {{ ucfirst(str_replace('_', ' ', $inc->status)) }}
                                            </span>
                                        </div>
                                    </div>
                                    <span class="text-[10px] font-mono text-slate-400 shrink-0">{{ $inc->created_at?->isoFormat('D MMM Y, HH:mm') }}</span>
                                </div>
                                <p class="text-slate-700 leading-relaxed">{{ $inc->description }}</p>
                                @if($inc->attachment_url)
                                    <a href="{{ $inc->attachment_url }}" target="_blank" rel="noopener noreferrer"
                                       class="inline-flex items-center gap-1 text-[#0B2B25] hover:underline font-bold text-[11px]">
                                        Lihat Lampiran Kendala &rarr;
                                    </a>
                                @endif
                                @if($inc->followups->isNotEmpty())
                                    <div class="pt-2 border-t border-slate-200/60 space-y-1.5">
                                        @foreach($inc->followups as $fu)
                                            <div class="bg-white rounded-xl px-3 py-2 border border-slate-100 text-[11px]">
                                                <span class="font-bold text-slate-800">{{ $fu->user?->name ?? 'Petugas' }}</span>
                                                <span class="text-slate-400 text-[10px] ml-1">{{ $fu->created_at?->isoFormat('D MMM Y, HH:mm') }}</span>
                                                <p class="text-slate-600 mt-0.5">{{ $fu->action_note ?? '-' }}</p>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

        </div>
    </div>

</div>

<x-attendance-detail-modal />
@if($portalMeta['canDeleteAttendance'] ?? false)
    <x-admin.delete-attendance-modal />
@endif

@push('scripts')
<script>
    function switchStudentTab(tabName) {
        document.querySelectorAll('.student-tab-panel').forEach(panel => {
            panel.classList.add('hidden');
        });
        const targetPanel = document.getElementById('tab-panel-' + tabName);
        if (targetPanel) {
            targetPanel.classList.remove('hidden');
        }

        document.querySelectorAll('.student-tab-btn').forEach(btn => {
            const isActive = btn.dataset.tabBtn === tabName;
            btn.classList.toggle('border-[#0B2B25]', isActive);
            btn.classList.toggle('text-[#0B2B25]', isActive);
            btn.classList.toggle('bg-white', isActive);
            btn.classList.toggle('rounded-t-xl', isActive);
            btn.classList.toggle('border-transparent', !isActive);
            btn.classList.toggle('text-slate-500', !isActive);

            const badge = btn.querySelector('span:last-child');
            if (badge && !badge.classList.contains('bg-rose-100')) {
                badge.classList.toggle('bg-[#0B2B25]', isActive);
                badge.classList.toggle('text-[#C6F26B]', isActive);
                badge.classList.toggle('bg-slate-200/70', !isActive);
                badge.classList.toggle('text-slate-700', !isActive);
            }

            if (isActive && typeof btn.scrollIntoView === 'function') {
                btn.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
            }
        });

        const hiddenTabInput = document.getElementById('filter-tab-input');
        if (hiddenTabInput) {
            hiddenTabInput.value = tabName;
        }

        const url = new URL(window.location.href);
        url.searchParams.set('tab', tabName);
        window.history.replaceState({}, '', url.toString());
    }

    function toggleS360Filters() {
        const panel = document.getElementById('student-detail-filter-form');
        const chevron = document.getElementById('s360-filter-chevron');
        if (!panel) return;
        const isOpen = panel.classList.toggle('is-open');
        if (chevron) {
            chevron.classList.toggle('rotate-180', isOpen);
        }
    }
</script>
@endpush
@endsection
