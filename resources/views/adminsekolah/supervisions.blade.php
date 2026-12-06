@extends('layouts.app')

@section('page_title', 'Penugasan & Monitoring Supervisi')
@section('page_subtitle', 'Atur petugas Monitoring 1 & Monitoring 2 (termasuk Kajur & lintas DU/DI) serta rekap Berita Acara')

@section('content')
<div class="w-full space-y-6">

    <x-page-header
        title="Penugasan & Monitoring Supervisi PKL"
        subtitle="Kelola penugasan 2x monitoring lapangan (satu petugas dapat ditugaskan ke beberapa DU/DI sekaligus) tanpa mengubah guru pembimbing asli siswa."
        badge="ADMINISTRASI SEKOLAH"
    >
        <x-button type="button" variant="primary" size="sm" onclick="document.getElementById('modal-admin-assignment').classList.remove('hidden')">
            <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
            <span>Buat Penugasan Monitoring</span>
        </x-button>
    </x-page-header>

    @if($errors->any())
        <div class="bg-rose-50 border border-rose-200 text-rose-800 rounded-2xl p-4 text-xs space-y-1">
            <div class="font-bold">Gagal menyimpan penugasan:</div>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Stats Cards -->
    <div class="admin-kpi-grid grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4">
        <x-stat-card title="Surat Tugas Monitoring" :value="$stats['total_assignments']" subtitle="Penugasan khusus dibuat" color="indigo">
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2"/></svg>
            </x-slot:icon>
        </x-stat-card>
        <x-stat-card title="Target Menunggu" :value="$stats['pending_targets']" subtitle="Siswa belum dimonitoring petugas" :color="$stats['pending_targets'] > 0 ? 'amber' : 'emerald'">
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </x-slot:icon>
        </x-stat-card>
        <x-stat-card title="Target Selesai" :value="$stats['completed_targets']" subtitle="Laporan tugas telah masuk" color="emerald">
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </x-slot:icon>
        </x-stat-card>
        <x-stat-card title="Total Berita Acara" :value="$stats['total_visits']" subtitle="Seluruh kunjungan tercatat" color="blue">
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            </x-slot:icon>
        </x-stat-card>
    </div>

    <!-- Filter Bar -->
    @php
        $supActiveFilters = (request()->filled('stage') ? 1 : 0) + (request()->filled('teacher_id') ? 1 : 0) + (request()->filled('company_id') ? 1 : 0);
    @endphp
    <div class="bg-white rounded-2xl sm:rounded-3xl border border-slate-200/80 p-3 sm:p-4 shadow-xs space-y-2.5">
        <div class="admin-mobile-flex items-center justify-between gap-2">
            <span class="text-xs font-bold text-slate-700 truncate">Filter Supervisi &amp; Periode</span>
            <button type="button"
                    onclick="document.getElementById('sup-filter-panel').classList.toggle('is-open')"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border text-xs font-bold shrink-0 cursor-pointer {{ $supActiveFilters > 0 ? 'bg-[#0B2B25] text-[#C6F26B] border-[#0B2B25]' : 'bg-slate-50 text-slate-700 border-slate-200' }}">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
                <span>Filter</span>
                @if($supActiveFilters > 0)
                    <span class="px-1.5 rounded-full text-[10px] font-black bg-[#C6F26B] text-[#0B2B25]">{{ $supActiveFilters }}</span>
                @endif
            </button>
        </div>
        <form id="sup-filter-panel" method="GET" action="{{ route('adminsekolah.supervisions') }}" class="admin-filter-panel grid-cols-2 lg:flex lg:flex-wrap items-center gap-2 sm:gap-3">
            <select name="pkl_period_id" onchange="this.form.submit()" class="w-full lg:w-auto text-xs font-semibold rounded-xl border-slate-200 bg-slate-50 focus:border-indigo-500 focus:ring-indigo-500">
                @foreach($periods as $p)
                    <option value="{{ $p->id }}" {{ (int) $selectedPeriodId === (int) $p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                @endforeach
            </select>

            <select name="stage" onchange="this.form.submit()" class="w-full lg:w-auto text-xs font-semibold rounded-xl border-slate-200 bg-slate-50 focus:border-indigo-500 focus:ring-indigo-500">
                <option value="">Semua Tahapan</option>
                <option value="monitoring_1" {{ request('stage') === 'monitoring_1' ? 'selected' : '' }}>Monitoring 1</option>
                <option value="monitoring_2" {{ request('stage') === 'monitoring_2' ? 'selected' : '' }}>Monitoring 2</option>
                <option value="insidental" {{ request('stage') === 'insidental' ? 'selected' : '' }}>Insidental</option>
            </select>

            <select name="teacher_id" onchange="this.form.submit()" class="w-full lg:w-auto text-xs font-semibold rounded-xl border-slate-200 bg-slate-50 focus:border-indigo-500 focus:ring-indigo-500">
                <option value="">Semua Petugas / Guru</option>
                @foreach($teachers as $t)
                    <option value="{{ $t->id }}" {{ request('teacher_id') == $t->id ? 'selected' : '' }}>{{ $t->user->name ?? '-' }}</option>
                @endforeach
            </select>

            <select name="company_id" onchange="this.form.submit()" class="w-full lg:w-auto text-xs font-semibold rounded-xl border-slate-200 bg-slate-50 focus:border-indigo-500 focus:ring-indigo-500">
                <option value="">Semua DU/DI</option>
                @foreach($companies as $c)
                    <option value="{{ $c->id }}" {{ request('company_id') == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                @endforeach
            </select>

            @if(request()->hasAny(['stage', 'teacher_id', 'company_id']))
                <a href="{{ route('adminsekolah.supervisions', ['pkl_period_id' => $selectedPeriodId]) }}" class="col-span-2 text-xs font-bold text-slate-500 hover:text-rose-600">Reset Filter</a>
            @endif
        </form>
    </div>

    <!-- Mobile Section Switcher (Penugasan / Tracker / Berita Acara) -->
    <div class="admin-mobile-flex items-center gap-1 p-1 rounded-2xl bg-slate-200/70 border border-slate-200">
        <button type="button" data-sup-tab="assignments" onclick="switchSupMobileTab('assignments')"
                class="sup-m-tab flex-1 py-2 px-2.5 rounded-xl text-[11px] font-extrabold bg-[#0B2B25] text-[#C6F26B] shadow-xs cursor-pointer">
            Penugasan
        </button>
        <button type="button" data-sup-tab="tracker" onclick="switchSupMobileTab('tracker')"
                class="sup-m-tab flex-1 py-2 px-2.5 rounded-xl text-[11px] font-bold text-slate-600 cursor-pointer">
            Tracker DU/DI
        </button>
        <button type="button" data-sup-tab="visits" onclick="switchSupMobileTab('visits')"
                class="sup-m-tab flex-1 py-2 px-2.5 rounded-xl text-[11px] font-bold text-slate-600 cursor-pointer">
            Berita Acara
        </button>
    </div>

    <!-- Daftar Penugasan Monitoring -->
    <div id="sup-sec-assignments">
    <x-card title="Daftar Penugasan Monitoring Lapangan" noPadding>
        <x-supervision.assignments-list :assignments="$assignments" destroyRouteName="adminsekolah.supervisions.assignments.destroy" />
    </x-card>
    </div>

    <!-- Tracker 2x Monitoring per DU/DI -->
    <div id="sup-sec-tracker" data-mobile-tab-hidden="1">
    <x-card title="Tracker Ketercapaian 2x Monitoring per DU/DI" noPadding>
        <div class="admin-mobile-grid grid-cols-1 sm:grid-cols-2 gap-2.5 p-3 sm:p-4">
            @forelse($matrix as $row)
                <div class="rounded-2xl border border-slate-200/80 bg-white p-3 space-y-2 shadow-2xs">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="text-xs font-bold text-slate-900 truncate">{{ $row['company']->name ?? '-' }}</div>
                            <div class="text-[10.5px] text-slate-400 truncate">{{ $row['company']->address ?? '-' }}</div>
                        </div>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-700 shrink-0">{{ $row['students_count'] }} Siswa</span>
                    </div>
                    <div class="grid grid-cols-2 gap-1.5 text-[10.5px]">
                        <div class="rounded-xl bg-slate-50 border border-slate-100 p-2">
                            <span class="text-[9.5px] font-bold text-slate-400 uppercase block">Monitoring 1</span>
                            <span class="font-bold text-emerald-700">{{ $row['m1_done_count'] }} selesai</span>
                            @if($row['m1_assigned_count'] > 0)
                                <span class="text-amber-700 font-semibold"> &bull; {{ $row['m1_assigned_count'] }} tugas</span>
                            @endif
                        </div>
                        <div class="rounded-xl bg-slate-50 border border-slate-100 p-2">
                            <span class="text-[9.5px] font-bold text-slate-400 uppercase block">Monitoring 2</span>
                            <span class="font-bold text-emerald-700">{{ $row['m2_done_count'] }} selesai</span>
                            @if($row['m2_assigned_count'] > 0)
                                <span class="text-amber-700 font-semibold"> &bull; {{ $row['m2_assigned_count'] }} tugas</span>
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                <div class="col-span-full py-6 text-center text-xs text-slate-500">
                    Belum ada penempatan siswa PKL aktif pada periode ini.
                </div>
            @endforelse
        </div>

        <div class="admin-desktop-only overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-slate-200/80 bg-slate-50/75 text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                        <th class="py-3 px-5">Mitra DU/DI</th>
                        <th class="py-3 px-4 text-center">Siswa Aktif</th>
                        <th class="py-3 px-4">Monitoring 1</th>
                        <th class="py-3 px-4">Monitoring 2</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-xs">
                    @forelse($matrix as $row)
                        <tr class="hover:bg-slate-50/60">
                            <td class="py-3 px-5">
                                <div class="font-bold text-slate-900">{{ $row['company']->name ?? '-' }}</div>
                                <div class="text-[11px] text-slate-400">{{ $row['company']->address ?? '-' }}</div>
                            </td>
                            <td class="py-3 px-4 text-center font-bold text-slate-700">{{ $row['students_count'] }}</td>
                            <td class="py-3 px-4">
                                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-emerald-50 text-emerald-700">{{ $row['m1_done_count'] }} selesai</span>
                                @if($row['m1_assigned_count'] > 0)
                                    <span class="ml-1 px-2 py-0.5 rounded text-[11px] font-bold bg-amber-50 text-amber-700">{{ $row['m1_assigned_count'] }} ditugaskan</span>
                                @endif
                            </td>
                            <td class="py-3 px-4">
                                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-emerald-50 text-emerald-700">{{ $row['m2_done_count'] }} selesai</span>
                                @if($row['m2_assigned_count'] > 0)
                                    <span class="ml-1 px-2 py-0.5 rounded text-[11px] font-bold bg-amber-50 text-amber-700">{{ $row['m2_assigned_count'] }} ditugaskan</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-8 text-center text-slate-500">Belum ada penempatan siswa PKL aktif pada periode ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-card>
    </div>

    <!-- Riwayat Kunjungan & Berita Acara -->
    <div id="sup-sec-visits" data-mobile-tab-hidden="1">
    <x-card title="Riwayat Kunjungan & Berita Acara Sekolah" noPadding>
        <x-supervision.visits-list :visits="$visits" pdfRouteName="adminsekolah.supervisions.pdf" />
    </x-card>
    </div>

</div>

<script>
    function switchSupMobileTab(key) {
        ['assignments', 'tracker', 'visits'].forEach(function (sec) {
            const panel = document.getElementById('sup-sec-' + sec);
            if (!panel) return;
            if (sec === key) {
                panel.removeAttribute('data-mobile-tab-hidden');
            } else {
                panel.setAttribute('data-mobile-tab-hidden', '1');
            }
        });
        document.querySelectorAll('.sup-m-tab').forEach(function (btn) {
            const active = btn.dataset.supTab === key;
            btn.className = 'sup-m-tab flex-1 py-2 px-2.5 rounded-xl text-[11px] cursor-pointer ' + (active ? 'font-extrabold bg-[#0B2B25] text-[#C6F26B] shadow-xs' : 'font-bold text-slate-600');
        });
    }
</script>

<x-supervision.assignment-modal
    modalId="modal-admin-assignment"
    :actionUrl="route('adminsekolah.supervisions.assignments.store')"
    :periods="$periods"
    :selectedPeriodId="$selectedPeriodId"
    :teachers="$teachers"
    :matrix="$matrix"
/>
@endsection
