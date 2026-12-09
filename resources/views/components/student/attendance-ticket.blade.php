@props(['attendance', 'spkl', 'student', 'dayNumber' => 27, 'todayJournal' => null, 'hasApprovedFieldDuty' => false])

@php
    $studentName = auth()->user()->name ?? 'Siswa';
    $firstName = explode(' ', trim($studentName))[0];
    $dateObj = $attendance ? \Carbon\Carbon::parse($attendance->date) : \Carbon\Carbon::today();
    $hasCheckinTime = $attendance && !empty($attendance->checkin_time);
    $timeStr = $hasCheckinTime ? \Carbon\Carbon::parse($attendance->checkin_time)->format('H.i') : '-';
    $isNonWorking = $attendance && $attendance->isNonWorkingStatus();
    $isFieldDuty = ($attendance && $attendance->isFieldDuty()) || (bool) $hasApprovedFieldDuty;
    $presensiId = 'PKL-' . $dateObj->format('Ymd') . '-' . str_pad($attendance->id ?? 147, 4, '0', STR_PAD_LEFT);
    $companyName = $spkl->company->name ?? 'Kantor PKL';
    $distanceText = $attendance && $attendance->is_within_radius !== false ? '38 m' : 'Luar Radius';
    $isMock = $attendance->is_mock_detected ?? false;

    // Cek apakah jurnal untuk hari ini sudah terisi
    $hasTodayJournal = $todayJournal !== null;
    if (!$hasTodayJournal && $spkl) {
        $hasTodayJournal = \App\Models\Journal::where('student_pkl_id', $spkl->id)
            ->whereDate('date', $dateObj->toDateString())
            ->exists();
    }

    // Status verifikasi wajah aktual dari AI (tanpa angka dummy hardcoded)
    $hasCheckout = (bool) ($attendance && $attendance->checkout_time);
    $isAnyFaceFlagged = (bool) ($attendance?->isAnyFaceFlagged() ?? false);
    $activeFaceStatus = $hasCheckout && $attendance?->checkout_face_status
        ? $attendance->checkout_face_status
        : $attendance?->checkin_face_status;
    $activeFaceScore = $hasCheckout && $attendance?->checkout_face_score !== null
        ? $attendance->checkout_face_score
        : $attendance?->checkin_face_score;

    if ($isAnyFaceFlagged) {
        $selfieHeaderTitle = $hasCheckout ? 'Swafoto Perlu Tinjauan' : 'Selfie Masuk Perlu Tinjauan';
        $selfieHeaderSub = match ($activeFaceStatus) {
            \App\Models\Attendance::FACE_STATUS_NO_FACE => 'Wajah tidak terdeteksi · Ditandai untuk pembimbing',
            \App\Models\Attendance::FACE_STATUS_MULTIPLE_FACES => 'Terdeteksi lebih dari 1 wajah · Ditandai',
            default => 'Kemiripan wajah ' . ($activeFaceScore !== null ? round((float) $activeFaceScore) . '%' : 'rendah') . ' · Ditandai untuk pembimbing',
        };
    } elseif ($activeFaceStatus === \App\Models\Attendance::FACE_STATUS_MATCHED) {
        $selfieHeaderTitle = $hasCheckout ? 'Swafoto Pulang & Masuk Terverifikasi' : 'Selfie Masuk Terverifikasi';
        $selfieHeaderSub = 'Wajah cocok dengan profil' . ($activeFaceScore !== null ? ' · ' . round((float) $activeFaceScore) . '%' : '');
    } else {
        $selfieHeaderTitle = $hasCheckout ? 'Swafoto Pulang & Masuk Lengkap' : 'Selfie Masuk Tersimpan';
        $selfieHeaderSub = $hasCheckout ? 'Kehadiran harian tuntas tercatat' : 'Swafoto presensi berhasil direkam';
    }

    // Pisahkan catatan flag peringatan AI/GPS dari catatan reguler agar tampil bold & mudah terbaca
    $rawNoteSegments = ($attendance && $attendance->checkout_notes)
        ? array_values(array_filter(array_map('trim', explode('|', (string) $attendance->checkout_notes))))
        : [];
    $flagNoteItems = [];
    $regularNoteItems = [];
    foreach ($rawNoteSegments as $seg) {
        if (str_contains($seg, '[FLAG')) {
            $cleanFlag = trim((string) preg_replace('/^\[FLAG(?:\s+PULANG)?\]\s*/i', '', $seg));
            $flagNoteItems[] = $cleanFlag !== '' ? $cleanFlag : $seg;
        } else {
            $regularNoteItems[] = $seg;
        }
    }
