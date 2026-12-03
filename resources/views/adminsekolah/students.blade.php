@extends('layouts.app')

@section('page_title', 'Master Data Siswa')
@section('page_subtitle', 'Kelola basis data siswa dan impor massal dari file CSV atau Excel')

@section('content')
<div class="w-full space-y-6">

    <!-- Enterprise Hero Banner -->
    <x-page-header 
        title="Daftar Siswa Sekolah" 
        subtitle="Manajemen identitas siswa, nomor induk (NISN/NIS), penempatan rombel kelas, dan status keaktifan penugasan PKL."
        badge="MANAJEMEN SEKOLAH"
    >
        <a href="{{ route('adminsekolah.student-archive') }}" class="inline-flex items-center justify-center font-bold rounded-xl transition-all shadow-xs cursor-pointer bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 px-3 py-1.5 text-xs" title="Ekspor atau impor riwayat presensi, foto selfie, dan jurnal per siswa dalam format ZIP">
            <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"/></svg>
            <span>Migrasi ZIP Siswa</span>
        </a>
        <a href="{{ route('adminsekolah.parent-links') }}" class="inline-flex items-center justify-center font-bold rounded-xl transition-all shadow-xs cursor-pointer bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 px-3 py-1.5 text-xs">
            <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
            <span>Link Portal Ortu</span>
        </a>
        <a href="{{ route('adminsekolah.students.export', request()->only(['search', 'major_id', 'class_id', 'company_id'])) }}" 
           class="inline-flex items-center justify-center font-bold rounded-xl transition-all shadow-xs cursor-pointer bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 px-3 py-1.5 text-xs"
           title="Unduh data login & password siswa lengkap dengan sheet per perusahaan dalam format Excel (.xlsx)">
            <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            <span>Ekspor Akun (Excel)</span>
        </a>
        <x-button type="button" variant="secondary" size="sm" onclick="document.getElementById('modal-import-student').classList.remove('hidden')">
            <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
            <span>Impor Spreadsheet</span>
        </x-button>
        <x-button type="button" variant="primary" size="sm" onclick="document.getElementById('modal-add-student').classList.remove('hidden')">
            <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
            <span>+ Tambah Siswa Baru</span>
        </x-button>
    </x-page-header>

    <!-- Top KPI Metrics -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4">
        <x-stat-card 
            title="Total Siswa Terdata" 
            :value="$totalStudents" 
            subtitle="Akun peserta didik aktif di sekolah"
            color="indigo"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card 
            title="Sudah Terplot ke DU/DI" 
            :value="$totalPlotted" 
            subtitle="Memiliki penugasan PKL aktif"
            color="emerald"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card 
            title="Belum Memiliki DU/DI" 
            :value="$totalUnplotted" 
            subtitle="Menunggu alokasi plotting PKL"
            :color="$totalUnplotted > 0 ? 'amber' : 'emerald'"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card 
            title="Rombongan Belajar (Rombel)" 
            :value="$classes->count() . ' Kelas'" 
            subtitle="Total rombel terdaftar"
            color="blue"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
            </x-slot:icon>
        </x-stat-card>
    </div>

    <!-- Alert for Failed Import Rows -->
    @if(session('failedRows'))
        <div class="p-5 rounded-2xl bg-amber-50 border border-amber-200/80 text-amber-900 text-xs shadow-2xs space-y-2">
            <div class="flex items-center gap-2 font-bold text-sm">
                <svg class="w-5 h-5 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                <span>Catatan Baris Impor Spreadsheet yang Dilewati:</span>
            </div>
            <ul class="list-disc list-inside space-y-1 font-mono text-[11px] text-amber-800 bg-white/70 p-3 rounded-xl border border-amber-100 max-h-40 overflow-y-auto">
                @foreach(session('failedRows') as $failed)
                    <li>{{ $failed }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Students Table Card -->
    <x-card noPadding>
        <!-- Table Search & Filter Toolbar -->
        @php
            $studentFilterCount = (request('major_id') && request('major_id') !== 'all' ? 1 : 0)
                + (request('company_id') && request('company_id') !== 'all' ? 1 : 0);
        @endphp
        <div class="p-3 sm:p-5 bg-white border-b border-slate-100 flex flex-col gap-2.5 sm:gap-3">
            <form method="GET" action="{{ route('adminsekolah.students') }}" id="student-filter-form" class="space-y-2.5">
                {{-- Primary Row: Search + Submit + Mobile Filter Toggle --}}
                <div class="flex items-center gap-2">
                    <div class="relative flex-1 min-w-0">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        </div>
                        <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari siswa, NISN/NIS, kelas..." 
                               class="w-full text-xs font-semibold pl-9 pr-3 py-2.5 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 transition-all">
                    </div>

                    <button type="submit" class="px-3.5 py-2.5 rounded-xl bg-[#0B2B25] hover:bg-[#071E1A] text-[#C6F26B] text-xs font-extrabold transition-colors shadow-xs cursor-pointer shrink-0">
                        Cari
                    </button>

                    <button type="button"
                            onclick="document.getElementById('student-filter-advanced').classList.toggle('is-open')"
                            class="admin-mobile-flex items-center gap-1 px-2.5 py-2.5 rounded-xl border text-xs font-bold shrink-0 cursor-pointer {{ $studentFilterCount > 0 ? 'bg-[#0B2B25] text-[#C6F26B] border-[#0B2B25]' : 'bg-slate-50 text-slate-700 border-slate-200' }}"
                            title="Filter Jurusan & Perusahaan">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
                        @if($studentFilterCount > 0)
                            <span class="px-1.5 rounded-full text-[10px] font-black bg-[#C6F26B] text-[#0B2B25]">{{ $studentFilterCount }}</span>
                        @endif
                    </button>
                </div>

                {{-- Secondary Filters (Collapsed on Mobile, Visible on Desktop) --}}
                <div id="student-filter-advanced" class="admin-filter-panel grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5 items-center pt-1 lg:pt-0">
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                        </div>
                        <select name="major_id" id="student-filter-major" onchange="onStudentMajorFilterChange(this)"
                                class="w-full pl-8 pr-8 py-2.5 text-xs font-semibold rounded-xl bg-slate-50 border border-slate-200 text-slate-700 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 transition-all appearance-none cursor-pointer">
                            <option value="all" {{ request('major_id', 'all') === 'all' ? 'selected' : '' }}>Semua Jurusan</option>
                            @foreach($majors as $major)
                                <option value="{{ $major->id }}" {{ request('major_id') == $major->id ? 'selected' : '' }}>
                                    {{ $major->name }}
                                </option>
                            @endforeach
                        </select>
                        <div class="absolute inset-y-0 right-0 pr-2.5 flex items-center pointer-events-none text-slate-400">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                        </div>
                    </div>

                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                        </div>
                        <select name="company_id" id="student-filter-company" onchange="this.form.submit()"
                                class="w-full pl-8 pr-8 py-2.5 text-xs font-semibold rounded-xl bg-slate-50 border border-slate-200 text-slate-700 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 transition-all appearance-none cursor-pointer">
                            <option value="all" {{ request('company_id', 'all') === 'all' ? 'selected' : '' }}>Semua Perusahaan</option>
                            <option value="unassigned" {{ request('company_id') === 'unassigned' ? 'selected' : '' }}>Belum Ditempatkan</option>
                            @foreach($companies ?? [] as $company)
                                <option value="{{ $company->id }}" data-majors="{{ $company->majors->pluck('id')->join(',') }}" {{ request('company_id') == $company->id ? 'selected' : '' }}>
                                    {{ $company->name }}
                                </option>
                            @endforeach
                        </select>
                        <div class="absolute inset-y-0 right-0 pr-2.5 flex items-center pointer-events-none text-slate-400">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 lg:col-span-2 lg:justify-end">
                        @if(request()->hasAny(['search', 'major_id', 'class_id', 'company_id']))
                            <a href="{{ route('adminsekolah.students') }}" class="px-3 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-bold transition-colors">
                                Reset
                            </a>
                        @endif
                        <span class="text-xs text-slate-500 font-semibold hidden xl:inline whitespace-nowrap">
                            {{ $students->count() }} / {{ $students->total() }} siswa
                        </span>
                        <a href="{{ route('adminsekolah.students.export', request()->only(['search', 'major_id', 'class_id', 'company_id'])) }}" 
                           class="inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition-all shadow-xs shrink-0 cursor-pointer flex-1 sm:flex-none"
                           title="Unduh file Excel (.xlsx) data akun & password siswa lengkap dengan sheet per perusahaan">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            <span>Ekspor Akun Siswa (Excel)</span>
                        </a>
                    </div>
                </div>
            </form>

            {{-- Active Filter Badges --}}
            @if(request()->hasAny(['search', 'major_id', 'company_id']))
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-[11px] text-slate-400 font-semibold">Filter aktif:</span>
                    @if(request('search'))
                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-indigo-50 border border-indigo-200 text-indigo-700 text-[11px] font-bold">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                            {{ request('search') }}
                        </span>
                    @endif
                    @if(request('major_id') && request('major_id') !== 'all')
                        @php $activeMajor = $majors->firstWhere('id', request('major_id')); @endphp
                        @if($activeMajor)
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-700 text-[11px] font-bold">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                                {{ $activeMajor->name }}
                            </span>
                        @endif
                    @endif
                    @if(request('company_id') && request('company_id') !== 'all')
                        @if(request('company_id') === 'unassigned')
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-50 border border-amber-200 text-amber-700 text-[11px] font-bold">
                                Belum Ditempatkan
                            </span>
                        @else
                            @php $activeComp = ($companies ?? collect())->firstWhere('id', request('company_id')); @endphp
                            @if($activeComp)
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-cyan-50 border border-cyan-200 text-cyan-700 text-[11px] font-bold">
                                    {{ $activeComp->name }}
                                </span>
                            @endif
                        @endif
                    @endif
                </div>
            @endif
        </div>

        {{-- Adaptive Mobile & Tablet Card Grid --}}
        <div class="admin-mobile-grid grid-cols-1 sm:grid-cols-2 gap-2.5 p-3 sm:p-4">
            @forelse($students as $st)
                <div class="rounded-2xl border border-slate-200/80 bg-white p-3.5 space-y-2.5 shadow-2xs flex flex-col justify-between">
                    <div class="space-y-2">
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <div class="w-9 h-9 rounded-xl bg-indigo-50 border border-indigo-100 text-indigo-700 font-black text-xs flex items-center justify-center shrink-0">
                                    {{ substr($st->user->name, 0, 1) }}
                                </div>
                                <div class="min-w-0">
                                    <h4 class="font-bold text-slate-900 text-xs truncate">{{ $st->user->name }}</h4>
                                    <p class="text-[10.5px] text-slate-500 truncate">{{ $st->class->name }} &bull; {{ $st->class->major->code ?? $st->class->major->name }}</p>
                                </div>
                            </div>
                            @if($st->activePkl)
                                <x-badge variant="success" size="xs">Aktif</x-badge>
                            @else
                                <x-badge variant="neutral" size="xs">Belum Plot</x-badge>
                            @endif
                        </div>

                        <div class="text-[11px] bg-slate-50 rounded-xl px-2.5 py-2 border border-slate-100 space-y-0.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-slate-400">NISN / NIS</span>
                                <span class="font-mono font-bold text-slate-700 truncate">{{ $st->nisn }} / {{ $st->nis }}</span>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-slate-400">Akun</span>
                                <span class="font-mono text-slate-600 truncate">{{ $st->user->email }}</span>
                            </div>
                            @php
                                $visiblePassword = $st->user?->getVisibleStudentPassword();
                            @endphp
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-slate-400 shrink-0">Sandi</span>
                                <div class="inline-flex items-center gap-1 min-w-0">
                                    @if($visiblePassword !== null)
                                        <code class="font-mono text-slate-700 bg-slate-100 px-1.5 py-0.5 rounded select-all truncate" data-password-value="{{ $visiblePassword }}" data-revealed="0">••••••••</code>
                                        <button type="button" onclick="toggleStudentPassword(this)" class="p-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-600 cursor-pointer" title="Lihat/Sembunyikan sandi">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                        </button>
                                        <button type="button" onclick="copyStudentPassword(this)" data-copy-value="{{ $visiblePassword }}" class="p-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-600 cursor-pointer" title="Salin sandi">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                        </button>
                                    @else
                                        <code class="font-mono text-slate-700 bg-slate-100 px-1.5 py-0.5 rounded select-all truncate" data-password-value="" data-revealed="0">••••••••</code>
                                        <button type="button" onclick="revealLegacyStudentPassword(this)" data-reveal-url="{{ route('adminsekolah.students.reveal-password', $st) }}" class="p-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-600 cursor-pointer" title="Periksa &amp; lihat sandi">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                        </button>
                                        <button type="button" onclick="copyStudentPassword(this)" data-copy-value="" class="hidden p-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-600 cursor-pointer" title="Salin sandi">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                        </button>
                                    @endif
                                </div>
                            </div>
                            @if($st->activePkl)
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-slate-400 shrink-0">DU/DI</span>
                                    <span class="font-bold text-emerald-700 truncate">{{ $st->activePkl->company->name }}</span>
                                </div>
                            @endif
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5 pt-1 border-t border-slate-100">
                        <button type="button"
                                onclick="openEditStudentModal({{ json_encode([
                                    'id' => $st->id,
                                    'name' => $st->user->name,
                                    'email' => $st->user->email,
                                    'nis' => $st->nis,
                                    'nisn' => $st->nisn,
                                    'class_id' => $st->class_id,
                                    'gender' => $st->user->profile->gender ?? 'L',
                                    'phone' => $st->user->profile->phone ?? '',
                                    'update_url' => route('adminsekolah.students.update', $st),
                                ]) }})"
                                class="flex-1 py-1.5 px-2.5 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-700 text-[11px] font-bold border border-slate-200 cursor-pointer text-center">
                            Edit
                        </button>
                        <button type="button"
                                onclick="openResetPasswordModal({{ json_encode([
                                    'name' => $st->user->name,
                                    'email' => $st->user->email,
                                    'reset_url' => route('adminsekolah.students.reset-password', $st),
                                    'skip_prompt' => (bool) $st->user->skip_default_password_prompt,
                                ]) }})"
                                class="py-1.5 px-2.5 rounded-lg bg-orange-50 hover:bg-orange-100 text-orange-800 text-[11px] font-bold border border-orange-200 cursor-pointer">
                            Reset Sandi
                        </button>
                        <form action="{{ route('impersonate.start', $st->user) }}" method="POST" class="inline" onsubmit="return confirm('Masuk sebagai {{ $st->user->name }} (Mode Impersonasi)?')">
                            @csrf
                            <button type="submit" class="py-1.5 px-2.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 text-[11px] font-bold border border-amber-200 cursor-pointer">
                                Login As
                            </button>
                        </form>
                        @if($st->parent_monitoring_url)
                            <a href="{{ $st->parent_monitoring_url }}" target="_blank" class="py-1.5 px-2.5 rounded-lg bg-indigo-50 text-indigo-700 text-[11px] font-bold border border-indigo-200">
                                Ortu
                            </a>
                        @endif
                        @if(!$st->activePkl)
                            <form action="{{ route('adminsekolah.students.destroy', $st) }}" method="POST" class="inline" onsubmit="return confirm('Apakah Anda yakin ingin menghapus data siswa {{ $st->user->name }}?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="py-1.5 px-2.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-bold border border-rose-200 cursor-pointer">
                                    Hapus
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @empty
                <div class="col-span-full py-8">
                    <x-empty-state 
                        title="Belum Ada Siswa Terdaftar" 
                        description="Tambahkan data siswa secara manual atau impor sekaligus via file Excel/CSV."
                        actionLabel="+ Tambah Siswa Sekarang"
                        actionClick="document.getElementById('modal-add-student').classList.remove('hidden')"
                    />
                </div>
            @endforelse
        </div>

        <div class="admin-desktop-only overflow-x-auto custom-scrollbar">
            <table class="w-full text-left text-xs min-w-[940px]" id="students-table">
                <thead class="bg-slate-50/80 text-slate-500 border-b border-slate-200/80 font-extrabold uppercase text-[10px] tracking-wider">
                    <tr>
                        <th class="py-3.5 px-6 min-w-[210px]">Identitas Siswa</th>
                        <th class="py-3.5 px-4 min-w-[120px]">NISN / NIS</th>
                        <th class="py-3.5 px-4 min-w-[140px]">Kelas & Jurusan</th>
                        <th class="py-3.5 px-4 min-w-[160px]">Akun Login</th>
                        <th class="py-3.5 px-6 min-w-[140px]">Status Plotting PKL</th>
                        <th class="py-3.5 px-4 text-right table-sticky-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700 font-medium" id="students-tbody">
                    @forelse($students as $st)
                        <tr class="hover:bg-slate-50/70 transition-colors student-row group">
                            <td class="py-3.5 px-6 min-w-[210px]">
                                <div class="flex items-center space-x-3.5">
                                    <div class="w-9 h-9 rounded-2xl bg-indigo-50 border border-indigo-100 text-indigo-700 font-black text-xs flex items-center justify-center shrink-0 shadow-xs shadow-indigo-600/10">
                                        {{ substr($st->user->name, 0, 1) }}
                                    </div>
                                    <div class="min-w-0">
                                        <span class="font-bold text-slate-900 block truncate text-sm student-name" title="{{ $st->user->name }}">{{ $st->user->name }}</span>
                                        <span class="text-[11px] text-slate-400 font-medium">
                                            {{ ($st->user->profile?->gender ?? 'L') === 'L' ? 'Laki-Laki' : 'Perempuan' }} 
                                            @if($st->user->profile?->phone) &bull; {{ $st->user->profile->phone }} @endif
                                        </span>
                                    </div>
                                </div>
                            </td>
                            <td class="py-3.5 px-4 min-w-[120px]">
                                <span class="font-bold text-slate-800 font-mono block student-nisn">{{ $st->nisn }}</span>
                                <span class="text-[10px] text-slate-400 font-mono block">NIS: {{ $st->nis }}</span>
                            </td>
                            <td class="py-3.5 px-4 min-w-[140px]">
                                <span class="font-bold text-slate-900 block student-class">{{ $st->class->name }}</span>
                                <span class="text-[11px] text-slate-500 font-medium block truncate" title="{{ $st->class->major->name }}">{{ $st->class->major->name }}</span>
                            </td>
                            <td class="py-3.5 px-4 font-mono text-[11px] text-slate-600 min-w-[190px]">
                                <span class="block truncate" title="{{ $st->user->email }}">{{ $st->user->email }}</span>
                                @php
                                    $visiblePassword = $st->user?->getVisibleStudentPassword();
                                @endphp
                                <div class="mt-1 flex items-center gap-1.5 font-sans">
                                    @if($visiblePassword !== null)
                                        <code class="font-mono text-[11px] text-slate-700 bg-slate-100 border border-slate-200/80 px-1.5 py-0.5 rounded select-all" data-password-value="{{ $visiblePassword }}" data-revealed="0">••••••••</code>
                                        <button type="button" onclick="toggleStudentPassword(this)" class="p-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-600 transition-colors cursor-pointer" title="Lihat/Sembunyikan sandi">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                        </button>
                                        <button type="button" onclick="copyStudentPassword(this)" data-copy-value="{{ $visiblePassword }}" class="p-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-600 transition-colors cursor-pointer" title="Salin sandi">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                        </button>
                                    @else
                                        <code class="font-mono text-[11px] text-slate-700 bg-slate-100 border border-slate-200/80 px-1.5 py-0.5 rounded select-all" data-password-value="" data-revealed="0">••••••••</code>
                                        <button type="button" onclick="revealLegacyStudentPassword(this)" data-reveal-url="{{ route('adminsekolah.students.reveal-password', $st) }}" class="p-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-600 transition-colors cursor-pointer" title="Periksa &amp; lihat sandi">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                        </button>
                                        <button type="button" onclick="copyStudentPassword(this)" data-copy-value="" class="hidden p-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-600 transition-colors cursor-pointer" title="Salin sandi">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                        </button>
                                    @endif
                                </div>
                            </td>
                            <td class="py-3.5 px-6 min-w-[140px]">
                                @if($st->activePkl)
                                    <div class="flex flex-col items-start gap-1">
                                        <x-badge variant="success" size="xs">
                                            {{ $st->activePkl->company->name }}
                                        </x-badge>
                                        <span class="text-[10px] text-slate-400 font-medium">
                                            Penempatan Aktif
                                        </span>
                                    </div>
                                @else
                                    <x-badge variant="neutral" size="xs">
                                        Belum Diplot
                                    </x-badge>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-right whitespace-nowrap space-x-1.5 table-sticky-right">
                                @if($st->parent_monitoring_url)
                                    <a href="{{ $st->parent_monitoring_url }}" target="_blank" class="px-2.5 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-[11px] font-bold border border-indigo-200 transition-colors inline-flex items-center gap-1 cursor-pointer" title="Lihat Portal Monitoring Orang Tua (Tanpa Login)">
                                        <svg class="w-3 h-3 stroke-[2.5]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                        <span>Link Ortu</span>
                                    </a>
                                @endif
                                <button type="button" 
                                        onclick="openEditStudentModal({{ json_encode([
                                            'id' => $st->id,
                                            'name' => $st->user->name,
                                            'email' => $st->user->email,
                                            'nis' => $st->nis,
                                            'nisn' => $st->nisn,
                                            'class_id' => $st->class_id,
                                            'gender' => $st->user->profile->gender ?? 'L',
                                            'phone' => $st->user->profile->phone ?? '',
                                            'update_url' => route('adminsekolah.students.update', $st),
                                        ]) }})"
                                        class="px-2.5 py-1 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-700 text-[11px] font-bold border border-slate-200 transition-colors cursor-pointer inline-flex items-center gap-1"
                                        title="Ubah data identitas siswa">
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                    <span>Edit</span>
                                </button>
                                <button type="button"
                                        onclick="openResetPasswordModal({{ json_encode([
                                            'name' => $st->user->name,
                                            'email' => $st->user->email,
                                            'reset_url' => route('adminsekolah.students.reset-password', $st),
                                            'skip_prompt' => (bool) $st->user->skip_default_password_prompt,
                                        ]) }})"
                                        class="px-2.5 py-1 rounded-lg bg-orange-50 hover:bg-orange-100 text-orange-800 text-[11px] font-bold border border-orange-200 transition-colors cursor-pointer inline-flex items-center gap-1"
                                        title="Reset kata sandi akun siswa ini">
                                    <svg class="w-3 h-3 text-orange-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/></svg>
                                    <span>Reset Sandi</span>
                                </button>
                                <form action="{{ route('impersonate.start', $st->user) }}" method="POST" class="inline" onsubmit="return confirm('Masuk sebagai {{ $st->user->name }} (Mode Impersonasi)?')">
                                    @csrf
                                    <button type="submit" class="px-2.5 py-1 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 text-[11px] font-bold border border-amber-200 transition-colors cursor-pointer" title="Masuk sebagai siswa ini untuk inspeksi sistem">
                                        Login As
                                    </button>
                                </form>
                                @if(!$st->activePkl)
                                    <form action="{{ route('adminsekolah.students.destroy', $st) }}" method="POST" class="inline" onsubmit="return confirm('Apakah Anda yakin ingin menghapus data siswa {{ $st->user->name }}?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-bold border border-rose-200 transition-colors cursor-pointer" title="Hapus akun dan profil siswa">
                                            Hapus
                                        </button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-12">
                                <x-empty-state 
                                    title="Belum Ada Siswa Terdaftar" 
                                    description="Tambahkan data siswa secara manual atau impor sekaligus via file Excel/CSV."
                                    actionLabel="+ Tambah Siswa Sekarang"
                                    actionClick="document.getElementById('modal-add-student').classList.remove('hidden')"
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($students->hasPages())
            <div class="p-4 border-t border-slate-100 bg-slate-50/50">
                {{ $students->links() }}
            </div>
        @endif
    </x-card>

