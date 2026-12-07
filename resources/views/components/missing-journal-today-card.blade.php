@props([
    'summary' => [],
    'role' => 'guru', // 'guru' | 'kajur'
    'variant' => 'desktop', // 'desktop' | 'mobile'
    'id' => 'belum-isi-jurnal',
])

@php
    $presentCount = (int) ($summary['present_count'] ?? 0);
    $filledCount = (int) ($summary['filled_count'] ?? 0);
    $missingCount = (int) ($summary['missing_count'] ?? 0);
    $draftCount = (int) ($summary['draft_count'] ?? 0);
    $completionPct = (int) ($summary['completion_pct'] ?? 0);
    $missingStudents = collect($summary['missing_students'] ?? []);
    $hasMore = (bool) ($summary['has_more'] ?? false);

    $isKajur = $role === 'kajur';
    $isMobile = $variant === 'mobile';
    $journalsRoute = $isKajur ? route('kajur.journals') : route('guru.journals');
    $studentRouteName = $isKajur ? 'kajur.students.show' : 'guru.students.show';

    $statusLabels = [
        'hadir' => 'Hadir',
        'terlambat' => 'Terlambat',
        'dinas_luar' => 'Dinas Luar',
        'luar_kantor' => 'Luar Kantor',
    ];

    $initialsFn = fn (?string $name) => collect(explode(' ', trim($name ?? 'S')))
        ->filter()
        ->take(2)
        ->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))
        ->implode('');

    $cardBorder = $missingCount > 0
        ? 'border-amber-200/90'
        : ($presentCount > 0 ? 'border-emerald-200/80' : 'border-slate-200/80');
@endphp

