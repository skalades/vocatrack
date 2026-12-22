@extends('layouts.app')

@section('page_title', 'Master Data Guru Pembimbing')
@section('page_subtitle', 'Kelola akun guru pembimbing PKL sekolah dan pantau alokasi siswa binaan')

@section('content')
<div class="w-full space-y-6">

    <!-- Enterprise Hero Banner -->
    <x-page-header 
        title="Daftar Guru Pembimbing PKL" 
        subtitle="Guru yang bertugas membimbing di lapangan, memantau absensi real-time, memverifikasi jurnal tingkat dua, dan mengevaluasi nilai sekolah."
        badge="MANAJEMEN SEKOLAH"
    >
        <a href="{{ route('adminsekolah.teachers.export', request()->only(['search', 'major'])) }}" 
           class="inline-flex items-center justify-center font-bold rounded-xl transition-all shadow-xs cursor-pointer bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 px-3 py-1.5 text-xs"
           title="Unduh data akun & login guru pembimbing lengkap dengan sheet per jurusan dalam format Excel (.xlsx)">
            <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            <span>Ekspor Akun (Excel)</span>
        </a>
        <a href="{{ route('adminsekolah.teachers.export-leadership', request()->only(['search', 'major'])) }}" 
           class="inline-flex items-center justify-center font-bold rounded-xl transition-all shadow-xs cursor-pointer bg-white hover:bg-emerald-50 text-emerald-800 border border-emerald-200 px-3 py-1.5 text-xs"
           title="Unduh data akun login & format WA khusus Kepala Program (Kajur) dan Wali Kelas (.xlsx)">
            <svg class="w-4 h-4 mr-1.5 stroke-[2] text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            <span>Ekspor Kajur &amp; Wali Kelas (Excel)</span>
        </a>
        <x-button type="button" variant="primary" size="sm" onclick="document.getElementById('modal-add-teacher').classList.remove('hidden')">
            <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
            <span>+ Tambah Guru Pembimbing</span>
        </x-button>
    </x-page-header>

    <!-- Top KPI Metrics -->
    <div class="admin-kpi-grid grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4">
        <x-stat-card 
            title="Total Guru Pembimbing" 
            :value="$totalTeachers" 
            subtitle="Tenaga pendidik pembimbing di sekolah"
            color="indigo"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card 
            title="Total Alokasi Siswa" 
            :value="$totalPlotted . ' Siswa'" 
            subtitle="Siswa dalam bimbingan aktif"
            color="emerald"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card 
            title="Rata-rata Rasio Bimbingan" 
            :value="$avgPlotted . ' Siswa/Guru'" 
            subtitle="Beban rata-rata bimbingan"
            color="blue"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card 
            title="Pembimbing Aktif Lapangan" 
            :value="$activeTeachersCount" 
            subtitle="Memiliki siswa binaan aktif"
            :color="$activeTeachersCount > 0 ? 'emerald' : 'amber'"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </x-slot:icon>
        </x-stat-card>
    </div>

    <!-- Table Card -->
    <x-card noPadding>
        <!-- Table Search Toolbar -->
        @php
            $teacherFilterCount = (request()->filled('major') && request('major') !== 'all') ? 1 : 0;
        @endphp
        <div class="p-3 sm:p-5 bg-white border-b border-slate-100 flex flex-col gap-2.5">
            <form method="GET" action="{{ route('adminsekolah.teachers') }}" id="teacher-filter-form" class="space-y-2.5">
                <div class="flex items-center gap-2">
                    <div class="relative flex-1 min-w-0">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        </div>
                        <input type="text"
                               name="search"
                               id="teacher-search-input"
                               value="{{ request('search') }}"
                               placeholder="Cari guru, NIP, email, HP..."
                               autocomplete="off"
                               class="w-full text-xs font-semibold pl-9 pr-8 py-2.5 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 placeholder-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 transition-all">
                        @if(request()->filled('search'))
                            <a href="{{ route('adminsekolah.teachers', request()->only('major')) }}"
                               class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-slate-400 hover:text-slate-600"
                               title="Hapus kata kunci pencarian">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            </a>
                        @endif
                    </div>

                    <button type="submit" class="px-3.5 py-2.5 rounded-xl bg-[#0B2B25] hover:bg-[#071E1A] text-[#C6F26B] text-xs font-extrabold transition-colors shadow-xs cursor-pointer shrink-0">
                        Cari
                    </button>

                    <button type="button"
                            onclick="document.getElementById('teacher-filter-advanced').classList.toggle('is-open')"
                            class="admin-mobile-flex items-center gap-1 px-2.5 py-2.5 rounded-xl border text-xs font-bold shrink-0 cursor-pointer {{ $teacherFilterCount > 0 ? 'bg-[#0B2B25] text-[#C6F26B] border-[#0B2B25]' : 'bg-slate-50 text-slate-700 border-slate-200' }}"
                            title="Filter Jurusan & Ekspor">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
                    </button>
                </div>

                <div id="teacher-filter-advanced" class="admin-filter-panel grid-cols-1 lg:grid-cols-12 gap-2.5 items-center pt-1 lg:pt-0">
                    <div class="lg:col-span-4 flex items-center gap-2">
                        <select name="major" onchange="this.form.submit()"
                                class="w-full text-xs font-bold px-3 py-2.5 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600">
                            <option value="all" {{ ($selectedMajor ?? 'all') === 'all' ? 'selected' : '' }}>Semua Jurusan</option>
                            <option value="lintas" {{ ($selectedMajor ?? '') === 'lintas' ? 'selected' : '' }}>Lintas Jurusan</option>
                            @foreach($majors as $m)
                                <option value="{{ $m->id }}" {{ ($selectedMajor ?? '') == $m->id ? 'selected' : '' }}>
                                    {{ $m->code }} - {{ $m->name }}
                                </option>
                            @endforeach
                        </select>
                        @if(request()->filled('search') || (request()->filled('major') && request('major') !== 'all'))
                            <a href="{{ route('adminsekolah.teachers') }}" class="px-3 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-bold transition-colors shrink-0">
                                Reset
                            </a>
                        @endif
                    </div>

                    <div class="lg:col-span-8 flex flex-wrap items-center justify-start lg:justify-end gap-2">
                        <span class="text-xs text-slate-500 font-semibold whitespace-nowrap hidden xl:inline">
                            {{ $teachers->total() }} {{ (request()->filled('search') || (request()->filled('major') && request('major') !== 'all')) ? 'Guru Ditemukan' : 'Guru' }}
                        </span>
                        <a href="{{ route('adminsekolah.teachers.export-leadership', array_merge(request()->only(['search', 'major']), ['role' => 'kajur'])) }}"
                           class="inline-flex items-center gap-1 px-2.5 py-2 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-xs font-bold transition-all shadow-xs shrink-0 cursor-pointer">
                            <span>Ekspor Kajur</span>
                        </a>
                        <a href="{{ route('adminsekolah.teachers.export-leadership', array_merge(request()->only(['search', 'major']), ['role' => 'walikelas'])) }}"
                           class="inline-flex items-center gap-1 px-2.5 py-2 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-xs font-bold transition-all shadow-xs shrink-0 cursor-pointer">
                            <span>Ekspor Wali Kelas</span>
                        </a>
                        <a href="{{ route('adminsekolah.teachers.export', request()->only(['search', 'major'])) }}"
                           class="inline-flex items-center gap-1 px-2.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition-all shadow-xs shrink-0 cursor-pointer">
                            <span>Ekspor Akun Guru</span>
                        </a>
                    </div>
                </div>
            </form>
        </div>

        {{-- Adaptive Mobile & Tablet Card Grid --}}
        <div class="admin-mobile-grid grid-cols-1 sm:grid-cols-2 gap-2.5 p-3 sm:p-4">
            @forelse($teachers as $t)
                <div class="rounded-2xl border border-slate-200/80 bg-white p-3.5 space-y-2.5 shadow-2xs flex flex-col justify-between">
                    <div class="space-y-2">
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <div class="w-9 h-9 rounded-xl bg-emerald-50 border border-emerald-100 text-emerald-700 font-black text-xs flex items-center justify-center shrink-0">
                                    {{ substr($t->user->name, 0, 1) }}
                                </div>
                                <div class="min-w-0">
                                    <h4 class="font-bold text-slate-900 text-xs truncate">{{ $t->user->name }}</h4>
                                    <p class="text-[10.5px] font-mono text-slate-500 truncate">NIP: {{ $t->nip ?? '-' }}</p>
                                </div>
                            </div>
                            <x-badge variant="indigo" size="xs">{{ $t->studentPkls->count() }} Siswa</x-badge>
                        </div>

                        <div class="flex flex-wrap gap-1">
                            @forelse($t->majors as $mj)
                                <span class="px-1.5 py-0.5 rounded text-[9.5px] font-extrabold bg-indigo-50 text-indigo-700 border border-indigo-200/60">{{ $mj->code }}</span>
                            @empty
                                <span class="px-1.5 py-0.5 rounded text-[9.5px] font-semibold bg-slate-100 text-slate-600 border border-slate-200">Lintas Jurusan</span>
                            @endforelse
                            @if($t->is_wakasek)
                                <span class="px-1.5 py-0.5 rounded text-[9.5px] font-bold bg-purple-50 text-purple-700 border border-purple-200/70">Wakasek</span>
                            @endif
                            @foreach($t->headedMajors as $hm)
                                <span class="px-1.5 py-0.5 rounded text-[9.5px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200/70">Kajur {{ $hm->code }}</span>
                            @endforeach
                            @foreach($t->homeroomClasses as $hc)
                                <span class="px-1.5 py-0.5 rounded text-[9.5px] font-bold bg-amber-50 text-amber-800 border border-amber-200/70">Wali: {{ $hc->name }}</span>
                            @endforeach
                        </div>

                        <div class="text-[10.5px] bg-slate-50 rounded-xl px-2.5 py-1.5 border border-slate-100 text-slate-600 truncate font-mono">
                            {{ $t->user->email }} @if($t->user->profile?->phone) &bull; {{ $t->user->profile->phone }} @endif
                        </div>
                    </div>

                    <div class="flex items-center gap-1.5 pt-2 border-t border-slate-100">
                        <button type="button"
                                onclick="openEditTeacherModal({{ json_encode([
                                    'id' => $t->id,
                                    'name' => $t->user->name,
                                    'email' => $t->user->email,
                                    'nip' => $t->nip ?? '',
                                    'is_wakasek' => (bool) $t->is_wakasek,
                                    'phone' => $t->user->profile?->phone ?? '',
                                    'major_ids' => $t->majors->pluck('id')->toArray(),
                                    'update_url' => route('adminsekolah.teachers.update', $t),
                                ]) }})"
                                class="flex-1 py-2 px-3 rounded-xl bg-[#0B2B25] hover:bg-[#071E1A] text-[#C6F26B] text-[11px] font-extrabold cursor-pointer text-center active:scale-95 transition-all">
                            Edit Guru
                        </button>
                        <button type="button"
                                onclick="openResetPasswordModal({{ json_encode([
                                    'name' => $t->user->name,
                                    'email' => $t->user->email,
                                    'reset_url' => route('adminsekolah.teachers.reset-password', $t),
                                    'skip_prompt' => (bool) $t->user->skip_default_password_prompt,
                                ]) }})"
                                class="flex-1 py-2 px-3 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-[11px] font-bold border border-slate-200/80 cursor-pointer text-center active:scale-95 transition-all">
                            Reset Sandi
                        </button>
                        <x-admin.card-action-menu>
                            <form action="{{ route('impersonate.start', $t->user) }}" method="POST" onsubmit="return confirm('Masuk sebagai {{ $t->user->name }} (Mode Impersonasi)?')">
                                @csrf
                                <button type="submit" class="w-full text-left px-3.5 py-2.5 text-xs font-bold text-amber-800 hover:bg-amber-50 flex items-center gap-2 cursor-pointer">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"/></svg>
                                    <span>Login As Guru</span>
                                </button>
                            </form>
                            @if($t->studentPkls->whereIn('status', ['assigned', 'active'])->count() === 0)
                                <form action="{{ route('adminsekolah.teachers.destroy', $t) }}" method="POST" data-teacher-name="{{ $t->user->name }}" onsubmit="return confirmTeacherDelete(this)">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="w-full text-left px-3.5 py-2.5 text-xs font-bold text-rose-700 hover:bg-rose-50 flex items-center gap-2 cursor-pointer">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        <span>Hapus Guru</span>
                                    </button>
                                </form>
                            @endif
                        </x-admin.card-action-menu>
                    </div>
                </div>
            @empty
                <div class="col-span-full py-8">
                    @if(request()->filled('search') || (request()->filled('major') && request('major') !== 'all'))
                        <x-empty-state
                            title="Guru Tidak Ditemukan"
                            description="Tidak ada guru pembimbing yang cocok dengan kata kunci atau filter jurusan yang dipilih."
                            actionLabel="Reset Pencarian"
                            actionUrl="{{ route('adminsekolah.teachers') }}"
                        />
                    @else
                        <x-empty-state title="Belum Ada Guru Pembimbing" description="Tambahkan akun guru pembimbing untuk memandu dan mengevaluasi siswa peserta PKL." />
                    @endif
                </div>
            @endforelse
        </div>

        <div class="admin-desktop-only overflow-x-auto custom-scrollbar">
            <table class="w-full text-left text-xs" id="teachers-table">
                <thead class="bg-slate-50/80 text-slate-500 border-b border-slate-200/80 font-extrabold uppercase text-[10px] tracking-wider">
                    <tr>
                        <th class="py-3 px-4">Identitas Guru</th>
                        <th class="py-3 px-3">NIP</th>
                        <th class="py-3 px-3">Jurusan &amp; Jabatan</th>
                        <th class="py-3 px-3">Email Login</th>
                        <th class="py-3 px-3 text-center">Bimbingan</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700 font-medium">
                    @forelse($teachers as $t)
                        <tr class="hover:bg-slate-50/70 transition-colors teacher-row group">
                            <td class="py-3 px-4 max-w-[200px]">
                                <div class="flex items-center space-x-2.5">
                                    <div class="w-8 h-8 rounded-xl bg-emerald-50 border border-emerald-100 text-emerald-700 font-black text-xs flex items-center justify-center shrink-0 shadow-xs shadow-emerald-600/10">
                                        {{ substr($t->user->name, 0, 1) }}
                                    </div>
                                    <div class="min-w-0">
                                        <span class="font-bold text-slate-900 block truncate text-xs teacher-name" title="{{ $t->user->name }}">{{ $t->user->name }}</span>
                                        <span class="text-[10.5px] text-slate-400 font-medium block truncate">
                                            {{ $t->user->profile?->phone ?? 'Kontak belum diisi' }}
                                        </span>
                                    </div>
                                </div>
                            </td>
                            <td class="py-3 px-3 whitespace-nowrap">
                                <span class="font-mono font-bold text-slate-800 text-[11px] teacher-nip">{{ $t->nip ?? '-' }}</span>
                            </td>
                            <td class="py-3 px-3 max-w-[160px]">
                                @if($t->majors->isNotEmpty())
                                    <div class="flex flex-wrap gap-1">
                                        @foreach($t->majors as $mj)
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-extrabold bg-indigo-50 text-indigo-700 border border-indigo-200/60" title="{{ $mj->name }}">
                                                {{ $mj->code }}
                                            </span>
                                        @endforeach
                                    </div>
                                @else
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                                        Lintas Jurusan
                                    </span>
                                @endif
                                @if($t->is_wakasek || $t->headedMajors->isNotEmpty() || $t->homeroomClasses->isNotEmpty())
                                    <div class="flex flex-wrap gap-1 mt-1">
                                        @if($t->is_wakasek)
                                            <span class="px-1.5 py-0.5 rounded text-[9.5px] font-bold bg-purple-50 text-purple-700 border border-purple-200/70">Wakasek</span>
                                        @endif
                                        @foreach($t->headedMajors as $hm)
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200/70" title="Kepala Program {{ $hm->name }}">
                                                Kajur {{ $hm->code }}
                                            </span>
                                        @endforeach
                                        @foreach($t->homeroomClasses as $hc)
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200/70" title="Wali Kelas {{ $hc->name }}">
                                                Wali: {{ $hc->name }}
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td class="py-3 px-3 font-mono text-[11px] text-slate-600 max-w-[170px]">
                                <span class="block truncate" title="{{ $t->user->email }}">{{ $t->user->email }}</span>
                            </td>
                            <td class="py-3 px-3 text-center whitespace-nowrap">
                                <x-badge variant="indigo" size="sm">
                                    {{ $t->studentPkls->count() }} Siswa
                                </x-badge>
                            </td>
                            <td class="py-3 px-4 text-right">
                                <div class="flex flex-wrap items-center justify-end gap-1">
                                    <button type="button" 
                                            onclick="openEditTeacherModal({{ json_encode([
                                                'id' => $t->id,
                                                'name' => $t->user->name,
                                                'email' => $t->user->email,
                                                'nip' => $t->nip ?? '',
                                                'is_wakasek' => (bool) $t->is_wakasek,
                                                'phone' => $t->user->profile?->phone ?? '',
                                                'major_ids' => $t->majors->pluck('id')->toArray(),
                                                'update_url' => route('adminsekolah.teachers.update', $t),
                                            ]) }})"
                                            class="px-2 py-1 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-700 text-[10.5px] font-bold border border-slate-200 transition-colors cursor-pointer inline-flex items-center gap-1 whitespace-nowrap"
                                            title="Ubah data guru pembimbing">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                        <span>Edit</span>
                                    </button>
                                    <button type="button"
                                            onclick="openResetPasswordModal({{ json_encode([
                                                'name' => $t->user->name,
                                                'email' => $t->user->email,
                                                'reset_url' => route('adminsekolah.teachers.reset-password', $t),
                                                'skip_prompt' => (bool) $t->user->skip_default_password_prompt,
                                            ]) }})"
                                            class="px-2 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-[10.5px] font-bold border border-indigo-200 transition-colors cursor-pointer whitespace-nowrap"
                                            title="Reset kata sandi guru pembimbing">
                                        Reset
                                    </button>
                                    <form action="{{ route('impersonate.start', $t->user) }}" method="POST" class="inline" onsubmit="return confirm('Masuk sebagai {{ $t->user->name }} (Mode Impersonasi)?')">
                                        @csrf
                                        <button type="submit" class="px-2 py-1 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 text-[10.5px] font-bold border border-amber-200 transition-colors cursor-pointer whitespace-nowrap" title="Masuk sebagai akun ini untuk inspeksi sistem">
                                            Login As
                                        </button>
                                    </form>
                                    @if($t->studentPkls->whereIn('status', ['assigned', 'active'])->count() === 0)
                                        <form action="{{ route('adminsekolah.teachers.destroy', $t) }}" method="POST" class="inline" data-teacher-name="{{ $t->user->name }}" onsubmit="return confirmTeacherDelete(this)">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="px-2 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 text-[10.5px] font-bold border border-rose-200 transition-colors cursor-pointer whitespace-nowrap" title="Hapus akun guru pembimbing">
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
                                @if(request()->filled('search') || (request()->filled('major') && request('major') !== 'all'))
                                    <x-empty-state
                                        title="Guru Tidak Ditemukan"
                                        description="Tidak ada guru pembimbing yang cocok dengan kata kunci atau filter jurusan yang dipilih."
                                        actionLabel="Reset Pencarian"
                                        actionUrl="{{ route('adminsekolah.teachers') }}"
                                    />
                                @else
                                    <x-empty-state 
                                        title="Belum Ada Guru Pembimbing" 
                                        description="Tambahkan akun guru pembimbing untuk memandu dan mengevaluasi siswa peserta PKL."
                                        actionLabel="+ Tambah Guru Sekarang"
                                        actionClick="document.getElementById('modal-add-teacher').classList.remove('hidden')"
                                    />
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($teachers->hasPages())
            <div class="p-4 border-t border-slate-100 bg-slate-50/50">
                {{ $teachers->links() }}
            </div>
        @endif
    </x-card>