</div>

<!-- Modal Add Student -->
<div id="modal-add-student" onclick="if(event.target === this) this.classList.add('hidden')" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white w-full max-w-lg rounded-3xl p-4 sm:p-6 shadow-2xl border border-slate-100 max-h-[92dvh] overflow-y-auto animate-in fade-in duration-150">
        <div class="flex items-center justify-between pb-3 mb-4 border-b border-slate-100">
            <div>
                <h3 class="text-base font-extrabold text-slate-900 tracking-tight">Tambah Siswa Baru</h3>
                <p class="text-xs text-slate-500 font-medium">Buat akun siswa dan masukkan data pokok</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-add-student').classList.add('hidden')" class="p-1.5 text-slate-400 hover:text-slate-600 rounded-xl hover:bg-slate-100 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <form action="{{ route('adminsekolah.students.store') }}" method="POST" class="space-y-3.5">
            @csrf
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Rombel / Kelas</label>
                <select name="class_id" required 
                        class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-medium text-slate-900">
                    @foreach($classes as $c)
                        <option value="{{ $c->id }}">{{ $c->name }} ({{ $c->major->name }})</option>
                    @endforeach
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">NISN (10 Digit)</label>
                    <input type="text" name="nisn" required placeholder="0061234567" 
                           class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-mono text-slate-900">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">NIS</label>
                    <input type="text" name="nis" required placeholder="202401" 
                           class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-mono text-slate-900">
                </div>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Nama Lengkap Siswa</label>
                <input type="text" name="name" required placeholder="Nama Siswa Lengkap" 
                       class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-medium text-slate-900">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Jenis Kelamin</label>
                    <select name="gender" 
                            class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-medium text-slate-900">
                        <option value="L">Laki-Laki (L)</option>
                        <option value="P">Perempuan (P)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Nomor Telepon / WhatsApp</label>
                    <input type="text" name="phone" placeholder="08123456789" 
                           class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-medium text-slate-900">
                </div>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Alamat Email (Username Login)</label>
                <input type="email" name="email" required placeholder="siswa@smk.sch.id" 
                       class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-medium text-slate-900">
                <span class="text-[11px] text-slate-400 block mt-1 font-medium">Kata sandi default awal: <code class="text-slate-700 font-mono font-bold">password</code></span>
            </div>
            <div class="flex items-center justify-end space-x-2.5 pt-3 border-t border-slate-100">
                <x-button type="button" variant="secondary" size="md" onclick="document.getElementById('modal-add-student').classList.add('hidden')">
                    Batal
                </x-button>
                <x-button type="submit" variant="primary" size="md">
                    Simpan Siswa
                </x-button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Import Students -->
