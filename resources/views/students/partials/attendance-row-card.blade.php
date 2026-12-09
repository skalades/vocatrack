@php
    use App\Services\StudentDetailService;
    use Carbon\Carbon;

    $stBadge = $statusBadgeMap[$att->status] ?? ['label' => ucfirst($att->status), 'class' => 'bg-slate-100 text-slate-700 border-slate-200'];
    $companionDutyLabel = $att->resolveCompanionFieldDutyLabel();
    $isFutureRow = $att->isFutureScheduled();
    $isMissingOut = $att->isMissingCheckout();
    $journalMeta = $att->resolveJournalIndicatorMeta();
    $modalPayload = StudentDetailService::buildAttendanceModalPayload($att, $student);
    $attDateObj = Carbon::parse($att->date);
@endphp

<div class="s360-shell-stack rounded-2xl border {{ $isFutureRow ? 'border-dashed border-slate-200 bg-slate-50/50' : 'border-slate-200/80 bg-white' }} hover:border-slate-300 transition-all p-3.5 lg:p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-3 lg:gap-4 shadow-2xs">
    {{-- Left: Date + Status + Times + Geofence --}}
    <div class="flex items-start gap-3 min-w-0 flex-1">
        <div class="w-12 lg:w-14 rounded-2xl bg-slate-50 border border-slate-200/80 py-2 px-1 text-center shrink-0">
            <span class="block text-[9.5px] font-extrabold uppercase text-slate-400">{{ $attDateObj->isoFormat('ddd') }}</span>
            <span class="block text-base lg:text-lg font-black font-mono text-slate-900 leading-tight">{{ $attDateObj->format('d') }}</span>
            <span class="block text-[9.5px] font-bold text-slate-500">{{ $attDateObj->isoFormat('MMM YY') }}</span>
        </div>

        <div class="min-w-0 flex-1 space-y-2">
            <div class="flex flex-wrap items-center gap-1.5">
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10.5px] font-extrabold border {{ $stBadge['class'] }}">
                    {{ $stBadge['label'] }}
                </span>

                @if($companionDutyLabel)
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-extrabold border bg-teal-50 text-teal-700 border-teal-200">
                        {{ $companionDutyLabel }}
                    </span>
                @endif

                @if($isFutureRow)
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200">
                        Terjadwal
                    </span>
                @endif

                <x-attendance-geofence-badge
                    :attendance="$att"
                    outsideLabel="Luar Radius Masuk"
                    :includeCheckoutWarning="true"
                />

                @if($att->isCheckinOverridden() || $att->isCheckoutOverridden())
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                        Override Pembimbing
                    </span>
                @endif

                @if($journalMeta['badge_label'])
                    @if($journalMeta['has_journal'] && $journalMeta['journal_id'])
                        <button type="button"
                                onclick="jumpToStudentJournal({{ $journalMeta['journal_id'] }})"
                                title="{{ $journalMeta['excerpt'] ? 'Klik untuk baca jurnal: ' . $journalMeta['excerpt'] : 'Klik untuk melihat detail jurnal tanggal ini' }}"
                                class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold border transition-colors cursor-pointer {{ $journalMeta['pill_class'] }}">
                            <svg class="w-3 h-3 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                            <span>{{ $journalMeta['badge_label'] }}</span>
                            @if($journalMeta['photos_count'] > 0)
                                <span class="opacity-75">&bull; {{ $journalMeta['photos_count'] }} foto</span>
                            @endif
                        </button>
                    @else
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold border {{ $journalMeta['pill_class'] }}">
                            @if($journalMeta['state'] === 'missing')
                                <svg class="w-3 h-3 shrink-0" fill="none" stroke="currentColor" stroke-width="2.3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
                            @else
                                <svg class="w-3 h-3 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                            @endif
                            <span>{{ $journalMeta['badge_label'] }}</span>
                        </span>
                    @endif
                @endif
            </div>

            <div class="s360-shell-2col grid grid-cols-2 sm:grid-cols-4 gap-2 text-xs">
                <div class="rounded-xl bg-slate-50 px-2.5 py-1.5 border border-slate-100">
                    <span class="text-[10px] text-slate-400 font-semibold block">Jam Masuk</span>
                    <span class="font-mono font-extrabold {{ $att->checkin_time ? 'text-indigo-700' : 'text-slate-400' }}">
                        {{ $att->checkin_time ? substr((string) $att->checkin_time, 0, 5) . ' WIB' : '—' }}
                    </span>
                </div>
                <div class="rounded-xl bg-slate-50 px-2.5 py-1.5 border border-slate-100">
                    <span class="text-[10px] text-slate-400 font-semibold block">Jam Pulang</span>
                    <span class="font-mono font-extrabold {{ $att->checkout_time ? 'text-emerald-700' : ($isMissingOut ? 'text-amber-600' : 'text-slate-400') }}">
                        {{ $att->checkout_time ? substr((string) $att->checkout_time, 0, 5) . ' WIB' : ($isMissingOut ? 'Belum Pulang' : '—') }}
                    </span>
                </div>
                @if($journalMeta['has_journal'] && $journalMeta['journal_id'])
                    <button type="button"
                            onclick="jumpToStudentJournal({{ $journalMeta['journal_id'] }})"
                            title="{{ $journalMeta['excerpt'] ? $journalMeta['excerpt'] : 'Buka detail jurnal tanggal ini' }}"
                            class="rounded-xl bg-slate-50 hover:bg-emerald-50/70 px-2.5 py-1.5 border border-slate-100 hover:border-emerald-200 text-left transition-colors cursor-pointer group/jbox min-w-0">
                        <span class="text-[10px] text-slate-400 font-semibold flex items-center justify-between gap-1">
                            <span>Jurnal Harian</span>
                            <span class="text-[9.5px] font-bold text-[#0B2B25] opacity-75 group-hover/jbox:opacity-100">Lihat &rarr;</span>
                        </span>
                        <span class="font-extrabold truncate block {{ $journalMeta['box_text_class'] }}">
                            {{ $journalMeta['box_label'] }}
                        </span>
                    </button>
                @else
                    <div class="rounded-xl bg-slate-50 px-2.5 py-1.5 border border-slate-100 min-w-0">
                        <span class="text-[10px] text-slate-400 font-semibold block">Jurnal Harian</span>
                        <span class="font-extrabold truncate block {{ $journalMeta['box_text_class'] }}">
                            {{ $journalMeta['box_label'] }}
                        </span>
                    </div>
                @endif
                <div class="rounded-xl bg-slate-50 px-2.5 py-1.5 border border-slate-100 min-w-0">
                    <span class="text-[10px] text-slate-400 font-semibold block">Mitra DU/DI</span>
                    <span class="font-bold text-slate-800 truncate block">{{ $att->studentPkl?->company?->name ?? '-' }}</span>
                </div>
            </div>

            @if($att->checkout_notes)
                <p class="text-[11px] text-slate-600 bg-slate-50/80 border border-slate-100 rounded-xl px-3 py-2 leading-relaxed">
                    <strong class="text-slate-700">Catatan:</strong> {{ $att->checkout_notes }}
                </p>
            @endif
        </div>
    </div>

    {{-- Right/Bottom: Side-by-side Check-in & Check-out Photos + Detail Button --}}
    <div class="flex items-end gap-2.5 shrink-0 pt-2.5 lg:pt-0 border-t lg:border-t-0 border-slate-100">
        {{-- Foto Masuk --}}
        <div class="text-center space-y-1 shrink-0">
            <span class="block text-[9.5px] font-bold text-slate-500">Foto Masuk</span>
            @if($att->checkin_photo_url)
                <button type="button"
                        onclick="openImageLightbox('{{ $att->checkin_photo_url }}', 'Foto Masuk — {{ addslashes($studentName) }} ({{ $attDateObj->format('d/m/Y') }})')"
                        class="group relative w-16 h-16 lg:w-20 lg:h-20 rounded-xl lg:rounded-2xl overflow-hidden border border-slate-200 bg-slate-100 block cursor-pointer shadow-2xs">
                    <img src="{{ $att->checkin_photo_url }}" alt="Foto Masuk" loading="lazy" class="w-full h-full object-cover group-hover:scale-105 transition-transform">
                    <span class="absolute inset-0 bg-slate-950/35 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center text-white text-[10px] font-bold">
                        Perbesar
                    </span>
                </button>
            @else
                <div class="w-16 h-16 lg:w-20 lg:h-20 rounded-xl lg:rounded-2xl border border-dashed border-slate-200 bg-slate-50 flex flex-col items-center justify-center text-slate-400 text-[9.5px] font-semibold">
                    <svg class="w-4 h-4 mb-0.5 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    <span>Kosong</span>
                </div>
            @endif
        </div>

        {{-- Foto Pulang --}}
        <div class="text-center space-y-1 shrink-0">
            <span class="block text-[9.5px] font-bold text-slate-500">Foto Pulang</span>
            @if($att->checkout_photo_url)
                <button type="button"
                        onclick="openImageLightbox('{{ $att->checkout_photo_url }}', 'Foto Pulang — {{ addslashes($studentName) }} ({{ $attDateObj->format('d/m/Y') }})')"
                        class="group relative w-16 h-16 lg:w-20 lg:h-20 rounded-xl lg:rounded-2xl overflow-hidden border border-emerald-200 bg-slate-100 block cursor-pointer shadow-2xs">
                    <img src="{{ $att->checkout_photo_url }}" alt="Foto Pulang" loading="lazy" class="w-full h-full object-cover group-hover:scale-105 transition-transform">
                    <span class="absolute inset-0 bg-slate-950/35 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center text-white text-[10px] font-bold">
                        Perbesar
                    </span>
                </button>
            @else
                <div class="w-16 h-16 lg:w-20 lg:h-20 rounded-xl lg:rounded-2xl border border-dashed border-slate-200 bg-slate-50 flex flex-col items-center justify-center text-slate-400 text-[9.5px] font-semibold">
                    <svg class="w-4 h-4 mb-0.5 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    <span>Kosong</span>
                </div>
            @endif
        </div>

        {{-- Open Detail & GPS Map Modal + Admin Delete --}}
        <div class="flex-1 min-w-0 flex flex-col gap-1.5">
            <button type="button"
                    onclick='showAttendanceDetail(@json($modalPayload))'
                    class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2.5 h-16 lg:h-auto rounded-xl bg-[#0B2B25] hover:bg-[#071E1A] active:scale-[0.98] text-[#C6F26B] text-xs font-extrabold transition-all shadow-xs cursor-pointer">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><circle cx="12" cy="11" r="2"/></svg>
                <span class="truncate">Detail &amp; Peta</span>
            </button>
            @if($portalMeta['canDeleteAttendance'] ?? false)
                @php
                    $deleteAttPayload = [
                        'delete_url' => route('adminsekolah.attendance-monitoring.destroy', $att),
                        'student_name' => $studentName,
                        'date_label' => $attDateObj->isoFormat('dddd, D MMMM Y'),
                        'status_label' => $stBadge['label']
                            . ($att->checkin_time ? ' • Masuk ' . substr((string) $att->checkin_time, 0, 5) . ' WIB' : '')
                            . ($att->checkout_time ? ' • Pulang ' . substr((string) $att->checkout_time, 0, 5) . ' WIB' : ''),
                    ];
                @endphp
                <button type="button"
                        onclick='openDeleteAttendanceModal(@json($deleteAttPayload))'
                        class="w-full inline-flex items-center justify-center gap-1 px-3 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-[11px] font-bold transition-colors cursor-pointer">
                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    <span>Hapus Presensi</span>
                </button>
            @endif
        </div>
    </div>
</div>