</div>

<!-- Modal Add Teacher -->
<div id="modal-add-teacher" onclick="if(event.target === this) this.classList.add('hidden')" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white w-full max-w-md rounded-3xl p-4 sm:p-6 shadow-2xl border border-slate-100 max-h-[92dvh] overflow-y-auto animate-in fade-in duration-150">
        <div class="flex items-center justify-between pb-3 mb-4 border-b border-slate-100">
            <div>
                <h3 class="text-base font-extrabold text-slate-900 tracking-tight">Tambah Guru Pembimbing</h3>
                <p class="text-xs text-slate-500 font-medium">Buat akun login dan data pokok guru pembimbing</p>
            </div>
            <button type="button" aria-label="Tutup modal" onclick="document.getElementById('modal-add-teacher').classList.add('hidden')" class="p-1.5 text-slate-400 hover:text-slate-600 rounded-xl hover:bg-slate-100 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <form action="{{ route('adminsekolah.teachers.store') }}" method="POST" class="space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Nama Lengkap & Gelar</label>
                <input type="text" name="name" required placeholder="Contoh: Siti Nurhaliza, M.Pd." 
                       class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-medium text-slate-900">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Nomor Induk Pegawai (NIP)</label>
                <input type="text" name="nip" placeholder="198205142008012003" 
                       class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-mono text-slate-900">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Nomor Telepon / WhatsApp</label>
                <input type="text" name="phone" placeholder="081234567890" 
                       class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-medium text-slate-900">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Alamat Email (Username Login)</label>
                <input type="email" name="email" required placeholder="guru@smk.sch.id" 
                       class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-medium text-slate-900">
                <span class="text-[11px] text-slate-400 block mt-1 font-medium">Kata sandi default awal: <code class="text-slate-700 font-mono font-bold">password</code></span>
            </div>
            <div>
                <div class="flex items-center justify-between mb-1.5">
                    <label class="block text-xs font-bold text-slate-700">Jurusan yang Diampu</label>
                    <div class="space-x-2 text-[10px]">
                        <button type="button" onclick="toggleAllTeacherMajors('add-teacher-major-check', true)" class="text-indigo-600 hover:underline font-bold cursor-pointer">Pilih Semua</button>
                        <span class="text-slate-300">|</span>
                        <button type="button" onclick="toggleAllTeacherMajors('add-teacher-major-check', false)" class="text-slate-500 hover:underline cursor-pointer">Kosongkan</button>
                    </div>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 p-3 bg-slate-50 border border-slate-200 rounded-2xl max-h-48 overflow-y-auto">
                    @foreach($majors as $m)
                        <label class="flex items-center space-x-2 text-xs font-semibold text-slate-700 cursor-pointer p-1.5 rounded-lg hover:bg-white transition">
                            <input type="checkbox" name="major_ids[]" value="{{ $m->id }}" class="add-teacher-major-check rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                            <span class="truncate" title="{{ $m->name }}">{{ $m->code }}</span>
                        </label>
                    @endforeach
                </div>
                <span class="text-[11px] text-slate-400 block mt-1 font-medium">Jika kosong, guru dapat membimbing siswa di semua jurusan (Lintas Jurusan).</span>
            </div>
            <div class="p-3 bg-purple-50/60 border border-purple-200/70 rounded-2xl">
                <label class="flex items-start gap-2.5 cursor-pointer">
                    <input type="checkbox" name="is_wakasek" value="1" class="mt-0.5 rounded border-slate-300 text-purple-600 focus:ring-purple-500">
                    <span>
                        <span class="block text-xs font-bold text-slate-800">Jabatan: Wakil Kepala Sekolah (Wakasek)</span>
                        <span class="block text-[11px] text-slate-500 mt-0.5">Jika dicentang dan tidak memiliki siswa bimbingan, tidak ditampilkan di laporan PDF kepatuhan.</span>
                    </span>
                </label>
            </div>
            <div class="flex items-center justify-end space-x-2.5 pt-3 border-t border-slate-100">
                <x-button type="button" variant="secondary" size="md" onclick="document.getElementById('modal-add-teacher').classList.add('hidden')">
                    Batal
                </x-button>
                <x-button type="submit" variant="primary" size="md">
                    Simpan Guru
                </x-button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Edit Teacher -->