<div id="modal-import-student" onclick="if(event.target === this) this.classList.add('hidden')" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white w-full max-w-lg rounded-3xl p-4 sm:p-6 shadow-2xl border border-slate-100 max-h-[92dvh] overflow-y-auto animate-in fade-in duration-150">
        <div class="flex items-center justify-between pb-3 mb-4 border-b border-slate-100">
            <div>
                <h3 class="text-base font-extrabold text-slate-900 tracking-tight">Impor Siswa Massal</h3>
                <p class="text-xs text-slate-500 font-medium">Unggah file format .csv atau .xlsx</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-import-student').classList.add('hidden')" class="p-1.5 text-slate-400 hover:text-slate-600 rounded-xl hover:bg-slate-100 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <form action="{{ route('adminsekolah.students.import') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Target Rombel Kelas</label>
                <select name="class_id" required 
                        class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-medium text-slate-900">
                    @foreach($classes as $c)
                        <option value="{{ $c->id }}">{{ $c->name }} ({{ $c->major->name }})</option>
                    @endforeach
                </select>
            </div>

            <div class="p-4 rounded-2xl bg-indigo-50/60 border border-indigo-100 text-slate-700 text-xs space-y-1.5">
                <p class="font-bold text-indigo-950 flex items-center gap-1.5">
                    <svg class="w-4 h-4 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    Format Urutan Kolom Spreadsheet:
                </p>
                <p class="font-mono text-[11px] text-indigo-900 bg-white/80 p-2 rounded-lg border border-indigo-100">
                    Kolom 1: NIS | Kolom 2: NISN | Kolom 3: Nama | Kolom 4: Email | Kolom 5: Gender (L/P)
                </p>
                <p class="text-[11px] text-slate-500 leading-relaxed">
                    Sistem otomatis mendeteksi baris header dan memproses baris valid secara terpisah jika terdapat baris duplikat.
                </p>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Pilih File Spreadsheet (.csv, .xlsx)</label>
                <input type="file" name="file" required accept=".csv,.xlsx,.txt" 
                       class="w-full text-xs text-slate-600 file:mr-3 file:py-2.5 file:px-4 file:rounded-xl file:border-0 file:bg-indigo-50 file:text-indigo-700 file:font-bold hover:file:bg-indigo-100 file:transition-colors cursor-pointer border border-slate-200 rounded-2xl p-2 bg-slate-50/50">
            </div>

            <div class="flex items-center justify-end space-x-2.5 pt-3 border-t border-slate-100">
                <x-button type="button" variant="secondary" size="md" onclick="document.getElementById('modal-import-student').classList.add('hidden')">
                    Batal
                </x-button>
                <x-button type="submit" variant="primary" size="md">
                    Mulai Impor Siswa
                </x-button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Student -->