<section id="{{ $id }}" {{ $attributes->merge(['class' => ($isMobile ? 'rounded-2xl p-3.5 space-y-2.5 shadow-2xs' : 'rounded-3xl p-5 space-y-4') . ' bg-white border ' . $cardBorder]) }}>
    {{-- Header --}}
    <div class="flex items-start justify-between gap-2.5">
        <div class="min-w-0">
            <div class="flex items-center gap-2 flex-wrap">
                <h3 class="{{ $isMobile ? 'text-xs' : 'text-base' }} font-extrabold text-slate-900 tracking-tight">
                    Belum Isi Jurnal Hari Ini
                </h3>
                @if($missingCount > 0)
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-100 text-amber-800 border border-amber-200">
                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                        {{ $missingCount }} siswa
                    </span>
                @elseif($presentCount > 0)
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 text-emerald-700 border border-emerald-200">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                        Lengkap 100%
                    </span>
                @endif
            </div>
            <p class="{{ $isMobile ? 'text-[10px]' : 'text-[11px]' }} text-slate-500 font-medium mt-0.5">
                @if($presentCount === 0)
                    Menunggu siswa {{ $isKajur ? 'jurusan' : 'bimbingan' }} melakukan presensi masuk hari ini.
                @elseif($missingCount === 0)
                    Seluruh {{ $presentCount }} siswa yang hadir hari ini sudah mengirimkan jurnal harian.
                @else
                    {{ $filledCount }} dari {{ $presentCount }} siswa hadir sudah isi jurnal ({{ $completionPct }}%)@if($draftCount > 0) &middot; {{ $draftCount }} masih draft @endif.
                @endif
            </p>
        </div>

        <a href="{{ $journalsRoute }}" class="{{ $isMobile ? 'text-[11px]' : 'text-xs' }} font-extrabold text-[#0B2B25] hover:text-[#12382F] inline-flex items-center gap-1 shrink-0">
            <span>Jurnal</span>
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
        </a>
    </div>

    {{-- Progress Bar saat ada siswa hadir --}}
    @if($presentCount > 0)
        <div class="space-y-1">
            <div class="h-2 rounded-full bg-slate-100 overflow-hidden">
                <div
                    class="h-full rounded-full transition-all duration-500 {{ $missingCount === 0 ? 'bg-emerald-500' : ($completionPct >= 60 ? 'bg-amber-400' : 'bg-orange-500') }}"
                    style="width: {{ max($filledCount > 0 ? 6 : 0, $completionPct) }}%"
                ></div>
            </div>
            <div class="flex items-center justify-between text-[10px] font-bold text-slate-400">
                <span class="text-emerald-700">{{ $filledCount }} sudah isi</span>
                <span class="{{ $missingCount > 0 ? 'text-amber-700' : 'text-slate-400' }}">{{ $missingCount }} belum kirim</span>
            </div>
        </div>
    @endif

    {{-- Body --}}
    @if($presentCount === 0)
        <div class="flex items-center gap-2.5 {{ $isMobile ? 'p-2.5 rounded-xl' : 'p-3.5 rounded-2xl' }} bg-slate-50 border border-slate-100">
            <span class="w-8 h-8 rounded-xl bg-white border border-slate-200 text-slate-400 flex items-center justify-center shrink-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            </span>
            <p class="{{ $isMobile ? 'text-[11px]' : 'text-xs' }} text-slate-500 font-medium leading-snug">
                Belum ada siswa tercatat hadir hari ini. Daftar siswa yang belum mengisi jurnal akan muncul otomatis di sini.
            </p>
        </div>
    @elseif($missingCount === 0)
        <div class="flex items-center gap-2.5 {{ $isMobile ? 'p-2.5 rounded-xl' : 'p-3.5 rounded-2xl' }} bg-emerald-50/70 border border-emerald-100">
            <span class="w-8 h-8 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
            </span>
            <p class="{{ $isMobile ? 'text-[11px]' : 'text-xs' }} text-emerald-900 font-semibold leading-snug">
                Tertib! Semua siswa yang hadir hari ini sudah mengisi jurnal kegiatan PKL.
            </p>
        </div>
    @else
        <div class="{{ $isMobile ? 'space-y-1.5' : 'space-y-2 max-h-96 overflow-y-auto pr-0.5' }}">
            @foreach($missingStudents as $item)
                @php
                    $studentUrl = !empty($item['student_id']) ? route($studentRouteName, $item['student_id']) : $journalsRoute;
                    $statusLabel = $statusLabels[$item['attendance_status'] ?? ''] ?? 'Hadir';
                @endphp
                <div class="flex items-center justify-between gap-2.5 {{ $isMobile ? 'p-2.5 rounded-xl' : 'p-3 rounded-2xl' }} bg-amber-50/45 hover:bg-amber-50 border border-amber-100/90 transition-colors">
                    <div class="flex items-center gap-2.5 min-w-0 flex-1">
                        <a href="{{ $studentUrl }}" class="{{ $isMobile ? 'w-8 h-8 rounded-lg text-[11px]' : 'w-9 h-9 rounded-xl text-xs' }} bg-white border border-amber-200 text-amber-900 font-extrabold flex items-center justify-center shrink-0 hover:border-amber-400 transition-colors">
                            {{ $initialsFn($item['student_name'] ?? 'S') }}
                        </a>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <a href="{{ $studentUrl }}" class="{{ $isMobile ? 'text-xs' : 'text-[13px]' }} font-bold text-slate-900 hover:text-[#0B2B25] truncate">
                                    {{ $item['student_name'] }}
                                </a>
                                @if(!empty($item['has_draft']))
                                    <span class="px-1.5 py-0.5 rounded-md text-[9px] font-extrabold bg-amber-200/80 text-amber-950 uppercase tracking-tight shrink-0">
                                        Draft
                                    </span>
                                @endif
                            </div>
                            <p class="{{ $isMobile ? 'text-[10px]' : 'text-[11px]' }} text-slate-500 truncate">
                                {{ $item['class_name'] }} &bull; {{ $item['company_name'] }}
                                @if($isKajur)
                                    &bull; Pembimbing: <span class="font-semibold text-slate-600">{{ $item['teacher_name'] }}</span>
                                @endif
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center gap-1.5 shrink-0">
                        <div class="text-right">
                            @if(!empty($item['has_checked_out']))
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[9.5px] font-extrabold bg-rose-50 text-rose-700 border border-rose-200">
                                    <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                    Pulang {{ $item['checkout_time'] }}
                                </span>
                            @elseif(!empty($item['checkin_time']))
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[9.5px] font-bold bg-white text-slate-700 border border-slate-200">
                                    Masuk {{ $item['checkin_time'] }}
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[9.5px] font-bold bg-sky-50 text-sky-700 border border-sky-200">
                                    {{ $statusLabel }}
                                </span>
                            @endif
                        </div>

                        @if(!$isKajur && !empty($item['student_pkl_id']))
                            <a
                                href="{{ route('guru.messages', ['spkl' => $item['student_pkl_id']]) }}"
                                title="Ingatkan siswa lewat pesan"
                                class="w-7 h-7 rounded-lg bg-white hover:bg-[#0B2B25] text-slate-600 hover:text-[#C6F26B] border border-slate-200 hover:border-[#0B2B25] flex items-center justify-center transition-colors shrink-0"
                            >
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 10h8M8 14h5m-9 6l1.5-4.5A8.5 8.5 0 1120.5 12a8.5 8.5 0 01-12.7 7.4L4 20z"/></svg>
                            </a>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        @if($hasMore)
            <div class="flex items-center justify-between gap-2 pt-1 text-[11px] font-semibold text-slate-500">
                <span>Menampilkan {{ $missingStudents->count() }} dari {{ $missingCount }} siswa belum isi jurnal.</span>
                <a href="{{ $journalsRoute }}" class="font-extrabold text-[#0B2B25] hover:underline shrink-0">Lihat Jurnal &rarr;</a>
            </div>
        @endif
    @endif
</section>
