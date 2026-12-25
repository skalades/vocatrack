@extends('layouts.app')

@section('page_title', 'Monitoring Absensi & Jurnal Harian')
@section('page_subtitle', 'Pantau siswa yang belum absen masuk, belum absen pulang, atau belum mengisi jurnal serta lakukan eskalasi ke Guru Pembimbing')

@section('content')
@php
    $pdfBaseParams = array_filter([
        'date' => $date,
        'major_id' => request('major_id'),
        'company_id' => request('company_id'),
        'teacher_id' => request('teacher_id'),
        'search' => request('search'),
    ], fn ($v) => $v !== null && $v !== '');
    $defaultPdfCompliance = $compliance === 'all' ? 'needs_attention' : $compliance;
@endphp
<div class="w-full space-y-6">

    <x-page-header
        title="Monitoring Absensi & Jurnal Harian PKL"
        subtitle="Audit kepatuhan harian siswa per jurusan atau perusahaan, lihat detail pembimbing, dan kirim pengingat eskalasi ke Guru Pembimbing."
        badge="ADMINISTRASI SEKOLAH"
    >
        <x-button type="button" variant="danger-outline" size="sm" onclick="openMassOverrideModal()">
            <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            <span>Override Massal</span>
        </x-button>
        <x-button type="button" variant="lime" size="sm" onclick="window.location.href='{{ route('adminsekolah.attendance-monitoring.pdf', array_merge($pdfBaseParams, ['compliance' => $defaultPdfCompliance])) }}'">
            <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            <span>Export PDF Per Jurusan</span>
        </x-button>
        <x-button type="button" variant="secondary" size="sm" onclick="window.location.href='{{ route('adminsekolah.compliance-analytics') }}'">
            <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/><path stroke-linecap="round" stroke-linejoin="round" d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z"/></svg>
            <span>Analitik Kepatuhan</span>
        </x-button>
        <x-button type="button" variant="secondary" size="sm" onclick="window.location.href='{{ route('adminsekolah.map', ['date' => $date]) }}'">
            <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/></svg>
            <span>Peta Sebaran DU/DI</span>
        </x-button>
    </x-page-header>

    @if(session('success'))
        <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold flex items-center gap-2.5">
            <svg class="w-5 h-5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    @if($errors->any())
        <div class="bg-rose-50 border border-rose-200 text-rose-800 rounded-2xl p-4 text-xs space-y-1">
            <div class="font-bold">Permintaan tidak dapat diproses:</div>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @php
        $activeDateMassOverrides = ($massOverrideHistory ?? collect())->filter(fn ($item) => !$item->isRevoked());
    @endphp
    @if($activeDateMassOverrides->isNotEmpty())
        <div class="p-3.5 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 text-xs flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
            <div class="flex items-start gap-2.5">
                <svg class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <div>
                    <span class="font-extrabold">Terdapat {{ $activeDateMassOverrides->count() }} Override Massal aktif pada tanggal ini:</span>
                    {{ $activeDateMassOverrides->map(fn ($b) => $b->scope_label . ' (' . $b->affected_count . ' siswa)')->implode(', ') }}.
                    Jurnal harian tetap wajib diisi siswa.
                </div>
            </div>
            <x-button type="button" variant="secondary" size="xs" onclick="openMassOverrideModal()" class="shrink-0">
                Lihat Riwayat / Batalkan
            </x-button>
        </div>
    @endif

    @if($isSchoolHoliday)
        <div class="p-3.5 rounded-2xl bg-sky-50 border border-sky-200 text-sky-800 text-xs font-semibold flex items-center gap-2">
            <svg class="w-4 h-4 text-sky-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
            <span>Tanggal {{ \Carbon\Carbon::parse($date)->isoFormat('dddd, D MMMM Y') }} tercatat sebagai Hari Libur Sekolah (kecuali perusahaan 7 hari kerja / On-Project).</span>
        </div>
    @endif

    <!-- KPI Cards -->
    <div class="admin-kpi-grid grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4">
        <x-stat-card
            title="Wajib Hadir ({{ \Carbon\Carbon::parse($date)->format('d/m') }})"
            :value="$stats['expected']"
            :subtitle="'Dari ' . $stats['total'] . ' siswa aktif pada tanggal ini'"
            color="indigo"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Belum Absen Masuk"
            :value="$stats['missing_checkin']"
            subtitle="Belum check-in / Alfa"
            :color="$stats['missing_checkin'] > 0 ? 'rose' : 'emerald'"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Belum Absen Pulang"
            :value="$stats['missing_checkout']"
            subtitle="Sudah masuk, belum check-out"
            :color="$stats['missing_checkout'] > 0 ? 'amber' : 'emerald'"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Belum Isi Jurnal"
            :value="$stats['missing_journal']"
            subtitle="Belum menyusun jurnal harian"
            :color="$stats['missing_journal'] > 0 ? 'amber' : 'emerald'"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
            </x-slot:icon>
        </x-stat-card>
    </div>

    <!-- Filter Bar + Quick Compliance Tabs -->
    @php
        $attActiveFilters = (request('major_id') && request('major_id') !== 'all' ? 1 : 0)
            + (request('company_id') && request('company_id') !== 'all' ? 1 : 0)
            + (request('teacher_id') && request('teacher_id') !== 'all' ? 1 : 0)
            + (request()->filled('search') ? 1 : 0)
            + ($date !== now()->toDateString() ? 1 : 0);
    @endphp
    <div class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 p-3 sm:p-4 shadow-xs space-y-3">
        <form method="GET" action="{{ route('adminsekolah.attendance-monitoring') }}" class="space-y-2.5">
            <input type="hidden" name="compliance" value="{{ $compliance }}">
            <input type="hidden" name="sort" value="{{ $sort }}">

            {{-- Always-visible compact mobile bar (Date + Search + Filter toggle) --}}
            <div class="admin-mobile-flex items-center gap-2">
                <input type="date" name="date" value="{{ $date }}" onchange="this.form.submit()"
                       class="text-xs font-semibold px-2.5 py-2 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:border-indigo-500 shrink-0 w-[132px]">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari siswa / DU/DI..."
                       class="flex-1 min-w-0 text-xs font-medium px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:border-indigo-500">
                <button type="button"
                        onclick="document.getElementById('att-filter-advanced').classList.toggle('is-open')"
                        class="inline-flex items-center gap-1 px-2.5 py-2 rounded-xl border text-xs font-bold shrink-0 cursor-pointer {{ $attActiveFilters > 0 ? 'bg-[#0B2B25] text-[#C6F26B] border-[#0B2B25]' : 'bg-slate-50 text-slate-700 border-slate-200' }}"
                        title="Filter Jurusan, Perusahaan, Pembimbing">
                    <svg class="w-4 h-4 inline" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
                    @if($attActiveFilters > 0)
                        <span class="px-1.5 rounded-full text-[10px] font-black bg-[#C6F26B] text-[#0B2B25]">{{ $attActiveFilters }}</span>
                    @endif
                </button>
            </div>

            <div id="att-filter-advanced" class="admin-filter-panel grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5 sm:gap-3 items-end pt-2 lg:pt-0 border-t lg:border-t-0 border-slate-100">
                <div class="admin-desktop-only">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Tanggal Pantau</label>
                    <input type="date" value="{{ $date }}" onchange="this.closest('form').querySelector('input[name=date]').value=this.value; this.closest('form').submit()"
                           class="w-full text-xs font-semibold px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:border-indigo-500 focus:ring-indigo-500">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Jurusan</label>
                    <select name="major_id" id="att-filter-major" onchange="onAttMajorFilterChange(this)" class="w-full text-xs font-semibold px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="all">Semua Jurusan</option>
                        @foreach($majors as $m)
                            <option value="{{ $m->id }}" {{ (string) request('major_id') === (string) $m->id ? 'selected' : '' }}>
                                {{ $m->code ? $m->code . ' — ' : '' }}{{ $m->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Perusahaan (DU/DI)</label>
                    <select name="company_id" id="att-filter-company" onchange="this.form.submit()" class="w-full text-xs font-semibold px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="all">Semua Perusahaan</option>
                        @foreach($companies as $c)
                            <option value="{{ $c->id }}" data-majors="{{ $c->majors->pluck('id')->join(',') }}" {{ (string) request('company_id') === (string) $c->id ? 'selected' : '' }}>
                                {{ $c->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Guru Pembimbing</label>
                    <select name="teacher_id" id="att-filter-teacher" onchange="this.form.submit()" class="w-full text-xs font-semibold px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="all">Semua Pembimbing</option>
                        @foreach($teachers as $t)
                            <option value="{{ $t->id }}" data-majors="{{ $t->majors->pluck('id')->join(',') }}" {{ (string) request('teacher_id') === (string) $t->id ? 'selected' : '' }}>
                                {{ $t->user->name ?? '-' }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="admin-desktop-only">
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Cari Siswa / DU/DI</label>
                    <input type="text" value="{{ request('search') }}" placeholder="Nama, NISN, DU/DI..."
                           oninput="this.closest('form').querySelector('input[name=search]').value=this.value"
                           class="w-full text-xs font-medium px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white focus:border-indigo-500 focus:ring-indigo-500">
                </div>

                <div class="flex items-center gap-2">
                    <x-button type="submit" variant="primary" size="sm" class="flex-1 justify-center">
                        Filter
                    </x-button>
                    @if(request()->hasAny(['major_id', 'company_id', 'teacher_id', 'search', 'compliance']) || ($sort ?? 'latest_time') !== 'latest_time' || $date !== now()->toDateString())
                        <a href="{{ route('adminsekolah.attendance-monitoring') }}" class="px-3 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50">
                            Reset
                        </a>
                    @endif
                </div>
            </div>
        </form>

        @php
            $baseFilterParams = request()->except(['compliance', 'page']);
            $tabs = [
                'all' => ['label' => 'Semua', 'count' => $stats['total'], 'color' => 'indigo'],
                'needs_attention' => ['label' => 'Perlu Perhatian', 'count' => $stats['needs_attention'], 'color' => 'rose'],
                'missing_checkin' => ['label' => 'Belum Masuk', 'count' => $stats['missing_checkin'], 'color' => 'rose'],
                'missing_checkout' => ['label' => 'Belum Pulang', 'count' => $stats['missing_checkout'], 'color' => 'amber'],
                'missing_journal' => ['label' => 'Belum Jurnal', 'count' => $stats['missing_journal'], 'color' => 'amber'],
                'complete' => ['label' => 'Lengkap', 'count' => $stats['complete'], 'color' => 'emerald'],
                'pending_leave' => ['label' => 'Menunggu ACC', 'count' => $stats['pending_leave'] ?? 0, 'color' => 'sky'],
                'exempt' => ['label' => 'Izin / Sakit / Libur', 'count' => $stats['exempt'], 'color' => 'slate'],
                'overridden_staff' => ['label' => 'Override Kajur / Guru', 'count' => $stats['overridden_staff'] ?? 0, 'color' => 'violet'],
                'pending_shift' => ['label' => 'Verifikasi Shift', 'count' => $stats['pending_shift'] ?? 0, 'color' => 'amber'],
            ];
            if (($stats['face_flagged'] ?? 0) > 0 || (($school ?? null)?->isFaceRecognitionEntitled() ?? false)) {
                $tabs['face_flagged'] = ['label' => 'Flag Wajah AI', 'count' => $stats['face_flagged'] ?? 0, 'color' => 'rose'];
            }
        @endphp

        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pt-2.5 border-t border-slate-100">
            <div class="flex lg:flex-wrap items-center gap-1.5 sm:gap-2 overflow-x-auto no-scrollbar min-w-0 flex-1">
                @foreach($tabs as $key => $tab)
                    @php
                        $isActiveTab = $compliance === $key;
                        $activeTabClass = match($tab['color']) {
                            'rose' => 'bg-rose-600 text-white border-rose-600',
                            'amber' => 'bg-amber-500 text-white border-amber-500',
                            'emerald' => 'bg-emerald-600 text-white border-emerald-600',
                            'sky' => 'bg-sky-600 text-white border-sky-600',
                            'violet' => 'bg-violet-600 text-white border-violet-600',
                            'slate' => 'bg-slate-700 text-white border-slate-700',
                            default => 'bg-[#0B2B25] text-[#C6F26B] border-[#0B2B25]',
                        };
                    @endphp
                    <a href="{{ route('adminsekolah.attendance-monitoring', array_merge($baseFilterParams, ['compliance' => $key])) }}"
                       class="shrink-0 inline-flex items-center gap-1.5 px-2.5 sm:px-3 py-1.5 rounded-full sm:rounded-xl text-[11px] sm:text-xs font-bold border transition-colors {{ $isActiveTab ? $activeTabClass : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100' }}">
                        <span>{{ $tab['label'] }}</span>
                        <span class="px-1.5 py-0.5 rounded-full sm:rounded-md text-[10px] {{ $isActiveTab ? 'bg-white/20 text-white' : 'bg-white text-slate-700 border border-slate-200' }}">
                            {{ $tab['count'] }}
                        </span>
                    </a>
                @endforeach
            </div>

            <div class="relative shrink-0" id="att-pdf-dropdown-wrap">
                <button type="button"
                        onclick="document.getElementById('att-pdf-menu').classList.toggle('hidden')"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-[#0B2B25] text-[#C6F26B] hover:bg-[#124239] border border-[#0B2B25] transition-colors cursor-pointer">
                    <svg class="w-3.5 h-3.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <span>Opsi Export PDF</span>
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div id="att-pdf-menu" class="hidden absolute right-0 mt-2 w-64 rounded-2xl bg-white border border-slate-200 shadow-xl py-1.5 z-30 text-slate-700">
                    <div class="px-3.5 py-1.5 text-[10px] font-extrabold uppercase tracking-wider text-slate-400 border-b border-slate-100">
                        Export PDF Dipisah Per Jurusan
                    </div>
                    <a href="{{ route('adminsekolah.attendance-monitoring.pdf', array_merge($pdfBaseParams, ['compliance' => 'needs_attention'])) }}"
                       class="block px-3.5 py-2 text-xs font-bold text-[#0B2B25] hover:bg-emerald-50/70">
                        Belum Absen &amp; Belum Jurnal ({{ $stats['needs_attention'] }})
                    </a>
                    <a href="{{ route('adminsekolah.attendance-monitoring.pdf', array_merge($pdfBaseParams, ['compliance' => 'missing_checkin'])) }}"
                       class="block px-3.5 py-2 text-xs font-semibold hover:bg-slate-50">
                        Belum Absen Masuk ({{ $stats['missing_checkin'] }})
                    </a>
                    <a href="{{ route('adminsekolah.attendance-monitoring.pdf', array_merge($pdfBaseParams, ['compliance' => 'missing_checkout'])) }}"
                       class="block px-3.5 py-2 text-xs font-semibold hover:bg-slate-50">
                        Belum Absen Pulang ({{ $stats['missing_checkout'] }})
                    </a>
                    <a href="{{ route('adminsekolah.attendance-monitoring.pdf', array_merge($pdfBaseParams, ['compliance' => 'missing_journal'])) }}"
                       class="block px-3.5 py-2 text-xs font-semibold hover:bg-slate-50">
                        Belum Isi Jurnal ({{ $stats['missing_journal'] }})
                    </a>
                    <a href="{{ route('adminsekolah.attendance-monitoring.pdf', array_merge($pdfBaseParams, ['compliance' => 'pending_leave'])) }}"
                       class="block px-3.5 py-2 text-xs font-semibold text-sky-700 hover:bg-sky-50/70">
                        Sakit / Izin Menunggu ACC ({{ $stats['pending_leave'] ?? 0 }})
                    </a>
                    <a href="{{ route('adminsekolah.attendance-monitoring.pdf', array_merge($pdfBaseParams, ['compliance' => 'overridden_staff'])) }}"
                       class="block px-3.5 py-2 text-xs font-semibold text-violet-700 hover:bg-violet-50/70">
                        Override Kajur / Guru ({{ $stats['overridden_staff'] ?? 0 }})
                    </a>
                    <a href="{{ route('adminsekolah.attendance-monitoring.pdf', array_merge($pdfBaseParams, ['compliance' => 'pending_shift'])) }}"
                       class="block px-3.5 py-2 text-xs font-semibold text-amber-700 hover:bg-amber-50/70">
                        Verifikasi Shift ({{ $stats['pending_shift'] ?? 0 }})
                    </a>
                    @if(($stats['face_flagged'] ?? 0) > 0 || (($school ?? null)?->isFaceRecognitionEntitled() ?? false))
                        <a href="{{ route('adminsekolah.attendance-monitoring.pdf', array_merge($pdfBaseParams, ['compliance' => 'face_flagged'])) }}"
                           class="block px-3.5 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-50/70">
                            Flag Verifikasi Wajah AI ({{ $stats['face_flagged'] ?? 0 }})
                        </a>
                    @endif
                    <div class="my-1 border-t border-slate-100"></div>
                    <a href="{{ route('adminsekolah.attendance-monitoring.pdf', array_merge($pdfBaseParams, ['compliance' => 'all'])) }}"
                       class="block px-3.5 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">
                        Semua Siswa Aktif ({{ $stats['total'] }})
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Monitoring Table -->
    <x-card title="Daftar Kepatuhan Absensi & Jurnal Siswa ({{ \Carbon\Carbon::parse($date)->isoFormat('dddd, D MMMM Y') }})" noPadding>
        <x-slot:headerActions>
            <form method="GET" action="{{ route('adminsekolah.attendance-monitoring') }}" class="flex items-center gap-2">
                @foreach(request()->except(['sort', 'page']) as $paramKey => $paramVal)
                    @if(is_scalar($paramVal) && (string) $paramVal !== '')
                        <input type="hidden" name="{{ $paramKey }}" value="{{ $paramVal }}">
                    @endif
                @endforeach
                <label for="att-sort-select" class="text-[11px] font-bold text-slate-500 whitespace-nowrap inline-flex items-center gap-1">
                    <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4h13M3 8h9m-9 4h6m4 0l4-4m0 0l4 4m-4-4v12"/></svg>
                    <span>Urutkan:</span>
                </label>
                <select id="att-sort-select" name="sort" onchange="this.form.submit()"
                        class="text-xs font-semibold px-2.5 py-1.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-white focus:bg-white focus:border-indigo-500 focus:ring-indigo-500 text-slate-700 cursor-pointer">
                    @foreach($sortOptions as $sortKey => $sortLabel)
                        <option value="{{ $sortKey }}" {{ ($sort ?? 'latest_time') === $sortKey ? 'selected' : '' }}>
                            {{ $sortLabel }}
                        </option>
                    @endforeach
                </select>
            </form>
        </x-slot:headerActions>
        @if($rows->isEmpty())
            <div class="p-10 text-center space-y-2">
                <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
                <p class="text-sm font-bold text-slate-700">Tidak ada data siswa pada filter ini.</p>
                <p class="text-xs text-slate-500">Coba ubah filter jurusan, perusahaan, tanggal, atau tab status kepatuhan.</p>
            </div>
        @else
            @include('adminsekolah.partials.attendance-monitoring-bulk-bar', ['date' => $date, 'part' => 'bar'])
            {{-- Adaptive Mobile & Tablet Card Grid --}}
            <div class="admin-mobile-flex items-center justify-between gap-2 px-3 pt-3 sm:px-4">
                <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer select-none">
                    <input type="checkbox"
                           class="att-bulk-master rounded border-slate-300 text-[#0B2B25] focus:ring-[#0B2B25]/20 cursor-pointer">
                    <span>Pilih semua di halaman ini</span>
                </label>
            </div>
            <div class="admin-mobile-grid grid-cols-1 sm:grid-cols-2 gap-2.5 p-3 sm:p-4">
                @foreach($rows as $row)
                    @php
                        $rowCanEscalate = !$row['is_exempt'] && $row['needs_attention'];
                        $rowCanVerifyShift = !empty($row['attendance_id']) && !empty($row['attendance_verify_shift_url']) && in_array($row['attendance_status'] ?? '', ['hadir', 'terlambat', 'dinas_luar', 'luar_kantor'], true) && (!empty($row['is_flexible_shift']) || (!empty($row['company_flexible_shift_enabled']) && !empty($row['company_shift_options'])));
                        $rowCanDelete = !empty($row['attendance_id']) && !empty($row['attendance_delete_url']);
                        $cardBorderAccent = !empty($row['is_pending_leave'])
                            ? 'border-l-4 border-l-sky-500 border-sky-200/80 bg-sky-50/15'
                            : ($row['is_exempt']
                                ? 'border-l-4 border-l-slate-300 border-slate-200/80 bg-white'
                                : ($row['missing_checkin']
                                    ? 'border-l-4 border-l-rose-500 border-rose-200/80 bg-rose-50/15'
                                    : ($row['needs_attention']
                                        ? 'border-l-4 border-l-amber-400 border-amber-200/80 bg-amber-50/10'
                                        : 'border-l-4 border-l-emerald-500 border-slate-200/80 bg-white')));
                    @endphp
                    <div class="rounded-2xl border {{ $cardBorderAccent }} p-3.5 space-y-2.5 shadow-2xs">
                        <div class="flex items-start justify-between gap-2">
                            <input type="checkbox"
                                   aria-label="Pilih {{ $row['student_name'] }}"
                                   value="{{ $row['spkl_id'] }}"
                                   data-can-escalate="{{ $rowCanEscalate ? '1' : '0' }}"
                                   data-can-verify-shift="{{ $rowCanVerifyShift ? '1' : '0' }}"
                                   data-can-delete="{{ $rowCanDelete ? '1' : '0' }}"
                                   class="att-bulk-checkbox mt-2.5 rounded border-slate-300 text-[#0B2B25] focus:ring-[#0B2B25]/20 shrink-0 cursor-pointer">
                            <button type="button" onclick='openDetailEscalationModal(@json($row), false)' class="text-left min-w-0 flex-1 cursor-pointer flex items-center gap-2.5">
                                <div class="w-9 h-9 rounded-xl {{ $row['missing_checkin'] ? 'bg-rose-100 text-rose-700' : ($row['needs_attention'] ? 'bg-amber-100 text-amber-800' : 'bg-emerald-50 text-emerald-700') }} font-space font-extrabold text-xs flex items-center justify-center shrink-0">
                                    {{ strtoupper(substr($row['student_name'] ?? 'S', 0, 1)) }}
                                </div>
                                <div class="min-w-0">
                                    <h4 class="text-xs font-extrabold text-slate-900 truncate">{{ $row['student_name'] }}</h4>
                                    <p class="text-[10.5px] text-slate-500 truncate">{{ $row['class_name'] }} &bull; {{ $row['major_name'] }}</p>
                                </div>
                            </button>
                            @if($row['latest_escalation'])
                                <span class="px-2 py-0.5 rounded-full text-[9.5px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 shrink-0">
                                    Esk {{ $row['escalation_count'] }}x
                                </span>
                            @endif
                        </div>

                        <div class="text-[11px] text-slate-600 bg-slate-50/90 rounded-xl px-2.5 py-2 space-y-0.5 border border-slate-100">
                            <p class="font-bold text-slate-800 truncate">{{ $row['company_name'] }}</p>
                            <p class="text-[10px] text-slate-500 truncate">Pembimbing: {{ $row['teacher_name'] }}</p>
                        </div>

                        @if(!empty($row['is_staff_overridden']))
                            <div class="text-[10.5px] rounded-xl px-2.5 py-1.5 bg-violet-50 border border-violet-200/80 text-violet-900 space-y-0.5">
                                <p class="font-extrabold truncate">
                                    Override {{ $row['override_actor_role'] }} ({{ $row['override_scope_label'] }}) &bull; {{ $row['override_actor_name'] }}
                                </p>
                                @if(!empty($row['override_notes']))
                                    <p class="text-[10px] text-violet-700 line-clamp-2">{{ $row['override_notes'] }}</p>
                                @endif
                            </div>
                        @endif

                        @if(!empty($row['is_face_flagged']))
                            <button type="button" onclick='openDetailEscalationModal(@json($row), false)' class="w-full flex items-center justify-between gap-1.5 text-[10.5px] rounded-xl px-2.5 py-1.5 bg-rose-50 hover:bg-rose-100 border border-rose-200 text-rose-800 font-extrabold cursor-pointer text-left">
                                <span>{{ $row['checkin_face_flag_label'] ?? $row['checkout_face_flag_label'] ?? '[FLAG] Wajah Tidak Cocok' }}</span>
                                <span class="underline text-[10px]">Bandingkan</span>
                            </button>
                        @endif

                        @if(!empty($row['shift_name']) && (!empty($row['is_flexible_shift']) || !empty($row['shift_verification_status'])))
                            @php
                                $mobAdminShiftCls = match ($row['shift_verification_status'] ?? null) {
                                    'pending' => 'bg-amber-50 text-amber-800 border-amber-200',
                                    'verified' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                                    'corrected' => 'bg-sky-50 text-sky-800 border-sky-200',
                                    default => 'bg-slate-100 text-slate-700 border-slate-200',
                                };
                                $mobAdminShiftShort = match ($row['shift_verification_status'] ?? null) {
                                    'pending' => 'Perlu ACC',
                                    'verified' => 'Sesuai',
                                    'corrected' => 'Dikoreksi',
                                    default => null,
                                };
                            @endphp
                            <div class="flex items-center">
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold border {{ $mobAdminShiftCls }}">
                                    <span>Shift: {{ $row['shift_name'] }}</span>
                                    @if($mobAdminShiftShort)
                                        <span class="opacity-60">&bull;</span>
                                        <span>{{ $mobAdminShiftShort }}</span>
                                    @endif
                                </span>
                            </div>
                        @endif

                        <div class="grid grid-cols-3 gap-1.5 text-center">
                            <div class="rounded-xl bg-slate-50 border border-slate-100 p-1.5">
                                <span class="text-[9px] text-slate-400 font-bold uppercase block">Masuk</span>
                                <span class="text-[10.5px] font-extrabold {{ !empty($row['is_pending_leave']) ? 'text-sky-700' : ($row['is_exempt'] ? 'text-slate-500' : ($row['missing_checkin'] ? 'text-rose-600' : ($row['attendance_status'] === 'terlambat' ? 'text-amber-600' : 'text-emerald-700'))) }} truncate block">
                                    {{ $row['checkin_status_label'] }}
                                </span>
                            </div>
                            <div class="rounded-xl bg-slate-50 border border-slate-100 p-1.5">
                                <span class="text-[9px] text-slate-400 font-bold uppercase block">Pulang</span>
                                <span class="text-[10.5px] font-extrabold {{ $row['is_exempt'] ? 'text-slate-400' : ($row['missing_checkout'] ? 'text-amber-600' : ($row['checkout_time'] ? 'text-emerald-700' : 'text-slate-500')) }} truncate block">
                                    {{ $row['is_exempt'] ? '-' : $row['checkout_status_label'] }}
                                </span>
                            </div>
                            <div class="rounded-xl bg-slate-50 border border-slate-100 p-1.5">
                                <span class="text-[9px] text-slate-400 font-bold uppercase block">Jurnal</span>
                                <span class="text-[10.5px] font-extrabold {{ $row['is_exempt'] ? 'text-slate-400' : ($row['missing_journal'] ? 'text-amber-600' : 'text-emerald-700') }} truncate block">
                                    {{ $row['is_exempt'] ? '-' : $row['journal_status_label'] }}
                                </span>
                            </div>
                        </div>

                        <div class="flex items-center gap-1.5 pt-1 border-t border-slate-100">
                            <button type="button"
                                    onclick='openDetailEscalationModal(@json($row), false)'
                                    class="flex-1 py-2 px-2.5 rounded-xl text-[11px] font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors cursor-pointer">
                                Detail &amp; Bukti
                            </button>
                            @if(!$row['is_exempt'] && $row['needs_attention'])
                                <button type="button"
                                        onclick='openDetailEscalationModal(@json($row), true)'
                                        class="flex-1 py-2 px-2.5 rounded-xl text-[11px] font-extrabold text-amber-900 bg-amber-100 hover:bg-amber-200 border border-amber-200 transition-colors cursor-pointer">
                                    Eskalasi
                                </button>
                            @endif
                            @if(!empty($row['student_detail_url']))
                                <a href="{{ $row['student_detail_url'] }}"
                                   class="py-2 px-3 rounded-xl text-[11px] font-extrabold text-[#C6F26B] bg-[#0B2B25] hover:bg-[#071E1A] transition-colors shrink-0">
                                    Profil
                                </a>
                            @endif
                            @if(!empty($row['attendance_id']) && !empty($row['attendance_verify_shift_url']) && in_array($row['attendance_status'] ?? '', ['hadir', 'terlambat', 'dinas_luar', 'luar_kantor'], true) && (!empty($row['is_flexible_shift']) || (!empty($row['company_flexible_shift_enabled']) && !empty($row['company_shift_options']))))
                                @php
                                    $mobAdminShiftPayload = [
                                        'actionUrl' => $row['attendance_verify_shift_url'],
                                        'studentName' => $row['student_name'],
                                        'companyName' => $row['company_name'],
                                        'dateLabel' => \Carbon\Carbon::parse($row['date'])->format('d/m/Y'),
                                        'checkinTime' => $row['checkin_time'],
                                        'currentShiftName' => $row['shift_name'] ?? 'Default DU/DI',
                                        'currentStatus' => $row['attendance_status'],
                                        'currentWorkGroupId' => $row['shift_work_group_id'] ?? null,
                                        'verificationStatus' => $row['shift_verification_status'] ?? null,
                                        'verificationNotes' => $row['shift_verification_notes'] ?? '',
                                        'shifts' => $row['company_shift_options'] ?? [],
                                    ];
                                @endphp
                                <button type="button"
                                        onclick='openShiftVerifyModal(@json($mobAdminShiftPayload))'
                                        class="py-2 px-2.5 rounded-xl text-[11px] font-bold {{ ($row['shift_verification_status'] ?? null) === 'pending' ? 'text-amber-900 bg-amber-50 hover:bg-amber-100 border border-amber-300' : 'text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200' }} transition-colors cursor-pointer shrink-0">
                                    {{ ($row['shift_verification_status'] ?? null) === 'pending' ? 'ACC Shift' : 'Shift' }}
                                </button>
                            @endif
                            @if(!empty($row['attendance_id']) && !empty($row['attendance_delete_url']))
                                @php
                                    $deleteAttPayload = [
                                        'delete_url' => $row['attendance_delete_url'],
                                        'student_name' => $row['student_name'],
                                        'date_label' => \Carbon\Carbon::parse($row['date'])->isoFormat('dddd, D MMM Y'),
                                        'status_label' => $row['checkin_status_label'] . ($row['checkout_time'] ? ' • Pulang ' . $row['checkout_time'] . ' WIB' : ''),
                                    ];
                                @endphp
                                <button type="button"
                                        onclick='openDeleteAttendanceModal(@json($deleteAttPayload))'
                                        title="Hapus data presensi ini"
                                        class="py-2 px-2.5 rounded-xl text-[11px] font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 transition-colors cursor-pointer shrink-0">
                                    Hapus
                                </button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Desktop Data Table --}}
            <div class="admin-desktop-only overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-slate-200/80 bg-slate-50/70 text-[11px] font-extrabold text-slate-500 uppercase tracking-wider">
                            <th class="py-3.5 pl-4 pr-2 w-10">
                                <input type="checkbox"
                                       aria-label="Pilih semua siswa di halaman ini"
                                       class="att-bulk-master rounded border-slate-300 text-[#0B2B25] focus:ring-[#0B2B25]/20 cursor-pointer">
                            </th>
                            <th class="py-3.5 px-4">Siswa &amp; Jurusan</th>
                            <th class="py-3.5 px-4">Perusahaan &amp; Pembimbing</th>
                            <th class="py-3.5 px-4">Absen Masuk</th>
                            <th class="py-3.5 px-4">Absen Pulang</th>
                            <th class="py-3.5 px-4">Jurnal Harian</th>
                            <th class="py-3.5 px-4">Eskalasi</th>
                            <th class="py-3.5 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @foreach($rows as $row)
                            @php
                                $rowCanEscalate = !$row['is_exempt'] && $row['needs_attention'];
                                $rowCanVerifyShift = !empty($row['attendance_id']) && !empty($row['attendance_verify_shift_url']) && in_array($row['attendance_status'] ?? '', ['hadir', 'terlambat', 'dinas_luar', 'luar_kantor'], true) && (!empty($row['is_flexible_shift']) || (!empty($row['company_flexible_shift_enabled']) && !empty($row['company_shift_options'])));
                                $rowCanDelete = !empty($row['attendance_id']) && !empty($row['attendance_delete_url']);
                            @endphp
                            <tr class="hover:bg-slate-50/80 transition-colors {{ $row['needs_attention'] ? 'bg-rose-50/20' : '' }}">
                                <td class="py-3.5 pl-4 pr-2 align-middle">
                                    <input type="checkbox"
                                           aria-label="Pilih {{ $row['student_name'] }}"
                                           value="{{ $row['spkl_id'] }}"
                                           data-can-escalate="{{ $rowCanEscalate ? '1' : '0' }}"
                                           data-can-verify-shift="{{ $rowCanVerifyShift ? '1' : '0' }}"
                                           data-can-delete="{{ $rowCanDelete ? '1' : '0' }}"
                                           class="att-bulk-checkbox rounded border-slate-300 text-[#0B2B25] focus:ring-[#0B2B25]/20 cursor-pointer">
                                </td>
                                <td class="py-3.5 px-4">
                                    <button type="button" onclick='openDetailEscalationModal(@json($row), false)' class="text-left group cursor-pointer">
                                        <span class="font-bold text-slate-900 group-hover:text-indigo-700 block">{{ $row['student_name'] }}</span>
                                        <span class="text-[11px] text-slate-500 block mt-0.5">
                                            {{ $row['class_name'] }} &bull; <strong class="text-slate-700">{{ $row['major_name'] }}</strong>
                                        </span>
                                        <span class="text-[10px] text-slate-400 font-mono">NISN: {{ $row['student_nisn'] }}</span>
                                        @if(!empty($row['is_staff_overridden']))
                                            <span class="mt-1 inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold bg-violet-50 text-violet-700 border border-violet-200"
                                                  title="{{ $row['override_notes'] ?? ('Di-override oleh ' . $row['override_actor_name']) }}">
                                                Override {{ $row['override_actor_role'] }} &bull; {{ $row['override_actor_name'] }}
                                            </span>
                                        @endif
                                        @if(!empty($row['is_face_flagged']))
                                            <span class="mt-1 inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-extrabold bg-rose-100 text-rose-700 border border-rose-300"
                                                  title="Klik untuk melihat foto perbandingan wajah siswa">
                                                {{ $row['checkin_face_flag_label'] ?? $row['checkout_face_flag_label'] ?? '[FLAG] Wajah Tidak Cocok' }}
                                            </span>
                                        @endif
                                    </button>
                                </td>
                                <td class="py-3.5 px-4">
                                    <span class="font-semibold text-slate-800 block">{{ $row['company_name'] }}</span>
                                    <span class="text-[11px] text-slate-500 block mt-0.5">
                                        Guru: <strong class="text-slate-700">{{ $row['teacher_name'] }}</strong>
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    @if(!empty($row['is_pending_leave']))
                                        <x-badge variant="info" size="xs">{{ $row['checkin_status_label'] }}</x-badge>
                                    @elseif($row['is_exempt'])
                                        <x-badge variant="neutral" size="xs">{{ $row['checkin_status_label'] }}</x-badge>
                                    @elseif($row['missing_checkin'])
                                        <x-badge variant="danger" size="xs">{{ $row['checkin_status_label'] }}</x-badge>
                                    @elseif($row['attendance_status'] === 'terlambat')
                                        <x-badge variant="warning" size="xs">{{ $row['checkin_status_label'] }}</x-badge>
                                    @else
                                        <x-badge variant="success" size="xs">{{ $row['checkin_status_label'] }}</x-badge>
                                    @endif
                                    @if(!empty($row['shift_name']) && (!empty($row['is_flexible_shift']) || !empty($row['shift_verification_status'])))
                                        @php
                                            $adminShiftCls = match ($row['shift_verification_status'] ?? null) {
                                                'pending' => 'bg-amber-50 text-amber-800 border-amber-200',
                                                'verified' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                                                'corrected' => 'bg-sky-50 text-sky-800 border-sky-200',
                                                default => 'bg-slate-100 text-slate-700 border-slate-200',
                                            };
                                            $adminShiftShort = match ($row['shift_verification_status'] ?? null) {
                                                'pending' => 'Perlu ACC',
                                                'verified' => 'Sesuai',
                                                'corrected' => 'Dikoreksi',
                                                default => null,
                                            };
                                        @endphp
                                        <span class="mt-1 inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold border {{ $adminShiftCls }}">
                                            <span>{{ $row['shift_name'] }}</span>
                                            @if($adminShiftShort)
                                                <span class="opacity-60">&bull;</span>
                                                <span>{{ $adminShiftShort }}</span>
                                            @endif
                                        </span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    @if($row['is_exempt'])
                                        <span class="text-[11px] text-slate-400">-</span>
                                    @elseif($row['missing_checkout'])
                                        <x-badge variant="warning" size="xs">{{ $row['checkout_status_label'] }}</x-badge>
                                    @elseif($row['checkout_time'])
                                        <x-badge variant="success" size="xs">{{ $row['checkout_status_label'] }}</x-badge>
                                    @else
                                        <span class="text-[11px] text-slate-400">{{ $row['checkout_status_label'] }}</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    @if($row['is_exempt'])
                                        <span class="text-[11px] text-slate-400">-</span>
                                    @elseif($row['missing_journal'])
                                        <x-badge variant="warning" size="xs">{{ $row['journal_status_label'] }}</x-badge>
                                    @else
                                        <x-badge variant="success" size="xs">{{ $row['journal_status_label'] }}</x-badge>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    @if($row['latest_escalation'])
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200"
                                              title="Dieskalasi pukul {{ $row['latest_escalation']['time'] }} oleh {{ $row['latest_escalation']['by'] }}">
                                            Dieskalasi {{ $row['latest_escalation']['time'] }} ({{ $row['escalation_count'] }}x)
                                        </span>
                                    @else
                                        <span class="text-[11px] text-slate-400">Belum ada</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 text-right whitespace-nowrap space-x-1.5">
                                    <button type="button"
                                            onclick='openDetailEscalationModal(@json($row), false)'
                                            class="px-2.5 py-1.5 rounded-lg text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors cursor-pointer">
                                        Detail
                                    </button>
                                    @if(!empty($row['student_detail_url']))
                                        <a href="{{ $row['student_detail_url'] }}"
                                           class="inline-flex items-center px-2.5 py-1.5 rounded-lg text-xs font-bold text-[#C6F26B] bg-[#0B2B25] hover:bg-[#071E1A] transition-colors">
                                            Profil
                                        </a>
                                    @endif
                                    @if(!$row['is_exempt'] && $row['needs_attention'])
                                        <button type="button"
                                                onclick='openDetailEscalationModal(@json($row), true)'
                                                class="px-2.5 py-1.5 rounded-lg text-xs font-bold text-amber-800 bg-amber-100 hover:bg-amber-200 border border-amber-200 transition-colors cursor-pointer">
                                            Eskalasi
                                        </button>
                                    @endif
                                    @if(!empty($row['attendance_id']) && !empty($row['attendance_verify_shift_url']) && in_array($row['attendance_status'] ?? '', ['hadir', 'terlambat', 'dinas_luar', 'luar_kantor'], true) && (!empty($row['is_flexible_shift']) || (!empty($row['company_flexible_shift_enabled']) && !empty($row['company_shift_options']))))
                                        @php
                                            $adminShiftVerifyPayload = [
                                                'actionUrl' => $row['attendance_verify_shift_url'],
                                                'studentName' => $row['student_name'],
                                                'companyName' => $row['company_name'],
                                                'dateLabel' => \Carbon\Carbon::parse($row['date'])->format('d/m/Y'),
                                                'checkinTime' => $row['checkin_time'],
                                                'currentShiftName' => $row['shift_name'] ?? 'Default DU/DI',
                                                'currentStatus' => $row['attendance_status'],
                                                'currentWorkGroupId' => $row['shift_work_group_id'] ?? null,
                                                'verificationStatus' => $row['shift_verification_status'] ?? null,
                                                'verificationNotes' => $row['shift_verification_notes'] ?? '',
                                                'shifts' => $row['company_shift_options'] ?? [],
                                            ];
                                        @endphp
                                        <button type="button"
                                                onclick='openShiftVerifyModal(@json($adminShiftVerifyPayload))'
                                                class="px-2.5 py-1.5 rounded-lg text-xs font-bold {{ ($row['shift_verification_status'] ?? null) === 'pending' ? 'text-amber-800 bg-amber-50 hover:bg-amber-100 border border-amber-300' : 'text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200' }} transition-colors cursor-pointer">
                                            {{ ($row['shift_verification_status'] ?? null) === 'pending' ? 'ACC Shift' : 'Shift' }}
                                        </button>
                                    @endif
                                    @if(!empty($row['attendance_id']) && !empty($row['attendance_delete_url']))
                                        @php
                                            $deleteAttPayloadDesktop = [
                                                'delete_url' => $row['attendance_delete_url'],
                                                'student_name' => $row['student_name'],
                                                'date_label' => \Carbon\Carbon::parse($row['date'])->isoFormat('dddd, D MMM Y'),
                                                'status_label' => $row['checkin_status_label'] . ($row['checkout_time'] ? ' • Pulang ' . $row['checkout_time'] . ' WIB' : ''),
                                            ];
                                        @endphp
                                        <button type="button"
                                                onclick='openDeleteAttendanceModal(@json($deleteAttPayloadDesktop))'
                                                title="Hapus data presensi siswa ini"
                                                class="px-2.5 py-1.5 rounded-lg text-xs font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 transition-colors cursor-pointer">
                                            Hapus
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="p-4 border-t border-slate-100">
                {{ $rows->links() }}
            </div>
        @endif
    </x-card>

    @include('adminsekolah.partials.mass-override-modal')
    @include('adminsekolah.partials.attendance-monitoring-bulk-bar', ['date' => $date, 'part' => 'modal'])
    <x-admin.delete-attendance-modal />
    <x-shift-verify-modal />
</div>

<!-- Modal Detail Siswa + Eskalasi ke Guru Pembimbing -->
<div id="modal-detail-escalation" onclick="if(event.target === this) this.classList.add('hidden')" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4 overflow-y-auto">
    <div class="bg-white w-full max-w-3xl rounded-3xl p-4 sm:p-6 shadow-2xl border border-slate-100 my-0 sm:my-8 space-y-5 max-h-[92dvh] overflow-y-auto">
        <div class="flex items-start justify-between gap-3 pb-3 border-b border-slate-100">
            <div>
                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-indigo-50 text-indigo-700 border border-indigo-200 uppercase tracking-wider">Detail &amp; Eskalasi Harian</span>
                <h3 id="detail-student-name" class="text-lg font-extrabold text-slate-900 mt-1">-</h3>
                <p id="detail-date-subtitle" class="text-xs text-slate-500 font-medium">-</p>
            </div>
            <div class="flex items-center gap-2">
                <a id="detail-student-profile-link" href="#" class="hidden inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-[#0B2B25] hover:bg-[#071E1A] text-[#C6F26B] text-xs font-bold transition-colors">
                    <span>Profil Lengkap</span>
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                </a>
                <button type="button" aria-label="Tutup modal" onclick="document.getElementById('modal-detail-escalation').classList.add('hidden')" class="p-1.5 text-slate-400 hover:text-slate-600 rounded-xl hover:bg-slate-100 transition-colors cursor-pointer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        </div>

        <!-- 4 Kartu Informasi Relasi -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70 space-y-1">
                <span class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider block">Profil Siswa</span>
                <p id="detail-student-nisn" class="font-mono text-slate-700 font-semibold">-</p>
                <p class="text-slate-600">Kontak Siswa: <strong id="detail-student-phone" class="font-mono text-slate-900">-</strong></p>
            </div>

            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70 space-y-1">
                <span class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider block">Jurusan &amp; Rombel</span>
                <p id="detail-major-name" class="font-bold text-slate-900">-</p>
                <p class="text-slate-600">Kelas: <strong id="detail-class-name" class="text-slate-900">-</strong></p>
            </div>

            <div class="p-3.5 rounded-2xl bg-indigo-50/50 border border-indigo-100 space-y-1">
                <span class="text-[10px] font-extrabold text-indigo-500 uppercase tracking-wider block">Mitra Perusahaan (DU/DI)</span>
                <p id="detail-company-name" class="font-bold text-slate-900">-</p>
                <p id="detail-company-address" class="text-[11px] text-slate-600 line-clamp-2">-</p>
                <p class="text-[11px] text-slate-600">PIC: <strong id="detail-company-pic">-</strong> (<span id="detail-company-phone" class="font-mono">-</span>)</p>
                <p class="text-[11px] text-indigo-700 font-semibold"><span id="detail-company-schedule">-</span></p>
            </div>

            <div class="p-3.5 rounded-2xl bg-amber-50/60 border border-amber-200/70 space-y-1">
                <span class="text-[10px] font-extrabold text-amber-700 uppercase tracking-wider block">Guru Pembimbing</span>
                <p id="detail-teacher-name" class="font-bold text-slate-900">-</p>
                <p class="text-[11px] text-slate-600">NIP: <span id="detail-teacher-nip" class="font-mono">-</span></p>
                <p class="text-[11px] text-slate-600">WA / HP: <strong id="detail-teacher-phone" class="font-mono text-slate-900">-</strong></p>
            </div>
        </div>

        <!-- Ringkasan Kepatuhan Tanggal Ini -->
        <div class="p-4 rounded-2xl bg-white border border-slate-200 space-y-2 text-xs">
            <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-extrabold text-slate-700 uppercase tracking-wider block">Status Kehadiran &amp; Jurnal</span>
                <button type="button"
                        id="detail-delete-attendance-btn"
                        class="hidden inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-[11px] font-bold transition-colors cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    <span>Hapus Presensi</span>
                </button>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200/60">
                    <span class="text-[10px] text-slate-400 block">Absen Masuk</span>
                    <strong id="detail-checkin-status" class="text-slate-900">-</strong>
                </div>
                <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200/60">
                    <span class="text-[10px] text-slate-400 block">Absen Pulang</span>
                    <strong id="detail-checkout-status" class="text-slate-900">-</strong>
                </div>
                <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200/60">
                    <span class="text-[10px] text-slate-400 block">Jurnal Harian</span>
                    <strong id="detail-journal-status" class="text-slate-900">-</strong>
                </div>
            </div>
            <p id="detail-journal-summary" class="hidden text-[11px] text-slate-600 bg-slate-50 p-2.5 rounded-xl border border-slate-200/60 italic"></p>
            <div id="detail-staff-override-box" class="hidden p-3 rounded-xl bg-violet-50 border border-violet-200 text-violet-900 space-y-1">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-[10px] font-extrabold uppercase tracking-wider text-violet-700">Override Presensi oleh Kajur / Guru Pembimbing</span>
                    <span id="detail-staff-override-scope" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-violet-100 text-violet-800 border border-violet-200">-</span>
                </div>
                <p id="detail-staff-override-actor" class="text-xs font-bold text-violet-950">-</p>
                <p id="detail-staff-override-notes" class="text-[11px] text-violet-800 leading-relaxed">-</p>
            </div>
        </div>

        <!-- Bukti Swafoto & Peta Lokasi Absen -->
        <div id="detail-attendance-evidence-box" class="hidden p-4 rounded-2xl bg-slate-50/70 border border-slate-200 space-y-3 text-xs">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="text-[11px] font-extrabold text-slate-700 uppercase tracking-wider">Bukti Swafoto &amp; Lokasi Absen</span>
                <span id="detail-geofence-badge" class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600">-</span>
            </div>

            <!-- Perbandingan Wajah Side-by-Side (AI Face Recognition) -->
            <div id="detail-face-compare-box" class="hidden p-3.5 rounded-2xl border space-y-2.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-[11px] font-extrabold text-slate-900">Perbandingan AI Face Recognition (Side-by-Side)</span>
                    <span id="detail-face-status-badge" class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-extrabold">-</span>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block mb-1">Foto Master Siswa (Referensi)</span>
                        <div class="relative aspect-4/3 w-full rounded-xl bg-slate-100 border border-slate-200 overflow-hidden flex items-center justify-center">
                            <img id="detail-face-ref-photo" src="" alt="Foto Master Siswa" class="hidden w-full h-full object-cover cursor-pointer" onclick="openImageLightbox(this.src)">
                            <span id="detail-face-ref-empty" class="text-[10px] text-slate-400 font-medium text-center px-2">Foto referensi belum dikalibrasi</span>
                        </div>
                    </div>
                    <div>
                        <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block mb-1">Swafoto Presensi Hari Ini</span>
                        <div class="relative aspect-4/3 w-full rounded-xl bg-slate-100 border border-slate-200 overflow-hidden flex items-center justify-center">
                            <img id="detail-face-live-photo" src="" alt="Swafoto Presensi" class="hidden w-full h-full object-cover cursor-pointer" onclick="openImageLightbox(this.src)">
                            <span id="detail-face-live-empty" class="text-[10px] text-slate-400 font-medium text-center px-2">Swafoto tidak tersedia</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-start">
                <!-- Swafoto Masuk & Pulang -->
                <div class="md:col-span-5 space-y-2.5">
                    <div>
                        <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block mb-1">Swafoto Masuk</span>
                        <div class="relative aspect-4/3 w-full rounded-2xl bg-slate-100 border border-slate-200 overflow-hidden flex items-center justify-center group">
                            <img id="detail-checkin-photo" src="" alt="Swafoto Masuk" class="hidden w-full h-full object-cover cursor-pointer" onclick="openImageLightbox(this.src)">
                            <div id="detail-checkin-no-photo" class="text-center p-3 text-[11px] text-slate-400 font-medium">Tidak ada swafoto masuk</div>
                        </div>
                    </div>
                    <div id="detail-checkout-photo-wrap" class="hidden">
                        <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block mb-1">Swafoto Pulang</span>
                        <div class="relative aspect-4/3 w-full rounded-2xl bg-slate-100 border border-slate-200 overflow-hidden flex items-center justify-center group">
                            <img id="detail-checkout-photo" src="" alt="Swafoto Pulang" class="w-full h-full object-cover cursor-pointer" onclick="openImageLightbox(this.src)">
                        </div>
                    </div>
                </div>

                <!-- Peta Lokasi & Geofencing -->
                <div class="md:col-span-7 space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider">Peta Lokasi Presensi (GPS)</span>
                        <span id="detail-coords-text" class="text-[10px] font-mono text-slate-500">-</span>
                    </div>
                    <div id="detail-minimap" class="w-full h-48 rounded-2xl border border-slate-200 bg-slate-100 z-0"></div>
                    <div id="detail-minimap-empty" class="hidden w-full h-48 rounded-2xl border border-dashed border-slate-300 bg-white flex items-center justify-center text-[11px] text-slate-400 font-medium p-4 text-center">
                        Koordinat GPS presensi tidak tersedia.
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-2 pt-0.5">
                        <span id="detail-accuracy-text" class="text-[10px] text-slate-500">-</span>
                        <a id="detail-gmaps-link" href="#" target="_blank" rel="noopener noreferrer"
                           class="hidden inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white hover:bg-slate-50 text-indigo-700 font-bold border border-indigo-200 text-[11px] transition-colors">
                            <span>Buka di Google Maps</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Riwayat Eskalasi Hari Ini -->
        <div id="detail-escalation-history-box" class="hidden p-3.5 rounded-2xl bg-indigo-50/60 border border-indigo-200/70 space-y-2 text-xs">
            <span class="text-[11px] font-extrabold text-indigo-800 block">Riwayat Eskalasi Hari Ini</span>
            <ul id="detail-escalation-history-list" class="space-y-1.5 text-[11px] text-indigo-900"></ul>
        </div>

        <!-- Form Eskalasi ke Guru Pembimbing -->
        <form id="form-escalate-teacher" method="POST" action="{{ route('adminsekolah.attendance-monitoring.escalate') }}" class="p-4 rounded-2xl bg-amber-50/50 border border-amber-200 space-y-3">
            @csrf
            <input type="hidden" name="student_pkl_id" id="escalate-spkl-id">
            <input type="hidden" name="date" id="escalate-date">

            <div class="flex items-center justify-between gap-2">
                <div>
                    <h4 class="text-xs font-extrabold text-slate-900">Eskalasi ke Guru Pembimbing</h4>
                    <p class="text-[11px] text-slate-600">Kirim pengingat ke guru pembimbing agar segera mengingatkan siswa terkait.</p>
                </div>
            </div>

            <div class="flex flex-wrap gap-2">
                <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-slate-200 cursor-pointer text-xs font-semibold text-slate-800">
                    <input type="checkbox" name="missing_types[]" value="checkin" id="escalate-type-checkin" class="rounded text-amber-600 border-slate-300 focus:ring-amber-500/20">
                    <span>Belum Absen Masuk</span>
                </label>
                <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-slate-200 cursor-pointer text-xs font-semibold text-slate-800">
                    <input type="checkbox" name="missing_types[]" value="checkout" id="escalate-type-checkout" class="rounded text-amber-600 border-slate-300 focus:ring-amber-500/20">
                    <span>Belum Absen Pulang</span>
                </label>
                <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-slate-200 cursor-pointer text-xs font-semibold text-slate-800">
                    <input type="checkbox" name="missing_types[]" value="journal" id="escalate-type-journal" class="rounded text-amber-600 border-slate-300 focus:ring-amber-500/20">
                    <span>Belum Isi Jurnal</span>
                </label>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">Catatan Admin untuk Guru Pembimbing (Opsional)</label>
                <textarea name="note" id="escalate-note" rows="2" placeholder="Contoh: Mohon segera konfirmasi ke siswa & pembimbing DU/DI hari ini..."
                          class="w-full text-xs p-2.5 rounded-xl bg-white border border-slate-200 focus:border-amber-500 focus:ring-amber-500/20 text-slate-800"></textarea>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                <a id="detail-teacher-wa-btn" href="#" target="_blank" rel="noopener noreferrer"
                   class="hidden inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100 transition-colors">
                    <span>Buka WhatsApp Guru (Manual)</span>
                </a>
                <div class="flex items-center gap-2 ml-auto">
                    <x-button type="button" variant="secondary" size="sm" onclick="document.getElementById('modal-detail-escalation').classList.add('hidden')">
                        Tutup
                    </x-button>
                    <x-button type="submit" variant="primary" size="sm">
                        Kirim Eskalasi ke Guru
                    </x-button>
                </div>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<x-leaflet-assets />
<script>
    let detailAttendanceMap = null;
    let detailAttendanceLayerGroup = null;

    function updateDetailGeofenceBadge(row) {
        const badge = document.getElementById('detail-geofence-badge');
        if (row.is_mock_detected || row.geofence_state === 'mock_gps') {
            badge.className = 'inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-700 border border-rose-200';
            badge.textContent = 'Fake GPS Terdeteksi';
            return;
        }
        if (row.geofence_state && row.geofence_label) {
            if (row.geofence_state === 'within_radius') {
                badge.className = 'inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-700 border border-emerald-200';
                badge.textContent = 'Dalam Radius (' + (row.company_radius_meters || 100) + ' m)';
                return;
            }
            if (row.geofence_state === 'outside_radius') {
                badge.className = 'inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-700 border border-rose-200';
                badge.textContent = 'Luar Radius (' + (row.company_radius_meters || 100) + ' m)';
                return;
            }
            if (row.geofence_state === 'field_duty' || row.geofence_state === 'field_duty_no_gps') {
                badge.className = 'inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-teal-100 text-teal-800 border border-teal-200';
                badge.textContent = row.geofence_label;
                return;
            }
            badge.className = 'inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200';
            badge.textContent = row.geofence_label;
            return;
        }
        if (!row.company_gps_enabled) {
            badge.className = 'inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200';
            badge.textContent = 'Geofencing Nonaktif';
            return;
        }
        const hasCoords = row.checkin_lat !== null && row.checkin_lat !== undefined && row.checkin_lng !== null && row.checkin_lng !== undefined;
        if (row.is_within_radius === true && hasCoords) {
            badge.className = 'inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-700 border border-emerald-200';
            badge.textContent = 'Dalam Radius (' + (row.company_radius_meters || 100) + ' m)';
            return;
        }
        if (row.is_within_radius === false) {
            badge.className = 'inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-700 border border-rose-200';
            badge.textContent = 'Luar Radius (' + (row.company_radius_meters || 100) + ' m)';
            return;
        }
        badge.className = 'inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200';
        badge.textContent = hasCoords ? 'Tanpa Validasi Radius' : 'Tanpa Koordinat GPS';
    }

    function renderDetailAttendanceEvidence(row) {
        const box = document.getElementById('detail-attendance-evidence-box');
        const hasAnyEvidence = Boolean(
            row.checkin_photo_url ||
            row.checkout_photo_url ||
            (row.checkin_lat !== null && row.checkin_lat !== undefined && row.checkin_lng !== null && row.checkin_lng !== undefined)
        );

        if (!hasAnyEvidence) {
            box.classList.add('hidden');
            return;
        }
        box.classList.remove('hidden');

        updateDetailGeofenceBadge(row);

        const faceBox = document.getElementById('detail-face-compare-box');
        if (faceBox) {
            const fStatus = row.checkin_face_status || row.checkout_face_status || null;
            const fFlagLabel = row.checkin_face_flag_label || row.checkout_face_flag_label || null;
            const rawScore = (row.checkin_face_score !== null && row.checkin_face_score !== undefined)
                ? row.checkin_face_score
                : row.checkout_face_score;
            const fScore = (rawScore !== null && rawScore !== undefined) ? Math.round(parseFloat(rawScore)) : null;

            if (fStatus && !['skipped', 'service_unavailable'].includes(fStatus)) {
                faceBox.classList.remove('hidden');
                const isFlagged = Boolean(row.is_face_flagged) || ['mismatch', 'no_face', 'multiple_faces'].includes(fStatus);
                faceBox.className = isFlagged
                    ? 'p-3.5 rounded-2xl border border-rose-200 bg-rose-50/80 space-y-2.5'
                    : 'p-3.5 rounded-2xl border border-emerald-200 bg-emerald-50/50 space-y-2.5';

                const fBadge = document.getElementById('detail-face-status-badge');
                if (isFlagged) {
                    fBadge.className = 'inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-600 text-white';
                    fBadge.textContent = fFlagLabel || ('[FLAG] Wajah Tidak Cocok' + (fScore !== null ? ' - ' + fScore + '%' : ''));
                } else if (fStatus === 'matched') {
                    fBadge.className = 'inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-100 text-emerald-800 border border-emerald-200';
                    fBadge.textContent = 'Wajah Cocok' + (fScore !== null ? ' (' + fScore + '%)' : '');
                } else {
                    fBadge.className = 'inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-200 text-slate-700';
                    fBadge.textContent = 'Profil Belum Terkalibrasi';
                }

                const refImg = document.getElementById('detail-face-ref-photo');
                const refEmpty = document.getElementById('detail-face-ref-empty');
                if (row.face_reference_photo_url) {
                    refImg.src = row.face_reference_photo_url;
                    refImg.classList.remove('hidden');
                    refEmpty.classList.add('hidden');
                } else {
                    refImg.src = '';
                    refImg.classList.add('hidden');
                    refEmpty.classList.remove('hidden');
                }

                const liveImg = document.getElementById('detail-face-live-photo');
                const liveEmpty = document.getElementById('detail-face-live-empty');
                const livePhotoUrl = row.checkin_photo_url || row.checkout_photo_url || null;
                if (livePhotoUrl) {
                    liveImg.src = livePhotoUrl;
                    liveImg.classList.remove('hidden');
                    liveEmpty.classList.add('hidden');
                } else {
                    liveImg.src = '';
                    liveImg.classList.add('hidden');
                    liveEmpty.classList.remove('hidden');
                }
            } else {
                faceBox.classList.add('hidden');
            }
        }

        const checkinImg = document.getElementById('detail-checkin-photo');
        const checkinEmpty = document.getElementById('detail-checkin-no-photo');
        if (row.checkin_photo_url) {
            checkinImg.src = row.checkin_photo_url;
            checkinImg.classList.remove('hidden');
            checkinEmpty.classList.add('hidden');
        } else {
            checkinImg.src = '';
            checkinImg.classList.add('hidden');
            checkinEmpty.classList.remove('hidden');
        }

        const checkoutWrap = document.getElementById('detail-checkout-photo-wrap');
        const checkoutImg = document.getElementById('detail-checkout-photo');
        if (row.checkout_photo_url) {
            checkoutImg.src = row.checkout_photo_url;
            checkoutWrap.classList.remove('hidden');
        } else {
            checkoutImg.src = '';
            checkoutWrap.classList.add('hidden');
        }

        const mapEl = document.getElementById('detail-minimap');
        const emptyMapEl = document.getElementById('detail-minimap-empty');
        const coordsEl = document.getElementById('detail-coords-text');
        const accuracyEl = document.getElementById('detail-accuracy-text');
        const gmapsLink = document.getElementById('detail-gmaps-link');

        const sLat = (row.checkin_lat !== null && row.checkin_lat !== undefined) ? parseFloat(row.checkin_lat) : null;
        const sLng = (row.checkin_lng !== null && row.checkin_lng !== undefined) ? parseFloat(row.checkin_lng) : null;

        if (sLat === null || sLng === null || Number.isNaN(sLat) || Number.isNaN(sLng)) {
            mapEl.classList.add('hidden');
            emptyMapEl.classList.remove('hidden');
            coordsEl.textContent = '-';
            accuracyEl.textContent = '';
            gmapsLink.classList.add('hidden');
            return;
        }

        mapEl.classList.remove('hidden');
        emptyMapEl.classList.add('hidden');
        coordsEl.textContent = sLat.toFixed(6) + ', ' + sLng.toFixed(6);
        accuracyEl.textContent = row.accuracy_meters ? ('Akurasi GPS: ±' + row.accuracy_meters + ' m') : '';
        gmapsLink.href = 'https://www.google.com/maps?q=' + sLat + ',' + sLng;
        gmapsLink.classList.remove('hidden');

        if (typeof L === 'undefined') {
            setTimeout(() => renderDetailAttendanceEvidence(row), 120);
            return;
        }

        if (!detailAttendanceMap) {
            detailAttendanceMap = L.map('detail-minimap', {
                zoomControl: true,
                attributionControl: false,
                scrollWheelZoom: false
            }).setView([sLat, sLng], 15);
            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19 }).addTo(detailAttendanceMap);
            detailAttendanceLayerGroup = L.layerGroup().addTo(detailAttendanceMap);
        } else {
            detailAttendanceMap.setView([sLat, sLng], 15);
            detailAttendanceLayerGroup.clearLayers();
        }

        const escMon = (v) => window.vtEscapeHtml
            ? window.vtEscapeHtml(v)
            : String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

        const bounds = [[sLat, sLng]];
        const studentMarker = L.circleMarker([sLat, sLng], {
            radius: 8,
            color: '#ffffff',
            weight: 2,
            fillColor: '#4f46e5',
            fillOpacity: 1
        }).bindPopup('<b>' + escMon(row.student_name || 'Siswa') + '</b><br>Masuk: ' + escMon(row.checkin_time || '-') + ' WIB');
        detailAttendanceLayerGroup.addLayer(studentMarker);

        const cLat = (row.company_lat !== null && row.company_lat !== undefined) ? parseFloat(row.company_lat) : null;
        const cLng = (row.company_lng !== null && row.company_lng !== undefined) ? parseFloat(row.company_lng) : null;
        if (cLat !== null && cLng !== null && !Number.isNaN(cLat) && !Number.isNaN(cLng)) {
            bounds.push([cLat, cLng]);
            const radius = parseInt(row.company_radius_meters, 10) || 100;
            const within = row.is_within_radius !== false;
            const circleColor = within ? '#10b981' : '#ef4444';

            L.circleMarker([cLat, cLng], {
                radius: 7,
                color: '#ffffff',
                weight: 2,
                fillColor: '#059669',
                fillOpacity: 1
            }).bindPopup('<b>' + escMon(row.company_name || 'DU/DI') + '</b><br>Radius: ' + radius + ' m').addTo(detailAttendanceLayerGroup);

            L.circle([cLat, cLng], {
                radius: radius,
                color: circleColor,
                weight: 2,
                fillColor: circleColor,
                fillOpacity: 0.15
            }).addTo(detailAttendanceLayerGroup);
        }

        setTimeout(() => {
            if (!detailAttendanceMap) return;
            detailAttendanceMap.invalidateSize();
            if (bounds.length > 1) {
                detailAttendanceMap.fitBounds(bounds, { padding: [28, 28], maxZoom: 17 });
            }
        }, 120);
    }

    window.openDetailEscalationModal = function (row, focusEscalation) {
        document.getElementById('detail-student-name').textContent = row.student_name || '-';
        const profileLink = document.getElementById('detail-student-profile-link');
        if (profileLink) {
            if (row.student_detail_url) {
                profileLink.href = row.student_detail_url;
                profileLink.classList.remove('hidden');
            } else {
                profileLink.classList.add('hidden');
            }
        }
        document.getElementById('detail-date-subtitle').textContent = 'Tanggal Pemantauan: ' + (row.date || '-');
        document.getElementById('detail-student-nisn').textContent = 'NIS: ' + (row.student_nis || '-') + ' | NISN: ' + (row.student_nisn || '-');
        document.getElementById('detail-student-phone').textContent = row.student_phone || '-';

        document.getElementById('detail-major-name').textContent = row.major_name || '-';
        document.getElementById('detail-class-name').textContent = row.class_name || '-';

        document.getElementById('detail-company-name').textContent = row.company_name || '-';
        document.getElementById('detail-company-address').textContent = row.company_address || '-';
        document.getElementById('detail-company-pic').textContent = row.company_pic || '-';
        document.getElementById('detail-company-phone').textContent = row.company_phone || '-';
        document.getElementById('detail-company-schedule').textContent = (row.company_work_days || '-') + ' • Jam ' + (row.company_work_hours || '-');

        document.getElementById('detail-teacher-name').textContent = row.teacher_name || 'Belum Ditugaskan';
        document.getElementById('detail-teacher-nip').textContent = row.teacher_nip || '-';
        document.getElementById('detail-teacher-phone').textContent = row.teacher_phone || '-';

        document.getElementById('detail-checkin-status').textContent = row.checkin_status_label || '-';
        document.getElementById('detail-checkout-status').textContent = row.checkout_status_label || '-';
        document.getElementById('detail-journal-status').textContent = row.journal_status_label || '-';

        const deleteAttBtn = document.getElementById('detail-delete-attendance-btn');
        if (deleteAttBtn) {
            if (row.attendance_id && row.attendance_delete_url) {
                deleteAttBtn.classList.remove('hidden');
                deleteAttBtn.onclick = function () {
                    document.getElementById('modal-detail-escalation').classList.add('hidden');
                    window.openDeleteAttendanceModal({
                        delete_url: row.attendance_delete_url,
                        student_name: row.student_name || 'Siswa',
                        date_label: row.date || '-',
                        status_label: (row.checkin_status_label || '-') + (row.checkout_time ? (' • Pulang ' + row.checkout_time + ' WIB') : ''),
                    });
                };
            } else {
                deleteAttBtn.classList.add('hidden');
                deleteAttBtn.onclick = null;
            }
        }

        const journalSummaryEl = document.getElementById('detail-journal-summary');
        if (row.journal_summary) {
            journalSummaryEl.textContent = 'Ringkasan Jurnal: "' + row.journal_summary + '"';
            journalSummaryEl.classList.remove('hidden');
        } else {
            journalSummaryEl.classList.add('hidden');
        }

        const overrideBox = document.getElementById('detail-staff-override-box');
        if (overrideBox) {
            if (row.is_staff_overridden) {
                document.getElementById('detail-staff-override-scope').textContent = row.override_scope_label || 'Masuk / Status';
                document.getElementById('detail-staff-override-actor').textContent = (row.override_actor_role || 'Guru Pembimbing') + ': ' + (row.override_actor_name || '-');
                const notesEl = document.getElementById('detail-staff-override-notes');
                if (row.override_notes) {
                    notesEl.textContent = row.override_notes;
                    notesEl.classList.remove('hidden');
                } else {
                    notesEl.classList.add('hidden');
                }
                overrideBox.classList.remove('hidden');
            } else {
                overrideBox.classList.add('hidden');
            }
        }

        const historyBox = document.getElementById('detail-escalation-history-box');
        const historyList = document.getElementById('detail-escalation-history-list');
        historyList.innerHTML = '';
        if (Array.isArray(row.escalations) && row.escalations.length > 0) {
            row.escalations.forEach(item => {
                const li = document.createElement('li');
                const waText = item.sent_whatsapp ? ' + WA' : '';
                const noteText = item.note ? ' — "' + item.note + '"' : '';
                li.textContent = '[' + item.time + '] Oleh ' + item.by + ' (Notif' + waText + '): ' + (item.missing_labels || []).join(', ') + noteText;
                historyList.appendChild(li);
            });
            historyBox.classList.remove('hidden');
        } else {
            historyBox.classList.add('hidden');
        }

        document.getElementById('escalate-spkl-id').value = row.spkl_id;
        document.getElementById('escalate-date').value = row.date;

        const missing = Array.isArray(row.missing_types) ? row.missing_types : [];
        document.getElementById('escalate-type-checkin').checked = missing.includes('checkin');
        document.getElementById('escalate-type-checkout').checked = missing.includes('checkout');
        document.getElementById('escalate-type-journal').checked = missing.includes('journal');
        document.getElementById('escalate-note').value = '';

        const waBtn = document.getElementById('detail-teacher-wa-btn');
        if (row.teacher_wa_url) {
            waBtn.href = row.teacher_wa_url;
            waBtn.classList.remove('hidden');
        } else {
            waBtn.classList.add('hidden');
        }

        document.getElementById('modal-detail-escalation').classList.remove('hidden');
        renderDetailAttendanceEvidence(row);
        if (focusEscalation) {
            document.getElementById('escalate-note').focus();
        }
    };

    function onAttMajorFilterChange(selectEl) {
        if (window.filterSelectOptionsByMajor) {
            window.filterSelectOptionsByMajor(document.getElementById('att-filter-company'), selectEl.value, 'all');
            window.filterSelectOptionsByMajor(document.getElementById('att-filter-teacher'), selectEl.value, 'all');
        }
        selectEl.form.submit();
    }

    document.addEventListener('click', function (event) {
        const wrap = document.getElementById('att-pdf-dropdown-wrap');
        const menu = document.getElementById('att-pdf-menu');
        if (wrap && menu && !wrap.contains(event.target)) {
            menu.classList.add('hidden');
        }
    });
</script>
@endpush
@endsection