<div id="modal-edit-student" onclick="if(event.target === this) this.classList.add('hidden')" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white w-full max-w-lg rounded-3xl p-4 sm:p-6 shadow-2xl border border-slate-100 max-h-[92dvh] overflow-y-auto animate-in fade-in duration-150">
        <div class="flex items-center justify-between pb-3 mb-4 border-b border-slate-100">
            <div>
                <h3 class="text-base font-extrabold text-slate-900 tracking-tight">Edit Data Siswa</h3>
                <p class="text-xs text-slate-500 mt-0.5">Perbarui biodata siswa dan rombongan belajar</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-edit-student').classList.add('hidden')" class="p-1 rounded-xl text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form id="edit-student-form" method="POST" class="space-y-4">
            @csrf
            @method('PUT')

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Nama Lengkap Siswa</label>
                <input type="text" id="edit-student-name" name="name" required 
                       class="w-full text-xs font-semibold px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 text-slate-800">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">NIS (Sekolah)</label>
                    <input type="text" id="edit-student-nis" name="nis" required 
                           class="w-full text-xs font-mono font-semibold px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 text-slate-800">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">NISN (Nasional)</label>
                    <input type="text" id="edit-student-nisn" name="nisn" required 
                           class="w-full text-xs font-mono font-semibold px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 text-slate-800">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Rombongan Belajar (Kelas)</label>
                <select id="edit-student-class-id" name="class_id" required 
                        class="w-full text-xs font-semibold px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 text-slate-800">
                    @foreach($classes as $c)
                        <option value="{{ $c->id }}">{{ $c->name }} ({{ $c->major->name }})</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Alamat Email (Akun Login)</label>
                <input type="email" id="edit-student-email" name="email" required 
                       class="w-full text-xs font-mono font-semibold px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 text-slate-800">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Jenis Kelamin</label>
                    <select id="edit-student-gender" name="gender" required 
                            class="w-full text-xs font-semibold px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 text-slate-800">
                        <option value="L">Laki-Laki</option>
                        <option value="P">Perempuan</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Nomor WhatsApp / HP</label>
                    <input type="text" id="edit-student-phone" name="phone" placeholder="08..." 
                           class="w-full text-xs font-mono font-semibold px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 text-slate-800">
                </div>
            </div>

            <div class="flex items-center justify-end space-x-2.5 pt-3 border-t border-slate-100">
                <x-button type="button" variant="secondary" size="md" onclick="document.getElementById('modal-edit-student').classList.add('hidden')">
                    Batal
                </x-button>
                <x-button type="submit" variant="primary" size="md">
                    Simpan Perubahan
                </x-button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Reset Sandi Siswa -->
