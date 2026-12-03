@extends('layouts.student-mobile')

@section('title', 'Jurnal PKL — VokaTrack Siswa')

@php
    $studentName = auth()->user()->name ?? 'Raka Pratama';
    $todayStr = \Carbon\Carbon::today()->toDateString();
    $canFillToday = (bool) ($canFillTodayJournal ?? false);
    $eligibilityReason = $journalEligibility['reason_code'] ?? null;
    $todayLoIds = ($todayJournal ?? null) ? $todayJournal->learningObjectives->pluck('id')->toArray() : [];
    $editingDate = old('date', $todayStr);
    $editingRevisionJournal = ($editingDate !== $todayStr && isset($spkl) && $spkl)
        ? \App\Models\Journal::where('student_pkl_id', $spkl->id)->forDate($editingDate)->where('status', 'revision')->first()
        : null;
    $isInitialRevisionMode = (bool) $editingRevisionJournal;
    $initialCanEdit = $canFillToday || $isInitialRevisionMode;
    $defaultButtonText = !($isPklStarted ?? false)
        ? 'PKL Belum Dimulai'
        : (!$canFillToday
            ? match($eligibilityReason) {
                'izin' => 'Izin — Tidak Perlu Isi Jurnal',
                'sakit' => 'Sakit — Tidak Perlu Isi Jurnal',
                'alfa' => 'Alfa — Tidak Dapat Isi Jurnal',
                default => 'Presensi Masuk Terlebih Dahulu',
            }
            : 'Simpan Jurnal');
    $initialSubmitText = $isInitialRevisionMode ? 'Kirim Revisi Jurnal' : $defaultButtonText;
@endphp

