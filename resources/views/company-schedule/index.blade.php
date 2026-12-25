@extends($layout)

@section('page_title', 'Jadwal & Shift Kerja — ' . $company->name)
@section('page_subtitle', 'Atur pola shift ganjil-genap, jam kerja per grup, rotasi periode siswa, dan override tanggal khusus')

@section('content')
@php
    $colorStyles = [
        'indigo' => ['pill' => 'bg-indigo-100 text-indigo-800 border-indigo-200', 'cell' => 'bg-indigo-500/85 text-white', 'dot' => 'bg-indigo-500'],
        'amber' => ['pill' => 'bg-amber-100 text-amber-800 border-amber-200', 'cell' => 'bg-amber-400/90 text-amber-950', 'dot' => 'bg-amber-500'],
        'emerald' => ['pill' => 'bg-emerald-100 text-emerald-800 border-emerald-200', 'cell' => 'bg-emerald-500/85 text-white', 'dot' => 'bg-emerald-500'],
        'sky' => ['pill' => 'bg-sky-100 text-sky-800 border-sky-200', 'cell' => 'bg-sky-500/85 text-white', 'dot' => 'bg-sky-500'],
        'purple' => ['pill' => 'bg-purple-100 text-purple-800 border-purple-200', 'cell' => 'bg-purple-500/85 text-white', 'dot' => 'bg-purple-500'],
        'rose' => ['pill' => 'bg-rose-100 text-rose-800 border-rose-200', 'cell' => 'bg-rose-500/85 text-white', 'dot' => 'bg-rose-500'],
        'slate' => ['pill' => 'bg-slate-100 text-slate-700 border-slate-200', 'cell' => 'bg-slate-600 text-white', 'dot' => 'bg-slate-500'],
    ];
    $assignedCount = collect($matrix['rows'])->filter(fn ($r) => $r['current_group'] !== null)->count();
    $defaultCount = $studentPkls->count() - $assignedCount;
@endphp

