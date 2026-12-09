<!-- Interactive Biometric Face Verification Feedback Bottom-Sheet -->
<div id="face-verification-modal"
     class="hidden fixed inset-0 z-[90] font-sans flex items-end justify-center"
     role="dialog"
     aria-modal="true"
     aria-labelledby="fvm-title">

    <!-- Frosted Backdrop -->
    <div id="fvm-backdrop"
         onclick="window.closeFaceVerificationModal()"
         class="fixed inset-0 bg-[#04120F]/75 backdrop-blur-md opacity-0 transition-opacity duration-250"></div>

    <!-- Slide-up Bottom Sheet Panel -->
    <div id="fvm-panel"
         class="relative z-10 w-full max-w-[420px] rounded-t-[32px] bg-[#0B2B25] text-white border-t border-x border-white/15 shadow-[0_-24px_60px_rgba(0,0,0,0.55)] px-5 pt-3 pb-[max(1.5rem,env(safe-area-inset-bottom))] transform translate-y-full transition-transform duration-300 ease-out max-h-[90dvh] overflow-y-auto">

        <!-- Drag Handle & Top Controls -->
        <div class="flex items-center justify-between mb-3">
            <span id="fvm-attempt-pill"
                  class="hidden inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-white/8 border border-white/10 text-[10.5px] font-bold text-[#A9C2B9]">
                <span class="w-1.5 h-1.5 rounded-full bg-amber-400"></span>
                <span id="fvm-attempt-text">Percobaan #1</span>
            </span>
            <div class="w-11 h-1.5 rounded-full bg-white/20 mx-auto"></div>
            <button type="button"
                    onclick="window.closeFaceVerificationModal()"
                    aria-label="Tutup dialog verifikasi wajah"
                    class="w-8 h-8 rounded-full bg-white/10 hover:bg-white/20 text-white/80 hover:text-white flex items-center justify-center transition-colors cursor-pointer shrink-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <!-- Visual Biometric Header (Captured Snapshot + Status Ring) -->
        <div class="flex items-center gap-3.5 p-3.5 rounded-[24px] bg-white/[0.06] border border-white/12">
            <div class="relative shrink-0">
                <!-- Animated Coral/Amber Ring -->
                <div id="fvm-avatar-ring"
                     class="w-[68px] h-[68px] rounded-full p-[3px] bg-gradient-to-tr from-[#FF5A4D] via-rose-400 to-amber-300 shadow-[0_0_24px_rgba(255,90,77,0.35)]">
                    <div class="w-full h-full rounded-full bg-[#071E1A] overflow-hidden flex items-center justify-center">
                        <img id="fvm-preview-img"
                             src=""
                             alt="Hasil swafoto terakhir"
                             class="hidden w-full h-full object-cover">
                        <div id="fvm-preview-fallback" class="flex items-center justify-center w-full h-full text-[#FF8A80]">
                            <svg class="w-8 h-8" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M7 3H5a2 2 0 00-2 2v2m14-4h2a2 2 0 012 2v2M7 21H5a2 2 0 01-2-2v-2m14 4h2a2 2 0 002-2v-2"/>
                                <circle cx="9.5" cy="10.5" r="1" fill="currentColor"/>
                                <circle cx="14.5" cy="10.5" r="1" fill="currentColor"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9.5 15.5c1.4-1 3.6-1 5 0"/>
                            </svg>
                        </div>
                    </div>
                </div>
                <!-- Corner Status Badge -->
                <span id="fvm-status-icon"
                      class="absolute -bottom-0.5 -right-0.5 w-6 h-6 rounded-full bg-[#FF5A4D] text-[#2A0A08] border-2 border-[#0B2B25] flex items-center justify-center shadow-sm">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </span>
            </div>

            <div class="min-w-0 flex-1">
                <span id="fvm-badge"
                      class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-[#FF5A4D]/20 border border-[#FF5A4D]/40 text-[#FF9B93] text-[10px] font-extrabold uppercase tracking-wider">
                    <span class="w-1.5 h-1.5 rounded-full bg-[#FF5A4D] animate-pulse"></span>
                    <span id="fvm-badge-text">Verifikasi Ditolak</span>
                </span>
                <h3 id="fvm-title" class="font-space font-bold text-[18px] leading-snug text-white mt-1">
                    Wajah Belum Cocok
                </h3>
                <p id="fvm-subtitle" class="text-[11.5px] text-[#A9C2B9] leading-snug mt-0.5">
                    Swafoto belum memenuhi ambang kecocokan profil Anda.
                </p>
            </div>
        </div>

        <!-- Animated Similarity Meter (Shown for Mismatch Code) -->
        <div id="fvm-meter-card" class="hidden mt-3 p-3.5 rounded-[22px] bg-[#071E1A]/90 border border-white/10 space-y-2.5">
            <div class="flex items-end justify-between gap-2">
                <div>
                    <span class="text-[10.5px] font-semibold text-[#A9C2B9] uppercase tracking-wider block">Skor Kemiripan Wajah</span>
                    <div class="flex items-baseline gap-1.5 mt-0.5">
                        <span id="fvm-score-value" class="font-space font-bold text-[26px] leading-none text-[#FF7A70] tabular-nums">0%</span>
                        <span id="fvm-score-gap" class="text-[11px] font-semibold text-white/60"></span>
                    </div>
                </div>
                <div class="text-right">
                    <span class="text-[10px] font-semibold text-[#A9C2B9] uppercase tracking-wider block">Minimal Sekolah</span>
                    <span id="fvm-threshold-value" class="inline-flex items-center gap-1 mt-0.5 px-2.5 py-0.5 rounded-full bg-[#C6F26B]/15 border border-[#C6F26B]/35 text-[#C6F26B] font-space font-bold text-xs tabular-nums">
                        85%
                    </span>
                </div>
            </div>

            <!-- Interactive Progress Track with Target Marker -->
            <div class="relative pt-1 pb-2">
                <div class="h-2.5 w-full rounded-full bg-white/10 overflow-hidden">
                    <div id="fvm-score-bar"
                         class="h-full rounded-full bg-gradient-to-r from-[#FF5A4D] to-amber-400 transition-all duration-700 ease-out"
                         style="width: 0%"></div>
                </div>
                <!-- Threshold Pin -->
                <div id="fvm-threshold-marker"
                     class="absolute top-0 bottom-0 flex flex-col items-center pointer-events-none transition-all duration-500"
                     style="left: 85%">
                    <span class="w-0.5 h-4 bg-[#C6F26B] rounded-full shadow-[0_0_8px_#C6F26B]"></span>
                </div>
                <div class="flex items-center justify-between text-[10px] text-white/45 font-medium mt-1.5 tabular-nums">
                    <span>0%</span>
                    <span>50%</span>
                    <span>100%</span>
                </div>
            </div>
        </div>

        <!-- Actionable Context-Aware Tips Grid -->
        <div class="mt-3">
            <span class="text-[11px] font-bold text-[#A9C2B9] uppercase tracking-wider block mb-2 px-0.5">
                Tips Agar Langsung Lolos
            </span>
            <div id="fvm-tips-list" class="grid grid-cols-1 gap-2"></div>
        </div>

        <!-- Helpful Escalation Notice (Shown after 2+ consecutive failed attempts) -->
        <div id="fvm-recalibrate-hint"
             class="hidden mt-3 p-3 rounded-2xl bg-amber-400/12 border border-amber-300/25 flex items-start gap-2.5 text-[11.5px] text-amber-100 leading-relaxed">
            <svg class="w-4 h-4 text-amber-300 shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="10"/>
                <path stroke-linecap="round" d="M12 16v-4M12 8h.01"/>
            </svg>
            <span>
                Sudah mencoba beberapa kali namun tetap ditolak? Foto master profil Anda mungkin perlu dikalibrasi ulang oleh <strong>Admin Sekolah</strong>. Hubungi Guru Pembimbing melalui tombol di bawah.
            </span>
        </div>

        <!-- Interactive Action Buttons -->
        <div class="mt-4 flex flex-col gap-2">
            <button type="button"
                    id="fvm-retry-btn"
                    onclick="window.retryFaceVerification()"
                    class="w-full h-13 rounded-full bg-[#C6F26B] hover:bg-[#d2f785] text-[#0B2B25] font-extrabold text-sm flex items-center justify-center gap-2 shadow-[0_8px_24px_rgba(198,242,107,0.28)] active:scale-[0.98] transition-all cursor-pointer">
                <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/>
                    <circle cx="12" cy="13" r="4"/>
                </svg>
                <span>Coba Foto Ulang</span>
            </button>

            <div class="grid grid-cols-2 gap-2">
                <button type="button"
                        id="fvm-light-boost-btn"
                        onclick="window.retryFaceWithLightBoost()"
                        class="h-11 rounded-2xl bg-white/10 hover:bg-white/16 border border-white/12 text-white font-bold text-xs flex items-center justify-center gap-1.5 active:scale-[0.98] transition-all cursor-pointer">
                    <svg class="w-4 h-4 text-[#C6F26B]" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                        <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>
                    </svg>
                    <span id="fvm-light-boost-label">Terangkan Layar</span>
                </button>

                <a href="{{ route('student.messages') }}"
                   class="h-11 rounded-2xl bg-white/8 hover:bg-white/14 border border-white/12 text-[#D5E6DF] hover:text-white font-bold text-xs flex items-center justify-center gap-1.5 active:scale-[0.98] transition-all">
                    <svg class="w-4 h-4 text-[#A9C2B9]" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
                    </svg>
                    <span>Chat Pembimbing</span>
                </a>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    let attemptCount = 0;

    const PRESETS = {
        mismatch: {
            badge: 'Kemiripan Rendah',
            title: 'Wajah Belum Cocok',
            subtitle: 'Pastikan swafoto diambil langsung oleh pemilik akun dengan posisi dan cahaya yang jelas.',
            tips: [
                {
                    icon: '<path stroke-linecap="round" stroke-linejoin="round" d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6-10-6-10-6z"/><circle cx="12" cy="12" r="2.5"/>',
                    title: 'Hindari pantulan kacamata / masker',
                    desc: 'Lepas sementara kacamata yang memantulkan cahaya atau masker agar fitur wajah terbaca utuh.',
                },
                {
                    icon: '<circle cx="12" cy="12" r="4"/><path stroke-linecap="round" d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32l1.41 1.41M2 12h2m16 0h2M4.93 19.07l1.41-1.41m11.32-11.32l1.41-1.41"/>',
                    title: 'Hadap ke arah sumber cahaya',
                    desc: 'Hindari membelakangi jendela/lampu agar wajah tidak gelap atau berbayang.',
                },
                {
                    icon: '<rect x="5" y="3" width="14" height="18" rx="7"/>',
                    title: 'Sejajarkan wajah di bingkai oval',
                    desc: 'Posisikan HP sejajar mata (jarak ±35–45 cm) dan lihat lurus ke lensa kamera.',
                },
            ],
        },
        no_face: {
            badge: 'Wajah Tidak Terdeteksi',
            title: 'Wajah Tidak Terlihat Jelas',
            subtitle: 'Sistem AI tidak menemukan wajah manusia yang jelas pada hasil jepretan Anda.',
            tips: [
                {
                    icon: '<rect x="5" y="3" width="14" height="18" rx="7"/>',
                    title: 'Masuk penuh ke dalam bingkai oval',
                    desc: 'Pastikan dahi hingga dagu berada di tengah bingkai, tidak terpotong atau terlalu dekat.',
                },
                {
                    icon: '<circle cx="12" cy="12" r="4"/><path stroke-linecap="round" d="M12 2v2m0 16v2M2 12h2m16 0h2"/>',
                    title: 'Tambah pencahayaan ruangan',
                    desc: 'Gunakan tombol "Terangkan Layar" atau pindah ke area yang lebih terang.',
                },
                {
                    icon: '<path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>',
                    title: 'Tahan kamera tetap stabil',
                    desc: 'Tunggu kamera fokus dan jangan bergerak saat menekan tombol potret.',
                },
            ],
        },
        multiple_faces: {
            badge: 'Lebih Dari 1 Wajah • Ditolak',
            title: 'Presensi Ditolak: Lebih dari 1 Wajah',
            subtitle: 'Terdeteksi lebih dari satu wajah di dalam frame. Presensi wajib diambil seorang diri agar sistem dapat memverifikasi identitas Anda.',
            tips: [
                {
                    icon: '<circle cx="12" cy="8" r="4"/><path stroke-linecap="round" d="M5 20a7 7 0 0114 0"/>',
                    title: 'Pastikan sendiri di dalam frame',
                    desc: 'Minta rekan di sekitar bergeser sejenak dari latar belakang kamera.',
                },
                {
                    icon: '<rect x="5" y="3" width="14" height="18" rx="7"/>',
                    title: 'Hindari poster atau cermin berwajah',
                    desc: 'Foto wajah di dinding/layar di belakang Anda juga dapat terbaca oleh kamera AI.',
                },
            ],
        },
        low_quality: {
            badge: 'Wajah Kurang Jelas • Ditolak',
            title: 'Wajah Belum Terlihat Jelas',
            subtitle: 'Swafoto terlalu buram, gelap, atau terlalu jauh untuk diproses AI. Ambil ulang dengan pencahayaan cukup.',
            tips: [
                {
                    icon: '<circle cx="12" cy="12" r="4"/><path stroke-linecap="round" d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32l1.41 1.41M2 12h2m16 0h2M4.93 19.07l1.41-1.41m11.32-11.32l1.41-1.41"/>',
                    title: 'Cari pencahayaan yang lebih terang',
                    desc: 'Hadap ke sumber cahaya atau aktifkan tombol "Terangkan Layar" agar wajah tampak jelas.',
                },
                {
                    icon: '<rect x="5" y="3" width="14" height="18" rx="7"/>',
                    title: 'Dekatkan wajah ke bingkai oval',
                    desc: 'Posisikan HP sejajar mata (±35–45 cm) agar wajah mengisi penuh area oval.',
                },
                {
                    icon: '<path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>',
                    title: 'Tahan HP tetap stabil & bersihkan lensa',
                    desc: 'Jangan bergerak saat tombol potret ditekan agar hasil jepretan tidak buram.',
                },
            ],
        },
        photo_required: {
            badge: 'Swafoto Diperlukan',
            title: 'Swafoto Belum Terkirim',
            subtitle: 'Sekolah mewajibkan swafoto kamera aktif untuk verifikasi wajah presensi.',
            tips: [
                {
                    icon: '<path stroke-linecap="round" stroke-linejoin="round" d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/>',
                    title: 'Pastikan kamera aktif dan siap',
                    desc: 'Tunggu indikator "Kamera: Siap" berwarna hijau lalu tekan tombol potret.',
                },
            ],
        },
    };

    function parseScoreFromMessage(message) {
        if (!message) return { score: null, threshold: null };
        const m = String(message).match(/kemiripan\s+(\d+)\s*%.*minimal\s+(\d+)\s*%/i);
        if (!m) return { score: null, threshold: null };
        return { score: Number(m[1]), threshold: Number(m[2]) };
    }

    function inferCodeFromMessage(message) {
        const text = String(message || '').toLowerCase();
        if (text.includes('lebih dari satu wajah')) return 'multiple_faces';
        if (text.includes('belum terlihat jelas') || text.includes('terlalu buram')) return 'low_quality';
        if (text.includes('tidak terdeteksi')) return 'no_face';
        if (text.includes('wajib disertakan')) return 'photo_required';
        return 'mismatch';
    }

    function renderTips(tips) {
        const container = document.getElementById('fvm-tips-list');
        if (!container) return;
        container.innerHTML = '';

        tips.forEach((tip) => {
            const row = document.createElement('div');
            row.className = 'flex items-start gap-2.5 p-2.5 rounded-2xl bg-white/[0.05] border border-white/10';

            const iconWrap = document.createElement('span');
            iconWrap.className = 'w-8 h-8 rounded-xl bg-[#C6F26B]/14 text-[#C6F26B] flex items-center justify-center shrink-0 mt-0.5';
            iconWrap.innerHTML = '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.1" viewBox="0 0 24 24">' + tip.icon + '</svg>';

            const textWrap = document.createElement('div');
            textWrap.className = 'min-w-0 flex-1';

            const titleEl = document.createElement('span');
            titleEl.className = 'block text-xs font-bold text-white leading-tight';
            titleEl.textContent = tip.title;

            const descEl = document.createElement('span');
            descEl.className = 'block text-[11px] text-[#A9C2B9] leading-snug mt-0.5';
            descEl.textContent = tip.desc;

            textWrap.appendChild(titleEl);
            textWrap.appendChild(descEl);
            row.appendChild(iconWrap);
            row.appendChild(textWrap);
            container.appendChild(row);
        });
    }

    window.openFaceVerificationModal = function (opts = {}) {
        const modal = document.getElementById('face-verification-modal');
        const backdrop = document.getElementById('fvm-backdrop');
        const panel = document.getElementById('fvm-panel');
        if (!modal || !backdrop || !panel) return;

        attemptCount += 1;

        const message = opts.message || '';
        const code = opts.code || inferCodeFromMessage(message);
        const preset = PRESETS[code] || PRESETS.mismatch;

        const parsed = parseScoreFromMessage(message);
        const score = (opts.score !== undefined && opts.score !== null) ? Number(opts.score) : parsed.score;
        const threshold = (opts.threshold !== undefined && opts.threshold !== null) ? Number(opts.threshold) : parsed.threshold;

        // Preview thumbnail or fallback icon
        const previewImg = document.getElementById('fvm-preview-img');
        const previewFallback = document.getElementById('fvm-preview-fallback');
        if (previewImg && previewFallback) {
            if (opts.previewDataUrl && String(opts.previewDataUrl).startsWith('data:image/')) {
                previewImg.src = opts.previewDataUrl;
                previewImg.classList.remove('hidden');
                previewFallback.classList.add('hidden');
            } else {
                previewImg.src = '';
                previewImg.classList.add('hidden');
                previewFallback.classList.remove('hidden');
            }
        }

        // Titles & badges
        const badgeText = document.getElementById('fvm-badge-text');
        const titleEl = document.getElementById('fvm-title');
        const subtitleEl = document.getElementById('fvm-subtitle');
        if (badgeText) badgeText.textContent = preset.badge;
        if (titleEl) titleEl.textContent = preset.title;
        if (subtitleEl) subtitleEl.textContent = preset.subtitle;

        // Attempt badge & recalibration hint
        const attemptPill = document.getElementById('fvm-attempt-pill');
        const attemptText = document.getElementById('fvm-attempt-text');
        const recalHint = document.getElementById('fvm-recalibrate-hint');
        if (attemptPill && attemptText) {
            attemptText.textContent = `Percobaan #${attemptCount}`;
            attemptPill.classList.remove('hidden');
        }
        if (recalHint) {
            recalHint.classList.toggle('hidden', attemptCount < 2);
        }

        // Similarity Meter
        const meterCard = document.getElementById('fvm-meter-card');
        const scoreValEl = document.getElementById('fvm-score-value');
        const scoreGapEl = document.getElementById('fvm-score-gap');
        const thresholdValEl = document.getElementById('fvm-threshold-value');
        const scoreBar = document.getElementById('fvm-score-bar');
        const thresholdMarker = document.getElementById('fvm-threshold-marker');

        if (meterCard && score !== null && threshold !== null && !Number.isNaN(score) && !Number.isNaN(threshold)) {
            const clampedScore = Math.max(0, Math.min(100, Math.round(score)));
            const clampedThreshold = Math.max(10, Math.min(99, Math.round(threshold)));
            const gap = Math.max(0, clampedThreshold - clampedScore);

            meterCard.classList.remove('hidden');
            if (scoreValEl) scoreValEl.textContent = `${clampedScore}%`;
            if (scoreGapEl) scoreGapEl.textContent = gap > 0 ? `(kurang ${gap}%)` : '';
            if (thresholdValEl) thresholdValEl.textContent = `${clampedThreshold}%`;
            if (thresholdMarker) thresholdMarker.style.left = `${clampedThreshold}%`;
            if (scoreBar) {
                scoreBar.style.width = '0%';
                requestAnimationFrame(() => {
                    requestAnimationFrame(() => {
                        scoreBar.style.width = `${Math.max(4, clampedScore)}%`;
                    });
                });
            }
        } else if (meterCard) {
            meterCard.classList.add('hidden');
        }

        // Tips
        renderTips(preset.tips);

        // Open animation
        modal.dataset.prevOverflow = document.body.style.overflow || '';
        document.body.style.overflow = 'hidden';
        modal.classList.remove('hidden');

        requestAnimationFrame(() => {
            backdrop.classList.remove('opacity-0');
            backdrop.classList.add('opacity-100');
            panel.classList.remove('translate-y-full');
            panel.classList.add('translate-y-0');
        });
    };

    window.closeFaceVerificationModal = function (opts = {}) {
        const modal = document.getElementById('face-verification-modal');
        const backdrop = document.getElementById('fvm-backdrop');
        const panel = document.getElementById('fvm-panel');
        if (!modal || modal.classList.contains('hidden')) return;

        backdrop.classList.remove('opacity-100');
        backdrop.classList.add('opacity-0');
        panel.classList.remove('translate-y-0');
        panel.classList.add('translate-y-full');

        setTimeout(() => {
            modal.classList.add('hidden');
            document.body.style.overflow = modal.dataset.prevOverflow || '';
        }, 260);

        if (!opts.keepFrozen && typeof window.resetSelfieViewfinderForRetry === 'function') {
            window.resetSelfieViewfinderForRetry(opts.promptMessage);
        }
    };

    window.retryFaceVerification = function () {
        window.closeFaceVerificationModal({
            promptMessage: 'Sesuaikan wajah & cahaya, lalu potret ulang',
        });
    };

    window.retryFaceWithLightBoost = function () {
        if (typeof window.enableSelfieLightBoost === 'function') {
            window.enableSelfieLightBoost();
        } else if (typeof toggleCameraFlash === 'function') {
            toggleCameraFlash();
        }
        window.closeFaceVerificationModal({
            promptMessage: 'Cahaya layar ditingkatkan · Potret ulang',
        });
    };
})();
</script>
