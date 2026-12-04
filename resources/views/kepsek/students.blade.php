@extends('layouts.app')

@section('title', 'Direktori & Detail Siswa PKL — Kepala Sekolah')
@section('page_title', 'Direktori & Detail Siswa PKL')
@section('page_subtitle', 'Telusuri seluruh peserta didik PKL dan klik siswa untuk melihat profil lengkap, histori presensi, foto masuk/pulang, dan jurnal')
@section('hide_header', true)

@section('content')
@php
    use App\Models\Attendance;
    use Carbon\Carbon;
@endphp
<div class="w-full space-y-6 pb-6">

    <x-page-header
        title="Direktori & Monitoring Siswa PKL"
        subtitle="Klik nama siswa atau tombol Profil 360° untuk memeriksa biodata lengkap, histori presensi, foto masuk/pulang, peta GPS, jurnal, kendala, dan penilaian."
        badge="KEPALA SEKOLAH"
    >
        <a href="{{ route('kepsek.rekap') }}"
           class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-slate-700 font-bold text-xs shadow-2xs transition-colors">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
            <span>Rekap Matriks Bulanan</span>
        </a>
    </x-page-header>

    {{-- Summary KPI Strip --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        <x-stat-card
            title="Total Siswa (Filter)"
            :value="$dirStats['total']"
            subtitle="Peserta didik sesuai filter"
            color="indigo"
        >
            <x-slot:icon>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Aktif PKL"
            :value="$dirStats['active_pkl']"
            subtitle="Memiliki penempatan industri aktif"
            color="emerald"
        >
            <x-slot:icon>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Hadir Hari Ini"
            :value="$dirStats['present_today']"
            subtitle="Tercatat masuk pada hari ini"
            color="blue"
        >
            <x-slot:icon>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Siswa Ada Catatan Alfa"
            :value="$dirStats['alfa_risk']"
            subtitle="Perlu pemantauan kedisiplinan"
            :color="$dirStats['alfa_risk'] > 0 ? 'rose' : 'emerald'"
        >
            <x-slot:icon>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            </x-slot:icon>
        </x-stat-card>
    </div>

    {{-- Filter Form --}}
    <x-card>
        <form method="GET" action="{{ route('kepsek.students') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
            <div class="sm:col-span-2">
                <label class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1">Pencarian</label>
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Nama siswa, NISN, DU/DI, atau guru..."
                       class="w-full text-xs font-semibold px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 focus:bg-white focus:outline-none focus:border-emerald-600">
            </div>

            <div>
                <label class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1">Jurusan</label>
                <select name="major_id" onchange="this.form.submit()" class="w-full text-xs font-semibold px-3 py-2.5 rounded-xl bg-slate-50 border border-slate-200 text-slate-800">
                    <option value="all">Semua Jurusan</option>
                    @foreach($majors as $m)
                        <option value="{{ $m->id }}" {{ (string) request('major_id') === (string) $m->id ? 'selected' : '' }}>
                            {{ $m->code }} — {{ $m->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1">Rombel</label>
                <select name="class_id" onchange="this.form.submit()" class="w-full text-xs font-semibold px-3 py-2.5 rounded-xl bg-slate-50 border border-slate-200 text-slate-800">
                    <option value="all">Semua Kelas</option>
                    @foreach($classes as $c)
                        <option value="{{ $c->id }}" {{ (string) request('class_id') === (string) $c->id ? 'selected' : '' }}>
                            {{ $c->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1">Mitra DU/DI</label>
                <select name="company_id" onchange="this.form.submit()" class="w-full text-xs font-semibold px-3 py-2.5 rounded-xl bg-slate-50 border border-slate-200 text-slate-800">
                    <option value="all">Semua Perusahaan</option>
                    <option value="unassigned" {{ request('company_id') === 'unassigned' ? 'selected' : '' }}>Belum Ditempatkan</option>
                    @foreach($companies as $comp)
                        <option value="{{ $comp->id }}" {{ (string) request('company_id') === (string) $comp->id ? 'selected' : '' }}>
                            {{ $comp->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1">Fokus Risiko</label>
                <select name="risk" onchange="this.form.submit()" class="w-full text-xs font-semibold px-3 py-2.5 rounded-xl bg-slate-50 border border-slate-200 text-slate-800">
                    <option value="all">Semua Siswa</option>
                    <option value="alfa" {{ request('risk') === 'alfa' ? 'selected' : '' }}>Ada Catatan Alfa</option>
                    <option value="missing_today" {{ request('risk') === 'missing_today' ? 'selected' : '' }}>Belum Absen Hari Ini</option>
                    <option value="has_incident" {{ request('risk') === 'has_incident' ? 'selected' : '' }}>Ada Kendala/SOS Aktif</option>
                </select>
            </div>

            <div class="sm:col-span-2 lg:col-span-6 flex flex-wrap items-center justify-between gap-2 pt-1">
                <div class="flex items-center gap-2">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#0B2B25] hover:bg-[#071E1A] text-[#C6F26B] text-xs font-extrabold cursor-pointer">
                        Terapkan Filter
                    </button>
                    @if(request()->hasAny(['search', 'major_id', 'class_id', 'company_id', 'status', 'risk']))
                        <a href="{{ route('kepsek.students') }}" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-bold">
                            Reset
                        </a>
                    @endif
                </div>
                <span class="text-xs text-slate-500 font-semibold">
                    Menampilkan {{ $students->count() }} dari {{ $students->total() }} siswa
                </span>
            </div>
        </form>
    </x-card>

    {{-- Students Table --}}
    <x-card noPadding>
        @if($students->isEmpty())
            <div class="py-12">
                <x-empty-state
                    title="Tidak Ada Siswa Ditemukan"
                    description="Ubah kata kunci pencarian atau filter untuk menampilkan daftar peserta didik."
                />
            </div>
        @else
            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-50/80 text-slate-500 border-b border-slate-200/80 font-extrabold uppercase text-[10px] tracking-wider">
                        <tr>
                            <th class="py-3.5 px-5">Identitas Siswa</th>
                            <th class="py-3.5 px-4">Kelas &amp; Jurusan</th>
                            <th class="py-3.5 px-4">Mitra DU/DI &amp; Pembimbing</th>
                            <th class="py-3.5 px-4 text-center">Hari Ini</th>
                            <th class="py-3.5 px-4 text-center">Kehadiran</th>
                            <th class="py-3.5 px-4 text-center">Jurnal</th>
                            <th class="py-3.5 px-4 text-center">Nilai</th>
                            <th class="py-3.5 px-5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-700 font-medium">
                        @foreach($students as $st)
                            @php
                                $spkl = $st->activePkl;
                                $atts = $spkl?->attendances ?? collect();
                                $attTotal = $atts->count();
                                $attPresent = $atts->whereIn('status', Attendance::PRESENT_STATUSES)->count();
                                $attAlfa = $atts->where('status', 'alfa')->count();
                                $attRate = $attTotal > 0 ? round(($attPresent / $attTotal) * 100) : null;
                                $todayAtt = $atts->first(fn ($a) => Carbon::parse($a->date)->toDateString() === $todayStr);

                                $journals = $spkl?->journals ?? collect();
                                $jApproved = $journals->where('status', 'approved')->count();
                                $jTotal = $journals->count();
                                $finalScore = $spkl?->assessment?->final_score;
                            @endphp
                            <tr class="hover:bg-slate-50/70 transition-colors">
                                <td class="py-3.5 px-5">
                                    <div class="flex items-center gap-2.5">
                                        <div class="w-8 h-8 rounded-xl bg-[#0B2B25] text-[#C6F26B] font-extrabold text-xs flex items-center justify-center shrink-0">
                                            {{ strtoupper(mb_substr($st->user?->name ?? 'S', 0, 1)) }}
                                        </div>
                                        <div class="min-w-0">
                                            <a href="{{ route('kepsek.students.show', $st) }}"
                                               class="font-bold text-slate-900 hover:text-emerald-700 hover:underline block truncate max-w-[190px]">
                                                {{ $st->user?->name ?? 'Siswa' }}
                                            </a>
                                            <span class="text-[10.5px] font-mono text-slate-400 block">NISN: {{ $st->nisn ?? '-' }}</span>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <span class="font-bold text-slate-800 block">{{ $st->class?->name ?? '-' }}</span>
                                    <span class="text-[10.5px] text-slate-500 block">{{ $st->class?->major?->code ?? $st->class?->major?->name ?? '-' }}</span>
                                </td>
                                <td class="py-3.5 px-4 max-w-[210px]">
                                    @if($spkl && $spkl->company)
                                        <span class="font-bold text-slate-900 block truncate">{{ $spkl->company->name }}</span>
                                        <span class="text-[10.5px] text-slate-500 block truncate">Guru: {{ $spkl->teacher?->user?->name ?? '-' }}</span>
                                    @else
                                        <span class="text-slate-400 italic">Belum ditempatkan</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                    @if($todayAtt)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-extrabold border {{ in_array($todayAtt->status, ['hadir', 'dinas_luar', 'luar_kantor'], true) ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : ($todayAtt->status === 'terlambat' ? 'bg-amber-50 text-amber-700 border-amber-200' : ($todayAtt->status === 'alfa' ? 'bg-rose-50 text-rose-700 border-rose-200' : 'bg-sky-50 text-sky-700 border-sky-200')) }}">
                                            {{ strtoupper(str_replace('_', ' ', $todayAtt->status)) }}
                                        </span>
                                        @if($todayAtt->checkin_time)
                                            <span class="block text-[10px] font-mono text-slate-400 mt-0.5">{{ substr((string) $todayAtt->checkin_time, 0, 5) }}</span>
                                        @endif
                                    @elseif($spkl)
                                        <span class="text-[10.5px] font-semibold text-slate-400">Belum Absen</span>
                                    @else
                                        <span class="text-slate-300">—</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                    @if($attRate !== null)
                                        <span class="font-mono font-extrabold {{ $attRate >= 85 ? 'text-emerald-700' : ($attRate >= 70 ? 'text-amber-700' : 'text-rose-700') }}">
                                            {{ $attRate }}%
                                        </span>
                                        <span class="block text-[10px] text-slate-400 font-mono">
                                            {{ $attPresent }}/{{ $attTotal }}
                                            @if($attAlfa > 0)
                                                &bull; <strong class="text-rose-600">{{ $attAlfa }}A</strong>
                                            @endif
                                        </span>
                                    @else
                                        <span class="text-slate-300">—</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 text-center font-mono whitespace-nowrap">
                                    <span class="font-bold text-slate-800">{{ $jApproved }}</span>
                                    <span class="text-slate-400">/{{ $jTotal }}</span>
                                </td>
                                <td class="py-3.5 px-4 text-center font-mono font-extrabold text-slate-900">
                                    {{ $finalScore !== null ? number_format($finalScore, 1) : '—' }}
                                </td>
                                <td class="py-3.5 px-5 text-right whitespace-nowrap">
                                    <a href="{{ route('kepsek.students.show', $st) }}"
                                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-[#0B2B25] hover:bg-[#071E1A] text-[#C6F26B] text-[11px] font-extrabold transition-colors shadow-2xs">
                                        <span>Profil 360&deg;</span>
                                        <span>&rarr;</span>
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($students->hasPages())
                <div class="p-4 border-t border-slate-100">
                    {{ $students->links() }}
                </div>
            @endif
        @endif
    </x-card>

</div>
@endsection