@section('content')
<div class="relative w-full flex flex-col font-sans select-none animate-fade-in pb-20">

    @if(!$spkl)
        <!-- Siswa Belum Di-Plotting -->
        <div class="p-5 pt-8 text-center bg-white rounded-[26px] m-5 border border-amber-200 shadow-sm">
            <div class="w-16 h-16 rounded-full bg-[#FFF1D6] text-[#7A4B00] flex items-center justify-center mx-auto text-2xl font-bold">
                ⏳
            </div>
            <h2 class="font-space font-bold text-lg text-[#10211D] mt-3">Belum Memiliki Penempatan PKL</h2>
            <p class="text-xs text-[#5A6B65] mt-1 max-w-[280px] mx-auto leading-relaxed">
                Anda belum memiliki penugasan PKL aktif. Logbook jurnal harian akan terbuka setelah penempatan mitra DU/DI Anda selesai dilakukan oleh sekolah.
            </p>
            <a href="{{ route('student.home') }}" class="inline-block mt-4 px-5 py-2.5 rounded-full bg-[#0B2B25] text-white text-xs font-bold">
                Kembali ke Beranda
            </a>
        </div>
    @else
        <!-- Top Dark Green Curved Header Banner -->
        <div class="absolute left-0 top-0 right-0 h-[176px] bg-[#0B2B25] rounded-b-[32px] overflow-hidden pointer-events-none">
            <svg width="390" height="176" viewBox="0 0 390 176" aria-hidden="true" class="absolute left-0 top-0 w-full h-full object-cover opacity-60">
                <circle cx="360" cy="20" r="56" fill="none" stroke="#12382F" stroke-width="2"/>
                <circle cx="360" cy="20" r="96" fill="none" stroke="#12382F" stroke-width="2"/>
                <circle cx="360" cy="20" r="136" fill="none" stroke="#12382F" stroke-width="2"/>
            </svg>
        </div>

    <!-- Main Content Container with relative positioning -->
    <div class="relative z-10 flex flex-col px-5 pt-5 box-border">

        <!-- Title & Week Badge Row -->
        <div class="flex items-center justify-between h-11">
            <h1 class="font-space font-bold text-[26px] leading-tight text-white">Jurnal PKL</h1>
            <div class="flex items-center gap-2">
                <span class="bg-[#C6F26B]/16 text-[#C6F26B] rounded-full px-3 py-1.5 text-[12.5px] font-bold">
                    Minggu ke-{{ $currentWeek ?? 6 }}
                </span>
                <a href="{{ route('student.profile') }}" title="Profil Siswa" aria-label="Profil Siswa"
                   class="flex items-center justify-center w-8 h-8 rounded-full bg-white/10 text-white hover:bg-white/20 hover:text-[#C6F26B] transition-colors shrink-0">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="8" r="4"/>
                        <path d="M20 21a8 8 0 1 0-16 0"/>
                    </svg>
                </a>
            </div>
        </div>

        <!-- Weekly Horizontal Calendar Strip (5 Days) -->
        <div class="grid grid-cols-5 gap-2 mt-3">
            @foreach($weeklyDays as $wDay)
                <div class="h-[62px] rounded-[18px] flex flex-col items-center justify-center gap-0.5 transition-all {{ $wDay['is_today'] ? 'bg-[#C6F26B] text-[#0B2B25] shadow-xs' : 'bg-white/[0.09] text-[#A9C2B9]' }}"
                     aria-label="{{ $wDay['short'] }} {{ $wDay['date_num'] }}{{ $wDay['is_today'] ? ', Hari ini' : '' }}">
                    <span class="text-[11px] font-bold">{{ $wDay['short'] }}</span>
                    <span class="font-space text-xl font-bold leading-none">{{ $wDay['date_num'] }}</span>
                </div>
            @endforeach
        </div>

        <!-- Today's Journal Form Card -->
        @if(!$isPklStarted)
            <div class="mt-4 p-4 rounded-3xl bg-[#F4FAF6] border border-[#D5EADB] text-[#0B2B25] flex items-center gap-3">
                <span class="w-8 h-8 rounded-full bg-[#E0EBF5] text-[#1E5680] flex items-center justify-center shrink-0 font-bold">
                    ℹ
                </span>
                <div class="text-xs leading-relaxed text-[#36504A]">
                    <strong>Pelaksanaan PKL Belum Dimulai:</strong> Jadwal PKL di {{ $spkl->company->name ?? 'industri' }} belum resmi dimulai. Pengisian jurnal harian saat ini dianulir / belum diwajibkan.
                </div>
            </div>
        @elseif(!$canFillToday)
            <div class="mt-4 p-4 rounded-3xl {{ $eligibilityReason === 'no_attendance' ? 'bg-[#FFFDF6] border-[#F3E2BA]' : 'bg-[#F4FAF6] border-[#D5EADB]' }} border text-[#0B2B25] flex flex-col gap-2.5">
                <div class="flex items-start gap-3">
                    <span class="w-8 h-8 rounded-full {{ $eligibilityReason === 'no_attendance' ? 'bg-[#FFF1D6] text-[#7A4B00]' : 'bg-[#E0EBF5] text-[#1E5680]' }} flex items-center justify-center shrink-0 font-bold">
                        {{ $eligibilityReason === 'no_attendance' ? '!' : 'ℹ' }}
                    </span>
                    <div class="text-xs leading-relaxed text-[#36504A] flex-1">
                        @if($eligibilityReason === 'no_attendance')
                            <strong class="block text-[#10211D]">Presensi Masuk Diperlukan</strong>
                            Anda belum melakukan presensi masuk hari ini. Silakan lakukan presensi masuk terlebih dahulu sebelum mengisi jurnal harian.
                        @else
                            <strong class="block text-[#10211D]">Status Presensi Hari Ini: {{ ucfirst($eligibilityReason ?? '-') }}</strong>
                            {{ $journalEligibility['message'] ?? 'Anda tidak diwajibkan mengisi jurnal harian pada status presensi ini.' }}
                        @endif
                        @if(($statusCounts['revision'] ?? 0) > 0)
                            <span class="block mt-1 text-[#7A4B00] font-semibold">
                                Anda memiliki {{ $statusCounts['revision'] }} jurnal berstatus Revisi — ketuk pada Riwayat Jurnal di bawah untuk memperbaikinya.
                            </span>
                        @endif
                    </div>
                </div>
                @if($eligibilityReason === 'no_attendance')
                    <a href="{{ route('student.attendance') }}" class="inline-flex items-center justify-center gap-2 h-10 px-4 rounded-full bg-[#0B2B25] hover:bg-[#12382F] text-white text-xs font-bold transition-colors self-start">
                        <span>Presensi Masuk Sekarang</span>
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M5 12h14M12 5l7 7-7 7"/>
                        </svg>
                    </a>
                @endif
            </div>
        @endif

        <div class="mt-5 bg-white rounded-[26px] p-4 flex flex-col gap-3 shadow-[0_10px_30px_rgba(11,43,37,0.1)] border border-slate-100">
            
            <form action="{{ route('student.journal.store') }}" method="POST" enctype="multipart/form-data" id="journal-main-form" data-has-existing-photo="{{ ($todayJournal && $todayJournal->photos->isNotEmpty()) ? '1' : '0' }}" class="flex flex-col gap-3">
                @csrf
                <input type="hidden" name="date" id="journal-date-input" value="{{ old('date', $todayStr) }}">
                <input type="hidden" name="action_type" id="journal-action-type" value="submit">

                <div id="journal-revision-banner" class="{{ $isInitialRevisionMode ? '' : 'hidden ' }}p-3 rounded-2xl bg-[#FFF1D6] border border-amber-200 text-[#7A4B00] flex items-center justify-between gap-2">
                    <div class="text-xs leading-snug min-w-0">
                        <strong class="block">Mode Revisi Jurnal</strong>
                        <span id="journal-revision-date-label" class="block truncate">{{ $editingRevisionJournal ? 'Tanggal: ' . \Carbon\Carbon::parse($editingRevisionJournal->date)->isoFormat('dddd, D MMMM Y') : 'Memperbaiki jurnal' }}</span>
                    </div>
                    <button type="button" onclick="cancelJournalRevisionMode()" class="px-3 py-1.5 rounded-full bg-white text-[#7A4B00] border border-amber-300 text-[11px] font-bold shrink-0 cursor-pointer hover:bg-amber-50">
                        Batal
                    </button>
                </div>

                <!-- Kegiatan Hari Ini & Counter -->
                <div class="flex flex-col gap-1.5">
                    <div class="flex items-baseline justify-between">
                        <label for="kegiatan-input" class="text-sm font-bold text-[#10211D]">Kegiatan hari ini</label>
                        <span id="char-counter" class="text-xs font-semibold text-[#5A6B65]">0 karakter</span>
                    </div>
                    <textarea id="kegiatan-input" name="activity_description" rows="3" required minlength="100"
                              {{ !$initialCanEdit ? 'disabled' : '' }}
                              placeholder="Contoh: Memasang kabel UTP dan mengonfigurasi switch di ruang server."
                              class="w-full min-h-[82px] border border-[#CBD5CA] rounded-2xl p-3 text-sm text-[#10211D] bg-[#F7F9F5] focus:bg-white focus:outline-none focus:border-[#0F7A66] transition-colors resize-none leading-relaxed disabled:opacity-60 disabled:cursor-not-allowed">{{ old('activity_description', $todayJournal->activity_description ?? '') }}</textarea>
                    <span id="min-char-hint" class="text-[11px] text-slate-400">Minimal 100 karakter uraian kegiatan teknis.</span>
                </div>

                <!-- Capaian Pembelajaran / Elemen Kompetensi Terkait -->
                <div class="flex flex-col gap-2">
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-bold text-[#10211D]">Capaian Pembelajaran (CP) Terkait</span>
                        <span class="text-[11px] text-slate-400">Pilih satu atau lebih</span>
                    </div>
                    @if(isset($learningObjectives) && $learningObjectives->isNotEmpty())
                        <div class="flex gap-2 overflow-x-auto pb-1.5 -mx-4 px-4 custom-scrollbar">
                            @foreach($learningObjectives as $lo)
                                @php
                                    $isSelected = ($todayJournal && $todayJournal->learningObjectives->contains('id', $lo->id)) || in_array($lo->id, (array) old('learning_objective_ids', []));
                                @endphp
                                <label class="lo-chip shrink-0 min-h-[38px] px-3.5 py-1.5 rounded-full font-bold text-xs border transition-all {{ !$initialCanEdit ? 'opacity-60 cursor-not-allowed' : 'cursor-pointer' }} select-none flex items-center gap-1.5 {{ $isSelected ? 'bg-[#0B2B25] text-white border-[#0B2B25] shadow-xs' : 'border-[#CBD5CA] bg-white text-[#10211D] hover:border-[#0B2B25]' }}"
                                       title="{{ $lo->title }} ({{ $lo->element_name }})">
                                    <input type="checkbox" name="learning_objective_ids[]" value="{{ $lo->id }}" {{ $isSelected ? 'checked' : '' }} {{ !$initialCanEdit ? 'disabled' : '' }} class="lo-chip-input hidden" onchange="handleLoChipChange(this)">
                                    <span class="font-mono text-[11px] opacity-80">{{ $lo->code }}</span>
                                    <span class="max-w-[200px] truncate">{{ $lo->title }}</span>
                                </label>
                            @endforeach
                        </div>
                    @else
                        <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-100 text-slate-400 text-xs">
                            Belum ada Capaian Pembelajaran aktif untuk jurusan ini. Tuliskan uraian kegiatan langsung pada kolom di atas.
                        </div>
                    @endif
                </div>

                <!-- Photo Attachment Row -->
                <div class="flex items-center gap-2.5 pt-1">
                    <div id="photo-preview-box" class="relative w-[60px] h-[60px] rounded-[16px] bg-[#12382F] overflow-hidden shrink-0 flex items-center justify-center border border-slate-200">
                        @if($todayJournal && $todayJournal->photos->isNotEmpty())
                            <img src="{{ $todayJournal->photos->first()->photo_url }}" alt="Bukti" class="w-full h-full object-cover">
                        @else
                            <svg id="photo-preview-placeholder" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#C6F26B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="3" width="18" height="18" rx="2" ry="2"/>
                                <circle cx="8.5" cy="8.5" r="1.5"/>
                                <polyline points="21 15 16 10 5 21"/>
                            </svg>
                        @endif
                    </div>

                    <!-- Add Photo Trigger -->
                    <label for="journal-photos-input" id="journal-photo-label"
                           class="w-[60px] h-[60px] rounded-[16px] border-2 border-dashed border-[#7C8D85] bg-[#F7F9F5] hover:bg-[#EEF2EC] text-[#0B5E4E] flex items-center justify-center shrink-0 {{ !$initialCanEdit ? 'opacity-50 cursor-not-allowed pointer-events-none' : 'cursor-pointer active:scale-95' }} transition-all"
                           title="Ambil foto atau pilih dari galeri">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="12" y1="5" x2="12" y2="19"/>
                            <line x1="5" y1="12" x2="19" y2="12"/>
                        </svg>
                    </label>
                    <input type="file" id="journal-photos-input" name="photos[]" accept="image/*,.heic,.heif,.HEIC,.HEIF" {{ !$initialCanEdit ? 'disabled' : '' }} class="hidden" onchange="handleJournalPhotoSelected(this)">
                    <input type="hidden" name="compressed_photos[]" id="journal-compressed-photo">

                    <div id="photo-helper-text" class="text-xs text-[#5A6B65] leading-relaxed flex-1">
                        <span class="font-semibold text-[#10211D]">Wajib unggah foto dokumentasi.</span> Ambil dari kamera atau pilih bukti pekerjaan.
                    </div>
                </div>

                <!-- Simpan Jurnal CTA Button -->
                <button type="submit" id="journal-submit-btn" {{ !$initialCanEdit ? 'disabled' : '' }}
                        class="mt-2 flex items-center justify-center gap-2.5 h-14 rounded-[28px] bg-[#0B2B25] hover:bg-[#12382F] text-white font-bold text-[15.5px] shadow-[0_8px_20px_rgba(11,43,37,0.2)] active:scale-95 transition-all {{ !$initialCanEdit ? 'opacity-50 cursor-not-allowed pointer-events-none' : 'cursor-pointer' }}">
                    <span id="journal-submit-icon" class="w-[26px] h-[26px] rounded-full {{ !$initialCanEdit ? 'bg-slate-400 text-white' : 'bg-[#C6F26B] text-[#0B2B25]' }} flex items-center justify-center shrink-0">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="20 6 9 17 4 12"/>
                        </svg>
                    </span>
                    <span id="journal-submit-label">{{ $initialSubmitText }}</span>
                </button>
            </form>

        </div>

        <!-- Jurnal yang ditulis offline & menunggu dikirim (diisi oleh resources/js/student-pwa.js) -->
        <div id="offline-journal-queue" class="hidden mt-5" aria-live="polite"></div>

        <!-- Riwayat Jurnal Section -->
        <div class="flex items-center justify-between mt-5 h-6">
            <h2 class="font-bold text-base text-[#10211D]">Riwayat jurnal</h2>
            <span class="text-xs font-bold text-[#0B5E4E]">Ketuk untuk melihat detail</span>
        </div>

        <!-- History List Cards -->
        <div class="flex flex-col gap-2 mt-2">
            @forelse($journals as $journal)
                @php
                    $jDate = \Carbon\Carbon::parse($journal->date);
                    $status = $journal->status;
                    $isApproved = ($status === 'approved');
                    $isRevision = ($status === 'revision');
                    $isReview = in_array($status, ['submitted', 'review_guru']);

                    $journalJson = [
                        'id' => $journal->id,
                        'date' => $jDate->toDateString(),
                        'date_formatted' => $jDate->isoFormat('dddd, D MMMM Y'),
                        'description' => $journal->activity_description,
                        'status' => $journal->status,
                        'status_label' => match($journal->status) {
                            'approved' => 'Disetujui',
                            'revision' => 'Perlu Revisi',
                            'draft' => 'Draft',
                            default => 'Menunggu Review',
                        },
                        'status_class' => match($journal->status) {
                            'approved' => 'bg-[#DDF3EC] text-[#0B5E4E]',
                            'revision' => 'bg-[#FFF1D6] text-[#7A4B00]',
                            'draft' => 'bg-slate-100 text-slate-700',
                            default => 'bg-sky-50 text-sky-700',
                        },
                        'reviewer_name' => $journal->approvals->first()?->approver?->name ?? 'Pembimbing',
                        'reviewer_notes' => $journal->approvals->first()?->notes,
                        'photos' => $journal->photos->map(fn($p) => $p->photo_url)->toArray(),
                        'learning_objectives' => $journal->learningObjectives->map(fn($lo) => [
                            'id' => $lo->id,
                            'code' => $lo->code,
                            'title' => $lo->title,
                            'element_name' => $lo->element_name,
                        ])->toArray(),
                        'is_editable' => $journal->status === 'revision' || ($journal->status === 'draft' && ($jDate->toDateString() !== $todayStr || $canFillToday)),
                    ];
                @endphp
                <div onclick="openJournalDetail(this)" 
                     data-journal="{{ json_encode($journalJson) }}"
                     class="bg-white rounded-[18px] p-2.5 px-3 flex items-center gap-3 shadow-xs border border-slate-100 hover:border-[#0F7A66] hover:shadow-md transition-all cursor-pointer group active:scale-[0.99]"
                     title="Ketuk untuk melihat detail jurnal">
                    
                    <!-- Date Box -->
                    <div class="w-11 h-12 rounded-xl bg-[#EBF0E7] flex flex-col items-center justify-center shrink-0 group-hover:bg-[#DDF3EC] transition-colors">
                        <span class="font-space font-bold text-lg leading-tight text-[#10211D]">{{ $jDate->format('d') }}</span>
                        <span class="text-[10px] font-bold text-[#5A6B65] uppercase leading-none">{{ $jDate->format('M') }}</span>
                    </div>

                    <!-- Journal Activity Summary -->
                    <div class="flex-1 min-w-0">
                        <span class="font-bold text-sm text-[#10211D] block truncate leading-tight group-hover:text-[#0F7A66] transition-colors">
                            {{ Str::limit($journal->activity_description, 40) }}
                        </span>
                        <div class="flex items-center gap-1.5 mt-1 flex-wrap">
                            @if($journal->learningObjectives->isNotEmpty())
                                @foreach($journal->learningObjectives->take(2) as $cp)
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200/60 font-mono">
                                        {{ $cp->code }}
                                    </span>
                                @endforeach
                                @if($journal->learningObjectives->count() > 2)
                                    <span class="text-[10px] text-slate-400 font-bold">+{{ $journal->learningObjectives->count() - 2 }}</span>
                                @endif
                            @endif
                            <span class="text-xs text-[#5A6B65] truncate">
                                @if($isApproved)
                                    Disetujui
                                @elseif($isRevision)
                                    <span class="text-amber-700 font-semibold">Perlu Revisi</span>
                                @else
                                    Menunggu Review
                                @endif
                            </span>
                        </div>
                    </div>

                    <!-- Status Pill & Chevron -->
                    <div class="flex items-center gap-1.5 shrink-0">
                        @if($isApproved)
                            <span class="bg-[#DDF3EC] text-[#0B5E4E] rounded-full px-2.5 py-1 text-xs font-bold">
                                Disetujui
                            </span>
                        @elseif($isRevision)
                            <span class="bg-[#FFF1D6] text-[#7A4B00] rounded-full px-2.5 py-1 text-xs font-bold">
                                Revisi
                            </span>
                        @else
                            <span class="bg-slate-100 text-slate-700 rounded-full px-2.5 py-1 text-xs font-bold">
                                Review
                            </span>
                        @endif

                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#A9B5AF" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" class="group-hover:translate-x-0.5 group-hover:stroke-[#0B2B25] transition-all">
                            <path d="m9 18 6-6-6-6"/>
                        </svg>
                    </div>
                </div>
            @empty
                <div class="bg-white rounded-[20px] p-6 text-center text-slate-400 text-xs border border-slate-100">
                    Belum ada riwayat jurnal. Isi kegiatan praktik Anda di formulir atas.
                </div>
            @endforelse

            <!-- Pagination links if available -->
            @if(method_exists($journals, 'hasPages') && $journals->hasPages())
                <div class="mt-2">
                    {{ $journals->links() }}
                </div>
            @endif
        </div>

    </div>
    @endif
</div>

<!-- Modal Detail Jurnal Siswa -->
<div id="modal-journal-detail" onclick="if(event.target === this) closeJournalDetail()" 
     class="hidden fixed inset-0 z-[85] bg-slate-900/60 backdrop-blur-xs flex flex-col justify-center items-center p-3 sm:p-4 transition-all">
    <div class="bg-white w-full max-w-[400px] rounded-3xl shadow-2xl max-h-[85vh] flex flex-col border border-slate-200/80 overflow-hidden my-auto transform animate-in zoom-in-95 duration-200">
        
        <!-- Modal Sticky Header -->
        <div class="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between shrink-0 bg-white">
            <div class="flex items-center space-x-2.5 min-w-0 flex-1 pr-2">
                <div class="w-7 h-7 sm:w-8 sm:h-8 rounded-lg bg-[#EBF6F0] text-[#0F7A66] flex items-center justify-center font-bold text-xs shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                </div>
                <div class="min-w-0 flex-1">
                    <h3 class="text-xs sm:text-sm font-extrabold text-[#10211D] truncate leading-tight font-space">Detail Jurnal PKL</h3>
                    <div class="flex items-center gap-1.5 mt-0.5 truncate">
                        <span id="jd-date" class="text-[10px] sm:text-[11px] text-slate-400 font-medium truncate"></span>
                        <span id="jd-status-badge" class="text-[10px] font-bold px-2 py-0.5 rounded-full shrink-0"></span>
                    </div>
                </div>
            </div>
            <button type="button" onclick="closeJournalDetail()" aria-label="Tutup" 
                    class="p-1 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition-colors cursor-pointer shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <!-- Modal Body (Scrollable) -->
        <div class="overflow-y-auto p-4 sm:p-5 space-y-3.5 custom-scrollbar flex-1">
            
            <!-- Reviewer Feedback Callout (if any) -->
            <div id="jd-reviewer-card" class="hidden p-3.5 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 space-y-1">
                <div class="flex items-center gap-1.5 text-xs font-bold text-amber-800">
                    <svg class="w-4 h-4 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z"/>
                    </svg>
                    <span id="jd-reviewer-title">Catatan Pembimbing</span>
                </div>
                <p id="jd-reviewer-notes" class="text-xs text-amber-900 leading-relaxed font-medium whitespace-pre-line"></p>
            </div>

            <!-- Kegiatan Box -->
            <div class="space-y-1.5">
                <span class="text-[11px] font-bold text-[#5A6B65] uppercase tracking-wider block">Uraian Kegiatan Praktik</span>
                <div class="bg-[#F7F9F5] rounded-2xl p-4 border border-[#CBD5CA]/60">
                    <p id="jd-description" class="text-xs text-[#10211D] leading-relaxed whitespace-pre-line font-medium"></p>
                </div>
            </div>

            <!-- Capaian Pembelajaran Terkait -->
            <div id="jd-lo-section" class="space-y-1.5 hidden">
                <span class="text-[11px] font-bold text-[#5A6B65] uppercase tracking-wider block">Capaian Pembelajaran (CP) Terkait</span>
                <div id="jd-lo-list" class="flex flex-wrap gap-1.5"></div>
            </div>

            <!-- Dokumentasi Foto -->
            <div id="jd-photos-section" class="space-y-1.5 hidden">
                <span class="text-[11px] font-bold text-[#5A6B65] uppercase tracking-wider block">Foto Dokumentasi</span>
                <div id="jd-photos-grid" class="grid grid-cols-2 gap-2"></div>
            </div>

        </div>

        <!-- Modal Footer -->
        <div class="p-4 pt-3 bg-white border-t border-slate-100 shrink-0 flex items-center gap-2.5">
            <button type="button" id="jd-edit-btn" class="hidden flex-1 h-11 rounded-2xl bg-[#0B2B25] hover:bg-[#12382F] active:scale-[0.98] text-white text-xs sm:text-sm font-bold shadow-xs flex items-center justify-center gap-1.5 transition-all cursor-pointer">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 20h9M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/>
                </svg>
                <span>Edit Jurnal Ini</span>
            </button>
            <button type="button" onclick="closeJournalDetail()" class="flex-1 h-11 rounded-2xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs sm:text-sm font-bold active:scale-[0.98] transition-all cursor-pointer">
                Tutup
            </button>
        </div>

    </div>
</div>

@push('scripts')
<script>
    // Live Character Counter & Validation Guide
    const textarea = document.getElementById('kegiatan-input');
    const counter = document.getElementById('char-counter');
    const hint = document.getElementById('min-char-hint');

    const JOURNAL_MIN_CHARS = 100;

    function updateCounter() {
        const len = textarea.value.trim().length;
        if (counter) counter.textContent = `${len} karakter`;
        if (hint) {
            if (len >= JOURNAL_MIN_CHARS) {
                hint.textContent = 'Karakter telah memenuhi standar uraian kegiatan.';
                hint.className = 'text-[11px] text-[#0B5E4E] font-semibold';
            } else {
                hint.textContent = `Minimal ${JOURNAL_MIN_CHARS} karakter (${JOURNAL_MIN_CHARS - len} karakter lagi).`;
                hint.className = 'text-[11px] text-slate-400';
            }
        }
    }

    function showJournalValidationWarning(title, message) {
        if (typeof window.vtAlert === 'function') {
            window.vtAlert({ tone: 'warning', title, message, confirmText: 'Mengerti' });
        } else {
            alert(`${title}\n\n${message}`);
        }
    }

    function hasJournalPhotoAttached(form) {
        const photoInput = document.getElementById('journal-photos-input');
        const hiddenBase64 = document.getElementById('journal-compressed-photo');
        const hasNewFile = Boolean(photoInput && photoInput.files && photoInput.files.length > 0);
        const hasCompressed = Boolean(hiddenBase64 && hiddenBase64.value.trim().startsWith('data:image/'));
        const hasExisting = Boolean(form && form.dataset.hasExistingPhoto === '1');
        return hasNewFile || hasCompressed || hasExisting;
    }

    window.validateStudentJournalForm = function (form) {
        const targetForm = form || document.getElementById('journal-main-form');
        const textareaEl = document.getElementById('kegiatan-input');
        const descLen = textareaEl ? textareaEl.value.trim().length : 0;

        if (descLen < JOURNAL_MIN_CHARS) {
            if (hint) {
                hint.textContent = `Uraian kegiatan minimal ${JOURNAL_MIN_CHARS} karakter (${JOURNAL_MIN_CHARS - descLen} karakter lagi).`;
                hint.className = 'text-[11px] text-rose-600 font-semibold';
            }
            showJournalValidationWarning(
                'Uraian Kegiatan Terlalu Singkat',
                `Uraian kegiatan wajib diisi minimal ${JOURNAL_MIN_CHARS} karakter (saat ini ${descLen} karakter).`
            );
            if (textareaEl) textareaEl.focus();
            return false;
        }

        if (!hasJournalPhotoAttached(targetForm)) {
            const helperText = document.getElementById('photo-helper-text');
            if (helperText) {
                helperText.innerHTML = `<span class="text-xs font-semibold text-rose-600">Foto dokumentasi wajib diunggah sebelum menyimpan jurnal.</span>`;
            }
            showJournalValidationWarning(
                'Foto Dokumentasi Wajib Diunggah',
                'Silakan ambil atau pilih foto bukti kegiatan terlebih dahulu sebelum menyimpan jurnal.'
            );
            return false;
        }

        return true;
    };

    const mainJournalForm = document.getElementById('journal-main-form');
    if (mainJournalForm) {
        mainJournalForm.addEventListener('submit', function (e) {
            if (!window.validateStudentJournalForm(mainJournalForm)) {
                e.preventDefault();
                e.stopImmediatePropagation();
            }
        }, true);
    }

    if (textarea) {
        textarea.addEventListener('input', updateCounter);
        updateCounter();
    }

    // Learning Objective (CP) Chip Selection Handler
    function handleLoChipChange(input) {
        const label = input.closest('label');
        if (!label) return;
        if (input.checked) {
            label.classList.remove('border-[#CBD5CA]', 'bg-white', 'text-[#10211D]');
            label.classList.add('bg-[#0B2B25]', 'text-white', 'border-[#0B2B25]', 'shadow-xs');
        } else {
            label.classList.remove('bg-[#0B2B25]', 'text-white', 'border-[#0B2B25]', 'shadow-xs');
            label.classList.add('border-[#CBD5CA]', 'bg-white', 'text-[#10211D]');
        }
    }

    function formatBytes(bytes, decimals = 1) {
        if (!+bytes) return '0 B';
        const k = 1024;
        const dm = decimals < 0 ? 0 : decimals;
        const sizes = ['B', 'KB', 'MB', 'GB'];
        const i = Math.floor(Math.log(bytes) / Math.log(k));
        return `${parseFloat((bytes / Math.pow(k, i)).toFixed(dm))} ${sizes[i]}`;
    }

    async function compressJournalImage(file) {
        let drawable = null;
        let originalWidth = 0;
        let originalHeight = 0;
        let tempUrl = null;
        let sourceBlob = file;

        const isHeic = typeof window.vtIsHeicFile === 'function'
            ? await window.vtIsHeicFile(file)
            : /\.(heic|heif)$/i.test(file.name || '');

        // 1. Coba decode via createImageBitmap (Akselerasi hardware, mendukung HEIC di Safari iOS 15+)
        if (typeof window.createImageBitmap === 'function') {
            try {
                const bitmap = await window.createImageBitmap(sourceBlob);
                drawable = bitmap;
                originalWidth = bitmap.width;
                originalHeight = bitmap.height;
            } catch (bitmapErr) {
                console.warn('createImageBitmap failed, trying fallback:', bitmapErr);
            }
        }

        // 2. Jika berkas HEIC gagal didekode native (Chrome/Edge/Firefox/Android), konversi ke JPEG dulu via heic2any
        if (!drawable && isHeic && typeof window.vtConvertHeicBlob === 'function') {
            try {
                sourceBlob = await window.vtConvertHeicBlob(file, 0.88);
                if (typeof window.createImageBitmap === 'function') {
                    const bitmap = await window.createImageBitmap(sourceBlob);
                    drawable = bitmap;
                    originalWidth = bitmap.width;
                    originalHeight = bitmap.height;
                }
            } catch (heicErr) {
                console.warn('heic2any conversion failed:', heicErr);
            }
        }

        // 3. Coba via Image element dengan URL.createObjectURL (Safari mendukung render HEIC via Blob URL)
        if (!drawable) {
            try {
                tempUrl = URL.createObjectURL(sourceBlob);
                drawable = await new Promise((resolve, reject) => {
                    const img = new Image();
                    img.onload = () => resolve(img);
                    img.onerror = (e) => reject(new Error('Gagal memuat gambar via Blob URL'));
                    img.src = tempUrl;
                });
                originalWidth = drawable.width;
                originalHeight = drawable.height;
            } catch (blobErr) {
                if (tempUrl) {
                    URL.revokeObjectURL(tempUrl);
                    tempUrl = null;
                }
                console.warn('Blob URL image load failed, trying FileReader:', blobErr);
            }
        }

        // 4. Fallback via FileReader data URL
        if (!drawable) {
            drawable = await new Promise((resolve, reject) => {
                const reader = new FileReader();
                reader.onload = (e) => {
                    const img = new Image();
                    img.onload = () => resolve(img);
                    img.onerror = () => reject(new Error('Format berkas tidak dapat didekode oleh peramban'));
                    img.src = e.target.result;
                };
                reader.onerror = () => reject(new Error('Gagal membaca berkas'));
                reader.readAsDataURL(sourceBlob);
            });
            originalWidth = drawable.width;
            originalHeight = drawable.height;
        }

        const MAX_SIDE = 1200; // 1200px max side is crisp and clear for documentation
        const scale = Math.min(1, MAX_SIDE / Math.max(originalWidth, originalHeight));

        const canvas = document.createElement('canvas');
        canvas.width = Math.round(originalWidth * scale);
        canvas.height = Math.round(originalHeight * scale);

        const ctx = canvas.getContext('2d');
        ctx.imageSmoothingEnabled = true;
        ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(drawable, 0, 0, canvas.width, canvas.height);

        // Bersihkan resource memori
        if (tempUrl) {
            URL.revokeObjectURL(tempUrl);
        }
        if (drawable && typeof drawable.close === 'function') {
            drawable.close(); // Bersihkan ImageBitmap
        }

        // Iterative compression targeting < 250KB
        const TARGET_MAX_BYTES = 250 * 1024;
        let quality = 0.75;
        let dataUrl = canvas.toDataURL('image/jpeg', quality);

        while (dataUrl.length * 0.75 > TARGET_MAX_BYTES && quality > 0.4) {
            quality -= 0.1;
            dataUrl = canvas.toDataURL('image/jpeg', quality);
        }

        const compressedSize = Math.round(dataUrl.length * 0.75);
        const savingsPercent = file.size > 0 ? Math.max(0, Math.round((1 - (compressedSize / file.size)) * 100)) : 0;

        return {
            dataUrl: dataUrl,
            size: compressedSize,
            originalSize: file.size,
            savingsPercent: savingsPercent,
            width: canvas.width,
            height: canvas.height
        };
    }

    // Photo preview and client-side compression handler
    async function handleJournalPhotoSelected(input) {
        if (!input.files || !input.files[0]) return;
        const file = input.files[0];

        const previewBox = document.getElementById('photo-preview-box');
        const helperText = document.getElementById('photo-helper-text');
        const hiddenBase64 = document.getElementById('journal-compressed-photo');
        const submitBtn = document.querySelector('#journal-main-form button[type="submit"]');

        // Loading state
        if (submitBtn) submitBtn.disabled = true;
        if (previewBox) {
            previewBox.innerHTML = `
                <div class="flex flex-col items-center justify-center p-1 text-center">
                    <svg class="animate-spin w-5 h-5 text-[#C6F26B] mb-1" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <span class="text-[9px] font-bold text-[#C6F26B] leading-none">Memproses...</span>
                </div>
            `;
        }
        if (helperText) {
            helperText.innerHTML = `<span class="text-xs text-amber-600 font-semibold animate-pulse">Mengompresi foto jurnal...</span>`;
        }

        try {
            const result = await compressJournalImage(file);

            // 1. Tampilkan gambar terkompresi & tombol hapus
            if (previewBox) {
                previewBox.innerHTML = `
                    <img src="${result.dataUrl}" class="w-full h-full object-cover">
                    <button type="button" onclick="clearSelectedJournalPhoto()" 
                            class="absolute top-1 right-1 w-5 h-5 rounded-full bg-slate-900/80 text-white flex items-center justify-center hover:bg-rose-600 transition-colors cursor-pointer shadow-xs" 
                            title="Hapus foto">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                `;
            }

            // 2. Set hidden base64 input (compressed_photos[])
            if (hiddenBase64) {
                hiddenBase64.value = result.dataUrl;
            }

            // 3. Kosongkan input berkas mentah agar payload jaringan ringan & terhindar dari error MIME berkas mentah
            input.value = '';

            // 4. Update helper text with size savings badge
            if (helperText) {
                const savingsBadge = result.savingsPercent > 0 
                    ? `<span class="text-[#0B5E4E] font-semibold">(hemat ${result.savingsPercent}%)</span>` 
                    : '';
                helperText.innerHTML = `
                    <div class="flex flex-col gap-0.5">
                        <span class="text-xs font-bold text-[#0B5E4E] flex items-center gap-1.5">
                            <svg class="w-3.5 h-3.5 text-[#0B5E4E] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                            Foto terkompresi siap diunggah
                        </span>
                        <span class="text-[11px] text-[#5A6B65]">
                            Ukuran: <strong class="text-slate-800">${formatBytes(result.size)}</strong> 
                            ${savingsBadge}
                            <span class="text-slate-400 line-through">(${formatBytes(result.originalSize)})</span>
                        </span>
                    </div>
                `;
            }
        } catch (err) {
            console.warn('Image compression fallback to raw file upload (server will compress):', err);

            // Biarkan berkas asli tetap di input.files (name="photos[]")
            if (hiddenBase64) hiddenBase64.value = '';

            // Tampilkan icon preview dokumen/foto yang bersih (bukan tag <img> rusak)
            const ext = (file.name.split('.').pop() || 'IMG').toUpperCase().slice(0, 4);
            if (previewBox) {
                previewBox.innerHTML = `
                    <div class="flex flex-col items-center justify-center p-1 text-center w-full h-full bg-[#0B2B25] text-white select-none">
                        <svg class="w-6 h-6 text-[#C6F26B] mb-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                            <rect x="3" y="3" width="18" height="18" rx="2" ry="2"/>
                            <circle cx="8.5" cy="8.5" r="1.5"/>
                            <polyline points="21 15 16 10 5 21"/>
                        </svg>
                        <span class="text-[9px] font-extrabold text-[#C6F26B] leading-none tracking-wider">${ext}</span>
                    </div>
                    <button type="button" onclick="clearSelectedJournalPhoto()" 
                            class="absolute top-1 right-1 w-5 h-5 rounded-full bg-slate-900/80 text-white flex items-center justify-center hover:bg-rose-600 transition-colors cursor-pointer shadow-xs" 
                            title="Hapus foto">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                `;
            }

            if (helperText) {
                helperText.innerHTML = `
                    <div class="flex flex-col gap-0.5">
                        <span class="text-xs font-bold text-[#0B5E4E] flex items-center gap-1.5">
                            <svg class="w-3.5 h-3.5 text-[#0B5E4E] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                            Foto siap diunggah (kompresi server aktif)
                        </span>
                        <span class="text-[11px] text-[#5A6B65] truncate max-w-[200px]" title="${file.name}">
                            ${file.name} (${formatBytes(file.size)})
                        </span>
                    </div>
                `;
            }
        } finally {
            if (submitBtn) submitBtn.disabled = false;
        }
    }

    function clearSelectedJournalPhoto() {
        const input = document.getElementById('journal-photos-input');
        const hiddenBase64 = document.getElementById('journal-compressed-photo');
        const previewBox = document.getElementById('photo-preview-box');
        const helperText = document.getElementById('photo-helper-text');

        if (input) input.value = '';
        if (hiddenBase64) hiddenBase64.value = '';

        if (previewBox) {
            previewBox.innerHTML = `
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#C6F26B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="3" width="18" height="18" rx="2" ry="2"/>
                    <circle cx="8.5" cy="8.5" r="1.5"/>
                    <polyline points="21 15 16 10 5 21"/>
                </svg>
            `;
        }

        if (helperText) {
            helperText.innerHTML = `<span class="font-semibold text-[#10211D]">Wajib unggah foto dokumentasi.</span> Ambil dari kamera atau pilih bukti pekerjaan.`;
        }
    }

    // Modal Detail Jurnal Handler
    function openJournalDetail(el) {
        try {
            const data = JSON.parse(el.getAttribute('data-journal'));

            document.getElementById('jd-date').textContent = data.date_formatted;
            
            const badge = document.getElementById('jd-status-badge');
            badge.className = `text-[11px] font-bold px-2.5 py-0.5 rounded-full shrink-0 ${data.status_class}`;
            badge.textContent = data.status_label;

            document.getElementById('jd-description').textContent = data.description;

            // Reviewer Feedback card
            const reviewerCard = document.getElementById('jd-reviewer-card');
            const reviewerNotes = document.getElementById('jd-reviewer-notes');
            const reviewerTitle = document.getElementById('jd-reviewer-title');
            if (data.reviewer_notes && data.reviewer_notes.trim().length > 0) {
                reviewerTitle.textContent = `Catatan dari ${data.reviewer_name}`;
                reviewerNotes.textContent = data.reviewer_notes;
                reviewerCard.classList.remove('hidden');
            } else {
                reviewerCard.classList.add('hidden');
            }

            // Documentation Photos
            const photosSection = document.getElementById('jd-photos-section');
            const photosGrid = document.getElementById('jd-photos-grid');
            photosGrid.innerHTML = '';
            if (data.photos && data.photos.length > 0) {
                data.photos.forEach((src) => {
                    const div = document.createElement('div');
                    div.className = 'relative aspect-4/3 rounded-xl overflow-hidden bg-slate-100 border border-slate-200/80 cursor-zoom-in group';
                    div.onclick = () => window.openImageLightbox && window.openImageLightbox(src);
                    div.innerHTML = `<img src="${src}" alt="Dokumentasi Jurnal" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300">`;
                    photosGrid.appendChild(div);
                });
                photosSection.classList.remove('hidden');
            } else {
                photosSection.classList.add('hidden');
            }

            // Capaian Pembelajaran (CP) Tagged
            const loSection = document.getElementById('jd-lo-section');
            const loList = document.getElementById('jd-lo-list');
            if (loList) {
                loList.innerHTML = '';
                if (data.learning_objectives && data.learning_objectives.length > 0) {
                    data.learning_objectives.forEach(lo => {
                        const span = document.createElement('span');
                        span.className = 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200/80';
                        span.innerHTML = `<strong class="font-mono text-[11px]">${lo.code}</strong> <span>${lo.title}</span>`;
                        loList.appendChild(span);
                    });
                    loSection.classList.remove('hidden');
                } else {
                    loSection.classList.add('hidden');
                }
            }

            // Edit button (for revision status, or draft when allowed)
            const editBtn = document.getElementById('jd-edit-btn');
            if (data.is_editable) {
                editBtn.classList.remove('hidden');
                editBtn.onclick = function() {
                    closeJournalDetail();
                    enterJournalEditMode(data);
                };
            } else {
                editBtn.classList.add('hidden');
            }

            document.getElementById('modal-journal-detail').classList.remove('hidden');
            document.body.style.overflow = 'hidden';
        } catch (e) {
            console.error('Failed to open journal detail:', e);
        }
    }

    const journalFormDefaults = {
        todayDate: @json($todayStr),
        canFillToday: @json($canFillToday),
        defaultDescription: @json(old('activity_description', $todayJournal->activity_description ?? '')),
        defaultLoIds: @json(array_map('intval', old('learning_objective_ids', $todayLoIds))),
        defaultSubmitText: @json($defaultButtonText),
        defaultHasPhoto: @json((bool) ($todayJournal && $todayJournal->photos->isNotEmpty())),
    };

    function setJournalFormInteractivity(enabled, submitText) {
        const textareaEl = document.getElementById('kegiatan-input');
        const photoInput = document.getElementById('journal-photos-input');
        const photoLabel = document.getElementById('journal-photo-label');
        const submitBtn = document.getElementById('journal-submit-btn');
        const submitIcon = document.getElementById('journal-submit-icon');
        const submitLabel = document.getElementById('journal-submit-label');

        if (textareaEl) textareaEl.disabled = !enabled;
        if (photoInput) photoInput.disabled = !enabled;

        document.querySelectorAll('.lo-chip-input').forEach((cb) => {
            cb.disabled = !enabled;
            const chip = cb.closest('label');
            if (!chip) return;
            chip.classList.toggle('opacity-60', !enabled);
            chip.classList.toggle('cursor-not-allowed', !enabled);
            chip.classList.toggle('cursor-pointer', enabled);
        });

        if (photoLabel) {
            photoLabel.classList.toggle('opacity-50', !enabled);
            photoLabel.classList.toggle('cursor-not-allowed', !enabled);
            photoLabel.classList.toggle('pointer-events-none', !enabled);
            photoLabel.classList.toggle('cursor-pointer', enabled);
        }

        if (submitBtn) {
            submitBtn.disabled = !enabled;
            submitBtn.classList.toggle('opacity-50', !enabled);
            submitBtn.classList.toggle('cursor-not-allowed', !enabled);
            submitBtn.classList.toggle('pointer-events-none', !enabled);
            submitBtn.classList.toggle('cursor-pointer', enabled);
        }

        if (submitIcon) {
            submitIcon.classList.toggle('bg-slate-400', !enabled);
            submitIcon.classList.toggle('text-white', !enabled);
            submitIcon.classList.toggle('bg-[#C6F26B]', enabled);
            submitIcon.classList.toggle('text-[#0B2B25]', enabled);
        }

        if (submitLabel && submitText) {
            submitLabel.textContent = submitText;
        }
    }

    function syncLoCheckboxes(selectedIds) {
        const idSet = new Set((selectedIds || []).map((id) => Number(id)));
        document.querySelectorAll('.lo-chip-input').forEach((cb) => {
            cb.checked = idSet.has(Number(cb.value));
            handleLoChipChange(cb);
        });
    }

    function enterJournalEditMode(data) {
        const dateInput = document.getElementById('journal-date-input');
        const textareaEl = document.getElementById('kegiatan-input');
        const banner = document.getElementById('journal-revision-banner');
        const bannerLabel = document.getElementById('journal-revision-date-label');

        if (dateInput && data.date) {
            dateInput.value = data.date;
        }
        if (textareaEl) {
            textareaEl.value = data.description || '';
            updateCounter();
        }

        const loIds = (data.learning_objectives || []).map((lo) => lo.id);
        syncLoCheckboxes(loIds);

        const form = document.getElementById('journal-main-form');
        if (form) {
            form.dataset.hasExistingPhoto = (data.photos && data.photos.length > 0) ? '1' : '0';
        }

        const isRevision = data.status === 'revision';
        const allowEdit = isRevision || journalFormDefaults.canFillToday || (data.date && data.date !== journalFormDefaults.todayDate);
        setJournalFormInteractivity(allowEdit, isRevision ? 'Kirim Revisi Jurnal' : journalFormDefaults.defaultSubmitText);

        if (banner && bannerLabel) {
            if (isRevision || (data.date && data.date !== journalFormDefaults.todayDate)) {
                bannerLabel.textContent = `Tanggal: ${data.date_formatted}`;
                banner.classList.remove('hidden');
            } else {
                banner.classList.add('hidden');
            }
        }

        if (textareaEl) {
            textareaEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
            if (allowEdit) textareaEl.focus();
        }
    }

    function cancelJournalRevisionMode() {
        const dateInput = document.getElementById('journal-date-input');
        const textareaEl = document.getElementById('kegiatan-input');
        const banner = document.getElementById('journal-revision-banner');

        if (dateInput) dateInput.value = journalFormDefaults.todayDate;
        if (textareaEl) {
            textareaEl.value = journalFormDefaults.defaultDescription || '';
            updateCounter();
        }
        syncLoCheckboxes(journalFormDefaults.defaultLoIds);
        const form = document.getElementById('journal-main-form');
        if (form) {
            form.dataset.hasExistingPhoto = journalFormDefaults.defaultHasPhoto ? '1' : '0';
        }
        if (banner) banner.classList.add('hidden');
        setJournalFormInteractivity(journalFormDefaults.canFillToday, journalFormDefaults.defaultSubmitText);
    }

    function closeJournalDetail() {
        const modal = document.getElementById('modal-journal-detail');
        if (modal) modal.classList.add('hidden');
        document.body.style.overflow = '';
    }
</script>
@endpush
@endsection
