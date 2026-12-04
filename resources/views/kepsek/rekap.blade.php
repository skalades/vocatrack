@extends('layouts.app')

@section('page_title', 'Rekapitulasi Presensi Kelas (Matriks Bulanan)')
@section('page_subtitle', 'Penyajian matriks absensi siswa per tanggal dengan kode status interaktif, foto bukti, dan ringkasan total')

@section('content')
@php
    use App\Services\StudentDetailService;
@endphp
<div class="w-full space-y-6 sm:space-y-8 animate-in fade-in duration-300">

    <!-- Enterprise Hero Header -->
    <x-page-header
        title="Rekapitulasi Presensi Matriks Bulanan"
        subtitle="Klik nama siswa untuk membuka Profil 360° lengkap, atau klik kode status pada tanggal tertentu untuk melihat jam masuk/pulang, swafoto, dan peta GPS."
        badge="KEPALA SEKOLAH"
    >
        <a href="{{ route('kepsek.students', array_filter(['class_id' => $selectedClassId])) }}"
           class="inline-flex items-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-slate-700 font-bold text-xs shadow-2xs transition-colors">
            <span>Direktori Siswa</span>
        </a>
        <a href="{{ route('kepsek.rekap.export', ['class_id' => $selectedClassId, 'month' => $month]) }}"
           class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs sm:text-sm shadow-lg shadow-emerald-600/25 transition-all cursor-pointer">
            <svg class="w-4 h-4 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            <span>Unduh Excel / CSV</span>
        </a>
    </x-page-header>

    <!-- Top KPI Stat Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-5">
        <x-stat-card
            title="Rata-rata Kehadiran Kelas"
            :value="($classSummary['avg_rate'] ?? 0) . '%'"
            :subtitle="$studentPkls->count() . ' siswa aktif pada rombel terpilih'"
            color="emerald"
        >
            <x-slot:icon>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Total Hadir & Dinas"
            :value="$classSummary['total_hadir'] ?? 0"
            :subtitle="'Termasuk ' . ($classSummary['total_terlambat'] ?? 0) . ' catatan terlambat'"
            color="indigo"
        >
            <x-slot:icon>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Total Izin / Sakit"
            :value="$classSummary['total_izin_sakit'] ?? 0"
            :subtitle="\Carbon\Carbon::parse($month . '-01')->translatedFormat('F Y') . ' (' . $daysInMonth . ' hari)'"
            color="amber"
        >
            <x-slot:icon>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Total Alfa Bulan Ini"
            :value="$classSummary['total_alfa'] ?? 0"
            subtitle="Ketidakhadiran tanpa keterangan"
            :color="($classSummary['total_alfa'] ?? 0) > 0 ? 'rose' : 'emerald'"
        >
            <x-slot:icon>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            </x-slot:icon>
        </x-stat-card>
    </div>

    <!-- Filters Card -->
    <x-card>
        <div class="flex items-center justify-between pb-3.5 mb-4 border-b border-slate-100">
            <div>
                <h3 class="text-sm font-extrabold text-slate-900 tracking-tight">Filter Rekapitulasi Matriks Presensi</h3>
                <p class="text-xs text-slate-500 font-medium">Tentukan rombel kelas dan bulan periode yang ingin ditinjau</p>
            </div>
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700">
                <span class="w-1.5 h-1.5 rounded-full bg-indigo-500"></span>
                Sel Tanggal Interaktif
            </span>
        </div>

        <form method="GET" class="flex flex-col sm:flex-row sm:items-end gap-3.5">
            <div class="flex-1 min-w-[220px]">
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Pilih Rombel Kelas</label>
                <select name="class_id" class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-bold text-slate-900 transition-colors">
                    @foreach($classes as $c)
                        <option value="{{ $c->id }}" {{ $selectedClassId == $c->id ? 'selected' : '' }}>
                            {{ $c->name }} ({{ $c->major->name }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Periode Bulan</label>
                <input type="month" name="month" value="{{ $month }}" class="w-full sm:w-auto text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-bold text-slate-900 font-mono transition-colors">
            </div>
            <div class="flex items-center gap-2">
                <x-button type="submit" variant="primary" size="md" class="w-full sm:w-auto shadow-md shadow-indigo-600/20">
                    <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    Tampilkan Rekap
                </x-button>
                <a href="{{ route('kepsek.rekap.export', ['class_id' => $selectedClassId, 'month' => $month]) }}"
                   class="sm:hidden w-full inline-flex items-center justify-center gap-1.5 px-3.5 py-2.5 rounded-xl bg-emerald-600 text-white font-bold text-xs shadow-md shadow-emerald-600/20">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    Unduh File
                </a>
            </div>
        </form>
    </x-card>

    <!-- Matrix Legend -->
    <div class="p-3.5 bg-white rounded-2xl border border-slate-100 shadow-xs flex flex-wrap items-center justify-between gap-3 text-xs">
        <div class="flex items-center space-x-2">
            <span class="w-2 h-2 rounded-full bg-indigo-500 animate-pulse"></span>
            <span class="text-xs font-extrabold text-slate-800 uppercase tracking-wider text-[11px]">Legenda Status Presensi (Klik Sel untuk Detail &amp; Foto):</span>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200/60">
                <span class="font-mono font-black">H</span> Hadir
            </span>
            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold bg-amber-50 text-amber-700 border border-amber-200/60">
                <span class="font-mono font-black">T</span> Terlambat
            </span>
            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold bg-sky-50 text-sky-700 border border-sky-200/60">
                <span class="font-mono font-black">I</span> Izin
            </span>
            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold bg-purple-50 text-purple-700 border border-purple-200/60">
                <span class="font-mono font-black">S</span> Sakit
            </span>
            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold bg-teal-50 text-teal-700 border border-teal-200/60">
                <span class="font-mono font-black">DL</span> Dinas Luar
            </span>
            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200/60">
                <span class="font-mono font-black">LK</span> WFH / Luar Kantor
            </span>
            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200/60">
                <span class="font-mono font-black">A</span> Alfa
            </span>
        </div>
    </div>

    <!-- Matrix Table Card -->
    @php
        $weekendDays = [];
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $weekendDays[$d] = \Carbon\Carbon::parse($month . '-' . $d)->isWeekend();
        }
    @endphp
    <x-card noPadding>
        <div class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-center text-xs border-collapse min-w-[1260px]">
                <thead class="bg-slate-50 text-slate-600 font-extrabold border-b border-slate-200 text-[10px] tracking-wider uppercase">
                    <tr>
                        <th class="py-3.5 px-4 text-left sticky left-0 bg-slate-50 z-20 min-w-[215px] border-r border-slate-200 shadow-sm">Nama Siswa &amp; NISN</th>
                        @for($d = 1; $d <= $daysInMonth; $d++)
                            <th class="py-2.5 px-1 min-w-[28px] border-r border-slate-200/60 font-mono {{ ($weekendDays[$d] ?? false) ? 'bg-rose-50/80 text-rose-600 font-black' : '' }}">
                                {{ $d }}
                            </th>
                        @endfor
                        <th class="py-2.5 px-2 bg-emerald-50 text-emerald-900 border-r border-slate-200 font-mono font-bold">H</th>
                        <th class="py-2.5 px-2 bg-amber-50 text-amber-900 border-r border-slate-200 font-mono font-bold">T</th>
                        <th class="py-2.5 px-2 bg-sky-50 text-sky-900 border-r border-slate-200 font-mono font-bold">I</th>
                        <th class="py-2.5 px-2 bg-purple-50 text-purple-900 border-r border-slate-200 font-mono font-bold">S</th>
                        <th class="py-2.5 px-2 bg-teal-50 text-teal-900 border-r border-slate-200 font-mono font-bold">DL</th>
                        <th class="py-2.5 px-2 bg-indigo-50 text-indigo-900 border-r border-slate-200 font-mono font-bold">LK</th>
                        <th class="py-2.5 px-2 bg-rose-50 text-rose-900 border-r border-slate-200 font-mono font-bold">A</th>
                        <th class="py-2.5 px-2 bg-slate-100 text-slate-800 border-r border-slate-200 font-mono font-bold" title="Hari Kerja Efektif Sesuai Shift">Wajib</th>
                        <th class="py-2.5 px-2 bg-emerald-100 text-emerald-900 font-mono font-bold">% Hadir</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-[11px] font-medium text-slate-700">
                    @forelse(($rekapRows ?? []) as $item)
                        @php
                            $sp = $item['spkl'];
                            $c = $item['counts'];
                        @endphp
                        <tr class="hover:bg-slate-50/70 transition-colors group">
                            <td class="py-2.5 px-4 text-left sticky left-0 bg-white group-hover:bg-slate-50 z-10 border-r border-slate-200 shadow-sm transition-colors">
                                <a href="{{ route('kepsek.students.show', ['student' => $sp->student_id, 'month' => $month]) }}"
                                   class="flex items-center space-x-2.5 group/link"
                                   title="Klik untuk melihat profil 360°, foto absensi & jurnal {{ $sp->student->user->name }}">
                                    <div class="w-7 h-7 rounded-lg bg-[#0B2B25] text-[#C6F26B] font-bold text-[10px] flex items-center justify-center shrink-0">
                                        {{ strtoupper(mb_substr($sp->student->user->name, 0, 1)) }}
                                    </div>
                                    <div class="min-w-0">
                                        <span class="font-bold text-slate-900 group-hover/link:text-emerald-700 group-hover/link:underline block truncate max-w-[155px] sm:max-w-[185px]">{{ $sp->student->user->name }}</span>
                                        <span class="text-[9px] font-mono text-slate-400 block">{{ $sp->student->nisn }} &bull; {{ $item['group_name'] }}</span>
                                    </div>
                                </a>
                            </td>
                            @for($d = 1; $d <= $daysInMonth; $d++)
                                @php
                                    $isWeekend = $weekendDays[$d] ?? false;
                                    $cell = $item['cells'][$d] ?? ['code' => '-', 'is_off' => false, 'attendance' => null];
                                    $code = $cell['code'];
                                    $attRecord = $cell['attendance'] ?? null;
                                    $cellColor = match($code) {
                                        'H' => 'text-emerald-700 font-black bg-emerald-50/50',
                                        'T' => 'text-amber-700 font-black bg-amber-50/50',
                                        'I' => 'text-sky-700 font-black bg-sky-50/50',
                                        'S' => 'text-purple-700 font-black bg-purple-50/50',
                                        'DL' => 'text-teal-700 font-black bg-teal-50/50',
                                        'LK' => 'text-indigo-700 font-black bg-indigo-50/50',
                                        'A' => 'text-rose-700 font-black bg-rose-50/50',
                                        'OFF' => 'bg-slate-100/80 text-slate-400 font-semibold',
                                        default => ($isWeekend ? 'bg-slate-100/60 text-slate-300 font-normal' : 'text-slate-300 font-normal')
                                    };
                                @endphp
                                <td class="py-1.5 px-0.5 border-r border-slate-100 font-mono text-[10px] {{ $cellColor }}">
                                    @if($attRecord)
                                        @php
                                            $attRecord->setRelation('studentPkl', $sp);
                                            $cellPayload = StudentDetailService::buildAttendanceModalPayload($attRecord, $sp->student);
                                        @endphp
                                        <button type="button"
                                                onclick='showAttendanceDetail(@json($cellPayload))'
                                                title="Klik untuk lihat detail, foto masuk/pulang & GPS tanggal {{ $d }}"
                                                class="w-full h-full py-0.5 rounded hover:ring-2 hover:ring-indigo-400 cursor-pointer transition-all">
                                            {{ $code }}
                                        </button>
                                    @else
                                        {{ $code === 'OFF' ? '·' : $code }}
                                    @endif
                                </td>
                            @endfor
                            <td class="py-2.5 px-2 font-bold font-mono text-emerald-800 bg-emerald-50/40 border-r border-slate-200">{{ $c['H'] }}</td>
                            <td class="py-2.5 px-2 font-bold font-mono text-amber-800 bg-amber-50/40 border-r border-slate-200">{{ $c['T'] }}</td>
                            <td class="py-2.5 px-2 font-bold font-mono text-sky-800 bg-sky-50/40 border-r border-slate-200">{{ $c['I'] }}</td>
                            <td class="py-2.5 px-2 font-bold font-mono text-purple-800 bg-purple-50/40 border-r border-slate-200">{{ $c['S'] }}</td>
                            <td class="py-2.5 px-2 font-bold font-mono text-teal-800 bg-teal-50/40 border-r border-slate-200">{{ $c['DL'] }}</td>
                            <td class="py-2.5 px-2 font-bold font-mono text-indigo-800 bg-indigo-50/40 border-r border-slate-200">{{ $c['LK'] }}</td>
                            <td class="py-2.5 px-2 font-bold font-mono text-rose-800 bg-rose-50/40 border-r border-slate-200">{{ $c['A'] }}</td>
                            <td class="py-2.5 px-2 font-bold font-mono text-slate-700 bg-slate-50 border-r border-slate-200">{{ $item['scheduled_days'] }}</td>
                            <td class="py-2.5 px-2 font-extrabold font-mono text-emerald-900 bg-emerald-50/70">
                                {{ $item['attendance_rate'] !== null ? ($item['attendance_rate'] . '%') : '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $daysInMonth + 10 }}" class="py-12">
                                <x-empty-state
                                    title="Tidak Ada Siswa Terdaftar"
                                    description="Tidak ada data siswa PKL terdaftar pada rombel kelas yang dipilih."
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-card>

</div>

<x-attendance-detail-modal />
@endsection