<div id="modal-edit-teacher" onclick="if(event.target === this) this.classList.add('hidden')" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white w-full max-w-lg rounded-3xl p-4 sm:p-6 shadow-2xl border border-slate-100 max-h-[92dvh] overflow-y-auto animate-in fade-in duration-150">
        <div class="flex items-center justify-between pb-3 mb-4 border-b border-slate-100">
            <div>
                <h3 class="text-base font-extrabold text-slate-900 tracking-tight">Edit Guru Pembimbing</h3>
                <p class="text-xs text-slate-500 mt-0.5">Perbarui profil tenaga pendidik pembimbing PKL</p>
            </div>
            <button type="button" aria-label="Tutup modal" onclick="document.getElementById('modal-edit-teacher').classList.add('hidden')" class="p-1 rounded-xl text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form id="edit-teacher-form" method="POST" class="space-y-4">
            @csrf
            @method('PUT')

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Nama Lengkap & Gelar</label>
                <input type="text" id="edit-teacher-name" name="name" required 
                       class="w-full text-xs font-semibold px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 text-slate-800">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Nomor Induk Pegawai (NIP)</label>
                <input type="text" id="edit-teacher-nip" name="nip" placeholder="Opsional / NIP" 
                       class="w-full text-xs font-mono font-semibold px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 text-slate-800">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Nomor Kontak WhatsApp / HP</label>
                <input type="text" id="edit-teacher-phone" name="phone" placeholder="08..." 
                       class="w-full text-xs font-mono font-semibold px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 text-slate-800">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Alamat Email (Username Login)</label>
                <input type="email" id="edit-teacher-email" name="email" required 
                       class="w-full text-xs font-mono font-semibold px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 text-slate-800">
            </div>

            <div>
                <div class="flex items-center justify-between mb-1.5">
                    <label class="block text-xs font-bold text-slate-700">Jurusan yang Diampu</label>
                    <div class="space-x-2 text-[10px]">
                        <button type="button" onclick="toggleAllTeacherMajors('edit-teacher-major-check', true)" class="text-indigo-600 hover:underline font-bold cursor-pointer">Pilih Semua</button>
                        <span class="text-slate-300">|</span>
                        <button type="button" onclick="toggleAllTeacherMajors('edit-teacher-major-check', false)" class="text-slate-500 hover:underline cursor-pointer">Kosongkan</button>
                    </div>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 p-3 bg-slate-50 border border-slate-200 rounded-2xl max-h-48 overflow-y-auto">
                    @foreach($majors as $m)
                        <label class="flex items-center space-x-2 text-xs font-semibold text-slate-700 cursor-pointer p-1.5 rounded-lg hover:bg-white transition">
                            <input type="checkbox" name="major_ids[]" value="{{ $m->id }}" id="edit-t-major-{{ $m->id }}" class="edit-teacher-major-check rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                            <span class="truncate" title="{{ $m->name }}">{{ $m->code }}</span>
                        </label>
                    @endforeach
                </div>
                <span class="text-[11px] text-slate-400 block mt-1 font-medium">Jika kosong, guru dapat membimbing siswa di semua jurusan (Lintas Jurusan).</span>
            </div>

            <div class="p-3 bg-purple-50/60 border border-purple-200/70 rounded-2xl">
                <label class="flex items-start gap-2.5 cursor-pointer">
                    <input type="checkbox" id="edit-teacher-is-wakasek" name="is_wakasek" value="1" class="mt-0.5 rounded border-slate-300 text-purple-600 focus:ring-purple-500">
                    <span>
                        <span class="block text-xs font-bold text-slate-800">Jabatan: Wakil Kepala Sekolah (Wakasek)</span>
                        <span class="block text-[11px] text-slate-500 mt-0.5">Jika dicentang dan tidak memiliki siswa bimbingan, tidak ditampilkan di laporan PDF kepatuhan.</span>
                    </span>
                </label>
            </div>

            <div class="flex items-center justify-end space-x-2.5 pt-3 border-t border-slate-100">
                <x-button type="button" variant="secondary" size="md" onclick="document.getElementById('modal-edit-teacher').classList.add('hidden')">
                    Batal
                </x-button>
                <x-button type="submit" variant="primary" size="md">
                    Simpan Perubahan
                </x-button>
            </div>
        </form>
    </div>