@endphp

<!-- Screen 3: Presensi Berhasil (Ticket Receipt Screen) -->
<style>
    /* Concentric ripple wave animations */
    .ticket-ripple {
        transform-origin: 195px 92px;
        animation: ticket-ripple-wave 3.6s cubic-bezier(0.25, 1, 0.5, 1) infinite;
    }
    .ticket-ripple-1 { animation-delay: 0s; }
    .ticket-ripple-2 { animation-delay: 1.2s; }
    .ticket-ripple-3 { animation-delay: 2.4s; }

    @keyframes ticket-ripple-wave {
        0% {
            r: 40px;
            opacity: 0.85;
            stroke-width: 2.5px;
        }
        50% {
            opacity: 0.45;
        }
        100% {
            r: 220px;
            opacity: 0;
            stroke-width: 1px;
        }
    }

    /* Subtle breathe for background rings */
    .ticket-ring-static {
        transform-origin: 195px 92px;
        animation: ticket-ring-breathe 4s ease-in-out infinite alternate;
    }

    @keyframes ticket-ring-breathe {
        0% { stroke-opacity: 0.45; transform: scale(0.985); }
        100% { stroke-opacity: 0.9; transform: scale(1.015); }
    }

    /* Success Check Badge Pop & Pulse */
    .ticket-badge-pop {
        animation: ticket-pop-in 0.65s cubic-bezier(0.34, 1.56, 0.64, 1) both;
    }
    .ticket-badge-pulse {
        animation: ticket-badge-heartbeat 2.8s ease-in-out 0.8s infinite;
    }

    @keyframes ticket-pop-in {
        0% {
            transform: scale(0.3) rotate(-12deg);
            opacity: 0;
        }
        70% {
            transform: scale(1.14) rotate(3deg);
            opacity: 1;
        }
        100% {
            transform: scale(1) rotate(0deg);
            opacity: 1;
        }
    }

    @keyframes ticket-badge-heartbeat {
        0%, 100% {
            box-shadow: 0 0 0 0 rgba(11, 43, 37, 0.22), 0 8px 24px rgba(11, 43, 37, 0.12);
        }
        50% {
            box-shadow: 0 0 0 16px rgba(11, 43, 37, 0), 0 12px 28px rgba(11, 43, 37, 0.18);
        }
    }

    /* SVG Checkmark drawing stroke */
    .ticket-check-stroke {
        stroke-dasharray: 40;
        stroke-dashoffset: 40;
        animation: ticket-check-draw 0.55s cubic-bezier(0.65, 0, 0.45, 1) 0.35s forwards;
    }

    @keyframes ticket-check-draw {
        to {
            stroke-dashoffset: 0;
        }
    }

    /* Staggered text & card reveal */
    .ticket-title-reveal {
        animation: ticket-slide-up 0.55s cubic-bezier(0.16, 1, 0.3, 1) 0.25s both;
    }
    .ticket-sub-reveal {
        animation: ticket-slide-up 0.55s cubic-bezier(0.16, 1, 0.3, 1) 0.38s both;
    }
    .ticket-card-reveal {
        animation: ticket-card-up 0.65s cubic-bezier(0.16, 1, 0.3, 1) 0.45s both;
    }

    @keyframes ticket-slide-up {
        0% {
            opacity: 0;
            transform: translateY(14px);
        }
        100% {
            opacity: 1;
            transform: translateY(0);
        }
    }

    @keyframes ticket-card-up {
        0% {
            opacity: 0;
            transform: translateY(22px) scale(0.97);
        }
        100% {
            opacity: 1;
            transform: translateY(0) scale(1);
        }
    }

    @media (prefers-reduced-motion: reduce) {
        .ticket-ripple, .ticket-ring-static, .ticket-badge-pop, .ticket-badge-pulse, .ticket-check-stroke, .ticket-title-reveal, .ticket-sub-reveal, .ticket-card-reveal {
            animation: none !important;
            transform: none !important;
            opacity: 1 !important;
            stroke-dashoffset: 0 !important;
        }
    }
