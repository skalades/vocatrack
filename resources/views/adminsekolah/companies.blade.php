@extends('layouts.app')

@section('page_title', 'Master Mitra DU/DI & Geofencing GPS')
@section('page_subtitle', 'Pengaturan lokasi kantor perusahaan rekanan dan aturan geofencing presensi')

@section('content')
<div class="w-full space-y-6">

    <!-- Enterprise Hero Banner -->
    <x-page-header 
        title="Dunia Usaha & Dunia Industri (DU/DI)" 
        subtitle="Daftar perusahaan tempat siswa melaksanakan praktik kerja lapangan, koordinat presensi GPS, dan mentor industri."
        badge="MANAJEMEN SEKOLAH"
    >
        <x-button type="button" variant="primary" size="sm" onclick="openAddCompanyModal()">
            <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
            <span>+ Tambah Mitra DU/DI</span>
        </x-button>
    </x-page-header>

    @php
        $totalGpsActive = $companies->where('gps_enabled', true)->count();
        $totalActiveStudents = $companies->sum(fn($c) => $c->studentPkls->count());
        $crossMajorCount = $companies->filter(fn($c) => $c->majors->isEmpty())->count();
    @endphp

    <!-- Top KPI Metrics -->
    <div class="admin-kpi-grid grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4">
        <x-stat-card 
            title="Total Mitra Perusahaan" 
            :value="$companies->total()" 
            subtitle="Perusahaan rekanan DU/DI"
            color="indigo"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card 
            title="Geofencing GPS Aktif" 
            :value="$totalGpsActive . ' DU/DI'" 
            subtitle="Validasi radius presensi aktif"
            color="emerald"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card 
            title="Siswa Ditempatkan" 
            :value="$totalActiveStudents . ' Siswa'" 
            subtitle="Siswa magang aktif di DU/DI"
            color="blue"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card 
            title="Mitra Lintas Jurusan" 
            :value="$crossMajorCount . ' Industri'" 
            subtitle="Terbuka untuk semua jurusan"
            color="amber"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
            </x-slot:icon>
        </x-stat-card>
    </div>

    <!-- Filters & Search Toolbar -->
    @php
        $companyFilterCount = (request()->filled('major') && request('major') !== 'all') ? 1 : 0;
    @endphp
    <x-card noPadding class="p-3 sm:p-4 bg-white border border-slate-200/80">
        <form method="GET" action="{{ route('adminsekolah.companies') }}" class="space-y-2.5">
            <div class="flex items-center gap-2">
                <div class="relative flex-1 min-w-0">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </div>
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari DU/DI, PIC, alamat, siswa..." 
                           class="w-full text-xs font-semibold pl-9 pr-3 py-2.5 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600">
                </div>
                <button type="submit" class="px-3.5 py-2.5 rounded-xl bg-[#0B2B25] hover:bg-[#071E1A] text-[#C6F26B] text-xs font-extrabold transition-colors shadow-xs cursor-pointer shrink-0">
                    Cari
                </button>
                <button type="button"
                        onclick="document.getElementById('company-filter-advanced').classList.toggle('is-open')"
                        class="admin-mobile-flex items-center gap-1 px-2.5 py-2.5 rounded-xl border text-xs font-bold shrink-0 cursor-pointer {{ $companyFilterCount > 0 ? 'bg-[#0B2B25] text-[#C6F26B] border-[#0B2B25]' : 'bg-slate-50 text-slate-700 border-slate-200' }}"
                        title="Filter Jurusan">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
                </button>
            </div>

            <div id="company-filter-advanced" class="admin-filter-panel grid-cols-1 sm:grid-cols-12 gap-2.5 items-center pt-1 lg:pt-0">
                <div class="sm:col-span-9 lg:col-span-10">
                    <select name="major" onchange="this.form.submit()" 
                            class="w-full text-xs font-semibold px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600">
                        <option value="all" {{ ($selectedMajor ?? 'all') === 'all' ? 'selected' : '' }}>Semua Jurusan / Filter Kejuruan</option>
                        <option value="lintas" {{ ($selectedMajor ?? '') === 'lintas' ? 'selected' : '' }}>-- Umum / Lintas Jurusan Saja --</option>
                        @foreach($majors as $m)
                            <option value="{{ $m->id }}" {{ ($selectedMajor ?? '') == $m->id ? 'selected' : '' }}>
                                {{ $m->code }} - {{ $m->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-3 lg:col-span-2 flex items-center space-x-2">
                    <button type="submit" class="w-full text-xs font-bold py-2.5 px-3 rounded-xl bg-indigo-50 text-indigo-700 hover:bg-indigo-100 border border-indigo-200 transition-colors cursor-pointer">
                        Filter
                    </button>
                    @if(request()->filled('search') || (request()->filled('major') && request('major') !== 'all'))
                        <a href="{{ route('adminsekolah.companies') }}" class="p-2.5 rounded-xl text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition-colors shrink-0" title="Reset filter">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </a>
                    @endif
                </div>
            </div>
        </form>
    </x-card>

    @php
        $buildCompanyModalData = fn ($cp) => [
            'id' => $cp->id,
            'name' => $cp->name,
            'address' => $cp->address,
            'contact_person' => $cp->contact_person,
            'phone' => $cp->phone,
            'work_days' => $cp->work_days,
            'custom_work_days' => $cp->custom_work_days ?? [],
            'override_hours' => (bool) $cp->override_hours,
            'custom_work_hours' => $cp->custom_work_hours ?? [],
            'default_start_date' => $cp->default_start_date ? $cp->default_start_date->format('Y-m-d') : null,
            'default_end_date' => $cp->default_end_date ? $cp->default_end_date->format('Y-m-d') : null,
            'requires_industry_approval' => (bool) $cp->requires_industry_approval,
            'is_pkl_started' => (bool) $cp->is_pkl_started,
            'gps_enabled' => (bool) $cp->gps_enabled,
            'latitude' => $cp->latitude,
            'longitude' => $cp->longitude,
            'radius_meters' => $cp->radius_meters,
            'major_ids' => $cp->majors->pluck('id')->toArray(),
            'major_codes' => $cp->majors->pluck('code')->toArray(),
            'update_url' => route('adminsekolah.companies.update', $cp),
            'store_supervisor_url' => route('adminsekolah.companies.supervisors.store', $cp),
            'batch_reassign_url' => route('adminsekolah.companies.reassign-batch', $cp),
            'students' => $cp->studentPkls->map(fn($sp) => [
                'id' => $sp->id,
                'company_id' => $sp->company_id,
                'name' => $sp->student->user->name ?? '-',
                'nisn' => $sp->student->nisn ?? '-',
                'nis' => $sp->student->nis ?? '-',
                'class' => $sp->student->class->name ?? '-',
                'major' => $sp->student->class->major->code ?? '-',
                'major_id' => $sp->student->class->major_id ?? null,
                'teacher_id' => $sp->teacher_id,
                'teacher_name' => $sp->teacher->user->name ?? 'Belum Ditugaskan',
                'supervisor_id' => $sp->supervisor_id,
                'supervisor_name' => $sp->supervisor->user->name ?? 'Belum Ditentukan',
                'start_date' => $sp->start_date ? $sp->start_date->format('Y-m-d') : ($sp->effective_start_date ? $sp->effective_start_date->format('Y-m-d') : ''),
                'end_date' => $sp->end_date ? $sp->end_date->format('Y-m-d') : ($sp->effective_end_date ? $sp->effective_end_date->format('Y-m-d') : ''),
                'date_range_label' => ($sp->effective_start_date ? $sp->effective_start_date->format('d M Y') : '-') . ' – ' . ($sp->effective_end_date ? $sp->effective_end_date->format('d M Y') : '-'),
                'computed_status' => $sp->computed_status,
                'status' => $sp->computed_status_label,
                'can_transfer' => !in_array($sp->status, ['withdrawn', 'canceled'], true) && $sp->assessment === null,
                'reassign_url' => route('adminsekolah.plotting.reassign', $sp),
                'transfer_url' => route('adminsekolah.plotting.transfer', $sp),
                'unplot_url' => route('adminsekolah.plotting.destroy', $sp),
            ])->values()->toArray(),
            'supervisors' => $cp->supervisors->map(fn($sup) => [
                'id' => $sup->id,
                'name' => $sup->user->name ?? '-',
                'email' => $sup->user->email ?? '-',
                'phone' => $sup->user->profile->phone ?? '',
                'position' => $sup->position ?? 'Mentor Lapangan DU/DI',
                'student_count' => $cp->studentPkls->where('supervisor_id', $sup->id)->count(),
                'has_students' => $cp->studentPkls->where('supervisor_id', $sup->id)->isNotEmpty(),
                'update_url' => route('adminsekolah.companies.supervisors.update', [$cp, $sup]),
                'destroy_url' => route('adminsekolah.companies.supervisors.destroy', [$cp, $sup]),
            ])->values()->toArray(),
            'teachers' => $cp->studentPkls->pluck('teacher')->filter()->unique('id')->map(fn($tc) => [
                'id' => $tc->id,
                'name' => $tc->user->name ?? '-',
                'email' => $tc->user->email ?? '-',
                'nip' => $tc->nip ?? '-',
                'phone' => $tc->user->profile->phone ?? '-',
                'student_count' => $cp->studentPkls->where('teacher_id', $tc->id)->count(),
            ])->values()->toArray(),
        ];

        $companyModalMap = [];
        foreach ($companies as $cp) {
            $companyModalMap[$cp->id] = $buildCompanyModalData($cp);
        }
        if (isset($reopenCompany) && $reopenCompany && !isset($companyModalMap[$reopenCompany->id])) {
            $companyModalMap[$reopenCompany->id] = $buildCompanyModalData($reopenCompany);
        }
    @endphp

    <!-- Table Card -->
    <x-card noPadding>
        {{-- Adaptive Mobile & Tablet Card Grid --}}
        <div class="admin-mobile-grid grid-cols-1 sm:grid-cols-2 gap-2.5 p-3 sm:p-4">
            @forelse($companies as $cp)
                @php $modalData = $companyModalMap[$cp->id]; @endphp
                <div class="rounded-2xl border border-l-4 {{ $cp->is_pkl_started ? 'border-l-emerald-500 border-slate-200/80' : 'border-l-slate-300 border-slate-200/80' }} bg-white p-3.5 space-y-2.5 shadow-2xs flex flex-col justify-between">
                    <div class="space-y-2">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <h4 class="font-bold text-slate-900 text-xs truncate">{{ $cp->name }}</h4>
                                <p class="text-[10.5px] text-slate-500 line-clamp-1">{{ $cp->address }}</p>
                            </div>
                            <x-badge variant="indigo" size="xs">{{ $cp->studentPkls->count() }} Siswa</x-badge>
                        </div>

                        <div class="flex flex-wrap gap-1">
                            <span class="inline-flex items-center text-[9.5px] font-bold px-1.5 py-0.5 rounded border {{ $cp->is_pkl_started ? 'text-emerald-700 bg-emerald-50 border-emerald-200/60' : 'text-slate-600 bg-slate-100 border-slate-200' }}">
                                {{ $cp->is_pkl_started ? 'Sudah Mulai' : 'Belum Mulai' }}
                            </span>
                            @if($cp->gps_enabled)
                                <span class="inline-flex items-center text-[9.5px] font-bold px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200/60">
                                    GPS {{ $cp->radius_meters }}m
                                </span>
                            @else
                                <span class="inline-flex items-center text-[9.5px] font-semibold px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 border border-slate-200">
                                    GPS Bebas
                                </span>
                            @endif
                            @forelse($cp->majors->take(3) as $m)
                                <span class="px-1.5 py-0.5 rounded text-[9.5px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200/60">{{ $m->code }}</span>
                            @empty
                                <span class="px-1.5 py-0.5 rounded text-[9.5px] font-medium bg-slate-100 text-slate-600 border border-slate-200">Semua Jurusan</span>
                            @endforelse
                        </div>

                        <div class="text-[10.5px] bg-slate-50 rounded-xl px-2.5 py-1.5 border border-slate-100 space-y-0.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-slate-400">PIC</span>
                                <span class="font-semibold text-slate-700 truncate">{{ $cp->contact_person }} ({{ $cp->phone }})</span>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-slate-400">Hari Kerja</span>
                                <span class="font-semibold text-slate-700 truncate">{{ $cp->work_days_label }}</span>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center gap-1.5 pt-2 border-t border-slate-100">
                        <button type="button"
                                onclick="openEditCompanyModal({{ json_encode($modalData) }})"
                                class="flex-1 py-2 px-3 rounded-xl text-[11px] font-extrabold text-[#C6F26B] bg-[#0B2B25] hover:bg-[#071E1A] cursor-pointer text-center active:scale-95 transition-all">
                            Kelola &amp; Edit
                        </button>
                        <a href="{{ route('adminsekolah.companies.schedule', $cp) }}"
                           class="py-2 px-3 rounded-xl text-[11px] font-bold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 shrink-0 active:scale-95 transition-all">
                            Shift{{ ($cp->work_groups_count ?? 0) > 0 ? ' (' . $cp->work_groups_count . ')' : '' }}
                        </a>
                        @if($cp->studentPkls->count() === 0)
                            <x-admin.card-action-menu>
                                <form action="{{ route('adminsekolah.companies.destroy', $cp) }}" method="POST" onsubmit="return confirm('Hapus data mitra industri {{ $cp->name }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="w-full text-left px-3.5 py-2.5 text-xs font-bold text-rose-700 hover:bg-rose-50 flex items-center gap-2 cursor-pointer">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        <span>Hapus Mitra DU/DI</span>
                                    </button>
                                </form>
                            </x-admin.card-action-menu>
                        @endif
                    </div>
                </div>
            @empty
                <div class="col-span-full py-8">
                    <x-empty-state 
                        title="Belum Ada Mitra DU/DI" 
                        description="Tambahkan perusahaan rekanan untuk penempatan PKL dan geofencing radius absensi."
                        actionLabel="+ Tambah Mitra DU/DI Sekarang"
                        actionClick="openAddCompanyModal()"
                    />
                </div>
            @endforelse
        </div>

        <div class="admin-desktop-only overflow-x-auto custom-scrollbar">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50/80 text-slate-500 border-b border-slate-200/80 font-extrabold uppercase text-[10px] tracking-wider">
                    <tr>
                        <th class="py-3 px-4">Perusahaan &amp; Jurusan</th>
                        <th class="py-3 px-3">PIC &amp; Mentor</th>
                        <th class="py-3 px-3">Geofencing GPS</th>
                        <th class="py-3 px-3">Hari Kerja &amp; Alur</th>
                        <th class="py-3 px-3 text-center">Siswa</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700 font-medium">
                    @forelse($companies as $cp)
                        <tr class="hover:bg-slate-50/70 transition-colors group">
                            <td class="py-3 px-4 max-w-[260px]">
                                <div class="flex items-start space-x-2.5">
                                    <div class="w-8 h-8 rounded-xl bg-blue-50 border border-blue-100 text-blue-700 font-bold text-xs flex items-center justify-center shrink-0 mt-0.5">
                                        <svg class="w-4 h-4 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <span class="font-bold text-slate-900 block truncate" title="{{ $cp->name }}">{{ $cp->name }}</span>
                                        <span class="text-[11px] text-slate-500 block truncate leading-snug font-normal mt-0.5" title="{{ $cp->address }}">{{ $cp->address }}</span>
                                        <div class="flex flex-wrap gap-1 mt-1.5">
                                            @forelse($cp->majors as $m)
                                                <span class="inline-flex items-center px-1.5 py-0.5 rounded-md text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200/80" title="{{ $m->name }}">
                                                    {{ $m->code }}
                                                </span>
                                            @empty
                                                <span class="inline-flex items-center px-1.5 py-0.5 rounded-md text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200">
                                                    Semua Jurusan
                                                </span>
                                            @endforelse
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="py-3 px-3 max-w-[180px]">
                                <div class="min-w-0">
                                    <span class="font-bold text-slate-800 block truncate" title="{{ $cp->contact_person }}">{{ $cp->contact_person }}</span>
                                    <span class="text-[10.5px] text-slate-400 font-mono block truncate">{{ $cp->phone }}</span>
                                </div>
                                <div class="mt-1.5 pt-1.5 border-t border-slate-100">
                                    @forelse($cp->supervisors as $sup)
                                        <div class="mb-0.5 last:mb-0">
                                            <span class="block font-semibold text-slate-700 text-[11px] truncate" title="{{ $sup->user->name }}">{{ $sup->user->name }}</span>
                                            <span class="block text-[10px] text-slate-400 font-mono truncate" title="{{ $sup->user->email }}">{{ $sup->user->email }}</span>
                                        </div>
                                    @empty
                                        <span class="text-[10.5px] text-slate-400 italic">Belum ada mentor</span>
                                    @endforelse
                                </div>
                            </td>
                            <td class="py-3 px-3 whitespace-nowrap">
                                @if($cp->gps_enabled)
                                    <x-badge variant="success" size="xs">
                                        Radius {{ $cp->radius_meters }}m
                                    </x-badge>
                                    <span class="block text-[10px] font-mono text-slate-400 mt-1">
                                        {{ number_format($cp->latitude, 4) }}, {{ number_format($cp->longitude, 4) }}
                                    </span>
                                @else
                                    <x-badge variant="neutral" size="xs">
                                        Radius Bebas
                                    </x-badge>
                                @endif
                            </td>
                            <td class="py-3 px-3 max-w-[190px]">
                                <span class="font-semibold text-slate-800 block leading-snug">
                                    {{ $cp->work_days_label }}
                                </span>
                                @if($cp->custom_work_hours_summary)
                                    <span class="block text-[10.5px] text-indigo-700 font-semibold mt-0.5 leading-snug">
                                        {{ $cp->custom_work_hours_summary }}
                                    </span>
                                @endif
                                <div class="flex items-center gap-1 flex-wrap mt-1">
                                    <span class="inline-flex items-center text-[10px] {{ $cp->is_pkl_started ? 'text-emerald-700 font-bold bg-emerald-50 px-1.5 py-0.5 rounded border border-emerald-200/60' : 'text-slate-600 font-bold bg-slate-100 px-1.5 py-0.5 rounded border border-slate-200' }}" title="{{ $cp->is_pkl_started ? 'Pelaksanaan PKL Sudah Mulai: Seluruh kewajiban aktif' : 'Belum Mulai PKL: Siswa dianulir dari kewajiban presensi & tidak dicatat alfa' }}">
                                        <span class="w-1.5 h-1.5 rounded-full {{ $cp->is_pkl_started ? 'bg-emerald-500' : 'bg-slate-400' }} mr-1 shrink-0"></span>
                                        {{ $cp->is_pkl_started ? 'Sudah Mulai' : 'Belum Mulai' }}
                                    </span>
                                    <span class="inline-flex items-center text-[10px] {{ $cp->requires_industry_approval ? 'text-slate-500 font-medium' : 'text-amber-700 font-bold bg-amber-50 px-1.5 py-0.5 rounded border border-amber-200/60' }}" title="{{ $cp->requires_industry_approval ? 'Verifikasi jurnal 2 tingkat: Mentor DU/DI lalu Guru Pembimbing' : 'Industri tidak memverifikasi: Jurnal langsung diverifikasi Guru Pembimbing' }}">
                                        <span class="w-1.5 h-1.5 rounded-full {{ $cp->requires_industry_approval ? 'bg-emerald-500' : 'bg-amber-500' }} mr-1 shrink-0"></span>
                                        {{ $cp->requires_industry_approval ? 'Alur DU/DI & Guru' : 'Verifikasi Guru' }}
                                    </span>
                                </div>
                            </td>
                            <td class="py-3 px-3 text-center whitespace-nowrap">
                                <x-badge variant="indigo" size="sm">
                                    {{ $cp->studentPkls->count() }} Siswa
                                </x-badge>
                            </td>
                            <td class="py-3 px-4 text-right">
                                @php $modalData = $companyModalMap[$cp->id]; @endphp
                                <div class="flex flex-wrap items-center justify-end gap-1">
                                    <a href="{{ route('adminsekolah.companies.schedule', $cp) }}"
                                       class="inline-flex items-center px-2 py-1 rounded-lg text-[11px] font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 transition-colors whitespace-nowrap"
                                       title="Atur jadwal shift ganjil-genap, jam per grup, rotasi & override tanggal">
                                        <svg class="w-3.5 h-3.5 mr-1 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                        Shift{{ ($cp->work_groups_count ?? 0) > 0 ? ' (' . $cp->work_groups_count . ')' : '' }}
                                    </a>
                                    <button type="button" 
                                            onclick="openEditCompanyModal({{ json_encode($modalData) }})"
                                            class="inline-flex items-center px-2 py-1 rounded-lg text-[11px] font-bold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 transition-colors cursor-pointer whitespace-nowrap"
                                            title="Kelola & edit data kemitraan DU/DI">
                                        <svg class="w-3.5 h-3.5 mr-1 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                        Kelola &amp; Edit
                                    </button>
                                    @if($cp->studentPkls->count() === 0)
                                        <form action="{{ route('adminsekolah.companies.destroy', $cp) }}" method="POST" class="inline" onsubmit="return confirm('Hapus data mitra industri {{ $cp->name }}?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="inline-flex items-center px-2 py-1 rounded-lg text-[11px] font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 transition-colors cursor-pointer whitespace-nowrap" title="Hapus mitra industri">
                                                Hapus
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-12">
                                <x-empty-state 
                                    title="Belum Ada Mitra DU/DI" 
                                    description="Tambahkan perusahaan rekanan untuk penempatan PKL dan geofencing radius absensi."
                                    actionLabel="+ Tambah Mitra DU/DI Sekarang"
                                    actionClick="openAddCompanyModal()"
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($companies->hasPages())
            <div class="p-4 border-t border-slate-100 bg-slate-50/50">
                {{ $companies->links() }}
            </div>
        @endif
    </x-card>

</div>

<!-- Modal Add Company -->
<div id="modal-add-company" onclick="if(event.target === this) this.classList.add('hidden')" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white w-full max-w-xl rounded-3xl p-6 shadow-2xl border border-slate-100 max-h-[90vh] overflow-y-auto animate-in fade-in duration-150">
        <div class="flex items-center justify-between pb-3 mb-4 border-b border-slate-100">
            <div>
                <h3 class="text-base font-extrabold text-slate-900 tracking-tight">Tambah Mitra DU/DI Baru</h3>
                <p class="text-xs text-slate-500 font-medium">Lengkapi profil industri, jurusan kejuruan terkait, dan akun mentor</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-add-company').classList.add('hidden')" class="p-1.5 text-slate-400 hover:text-slate-600 rounded-xl hover:bg-slate-100 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form action="{{ route('adminsekolah.companies.store') }}" method="POST" class="space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Nama Perusahaan / Industri</label>
                <input type="text" name="name" required placeholder="PT Inovasi Teknologi Nusantara" 
                       class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-semibold text-slate-900">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Alamat Kantor / Pabrik Tempat PKL</label>
                <textarea name="address" rows="2" required placeholder="Jl. Raya Kawasan Industri No. 45..." 
                          class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-medium text-slate-900 leading-relaxed"></textarea>
            </div>

            <!-- Jurusan Terkait / Program Keahlian -->
            <div class="p-4 rounded-2xl bg-indigo-50/50 border border-indigo-100/80 space-y-2.5">
                <div class="flex items-center justify-between">
                    <div>
                        <span class="text-xs font-bold text-indigo-950 block">Jurusan / Kompetensi Keahlian Terkait</span>
                        <span class="text-[11px] text-slate-500 font-medium">Pilih program keahlian yang bermitra dengan DU/DI ini</span>
                    </div>
                    <div class="flex items-center space-x-2 text-[11px]">
                        <button type="button" onclick="toggleAllMajors('add-major-check', true)" class="font-bold text-indigo-600 hover:text-indigo-800">Pilih Semua</button>
                        <span class="text-slate-300">|</span>
                        <button type="button" onclick="toggleAllMajors('add-major-check', false)" class="font-bold text-slate-500 hover:text-slate-700">Kosongkan</button>
                    </div>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 max-h-48 overflow-y-auto p-1">
                    @foreach($majors as $m)
                        <label class="flex items-start space-x-2 p-2 rounded-xl bg-white border border-slate-200 hover:border-indigo-300 hover:bg-white/90 transition cursor-pointer select-none">
                            <input type="checkbox" name="major_ids[]" value="{{ $m->id }}" 
                                   class="add-major-check mt-0.5 w-4 h-4 rounded text-indigo-600 border-slate-300 focus:ring-indigo-500/20 cursor-pointer">
                            <div class="min-w-0">
                                <span class="block text-xs font-extrabold text-slate-800 leading-tight">{{ $m->code }}</span>
                                <span class="block text-[10px] text-slate-500 leading-tight truncate" title="{{ $m->name }}">{{ $m->name }}</span>
                            </div>
                        </label>
                    @endforeach
                </div>
                <p class="text-[10px] text-slate-500 font-medium">Jika tidak ada yang dicentang, DU/DI akan otomatis berstatus <strong>Semua Jurusan / Lintas Program Keahlian</strong>.</p>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Nama Penanggung Jawab (PIC)</label>
                    <input type="text" name="contact_person" required placeholder="Nama PIC Kantor" 
                           class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-medium text-slate-900">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Telepon Kantor / PIC</label>
                    <input type="text" name="phone" required placeholder="021-12345678" 
                           class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-medium text-slate-900">
                </div>
            </div>

            <x-company-schedule-fields prefix="add" accent="indigo" />

            <!-- Jadwal Default Magang DU/DI -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 p-3.5 rounded-2xl bg-indigo-50/50 border border-indigo-100">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Tanggal Mulai DU/DI (Opsional)</label>
                    <input type="date" name="default_start_date" 
                           class="w-full text-xs p-2.5 rounded-xl bg-white border border-slate-200 font-semibold text-slate-800">
                    <p class="text-[10px] text-slate-400 mt-0.5">Jadwal mulai khusus perusahaan ini.</p>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Tanggal Selesai DU/DI (Opsional)</label>
                    <input type="date" name="default_end_date" 
                           class="w-full text-xs p-2.5 rounded-xl bg-white border border-slate-200 font-semibold text-slate-800">
                    <p class="text-[10px] text-slate-400 mt-0.5">Misal: tambang/industri 8-10 bulan.</p>
                </div>
            </div>

            <!-- GPS Geofencing Section -->
            <div class="p-4 rounded-2xl bg-slate-50/80 border border-slate-200/80 space-y-3">
                <div class="flex items-center justify-between">
                    <div>
                        <span class="text-xs font-bold text-slate-900 block">Validasi Presensi Geofencing GPS</span>
                        <span class="text-[11px] text-slate-500 font-medium">Kunci radius presensi hanya di lokasi kantor</span>
                    </div>
                    <label class="flex items-center space-x-2 cursor-pointer select-none">
                        <input type="checkbox" name="gps_enabled" value="1" id="check-gps" onchange="toggleGpsFields()" 
                               class="w-4 h-4 rounded text-indigo-600 border-slate-300 focus:ring-indigo-500/20 cursor-pointer">
                        <span class="text-xs text-indigo-700 font-bold">Aktifkan</span>
                    </label>
                </div>

                <div id="gps-fields" class="hidden grid grid-cols-3 gap-2.5 pt-2 border-t border-slate-200/60">
                    <div>
                        <label class="block text-[10px] font-bold text-slate-600 mb-1">Latitude</label>
                        <input type="text" name="latitude" id="lat-in" placeholder="-6.2088" 
                               class="w-full text-xs p-2 rounded-xl bg-white border border-slate-200 font-mono text-slate-800">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-600 mb-1">Longitude</label>
                        <input type="text" name="longitude" id="lng-in" placeholder="106.8456" 
                               class="w-full text-xs p-2 rounded-xl bg-white border border-slate-200 font-mono text-slate-800">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-600 mb-1">Radius (Meter)</label>
                        <input type="number" name="radius_meters" id="radius-in" value="100" min="10" max="5000" 
                               class="w-full text-xs p-2 rounded-xl bg-white border border-slate-200 font-bold text-slate-800">
                    </div>

                    <x-geofence-minimap-toggle
                        uid="admin-create-company"
                        lat-input-id="lat-in"
                        lng-input-id="lng-in"
                        radius-input-id="radius-in"
                    />
                </div>
            </div>

            <!-- Status Pelaksanaan PKL Section -->
            <div class="p-4 rounded-2xl bg-slate-50/80 border border-slate-200/80 space-y-2">
                <div class="flex items-center justify-between">
                    <div class="pr-3">
                        <span class="text-xs font-bold text-slate-900 block">Status Pelaksanaan PKL</span>
                        <span class="text-[11px] text-slate-500 font-medium">Jika dicentang, siswa wajib menjalankan seluruh kewajiban presensi & jurnal. Jika belum mulai (posisi off), siswa dianulir/belum diwajibkan absen dan tidak akan tercatat sebagai alfa pada sistem.</span>
                    </div>
                    <label class="flex items-center space-x-2 cursor-pointer select-none shrink-0">
                        <input type="checkbox" name="is_pkl_started" value="1" id="add-check-is-pkl-started"
                               class="w-4 h-4 rounded text-emerald-600 border-slate-300 focus:ring-emerald-500/20 cursor-pointer">
                        <span class="text-xs text-emerald-700 font-bold">Sudah Mulai</span>
                    </label>
                </div>
            </div>

            <!-- Verifikasi Jurnal Harian Section -->
            <div class="p-4 rounded-2xl bg-slate-50/80 border border-slate-200/80 space-y-2">
                <div class="flex items-center justify-between">
                    <div class="pr-3">
                        <span class="text-xs font-bold text-slate-900 block">Verifikasi Jurnal oleh Industri</span>
                        <span class="text-[11px] text-slate-500 font-medium">Jika industri tidak berkenan / sibuk, jangan centang opsi ini agar verifikasi jurnal langsung dilakukan oleh Guru Pembimbing.</span>
                    </div>
                    <label class="flex items-center space-x-2 cursor-pointer select-none shrink-0">
                        <input type="checkbox" name="requires_industry_approval" value="1" id="add-check-requires-industry-approval" checked
                               class="w-4 h-4 rounded text-indigo-600 border-slate-300 focus:ring-indigo-500/20 cursor-pointer">
                        <span class="text-xs text-indigo-700 font-bold">Aktifkan</span>
                    </label>
                </div>
            </div>

            <!-- Initial Supervisor Account -->
            <div class="p-4 rounded-2xl bg-indigo-50/70 border border-indigo-100 space-y-2.5">
                <div class="flex items-center space-x-2">
                    <span class="w-6 h-6 rounded-lg bg-indigo-100 text-indigo-700 flex items-center justify-center text-xs font-bold">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                    </span>
                    <span class="text-xs font-bold text-indigo-950">Akun Pembimbing DU/DI (Mentor Lapangan)</span>
                </div>
                <div class="grid grid-cols-2 gap-2.5">
                    <div>
                        <label class="block text-[10px] font-bold text-indigo-900 mb-1">Nama Mentor</label>
                        <input type="text" name="supervisor_name" placeholder="Budi Santoso, S.Kom." 
                               class="w-full text-xs p-2 rounded-xl bg-white border border-indigo-200 focus:ring-2 focus:ring-indigo-500/20 font-medium text-slate-900">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-indigo-900 mb-1">Email Login Mentor</label>
                        <input type="email" name="supervisor_email" placeholder="budi@perusahaan.com" 
                               class="w-full text-xs p-2 rounded-xl bg-white border border-indigo-200 focus:ring-2 focus:ring-indigo-500/20 font-medium text-slate-900">
                    </div>
                </div>
                <p class="text-[10px] text-indigo-700 font-medium">Kata sandi default login mentor: <code class="bg-white/80 px-1.5 py-0.5 rounded font-mono font-bold text-indigo-900">password</code></p>
            </div>

            <div class="flex items-center justify-end space-x-2.5 pt-3 border-t border-slate-100">
                <x-button type="button" variant="secondary" size="md" onclick="document.getElementById('modal-add-company').classList.add('hidden')">
                    Batal
                </x-button>
                <x-button type="submit" variant="primary" size="md">
                    Simpan Mitra DU/DI
                </x-button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit & Management Company (Multi-Tab: Profil, Siswa PKL, Guru, Mentor) -->
<div id="modal-edit-company" onclick="if(event.target === this) this.classList.add('hidden')" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white w-full max-w-3xl rounded-3xl p-6 shadow-2xl border border-slate-100 max-h-[92vh] overflow-y-auto animate-in fade-in duration-150 space-y-5">
        
        <!-- Modal Header -->
        <div class="flex items-start justify-between pb-3 border-b border-slate-100">
            <div>
                <div class="flex items-center space-x-2">
                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-extrabold bg-indigo-50 text-indigo-700 border border-indigo-200">
                        MITRA DU/DI
                    </span>
                    <h3 id="modal-company-title" class="text-base sm:text-lg font-extrabold text-slate-900 tracking-tight">GARUDA TV</h3>
                </div>
                <p class="text-xs text-slate-500 font-medium mt-0.5">Kelola profil industri, pantau siswa PKL aktif, guru pembimbing, dan mentor lapangan</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-edit-company').classList.add('hidden')" class="p-1.5 text-slate-400 hover:text-slate-600 rounded-xl hover:bg-slate-100 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <!-- Tab Navigation Bar -->
        <div class="flex items-center bg-slate-100/80 p-1.5 rounded-2xl gap-1 text-xs font-bold overflow-x-auto">
            <button type="button" id="btn-tab-profile" onclick="switchCompanyTab('tab-profile')"
                    class="company-tab-btn px-3.5 py-2 rounded-xl bg-[#0B2B25] text-[#C6F26B] font-extrabold shadow-xs transition-all flex items-center space-x-1.5 shrink-0 cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                <span>Profil & Lokasi</span>
            </button>

            <button type="button" id="btn-tab-students" onclick="switchCompanyTab('tab-students')"
                    class="company-tab-btn px-3.5 py-2 rounded-xl text-slate-600 hover:text-slate-900 hover:bg-white/80 transition-all flex items-center space-x-1.5 shrink-0 cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                <span>Siswa PKL</span>
                <span id="modal-badge-student-count" class="ml-1 px-1.5 py-0.2 rounded-full text-[10px] font-extrabold bg-indigo-100 text-indigo-700">0</span>
            </button>

            <button type="button" id="btn-tab-teachers" onclick="switchCompanyTab('tab-teachers')"
                    class="company-tab-btn px-3.5 py-2 rounded-xl text-slate-600 hover:text-slate-900 hover:bg-white/80 transition-all flex items-center space-x-1.5 shrink-0 cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                <span>Guru Pembimbing</span>
                <span id="modal-badge-teacher-count" class="ml-1 px-1.5 py-0.2 rounded-full text-[10px] font-extrabold bg-blue-100 text-blue-700">0</span>
            </button>

            <button type="button" id="btn-tab-mentors" onclick="switchCompanyTab('tab-mentors')"
                    class="company-tab-btn px-3.5 py-2 rounded-xl text-slate-600 hover:text-slate-900 hover:bg-white/80 transition-all flex items-center space-x-1.5 shrink-0 cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                <span>Mentor DU/DI</span>
                <span id="modal-badge-mentor-count" class="ml-1 px-1.5 py-0.2 rounded-full text-[10px] font-extrabold bg-emerald-100 text-emerald-700">0</span>
            </button>
        </div>

        <!-- ================= TAB 1: PROFIL & GEOFENCING FORM ================= -->
        <div id="tab-profile" class="company-tab-pane space-y-4">
            <form id="form-edit-company" method="POST" class="space-y-4">
                @csrf
                @method('PUT')

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Nama Perusahaan / Industri</label>
                    <input type="text" name="name" id="edit-name" required 
                           class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-semibold text-slate-900">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Alamat Kantor / Pabrik Tempat PKL</label>
                    <textarea name="address" id="edit-address" rows="2" required 
                              class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-medium text-slate-900 leading-relaxed"></textarea>
                </div>

                <!-- Jurusan Terkait / Program Keahlian -->
                <div class="p-4 rounded-2xl bg-indigo-50/50 border border-indigo-100/80 space-y-2.5">
                    <div class="flex items-center justify-between">
                        <div>
                            <span class="text-xs font-bold text-indigo-950 block">Jurusan / Kompetensi Keahlian Terkait</span>
                            <span class="text-[11px] text-slate-500 font-medium">Tentukan program keahlian yang relevan untuk DU/DI ini</span>
                        </div>
                        <div class="flex items-center space-x-2 text-[11px]">
                            <button type="button" onclick="toggleAllMajors('edit-major-check', true)" class="font-bold text-indigo-600 hover:text-indigo-800">Pilih Semua</button>
                            <span class="text-slate-300">|</span>
                            <button type="button" onclick="toggleAllMajors('edit-major-check', false)" class="font-bold text-slate-500 hover:text-slate-700">Kosongkan</button>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 max-h-48 overflow-y-auto p-1">
                        @foreach($majors as $m)
                            <label class="flex items-start space-x-2 p-2 rounded-xl bg-white border border-slate-200 hover:border-indigo-300 hover:bg-white/90 transition cursor-pointer select-none">
                                <input type="checkbox" name="major_ids[]" value="{{ $m->id }}" id="edit-major-{{ $m->id }}"
                                       class="edit-major-check mt-0.5 w-4 h-4 rounded text-indigo-600 border-slate-300 focus:ring-indigo-500/20 cursor-pointer">
                                <div class="min-w-0">
                                    <span class="block text-xs font-extrabold text-slate-800 leading-tight">{{ $m->code }}</span>
                                    <span class="block text-[10px] text-slate-500 leading-tight truncate" title="{{ $m->name }}">{{ $m->name }}</span>
                                </div>
                            </label>
                        @endforeach
                    </div>
                    <p class="text-[10px] text-slate-500 font-medium">Jika tidak ada yang dicentang, DU/DI akan otomatis berstatus <strong>Semua Jurusan / Lintas Program Keahlian</strong>.</p>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">Nama Penanggung Jawab (PIC)</label>
                        <input type="text" name="contact_person" id="edit-contact-person" required 
                               class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-medium text-slate-900">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">Telepon Kantor / PIC</label>
                        <input type="text" name="phone" id="edit-phone" required 
                               class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-medium text-slate-900">
                    </div>
                </div>

                <x-company-schedule-fields prefix="edit" accent="indigo" />

                <!-- Jadwal Default Magang DU/DI -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 p-3.5 rounded-2xl bg-indigo-50/50 border border-indigo-100">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Tanggal Mulai DU/DI (Opsional)</label>
                        <input type="date" name="default_start_date" id="edit-start-date"
                               class="w-full text-xs p-2.5 rounded-xl bg-white border border-slate-200 font-semibold text-slate-800">
                        <p class="text-[10px] text-slate-400 mt-0.5">Jadwal mulai khusus perusahaan ini.</p>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Tanggal Selesai DU/DI (Opsional)</label>
                        <input type="date" name="default_end_date" id="edit-end-date"
                               class="w-full text-xs p-2.5 rounded-xl bg-white border border-slate-200 font-semibold text-slate-800">
                        <p class="text-[10px] text-slate-400 mt-0.5">Misal: tambang/industri 8-10 bulan.</p>
                    </div>
                </div>

                <!-- GPS Geofencing Section -->
                <div class="p-4 rounded-2xl bg-slate-50/80 border border-slate-200/80 space-y-3">
                    <div class="flex items-center justify-between">
                        <div>
                            <span class="text-xs font-bold text-slate-900 block">Validasi Presensi Geofencing GPS</span>
                            <span class="text-[11px] text-slate-500 font-medium">Kunci radius presensi hanya di lokasi kantor</span>
                        </div>
                        <label class="flex items-center space-x-2 cursor-pointer select-none">
                            <input type="checkbox" name="gps_enabled" value="1" id="edit-check-gps" onchange="toggleEditGpsFields()" 
                                   class="w-4 h-4 rounded text-indigo-600 border-slate-300 focus:ring-indigo-500/20 cursor-pointer">
                            <span class="text-xs text-indigo-700 font-bold">Aktifkan</span>
                        </label>
                    </div>

                    <div id="edit-gps-fields" class="hidden grid grid-cols-3 gap-2.5 pt-2 border-t border-slate-200/60">
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-1">Latitude</label>
                            <input type="text" name="latitude" id="edit-lat-in" placeholder="-6.2088" 
                                   class="w-full text-xs p-2 rounded-xl bg-white border border-slate-200 font-mono text-slate-800">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-1">Longitude</label>
                            <input type="text" name="longitude" id="edit-lng-in" placeholder="106.8456" 
                                   class="w-full text-xs p-2 rounded-xl bg-white border border-slate-200 font-mono text-slate-800">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-1">Radius (Meter)</label>
                            <input type="number" name="radius_meters" id="edit-radius-in" value="100" min="10" max="5000" 
                                   class="w-full text-xs p-2 rounded-xl bg-white border border-slate-200 font-bold text-slate-800">
                        </div>

                        <x-geofence-minimap-toggle
                            uid="admin-edit-company"
                            lat-input-id="edit-lat-in"
                            lng-input-id="edit-lng-in"
                            radius-input-id="edit-radius-in"
                        />
                    </div>
                </div>

                <!-- Status Pelaksanaan PKL Section -->
                <div class="p-4 rounded-2xl bg-slate-50/80 border border-slate-200/80 space-y-2">
                    <div class="flex items-center justify-between">
                        <div class="pr-3">
                            <span class="text-xs font-bold text-slate-900 block">Status Pelaksanaan PKL</span>
                            <span class="text-[11px] text-slate-500 font-medium">Jika dicentang, siswa wajib menjalankan seluruh kewajiban presensi & jurnal. Jika belum mulai (posisi off), siswa dianulir/belum diwajibkan absen dan tidak akan tercatat sebagai alfa pada sistem.</span>
                        </div>
                        <label class="flex items-center space-x-2 cursor-pointer select-none shrink-0">
                            <input type="checkbox" name="is_pkl_started" value="1" id="edit-check-is-pkl-started"
                                   class="w-4 h-4 rounded text-emerald-600 border-slate-300 focus:ring-emerald-500/20 cursor-pointer">
                            <span class="text-xs text-emerald-700 font-bold">Sudah Mulai</span>
                        </label>
                    </div>
                </div>

                <!-- Verifikasi Jurnal Harian Section -->
                <div class="p-4 rounded-2xl bg-slate-50/80 border border-slate-200/80 space-y-2">
                    <div class="flex items-center justify-between">
                        <div class="pr-3">
                            <span class="text-xs font-bold text-slate-900 block">Verifikasi Jurnal oleh Industri</span>
                            <span class="text-[11px] text-slate-500 font-medium">Jika industri tidak berkenan / sibuk, jangan centang opsi ini agar verifikasi jurnal siswa langsung dilakukan oleh Guru Pembimbing.</span>
                        </div>
                        <label class="flex items-center space-x-2 cursor-pointer select-none shrink-0">
                            <input type="checkbox" name="requires_industry_approval" value="1" id="edit-check-requires-industry-approval" 
                                   class="w-4 h-4 rounded text-indigo-600 border-slate-300 focus:ring-indigo-500/20 cursor-pointer">
                            <span class="text-xs text-indigo-700 font-bold">Aktifkan</span>
                        </label>
                    </div>
                </div>

                <div class="flex items-center justify-end space-x-2.5 pt-3 border-t border-slate-100">
                    <x-button type="button" variant="secondary" size="md" onclick="document.getElementById('modal-edit-company').classList.add('hidden')">
                        Batal
                    </x-button>
                    <x-button type="submit" variant="primary" size="md">
                        Simpan Perubahan
                    </x-button>
                </div>
            </form>
        </div>

        <!-- ================= TAB 2: SISWA PKL DI PERUSAHAAN INI ================= -->
        <div id="tab-students" class="company-tab-pane hidden space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 p-3 rounded-2xl bg-indigo-50/60 border border-indigo-100 text-xs">
                <div class="flex items-center space-x-2">
                    <span class="w-7 h-7 rounded-lg bg-indigo-100 text-indigo-700 flex items-center justify-center font-bold shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                    </span>
                    <span class="text-indigo-950 font-medium">Daftar siswa magang aktif yang ditempatkan di mitra industri ini.</span>
                </div>
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <button type="button" onclick="openBatchReassignModal()"
                            class="px-3 py-1.5 rounded-xl bg-white border border-indigo-200 text-indigo-700 font-bold hover:bg-indigo-50 transition shadow-xs flex items-center space-x-1.5 cursor-pointer">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                        <span>Ganti Pembimbing Massal</span>
                    </button>
                    <a href="{{ route('adminsekolah.plotting') }}" class="px-3 py-1.5 rounded-xl bg-[#0B2B25] text-[#C6F26B] font-extrabold hover:bg-[#071E1A] transition-colors shadow-xs">
                        + Plotting Siswa
                    </a>
                </div>
            </div>

            <!-- Student List Wrapper -->
            <div id="modal-students-list-wrap">
                <!-- Student List Mobile Cards -->
                <div id="modal-student-cards" class="admin-mobile-grid grid-cols-1 gap-2.5">
                    <!-- Populated by JavaScript -->
                </div>

                <!-- Student List Table (Desktop) -->
                <div id="modal-student-table-wrap" class="admin-desktop-only overflow-x-auto custom-scrollbar border border-slate-200/80 rounded-2xl">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-slate-500 font-extrabold uppercase text-[10px] tracking-wider border-b border-slate-200/80">
                            <tr>
                                <th class="py-3 px-4">Nama Siswa</th>
                                <th class="py-3 px-3">Kelas & Jurusan</th>
                                <th class="py-3 px-3">Guru Pembimbing</th>
                                <th class="py-3 px-3">Mentor DU/DI</th>
                                <th class="py-3 px-3 text-center">Status</th>
                                <th class="py-3 px-4 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="modal-student-tbody" class="divide-y divide-slate-100 text-slate-700 font-medium">
                            <!-- Populated by JavaScript -->
                        </tbody>
                    </table>
                </div>
            </div>

            <div id="modal-students-empty" class="hidden p-8 text-center rounded-2xl bg-slate-50 border border-slate-200/80">
                <div class="w-10 h-10 rounded-xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                </div>
                <span class="text-xs font-bold text-slate-800 block">Belum Ada Siswa Ditempatkan</span>
                <p class="text-[11px] text-slate-500 mt-0.5">Belum ada siswa yang diplot ke perusahaan ini untuk periode aktif.</p>
                <div class="mt-3">
                    <a href="{{ route('adminsekolah.plotting') }}" class="inline-flex items-center px-3 py-1.5 rounded-xl bg-[#0B2B25] text-[#C6F26B] font-extrabold text-xs hover:bg-[#071E1A] transition shadow-xs">
                        + Plotting Siswa Sekarang
                    </a>
                </div>
            </div>
        </div>

        <!-- ================= TAB 3: GURU PEMBIMBING SEKOLAH ================= -->
        <div id="tab-teachers" class="company-tab-pane hidden space-y-4">
            <div class="p-3 rounded-2xl bg-blue-50/60 border border-blue-100 text-xs text-blue-950 flex items-center space-x-2">
                <span class="w-7 h-7 rounded-lg bg-blue-100 text-blue-700 flex items-center justify-center font-bold shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                </span>
                <span>Guru pembimbing sekolah yang bertugas mendampingi, memantau absensi/jurnal, dan melakukan supervisi siswa di perusahaan ini.</span>
            </div>

            <div id="modal-teacher-search-wrap" class="hidden relative">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </div>
                <input type="text" id="modal-teacher-search" oninput="filterModalTeachers()" placeholder="Cari nama guru pembimbing, NIP, atau email..."
                       class="w-full text-xs font-semibold pl-9 pr-4 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600">
            </div>

            <div id="modal-teacher-container" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <!-- Populated by JavaScript -->
            </div>

            <div id="modal-teachers-no-match" class="hidden p-6 text-center rounded-2xl bg-slate-50 border border-slate-200/80 text-xs text-slate-500 font-semibold">
                Tidak ada guru pembimbing di perusahaan ini yang cocok dengan pencarian Anda.
            </div>

            <div id="modal-teachers-empty" class="hidden p-8 text-center rounded-2xl bg-slate-50 border border-slate-200/80">
                <div class="w-10 h-10 rounded-xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                </div>
                <span class="text-xs font-bold text-slate-800 block">Belum Ada Guru Ditugaskan</span>
                <p class="text-[11px] text-slate-500 mt-0.5">Guru pembimbing otomatis terhubung ke DU/DI ini saat siswa diplot pada menu Plotting.</p>
            </div>
        </div>

        <!-- ================= TAB 4: MENTOR LAPANGAN DU/DI ================= -->
        <div id="tab-mentors" class="company-tab-pane hidden space-y-4">
            <div class="p-3 rounded-2xl bg-emerald-50/60 border border-emerald-100 text-xs text-emerald-950 flex items-center space-x-2">
                <span class="w-7 h-7 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center font-bold shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                </span>
                <span>Akun pembimbing industri / mentor lapangan untuk verifikasi presensi, approval jurnal kegiatan, dan evaluasi nilai akhir.</span>
            </div>

            <!-- Existing Mentors List -->
            <div>
                <h4 class="text-xs font-bold text-slate-900 mb-2">Mentor Terdaftar</h4>
                <div id="modal-mentor-container" class="space-y-2">
                    <!-- Populated by JavaScript -->
                </div>
                <div id="modal-mentors-empty" class="hidden p-6 text-center rounded-2xl bg-slate-50 border border-slate-200/80">
                    <span class="text-xs font-bold text-slate-600 block">Belum Ada Mentor Terdaftar</span>
                    <p class="text-[11px] text-slate-400 mt-0.5">Tambahkan akun mentor industri melalui formulir di bawah ini.</p>
                </div>
            </div>

            <!-- Form Add New Supervisor for this Company -->
            <div class="p-4 rounded-2xl bg-slate-50/80 border border-slate-200/80 space-y-3">
                <div class="flex items-center space-x-2 pb-2 border-b border-slate-200/60">
                    <span class="w-6 h-6 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center text-xs font-bold">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    </span>
                    <span class="text-xs font-bold text-slate-900">+ Tambah Akun Mentor DU/DI Baru</span>
                </div>

                <form id="form-add-supervisor-to-company" method="POST" class="space-y-3">
                    @csrf
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-1">Nama Lengkap Mentor</label>
                            <input type="text" name="name" required placeholder="Nama Pembimbing Lapangan"
                                   class="w-full text-xs p-2.5 rounded-xl bg-white border border-slate-200 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 font-semibold text-slate-900">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-1">Email Login Mentor</label>
                            <input type="email" name="email" required placeholder="mentor@perusahaan.com"
                                   class="w-full text-xs p-2.5 rounded-xl bg-white border border-slate-200 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 font-semibold text-slate-900">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-1">Jabatan / Posisi (Opsional)</label>
                            <input type="text" name="position" placeholder="Contoh: Senior Video Editor / HRD"
                                   class="w-full text-xs p-2.5 rounded-xl bg-white border border-slate-200 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 font-medium text-slate-900">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-1">Nomor Telepon / WhatsApp</label>
                            <input type="text" name="phone" placeholder="08123456789"
                                   class="w-full text-xs p-2.5 rounded-xl bg-white border border-slate-200 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 font-medium text-slate-900">
                        </div>
                    </div>

                    <p class="text-[10px] text-slate-500">Kata sandi default login mentor adalah <code class="font-bold text-emerald-700 bg-emerald-50 px-1 py-0.5 rounded">password</code>.</p>

                    <div class="flex justify-end pt-1">
                        <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 text-white font-bold text-xs hover:bg-emerald-700 transition shadow-xs cursor-pointer">
                            Simpan & Buat Akun Mentor
                        </button>
                    </div>
                </form>
            </div>
        </div>

    </div>
</div>

<!-- ================= HELPER MODALS: EDIT/REMOVE/GANTI GURU & MENTOR ================= -->

<!-- Modal 1: Ganti Pembimbing Siswa Tertentu -->
<div id="modal-single-reassign" onclick="if(event.target === this) this.classList.add('hidden')" class="hidden fixed inset-0 z-60 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl max-w-md w-full max-h-[92dvh] overflow-y-auto shadow-2xl border border-slate-100 transform transition-all animate-in fade-in zoom-in-95 duration-200">
        <div class="flex items-center justify-between p-5 border-b border-slate-100">
            <div>
                <h3 class="text-base font-extrabold text-slate-900 tracking-tight">Edit Jadwal &amp; Pembimbing Siswa</h3>
                <p id="single-reassign-student-name" class="text-xs text-slate-500 font-medium mt-0.5">Nama Siswa</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-single-reassign').classList.add('hidden')" class="p-1.5 text-slate-400 hover:text-slate-600 rounded-xl hover:bg-slate-100 transition cursor-pointer">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form id="form-single-reassign" method="POST" class="p-5 space-y-4">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 p-3.5 rounded-2xl bg-indigo-50/50 border border-indigo-100">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Tanggal Mulai Siswa</label>
                    <input type="date" name="start_date" id="single-reassign-start-date"
                           class="w-full text-xs p-2 rounded-xl bg-white border border-slate-200 font-semibold text-slate-800">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Tanggal Selesai Siswa</label>
                    <input type="date" name="end_date" id="single-reassign-end-date"
                           class="w-full text-xs p-2 rounded-xl bg-white border border-slate-200 font-semibold text-slate-800">
                </div>
                <p class="sm:col-span-2 text-[10px] text-slate-500">Ubah tanggal di sini hanya berlaku untuk siswa ini (tidak mengubah jadwal default DU/DI atau siswa lainnya).</p>
            </div>
            
            <div>
                <div class="flex items-center justify-between mb-1.5">
                    <label class="block text-xs font-bold text-slate-700">Guru Pembimbing (Sekolah) <span class="text-rose-500">*</span></label>
                    <span id="single-major-hint" class="text-[10px] font-bold text-indigo-700 bg-indigo-50 border border-indigo-200/60 px-2 py-0.5 rounded-md">Jurusan</span>
                </div>
                <select id="single-reassign-teacher-select" name="teacher_id" required
                        data-searchable-select
                        data-search-placeholder="Cari nama guru atau email..."
                        class="w-full text-xs p-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 font-semibold text-slate-800">
                    <!-- Populated dynamically -->
                </select>
                <div class="flex items-center justify-between mt-1.5">
                    <p class="text-[10px] text-slate-400">Guru dari sekolah yang mendampingi dan memantau siswa.</p>
                    <label class="inline-flex items-center space-x-1.5 text-[10px] font-semibold text-slate-600 cursor-pointer">
                        <input type="checkbox" id="single-toggle-all-teachers" onchange="renderSingleTeacherOptions()" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                        <span>Tampilkan semua jurusan</span>
                    </label>
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Mentor Lapangan DU/DI</label>
                <select id="single-reassign-supervisor-select" name="supervisor_id"
                        class="w-full text-xs p-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 font-semibold text-slate-800">
                    <!-- Populated dynamically -->
                </select>
                <p class="text-[10px] text-slate-400 mt-1">Mentor industri di tempat mitra yang bertugas membimbing di lapangan.</p>
            </div>

            <div class="flex items-center justify-end space-x-2 pt-2 border-t border-slate-100">
                <button type="button" onclick="document.getElementById('modal-single-reassign').classList.add('hidden')"
                        class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 transition cursor-pointer">
                    Batal
                </button>
                <button type="submit"
                        class="px-4 py-2 rounded-xl text-xs font-extrabold text-[#C6F26B] bg-[#0B2B25] hover:bg-[#071E1A] transition shadow-xs cursor-pointer">
                    Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal 2: Ganti Pembimbing Massal / Batch Reassign -->
<div id="modal-batch-reassign" onclick="if(event.target === this) this.classList.add('hidden')" class="hidden fixed inset-0 z-60 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl max-w-lg w-full max-h-[92dvh] overflow-y-auto shadow-2xl border border-slate-100 transform transition-all animate-in fade-in zoom-in-95 duration-200">
        <div class="flex items-center justify-between p-5 border-b border-slate-100">
            <div>
                <h3 id="batch-reassign-modal-title" class="text-base font-extrabold text-slate-900 tracking-tight">Ganti Pembimbing Massal</h3>
                <p id="batch-reassign-company-name" class="text-xs text-slate-500 font-medium mt-0.5">Nama Perusahaan</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-batch-reassign').classList.add('hidden')" class="p-1.5 text-slate-400 hover:text-slate-600 rounded-xl hover:bg-slate-100 transition cursor-pointer">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form id="form-batch-reassign" method="POST" class="p-5 space-y-4">
            @csrf
            <input type="hidden" id="batch-filter-teacher-id" name="filter_teacher_id" value="">
            <input type="hidden" id="batch-filter-supervisor-id" name="filter_supervisor_id" value="">

            <div id="batch-notice-box" class="hidden p-3 rounded-2xl bg-amber-50 border border-amber-200 text-xs text-amber-900">
                <span id="batch-notice-text">Memindahkan siswa yang saat ini dibimbing oleh Guru X.</span>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Target Yang Ingin Diubah <span class="text-rose-500">*</span></label>
                <select id="batch-target-type-select" name="target_type" onchange="handleBatchTargetChange()" required
                        class="w-full text-xs p-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 font-semibold text-slate-800">
                    <option value="teacher">Hanya Guru Pembimbing Sekolah</option>
                    <option value="supervisor">Hanya Mentor DU/DI Lapangan</option>
                    <option value="both">Keduanya (Guru & Mentor Sekaligus)</option>
                </select>
            </div>

            <div id="batch-field-teacher">
                <div class="flex items-center justify-between mb-1.5">
                    <label class="block text-xs font-bold text-slate-700">Pilih Guru Pembimbing Pengganti <span class="text-rose-500">*</span></label>
                    <span id="batch-major-hint" class="text-[10px] font-bold text-indigo-700 bg-indigo-50 border border-indigo-200/60 px-2 py-0.5 rounded-md">Jurusan DU/DI</span>
                </div>
                <select id="batch-teacher-select" name="teacher_id"
                        data-searchable-select
                        data-search-placeholder="Cari nama guru atau email..."
                        class="w-full text-xs p-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 font-semibold text-slate-800">
                    <!-- Populated dynamically -->
                </select>
                <div class="flex items-center justify-between mt-1.5">
                    <p class="text-[10px] text-slate-400">Hanya menampilkan guru di jurusan ini.</p>
                    <label class="inline-flex items-center space-x-1.5 text-[10px] font-semibold text-slate-600 cursor-pointer">
                        <input type="checkbox" id="batch-toggle-all-teachers" onchange="renderBatchTeacherOptions()" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                        <span>Tampilkan semua jurusan</span>
                    </label>
                </div>
            </div>

            <div id="batch-field-supervisor" class="hidden">
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Pilih Mentor DU/DI Pengganti</label>
                <select id="batch-supervisor-select" name="supervisor_id"
                        class="w-full text-xs p-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 font-semibold text-slate-800">
                    <!-- Populated dynamically -->
                </select>
                <p class="text-[10px] text-slate-400 mt-1">Pilih mentor yang bertugas atau pilih "(Lepas Penugasan Mentor DU/DI)" untuk mengosongkan.</p>
            </div>

            <div class="flex items-center justify-end space-x-2 pt-2 border-t border-slate-100">
                <button type="button" onclick="document.getElementById('modal-batch-reassign').classList.add('hidden')"
                        class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 transition cursor-pointer">
                    Batal
                </button>
                <button type="submit"
                        class="px-4 py-2 rounded-xl text-xs font-extrabold text-[#C6F26B] bg-[#0B2B25] hover:bg-[#071E1A] transition shadow-xs cursor-pointer">
                    Terapkan Perubahan Massal
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal 3: Edit Data Mentor DU/DI -->
<div id="modal-edit-supervisor" onclick="if(event.target === this) this.classList.add('hidden')" class="hidden fixed inset-0 z-60 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl max-w-md w-full max-h-[92dvh] overflow-y-auto shadow-2xl border border-slate-100 transform transition-all animate-in fade-in zoom-in-95 duration-200">
        <div class="flex items-center justify-between p-5 border-b border-slate-100">
            <div>
                <h3 class="text-base font-extrabold text-slate-900 tracking-tight">Edit Data Mentor DU/DI</h3>
                <p class="text-xs text-slate-500 font-medium mt-0.5">Perbarui informasi profil dan akun login mentor industri</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-edit-supervisor').classList.add('hidden')" class="p-1.5 text-slate-400 hover:text-slate-600 rounded-xl hover:bg-slate-100 transition cursor-pointer">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form id="form-edit-supervisor" method="POST" class="p-5 space-y-3.5">
            @csrf
            @method('PUT')

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Nama Lengkap Mentor <span class="text-rose-500">*</span></label>
                <input type="text" id="edit-sup-name" name="name" required
                       class="w-full text-xs p-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 font-semibold text-slate-800">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Email Login Mentor <span class="text-rose-500">*</span></label>
                <input type="email" id="edit-sup-email" name="email" required
                       class="w-full text-xs p-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 font-semibold text-slate-800">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Jabatan / Posisi</label>
                    <input type="text" id="edit-sup-position" name="position" placeholder="HRD / Supervisor"
                           class="w-full text-xs p-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 font-medium text-slate-800">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Nomor Telepon / WA</label>
                    <input type="text" id="edit-sup-phone" name="phone" placeholder="08xxxxxxxx"
                           class="w-full text-xs p-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 font-medium text-slate-800">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Reset Kata Sandi (Opsional)</label>
                <input type="password" id="edit-sup-password" name="password" autocomplete="new-password" placeholder="Kosongkan jika tidak diubah (min. 6 karakter)"
                       class="w-full text-xs p-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 font-medium text-slate-800">
            </div>

            <div class="flex items-center justify-end space-x-2 pt-2 border-t border-slate-100">
                <button type="button" onclick="document.getElementById('modal-edit-supervisor').classList.add('hidden')"
                        class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 transition cursor-pointer">
                    Batal
                </button>
                <button type="submit"
                        class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 transition shadow-xs cursor-pointer">
                    Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal 4: Hapus Mentor DU/DI (Aman Dengan Opsi Reassign) -->
<div id="modal-remove-supervisor" onclick="if(event.target === this) this.classList.add('hidden')" class="hidden fixed inset-0 z-60 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl max-w-md w-full max-h-[92dvh] overflow-y-auto shadow-2xl border border-slate-100 transform transition-all animate-in fade-in zoom-in-95 duration-200">
        <div class="flex items-center justify-between p-5 border-b border-slate-100">
            <div>
                <h3 class="text-base font-extrabold text-slate-900 tracking-tight">Hapus Akun Mentor DU/DI</h3>
                <p id="remove-sup-title-name" class="text-xs text-rose-600 font-bold mt-0.5">Nama Mentor</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-remove-supervisor').classList.add('hidden')" class="p-1.5 text-slate-400 hover:text-slate-600 rounded-xl hover:bg-slate-100 transition cursor-pointer">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form id="form-remove-supervisor" method="POST" class="p-5 space-y-4">
            @csrf
            @method('DELETE')

            <div class="p-3 rounded-2xl bg-rose-50 border border-rose-200 text-xs text-rose-950">
                <p class="font-bold">Perhatian:</p>
                <p id="remove-sup-info-text" class="mt-0.5">Mentor ini saat ini sedang membimbing <span id="remove-sup-count" class="font-bold">0</span> siswa PKL.</p>
            </div>

            <div class="space-y-2">
                <label class="block text-xs font-bold text-slate-700">Pilih Penanganan Siswa Terkait:</label>
                
                <div id="remove-sup-opt-reassign-container" class="p-3 rounded-xl border border-slate-200 bg-slate-50 space-y-2">
                    <label class="flex items-center space-x-2 text-xs font-bold text-slate-800 cursor-pointer">
                        <input type="radio" name="handling_mode" value="reassign" id="radio-sup-reassign" checked onchange="toggleRemoveSupMode()" class="text-indigo-600">
                        <span>Pindahkan siswa ke mentor lain di perusahaan ini</span>
                    </label>
                    <select id="remove-sup-replacement-select" name="replacement_supervisor_id"
                            class="w-full text-xs p-2 rounded-lg bg-white border border-slate-200 font-semibold text-slate-800">
                        <!-- Populated with other supervisors -->
                    </select>
                </div>

                <div class="p-3 rounded-xl border border-slate-200 bg-slate-50">
                    <label class="flex items-center space-x-2 text-xs font-bold text-slate-800 cursor-pointer">
                        <input type="radio" name="handling_mode" value="detach" id="radio-sup-detach" onchange="toggleRemoveSupMode()" class="text-indigo-600">
                        <span>Lepas penugasan mentor (siswa tetap aktif di DU/DI ini tanpa mentor)</span>
                    </label>
                    <input type="hidden" id="remove-sup-confirm-detach" name="confirm_detach" value="0">
                </div>
            </div>

            <div class="flex items-center justify-end space-x-2 pt-2 border-t border-slate-100">
                <button type="button" onclick="document.getElementById('modal-remove-supervisor').classList.add('hidden')"
                        class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 transition cursor-pointer">
                    Batal
                </button>
                <button type="submit"
                        class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 transition shadow-xs cursor-pointer">
                    Hapus Mentor Sekarang
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Hidden Action Forms for Modal Buttons -->
<form id="form-unplot-from-modal" method="POST" class="hidden">
    @csrf
    @method('DELETE')
</form>

<form id="form-destroy-supervisor-from-modal" method="POST" class="hidden">
    @csrf
    @method('DELETE')
</form>

@include('adminsekolah.partials.transfer-plotting-modal', [
    'transferCompanies' => $allCompanies ?? $companies,
    'transferTeachers' => $allTeachers,
])

<!-- Data Semua Guru Sekolah untuk Pemilihan Cepat -->
<script id="all-teachers-data" type="application/json">
    {!! json_encode($allTeachers->map(fn($t) => [
        'id' => $t->id,
        'name' => $t->user->name ?? '-',
        'nip' => $t->nip ?? '',
        'email' => $t->user->email ?? '',
        'major_ids' => $t->majors->pluck('id')->toArray(),
        'major_codes' => $t->majors->pluck('code')->toArray(),
    ])) !!}
</script>

<script>
    let currentCompanyData = null;
    let currentCompanyTab = 'tab-profile';

    function syncReopenCompanyInputs(form) {
        if (!form || !currentCompanyData || !currentCompanyData.id) return;
        const fields = {
            _reopen_company_id: currentCompanyData.id,
            _reopen_company_tab: currentCompanyTab || 'tab-profile',
        };
        Object.entries(fields).forEach(([name, value]) => {
            let input = form.querySelector(`input[name="${name}"]`);
            if (!input) {
                input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                form.appendChild(input);
            }
            input.value = String(value);
        });
    }

    function getAllTeachers() {
        try {
            return JSON.parse(document.getElementById('all-teachers-data').textContent || '[]');
        } catch (e) {
            return [];
        }
    }

    function openAddCompanyModal() {
        document.getElementById('modal-add-company').classList.remove('hidden');
    }

    function toggleGpsFields() {
        const checked = document.getElementById('check-gps').checked;
        const fields = document.getElementById('gps-fields');
        if (checked) {
            fields.classList.remove('hidden');
        } else {
            fields.classList.add('hidden');
        }
    }

    function toggleEditGpsFields() {
        const checked = document.getElementById('edit-check-gps').checked;
        const fields = document.getElementById('edit-gps-fields');
        if (checked) {
            fields.classList.remove('hidden');
        } else {
            fields.classList.add('hidden');
        }
    }

    function toggleAllMajors(className, checked) {
        document.querySelectorAll('.' + className).forEach(el => {
            el.checked = checked;
        });
    }

    function switchCompanyTab(tabId) {
        currentCompanyTab = tabId || 'tab-profile';

        // Sembunyikan semua tab pane
        document.querySelectorAll('.company-tab-pane').forEach(el => el.classList.add('hidden'));

        // Reset style tombol tab
        document.querySelectorAll('.company-tab-btn').forEach(btn => {
            btn.className = "company-tab-btn px-3.5 py-2 rounded-xl text-slate-600 hover:text-slate-900 hover:bg-white/80 transition-all flex items-center space-x-1.5 shrink-0 cursor-pointer";
        });

        // Tampilkan pane aktif
        const activePane = document.getElementById(currentCompanyTab);
        if (activePane) activePane.classList.remove('hidden');

        // Beri style aktif pada tombol
        const activeBtn = document.getElementById('btn-' + currentCompanyTab);
        if (activeBtn) {
            activeBtn.className = "company-tab-btn px-3.5 py-2 rounded-xl bg-[#0B2B25] text-[#C6F26B] font-extrabold shadow-xs transition-all flex items-center space-x-1.5 shrink-0 cursor-pointer";
        }
    }

    function openEditCompanyModal(data, initialTab = 'tab-profile') {
        currentCompanyData = data;

        // Buka pada tab yang ditentukan (default: profil)
        switchCompanyTab(initialTab || 'tab-profile');

        // Judul modal
        document.getElementById('modal-company-title').textContent = data.name || 'Mitra DU/DI';

        // 1. Populasi Form Edit Profil
        const form = document.getElementById('form-edit-company');
        form.action = data.update_url;

        document.getElementById('edit-name').value = data.name || '';
        document.getElementById('edit-address').value = data.address || '';
        document.getElementById('edit-contact-person').value = data.contact_person || '';
        document.getElementById('edit-phone').value = data.phone || '';
        window.populateCompanyScheduleFields('edit', data);
        document.getElementById('edit-start-date').value = data.default_start_date || '';
        document.getElementById('edit-end-date').value = data.default_end_date || '';

        const isPklStartedCheck = document.getElementById('edit-check-is-pkl-started');
        if (isPklStartedCheck) {
            isPklStartedCheck.checked = Boolean(data.is_pkl_started);
        }

        const industryApprovalCheck = document.getElementById('edit-check-requires-industry-approval');
        if (industryApprovalCheck) {
            industryApprovalCheck.checked = data.requires_industry_approval !== undefined ? !!data.requires_industry_approval : true;
        }

        const gpsCheck = document.getElementById('edit-check-gps');
        gpsCheck.checked = !!data.gps_enabled;
        document.getElementById('edit-lat-in').value = data.latitude !== null ? data.latitude : '';
        document.getElementById('edit-lng-in').value = data.longitude !== null ? data.longitude : '';
        document.getElementById('edit-radius-in').value = data.radius_meters || 100;
        toggleEditGpsFields();
        if (window.VokaGeofenceMinimap) {
            window.VokaGeofenceMinimap.hide('admin-edit-company');
            window.VokaGeofenceMinimap.sync('admin-edit-company');
        }

        document.querySelectorAll('.edit-major-check').forEach(el => {
            el.checked = false;
        });
        if (Array.isArray(data.major_ids)) {
            data.major_ids.forEach(id => {
                const el = document.getElementById('edit-major-' + id);
                if (el) el.checked = true;
            });
        }

        // 2. Populasi Tab Siswa PKL
        const students = Array.isArray(data.students) ? data.students : [];
        document.getElementById('modal-badge-student-count').textContent = students.length;

        const studentTbody = document.getElementById('modal-student-tbody');
        const studentCards = document.getElementById('modal-student-cards');
        const studentsListWrap = document.getElementById('modal-students-list-wrap');
        const studentsEmpty = document.getElementById('modal-students-empty');
        studentTbody.innerHTML = '';
        if (studentCards) studentCards.innerHTML = '';

        const escHtml = (v) => String(v ?? '').replace(/[&<>"']/g, (m) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[m]));

        if (students.length > 0) {
            studentsEmpty.classList.add('hidden');
            if (studentsListWrap) studentsListWrap.classList.remove('hidden');

            students.forEach((st, index) => {
                const nameSafe = escHtml(st.name || '-');
                const initialSafe = escHtml((st.name || '?').charAt(0));
                const nisnSafe = escHtml(st.nisn || '-');
                const classSafe = escHtml(st.class || '-');
                const teacherSafe = escHtml(st.teacher_name || '-');
                const supervisorSafe = escHtml(st.supervisor_name || '-');
                const statusSafe = escHtml(st.status || '-');
                const dateRangeSafe = escHtml(st.date_range_label || '-');
                const unplotUrlSafe = escHtml(st.unplot_url || '');

                const statusClass = (() => {
                    switch (st.computed_status) {
                        case 'completed':
                            return 'bg-blue-50 text-blue-700 border-blue-200';
                        case 'withdrawn':
                            return 'bg-rose-50 text-rose-700 border-rose-200';
                        case 'pending_start':
                            return 'bg-amber-50 text-amber-700 border-amber-200';
                        default:
                            return 'bg-emerald-50 text-emerald-700 border-emerald-200';
                    }
                })();

                const transferBtnDesktop = st.can_transfer
                    ? `<button type="button" onclick="openTransferFromCompanyModal(${index})"
                               class="px-2 py-1 rounded-lg bg-amber-50 text-amber-800 text-[10px] font-bold border border-amber-200 hover:bg-amber-100 transition cursor-pointer"
                               title="Pindahkan siswa ke perusahaan mitra lain mulai tanggal tertentu">
                           Pindah DU/DI
                       </button>`
                    : '';

                const transferBtnMobile = st.can_transfer
                    ? `<button type="button" onclick="openTransferFromCompanyModal(${index})"
                               class="px-2.5 py-2 rounded-xl bg-amber-50 text-amber-800 text-[11px] font-bold border border-amber-200 hover:bg-amber-100 transition cursor-pointer text-center">
                           Pindah DU/DI
                       </button>`
                    : '';

                const tr = document.createElement('tr');
                tr.className = "hover:bg-slate-50/70 transition-colors";
                tr.innerHTML = `
                    <td class="py-3 px-4">
                        <div class="flex items-center space-x-2.5">
                            <div class="w-7 h-7 rounded-lg bg-indigo-50 text-indigo-700 font-bold text-xs flex items-center justify-center shrink-0">
                                ${initialSafe}
                            </div>
                            <div class="min-w-0">
                                <span class="font-bold text-slate-900 block truncate">${nameSafe}</span>
                                <span class="text-[10px] text-slate-400 font-mono block">NISN: ${nisnSafe}</span>
                                <span class="text-[10px] text-indigo-600 font-mono font-semibold block">${dateRangeSafe}</span>
                            </div>
                        </div>
                    </td>
                    <td class="py-3 px-3">
                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200/60">
                            ${classSafe}
                        </span>
                    </td>
                    <td class="py-3 px-3">
                        <span class="font-semibold text-slate-800 block text-xs">${teacherSafe}</span>
                    </td>
                    <td class="py-3 px-3">
                        <span class="font-medium text-slate-700 block text-xs">${supervisorSafe}</span>
                    </td>
                    <td class="py-3 px-3 text-center">
                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[9px] font-bold border ${statusClass}">
                            ${statusSafe}
                        </span>
                    </td>
                    <td class="py-3 px-4 text-right whitespace-nowrap space-x-1">
                        <button type="button" onclick="openSingleReassignModal(${index})"
                                class="px-2 py-1 rounded-lg bg-indigo-50 text-indigo-700 text-[10px] font-bold border border-indigo-200 hover:bg-indigo-100 transition cursor-pointer"
                                title="Edit jadwal magang atau ganti pembimbing siswa ini">
                            Edit &amp; Pembimbing
                        </button>
                        ${transferBtnDesktop}
                        <button type="button" data-url="${unplotUrlSafe}" data-name="${nameSafe}" onclick="submitUnplot(this.dataset.url, this.dataset.name)"
                                class="px-2 py-1 rounded-lg bg-rose-50 text-rose-700 text-[10px] font-bold border border-rose-200 hover:bg-rose-100 transition cursor-pointer"
                                title="Batalkan penugasan siswa dari mitra ini">
                            Unplot
                        </button>
                    </td>
                `;
                studentTbody.appendChild(tr);

                if (studentCards) {
                    const card = document.createElement('div');
                    card.className = "rounded-2xl border border-slate-200/80 bg-white p-3.5 space-y-2.5 shadow-2xs";
                    card.innerHTML = `
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <div class="w-8 h-8 rounded-xl bg-indigo-50 text-indigo-700 font-bold text-xs flex items-center justify-center shrink-0">
                                    ${initialSafe}
                                </div>
                                <div class="min-w-0">
                                    <p class="font-bold text-slate-900 text-xs truncate">${nameSafe}</p>
                                    <p class="text-[10px] text-slate-400 font-mono">NISN: ${nisnSafe}</p>
                                </div>
                            </div>
                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold border shrink-0 ${statusClass}">
                                ${statusSafe}
                            </span>
                        </div>
                        <div class="grid grid-cols-1 gap-1.5 text-[11px] bg-slate-50/80 rounded-xl p-2.5 border border-slate-100">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-slate-400 font-semibold">Kelas</span>
                                <span class="font-bold text-indigo-700 text-right">${classSafe}</span>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-slate-400 font-semibold">Jadwal PKL</span>
                                <span class="font-mono font-bold text-indigo-700 text-right">${dateRangeSafe}</span>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-slate-400 font-semibold">Guru Pembimbing</span>
                                <span class="font-semibold text-slate-800 text-right">${teacherSafe}</span>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-slate-400 font-semibold">Mentor DU/DI</span>
                                <span class="font-medium text-slate-700 text-right">${supervisorSafe}</span>
                            </div>
                        </div>
                        <div class="grid ${st.can_transfer ? 'grid-cols-3' : 'grid-cols-2'} gap-2 pt-0.5">
                            <button type="button" onclick="openSingleReassignModal(${index})"
                                    class="px-2.5 py-2 rounded-xl bg-indigo-50 text-indigo-700 text-[11px] font-bold border border-indigo-200 hover:bg-indigo-100 transition cursor-pointer text-center">
                                Edit &amp; Pembimbing
                            </button>
                            ${transferBtnMobile}
                            <button type="button" data-url="${unplotUrlSafe}" data-name="${nameSafe}" onclick="submitUnplot(this.dataset.url, this.dataset.name)"
                                    class="px-2.5 py-2 rounded-xl bg-rose-50 text-rose-700 text-[11px] font-bold border border-rose-200 hover:bg-rose-100 transition cursor-pointer text-center">
                                Unplot
                            </button>
                        </div>
                    `;
                    studentCards.appendChild(card);
                }
            });
        } else {
            if (studentsListWrap) studentsListWrap.classList.add('hidden');
            studentsEmpty.classList.remove('hidden');
        }

        // 3. Populasi Tab Guru Pembimbing
        const teachers = Array.isArray(data.teachers) ? data.teachers : [];
        document.getElementById('modal-badge-teacher-count').textContent = teachers.length;

        const teacherContainer = document.getElementById('modal-teacher-container');
        const teachersEmpty = document.getElementById('modal-teachers-empty');
        const teacherSearchWrap = document.getElementById('modal-teacher-search-wrap');
        const teacherSearchInput = document.getElementById('modal-teacher-search');
        const teachersNoMatch = document.getElementById('modal-teachers-no-match');
        teacherContainer.innerHTML = '';
        if (teacherSearchInput) teacherSearchInput.value = '';
        if (teachersNoMatch) teachersNoMatch.classList.add('hidden');

        if (teachers.length > 0) {
            teachersEmpty.classList.add('hidden');
            teacherContainer.classList.remove('hidden');
            if (teacherSearchWrap) teacherSearchWrap.classList.remove('hidden');

            teachers.forEach(tc => {
                const card = document.createElement('div');
                card.className = "company-teacher-card p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 flex items-start space-x-3";
                card.setAttribute('data-teacher-search', `${tc.name} ${tc.nip || ''} ${tc.email || ''}`.toLowerCase());
                card.innerHTML = `
                    <div class="w-9 h-9 rounded-xl bg-blue-100 text-blue-700 flex items-center justify-center font-bold text-xs shrink-0">
                        ${tc.name.charAt(0)}
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between">
                            <span class="font-bold text-slate-900 block text-xs truncate">${tc.name}</span>
                        </div>
                        <span class="text-[10px] text-slate-400 font-mono block">NIP: ${tc.nip || '-'}</span>
                        <div class="flex items-center space-x-2 mt-1 text-[11px] text-slate-500">
                            <span>${tc.email}</span>
                            ${tc.phone ? `<span>&bull; ${tc.phone}</span>` : ''}
                        </div>
                        <div class="flex items-center justify-between mt-2.5 pt-2 border-t border-slate-200/60">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-extrabold bg-blue-50 text-blue-700 border border-blue-200/80">
                                Membimbing ${tc.student_count} Siswa di DU/DI ini
                            </span>
                            <button type="button" onclick="openReplaceTeacherModal(${tc.id}, '${tc.name.replace(/'/g, "\\'")}', ${tc.student_count})"
                                    class="inline-flex items-center px-2.5 py-1 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-[10px] font-bold transition shadow-xs cursor-pointer">
                                Ganti Guru Ini
                            </button>
                        </div>
                    </div>
                `;
                teacherContainer.appendChild(card);
            });
        } else {
            teacherContainer.classList.add('hidden');
            teachersEmpty.classList.remove('hidden');
            if (teacherSearchWrap) teacherSearchWrap.classList.add('hidden');
        }

        // 4. Populasi Tab Mentor DU/DI
        const supervisors = Array.isArray(data.supervisors) ? data.supervisors : [];
        document.getElementById('modal-badge-mentor-count').textContent = supervisors.length;

        const mentorContainer = document.getElementById('modal-mentor-container');
        const mentorsEmpty = document.getElementById('modal-mentors-empty');
        mentorContainer.innerHTML = '';

        if (supervisors.length > 0) {
            mentorsEmpty.classList.add('hidden');
            mentorContainer.classList.remove('hidden');

            supervisors.forEach((sup, index) => {
                const card = document.createElement('div');
                card.className = "p-3 rounded-2xl bg-white border border-slate-200 flex items-center justify-between gap-3";
                card.innerHTML = `
                    <div class="flex items-center space-x-3 min-w-0">
                        <div class="w-8 h-8 rounded-xl bg-emerald-100 text-emerald-800 font-bold text-xs flex items-center justify-center shrink-0">
                            ${sup.name.charAt(0)}
                        </div>
                        <div class="min-w-0">
                            <div class="flex items-center space-x-1.5 flex-wrap">
                                <span class="font-bold text-slate-900 text-xs block truncate">${sup.name}</span>
                                <span class="text-[9px] font-semibold px-1.5 py-0.2 rounded bg-slate-100 text-slate-600 border border-slate-200">
                                    ${sup.position}
                                </span>
                                <span class="text-[9px] font-extrabold px-1.5 py-0.2 rounded ${sup.has_students ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-500'}">
                                    ${sup.student_count} Siswa
                                </span>
                            </div>
                            <span class="text-[11px] text-slate-400 font-mono block truncate">${sup.email} ${sup.phone ? '&bull; ' + sup.phone : ''}</span>
                        </div>
                    </div>

                    <div class="flex items-center space-x-1.5 shrink-0">
                        <button type="button" onclick="openEditSupervisorModal(${index})"
                                class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200 border border-slate-200 text-[10px] font-bold transition cursor-pointer"
                                title="Edit data profil & akun login mentor">
                            Edit
                        </button>
                        <button type="button" onclick="handleDestroySupervisor(${index})"
                                class="px-2.5 py-1 rounded-lg bg-rose-50 text-rose-700 hover:bg-rose-100 border border-rose-200 text-[10px] font-bold transition cursor-pointer"
                                title="Hapus akun mentor ini">
                            Hapus
                        </button>
                    </div>
                `;
                mentorContainer.appendChild(card);
            });
        } else {
            mentorContainer.classList.add('hidden');
            mentorsEmpty.classList.remove('hidden');
        }

        // Set action URL form tambah mentor baru
        document.getElementById('form-add-supervisor-to-company').action = data.store_supervisor_url;

        // Buka Modal
        document.getElementById('modal-edit-company').classList.remove('hidden');
    }

    let currentSingleStudent = null;
    let batchExcludedTeacherId = null;

    function renderBatchTeacherOptions() {
        if (!currentCompanyData) return;
        const tSelect = document.getElementById('batch-teacher-select');
        tSelect.innerHTML = '<option value="">-- Pilih Guru Pengganti --</option>';

        const showAll = document.getElementById('batch-toggle-all-teachers').checked;
        const companyMajorIds = Array.isArray(currentCompanyData.major_ids) ? currentCompanyData.major_ids : [];
        const allTeachers = getAllTeachers();

        let filteredTeachers = allTeachers;
        if (batchExcludedTeacherId) {
            filteredTeachers = filteredTeachers.filter(t => Number(t.id) !== Number(batchExcludedTeacherId));
        }

        if (!showAll && companyMajorIds.length > 0) {
            filteredTeachers = filteredTeachers.filter(t => {
                const tMajorIds = Array.isArray(t.major_ids) ? t.major_ids : [];
                return tMajorIds.length === 0 || tMajorIds.some(id => companyMajorIds.includes(id));
            });
        }

        if (filteredTeachers.length === 0) {
            const opt = document.createElement('option');
            opt.value = "";
            opt.textContent = "(Tidak ada guru di jurusan ini — centang 'Tampilkan semua jurusan')";
            tSelect.appendChild(opt);
        } else {
            filteredTeachers.forEach(t => {
                const opt = document.createElement('option');
                opt.value = t.id;
                const majorText = (t.major_codes && t.major_codes.length > 0) 
                    ? `[${t.major_codes.join(', ')}]` 
                    : '[Lintas Jurusan]';
                opt.textContent = `${t.name} ${majorText} (${t.email})`;
                tSelect.appendChild(opt);
            });
        }
    }

    function filterModalTeachers() {
        const input = document.getElementById('modal-teacher-search');
        const noMatch = document.getElementById('modal-teachers-no-match');
        const cards = document.querySelectorAll('#modal-teacher-container .company-teacher-card');
        if (!input) return;
        const q = input.value.trim().toLowerCase();
        let visible = 0;
        cards.forEach(card => {
            const hay = card.getAttribute('data-teacher-search') || '';
            const show = !q || hay.includes(q);
            card.classList.toggle('hidden', !show);
            if (show) visible++;
        });
        if (noMatch) {
            noMatch.classList.toggle('hidden', cards.length === 0 || visible > 0);
        }
    }

    function renderSingleTeacherOptions() {
        if (!currentSingleStudent) return;
        const st = currentSingleStudent;
        const tSelect = document.getElementById('single-reassign-teacher-select');
        tSelect.innerHTML = '';

        const showAll = document.getElementById('single-toggle-all-teachers').checked;
        const allTeachers = getAllTeachers();

        let filteredTeachers = allTeachers;
        if (!showAll && st.major_id) {
            filteredTeachers = filteredTeachers.filter(t => {
                const tMajorIds = Array.isArray(t.major_ids) ? t.major_ids : [];
                return tMajorIds.length === 0 || tMajorIds.includes(Number(st.major_id));
            });
        }

        if (filteredTeachers.length === 0) {
            const opt = document.createElement('option');
            opt.value = "";
            opt.textContent = "(Tidak ada guru di jurusan ini — centang 'Tampilkan semua jurusan')";
            tSelect.appendChild(opt);
        } else {
            filteredTeachers.forEach(t => {
                const opt = document.createElement('option');
                opt.value = t.id;
                const majorText = (t.major_codes && t.major_codes.length > 0) 
                    ? `[${t.major_codes.join(', ')}]` 
                    : '[Lintas Jurusan]';
                opt.textContent = `${t.name} ${majorText} (${t.email})`;
                if (Number(t.id) === Number(st.teacher_id)) opt.selected = true;
                tSelect.appendChild(opt);
            });
        }
    }

    function openSingleReassignModal(studentIndex) {
        if (!currentCompanyData || !currentCompanyData.students) return;
        const st = currentCompanyData.students[studentIndex];
        if (!st) return;

        currentSingleStudent = st;
        document.getElementById('single-reassign-student-name').textContent = `${st.name} (NISN: ${st.nisn}) - ${st.class}`;
        document.getElementById('single-major-hint').textContent = `Jurusan ${st.major || '-'}`;
        document.getElementById('single-toggle-all-teachers').checked = false;
        document.getElementById('single-reassign-start-date').value = st.start_date || '';
        document.getElementById('single-reassign-end-date').value = st.end_date || '';

        renderSingleTeacherOptions();

        // Populate supervisors
        const sSelect = document.getElementById('single-reassign-supervisor-select');
        sSelect.innerHTML = '<option value="">(Belum Ada / Lepas Mentor DU/DI)</option>';
        if (Array.isArray(currentCompanyData.supervisors)) {
            currentCompanyData.supervisors.forEach(s => {
                const opt = document.createElement('option');
                opt.value = s.id;
                opt.textContent = `${s.name} - ${s.position}`;
                if (Number(s.id) === Number(st.supervisor_id)) opt.selected = true;
                sSelect.appendChild(opt);
            });
        }

        const form = document.getElementById('form-single-reassign');
        form.action = st.reassign_url;

        document.getElementById('modal-single-reassign').classList.remove('hidden');
    }

    function openTransferFromCompanyModal(studentIndex) {
        if (!currentCompanyData || !currentCompanyData.students) return;
        const st = currentCompanyData.students[studentIndex];
        if (!st || !window.openTransferPlottingModal) return;

        window.openTransferPlottingModal({
            student_name: st.name,
            nisn: st.nisn,
            class_name: st.class,
            major_id: st.major_id,
            major_code: st.major,
            company_id: st.company_id || currentCompanyData.id,
            company_name: currentCompanyData.name,
            date_range_label: st.date_range_label,
            start_date: st.start_date,
            teacher_id: st.teacher_id,
            transfer_url: st.transfer_url,
        });
    }

    function openBatchReassignModal() {
        if (!currentCompanyData) return;

        batchExcludedTeacherId = null;
        document.getElementById('batch-reassign-modal-title').textContent = "Ganti Pembimbing Massal";
        document.getElementById('batch-reassign-company-name').textContent = currentCompanyData.name;
        document.getElementById('batch-notice-box').classList.add('hidden');
        document.getElementById('batch-filter-teacher-id').value = '';
        document.getElementById('batch-filter-supervisor-id').value = '';

        const majorCodes = Array.isArray(currentCompanyData.major_codes) && currentCompanyData.major_codes.length > 0 
            ? currentCompanyData.major_codes.join(', ') 
            : 'Lintas Jurusan';
        document.getElementById('batch-major-hint').textContent = `Jurusan: ${majorCodes}`;
        document.getElementById('batch-toggle-all-teachers').checked = false;

        const targetSelect = document.getElementById('batch-target-type-select');
        targetSelect.value = 'teacher';
        targetSelect.disabled = false;
        handleBatchTargetChange();

        renderBatchTeacherOptions();

        // Populate supervisors
        const sSelect = document.getElementById('batch-supervisor-select');
        sSelect.innerHTML = '<option value="">(Lepas Penugasan Mentor DU/DI)</option>';
        if (Array.isArray(currentCompanyData.supervisors)) {
            currentCompanyData.supervisors.forEach(s => {
                const opt = document.createElement('option');
                opt.value = s.id;
                opt.textContent = `${s.name} - ${s.position}`;
                sSelect.appendChild(opt);
            });
        }

        const form = document.getElementById('form-batch-reassign');
        form.action = currentCompanyData.batch_reassign_url;

        document.getElementById('modal-batch-reassign').classList.remove('hidden');
    }

    function openReplaceTeacherModal(teacherId, teacherName, studentCount) {
        if (!currentCompanyData) return;

        batchExcludedTeacherId = teacherId;
        document.getElementById('batch-reassign-modal-title').textContent = "Ganti Guru Pembimbing";
        document.getElementById('batch-reassign-company-name').textContent = currentCompanyData.name;

        const majorCodes = Array.isArray(currentCompanyData.major_codes) && currentCompanyData.major_codes.length > 0 
            ? currentCompanyData.major_codes.join(', ') 
            : 'Lintas Jurusan';
        document.getElementById('batch-major-hint').textContent = `Jurusan: ${majorCodes}`;
        document.getElementById('batch-toggle-all-teachers').checked = false;

        const noticeBox = document.getElementById('batch-notice-box');
        noticeBox.classList.remove('hidden');
        document.getElementById('batch-notice-text').innerHTML = `Memindahkan <b>${studentCount} siswa</b> di ${currentCompanyData.name} yang saat ini dibimbing oleh <b>${teacherName}</b> ke guru pembimbing baru.`;

        document.getElementById('batch-filter-teacher-id').value = teacherId;
        document.getElementById('batch-filter-supervisor-id').value = '';

        const targetSelect = document.getElementById('batch-target-type-select');
        targetSelect.value = 'teacher';
        targetSelect.disabled = false;
        handleBatchTargetChange();

        renderBatchTeacherOptions();

        const form = document.getElementById('form-batch-reassign');
        form.action = currentCompanyData.batch_reassign_url;

        document.getElementById('modal-batch-reassign').classList.remove('hidden');
    }

    function handleBatchTargetChange() {
        const type = document.getElementById('batch-target-type-select').value;
        const fieldT = document.getElementById('batch-field-teacher');
        const fieldS = document.getElementById('batch-field-supervisor');

        if (type === 'teacher') {
            fieldT.classList.remove('hidden');
            fieldS.classList.add('hidden');
            document.getElementById('batch-teacher-select').required = true;
        } else if (type === 'supervisor') {
            fieldT.classList.add('hidden');
            fieldS.classList.remove('hidden');
            document.getElementById('batch-teacher-select').required = false;
        } else {
            fieldT.classList.remove('hidden');
            fieldS.classList.remove('hidden');
            document.getElementById('batch-teacher-select').required = true;
        }
    }

    function openEditSupervisorModal(index) {
        if (!currentCompanyData || !currentCompanyData.supervisors) return;
        const sup = currentCompanyData.supervisors[index];
        if (!sup) return;

        document.getElementById('edit-sup-name').value = sup.name || '';
        document.getElementById('edit-sup-email').value = sup.email || '';
        document.getElementById('edit-sup-position').value = sup.position || '';
        document.getElementById('edit-sup-phone').value = sup.phone || '';
        document.getElementById('edit-sup-password').value = '';

        const form = document.getElementById('form-edit-supervisor');
        form.action = sup.update_url;

        document.getElementById('modal-edit-supervisor').classList.remove('hidden');
    }

    function handleDestroySupervisor(index) {
        if (!currentCompanyData || !currentCompanyData.supervisors) return;
        const sup = currentCompanyData.supervisors[index];
        if (!sup) return;

        if (!sup.has_students) {
            if (confirm(`Hapus akun mentor DU/DI "${sup.name}"?`)) {
                const form = document.getElementById('form-destroy-supervisor-from-modal');
                form.action = sup.destroy_url;
                syncReopenCompanyInputs(form);
                form.submit();
            }
            return;
        }

        // Has students: open safe removal modal
        document.getElementById('remove-sup-title-name').textContent = sup.name;
        document.getElementById('remove-sup-count').textContent = sup.student_count;

        const others = currentCompanyData.supervisors.filter(s => s.id !== sup.id);
        const reassignContainer = document.getElementById('remove-sup-opt-reassign-container');
        const selectReplacement = document.getElementById('remove-sup-replacement-select');

        selectReplacement.innerHTML = '';
        if (others.length > 0) {
            reassignContainer.classList.remove('hidden');
            others.forEach(s => {
                const opt = document.createElement('option');
                opt.value = s.id;
                opt.textContent = `${s.name} (${s.position})`;
                selectReplacement.appendChild(opt);
            });
            document.getElementById('radio-sup-reassign').checked = true;
        } else {
            reassignContainer.classList.add('hidden');
            document.getElementById('radio-sup-detach').checked = true;
        }

        toggleRemoveSupMode();

        const form = document.getElementById('form-remove-supervisor');
        form.action = sup.destroy_url;

        document.getElementById('modal-remove-supervisor').classList.remove('hidden');
    }

    function toggleRemoveSupMode() {
        const isDetach = document.getElementById('radio-sup-detach').checked;
        const sel = document.getElementById('remove-sup-replacement-select');
        const confirmDetach = document.getElementById('remove-sup-confirm-detach');

        if (isDetach) {
            if (sel) sel.disabled = true;
            confirmDetach.value = '1';
        } else {
            if (sel) sel.disabled = false;
            confirmDetach.value = '0';
        }
    }

    function submitUnplot(url, studentName) {
        if (confirm(`Batalkan penugasan PKL siswa "${studentName}" dari mitra industri ini?`)) {
            const form = document.getElementById('form-unplot-from-modal');
            form.action = url;
            syncReopenCompanyInputs(form);
            form.submit();
        }
    }

    function submitDestroySupervisor(url, mentorName) {
        if (confirm(`Hapus akun mentor lapangan "${mentorName}"?`)) {
            const form = document.getElementById('form-destroy-supervisor-from-modal');
            form.action = url;
            syncReopenCompanyInputs(form);
            form.submit();
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        [
            'form-edit-company',
            'form-add-supervisor-to-company',
            'form-single-reassign',
            'form-batch-reassign',
            'form-edit-supervisor',
            'form-remove-supervisor',
            'form-transfer-plotting',
        ].forEach((formId) => {
            const form = document.getElementById(formId);
            if (form) {
                form.addEventListener('submit', () => syncReopenCompanyInputs(form));
            }
        });

        const companyModalMap = @json($companyModalMap);
        const reopenCompanyId = @json($reopenCompanyId ?? session('reopen_company_id') ?? old('_reopen_company_id'));
        const reopenCompanyTab = @json($reopenCompanyTab ?? session('reopen_company_tab') ?? old('_reopen_company_tab') ?? 'tab-profile');

        if (reopenCompanyId && companyModalMap[String(reopenCompanyId)]) {
            openEditCompanyModal(companyModalMap[String(reopenCompanyId)], reopenCompanyTab);
            const currentUrl = new URL(window.location.href);
            if (currentUrl.searchParams.has('edit_company') || currentUrl.searchParams.has('tab')) {
                currentUrl.searchParams.delete('edit_company');
                currentUrl.searchParams.delete('tab');
                window.history.replaceState({}, '', currentUrl.toString());
            }
        }
    });
</script>
@endsection