<div class="w-full space-y-6">
    <x-page-header
        :title="'Jadwal & Shift: ' . $company->name"
        :subtitle="'Jadwal default perusahaan: ' . $company->work_days_label . ($company->custom_work_hours_summary ? ' • ' . $company->custom_work_hours_summary : '')"
        :badge="$roleLabel"
    >
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ $backUrl }}"
               class="inline-flex items-center px-3.5 py-2 rounded-xl bg-white/10 hover:bg-white/20 text-white text-xs font-bold border border-white/15 transition-colors">
                <svg class="w-3.5 h-3.5 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                Kembali
            </a>
            <x-button type="button" variant="primary" size="sm" onclick="openGroupModal()">
                <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                <span>+ Tambah Grup / Shift</span>
            </x-button>
        </div>
    </x-page-header>

    @if($errors->any())
        <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold space-y-1">
            @foreach($errors->all() as $error)
                <p>• {{ $error }}</p>
            @endforeach
        </div>
    @endif

    <!-- KPI Ringkasan -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4">
        <x-stat-card title="Grup / Shift Kerja" :value="$workGroups->count()" subtitle="Pola shift terdaftar" color="indigo">
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
            </x-slot:icon>
        </x-stat-card>
        <x-stat-card title="Siswa Pakai Shift" :value="$assignedCount . ' Siswa'" subtitle="Memiliki grup shift aktif hari ini" color="emerald">
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
            </x-slot:icon>
        </x-stat-card>
        <x-stat-card title="Ikut Default DU/DI" :value="$defaultCount . ' Siswa'" subtitle="Belum masuk grup shift khusus" color="blue">
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
            </x-slot:icon>
        </x-stat-card>
        <x-stat-card title="Override Tanggal" :value="$overrideGroups->count()" subtitle="Pengecualian jadwal tercatat" color="amber">
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </x-slot:icon>
        </x-stat-card>
    </div>

    <!-- Pengaturan Mode Shift Fleksibel (Untuk Jadwal Tidak Konsisten / Dadakan) -->
    <x-card class="border {{ $company->isFlexibleShiftEnabled() ? 'border-emerald-200 bg-emerald-50/40' : 'border-slate-200/80 bg-white' }}">
        <form action="{{ $routes['flexible_settings'] }}" method="POST" class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            @csrf
            @method('PATCH')
            <div class="space-y-1.5 min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-sm font-extrabold text-slate-900">Mode Shift Fleksibel (Jadwal Tidak Menentu / Dadakan)</span>
                    @if($company->isFlexibleShiftEnabled())
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-100 text-emerald-800 border border-emerald-200">
                            AKTIF
                        </span>
                        @if($company->shouldSkipAutoAlfa())
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-100 text-amber-800 border border-amber-200">
                                Auto-Alfa Ditunda
                            </span>
                        @endif
                    @else
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200">
                            Nonaktif
                        </span>
                    @endif
                </div>
                <p class="text-xs text-slate-600 leading-relaxed max-w-3xl">
                    Aktifkan jika jadwal shift siswa di <strong>{{ $company->name }}</strong> sering berubah mendadak atau tidak konsisten. Siswa cukup memilih salah satu <strong>Grup / Shift Kerja aktif</strong> di bawah saat check-in (termasuk bila mendadak masuk di hari off), lalu Pembimbing DU/DI, Guru, atau Admin dapat memverifikasi atau mengoreksi shift yang dipilih.
                </p>
                @if($company->isFlexibleShiftEnabled() && $workGroups->where('is_active', true)->isEmpty())
                    <p class="text-[11px] font-bold text-amber-700">
                        Belum ada Grup / Shift aktif. Tambahkan minimal 1 shift di bawah (misal Shift Pagi, Shift Siang) agar siswa dapat memilih shift saat check-in.
                    </p>
                @endif
            </div>

            <div class="flex flex-col sm:flex-row items-start sm:items-center gap-3 shrink-0">
                <div class="flex flex-col gap-1.5">
                    <label class="inline-flex items-center gap-2 cursor-pointer select-none text-xs font-bold text-slate-800">
                        <input type="hidden" name="flexible_shift_enabled" value="0">
                        <input type="checkbox"
                               name="flexible_shift_enabled"
                               value="1"
                               id="schedule-page-flex-enabled"
                               onchange="document.getElementById('schedule-page-flex-skip-wrap').classList.toggle('opacity-50', !this.checked); if (!this.checked) document.getElementById('schedule-page-flex-skip').checked = false;"
                               class="w-4 h-4 rounded text-emerald-600 border-slate-300"
                               {{ $company->isFlexibleShiftEnabled() ? 'checked' : '' }}>
                        <span>Aktifkan Pilih Shift Saat Check-in</span>
                    </label>
                    <label id="schedule-page-flex-skip-wrap" class="inline-flex items-center gap-2 cursor-pointer select-none text-[11px] font-semibold text-slate-600 {{ $company->isFlexibleShiftEnabled() ? '' : 'opacity-50' }}">
                        <input type="hidden" name="flexible_skip_auto_alfa" value="0">
                        <input type="checkbox"
                               name="flexible_skip_auto_alfa"
                               value="1"
                               id="schedule-page-flex-skip"
                               class="w-4 h-4 rounded text-amber-600 border-slate-300"
                               {{ $company->shouldSkipAutoAlfa() ? 'checked' : '' }}>
                        <span>Tunda Auto-Alfa (Libur Acak)</span>
                    </label>
                </div>
                <x-button type="submit" variant="primary" size="sm">
                    Simpan Mode
                </x-button>
            </div>
        </form>
    </x-card>

    <!-- Section 1: Daftar Grup / Shift Kerja -->
    <x-card class="space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-slate-100">
            <div>
                <h3 class="text-sm font-extrabold text-slate-900">1. Grup Kerja &amp; Shift Perusahaan</h3>
                <p class="text-xs text-slate-500 font-medium">Definisikan pola masuk (misal Group A Tanggal Ganjil, Group B Tanggal Genap) dan jam masuk/pulang khusus per grup.</p>
            </div>
            <x-button type="button" variant="secondary" size="sm" onclick="openGroupModal()">
                + Buat Grup Baru
            </x-button>
        </div>

        @if($workGroups->isEmpty())
            <div class="p-6 rounded-2xl bg-slate-50 border border-dashed border-slate-200 text-center space-y-2">
                <p class="text-xs font-bold text-slate-700">Belum ada grup kerja / shift khusus.</p>
                <p class="text-[11px] text-slate-500">Semua siswa saat ini mengikuti jadwal default perusahaan ({{ $company->work_days_label }}). Buat grup jika ingin membagi siswa ke shift ganjil-genap atau jam kerja berbeda.</p>
                <button type="button" onclick="openGroupModal()" class="inline-flex items-center px-3.5 py-2 rounded-xl bg-indigo-600 text-white text-xs font-bold hover:bg-indigo-700 transition cursor-pointer">
                    + Tambah Grup Pertama
                </button>
            </div>
        @else
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                @foreach($workGroups as $group)
                    @php
                        $cs = $colorStyles[$group->color] ?? $colorStyles['indigo'];
                        $holidayPolicyLabel = $group->works_on_holidays === null
                            ? 'Tanggal Merah: Ikut DU/DI'
                            : ($group->works_on_holidays ? 'Tanggal Merah: Tetap Masuk' : 'Tanggal Merah: Libur');
                        $groupJson = [
                            'id' => $group->id,
                            'name' => $group->name,
                            'color' => $group->color,
                            'schedule_type' => $group->schedule_type,
                            'custom_work_days' => $group->custom_work_days ?? [],
                            'excluded_weekdays' => $group->excluded_weekdays ?? [7],
                            'rolling_work_days' => $group->rolling_work_days ?? 2,
                            'rolling_off_days' => $group->rolling_off_days ?? 2,
                            'anchor_date' => $group->anchor_date?->format('Y-m-d') ?? $monthStart->format('Y-m-d'),
                            'works_on_holidays_mode' => $group->works_on_holidays === null ? 'inherit' : ($group->works_on_holidays ? 'yes' : 'no'),
                            'override_hours' => (bool) $group->override_hours,
                            'custom_work_hours' => $group->custom_work_hours ?? [],
                            'is_active' => (bool) $group->is_active,
                            'update_url' => route($routes['prefix'] . '.groups.update', array_merge($routes['company_param'], ['group' => $group->id])),
                        ];
                    @endphp
                    <div class="p-4 rounded-2xl border border-slate-200/90 bg-white flex flex-col justify-between gap-3 shadow-2xs">
                        <div class="space-y-2.5">
                            <div class="flex items-start justify-between gap-2">
                                <div class="flex items-center gap-2 min-w-0">
                                    <span class="w-3 h-3 rounded-full shrink-0 {{ $cs['dot'] }}"></span>
                                    <h4 class="font-extrabold text-sm text-slate-900 truncate">{{ $group->name }}</h4>
                                </div>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold border {{ $cs['pill'] }} shrink-0">
                                    {{ $group->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </div>

                            <div class="space-y-1 text-xs">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-slate-400">Pola Hari:</span>
                                    <span class="font-bold text-slate-800 text-right">{{ $group->schedule_label }}</span>
                                </div>
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-slate-400">Jam Kerja:</span>
                                    <span class="font-semibold {{ $group->override_hours ? 'text-indigo-700' : 'text-slate-600' }} text-right">
                                        {{ $group->custom_work_hours_summary ?? 'Ikut DU/DI / Sekolah' }}
                                    </span>
                                </div>
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-slate-400">Hari Libur:</span>
                                    <span class="font-medium text-slate-600 text-right">{{ $holidayPolicyLabel }}</span>
                                </div>
                            </div>
                        </div>

                        <div class="pt-3 border-t border-slate-100 flex items-center justify-between gap-2">
                            <span class="text-[11px] font-bold text-slate-500">{{ $group->assignments_count }} riwayat siswa</span>
                            <div class="flex items-center gap-1.5">
                                <button type="button" onclick="openGroupModal({{ json_encode($groupJson) }})"
                                        class="px-2.5 py-1 rounded-lg text-xs font-bold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 cursor-pointer">
                                    Edit
                                </button>
                                <form action="{{ route($routes['prefix'] . '.groups.destroy', array_merge($routes['company_param'], ['group' => $group->id])) }}"
                                      method="POST" class="inline" onsubmit="return confirm('Hapus grup {{ $group->name }} beserta seluruh penugasan shift siswa pada grup ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="px-2.5 py-1 rounded-lg text-xs font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 cursor-pointer">
                                        Hapus
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </x-card>

    <!-- Section 2: Penugasan & Rotasi Shift Siswa -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <x-card class="lg:col-span-5 space-y-4">
            <div class="pb-3 border-b border-slate-100">
                <h3 class="text-sm font-extrabold text-slate-900">2. Penugasan &amp; Rotasi Shift Siswa</h3>
                <p class="text-xs text-slate-500 font-medium">Pilih satu atau banyak siswa sekaligus. Jika mengisi <strong>Tanggal Mulai</strong>, sistem otomatis menutup shift lama sehari sebelumnya (histori bulan lalu tetap aman).</p>
            </div>

            @if($workGroups->isEmpty() || $studentPkls->isEmpty())
                <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 text-xs text-slate-500 font-medium">
                    {{ $workGroups->isEmpty() ? 'Buat minimal 1 grup kerja di atas terlebih dahulu.' : 'Belum ada siswa PKL aktif yang ditempatkan di perusahaan ini.' }}
                </div>
            @else
                <form action="{{ $routes['assign'] }}" method="POST" class="space-y-3.5">
                    @csrf
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Grup / Shift Tujuan</label>
                        <select name="work_group_id" required class="w-full text-xs font-semibold px-3 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20">
                            <option value="">-- Pilih Grup Shift --</option>
                            @foreach($workGroups as $g)
                                <option value="{{ $g->id }}">{{ $g->name }} — {{ $g->schedule_label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">Mulai Berlaku (Opsional)</label>
                            <input type="date" name="start_date" class="w-full text-xs p-2 rounded-xl bg-slate-50 border border-slate-200 font-semibold">
                            <p class="text-[10px] text-slate-400 mt-0.5">Kosong = jadwal dasar dari awal.</p>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">Sampai Tanggal (Opsional)</label>
                            <input type="date" name="end_date" class="w-full text-xs p-2 rounded-xl bg-slate-50 border border-slate-200 font-semibold">
                            <p class="text-[10px] text-slate-400 mt-0.5">Kosong = berlaku seterusnya.</p>
                        </div>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Catatan Rotasi (Opsional)</label>
                        <input type="text" name="notes" placeholder="Misal: Rotasi Shift Januari 2027"
                               class="w-full text-xs px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 font-medium">
                    </div>

                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <label class="text-xs font-bold text-slate-700">Pilih Siswa ({{ $studentPkls->count() }})</label>
                            <div class="flex items-center gap-2 text-[11px]">
                                <button type="button" onclick="toggleScheduleStudents(true)" class="font-bold text-indigo-600 hover:underline cursor-pointer">Pilih Semua</button>
                                <span class="text-slate-300">|</span>
                                <button type="button" onclick="toggleScheduleStudents(false)" class="font-bold text-slate-500 hover:underline cursor-pointer">Kosongkan</button>
                            </div>
                        </div>
                        <input type="text" id="assign-student-search" oninput="filterAssignStudents()" placeholder="Cari nama atau kelas siswa..."
                               class="w-full text-xs px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 font-medium">
                        <div id="assign-student-list" class="max-h-56 overflow-y-auto space-y-1.5 pr-1">
                            @foreach($studentPkls as $spkl)
                                @php
                                    $sName = $spkl->student?->user?->name ?? '-';
                                    $sClass = $spkl->student?->class?->name ?? '-';
                                @endphp
                                <label class="assign-student-item flex items-center justify-between gap-2 p-2 rounded-xl border border-slate-200 bg-slate-50/70 hover:bg-white cursor-pointer"
                                       data-search="{{ mb_strtolower($sName . ' ' . $sClass) }}">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <input type="checkbox" name="student_pkl_ids[]" value="{{ $spkl->id }}" class="assign-student-checkbox w-4 h-4 rounded text-indigo-600 border-slate-300">
                                        <div class="min-w-0">
                                            <span class="block text-xs font-bold text-slate-800 truncate">{{ $sName }}</span>
                                            <span class="block text-[10px] text-slate-500">{{ $sClass }}</span>
                                        </div>
                                    </div>
                                    <span class="text-[10px] font-bold text-slate-500 shrink-0">
                                        {{ $spkl->workGroupAssignments->first()?->workGroup?->name ?? 'Default' }}
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <x-button type="submit" variant="primary" size="md" class="w-full justify-center">
                        Terapkan Penugasan / Rotasi Shift
                    </x-button>
                </form>
            @endif
        </x-card>

        <x-card class="lg:col-span-7 space-y-4">
            <div class="pb-3 border-b border-slate-100">
                <h3 class="text-sm font-extrabold text-slate-900">Riwayat &amp; Periode Shift per Siswa</h3>
                <p class="text-xs text-slate-500 font-medium">Daftar penugasan dan rotasi shift aktif setiap siswa di {{ $company->name }}.</p>
            </div>

            <div class="overflow-x-auto max-h-[430px] overflow-y-auto custom-scrollbar">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-slate-500 font-extrabold uppercase text-[10px] tracking-wider border-b border-slate-200 sticky top-0">
                        <tr>
                            <th class="py-2.5 px-3">Siswa &amp; Kelas</th>
                            <th class="py-2.5 px-3">Riwayat &amp; Periode Shift</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($studentPkls as $spkl)
                            <tr>
                                <td class="py-2.5 px-3 align-top">
                                    <span class="font-bold text-slate-900 block">{{ $spkl->student?->user?->name ?? '-' }}</span>
                                    <span class="text-[10.5px] text-slate-500">{{ $spkl->student?->class?->name ?? '-' }}</span>
                                </td>
                                <td class="py-2.5 px-3">
                                    @if($spkl->workGroupAssignments->isEmpty())
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10.5px] font-semibold bg-slate-100 text-slate-600">
                                            Ikut Jadwal Default Perusahaan
                                        </span>
                                    @else
                                        <div class="space-y-1.5">
                                            @foreach($spkl->workGroupAssignments as $ass)
                                                @php $cs = $colorStyles[$ass->workGroup?->color ?? 'slate'] ?? $colorStyles['slate']; @endphp
                                                <div class="flex items-center justify-between gap-2 p-1.5 rounded-xl bg-slate-50 border border-slate-200/80">
                                                    <div class="flex flex-wrap items-center gap-1.5 min-w-0">
                                                        <span class="px-2 py-0.5 rounded-md text-[10px] font-extrabold border {{ $cs['pill'] }}">
                                                            {{ $ass->workGroup?->name ?? '-' }}
                                                        </span>
                                                        <span class="text-[10.5px] font-semibold text-slate-700">{{ $ass->period_label }}</span>
                                                        @if($ass->notes)
                                                            <span class="text-[10px] text-slate-400 italic">({{ $ass->notes }})</span>
                                                        @endif
                                                    </div>
                                                    <form action="{{ route($routes['prefix'] . '.assignments.destroy', array_merge($routes['company_param'], ['assignment' => $ass->id])) }}"
                                                          method="POST" onsubmit="return confirm('Hapus periode shift ini?')">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="text-[10px] font-bold text-rose-600 hover:text-rose-800 px-1.5 py-0.5 rounded hover:bg-rose-50 cursor-pointer">
                                                            Hapus
                                                        </button>
                                                    </form>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="2" class="py-8 text-center text-slate-400">Belum ada siswa PKL aktif.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-card>
    </div>

    <!-- Section 3: Override Tanggal Khusus -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <x-card class="lg:col-span-5 space-y-4">
            <div class="pb-3 border-b border-slate-100">
                <h3 class="text-sm font-extrabold text-slate-900">3. Override / Pengecualian Tanggal</h3>
                <p class="text-xs text-slate-500 font-medium">Gunakan untuk libur 1 hari, 7 hari, 1 bulan, rentang custom, tukar shift, atau memanggil masuk saat jadwal libur.</p>
            </div>

            <form action="{{ $routes['overrides_store'] }}" method="POST" class="space-y-3" id="override-form">
                @csrf
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1.5">Durasi Override</label>
                    <input type="hidden" name="duration_mode" id="override-duration-mode" value="{{ old('duration_mode', 'single') }}">
                    <div class="grid grid-cols-4 gap-1.5" role="radiogroup" aria-label="Pilih durasi override">
                        @foreach([
                            'single' => '1 Hari',
                            '7_days' => '7 Hari',
                            '1_month' => '1 Bulan',
                            'custom' => 'Custom',
                        ] as $modeKey => $modeLabel)
                            <button type="button"
                                    data-duration-btn="{{ $modeKey }}"
                                    onclick="setOverrideDuration('{{ $modeKey }}')"
                                    class="py-1.5 px-2 rounded-xl text-[11px] font-bold border transition-colors cursor-pointer bg-slate-50 border-slate-200 text-slate-600 hover:bg-slate-100">
                                {{ $modeLabel }}
                            </button>
                        @endforeach
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <div id="override-start-col">
                        <label id="override-start-label" class="block text-[11px] font-bold text-slate-700 mb-1">Tanggal</label>
                        <input type="date" name="override_date" id="override-start-date" required value="{{ old('override_date', Carbon\Carbon::today()->format('Y-m-d')) }}"
                               onchange="syncOverrideEndDate()"
                               class="w-full text-xs p-2 rounded-xl bg-slate-50 border border-slate-200 font-semibold">
                    </div>
                    <div id="override-end-col" class="hidden">
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Sampai Tanggal</label>
                        <input type="date" name="override_end_date" id="override-end-date" value="{{ old('override_end_date', Carbon\Carbon::today()->format('Y-m-d')) }}"
                               onchange="updateOverrideRangeSummary()"
                               class="w-full text-xs p-2 rounded-xl bg-slate-50 border border-slate-200 font-semibold">
                    </div>
                    <div id="override-type-col">
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Status Tanggal</label>
                        <select name="override_type" id="override-type-select" onchange="toggleOverrideFields()"
                                class="w-full text-xs p-2.5 rounded-xl bg-slate-50 border border-slate-200 font-semibold">
                            <option value="off" @selected(old('override_type') === 'off')>Liburkan (Off)</option>
                            <option value="work" @selected(old('override_type') === 'work')>Wajib Masuk (Work / Tukar Shift)</option>
                        </select>
                    </div>
                </div>

                <p id="override-range-summary" class="hidden text-[11px] font-semibold text-indigo-700 bg-indigo-50 border border-indigo-100 rounded-xl px-3 py-1.5"></p>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Cakupan Target</label>
                    <select name="target_scope" id="override-scope-select" onchange="toggleOverrideFields()"
                            class="w-full text-xs p-2.5 rounded-xl bg-slate-50 border border-slate-200 font-semibold">
                        <option value="company" @selected(old('target_scope') === 'company')>Seluruh Siswa DU/DI Ini</option>
                        @if($workGroups->isNotEmpty())
                            <option value="group" @selected(old('target_scope') === 'group')>Grup Kerja / Shift Tertentu</option>
                        @endif
                        @if($studentPkls->isNotEmpty())
                            <option value="student" @selected(old('target_scope') === 'student')>Siswa Tertentu</option>
                        @endif
                    </select>
                </div>

                <div id="override-group-box" class="hidden">
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Pilih Grup Target</label>
                    <select name="work_group_id" class="w-full text-xs p-2.5 rounded-xl bg-slate-50 border border-slate-200 font-semibold">
                        @foreach($workGroups as $g)
                            <option value="{{ $g->id }}">{{ $g->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div id="override-student-box" class="hidden space-y-2">
                    @php
                        $oldOverrideStudentIds = collect((array) old('student_pkl_ids', []))
                            ->map(fn ($id) => (int) $id)
                            ->all();
                    @endphp
                    <div class="flex items-center justify-between gap-2">
                        <label class="text-[11px] font-bold text-slate-700">
                            Pilih Siswa Target
                            <span id="override-student-count" class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] font-extrabold bg-indigo-50 text-indigo-700 border border-indigo-100">0 dipilih</span>
                        </label>
                        <div class="flex items-center gap-2">
                            <button type="button" onclick="toggleOverrideStudents(true)" class="text-[10px] font-bold text-indigo-600 hover:underline cursor-pointer">Pilih Semua</button>
                            <span class="text-slate-300">|</span>
                            <button type="button" onclick="toggleOverrideStudents(false)" class="text-[10px] font-bold text-slate-500 hover:underline cursor-pointer">Reset</button>
                        </div>
                    </div>
                    <input type="text"
                           id="override-student-search"
                           oninput="filterOverrideStudents()"
                           placeholder="Cari nama atau kelas siswa..."
                           class="w-full text-xs px-3 py-2 rounded-xl bg-white border border-slate-200 font-medium focus:border-indigo-500 focus:ring-indigo-500/20">
                    <div class="max-h-52 overflow-y-auto custom-scrollbar rounded-xl border border-slate-200 bg-slate-50/70 divide-y divide-slate-100">
                        @foreach($studentPkls as $spkl)
                            @php
                                $ovrStudentName = $spkl->student?->user?->name ?? '-';
                                $ovrClassName = $spkl->student?->class?->name ?? '-';
                            @endphp
                            <label class="override-student-item flex items-center gap-2.5 px-3 py-2 hover:bg-white transition-colors cursor-pointer"
                                   data-search="{{ mb_strtolower($ovrStudentName . ' ' . $ovrClassName) }}">
                                <input type="checkbox"
                                       name="student_pkl_ids[]"
                                       value="{{ $spkl->id }}"
                                       @checked(in_array((int) $spkl->id, $oldOverrideStudentIds, true))
                                       onchange="updateOverrideStudentCount()"
                                       class="override-student-checkbox w-4 h-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500/20 shrink-0">
                                <span class="min-w-0 flex-1">
                                    <span class="block text-xs font-bold text-slate-800 truncate">{{ $ovrStudentName }}</span>
                                    <span class="block text-[10px] text-slate-500 truncate">{{ $ovrClassName }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div id="override-work-options" class="hidden p-3 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-2.5">
                    @if($workGroups->isNotEmpty())
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">Ikut Jam Kerja Grup Lain (Opsional)</label>
                            <select name="target_work_group_id" class="w-full text-xs p-2 rounded-xl bg-white border border-slate-200 font-semibold">
                                <option value="">-- Ikut Jam Normal Siswa / Perusahaan --</option>
                                @foreach($workGroups as $g)
                                    <option value="{{ $g->id }}">{{ $g->name }} {{ $g->custom_work_hours_summary ? '(' . $g->custom_work_hours_summary . ')' : '' }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    <label class="flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer">
                        <input type="hidden" name="override_hours" value="0">
                        <input type="checkbox" name="override_hours" value="1" id="override-custom-hours-check" onchange="toggleOverrideFields()" class="w-4 h-4 rounded text-indigo-600">
                        <span>Atur jam masuk &amp; pulang khusus di tanggal ini</span>
                    </label>

                    <div id="override-custom-hours-box" class="hidden grid grid-cols-2 gap-2 pt-2 border-t border-slate-200">
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-1">Mulai Masuk</label>
                            <x-time-24-input name="checkin_start" id="ovr-checkin-start" value="06:00" />
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-1">Batas Telat</label>
                            <x-time-24-input name="checkin_late" id="ovr-checkin-late" value="08:00" />
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-1">Batas Alfa</label>
                            <x-time-24-input name="checkin_alfa" id="ovr-checkin-alfa" value="11:00" />
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-1">Jam Pulang</label>
                            <x-time-24-input name="checkout_start" id="ovr-checkout-start" value="16:00" />
                        </div>
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Alasan / Keterangan</label>
                    <input type="text" name="reason" placeholder="Misal: Tukar shift dengan Group B / Maintenance mesin"
                           class="w-full text-xs px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 font-medium">
                </div>

                <x-button type="submit" variant="primary" size="md" id="override-submit-btn" class="w-full justify-center">
                    Simpan Override Tanggal
                </x-button>
            </form>
        </x-card>

        <x-card class="lg:col-span-7 space-y-4">
            <div class="pb-3 border-b border-slate-100">
                <h3 class="text-sm font-extrabold text-slate-900">Daftar Override Tanggal Aktif</h3>
                <p class="text-xs text-slate-500 font-medium">Prioritas evaluasi: Siswa &gt; Grup &gt; Seluruh DU/DI &gt; Hari Libur &gt; Pola Grup.</p>
            </div>

            <div class="overflow-x-auto max-h-[380px] overflow-y-auto custom-scrollbar">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-slate-500 font-extrabold uppercase text-[10px] tracking-wider border-b border-slate-200 sticky top-0">
                        <tr>
                            <th class="py-2.5 px-3">Tanggal</th>
                            <th class="py-2.5 px-3">Target</th>
                            <th class="py-2.5 px-3">Status</th>
                            <th class="py-2.5 px-3">Keterangan</th>
                            <th class="py-2.5 px-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($overrideGroups as $ovr)
                            <tr>
                                <td class="py-2.5 px-3 font-bold text-slate-900 whitespace-nowrap">
                                    @if($ovr['is_batch'])
                                        <span>{{ $ovr['start_date']->isoFormat('D MMM') }} – {{ $ovr['end_date']->isoFormat('D MMM Y') }}</span>
                                        <span class="ml-1.5 inline-flex items-center px-1.5 py-0.5 rounded-md text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-100">
                                            {{ $ovr['is_partial'] ? $ovr['day_count'].'/'.$ovr['span_days'] : $ovr['day_count'] }} hari
                                        </span>
                                    @else
                                        {{ $ovr['start_date']->isoFormat('ddd, D MMM Y') }}
                                    @endif
                                </td>
                                <td class="py-2.5 px-3 font-semibold text-slate-700">{{ $ovr['target_label'] }}</td>
                                <td class="py-2.5 px-3">
                                    @if($ovr['override_type'] === 'work')
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-100 text-emerald-800">MASUK</span>
                                    @else
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-100 text-rose-800">LIBUR</span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3 text-slate-600">
                                    {{ $ovr['reason'] ?: '-' }}
                                    @if($ovr['target_work_group'])
                                        <span class="block text-[10px] text-indigo-600 font-semibold">Jam: {{ $ovr['target_work_group']->name }}</span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3 text-right whitespace-nowrap">
                                    @if($ovr['is_batch'])
                                        <form action="{{ route($routes['prefix'] . '.overrides.destroy-batch', array_merge($routes['company_param'], ['batchId' => $ovr['batch_id']])) }}"
                                              method="POST" onsubmit="return confirm('Hapus seluruh override rentang ({{ $ovr['day_count'] }} hari) ini?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-[11px] font-bold text-rose-600 hover:underline cursor-pointer">Hapus Rentang</button>
                                        </form>
                                    @else
                                        <form action="{{ route($routes['prefix'] . '.overrides.destroy', array_merge($routes['company_param'], ['override' => $ovr['override_id']])) }}"
                                              method="POST" onsubmit="return confirm('Hapus override tanggal ini?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-[11px] font-bold text-rose-600 hover:underline cursor-pointer">Hapus</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-8 text-center text-slate-400">Belum ada override tanggal khusus.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="text-[11px] text-slate-500 pt-2 border-t border-slate-100">
                Tips: Jika ada 1 hari tetap masuk di tengah masa libur panjang (mis. piket), tambahkan override <strong>Wajib Masuk</strong> khusus pada tanggal tersebut.
            </p>
        </x-card>
    </div>

    <!-- Section 4: Matriks Kalender Bulanan -->
    <x-card noPadding class="overflow-hidden">
        <div class="p-5 border-b border-slate-100 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div>
                <h3 class="text-sm font-extrabold text-slate-900">4. Matriks Pratinjau Jadwal Bulanan ({{ $monthStart->isoFormat('MMMM Y') }})</h3>
                <p class="text-xs text-slate-500 font-medium">Arahkan kursor ke sel tanggal untuk melihat grup, jam kerja, atau alasan override/libur. Anda juga dapat mengunduh atau mengimpor jadwal dari Excel.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <form method="GET" action="{{ $routes['index'] }}" class="flex items-center gap-2">
                    <input type="month" name="month" value="{{ $monthStart->format('Y-m') }}"
                           class="text-xs font-bold px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-800">
                    <x-button type="submit" variant="secondary" size="sm">Tampilkan</x-button>
                </form>
                <a href="{{ $routes['export_excel'] . '?month=' . $monthStart->format('Y-m') }}"
                   class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs transition-colors">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <span>Unduh Excel</span>
                </a>
                <button type="button" onclick="document.getElementById('modal-import-matrix').classList.remove('hidden')"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-xs transition-colors cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                    <span>Import Excel</span>
                </button>
            </div>
        </div>

        <div class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-[11px] border-collapse min-w-[1050px]">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 border-b border-slate-200">
                        <th class="py-2.5 px-3 text-left font-extrabold sticky left-0 bg-slate-50 z-10 min-w-[170px] border-r border-slate-200">Siswa</th>
                        <th class="py-2.5 px-2.5 text-left font-extrabold min-w-[120px]">Shift Aktif</th>
                        <th class="py-2.5 px-2 text-center font-extrabold min-w-[56px]">Masuk</th>
                        @foreach($matrix['days'] as $day)
                            <th class="py-1.5 px-1 text-center font-extrabold min-w-[26px] border-l border-slate-200/70 {{ ($day['is_sunday'] || $day['is_holiday']) ? 'bg-rose-100 text-rose-800' : '' }}"
                                title="{{ $day['holiday_title'] ?? $day['date'] }}">
                                <span class="block text-[9px] font-bold opacity-75">{{ $day['short_day'] }}</span>
                                <span>{{ $day['day'] }}</span>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($matrix['rows'] as $row)
                        @php
                            $cg = $row['current_group'];
                            $cgStyle = $cg ? ($colorStyles[$cg->color] ?? $colorStyles['indigo']) : $colorStyles['slate'];
                        @endphp
                        <tr class="hover:bg-slate-50/70">
                            <td class="py-2 px-3 font-bold text-slate-800 sticky left-0 bg-white z-10 border-r border-slate-200 truncate max-w-[170px]">
                                {{ $row['spkl']->student?->user?->name ?? '-' }}
                            </td>
                            <td class="py-2 px-2.5">
                                <span class="inline-flex px-2 py-0.5 rounded-md text-[10px] font-bold border {{ $cgStyle['pill'] }}">
                                    {{ $cg?->name ?? 'Default' }}
                                </span>
                            </td>
                            <td class="py-2 px-2 text-center font-extrabold text-slate-800">{{ $row['work_days_count'] }} hr</td>
                            @foreach($row['cells'] as $cell)
                                @php
                                    $cellStyle = $colorStyles[$cell['color']] ?? $colorStyles['indigo'];
                                    $bgClass = '';
                                    if (!$cell['covers_placement']) {
                                        $bgClass = 'bg-slate-100 text-slate-300';
                                    } elseif ($cell['is_work']) {
                                        $bgClass = $cellStyle['cell'];
                                    } elseif ($cell['is_holiday']) {
                                        $bgClass = 'bg-rose-400/80 text-white';
                                    } else {
                                        $bgClass = 'bg-white text-slate-300';
                                    }
                                @endphp
                                <td class="py-2 px-0.5 text-center border-l border-slate-200/70 font-bold {{ $bgClass }} {{ $cell['is_override'] ? 'ring-2 ring-inset ring-slate-900/60' : '' }}"
                                    title="{{ $cell['tooltip'] }}">
                                    {{ $cell['is_work'] ? '✓' : ($cell['is_holiday'] ? 'L' : '·') }}
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ 3 + count($matrix['days']) }}" class="py-8 text-center text-slate-400">
                                Belum ada siswa PKL aktif untuk ditampilkan di matriks jadwal.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-card>
</div>

<!-- Modal Import Matriks Excel -->
<div id="modal-import-matrix" onclick="if(event.target === this) this.classList.add('hidden')" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white w-full max-w-md rounded-3xl p-4 sm:p-6 max-h-[92dvh] overflow-y-auto shadow-2xl border border-slate-100 space-y-4">
        <div class="flex items-center justify-between pb-3 border-b border-slate-100">
            <div>
                <h3 class="text-base font-extrabold text-slate-900">Import Matriks Jadwal Excel</h3>
                <p class="text-xs text-slate-500 font-medium">Mendukung format kolom tanggal 1–31 bertanda ✓/teks maupun sel berwarna</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-import-matrix').classList.add('hidden')" class="p-1.5 text-slate-400 hover:text-slate-600 rounded-xl hover:bg-slate-100">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form action="{{ $routes['import_excel'] }}" method="POST" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Bulan Jadwal</label>
                <input type="month" name="month" required value="{{ $monthStart->format('Y-m') }}"
                       class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 font-bold">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Berkas Excel / CSV (.xlsx, .xls, .csv)</label>
                <input type="file" name="file" required accept=".xlsx,.xls,.csv"
                       class="w-full text-xs px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 font-semibold file:mr-3 file:py-1 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-indigo-50 file:text-indigo-700">
                <p class="text-[10.5px] text-slate-400 mt-1">Tips: Unduh matriks Excel terlebih dahulu jika butuh template resmi, atau unggah langsung file jadwal DU/DI yang memiliki kolom NAMA &amp; tanggal 1–31.</p>
            </div>

            <label class="flex items-start gap-2.5 p-3 rounded-2xl bg-slate-50 border border-slate-200 cursor-pointer">
                <input type="hidden" name="auto_create_groups" value="0">
                <input type="checkbox" name="auto_create_groups" value="1" checked class="w-4 h-4 mt-0.5 rounded text-indigo-600">
                <div>
                    <span class="block text-xs font-bold text-slate-800">Buat grup shift otomatis jika terdeteksi</span>
                    <span class="block text-[10.5px] text-slate-500">Jika ada baris judul GROUP A / GROUP B atau kolom GRUP SHIFT, sistem otomatis membentuk grup &amp; pola ganjil-genapnya.</span>
                </div>
            </label>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                <x-button type="button" variant="secondary" size="md" onclick="document.getElementById('modal-import-matrix').classList.add('hidden')">Batal</x-button>
                <x-button type="submit" variant="primary" size="md">Proses Import</x-button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Tambah / Edit Grup Kerja -->
<div id="modal-work-group" onclick="if(event.target === this) this.classList.add('hidden')" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white w-full max-w-xl rounded-3xl p-6 shadow-2xl border border-slate-100 max-h-[90vh] overflow-y-auto space-y-4">
        <div class="flex items-center justify-between pb-3 border-b border-slate-100">
            <div>
                <h3 id="group-modal-title" class="text-base font-extrabold text-slate-900">Tambah Grup Kerja / Shift</h3>
                <p class="text-xs text-slate-500 font-medium">Atur pola hari masuk dan jam kerja khusus untuk grup ini</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-work-group').classList.add('hidden')" class="p-1.5 text-slate-400 hover:text-slate-600 rounded-xl hover:bg-slate-100">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form id="form-work-group" method="POST" action="{{ $routes['groups_store'] }}" class="space-y-4">
            @csrf
            <input type="hidden" name="_method" id="group-form-method" value="POST">

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold text-slate-700 mb-1">Nama Grup / Shift</label>
                    <input type="text" name="name" id="group-name" required placeholder="Contoh: Group A (Tanggal Ganjil)"
                           class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 font-semibold">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Warna Label</label>
                    <select name="color" id="group-color" class="w-full text-xs sm:text-sm px-3 py-2.5 rounded-xl bg-slate-50 border border-slate-200 font-semibold">
                        @foreach($groupColors as $val => $label)
                            <option value="{{ $val }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Pola Hari Kerja</label>
                <select name="schedule_type" id="group-schedule-type" onchange="toggleGroupScheduleType()"
                        class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 font-semibold">
                    @foreach($scheduleTypes as $val => $label)
                        <option value="{{ $val }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <!-- Weekly Checkboxes -->
            <div id="group-weekly-box" class="hidden p-3.5 rounded-2xl bg-slate-50 border border-slate-200 space-y-2">
                <span class="text-[11px] font-bold text-slate-700 block">Pilih Hari Masuk Mingguan</span>
                <div class="grid grid-cols-7 gap-1.5">
                    @foreach($dayNames as $iso => $short)
                        <label class="cursor-pointer select-none">
                            <input type="checkbox" name="custom_work_days[]" value="{{ $iso }}" class="sr-only peer group-weekly-check">
                            <span class="block text-center py-1.5 rounded-xl text-[11px] font-bold border border-slate-200 bg-white text-slate-600 peer-checked:bg-indigo-600 peer-checked:border-indigo-600 peer-checked:text-white">
                                {{ $short }}
                            </span>
                        </label>
                    @endforeach
                </div>
            </div>

            <!-- Rolling Inputs -->
            <div id="group-rolling-box" class="hidden p-3.5 rounded-2xl bg-slate-50 border border-slate-200 grid grid-cols-3 gap-2.5">
                <div>
                    <label class="block text-[10px] font-bold text-slate-600 mb-1">Hari Masuk</label>
                    <input type="number" name="rolling_work_days" id="group-rolling-work" min="1" max="31" value="2"
                           class="w-full text-xs p-2 rounded-xl bg-white border border-slate-200 font-bold">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-slate-600 mb-1">Hari Libur</label>
                    <input type="number" name="rolling_off_days" id="group-rolling-off" min="0" max="31" value="2"
                           class="w-full text-xs p-2 rounded-xl bg-white border border-slate-200 font-bold">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-slate-600 mb-1">Mulai Siklus</label>
                    <input type="date" name="anchor_date" id="group-anchor-date" value="{{ $monthStart->format('Y-m-d') }}"
                           class="w-full text-xs p-2 rounded-xl bg-white border border-slate-200 font-semibold">
                </div>
            </div>

            <!-- Excluded Weekdays (for odd/even/rolling) -->
            <div id="group-excluded-box" class="hidden p-3.5 rounded-2xl bg-rose-50/60 border border-rose-200/70 space-y-2">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold text-rose-900">Hari Libur Rutin Mingguan</span>
                    <span class="text-[10px] text-rose-700">Hari tercentang selalu libur walau tanggal cocok pola</span>
                </div>
                <div class="grid grid-cols-7 gap-1.5">
                    @foreach($dayNames as $iso => $short)
                        <label class="cursor-pointer select-none">
                            <input type="checkbox" name="excluded_weekdays[]" value="{{ $iso }}" class="sr-only peer group-excluded-check" {{ $iso === 7 ? 'checked' : '' }}>
                            <span class="block text-center py-1.5 rounded-xl text-[11px] font-bold border border-rose-200 bg-white text-slate-600 peer-checked:bg-rose-600 peer-checked:border-rose-600 peer-checked:text-white">
                                {{ $short }}
                            </span>
                        </label>
                    @endforeach
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Kebijakan Tanggal Merah / Libur Nasional</label>
                <select name="works_on_holidays_mode" id="group-holidays-mode"
                        class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 font-semibold">
                    <option value="inherit">Ikut Pengaturan Perusahaan</option>
                    <option value="no">Libur di Tanggal Merah</option>
                    <option value="yes">Tetap Masuk di Tanggal Merah</option>
                </select>
            </div>

            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 space-y-3">
                <label class="flex items-center justify-between cursor-pointer">
                    <div>
                        <span class="text-xs font-bold text-slate-900 block">Jam Masuk &amp; Pulang Khusus Grup</span>
                        <span class="text-[11px] text-slate-500">Aktifkan jika grup/shift ini punya jam kerja sendiri</span>
                    </div>
                    <input type="hidden" name="override_hours" value="0">
                    <input type="checkbox" name="override_hours" value="1" id="group-override-hours" onchange="toggleGroupScheduleType()" class="w-4 h-4 rounded text-indigo-600">
                </label>

                <div id="group-hours-box" class="hidden pt-2.5 border-t border-slate-200 space-y-3">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-1">Mulai Masuk (Default)</label>
                            <x-time-24-input name="checkin_start" id="grp-checkin-start" value="06:00" :required="true" />
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-1">Batas Telat (Default)</label>
                            <x-time-24-input name="checkin_late" id="grp-checkin-late" value="08:00" :required="true" />
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-1">Batas Alfa (Default)</label>
                            <x-time-24-input name="checkin_alfa" id="grp-checkin-alfa" value="11:00" :required="true" />
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-1">Jam Pulang (Default)</label>
                            <x-time-24-input name="checkout_start" id="grp-checkout-start" value="16:00" :required="true" />
                        </div>
                    </div>

                    @php
                        $groupFullDays = [
                            1 => 'Senin',
                            2 => 'Selasa',
                            3 => 'Rabu',
                            4 => 'Kamis',
                            5 => 'Jumat',
                            6 => 'Sabtu',
                            7 => 'Minggu',
                        ];
                    @endphp
                    <div class="pt-3 border-t border-slate-200/70 space-y-2.5">
                        <div>
                            <span class="text-[11px] font-bold text-slate-800 block">Jam Khusus Per Hari (Opsional)</span>
                            <span class="text-[10px] text-slate-500">Pilih hari jika jam masuk/pulang berbeda (misal Senin berbeda dengan Jumat/Sabtu).</span>
                        </div>

                        <div class="grid grid-cols-7 gap-1.5">
                            @foreach($dayNames as $isoNum => $shortName)
                                <label class="cursor-pointer select-none">
                                    <input type="hidden" name="daily_work_hours[{{ $isoNum }}][enabled]" value="0">
                                    <input type="checkbox"
                                           name="daily_work_hours[{{ $isoNum }}][enabled]"
                                           value="1"
                                           id="grp-daily-enabled-{{ $isoNum }}"
                                           onchange="toggleGroupDailyHourDay({{ $isoNum }}, true)"
                                           class="sr-only peer grp-daily-enabled-check"
                                           data-iso-day="{{ $isoNum }}">
                                    <span class="block text-center py-1.5 rounded-xl text-[11px] font-bold border border-slate-200 bg-white text-slate-600 peer-checked:bg-indigo-600 peer-checked:border-indigo-600 peer-checked:text-white transition-all">
                                        {{ $shortName }}
                                    </span>
                                </label>
                            @endforeach
                        </div>

                        <div class="space-y-2">
                            @foreach($groupFullDays as $isoNum => $fullName)
                                <div id="grp-daily-card-{{ $isoNum }}" class="hidden p-3 rounded-2xl bg-white border border-slate-200/90 shadow-2xs space-y-2.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="px-2 py-0.5 rounded-lg bg-slate-100 text-slate-800 text-[11px] font-extrabold">
                                            {{ $fullName }}
                                        </span>
                                        <div class="flex items-center gap-2">
                                            <button type="button"
                                                    onclick="copyDefaultHoursToGroupDay({{ $isoNum }})"
                                                    class="text-[10.5px] font-bold text-slate-500 hover:text-slate-800 cursor-pointer">
                                                Samakan Default
                                            </button>
                                            <span class="text-slate-300">|</span>
                                            <button type="button"
                                                    onclick="disableGroupDailyHourDay({{ $isoNum }})"
                                                    class="text-[10.5px] font-bold text-rose-600 hover:text-rose-700 cursor-pointer">
                                                Hapus
                                            </button>
                                        </div>
                                    </div>

                                    <div class="grid grid-cols-2 gap-2.5">
                                        <div>
                                            <label class="block text-[10px] font-bold text-slate-600 mb-1">Mulai Masuk</label>
                                            <x-time-24-input name="daily_work_hours[{{ $isoNum }}][checkin_start]" id="grp-daily-{{ $isoNum }}-checkin-start" value="06:00" :required="false" />
                                        </div>
                                        <div>
                                            <label class="block text-[10px] font-bold text-slate-600 mb-1">Batas Telat</label>
                                            <x-time-24-input name="daily_work_hours[{{ $isoNum }}][checkin_late]" id="grp-daily-{{ $isoNum }}-checkin-late" value="08:00" :required="false" />
                                        </div>
                                        <div>
                                            <label class="block text-[10px] font-bold text-slate-600 mb-1">Batas Alfa</label>
                                            <x-time-24-input name="daily_work_hours[{{ $isoNum }}][checkin_alfa]" id="grp-daily-{{ $isoNum }}-checkin-alfa" value="11:00" :required="false" />
                                        </div>
                                        <div>
                                            <label class="block text-[10px] font-bold text-slate-600 mb-1">Jam Pulang</label>
                                            <x-time-24-input name="daily_work_hours[{{ $isoNum }}][checkout_start]" id="grp-daily-{{ $isoNum }}-checkout-start" value="16:00" :required="false" />
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                <x-button type="button" variant="secondary" size="md" onclick="document.getElementById('modal-work-group').classList.add('hidden')">Batal</x-button>
                <x-button type="submit" variant="primary" size="md">Simpan Grup</x-button>
            </div>
        </form>
    </div>
</div>

<script>
    function toggleGroupScheduleType() {
        const type = document.getElementById('group-schedule-type').value;
        document.getElementById('group-weekly-box').classList.toggle('hidden', type !== 'weekly');
        document.getElementById('group-rolling-box').classList.toggle('hidden', type !== 'rolling');
        document.getElementById('group-excluded-box').classList.toggle('hidden', !['odd_dates', 'even_dates', 'rolling'].includes(type));

        const overrideHours = document.getElementById('group-override-hours').checked;
        document.getElementById('group-hours-box').classList.toggle('hidden', !overrideHours);
    }

    function setGroupTime24(id, val) {
        if (typeof window.setTime24Value === 'function') {
            window.setTime24Value(id, val);
        }
    }

    function getGroupTime24(id, fallback) {
        const el = document.getElementById(id);
        return (el && el.value) ? String(el.value).slice(0, 5) : fallback;
    }

    function toggleGroupDailyHourDay(isoDay, seedFromDefault = false) {
        const cb = document.getElementById('grp-daily-enabled-' + isoDay);
        const card = document.getElementById('grp-daily-card-' + isoDay);
        if (!cb || !card) return;
        const enabled = cb.checked;
        card.classList.toggle('hidden', !enabled);
        if (enabled && seedFromDefault) {
            copyDefaultHoursToGroupDay(isoDay);
        }
    }

    function copyDefaultHoursToGroupDay(isoDay) {
        setGroupTime24(`grp-daily-${isoDay}-checkin-start`, getGroupTime24('grp-checkin-start', '06:00'));
        setGroupTime24(`grp-daily-${isoDay}-checkin-late`, getGroupTime24('grp-checkin-late', '08:00'));
        setGroupTime24(`grp-daily-${isoDay}-checkin-alfa`, getGroupTime24('grp-checkin-alfa', '11:00'));
        setGroupTime24(`grp-daily-${isoDay}-checkout-start`, getGroupTime24('grp-checkout-start', '16:00'));
    }

    function disableGroupDailyHourDay(isoDay) {
        const cb = document.getElementById('grp-daily-enabled-' + isoDay);
        if (cb) cb.checked = false;
        toggleGroupDailyHourDay(isoDay, false);
    }

    function resetGroupDailyHours() {
        for (let d = 1; d <= 7; d++) {
            const cb = document.getElementById('grp-daily-enabled-' + d);
            if (cb) cb.checked = false;
            const card = document.getElementById('grp-daily-card-' + d);
            if (card) card.classList.add('hidden');
        }
    }

    function openGroupModal(data = null) {
        const form = document.getElementById('form-work-group');
        const methodInput = document.getElementById('group-form-method');
        const title = document.getElementById('group-modal-title');

        resetGroupDailyHours();

        if (data) {
            title.textContent = 'Edit Grup Kerja: ' + data.name;
            form.action = data.update_url;
            methodInput.value = 'PUT';
            document.getElementById('group-name').value = data.name || '';
            document.getElementById('group-color').value = data.color || 'indigo';
            document.getElementById('group-schedule-type').value = data.schedule_type || 'odd_dates';
            document.getElementById('group-rolling-work').value = data.rolling_work_days || 2;
            document.getElementById('group-rolling-off').value = data.rolling_off_days ?? 2;
            document.getElementById('group-anchor-date').value = data.anchor_date || '{{ $monthStart->format('Y-m-d') }}';
            document.getElementById('group-holidays-mode').value = data.works_on_holidays_mode || 'inherit';
            document.getElementById('group-override-hours').checked = Boolean(data.override_hours);

            const weeklyDays = Array.isArray(data.custom_work_days) ? data.custom_work_days.map(Number) : [1, 2, 3, 4, 5];
            document.querySelectorAll('.group-weekly-check').forEach(el => {
                el.checked = weeklyDays.includes(Number(el.value));
            });

            const excludedDays = Array.isArray(data.excluded_weekdays) ? data.excluded_weekdays.map(Number) : [7];
            document.querySelectorAll('.group-excluded-check').forEach(el => {
                el.checked = excludedDays.includes(Number(el.value));
            });

            const hours = data.custom_work_hours || {};
            const setTime = setGroupTime24;
            setTime('grp-checkin-start', hours.checkin_start ? String(hours.checkin_start).slice(0, 5) : '06:00');
            setTime('grp-checkin-late', hours.checkin_late ? String(hours.checkin_late).slice(0, 5) : '08:00');
            setTime('grp-checkin-alfa', hours.checkin_alfa ? String(hours.checkin_alfa).slice(0, 5) : '11:00');
            setTime('grp-checkout-start', hours.checkout_start ? String(hours.checkout_start).slice(0, 5) : '16:00');

            const byDay = (hours.by_day && typeof hours.by_day === 'object') ? hours.by_day : {};
            for (let d = 1; d <= 7; d++) {
                const entry = byDay[String(d)] || byDay[d];
                if (entry && typeof entry === 'object') {
                    const cb = document.getElementById('grp-daily-enabled-' + d);
                    if (cb) cb.checked = true;
                    toggleGroupDailyHourDay(d, false);
                    setTime(`grp-daily-${d}-checkin-start`, entry.checkin_start ? String(entry.checkin_start).slice(0, 5) : getGroupTime24('grp-checkin-start', '06:00'));
                    setTime(`grp-daily-${d}-checkin-late`, entry.checkin_late ? String(entry.checkin_late).slice(0, 5) : getGroupTime24('grp-checkin-late', '08:00'));
                    setTime(`grp-daily-${d}-checkin-alfa`, entry.checkin_alfa ? String(entry.checkin_alfa).slice(0, 5) : getGroupTime24('grp-checkin-alfa', '11:00'));
                    setTime(`grp-daily-${d}-checkout-start`, entry.checkout_start ? String(entry.checkout_start).slice(0, 5) : getGroupTime24('grp-checkout-start', '16:00'));
                }
            }
        } else {
            title.textContent = 'Tambah Grup Kerja / Shift';
            form.action = '{{ $routes['groups_store'] }}';
            methodInput.value = 'POST';
            document.getElementById('group-name').value = '';
            document.getElementById('group-color').value = 'indigo';
            document.getElementById('group-schedule-type').value = 'odd_dates';
            document.getElementById('group-holidays-mode').value = 'inherit';
            document.getElementById('group-override-hours').checked = false;
            document.querySelectorAll('.group-weekly-check').forEach(el => {
                el.checked = [1, 2, 3, 4, 5].includes(Number(el.value));
            });
            document.querySelectorAll('.group-excluded-check').forEach(el => {
                el.checked = Number(el.value) === 7;
            });
        }

        toggleGroupScheduleType();
        document.getElementById('modal-work-group').classList.remove('hidden');
    }

    function toggleScheduleStudents(checked) {
        document.querySelectorAll('.assign-student-item').forEach(row => {
            if (!row.classList.contains('hidden')) {
                row.querySelector('.assign-student-checkbox').checked = checked;
            }
        });
    }

    function filterAssignStudents() {
        const q = (document.getElementById('assign-student-search').value || '').toLowerCase().trim();
        document.querySelectorAll('.assign-student-item').forEach(row => {
            const haystack = row.dataset.search || '';
            row.classList.toggle('hidden', q !== '' && !haystack.includes(q));
        });
    }

    function parseLocalDate(str) {
        if (!str || !/^\d{4}-\d{2}-\d{2}$/.test(str)) return null;
        const [y, m, d] = str.split('-').map(Number);
        return new Date(y, m - 1, d);
    }

    function formatLocalDate(date) {
        const y = date.getFullYear();
        const m = String(date.getMonth() + 1).padStart(2, '0');
        const d = String(date.getDate()).padStart(2, '0');
        return `${y}-${m}-${d}`;
    }

    function addMonthNoOverflow(date) {
        const targetYear = date.getFullYear() + Math.floor((date.getMonth() + 1) / 12);
        const targetMonth = (date.getMonth() + 1) % 12;
        const lastDay = new Date(targetYear, targetMonth + 1, 0).getDate();
        return new Date(targetYear, targetMonth, Math.min(date.getDate(), lastDay));
    }

    function formatIndoShortDate(date) {
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        return `${date.getDate()} ${months[date.getMonth()]} ${date.getFullYear()}`;
    }

    function setOverrideDuration(mode) {
        const modeInput = document.getElementById('override-duration-mode');
        const endCol = document.getElementById('override-end-col');
        const typeCol = document.getElementById('override-type-col');
        const startLabel = document.getElementById('override-start-label');
        const endInput = document.getElementById('override-end-date');
        const submitBtn = document.getElementById('override-submit-btn');

        modeInput.value = mode;
        const isRange = mode !== 'single';

        document.querySelectorAll('[data-duration-btn]').forEach(btn => {
            const active = btn.dataset.durationBtn === mode;
            btn.classList.toggle('bg-indigo-600', active);
            btn.classList.toggle('border-indigo-600', active);
            btn.classList.toggle('text-white', active);
            btn.classList.toggle('bg-slate-50', !active);
            btn.classList.toggle('border-slate-200', !active);
            btn.classList.toggle('text-slate-600', !active);
        });

        endCol.classList.toggle('hidden', !isRange);
        typeCol.classList.toggle('sm:col-span-2', isRange);
        startLabel.textContent = isRange ? 'Mulai Tanggal' : 'Tanggal';
        endInput.required = isRange;
        if (submitBtn) {
            submitBtn.textContent = isRange ? 'Simpan Override Rentang' : 'Simpan Override Tanggal';
        }

        syncOverrideEndDate();
    }

    function syncOverrideEndDate() {
        const mode = document.getElementById('override-duration-mode').value;
        const startInput = document.getElementById('override-start-date');
        const endInput = document.getElementById('override-end-date');
        const startDate = parseLocalDate(startInput.value);

        if (!startDate) return;

        endInput.min = startInput.value;

        if (mode === 'single') {
            endInput.value = startInput.value;
        } else if (mode === '7_days') {
            const end = new Date(startDate);
            end.setDate(end.getDate() + 6);
            endInput.value = formatLocalDate(end);
        } else if (mode === '1_month') {
            const end = addMonthNoOverflow(startDate);
            end.setDate(end.getDate() - 1);
            endInput.value = formatLocalDate(end);
        } else if (mode === 'custom') {
            const currentEnd = parseLocalDate(endInput.value);
            if (!currentEnd || currentEnd < startDate) {
                endInput.value = startInput.value;
            }
        }

        updateOverrideRangeSummary();
    }

    function updateOverrideRangeSummary() {
        const mode = document.getElementById('override-duration-mode').value;
        const summary = document.getElementById('override-range-summary');
        if (mode === 'single') {
            summary.classList.add('hidden');
            return;
        }

        const startDate = parseLocalDate(document.getElementById('override-start-date').value);
        const endDate = parseLocalDate(document.getElementById('override-end-date').value);
        if (!startDate || !endDate || endDate < startDate) {
            summary.classList.add('hidden');
            return;
        }

        const msPerDay = 24 * 60 * 60 * 1000;
        const totalDays = Math.round((endDate - startDate) / msPerDay) + 1;
        summary.textContent = `Total: ${totalDays} hari (${formatIndoShortDate(startDate)} – ${formatIndoShortDate(endDate)})`;
        summary.classList.remove('hidden');
    }

    function toggleOverrideStudents(checked) {
        document.querySelectorAll('.override-student-item').forEach(row => {
            if (!row.classList.contains('hidden')) {
                row.querySelector('.override-student-checkbox').checked = checked;
            }
        });
        updateOverrideStudentCount();
    }

    function filterOverrideStudents() {
        const q = (document.getElementById('override-student-search')?.value || '').toLowerCase().trim();
        document.querySelectorAll('.override-student-item').forEach(row => {
            const haystack = row.dataset.search || '';
            row.classList.toggle('hidden', q !== '' && !haystack.includes(q));
        });
    }

    function updateOverrideStudentCount() {
        const badge = document.getElementById('override-student-count');
        if (!badge) return;
        const count = document.querySelectorAll('.override-student-checkbox:checked').length;
        badge.textContent = `${count} dipilih`;
    }

    function toggleOverrideFields() {
        const type = document.getElementById('override-type-select').value;
        const scope = document.getElementById('override-scope-select').value;
        const customHoursCheck = document.getElementById('override-custom-hours-check');

        document.getElementById('override-group-box').classList.toggle('hidden', scope !== 'group');
        document.getElementById('override-student-box').classList.toggle('hidden', scope !== 'student');
        document.getElementById('override-work-options').classList.toggle('hidden', type !== 'work');

        if (customHoursCheck) {
            document.getElementById('override-custom-hours-box').classList.toggle('hidden', !customHoursCheck.checked);
        }
        updateOverrideStudentCount();
    }

    document.addEventListener('DOMContentLoaded', () => {
        const initialMode = document.getElementById('override-duration-mode')?.value || 'single';
        setOverrideDuration(initialMode);
        toggleOverrideFields();
    });
</script>
@endsection