<div id="modal-reset-student-password" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl w-full max-w-md shadow-2xl border border-slate-100 overflow-hidden">
        <div class="p-5 sm:p-6 border-b border-slate-100 flex items-center justify-between bg-slate-50/70">
            <div>
                <h3 class="font-bold text-slate-900 text-base">Reset Kata Sandi Siswa</h3>
                <p id="reset-student-info" class="text-[11px] text-slate-500 mt-0.5 font-medium"></p>
            </div>
            <button type="button" onclick="document.getElementById('modal-reset-student-password').classList.add('hidden')" class="text-slate-400 hover:text-slate-600 p-1.5 rounded-lg hover:bg-slate-200/50 cursor-pointer">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <form id="reset-student-password-form" method="POST" class="p-5 sm:p-6 space-y-4">
            @csrf
            <div>
                <label for="reset-new-password-input" class="block text-xs font-bold text-slate-700 mb-1.5">Kata Sandi Baru Sementara</label>
                <input type="text" name="new_password" id="reset-new-password-input" minlength="8" maxlength="100"
                       placeholder="Kosongkan untuk dibuatkan otomatis (acak)"
                       class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-mono text-slate-900">
                <div class="flex flex-wrap items-center justify-between gap-2 mt-2">
                    <span class="text-[11px] text-slate-400 font-medium">Minimal 8 karakter, atau kosongkan untuk acak.</span>
                    <button type="button" onclick="fillDefaultResetPassword()" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold border border-slate-200 cursor-pointer">
                        Pakai Sandi Default (password)
                    </button>
                </div>
            </div>
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <label for="reset-require-password-change" class="block text-xs font-bold text-slate-800 cursor-pointer">
                        Wajibkan siswa ganti password saat login
                    </label>
                    <span id="reset-require-hint" class="block text-[11px] text-slate-500 mt-0.5 leading-snug">
                        Jika nonaktif, siswa langsung masuk tanpa muncul popup wajib ganti password.
                    </span>
                </div>
                <label class="relative inline-flex items-center cursor-pointer shrink-0 mt-0.5">
                    <input type="hidden" name="require_password_change" value="0">
                    <input type="checkbox" name="require_password_change" id="reset-require-password-change" value="1" checked class="sr-only peer" onchange="updateResetRequireHint(this)">
                    <div class="w-10 h-5 bg-slate-300 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-indigo-600"></div>
                </label>
            </div>
            <div class="flex items-center justify-end space-x-2.5 pt-3 border-t border-slate-100">
                <x-button type="button" variant="secondary" size="md" onclick="document.getElementById('modal-reset-student-password').classList.add('hidden')">
                    Batal
                </x-button>
                <x-button type="submit" variant="primary" size="md">
                    Reset Sandi Sekarang
                </x-button>
            </div>
        </form>
    </div>
