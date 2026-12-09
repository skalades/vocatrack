@php
    $hadirTepat = $hadirTepatToday ?? ($hadirToday ?? 0);
    $terlambat = $terlambatToday ?? 0;
    $izin = $izinToday ?? 0;
    $alfa = $alfaToday ?? 0;
    $initialsFn = fn ($name) => collect(explode(' ', trim($name ?? 'S')))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
@endphp

<div class="space-y-3.5 pb-10 select-none animate-fade-in">

    {{-- 1. QUICK ACTIONS (4 GRID DALAM 1 BARIS — IDENTIK BIMBINGAN & WALI KELAS) --}}
    <section class="grid grid-cols-4 gap-2">
        <a href="{{ route('kajur.companies') }}" class="flex flex-col items-center justify-center gap-1.5 p-2.5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs hover:border-[#0B2B25] active:scale-95 transition-all">
            <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-800 flex items-center justify-center">
                <svg class="w-5 h-5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5"/>
                </svg>
            </div>
            <span class="text-[10px] font-extrabold text-slate-800 text-center leading-tight">Mitra DU/DI</span>
        </a>

        <a href="{{ route('kajur.students') }}" class="flex flex-col items-center justify-center gap-1.5 p-2.5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs hover:border-[#0B2B25] active:scale-95 transition-all relative">
            <div class="w-10 h-10 rounded-xl bg-indigo-50 text-indigo-800 flex items-center justify-center relative">
                <svg class="w-5 h-5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0"/>
                </svg>
                @if($totalUnplotted > 0)
                    <span class="absolute -top-1 -right-1 min-w-[16px] h-4 px-1 rounded-full bg-amber-500 text-white text-[9px] font-black flex items-center justify-center">
                        {{ $totalUnplotted > 99 ? '99+' : $totalUnplotted }}
                    </span>
                @endif
            </div>
            <span class="text-[10px] font-extrabold text-slate-800 text-center leading-tight">Plotting</span>
        </a>

        <a href="{{ route('kajur.supervisions') }}" class="flex flex-col items-center justify-center gap-1.5 p-2.5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs hover:border-[#0B2B25] active:scale-95 transition-all">
            <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-800 flex items-center justify-center">
                <svg class="w-5 h-5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                </svg>
            </div>
            <span class="text-[10px] font-extrabold text-slate-800 text-center leading-tight">Supervisi</span>
        </a>

        <a href="{{ route('kajur.grades') }}" class="flex flex-col items-center justify-center gap-1.5 p-2.5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs hover:border-[#0B2B25] active:scale-95 transition-all">
            <div class="w-10 h-10 rounded-xl bg-purple-50 text-purple-800 flex items-center justify-center">
                <svg class="w-5 h-5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                </svg>
            </div>
            <span class="text-[10px] font-extrabold text-slate-800 text-center leading-tight">Nilai</span>
        </a>
    </section>

    {{-- 1B. PINTASAN ANALITIK KEPATUHAN JURUSAN --}}
    <a href="{{ route('kajur.compliance-analytics') }}"
       class="p-3 rounded-2xl bg-[#0B2B25] text-white border border-white/10 shadow-xs flex items-center justify-between gap-3 active:scale-[0.99] transition-all">
        <div class="flex items-center gap-2.5 min-w-0">
            <div class="w-9 h-9 rounded-xl bg-[#C6F26B] text-[#0B2B25] flex items-center justify-center shrink-0">
                <svg class="w-4.5 h-4.5 stroke-[2.2]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/>
                </svg>
            </div>
            <div class="min-w-0">
                <p class="text-xs font-extrabold text-white leading-tight truncate">Analitik Kepatuhan Jurusan</p>
                <p class="text-[10px] text-[#A9C2B9] truncate">Peringkat kelas, kinerja guru &amp; laporan PDF/CSV</p>
            </div>
        </div>
        <span class="px-2.5 py-1 rounded-xl bg-[#C6F26B] text-[#0B2B25] font-extrabold text-[10px] shrink-0">
            Buka
        </span>
    </a>

    {{-- 2. AKSES CEPAT CP & PERINGATAN BELUM PLOTTING --}}
    @if($totalUnplotted > 0)
        <section class="p-3 rounded-2xl bg-amber-50 border border-amber-200 text-amber-950 flex items-center justify-between gap-2.5">
            <div class="flex items-center gap-2 min-w-0">
                <div class="w-7 h-7 rounded-lg bg-amber-200 text-amber-900 flex items-center justify-center shrink-0">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.3 3.9L2.4 18a2 2 0 001.7 3h15.8a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z"/></svg>
                </div>
                <div class="min-w-0">
                    <p class="text-xs font-extrabold text-amber-950 leading-tight">{{ $totalUnplotted }} Siswa Belum Terplotting</p>
                    <p class="text-[10px] text-amber-800 truncate">Atur penempatan DU/DI &amp; pembimbing</p>
                </div>
            </div>
            <a href="{{ route('kajur.students', ['status' => 'unplotted']) }}" class="px-2.5 py-1 rounded-lg bg-amber-200 text-amber-950 font-bold text-[10px] shrink-0 hover:bg-amber-300 transition-colors">
                Atur
            </a>
        </section>
    @endif

    {{-- 3. REKAP KEHADIRAN HARI INI (4 KOTAK RINGKAS) --}}
    <section class="bg-white rounded-2xl border border-slate-200/80 p-3.5 space-y-2.5 shadow-2xs">
        <div class="flex items-center justify-between">
            <div>
                <h3 class="text-xs font-extrabold text-slate-900">Rekap Kehadiran Jurusan Hari Ini</h3>
                <p class="text-[10px] text-slate-400">{{ now()->isoFormat('dddd, D MMMM Y') }}</p>
            </div>
            <a href="{{ route('kajur.attendance') }}" class="text-[11px] font-extrabold text-[#0B2B25] hover:text-[#12382F] flex items-center gap-1">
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

    {{-- 3B. SISWA JURUSAN BELUM ISI JURNAL HARI INI --}}
    <x-missing-journal-today-card
        :summary="$missingJournalToday"
        role="kajur"
        variant="mobile"
        id="belum-isi-jurnal-mobile"
    />

    {{-- 4. LAPORAN KENDALA & PINTASAN CP --}}
    <section class="bg-white rounded-2xl border border-slate-200/80 p-3.5 space-y-2.5 shadow-2xs">
        <div class="flex items-center justify-between">
            <h3 class="text-xs font-extrabold text-slate-900">Kendala / Insiden Jurusan</h3>
            <a href="{{ route('kajur.competencies') }}" class="text-[11px] font-bold text-[#0B2B25] hover:underline">
                Kelola CP &rarr;
            </a>
        </div>

        <div class="space-y-2">
            @forelse($recentIncidents->take(3) as $inc)
                @php
                    $incName = $inc->studentPkl?->student?->user?->name ?? $inc->student?->name ?? 'Siswa';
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
            @empty
                <p class="text-xs text-slate-400 text-center py-3">Seluruh kegiatan PKL jurusan berjalan aman dan lancar.</p>
            @endforelse
        </div>

        <a href="{{ route('kajur.journals') }}" class="w-full py-2 px-3 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-extrabold text-xs flex items-center justify-center gap-1.5 transition-colors">
            <span>Review &amp; Override Jurnal ({{ $pendingJournalsCount }} Pending)</span>
            <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
        </a>
    </section>

    {{-- 5. PWA GURU & NOTIFIKASI WEB PUSH --}}
    <x-teacher.pwa-card />

</div>