</div>

<x-admin.reset-password-modals entity-label="Guru" />

@push('scripts')
<script>
    function toggleAllTeacherMajors(className, checked) {
        document.querySelectorAll('.' + className).forEach(el => {
            el.checked = checked;
        });
    }

    (function () {
        const form = document.getElementById('teacher-filter-form');
        const input = document.getElementById('teacher-search-input');
        if (!form || !input) return;

        let debounceTimer = null;
        input.addEventListener('input', () => {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => {
                form.submit();
            }, 450);
        });
    })();

    function openEditTeacherModal(data) {
        document.getElementById('edit-teacher-form').action = data.update_url;
        document.getElementById('edit-teacher-name').value = data.name;
        document.getElementById('edit-teacher-nip').value = data.nip || '';
        document.getElementById('edit-teacher-is-wakasek').checked = Boolean(data.is_wakasek);
        document.getElementById('edit-teacher-phone').value = data.phone || '';
        document.getElementById('edit-teacher-email').value = data.email;

        // Reset and set majors
        document.querySelectorAll('.edit-teacher-major-check').forEach(el => el.checked = false);
        if (Array.isArray(data.major_ids)) {
            data.major_ids.forEach(id => {
                const el = document.getElementById('edit-t-major-' + id);
                if (el) el.checked = true;
            });
        }

        document.getElementById('modal-edit-teacher').classList.remove('hidden');
    }

    const TEACHER_SCROLL_KEY = 'vt-teachers-scroll-restore';

    function confirmTeacherDelete(form) {
        const name = form.dataset.teacherName || 'ini';
        if (!confirm(`Apakah Anda yakin ingin menghapus akun guru ${name}?`)) {
            return false;
        }
        try {
            const mainEl = document.querySelector('main');
            sessionStorage.setItem(TEACHER_SCROLL_KEY, JSON.stringify({
                path: window.location.pathname + window.location.search,
                windowY: window.scrollY || window.pageYOffset || document.documentElement.scrollTop || 0,
                mainTop: mainEl ? mainEl.scrollTop : 0,
                ts: Date.now(),
            }));
        } catch (e) {}
        return true;
    }

    (function restoreTeacherScroll() {
        try {
            const raw = sessionStorage.getItem(TEACHER_SCROLL_KEY);
            if (!raw) return;
            sessionStorage.removeItem(TEACHER_SCROLL_KEY);
            const state = JSON.parse(raw);
            if (!state || state.path !== (window.location.pathname + window.location.search)) return;
            if (Date.now() - (state.ts || 0) > 30000) return;

            const applyScroll = () => {
                if (typeof state.windowY === 'number' && state.windowY > 0) {
                    window.scrollTo(0, state.windowY);
                }
                const mainEl = document.querySelector('main');
                if (mainEl && typeof state.mainTop === 'number' && state.mainTop > 0) {
                    mainEl.scrollTop = state.mainTop;
                }
            };

            if ('scrollRestoration' in history) {
                history.scrollRestoration = 'manual';
            }
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', () => requestAnimationFrame(applyScroll));
            } else {
                requestAnimationFrame(applyScroll);
            }
            window.addEventListener('load', () => {
                applyScroll();
                if ('scrollRestoration' in history) {
                    history.scrollRestoration = 'auto';
                }
            }, { once: true });
        } catch (e) {}
    })();
</script>
@endpush
@endsection