</div>

@if(is_array(session('temporary_credential')))
    @php
        $resetCred = session('temporary_credential');
        $resetEmail = $resetCred['email'] ?? '-';
        $resetPassword = $resetCred['password'] ?? '';
        $resetContext = $resetCred['context'] ?? 'Siswa';
        $resetRequireChange = (bool) ($resetCred['require_password_change'] ?? true);
    @endphp
    <!-- Popup Hasil Reset Sandi (Siap Salin Email & Password) -->
    <div id="modal-reset-credential-popup" class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
        <div class="bg-white rounded-3xl w-full max-w-md shadow-2xl border border-slate-100 overflow-hidden">
            <div class="p-5 sm:p-6 border-b border-slate-100 flex items-center justify-between bg-emerald-50/70">
                <div class="flex items-center gap-2.5">
                    <span class="w-8 h-8 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                    </span>
                    <div>
                        <h3 class="font-bold text-slate-900 text-base">Kata Sandi Berhasil Direset</h3>
                        <p class="text-[11px] text-slate-600 font-medium">{{ $resetContext }}</p>
                    </div>
                </div>
                <button type="button" onclick="document.getElementById('modal-reset-credential-popup').remove()" class="text-slate-400 hover:text-slate-600 p-1.5 rounded-lg hover:bg-slate-200/50 cursor-pointer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="p-5 sm:p-6 space-y-3 text-xs">
                <div class="p-3 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400">Email Login</span>
                            <code id="popup-reset-email" class="font-mono font-bold text-slate-900 text-xs sm:text-sm break-all select-all">{{ $resetEmail }}</code>
                        </div>
                        <button type="button" onclick="copyResetCredentialText('{{ addslashes($resetEmail) }}', this)" class="px-2.5 py-1.5 rounded-lg bg-white hover:bg-slate-100 text-slate-700 text-[11px] font-bold border border-slate-200 shrink-0 cursor-pointer">
                            Salin
                        </button>
                    </div>
                    <div class="border-t border-slate-200/70 pt-2.5 flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400">Password Baru</span>
                            <code id="popup-reset-password" class="font-mono font-bold text-indigo-700 text-xs sm:text-sm break-all select-all">{{ $resetPassword }}</code>
                        </div>
                        <button type="button" onclick="copyResetCredentialText('{{ addslashes($resetPassword) }}', this)" class="px-2.5 py-1.5 rounded-lg bg-white hover:bg-slate-100 text-slate-700 text-[11px] font-bold border border-slate-200 shrink-0 cursor-pointer">
                            Salin
                        </button>
                    </div>
                </div>
                <p class="text-[11px] text-slate-500 leading-relaxed">
                    @if($resetRequireChange)
                        Bagikan kredensial di atas kepada siswa. Siswa wajib mengganti kata sandi saat login berikutnya.
                    @else
                        Bagikan kredensial di atas kepada siswa. Siswa dapat langsung login tanpa wajib mengganti kata sandi.
                    @endif
                </p>
                <div class="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button"
                            onclick="copyResetCredentialText('Email: {{ addslashes($resetEmail) }}\nPassword: {{ addslashes($resetPassword) }}', this)"
                            class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-xs cursor-pointer inline-flex items-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                        <span>Salin Email &amp; Password</span>
                    </button>
                    <x-button type="button" variant="secondary" size="md" onclick="document.getElementById('modal-reset-credential-popup').remove()">
                        Tutup
                    </x-button>
                </div>
            </div>
        </div>
    </div>
