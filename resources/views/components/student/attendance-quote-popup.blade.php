@props([
    'initialPayload' => null,
    'preCheckoutPayload' => null,
])

<!-- Popup Quotes Interaktif Sesuai Jurusan (Masuk, Masuk Terlambat Sarkas Sopan, Pilihan Pra-Pulang, Pulang, & Komplit Semua) -->
<div id="attendance-quote-modal"
     class="hidden fixed inset-0 z-[88] font-sans flex items-center justify-center p-4 transition-all"
     role="dialog"
     aria-modal="true"
     aria-labelledby="quote-modal-title">

    <!-- Backdrop -->
    <div id="quote-modal-backdrop"
         onclick="window.closeAttendanceQuotePopup()"
         class="fixed inset-0 bg-[#04120F]/65 backdrop-blur-xs opacity-0 transition-opacity duration-200"></div>

    <!-- Modal Card -->
    <div id="quote-modal-panel"
         class="relative z-10 w-full max-w-[374px] max-h-[90dvh] overflow-y-auto rounded-[30px] bg-white shadow-[0_24px_60px_rgba(11,43,37,0.34)] border border-[#DCE6D8] transform scale-95 translate-y-3 opacity-0 transition-all duration-250 ease-out">

        <!-- Header -->
        <div id="quote-modal-header" class="relative overflow-hidden bg-[#0B2B25] px-5 pt-5 pb-4 text-white">
            <!-- Decorative Rings -->
            <svg width="240" height="140" viewBox="0 0 240 140" aria-hidden="true"
                 class="pointer-events-none absolute -right-10 -top-10 opacity-25">
                <circle cx="150" cy="48" r="44" fill="none" stroke="#C6F26B" stroke-width="1.5"/>
                <circle cx="150" cy="48" r="72" fill="none" stroke="#C6F26B" stroke-width="1.5"/>
                <circle cx="150" cy="48" r="102" fill="none" stroke="#C6F26B" stroke-width="1.5"/>
            </svg>

            <div class="relative z-10 flex items-center justify-between gap-2 mb-3">
                <div class="flex items-center gap-1.5 min-w-0 flex-wrap">
                    <span id="quote-modal-badge"
                          class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-[#C6F26B] text-[#0B2B25] text-[10.5px] font-extrabold tracking-wide max-w-full">
                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3l1.9 4.6L19 9.5l-4 3.4 1.2 5.1L12 15.4 7.8 18 9 12.9l-4-3.4 5.1-1.9L12 3z"/>
                        </svg>
                        <span id="quote-modal-badge-text" class="truncate">Quotes PKL</span>
                    </span>
                    <span id="quote-modal-counter"
                          class="inline-flex items-center px-2 py-0.5 rounded-full bg-white/12 text-[#C6F26B] text-[10px] font-bold tabular-nums shrink-0">
                        #1/50
                    </span>
                </div>

                <button type="button"
                        onclick="window.closeAttendanceQuotePopup()"
                        aria-label="Tutup popup quote"
                        class="w-8 h-8 rounded-full bg-white/10 hover:bg-white/20 text-white/85 hover:text-white flex items-center justify-center transition-colors cursor-pointer shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            <div class="relative z-10">
                <h3 id="quote-modal-title" class="font-space font-bold text-[19px] leading-snug text-white">
                    Absen Tercatat!
                </h3>
                <p id="quote-modal-subtitle" class="text-[11.5px] text-[#B7CEC5] mt-1 leading-relaxed">
                    Nih quote receh edisi jurusanmu hari ini:
                </p>
            </div>
        </div>

        <!-- Body -->
        <div class="p-5 space-y-3.5 bg-white">
            <!-- Banner 1: All Complete (Saat Pulang & Jurnal Sudah Terisi) -->
            <div id="quote-complete-banner"
                 class="hidden items-center justify-between gap-2 px-3.5 py-2 rounded-2xl bg-[#EAF7EE] border border-[#BDE8C6] text-[#0F6848]">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="w-6 h-6 rounded-full bg-[#10B981] text-white flex items-center justify-center shrink-0">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24" aria-hidden="true">
                            <polyline points="20 6 9 17 4 12"/>
                        </svg>
                    </span>
                    <span class="text-[11.5px] font-extrabold truncate">Masuk ✓ · Jurnal ✓ · Pulang ✓</span>
                </div>
                <span class="text-[10px] font-extrabold uppercase tracking-wider px-2 py-0.5 rounded-full bg-[#10B981]/15 text-[#0B5E4E] shrink-0">
                    Komplit
                </span>
            </div>

            <!-- Banner 2: Status Terlambat (Saat Check-In Terlambat) -->
            <div id="quote-late-banner"
                 class="hidden items-center justify-between gap-2 px-3.5 py-2 rounded-2xl bg-[#FFF8E7] border border-[#F3D28B] text-[#7A4B00]">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="w-6 h-6 rounded-full bg-[#FFE2A4] text-[#7A4B00] flex items-center justify-center shrink-0">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                            <circle cx="12" cy="12" r="9"/>
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 7v5l3 2"/>
                        </svg>
                    </span>
                    <span class="text-[11.5px] font-extrabold truncate">Tercatat Terlambat · Besok lebih pagi ya!</span>
                </div>
            </div>

            <!-- Banner 3: Pre-Checkout Interactive Choice Indicator -->
            <div id="quote-precheckout-banner"
                 class="hidden items-center justify-between gap-2 px-3.5 py-2 rounded-2xl bg-[#FFF8E7] border border-[#F3D28B] text-[#7A4B00]">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="w-6 h-6 rounded-full bg-[#FFE2A4] text-[#7A4B00] flex items-center justify-center shrink-0">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/>
                        </svg>
                    </span>
                    <span class="text-[11.5px] font-extrabold truncate">Jurnal Hari Ini Masih Kosong</span>
                </div>
                <span class="text-[10px] font-extrabold uppercase tracking-wider px-2 py-0.5 rounded-full bg-[#F59E0B]/15 text-[#7A4B00] shrink-0">
                    Pilih Aksi
                </span>
            </div>

            <!-- Main Quote Card -->
            <div class="relative rounded-[22px] bg-[#F5F9F1] border border-[#DCE8D4] p-4 overflow-hidden">
                <!-- Quote Mark Watermark -->
                <span aria-hidden="true"
                      class="pointer-events-none select-none absolute -top-2 right-3 font-space font-bold text-[58px] leading-none text-[#C6F26B]/55">
                    &rdquo;
                </span>

                <blockquote id="quote-modal-text"
                            class="relative z-10 text-[13.5px] font-bold text-[#0B2B25] leading-relaxed pr-3">
                </blockquote>

                <div class="relative z-10 mt-3 pt-2.5 border-t border-[#E2ECD9] flex items-center justify-between gap-2">
                    <span id="quote-modal-major-caption" class="text-[10.5px] font-bold text-[#5A6B65] truncate">
                        Edisi Pejuang PKL
                    </span>
                    <button type="button"
                            id="quote-modal-shuffle-btn"
                            onclick="window.shuffleAttendanceQuote()"
                            class="hidden items-center gap-1.5 px-2.5 py-1 rounded-full bg-white hover:bg-[#EAF5DE] border border-[#CFE0C5] text-[#0B2B25] text-[11px] font-bold active:scale-95 transition-all cursor-pointer shrink-0">
                        <svg class="w-3.5 h-3.5 text-[#0F7A66]" fill="none" stroke="currentColor" stroke-width="2.3" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 1 1-2.64-6.36M21 3v6h-6"/>
                        </svg>
                        <span>Quote Lain</span>
                    </button>
                </div>
            </div>

            <!-- Journal Missing Secondary Reminder Card (Khusus Pasca Pulang Bila Tetap Lanjut Tanpa Isi Jurnal) -->
            <div id="quote-journal-reminder"
                 class="hidden rounded-[22px] bg-[#FFF8E7] border border-[#F3D28B] p-3.5 items-start gap-3">
                <span class="w-9 h-9 rounded-2xl bg-[#FFE7AE] text-[#8A5100] flex items-center justify-center shrink-0 mt-0.5 shadow-2xs">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/>
                    </svg>
                </span>
                <div class="min-w-0 flex-1">
                    <span id="quote-journal-reminder-title"
                          class="block text-[12.5px] font-extrabold text-[#7A4B00] leading-snug">
                        Jangan Lupa Jurnal Hari Ini Belum Diisi!
                    </span>
                    <p id="quote-journal-reminder-text"
                       class="text-[11.5px] font-semibold text-[#7A5418] leading-relaxed mt-1 italic">
                    </p>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="flex flex-col gap-2 pt-0.5">
                <!-- Primary CTA to Fill Journal (Dipakai saat Pre-Checkout Choice & Post-Checkout Belum Isi Jurnal) -->
                <a id="quote-journal-cta"
                   href="{{ route('student.journals') }}"
                   class="hidden w-full h-12 rounded-[24px] bg-[#0B2B25] hover:bg-[#12382F] text-[#C6F26B] font-bold text-xs px-4 shadow-xs active:scale-[0.98] transition-all items-center justify-center gap-2">
                    <span id="quote-journal-cta-label">Isi Jurnal Sekarang</span>
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M12 5l7 7-7 7"/>
                    </svg>
                </a>

                <!-- Secondary Choice Link: Proceed directly to Checkout Camera (Khusus Pre-Checkout Choice) -->
                <a id="quote-proceed-checkout-cta"
                   href="{{ route('student.attendance', ['mode' => 'checkout']) }}"
                   class="hidden w-full h-11 rounded-[24px] bg-[#F1F5F2] hover:bg-[#E3ECE6] border border-[#CBD8D1] text-[#0B2B25] font-bold text-xs px-4 active:scale-[0.98] transition-all items-center justify-center gap-1.5">
                    <span id="quote-proceed-checkout-label">Tetap Lanjut Presensi Pulang</span>
                </a>

                <!-- Default Close Button (Khusus Post-Attendance) -->
                <button type="button"
                        id="quote-modal-close-cta"
                        onclick="window.closeAttendanceQuotePopup()"
                        class="w-full h-12 rounded-[24px] bg-[#0B2B25] hover:bg-[#12382F] text-[#C6F26B] font-bold text-xs active:scale-[0.98] transition-all cursor-pointer shadow-xs">
                    Siap, Lanjut!
                </button>
            </div>
        </div>
    </div>
</div>

@once
@push('scripts')
<script>
(function () {
    const STORAGE_KEY = 'vt_attendance_quote_popup';
    const SERVER_PAYLOAD = @js($initialPayload);
    const PRE_CHECKOUT_PAYLOAD = @js($preCheckoutPayload);

    let activePlaylist = [];
    let activeReminderPlaylist = [];
    let activeCursor = 0;
    let activeTotal = 50;

    function renderQuoteText(quote) {
        const el = document.getElementById('quote-modal-text');
        if (!el) return;
        const clean = String(quote || '').trim();
        el.textContent = clean !== '' ? `“${clean}”` : '';
    }

    function renderReminderQuote(quote) {
        const el = document.getElementById('quote-journal-reminder-text');
        if (!el) return;
        const clean = String(quote || '').trim();
        el.textContent = clean !== '' ? `“${clean}”` : '';
    }

    function updateCounter(index, total) {
        const el = document.getElementById('quote-modal-counter');
        if (!el) return;
        const safeTotal = Number(total) > 0 ? Number(total) : 50;
        const safeIndex = Number(index) > 0 ? Number(index) : 1;
        el.textContent = `#${safeIndex}/${safeTotal}`;
    }

    window.shuffleAttendanceQuote = function () {
        if (!activePlaylist || activePlaylist.length <= 1) return;
        activeCursor = (activeCursor + 1) % activePlaylist.length;
        const current = activePlaylist[activeCursor];
        renderQuoteText(current.quote);
        updateCounter(current.index, activeTotal);

        if (activeReminderPlaylist.length > 1) {
            const reminderIdx = activeCursor % activeReminderPlaylist.length;
            renderReminderQuote(activeReminderPlaylist[reminderIdx]);
        }
    };

    window.openAttendanceQuotePopup = function (payload) {
        if (!payload || !payload.quote) {
            return;
        }

        const modal = document.getElementById('attendance-quote-modal');
        const backdrop = document.getElementById('quote-modal-backdrop');
        const panel = document.getElementById('quote-modal-panel');
        if (!modal || !backdrop || !panel) return;

        const badgeWrap = document.getElementById('quote-modal-badge');
        const badgeText = document.getElementById('quote-modal-badge-text');
        const titleEl = document.getElementById('quote-modal-title');
        const subtitleEl = document.getElementById('quote-modal-subtitle');
        const majorCaption = document.getElementById('quote-modal-major-caption');
        const shuffleBtn = document.getElementById('quote-modal-shuffle-btn');
        const completeBanner = document.getElementById('quote-complete-banner');
        const lateBanner = document.getElementById('quote-late-banner');
        const preCheckoutBanner = document.getElementById('quote-precheckout-banner');
        const reminderBox = document.getElementById('quote-journal-reminder');
        const reminderTitle = document.getElementById('quote-journal-reminder-title');
        const journalCta = document.getElementById('quote-journal-cta');
        const journalCtaLabel = document.getElementById('quote-journal-cta-label');
        const proceedCheckoutCta = document.getElementById('quote-proceed-checkout-cta');
        const proceedCheckoutLabel = document.getElementById('quote-proceed-checkout-label');
        const closeCta = document.getElementById('quote-modal-close-cta');

        const isPreCheckoutChoice = payload.mode === 'pre_checkout_choice';
        const isLate = Boolean(payload.is_late);
        const isAllComplete = Boolean(payload.is_all_complete);
        const needsJournal = Boolean(payload.needs_journal_reminder);

        activeTotal = Number(payload.total) || 50;
        activePlaylist = [{ index: payload.index || 1, quote: payload.quote }];
        if (Array.isArray(payload.alternates)) {
            payload.alternates.forEach((item) => {
                if (item && item.quote) {
                    activePlaylist.push({ index: item.index || 1, quote: item.quote });
                }
            });
        }

        activeReminderPlaylist = [];
        if (payload.journal_reminder_quote) {
            activeReminderPlaylist.push(payload.journal_reminder_quote);
        }
        if (Array.isArray(payload.journal_reminder_alternates)) {
            payload.journal_reminder_alternates.forEach((q) => {
                if (q) activeReminderPlaylist.push(q);
            });
        }

        activeCursor = 0;

        if (badgeWrap) {
            const warmAccent = isLate || isPreCheckoutChoice;
            badgeWrap.className = warmAccent
                ? 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-[#FFD27D] text-[#4A2800] text-[10.5px] font-extrabold tracking-wide max-w-full'
                : 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-[#C6F26B] text-[#0B2B25] text-[10.5px] font-extrabold tracking-wide max-w-full';
        }
        if (badgeText) badgeText.textContent = payload.badge || 'Quotes PKL';
        if (titleEl) titleEl.textContent = payload.title || 'Presensi Berhasil!';
        if (subtitleEl) subtitleEl.textContent = payload.subtitle || 'Nih quote receh edisi jurusanmu hari ini:';
        if (majorCaption) {
            majorCaption.textContent = payload.major_label
                ? `Edisi ${payload.major_label}`
                : 'Edisi Pejuang PKL';
        }

        renderQuoteText(activePlaylist[0].quote);
        updateCounter(activePlaylist[0].index, activeTotal);

        if (shuffleBtn) {
            shuffleBtn.classList.toggle('hidden', activePlaylist.length <= 1);
            shuffleBtn.classList.toggle('inline-flex', activePlaylist.length > 1);
        }

        if (completeBanner) {
            completeBanner.classList.toggle('hidden', !isAllComplete || isPreCheckoutChoice);
            completeBanner.classList.toggle('flex', isAllComplete && !isPreCheckoutChoice);
        }

        if (lateBanner) {
            lateBanner.classList.toggle('hidden', !isLate || isPreCheckoutChoice);
            lateBanner.classList.toggle('flex', isLate && !isPreCheckoutChoice);
        }

        if (preCheckoutBanner) {
            preCheckoutBanner.classList.toggle('hidden', !isPreCheckoutChoice);
            preCheckoutBanner.classList.toggle('flex', isPreCheckoutChoice);
        }

        if (reminderBox) {
            const showPostReminder = needsJournal && !isPreCheckoutChoice;
            reminderBox.classList.toggle('hidden', !showPostReminder);
            reminderBox.classList.toggle('flex', showPostReminder);
        }

        if (isPreCheckoutChoice) {
            if (journalCta) {
                journalCta.href = payload.journal_url || '{{ route('student.journals', ['from' => 'checkout']) }}';
                journalCta.classList.remove('hidden');
                journalCta.classList.add('flex');
            }
            if (journalCtaLabel) {
                journalCtaLabel.textContent = payload.journal_cta_label || 'Isi Jurnal Dulu Yuk';
            }
            if (proceedCheckoutCta) {
                proceedCheckoutCta.href = payload.proceed_checkout_url || '{{ route('student.attendance', ['mode' => 'checkout']) }}';
                proceedCheckoutCta.classList.remove('hidden');
                proceedCheckoutCta.classList.add('flex');
            }
            if (proceedCheckoutLabel) {
                proceedCheckoutLabel.textContent = payload.proceed_checkout_label || 'Tetap Lanjut Presensi Pulang';
            }
            if (closeCta) {
                closeCta.classList.add('hidden');
            }
        } else if (needsJournal) {
            if (proceedCheckoutCta) {
                proceedCheckoutCta.classList.add('hidden');
                proceedCheckoutCta.classList.remove('flex');
            }
            if (reminderTitle) {
                reminderTitle.textContent = payload.journal_reminder_title || 'Jangan Lupa Jurnal Hari Ini Belum Diisi!';
            }
            renderReminderQuote(
                activeReminderPlaylist[0] || 'Jurnal hari ini masih kosong melompong nih, yuk isi sebentar sebelum lupa!'
            );
            if (journalCta) {
                journalCta.href = payload.journal_url || '{{ route('student.journals') }}';
                journalCta.classList.remove('hidden');
                journalCta.classList.add('flex');
            }
            if (journalCtaLabel) {
                journalCtaLabel.textContent = payload.journal_cta_label || 'Isi Jurnal Sekarang';
            }
            if (closeCta) {
                closeCta.classList.remove('hidden');
                closeCta.textContent = payload.cta_label || 'Nanti Dulu, Tutup';
                closeCta.className = 'w-full h-11 rounded-[24px] bg-[#F1F5F2] hover:bg-[#E4ECE7] text-[#354B44] font-bold text-xs active:scale-[0.98] transition-all cursor-pointer';
            }
        } else {
            if (proceedCheckoutCta) {
                proceedCheckoutCta.classList.add('hidden');
                proceedCheckoutCta.classList.remove('flex');
            }
            if (journalCta) {
                journalCta.classList.add('hidden');
                journalCta.classList.remove('flex');
            }
            if (closeCta) {
                closeCta.classList.remove('hidden');
                closeCta.textContent = payload.cta_label || 'Siap, Lanjut!';
                closeCta.className = 'w-full h-12 rounded-[24px] bg-[#0B2B25] hover:bg-[#12382F] text-[#C6F26B] font-bold text-xs active:scale-[0.98] transition-all cursor-pointer shadow-xs';
            }
        }

        modal.classList.remove('hidden');
        document.body.style.overflow = 'hidden';

        requestAnimationFrame(() => {
            backdrop.classList.remove('opacity-0');
            panel.classList.remove('scale-95', 'translate-y-3', 'opacity-0');
            panel.classList.add('scale-100', 'translate-y-0', 'opacity-100');
        });
    };

    window.handleStudentCheckoutClick = function (event, targetUrl) {
        if (!PRE_CHECKOUT_PAYLOAD || !PRE_CHECKOUT_PAYLOAD.quote) {
            return true;
        }
        if (event && typeof event.preventDefault === 'function') {
            event.preventDefault();
        }
        const payload = Object.assign({}, PRE_CHECKOUT_PAYLOAD);
        if (targetUrl) {
            payload.proceed_checkout_url = targetUrl;
        }
        window.openAttendanceQuotePopup(payload);
        return false;
    };

    window.closeAttendanceQuotePopup = function () {
        const modal = document.getElementById('attendance-quote-modal');
        const backdrop = document.getElementById('quote-modal-backdrop');
        const panel = document.getElementById('quote-modal-panel');
        if (!modal || modal.classList.contains('hidden')) return;

        if (backdrop) backdrop.classList.add('opacity-0');
        if (panel) {
            panel.classList.add('scale-95', 'translate-y-3', 'opacity-0');
            panel.classList.remove('scale-100', 'translate-y-0', 'opacity-100');
        }

        setTimeout(() => {
            modal.classList.add('hidden');
            document.body.style.overflow = '';
        }, 200);
    };

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            window.closeAttendanceQuotePopup();
        }
    });

    document.addEventListener('DOMContentLoaded', function () {
        let payload = null;
        try {
            const raw = sessionStorage.getItem(STORAGE_KEY);
            if (raw) {
                sessionStorage.removeItem(STORAGE_KEY);
                payload = JSON.parse(raw);
            }
        } catch (_) {
            payload = null;
        }

        if (!payload && SERVER_PAYLOAD) {
            payload = SERVER_PAYLOAD;
        }

        if (payload) {
            setTimeout(() => {
                window.openAttendanceQuotePopup(payload);
            }, 420);
        }
    });
})();
</script>
@endpush
@endonce
