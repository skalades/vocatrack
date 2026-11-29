@php
    $hadirTepat = $hadirTepatToday ?? ($hadirToday ?? 0);
    $terlambat = $terlambatToday ?? 0;
    $izin = $izinToday ?? 0;
    $alfa = $alfaToday ?? 0;
    $initialsFn = fn ($name) => collect(explode(' ', trim($name ?? 'S')))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
@endphp

<div class="space-y-3.5 pb-10 select-none animate-fade-in">

    {{-- 0. FILTER ROMBEL (HANYA JIKA MENGAMPU > 1 ROMBEL) --}}
    @if(isset($classes) && $classes->count() > 1)
        <div class="flex items-center gap-1.5 overflow-x-auto py-0.5 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
            <a href="{{ route('walikelas.dashboard') }}"
               class="shrink-0 px-3 py-1.5 rounded-full text-[11px] font-bold transition-all {{ empty($activeClassFilter) ? 'bg-[#0B2B25] text-[#C6F26B] shadow-xs' : 'bg-white text-slate-600 border border-slate-200/80' }}">
                Semua ({{ $classes->count() }})
            </a>
            @foreach($classes as $cls)
                <a href="{{ route('walikelas.dashboard', ['class_id' => $cls->id]) }}"
                   class="shrink-0 px-3 py-1.5 rounded-full text-[11px] font-bold transition-all {{ $activeClassFilter == $cls->id ? 'bg-[#0B2B25] text-[#C6F26B] shadow-xs' : 'bg-white text-slate-600 border border-slate-200/80' }}">
                    {{ $cls->name }}
                </a>
            @endforeach
        </div>
    @endif

    {{-- 1. QUICK ACTIONS (4 GRID DALAM 1 BARIS — IDENTIK DASHBOARD BIMBINGAN) --}}
    <section class="grid grid-cols-4 gap-2">
        <a href="{{ route('walikelas.students') }}" class="flex flex-col items-center justify-center gap-1.5 p-2.5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs hover:border-[#0B2B25] active:scale-95 transition-all relative">
            <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-800 flex items-center justify-center relative">
                <svg class="w-5 h-5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/>
                </svg>
                @if($totalUnplotted > 0)
                    <span class="absolute -top-1 -right-1 min-w-[16px] h-4 px-1 rounded-full bg-amber-500 text-white text-[9px] font-black flex items-center justify-center">
                        {{ $totalUnplotted > 99 ? '99+' : $totalUnplotted }}
                    </span>
                @endif
            </div>
            <span class="text-[10px] font-extrabold text-slate-800 text-center leading-tight">Siswa</span>
        </a>

        <a href="{{ route('walikelas.incidents') }}" class="flex flex-col items-center justify-center gap-1.5 p-2.5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs hover:border-[#0B2B25] active:scale-95 transition-all relative">
            <div class="w-10 h-10 rounded-xl bg-rose-50 text-rose-800 flex items-center justify-center relative">
                <svg class="w-5 h-5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                </svg>
                @if($openIncidentsCount > 0)
                    <span class="absolute -top-1 -right-1 min-w-[16px] h-4 px-1 rounded-full bg-rose-500 text-white text-[9px] font-black flex items-center justify-center">
                        {{ $openIncidentsCount > 99 ? '99+' : $openIncidentsCount }}
                    </span>
                @endif
            </div>
            <span class="text-[10px] font-extrabold text-slate-800 text-center leading-tight">Kendala</span>
        </a>

        <a href="{{ route('walikelas.grades') }}" class="flex flex-col items-center justify-center gap-1.5 p-2.5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs hover:border-[#0B2B25] active:scale-95 transition-all">
            <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-800 flex items-center justify-center">
                <svg class="w-5 h-5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                </svg>
            </div>
            <span class="text-[10px] font-extrabold text-slate-800 text-center leading-tight">Nilai</span>
        </a>

        <a href="{{ route('walikelas.parent-links') }}" class="flex flex-col items-center justify-center gap-1.5 p-2.5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs hover:border-[#0B2B25] active:scale-95 transition-all">
            <div class="w-10 h-10 rounded-xl bg-purple-50 text-purple-800 flex items-center justify-center">
                <svg class="w-5 h-5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/>
                </svg>
            </div>
            <span class="text-[10px] font-extrabold text-slate-800 text-center leading-tight">Portal Ortu</span>
        </a>
    </section>

    {{-- 2. PERINGATAN SISWA BELUM TERPLOTTING (HANYA JIKA ADA) --}}
    @if($totalUnplotted > 0)
        <section class="p-3 rounded-2xl bg-amber-50 border border-amber-200 text-amber-950 flex items-center justify-between gap-2.5">
            <div class="flex items-center gap-2 min-w-0">
                <div class="w-7 h-7 rounded-lg bg-amber-200 text-amber-900 flex items-center justify-center shrink-0">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.3 3.9L2.4 18a2 2 0 001.7 3h15.8a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z"/></svg>
                </div>
                <div class="min-w-0">
                    <p class="text-xs font-extrabold text-amber-950 leading-tight">{{ $totalUnplotted }} Siswa Belum Terplotting</p>
                    <p class="text-[10px] text-amber-800 truncate">Perlu eskalasi ke Kajur / Admin Sekolah</p>
                </div>
            </div>
            <a href="{{ route('walikelas.students', ['status' => 'unplotted']) }}" class="px-2.5 py-1 rounded-lg bg-amber-200 text-amber-950 font-bold text-[10px] shrink-0 hover:bg-amber-300 transition-colors">
                Lihat
            </a>
        </section>
    @endif

    {{-- 3. REKAP KEHADIRAN HARI INI (4 KOTAK RINGKAS — IDENTIK BIMBINGAN) --}}
    <section class="bg-white rounded-2xl border border-slate-200/80 p-3.5 space-y-2.5 shadow-2xs">
        <div class="flex items-center justify-between">
            <div>
                <h3 class="text-xs font-extrabold text-slate-900">Rekap Kehadiran Hari Ini</h3>
                <p class="text-[10px] text-slate-400">{{ now()->isoFormat('dddd, D MMMM Y') }}</p>
            </div>
            <a href="{{ route('walikelas.attendance') }}" class="text-[11px] font-extrabold text-[#0B2B25] hover:text-[#12382F] flex items-center gap-1">
                <span>Detail</span>
                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
            </a>
        </div>

        <div class="grid grid-cols-4 gap-1.5 text-center">
            <div class="bg-emerald-50 border border-emerald-100 rounded-xl py-2">
                <span class="font-space text-base font-extrabold text-emerald-700 block leading-tight">{{ $hadirTepat }}</span>
                <span class="text-[9px] font-bold text-emerald-600 uppercase">Hadir</span>
            </div>
            <div class="bg-amber-50 border border-amber-100 rounded-xl py-2">
                <span class="font-space text-base font-extrabold text-amber-700 block leading-tight">{{ $terlambat }}</span>
                <span class="text-[9px] font-bold text-amber-600 uppercase">Telat</span>
            </div>
            <div class="bg-sky-50 border border-sky-100 rounded-xl py-2">
                <span class="font-space text-base font-extrabold text-sky-700 block leading-tight">{{ $izin }}</span>
                <span class="text-[9px] font-bold text-sky-600 uppercase">Izin</span>
            </div>
            <div class="bg-rose-50 border border-rose-100 rounded-xl py-2">
                <span class="font-space text-base font-extrabold text-rose-700 block leading-tight">{{ $alfa }}</span>
                <span class="text-[9px] font-bold text-rose-600 uppercase">Alfa</span>
            </div>
        </div>
    </section>

    {{-- 4. PERHATIAN KELAS (MAKSIMAL 4 ITEM, RINGKAS TANPA SCROLL BERLEBIH) --}}
    <section class="bg-white rounded-2xl border border-slate-200/80 p-3.5 space-y-2.5 shadow-2xs">
        <div class="flex items-center justify-between">
            <h3 class="text-xs font-extrabold text-slate-900">
                {{ $highAlfaStudents->isNotEmpty() ? 'Perlu Perhatian (Alfa ≥ 2)' : 'Kendala & Pembinaan Kelas' }}
            </h3>
            <a href="{{ $highAlfaStudents->isNotEmpty() ? route('walikelas.attendance') : route('walikelas.incidents') }}" class="text-[11px] font-bold text-slate-500 hover:text-slate-800">
                Semua ({{ $totalStudents }}) &rarr;
            </a>
        </div>

        <div class="space-y-2">
            @if($highAlfaStudents->isNotEmpty())
                @foreach($highAlfaStudents->take(4) as $row)
                    @php
                        $sName = $row->studentPkl?->student?->user?->name ?? 'Siswa';
                    @endphp
                    <div class="flex items-center justify-between gap-2.5 p-2.5 rounded-xl bg-slate-50 border border-slate-100 text-xs">
                        <div class="flex items-center space-x-2.5 min-w-0">
                            <div class="w-8 h-8 rounded-lg bg-white border border-slate-200 text-slate-800 font-extrabold text-[11px] flex items-center justify-center shrink-0">
                                {{ $initialsFn($sName) }}
                            </div>
                            <div class="min-w-0">
                                <h4 class="font-bold text-slate-900 truncate text-xs">{{ $sName }}</h4>
                                <p class="text-[10px] text-slate-400 font-mono truncate">{{ $row->studentPkl?->company?->name ?? '-' }}</p>
                            </div>
                        </div>
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[9px] font-bold border bg-rose-50 text-rose-700 border-rose-200 shrink-0">
                            <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                            {{ $row->alfa_count }}x Alfa
                        </span>
                    </div>
                @endforeach
            @elseif($recentIncidents->isNotEmpty())
                @foreach($recentIncidents->take(3) as $inc)
                    @php
                        $incName = $inc->studentPkl?->student?->user?->name ?? 'Siswa';
                        $isResolved = $inc->status === 'resolved';
                    @endphp
                    <div class="flex items-center justify-between gap-2.5 p-2.5 rounded-xl bg-slate-50 border border-slate-100 text-xs">
                        <div class="flex items-center space-x-2.5 min-w-0">
                            <div class="w-8 h-8 rounded-lg bg-white border border-slate-200 text-slate-800 font-extrabold text-[11px] flex items-center justify-center shrink-0">
                                {{ $initialsFn($incName) }}
                            </div>
                            <div class="min-w-0">
                                <h4 class="font-bold text-slate-900 truncate text-xs">{{ $incName }}</h4>
                                <p class="text-[10px] text-slate-500 truncate">{{ $inc->subject }}</p>
                            </div>
                        </div>
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[9px] font-bold border shrink-0 {{ $isResolved ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200' }}">
                            <span class="w-1.5 h-1.5 rounded-full {{ $isResolved ? 'bg-emerald-500' : 'bg-rose-500' }}"></span>
                            {{ $isResolved ? 'Selesai' : 'Terbuka' }}
                        </span>
                    </div>
                @endforeach
            @else
                <p class="text-xs text-slate-400 text-center py-3">Kedisiplinan baik — tidak ada catatan alfa atau kendala terbuka.</p>
            @endif
        </div>

        <a href="{{ route('walikelas.students') }}" class="w-full py-2 px-3 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-extrabold text-xs flex items-center justify-center gap-1.5 transition-colors">
            <span>Buka Daftar Siswa Rombel ({{ $totalStudents }} Siswa)</span>
            <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
        </a>
    </section>

    {{-- 5. PWA GURU & NOTIFIKASI WEB PUSH --}}
    <x-teacher.pwa-card />

</div>