@endif

@push('scripts')
<script>
    function onStudentMajorFilterChange(selectEl) {
        if (window.filterSelectOptionsByMajor) {
            window.filterSelectOptionsByMajor(document.getElementById('student-filter-company'), selectEl.value, 'all');
        }
        selectEl.form.submit();
    }

    function openEditStudentModal(data) {
        document.getElementById('edit-student-form').action = data.update_url;
        document.getElementById('edit-student-name').value = data.name;
        document.getElementById('edit-student-email').value = data.email;
        document.getElementById('edit-student-nis').value = data.nis;
        document.getElementById('edit-student-nisn').value = data.nisn;
        document.getElementById('edit-student-class-id').value = data.class_id;
        document.getElementById('edit-student-gender').value = data.gender;
        document.getElementById('edit-student-phone').value = data.phone || '';
        document.getElementById('modal-edit-student').classList.remove('hidden');
    }

    async function revealLegacyStudentPassword(btn) {
        const container = btn.parentElement;
        const codeEl = container ? container.querySelector('[data-password-value]') : null;
        const copyBtn = container ? container.querySelector('[data-copy-value]') : null;
        const url = btn.getAttribute('data-reveal-url');
        if (!container || !codeEl || !url) return;

        btn.disabled = true;
        codeEl.textContent = 'Memeriksa...';

        try {
            const res = await fetch(url, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            const data = await res.json();

            if (data && data.found && data.password) {
                codeEl.setAttribute('data-password-value', data.password);
                codeEl.setAttribute('data-revealed', '1');
                codeEl.textContent = data.password;
                btn.onclick = function () { toggleStudentPassword(btn); };
                btn.setAttribute('title', 'Sembunyikan sandi');
                btn.disabled = false;
                if (copyBtn) {
                    copyBtn.setAttribute('data-copy-value', data.password);
                    copyBtn.classList.remove('hidden');
                }
            } else {
                container.innerHTML = `<span class="text-[10px] font-semibold text-amber-700 bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded" title="Sandi diubah siswa sebelum fitur ini aktif. Gunakan Reset Sandi untuk mengatur ulang.">${(data && data.label) || 'Sudah diubah (Reset untuk lihat)'}</span>`;
            }
        } catch (e) {
            codeEl.textContent = '••••••••';
            btn.disabled = false;
        }
    }

    function toggleStudentPassword(btn) {
        const container = btn.parentElement;
        const codeEl = container ? container.querySelector('[data-password-value]') : null;
        if (!codeEl) return;

        const isRevealed = codeEl.getAttribute('data-revealed') === '1';
        if (isRevealed) {
            codeEl.textContent = '••••••••';
            codeEl.setAttribute('data-revealed', '0');
            btn.setAttribute('title', 'Lihat sandi');
        } else {
            codeEl.textContent = codeEl.getAttribute('data-password-value') || '';
            codeEl.setAttribute('data-revealed', '1');
            btn.setAttribute('title', 'Sembunyikan sandi');
        }
    }

    function copyStudentPassword(btn) {
        const value = btn.getAttribute('data-copy-value') || '';
        if (!value) return;

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(value).then(() => {
                btn.classList.add('bg-emerald-100', 'text-emerald-700');
                setTimeout(() => btn.classList.remove('bg-emerald-100', 'text-emerald-700'), 1200);
            });
        }
    }

    function updateResetRequireHint(checkbox) {
        const hint = document.getElementById('reset-require-hint');
        if (!hint || !checkbox) return;
        if (checkbox.checked) {
            hint.textContent = 'Aktif: siswa wajib mengganti password pada login berikutnya.';
        } else {
            hint.textContent = 'Nonaktif: siswa dapat langsung masuk tanpa popup wajib ganti password.';
        }
    }

    function openResetPasswordModal(data) {
        const form = document.getElementById('reset-student-password-form');
        const info = document.getElementById('reset-student-info');
        const input = document.getElementById('reset-new-password-input');
        const toggle = document.getElementById('reset-require-password-change');
        if (form) form.action = data.reset_url;
        if (info) info.textContent = `${data.name} (${data.email})`;
        if (input) input.value = '';
        if (toggle) {
            toggle.checked = !Boolean(data.skip_prompt);
            updateResetRequireHint(toggle);
        }
        document.getElementById('modal-reset-student-password').classList.remove('hidden');
        if (input) input.focus();
    }

    function fillDefaultResetPassword() {
        const input = document.getElementById('reset-new-password-input');
        if (input) {
            input.value = 'password';
            input.focus();
        }
    }

    function copyResetCredentialText(text, btn) {
        if (!text || !navigator.clipboard || !navigator.clipboard.writeText) return;
        navigator.clipboard.writeText(text).then(() => {
            const label = btn.querySelector('span') || btn;
            const prev = label.textContent;
            label.textContent = 'Tersalin!';
            setTimeout(() => { label.textContent = prev; }, 1400);
        });
    }
</script>
@endpush
@endsection
