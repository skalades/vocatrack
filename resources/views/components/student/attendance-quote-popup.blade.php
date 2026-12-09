@props([
    'initialPayload' => null,
    'preCheckoutPayload' => null,
])

<!-- Popup Quotes Interaktif Sesuai Jurusan (Ringkas, Tanpa Teks Terpotong) -->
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
         class="relative z-10 w-full max-w-[364px] max-h-[90dvh] overflow-y-auto rounded-[28px] bg-white shadow-[0_24px_60px_rgba(11,43,37,0.34)] border border-[#DCE6D8] transform scale-95 translate-y-3 opacity-0 transition-all duration-250 ease-out">

        <!-- Clean Header -->
        <div id="quote-modal-header" class="relative overflow-hidden bg-[#0B2B25] px-5 pt-4.5 pb-4 text-white">
            <!-- Decorative Rings -->
            <svg width="220" height="130" viewBox="0 0 220 130" aria-hidden="true"
                 class="pointer-events-none absolute -right-10 -top-10 opacity-20">
                <circle cx="140" cy="44" r="40" fill="none" stroke="#C6F26B" stroke-width="1.5"/>
                <circle cx="140" cy="44" r="68" fill="none" stroke="#C6F26B" stroke-width="1.5"/>
                <circle cx="140" cy="44" r="96" fill="none" stroke="#C6F26B" stroke-width="1.5"/>
            </svg>

            <div class="relative z-10 flex items-center justify-between gap-3">
                <h3 id="quote-modal-title" class="font-space font-bold text-[18px] leading-snug text-white min-w-0 flex-1">
                    Presensi Tercatat
                </h3>

                <button type="button"
                        onclick="window.closeAttendanceQuotePopup()"
                        aria-label="Tutup popup"
                        class="w-8 h-8 rounded-full bg-white/10 hover:bg-white/20 text-white/85 hover:text-white flex items-center justify-center transition-colors cursor-pointer shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
        </div>

        <!-- Body -->
        <div class="p-4.5 space-y-3 bg-white">
            <!-- Banner 1: All Complete (Tanpa Truncate) -->
            <div id="quote-complete-banner"
                 class="hidden items-center gap-2.5 px-3.5 py-2.5 rounded-2xl bg-[#EAF7EE] border border-[#BDE8C6] text-[#0F6848]">
                <span class="w-6 h-6 rounded-full bg-[#10B981] text-white flex items-center justify-center shrink-0">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24" aria-hidden="true">
                        <polyline points="20 6 9 17 4 12"/>
                    </svg>
                </span>
                <span class="text-xs font-extrabold leading-snug">Masuk, jurnal, dan pulang sudah lengkap</span>
            </div>

            <!-- Banner 2: Status Terlambat (Tanpa Truncate) -->
            <div id="quote-late-banner"
                 class="hidden items-center gap-2.5 px-3.5 py-2.5 rounded-2xl bg-[#FFF8E7] border border-[#F3D28B] text-[#7A4B00]">
                <span class="w-6 h-6 rounded-full bg-[#FFE2A4] text-[#7A4B00] flex items-center justify-center shrink-0">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                        <circle cx="12" cy="12" r="9"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 7v5l3 2"/>
                    </svg>
                </span>
                <span class="text-xs font-extrabold leading-snug">Tercatat terlambat · Besok lebih pagi ya</span>
            </div>

            <!-- Banner 3: Pre-Checkout Status (Tanpa Truncate & Tanpa Pill Sempit) -->
            <div id="quote-precheckout-banner"
                 class="hidden items-center gap-2.5 px-3.5 py-2.5 rounded-2xl bg-[#FFF8E7] border border-[#F3D28B] text-[#7A4B00]">
                <span class="w-6 h-6 rounded-full bg-[#FFE2A4] text-[#7A4B00] flex items-center justify-center shrink-0">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.3" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/>
                    </svg>
                </span>
                <span class="text-xs font-extrabold leading-snug">Jurnal kegiatan hari ini belum diisi</span>
            </div>

            <!-- Main Quote Card (Bersih Tanpa Footer Edisi / Quote Lain) -->
            <div class="relative rounded-[20px] bg-[#F5F9F1] border border-[#DCE8D4] p-4 overflow-hidden">
                <span aria-hidden="true"
                      class="pointer-events-none select-none absolute -top-2 right-3 font-space font-bold text-[52px] leading-none text-[#C6F26B]/50">
                    &rdquo;
                </span>

                <blockquote id="quote-modal-text"
                            class="relative z-10 text-[13.5px] font-bold text-[#0B2B25] leading-relaxed pr-2">
                </blockquote>

                <!-- Tombol Quotes Berikutnya (HANYA muncul pada Mode Simulator Admin, tersembunyi untuk Siswa Asli) -->
                <div id="quote-simulator-next-bar"
                     class="hidden relative z-10 mt-3 pt-2.5 border-t border-[#E2ECD9] items-center justify-between gap-2">
                    <span id="quote-simulator-counter"
                          class="text-[10.5px] font-bold text-[#5A6B65] tabular-nums">
                        Simulator · 1/50
                    </span>
                    <button type="button"
                            onclick="window.nextSimulatorAttendanceQuote()"
                            class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white hover:bg-[#EAF5DE] border border-[#CFE0C5] text-[#0B2B25] text-[11px] font-extrabold active:scale-95 transition-all cursor-pointer">
                        <span>Quotes Berikutnya</span>
                        <svg class="w-3.5 h-3.5 text-[#0F7A66]" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                        </svg>
                    </button>
                </div>
            </div>

            <!-- Journal Missing Secondary Reminder Card (Khusus Pasca Pulang Bila Jurnal Masih Kosong) -->
            <div id="quote-journal-reminder"
                 class="hidden rounded-[20px] bg-[#FFF8E7] border border-[#F3D28B] p-3.5 items-start gap-2.5">
                <span class="w-8 h-8 rounded-xl bg-[#FFE7AE] text-[#8A5100] flex items-center justify-center shrink-0 mt-0.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/>
                    </svg>
                </span>
                <div class="min-w-0 flex-1">
                    <span id="quote-journal-reminder-title"
                          class="block text-xs font-extrabold text-[#7A4B00] leading-snug">
                        Jurnal hari ini belum diisi
                    </span>
                    <p id="quote-journal-reminder-text"
                       class="text-[11.5px] font-semibold text-[#7A5418] leading-relaxed mt-1">
                    </p>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="flex flex-col gap-2 pt-0.5">
                <a id="quote-journal-cta"
                   href="{{ route('student.journals') }}"
                   class="hidden w-full h-11 rounded-[22px] bg-[#0B2B25] hover:bg-[#12382F] text-[#C6F26B] font-bold text-xs px-4 shadow-xs active:scale-[0.98] transition-all items-center justify-center gap-2">
                    <span id="quote-journal-cta-label">Isi Jurnal Dulu</span>
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M12 5l7 7-7 7"/>
                    </svg>
                </a>

                <a id="quote-proceed-checkout-cta"
                   href="{{ route('student.attendance', ['mode' => 'checkout']) }}"
                   class="hidden w-full h-11 rounded-[22px] bg-[#F1F5F2] hover:bg-[#E3ECE6] border border-[#CBD8D1] text-[#0B2B25] font-bold text-xs px-4 active:scale-[0.98] transition-all items-center justify-center">
                    <span id="quote-proceed-checkout-label">Lanjut Presensi Pulang</span>
                </a>

                <button type="button"
                        id="quote-modal-close-cta"
                        onclick="window.closeAttendanceQuotePopup()"
                        class="w-full h-11 rounded-[22px] bg-[#0B2B25] hover:bg-[#12382F] text-[#C6F26B] font-bold text-xs active:scale-[0.98] transition-all cursor-pointer shadow-xs">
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

    let simPlaylist = [];
    let simReminderPlaylist = [];
    let simCursor = 0;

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

    function updateSimCounter() {
        const el = document.getElementById('quote-simulator-counter');
        if (!el || simPlaylist.length === 0) return;
        el.textContent = `Simulator · ${simCursor + 1}/${simPlaylist.length}`;
    }

    window.nextSimulatorAttendanceQuote = function () {
        if (!simPlaylist || simPlaylist.length <= 1) return;
        simCursor = (simCursor + 1) % simPlaylist.length;
        renderQuoteText(simPlaylist[simCursor]);
        updateSimCounter();

        if (simReminderPlaylist.length > 1) {
            renderReminderQuote(simReminderPlaylist[simCursor % simReminderPlaylist.length]);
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

        const titleEl = document.getElementById('quote-modal-title');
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

        if (titleEl) titleEl.textContent = payload.title || 'Presensi Tercatat';

        const isSimulatorMode = Boolean(payload.is_simulator);
        simPlaylist = [payload.quote];
        if (isSimulatorMode && Array.isArray(payload.alternates)) {
            payload.alternates.forEach((item) => {
                if (item && item.quote) simPlaylist.push(item.quote);
            });
        }
        simReminderPlaylist = [];
        if (payload.journal_reminder_quote) {
            simReminderPlaylist.push(payload.journal_reminder_quote);
        }
        if (isSimulatorMode && Array.isArray(payload.journal_reminder_alternates)) {
            payload.journal_reminder_alternates.forEach((q) => {
                if (q) simReminderPlaylist.push(q);
            });
        }
        simCursor = 0;

        renderQuoteText(simPlaylist[0]);

        const simBar = document.getElementById('quote-simulator-next-bar');
        if (simBar) {
            const showSimNext = isSimulatorMode && simPlaylist.length > 1;
            simBar.classList.toggle('hidden', !showSimNext);
            simBar.classList.toggle('flex', showSimNext);
            if (showSimNext) updateSimCounter();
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
                journalCtaLabel.textContent = payload.journal_cta_label || 'Isi Jurnal Dulu';
            }
            if (proceedCheckoutCta) {
                proceedCheckoutCta.href = payload.proceed_checkout_url || '{{ route('student.attendance', ['mode' => 'checkout']) }}';
                proceedCheckoutCta.classList.remove('hidden');
                proceedCheckoutCta.classList.add('flex');
            }
            if (proceedCheckoutLabel) {
                proceedCheckoutLabel.textContent = payload.proceed_checkout_label || 'Lanjut Presensi Pulang';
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
                reminderTitle.textContent = payload.journal_reminder_title || 'Jurnal hari ini belum diisi';
            }
            renderReminderQuote(
                payload.journal_reminder_quote || 'Jangan lupa isi jurnal kegiatan hari ini agar rekap PKL tetap lengkap.'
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
                closeCta.textContent = payload.cta_label || 'Tutup';
                closeCta.className = 'w-full h-11 rounded-[22px] bg-[#F1F5F2] hover:bg-[#E4ECE7] text-[#354B44] font-bold text-xs active:scale-[0.98] transition-all cursor-pointer';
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
                closeCta.className = 'w-full h-11 rounded-[22px] bg-[#0B2B25] hover:bg-[#12382F] text-[#C6F26B] font-bold text-xs active:scale-[0.98] transition-all cursor-pointer shadow-xs';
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