</style>

<div class="relative w-full flex flex-col items-center pb-24 font-sans select-none animate-fade-in">

    <!-- Lime Green Curved Header Banner with Animated Waves -->
    <div class="absolute left-0 top-0 right-0 h-[290px] bg-[#C6F26B] rounded-b-[36px] overflow-hidden">
        <svg width="390" height="290" viewBox="0 0 390 290" aria-hidden="true" class="absolute left-0 top-0 w-full h-full object-cover opacity-85 pointer-events-none">
            <!-- Static decorative rings with breathing effect -->
            <g class="ticket-ring-static">
                <circle cx="195" cy="92" r="84" fill="none" stroke="#B3E650" stroke-width="2"/>
                <circle cx="195" cy="92" r="128" fill="none" stroke="#B3E650" stroke-width="2"/>
                <circle cx="195" cy="92" r="172" fill="none" stroke="#B3E650" stroke-width="2"/>
                <circle cx="195" cy="92" r="216" fill="none" stroke="#B3E650" stroke-width="2"/>
            </g>
            <!-- Dynamic outward expanding ripples -->
            <circle cx="195" cy="92" r="40" fill="none" stroke="#FFFFFF" class="ticket-ripple ticket-ripple-1"/>
            <circle cx="195" cy="92" r="40" fill="none" stroke="#B3E650" class="ticket-ripple ticket-ripple-2"/>
            <circle cx="195" cy="92" r="40" fill="none" stroke="#FFFFFF" class="ticket-ripple ticket-ripple-3"/>
        </svg>
    </div>

    <!-- Top Status Icon & Titles -->
    <div class="relative z-10 flex flex-col items-center pt-8 px-5 box-border w-full text-center">
        <!-- Big Check Icon in Dark Green Circle with Pop & Aura Pulse -->
        <div class="ticket-badge-pop">
            <div class="ticket-badge-pulse w-[76px] h-[76px] rounded-full bg-[#0B2B25] text-[#C6F26B] flex items-center justify-center shadow-[0_0_0_10px_rgba(11,43,37,0.1)]">
                <svg width="38" height="38" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="20 6 9 17 4 12" class="ticket-check-stroke"/>
                </svg>
            </div>
        </div>

        <h1 class="ticket-title-reveal font-space font-bold text-[27px] leading-tight text-[#0B2B25] mt-4">
            @if($isNonWorking)
                {{ match($attendance->status) { 'izin' => 'Status hari ini: Izin', 'sakit' => 'Status hari ini: Sakit', 'alfa' => 'Status hari ini: Alfa', default => 'Status kehadiran tercatat' } }}
            @elseif($attendance && $attendance->checkout_time)
                Presensi hari ini selesai
            @else
                Presensi masuk tercatat
            @endif
        </h1>
        <p class="ticket-sub-reveal text-sm font-medium text-[#1F3B30] mt-1">
            @if($isNonWorking)
                {{ in_array($attendance->status, ['izin', 'sakit'], true) ? "Anda tidak wajib presensi maupun isi jurnal hari ini, {$firstName}." : "Catatan kehadiran hari ke-{$dayNumber} PKL." }}
            @elseif($attendance && $attendance->checkout_time)
                {{ "Terima kasih atas dedikasi Anda hari ini, {$firstName}." }}
            @else
                {{ "Selamat bekerja, {$firstName}. Hari ke-{$dayNumber} PKL." }}
            @endif
        </p>

        <!-- Perforated Ticket Card with Slide-Up Entrance -->
        <div class="ticket-card-reveal relative w-full max-w-[350px] mt-6 bg-white rounded-[28px] shadow-[0_12px_32px_rgba(11,43,37,0.14)] text-left overflow-hidden border border-slate-100">
            <!-- Upper Ticket Section -->
            <div class="p-4.5 flex flex-col gap-3.5">
                <!-- Verified Selfie Row (Single or Dual for Check-in & Check-out) -->
                <div class="flex items-center gap-3">
                    <div class="flex items-center gap-2 shrink-0">
                        <!-- Check-in Photo -->
                        <div class="relative w-14 h-14 rounded-[16px] bg-[#12382F] overflow-hidden flex items-center justify-center border border-slate-200" title="Swafoto Masuk">
                            @if($attendance && $attendance->checkin_photo_path)
                                <img src="{{ $attendance->checkin_photo_url }}" alt="Swafoto Masuk" class="w-full h-full object-cover">
                            @else
                                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#C6F26B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                                    <circle cx="12" cy="7" r="4"/>
                                </svg>
                            @endif
                            <span class="absolute bottom-0 inset-x-0 bg-[#0B2B25]/85 text-[9px] text-[#C6F26B] font-bold text-center leading-tight py-0.5">Masuk</span>
                        </div>

                        @if($attendance && $attendance->checkout_photo_path)
                            <!-- Check-out Photo -->
                            <div class="relative w-14 h-14 rounded-[16px] bg-[#12382F] overflow-hidden flex items-center justify-center border border-slate-200" title="Swafoto Pulang">
                                <img src="{{ $attendance->checkout_photo_url }}" alt="Swafoto Pulang" class="w-full h-full object-cover">
                                <span class="absolute bottom-0 inset-x-0 bg-[#0B2B25]/85 text-[9px] text-[#C6F26B] font-bold text-center leading-tight py-0.5">Pulang</span>
                            </div>
                        @endif
                    </div>

                    <div class="flex-1 min-w-0">
                        <span class="font-extrabold text-[14px] {{ $isAnyFaceFlagged ? 'text-rose-950' : 'text-[#10211D]' }} block leading-tight">
                            {{ $selfieHeaderTitle }}
                        </span>
                        <span class="text-xs {{ $isAnyFaceFlagged ? 'font-bold text-rose-700' : 'font-semibold text-[#4A6158]' }} mt-0.5 block leading-snug">
                            {{ $selfieHeaderSub }}
                        </span>
                    </div>
                    @if($isAnyFaceFlagged)
                        <span class="w-8 h-8 rounded-full bg-rose-100 text-rose-600 border border-rose-200 flex items-center justify-center shrink-0" title="Ditandai untuk tinjauan pembimbing">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 9v4m0 4h.01"/>
                                <circle cx="12" cy="12" r="10"/>
                            </svg>
                        </span>
                    @else
                        <span class="w-7 h-7 rounded-full bg-[#C6F26B] text-[#0B2B25] flex items-center justify-center shrink-0">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="20 6 9 17 4 12"/>
                            </svg>
                        </span>
                    @endif
                </div>

                <div class="h-px bg-[#E6EBE3]"></div>

                <!-- 2x2 Grid -->
                <div class="grid grid-cols-2 gap-y-3.5 gap-x-3">
                    <div>
                        <span class="text-xs text-[#5A6B65] font-semibold block">Waktu masuk</span>
                        @if($hasCheckinTime)
                            <span class="font-space font-bold text-[20px] leading-tight text-[#10211D]">
                                {{ $timeStr }} <span class="text-xs font-bold text-[#5A6B65] font-sans">WIB</span>
                            </span>
                        @else
                            <span class="text-xs font-bold text-slate-400 block pt-1">Tidak diperlukan</span>
                        @endif
                    </div>
                    <div>
                        <span class="text-xs text-[#5A6B65] font-semibold block">Waktu pulang</span>
                        @if($attendance && $attendance->checkout_time)
                            <span class="font-space font-bold text-[20px] leading-tight text-[#0B5E4E]">
                                {{ \Carbon\Carbon::parse($attendance->checkout_time)->format('H.i') }} <span class="text-xs font-bold text-[#5A6B65] font-sans">WIB</span>
                            </span>
                        @else
                            <span class="text-xs font-bold text-slate-400 block pt-1">{{ $isNonWorking ? 'Tidak diperlukan' : 'Belum check-out' }}</span>
                        @endif
                    </div>
                    <div>
                        <span class="text-xs text-[#5A6B65] font-semibold block mb-0.5">Status kehadiran</span>
                        @php
                            $statusPill = match($attendance->status ?? 'hadir') {
                                'terlambat'   => ['label' => 'Terlambat',   'pill' => 'bg-[#FFF1D6] text-[#7A4B00]', 'dot' => 'bg-[#D97706]'],
                                'izin'        => ['label' => 'Izin Resmi',  'pill' => 'bg-sky-50 text-sky-800',       'dot' => 'bg-sky-500'],
                                'sakit'       => ['label' => 'Sakit',       'pill' => 'bg-purple-50 text-purple-800', 'dot' => 'bg-purple-500'],
                                'dinas_luar'  => ['label' => 'Dinas Luar',  'pill' => 'bg-teal-50 text-teal-800',     'dot' => 'bg-teal-500'],
                                'luar_kantor' => ['label' => 'Luar Kantor', 'pill' => 'bg-indigo-50 text-indigo-800', 'dot' => 'bg-indigo-500'],
                                'alfa'        => ['label' => 'Alfa',        'pill' => 'bg-rose-50 text-rose-800',     'dot' => 'bg-rose-500'],
                                default       => ['label' => 'Tepat waktu', 'pill' => 'bg-[#DDF3EC] text-[#0B5E4E]',  'dot' => 'bg-[#0F7A66]'],
                            };
                        @endphp
                        <span class="inline-flex items-center gap-1.5 {{ $statusPill['pill'] }} rounded-full px-2.5 py-0.5 text-xs font-bold">
                            <span class="w-1.5 h-1.5 rounded-full {{ $statusPill['dot'] }}"></span> {{ $statusPill['label'] }}
                        </span>
                    </div>
                    <div>
                        <span class="text-xs text-[#5A6B65] font-semibold block">Lokasi & GPS</span>
                        @if($isNonWorking)
                            <span class="font-bold text-xs text-slate-500 block">Bebas Presensi</span>
                        @elseif($isMock)
                            <span class="font-bold text-xs text-rose-600 block">Mock GPS</span>
                        @elseif($isFieldDuty)
                            <span class="font-bold text-xs text-teal-700 block">Bebas Radius (Tugas Luar)</span>
                        @else
                            <span class="font-bold text-xs text-[#0B5E4E] block">
                                {{ $attendance && $attendance->checkout_time ? ($attendance->is_checkout_within_radius ? 'Valid di Kantor' : 'Luar Radius Pulang') : ($attendance->is_within_radius !== false ? 'Valid di Kantor' : 'Luar Radius') }}
                            </span>
                        @endif
                    </div>
                </div>

                @if($attendance && $attendance->effective_shift_label)
                    @php
                        $shiftVerStatus = $attendance->shift_verification_status;
                        $shiftVerPill = match ($shiftVerStatus) {
                            \App\Models\Attendance::SHIFT_VERIFICATION_PENDING => ['label' => 'Menunggu Konfirmasi', 'cls' => 'bg-amber-50 text-amber-800 border-amber-200'],
                            \App\Models\Attendance::SHIFT_VERIFICATION_VERIFIED => ['label' => 'Terverifikasi', 'cls' => 'bg-emerald-50 text-emerald-800 border-emerald-200'],
                            \App\Models\Attendance::SHIFT_VERIFICATION_CORRECTED => ['label' => 'Dikoreksi Pembimbing', 'cls' => 'bg-sky-50 text-sky-800 border-sky-200'],
                            default => null,
                        };
                    @endphp
                    <div class="mt-0.5 px-3 py-2 rounded-2xl bg-[#F7F9F5] border border-[#E2EAE0] flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-[#5A6B65] block">
                                {{ $attendance->is_flexible_shift ? 'Shift Fleksibel Dipilih' : 'Shift Kerja' }}
                            </span>
                            <span class="text-xs font-extrabold text-[#0B2B25] truncate block">
                                {{ $attendance->effective_shift_label }}
                                @if($attendance->hasShiftSnapshot())
                                    <span class="font-semibold text-[#5A6B65]">
                                        ({{ str_replace(':', '.', substr($attendance->shift_work_hours_snapshot['checkin_late'], 0, 5)) }}–{{ str_replace(':', '.', substr($attendance->shift_work_hours_snapshot['checkout_start'], 0, 5)) }})
                                    </span>
                                @endif
                            </span>
                        </div>
                        @if($shiftVerPill)
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border shrink-0 {{ $shiftVerPill['cls'] }}">
                                {{ $shiftVerPill['label'] }}
                            </span>
                        @endif
                    </div>
                @endif

                @if(!empty($flagNoteItems))
                    <div class="mt-1 p-3 rounded-2xl bg-rose-50 border-2 border-rose-200/90 flex items-start gap-2.5 shadow-2xs">
                        <span class="w-7 h-7 rounded-xl bg-rose-600 text-white flex items-center justify-center shrink-0 mt-0.5 shadow-xs">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                            </svg>
                        </span>
                        <div class="min-w-0 flex-1 space-y-0.5">
                            <span class="text-[10px] font-black uppercase tracking-wider text-rose-600 block">
                                Peringatan Verifikasi
                            </span>
                            @foreach($flagNoteItems as $flagText)
                                <p class="text-[13px] font-extrabold text-rose-950 leading-snug">{{ $flagText }}</p>
                            @endforeach
                            <p class="text-[11px] font-semibold text-rose-800/90 leading-snug pt-0.5">
                                Presensi tetap tercatat, namun ditandai untuk ditinjau Guru Pembimbing &amp; Admin Sekolah.
                            </p>
                        </div>
                    </div>
                @endif

                @if(!empty($regularNoteItems))
                    <div class="mt-1 p-3 rounded-2xl bg-[#F4F8F2] border border-[#D4DFD1] text-[#0B2B25]">
                        <span class="text-[10px] font-extrabold uppercase tracking-wider text-[#3A544B] block mb-0.5">Catatan Presensi</span>
                        <p class="text-[12.5px] font-bold leading-relaxed text-[#0B2B25]">{{ implode(' • ', $regularNoteItems) }}</p>
                    </div>
                @endif
            </div>

            <!-- Perforated Cutouts & Dashed Divider -->
            <div class="relative h-6 flex items-center">
                <span class="absolute -left-3 top-0 w-6 h-6 rounded-full bg-[#F1F4EC]"></span>
                <span class="absolute -right-3 top-0 w-6 h-6 rounded-full bg-[#F1F4EC]"></span>
                <div class="w-full mx-5 border-t-2 border-dashed border-[#D3DBD1]"></div>
            </div>

            <!-- Bottom Ticket Section (ID & Barcode) -->
            <div class="px-4.5 pb-4.5 pt-1 flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <span class="text-[11.5px] text-[#5A6B65] font-semibold block">ID presensi</span>
                    <span class="font-space font-bold text-[15px] tracking-wide text-[#10211D]">{{ $presensiId }}</span>
                </div>
                <!-- Stylized Barcode SVG -->
                <svg width="96" height="32" viewBox="0 0 96 32" role="img" aria-label="Kode batang presensi" class="shrink-0">
                    <g fill="#0B2B25">
                        <rect x="0" y="0" width="3" height="32"/>
                        <rect x="5" y="0" width="2" height="32"/>
                        <rect x="9" y="0" width="4" height="32"/>
                        <rect x="15" y="0" width="1" height="32"/>
                        <rect x="18" y="0" width="3" height="32"/>
                        <rect x="23" y="0" width="5" height="32"/>
                        <rect x="30" y="0" width="2" height="32"/>
                        <rect x="34" y="0" width="4" height="32"/>
                        <rect x="40" y="0" width="1" height="32"/>
                        <rect x="43" y="0" width="3" height="32"/>
                        <rect x="48" y="0" width="2" height="32"/>
                        <rect x="52" y="0" width="5" height="32"/>
                        <rect x="59" y="0" width="1" height="32"/>
                        <rect x="62" y="0" width="3" height="32"/>
                        <rect x="67" y="0" width="4" height="32"/>
                        <rect x="73" y="0" width="2" height="32"/>
                        <rect x="77" y="0" width="5" height="32"/>
                        <rect x="84" y="0" width="1" height="32"/>
                        <rect x="87" y="0" width="3" height="32"/>
                        <rect x="92" y="0" width="4" height="32"/>
                    </g>
                </svg>
            </div>
        </div>

        <!-- Action CTAs -->
        <div class="w-full max-w-[350px] flex flex-col gap-2.5 mt-5">
            @if(!$hasTodayJournal && (!$attendance || $attendance->isPresentForJournal()))
                <a href="{{ route('student.journals') }}" 
                   class="flex items-center justify-between h-[60px] rounded-[30px] bg-[#0B2B25] hover:bg-[#12382F] text-white px-2 pl-6 shadow-[0_8px_20px_rgba(11,43,37,0.25)] active:scale-95 transition-all">
                    <span class="font-bold text-base">Isi Jurnal Hari Ini</span>
                    <span class="w-11 h-11 rounded-full bg-[#C6F26B] text-[#0B2B25] flex items-center justify-center shrink-0">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M5 12h14M12 5l7 7-7 7"/>
                        </svg>
                    </span>
                </a>
            @elseif($isNonWorking)
                <div class="flex items-center justify-between h-[54px] rounded-[27px] bg-slate-100 border border-slate-200 px-4 text-slate-700 shadow-xs">
                    <span class="text-xs font-bold truncate">Tidak wajib mengisi jurnal harian ({{ ucfirst($attendance->status) }})</span>
                </div>
            @else
                <div class="flex items-center justify-between h-[54px] rounded-[27px] bg-[#EAF7EE] border border-[#BDE8C6] px-4 text-[#0F6848] shadow-xs">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <span class="w-7 h-7 rounded-full bg-[#10B981] text-white flex items-center justify-center shrink-0">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="20 6 9 17 4 12"/>
                            </svg>
                        </span>
                        <span class="text-xs font-bold truncate">Jurnal hari ini sudah terisi</span>
                    </div>
                    <a href="{{ route('student.journals') }}" class="text-xs font-bold underline hover:text-[#0B4B34] shrink-0">
                        Lihat Jurnal
                    </a>
                </div>
            @endif

            <a href="{{ route('student.home') }}" 
               class="flex items-center justify-center h-12 rounded-[24px] {{ $hasTodayJournal ? 'bg-[#0B2B25] hover:bg-[#12382F] text-white shadow-xs' : 'text-[#10211D] hover:bg-black/5' }} text-sm font-bold active:scale-95 transition-all">
                Kembali ke Beranda
            </a>
        </div>

        <!-- Shift checkout reminder (hanya jika status hadir/tugas & belum presensi pulang) -->
        @if(!$isNonWorking && (!$attendance || !$attendance->checkout_time))
            <div class="flex items-center gap-2 text-xs text-[#5A6B65] mt-2">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"/>
                    <polyline points="12 6 12 12 16 14"/>
                </svg>
                <span>Pengingat: presensi pulang aktif pukul 16.00 WIB</span>
            </div>
        @endif
    </div>

</div>
