@extends('layouts.app')

@section('page_title', 'Simulator Aplikasi Mobile Siswa')
@section('page_subtitle', 'Lingkungan sandbox interaktif 1:1 untuk menguji seluruh fitur portal siswa secara live')

@section('content')
<div class="w-full space-y-5">

    <!-- Header -->
    <x-page-header
        title="Simulator Live Aplikasi Mobile Siswa"
        subtitle="Uji seluruh fitur nyata portal siswa (Kamera Selfie HUD, Geofencing GPS, Jurnal & CP, Popup Quotes Jurusan, Pesan, Izin/Dinas Luar, Leaderboard) tanpa mengganggu data siswa aktif."
        badge="SANDBOX SIMULATOR 1:1"
    >
        <a href="{{ route('student.home') }}" target="_blank" rel="noopener"
           class="inline-flex items-center px-3.5 py-2 rounded-xl text-xs font-bold bg-white/10 hover:bg-white/20 text-white border border-white/15 transition-colors">
            <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
            </svg>
            <span>Buka Tab Penuh</span>
        </a>

        <form action="{{ route('adminsekolah.student-simulator.destroy') }}" method="POST"
              onsubmit="return confirm('Hapus seluruh akun Siswa Simulator beserta riwayat presensi & jurnal uji cobanya? Akun akan otomatis dibuat kembali bila Anda membuka halaman ini lagi.')">
            @csrf
            @method('DELETE')
            <button type="submit"
                    class="inline-flex items-center px-3.5 py-2 rounded-xl text-xs font-bold bg-rose-500/20 hover:bg-rose-500/30 text-rose-100 border border-rose-300/30 transition-colors cursor-pointer">
                <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                </svg>
                <span>Hapus &amp; Reset Sandbox</span>
            </button>
        </form>
    </x-page-header>

    <!-- Live Status Toast -->
    <div id="sim-feedback-toast"
         class="hidden rounded-2xl px-4 py-3 text-xs font-bold border shadow-xs flex items-center justify-between gap-3 transition-all">
        <div class="flex items-center gap-2.5 min-w-0">
            <span id="sim-feedback-dot" class="w-2.5 h-2.5 rounded-full bg-emerald-500 shrink-0"></span>
            <span id="sim-feedback-text" class="truncate"></span>
        </div>
        <button type="button" aria-label="Tutup notifikasi" onclick="document.getElementById('sim-feedback-toast').classList.add('hidden')"
                class="text-slate-400 hover:text-slate-700 cursor-pointer shrink-0">✕</button>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">

        <!-- ================================================================
             LEFT / CENTER: REALISTIC MOBILE PHONE VIEWPORT (STICKY DESKTOP)
             ================================================================ -->
        <div class="xl:col-span-5 flex flex-col items-center xl:sticky xl:top-5">
            <!-- Viewport Width Switcher -->
            <div class="mb-3 inline-flex items-center gap-1 p-1 rounded-2xl bg-slate-200/80 border border-slate-300/70 text-[11px] font-bold">
                <button type="button" onclick="setSimulatorDeviceWidth(375, this)"
                        class="sim-width-btn px-3 py-1.5 rounded-xl text-slate-600 hover:text-slate-900 cursor-pointer transition-all">
                    375px · Ringkas
                </button>
                <button type="button" onclick="setSimulatorDeviceWidth(396, this)"
                        class="sim-width-btn px-3 py-1.5 rounded-xl bg-[#0B2B25] text-[#C6F26B] shadow-2xs cursor-pointer transition-all">
                    396px · Standar
                </button>
                <button type="button" onclick="setSimulatorDeviceWidth(420, this)"
                        class="sim-width-btn px-3 py-1.5 rounded-xl text-slate-600 hover:text-slate-900 cursor-pointer transition-all">
                    420px · Lebar
                </button>
            </div>

            <!-- Hardware Phone Bezel -->
            <div id="sim-phone-shell"
                 style="width: 396px; max-width: 100%;"
                 class="relative rounded-[44px] bg-[#0B1916] p-[11px] shadow-[0_28px_70px_rgba(11,43,37,0.32)] border-[3px] border-[#223B35] transition-all duration-300">

                <!-- Top Hardware Notch & Simulator Browser Controls -->
                <div class="rounded-t-[33px] bg-[#071613] text-white px-3.5 pt-2.5 pb-2 border-b border-white/10">
                    <!-- Dynamic Island Pill -->
                    <div class="w-24 h-4 rounded-full bg-black mx-auto mb-2 flex items-center justify-end pr-2.5">
                        <span class="w-2 h-2 rounded-full bg-[#183932] ring-1 ring-emerald-400/40"></span>
                    </div>

                    <!-- Mini Toolbar (Back, URL Bar, Reload, Home) -->
                    <div class="flex items-center gap-1.5">
                        <button type="button" onclick="simHistoryBack()" title="Kembali"
                                class="w-7 h-7 rounded-full bg-white/10 hover:bg-white/20 text-white flex items-center justify-center cursor-pointer shrink-0">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
                            </svg>
                        </button>

                        <button type="button" onclick="navigateSimulator('{{ route('student.home') }}')" title="Ke Beranda Siswa"
                                class="w-7 h-7 rounded-full bg-white/10 hover:bg-white/20 text-[#C6F26B] flex items-center justify-center cursor-pointer shrink-0">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.3" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5L12 3l9 7.5V20a1 1 0 01-1 1h-5v-6H9v6H4a1 1 0 01-1-1v-9.5z"/>
                            </svg>
                        </button>

                        <div class="flex-1 min-w-0 h-7 rounded-full bg-white/[0.08] border border-white/10 px-2.5 flex items-center gap-1.5">
                            <span class="w-1.5 h-1.5 rounded-full bg-[#C6F26B] shrink-0"></span>
                            <span id="sim-address-bar" class="text-[10.5px] font-mono text-[#B7CEC5] truncate">
                                /siswa/beranda
                            </span>
                        </div>

                        <button type="button" onclick="reloadSimulatorFrame()" title="Muat Ulang Layar Siswa"
                                class="w-7 h-7 rounded-full bg-white/10 hover:bg-white/20 text-white flex items-center justify-center cursor-pointer shrink-0">
                            <svg id="sim-reload-icon" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.3" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 11-2.64-6.36M21 3v6h-6"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <!-- Live Student App Iframe -->
                <div class="relative w-full h-[740px] bg-[#F5F7F2] rounded-b-[33px] overflow-hidden">
                    <iframe id="student-simulator-frame"
                            src="{{ $initialFrameUrl }}"
                            allow="camera; geolocation; microphone"
                            title="Layar Aplikasi Mobile Siswa VokaTrack"
                            class="w-full h-full border-0 bg-[#F5F7F2]"></iframe>
                </div>
            </div>

            <p class="text-[11px] text-slate-500 mt-2.5 text-center max-w-[360px]">
                Layar di atas merender portal asli <code>/siswa/*</code> secara <em>live</em> menggunakan akun terisolasi <strong>{{ $sandboxUser->name }} ({{ $sandboxStudent->nis }})</strong>. Sesi Admin Anda tetap aman.
            </p>
        </div>

        <!-- ================================================================
             RIGHT: SIMULATOR CONTROL & SCENARIO PANEL
             ================================================================ -->
        <div class="xl:col-span-7 space-y-5">

            <!-- 1. Ringkasan Status Sandbox & Lompat Menu Cepat -->
            <x-card
                title="1. Navigasi Layar & Identitas Siswa Sandbox"
                subtitle="Pindah halaman portal siswa atau ganti jurusan untuk menguji Capaian Pembelajaran (CP), pengumuman jurusan, dan kumpulan quotes."
            >
                <div class="space-y-4">
                    <!-- Active Sandbox Identity Strip -->
                    <div class="p-3.5 rounded-2xl bg-[#0B2B25] text-white flex flex-wrap items-center justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-10 h-10 rounded-2xl bg-[#C6F26B] text-[#0B2B25] font-space font-bold text-base flex items-center justify-center shrink-0">
                                S
                            </div>
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="text-xs sm:text-sm font-extrabold truncate">{{ $sandboxUser->name }}</span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-[#C6F26B]/20 text-[#C6F26B]">
                                        {{ $sandboxStudent->nis }}
                                    </span>
                                </div>
                                <p id="sim-active-major-label" class="text-[11px] text-[#B7CEC5] truncate mt-0.5">
                                    Jurusan: {{ $activeMajor->code }} — {{ $activeMajor->name }}
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center gap-1.5 text-[10.5px] font-bold">
                            <span id="sim-pill-checkin"
                                  class="px-2.5 py-1 rounded-full {{ $todayAttendance && $todayAttendance->checkin_time ? 'bg-emerald-400/20 text-[#C6F26B]' : 'bg-white/10 text-white/70' }}">
                                {{ $todayAttendance && $todayAttendance->checkin_time ? 'Masuk ✓' : 'Belum Masuk' }}
                            </span>
                            <span id="sim-pill-journal"
                                  class="px-2.5 py-1 rounded-full {{ $todayJournal ? 'bg-emerald-400/20 text-[#C6F26B]' : 'bg-amber-400/20 text-amber-200' }}">
                                {{ $todayJournal ? 'Jurnal ✓' : 'Jurnal Kosong' }}
                            </span>
                            <span id="sim-pill-checkout"
                                  class="px-2.5 py-1 rounded-full {{ $todayAttendance && $todayAttendance->checkout_time ? 'bg-emerald-400/20 text-[#C6F26B]' : 'bg-white/10 text-white/70' }}">
                                {{ $todayAttendance && $todayAttendance->checkout_time ? 'Pulang ✓' : 'Belum Pulang' }}
                            </span>
                        </div>
                    </div>

                    <!-- Switch Major Dropdown -->
                    <div>
                        <label for="sim-major-select" class="block text-xs font-bold text-slate-700 mb-1.5">
                            Pilih Jurusan Siswa Simulator (Otomatis Mengganti Quotes, Kelas, &amp; CP Jurnal)
                        </label>
                        <select id="sim-major-select"
                                onchange="updateSimulatorConfig({ action: 'switch_major', major_id: this.value })"
                                class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-700 font-bold text-slate-900 cursor-pointer">
                            @foreach($majors as $m)
                                <option value="{{ $m->id }}" {{ (int) $activeMajor->id === (int) $m->id ? 'selected' : '' }}>
                                    {{ $m->code }} — {{ $m->name }}{{ strtoupper($m->code) === 'DPIB' ? ' (Quotes Fallback Umum)' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Quick Jump Screen Pills -->
                    <div>
                        <span class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-2">
                            Buka Cepat Halaman di Layar HP
                        </span>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                            <button type="button" onclick="navigateSimulator('{{ route('student.home') }}')"
                                    class="px-3 py-2 rounded-xl bg-slate-50 hover:bg-[#EAF5DE] border border-slate-200 hover:border-[#0B2B25]/30 text-xs font-bold text-slate-800 text-left transition-all cursor-pointer">
                                Beranda &amp; Peta
                            </button>
                            <button type="button" onclick="navigateSimulator('{{ route('student.attendance') }}')"
                                    class="px-3 py-2 rounded-xl bg-slate-50 hover:bg-[#EAF5DE] border border-slate-200 hover:border-[#0B2B25]/30 text-xs font-bold text-slate-800 text-left transition-all cursor-pointer">
                                Kamera / Tiket
                            </button>
                            <button type="button" onclick="navigateSimulator('{{ route('student.attendance', ['mode' => 'checkout']) }}')"
                                    class="px-3 py-2 rounded-xl bg-slate-50 hover:bg-[#EAF5DE] border border-slate-200 hover:border-[#0B2B25]/30 text-xs font-bold text-slate-800 text-left transition-all cursor-pointer">
                                Kamera Pulang
                            </button>
                            <button type="button" onclick="navigateSimulator('{{ route('student.journals') }}')"
                                    class="px-3 py-2 rounded-xl bg-slate-50 hover:bg-[#EAF5DE] border border-slate-200 hover:border-[#0B2B25]/30 text-xs font-bold text-slate-800 text-left transition-all cursor-pointer">
                                Jurnal Harian
                            </button>
                            <button type="button" onclick="navigateSimulator('{{ route('student.messages') }}')"
                                    class="px-3 py-2 rounded-xl bg-slate-50 hover:bg-[#EAF5DE] border border-slate-200 hover:border-[#0B2B25]/30 text-xs font-bold text-slate-800 text-left transition-all cursor-pointer">
                                Pesan Pembimbing
                            </button>
                            <button type="button" onclick="navigateSimulator('{{ route('student.leaderboard') }}')"
                                    class="px-3 py-2 rounded-xl bg-slate-50 hover:bg-[#EAF5DE] border border-slate-200 hover:border-[#0B2B25]/30 text-xs font-bold text-slate-800 text-left transition-all cursor-pointer">
                                Leaderboard
                            </button>
                            <button type="button" onclick="navigateSimulator('{{ route('student.announcements') }}')"
                                    class="px-3 py-2 rounded-xl bg-slate-50 hover:bg-[#EAF5DE] border border-slate-200 hover:border-[#0B2B25]/30 text-xs font-bold text-slate-800 text-left transition-all cursor-pointer">
                                Pengumuman
                            </button>
                            <button type="button" onclick="navigateSimulator('{{ route('student.profile') }}')"
                                    class="px-3 py-2 rounded-xl bg-slate-50 hover:bg-[#EAF5DE] border border-slate-200 hover:border-[#0B2B25]/30 text-xs font-bold text-slate-800 text-left transition-all cursor-pointer">
                                Profil &amp; Kartu
                            </button>
                        </div>
                    </div>
                </div>
            </x-card>

            <!-- 2. Uji Instan 5 Popup Quotes Jurusan -->
            <x-card
                title="2. Uji Cepat Popup Quotes di Layar HP (5 Kondisi)"
                subtitle="Klik salah satu tombol di bawah untuk langsung memunculkan popup quotes sesuai jurusan yang dipilih tanpa harus foto selfie dulu."
            >
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <button type="button" onclick="triggerPhoneQuotePreview('checkin')"
                            class="p-3 rounded-2xl bg-[#F5F9F1] hover:bg-[#EAF5DE] border border-[#CFE0C5] text-left transition-all cursor-pointer group">
                        <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-[#0B2B25] text-[#C6F26B]">
                            1 · Absen Masuk
                        </span>
                        <span class="block text-xs font-extrabold text-slate-900 mt-1.5 group-hover:text-[#0B2B25]">
                            Popup Masuk Tepat Waktu
                        </span>
                        <span class="block text-[11px] text-slate-500 mt-0.5">
                            50 quotes semangat receh khas jurusan
                        </span>
                    </button>

                    <button type="button" onclick="triggerPhoneQuotePreview('checkin_late')"
                            class="p-3 rounded-2xl bg-[#FFFDF6] hover:bg-[#FFF6DF] border border-[#F3D28B] text-left transition-all cursor-pointer group">
                        <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-[#FFD27D] text-[#4A2800]">
                            2 · Masuk Terlambat
                        </span>
                        <span class="block text-xs font-extrabold text-slate-900 mt-1.5">
                            Popup Sarkas Sopan (Telat)
                        </span>
                        <span class="block text-[11px] text-slate-500 mt-0.5">
                            50 sindiran halus tapi tetap ramah &amp; lucu
                        </span>
                    </button>

                    <button type="button" onclick="triggerPhoneQuotePreview('pre_checkout')"
                            class="p-3 rounded-2xl bg-[#FFFDF6] hover:bg-[#FFF6DF] border border-[#F3D28B] text-left transition-all cursor-pointer group">
                        <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-500 text-amber-950">
                            3 · Cegatan Pra-Pulang
                        </span>
                        <span class="block text-xs font-extrabold text-slate-900 mt-1.5">
                            Popup Pilihan Sebelum Pulang
                        </span>
                        <span class="block text-[11px] text-slate-500 mt-0.5">
                            Pilihan &ldquo;Isi Jurnal Dulu&rdquo; vs &ldquo;Tetap Pulang&rdquo;
                        </span>
                    </button>

                    <button type="button" onclick="triggerPhoneQuotePreview('checkout_missing_journal')"
                            class="p-3 rounded-2xl bg-slate-50 hover:bg-slate-100 border border-slate-200 text-left transition-all cursor-pointer group">
                        <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-slate-800 text-white">
                            4 · Pasca Pulang
                        </span>
                        <span class="block text-xs font-extrabold text-slate-900 mt-1.5">
                            Popup Pulang (Jurnal Belum Diisi)
                        </span>
                        <span class="block text-[11px] text-slate-500 mt-0.5">
                            Quote pulang + kartu pengingat isi jurnal
                        </span>
                    </button>

                    <button type="button" onclick="triggerPhoneQuotePreview('all_complete')"
                            class="sm:col-span-2 p-3 rounded-2xl bg-[#EAF7EE] hover:bg-[#DCF2E3] border border-[#BDE8C6] text-left transition-all cursor-pointer flex items-center justify-between gap-3">
                        <div>
                            <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-[#10B981] text-white">
                                5 · Selebrasi Komplit 100%
                            </span>
                            <span class="block text-xs font-extrabold text-[#0B2B25] mt-1">
                                Popup Tuntas Semua (Masuk ✓ · Jurnal ✓ · Pulang ✓)
                            </span>
                            <span class="block text-[11px] text-[#355A48] mt-0.5">
                                Muncul otomatis saat siswa presensi pulang dalam kondisi jurnal hari itu sudah terisi
                            </span>
                        </div>
                        <span class="w-9 h-9 rounded-full bg-[#0B2B25] text-[#C6F26B] flex items-center justify-center shrink-0 font-bold">
                            ★
                        </span>
                    </button>
                </div>
            </x-card>

            <!-- 3. Lompat Cepat Kondisi Harian (End-to-End Workflow Testing) -->
            <x-card
                title="3. Lompat Cepat Kondisi Harian (1-Click State)"
                subtitle="Atur kondisi presensi & jurnal hari ini dalam satu klik untuk menguji alur nyata di layar HP dari awal sampai akhir."
            >
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <button type="button"
                            onclick="updateSimulatorConfig({ action: 'quick_state', quick_state: 'reset_today' }, '{{ route('student.home') }}')"
                            class="p-3 rounded-2xl bg-rose-50/70 hover:bg-rose-100/70 border border-rose-200 text-left transition-all cursor-pointer">
                        <span class="block text-xs font-extrabold text-rose-900">Reset Hari Ini (Belum Absen)</span>
                        <span class="block text-[11px] text-rose-700 mt-0.5">Kosongkan absen &amp; jurnal hari ini untuk tes kamera masuk dari awal.</span>
                    </button>

                    <button type="button"
                            onclick="updateSimulatorConfig({ action: 'quick_state', quick_state: 'checked_in_no_journal' }, '{{ route('student.home') }}')"
                            class="p-3 rounded-2xl bg-amber-50/70 hover:bg-amber-100/70 border border-amber-200 text-left transition-all cursor-pointer">
                        <span class="block text-xs font-extrabold text-amber-950">Set Sudah Masuk · Jurnal Kosong</span>
                        <span class="block text-[11px] text-amber-800 mt-0.5">Siap klik tombol &ldquo;Presensi Pulang&rdquo; di HP untuk tes cegatan jurnal!</span>
                    </button>

                    <button type="button"
                            onclick="updateSimulatorConfig({ action: 'quick_state', quick_state: 'checked_in_with_journal' }, '{{ route('student.home') }}')"
                            class="p-3 rounded-2xl bg-emerald-50/70 hover:bg-emerald-100/70 border border-emerald-200 text-left transition-all cursor-pointer">
                        <span class="block text-xs font-extrabold text-emerald-950">Set Sudah Masuk + Jurnal Terisi</span>
                        <span class="block text-[11px] text-emerald-800 mt-0.5">Siap tes kamera Presensi Pulang langsung tanpa cegatan → Komplit 100%!</span>
                    </button>

                    <button type="button"
                            onclick="updateSimulatorConfig({ action: 'quick_state', quick_state: 'completed_all' }, '{{ route('student.attendance') }}')"
                            class="p-3 rounded-2xl bg-slate-50 hover:bg-slate-100 border border-slate-200 text-left transition-all cursor-pointer">
                        <span class="block text-xs font-extrabold text-slate-900">Set Hari Ini Selesai Komplit</span>
                        <span class="block text-[11px] text-slate-600 mt-0.5">Langsung tampilkan layar Tiket Bukti Presensi Masuk &amp; Pulang.</span>
                    </button>
                </div>
            </x-card>

            <!-- 4. Simulasi Jam Kerja & Geofencing GPS -->
            <x-card
                title="4. Simulasi Jam Kerja & Geofencing GPS Sandbox"
                subtitle="Ubah aturan jam kerja dan radius GPS khusus pada DU/DI Sandbox tanpa mengubah aturan sekolah asli."
            >
                <div class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-2">Mode Jam Kerja DU/DI Sandbox</label>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2" id="sim-time-preset-group">
                            @php
                                $presetOptions = [
                                    'ontime' => ['Bebas Uji 24 Jam (Tepat Waktu)', 'Kapan pun absen masuk tercatat Hadir & jam pulang langsung buka'],
                                    'late' => ['Simulasi Masuk Terlambat', 'Absen masuk tercatat Terlambat (memicu popup quotes sarkas sopan)'],
                                    'checkout_closed' => ['Jam Kerja Berlangsung', 'Tombol presensi pulang dikunci untuk uji tampilan belum jam pulang'],
                                    'school_hours' => ['Ikuti Jam Resmi Sekolah', 'Gunakan batas jam masuk, telat, alfa, & pulang asli sekolah'],
                                ];
                            @endphp
                            @foreach($presetOptions as $pKey => [$pTitle, $pDesc])
                                <button type="button"
                                        data-preset-btn="{{ $pKey }}"
                                        onclick="updateSimulatorConfig({ action: 'time_preset', time_preset: '{{ $pKey }}' })"
                                        class="p-3 rounded-2xl border text-left transition-all cursor-pointer {{ $timePreset === $pKey ? 'bg-[#0B2B25] text-white border-[#0B2B25] shadow-xs' : 'bg-slate-50 hover:bg-slate-100 text-slate-800 border-slate-200' }}">
                                    <span class="block text-xs font-extrabold {{ $timePreset === $pKey ? 'text-[#C6F26B]' : 'text-slate-900' }}">{{ $pTitle }}</span>
                                    <span class="block text-[11px] mt-0.5 {{ $timePreset === $pKey ? 'text-[#B7CEC5]' : 'text-slate-500' }}">{{ $pDesc }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>

                    <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/90 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div>
                            <span class="text-xs font-extrabold text-slate-900 block">Validasi Radius Geofencing GPS pada Sandbox</span>
                            <span id="sim-gps-desc" class="text-[11px] text-slate-600 block mt-0.5">
                                {{ $sandboxCompany->gps_enabled ? 'AKTIF: Siswa simulator wajib berada dalam radius ' . $sandboxCompany->radius_meters . ' m dari titik DU/DI Sandbox.' : 'NONAKTIF (Bebas Radius): Anda dapat menguji presensi kamera dari mana saja.' }}
                            </span>
                        </div>

                        <div class="flex items-center gap-2 shrink-0">
                            <button type="button" onclick="pinSandboxToMyGps()"
                                    class="px-3 py-2 rounded-xl text-[11px] font-bold bg-white hover:bg-emerald-50 text-emerald-800 border border-emerald-200 transition-colors cursor-pointer">
                                Set Titik ke GPS Saya
                            </button>
                            <button type="button" id="sim-gps-toggle-btn"
                                    data-gps-enabled="{{ $sandboxCompany->gps_enabled ? '1' : '0' }}"
                                    onclick="toggleSandboxGps()"
                                    class="px-3.5 py-2 rounded-xl text-[11px] font-extrabold transition-colors cursor-pointer {{ $sandboxCompany->gps_enabled ? 'bg-amber-600 hover:bg-amber-700 text-white' : 'bg-[#0B2B25] hover:bg-[#12382F] text-[#C6F26B]' }}">
                                {{ $sandboxCompany->gps_enabled ? 'Matikan GPS' : 'Aktifkan GPS' }}
                            </button>
                        </div>
                    </div>
                </div>
            </x-card>

        </div>
    </div>
</div>

@push('scripts')
<script>
    const SIM_CONFIGURE_URL = @json(route('adminsekolah.student-simulator.configure'));
    const SIM_CSRF = @json(csrf_token());
    const SIM_HOME_URL = @json(route('student.home'));
    let simPreviewQuotes = @json($previewQuotes);
    let pendingPhoneQuoteKey = null;

    const simFrame = document.getElementById('student-simulator-frame');

    function showSimToast(message, isError = false) {
        const box = document.getElementById('sim-feedback-toast');
        const dot = document.getElementById('sim-feedback-dot');
        const txt = document.getElementById('sim-feedback-text');
        if (!box || !txt) return;

        box.className = isError
            ? 'rounded-2xl px-4 py-3 text-xs font-bold border shadow-xs flex items-center justify-between gap-3 bg-rose-50 border-rose-200 text-rose-900'
            : 'rounded-2xl px-4 py-3 text-xs font-bold border shadow-xs flex items-center justify-between gap-3 bg-emerald-50 border-emerald-200 text-emerald-950';
        if (dot) {
            dot.className = isError ? 'w-2.5 h-2.5 rounded-full bg-rose-500 shrink-0' : 'w-2.5 h-2.5 rounded-full bg-emerald-500 shrink-0';
        }
        txt.textContent = message;
        box.classList.remove('hidden');
    }

    function syncAddressBar() {
        const bar = document.getElementById('sim-address-bar');
        if (!bar || !simFrame) return;
        try {
            const loc = simFrame.contentWindow.location;
            bar.textContent = (loc.pathname || '/siswa/beranda') + (loc.search || '');
        } catch (_) {}
    }

    if (simFrame) {
        simFrame.addEventListener('load', function () {
            syncAddressBar();
            const icon = document.getElementById('sim-reload-icon');
            if (icon) icon.classList.remove('animate-spin');

            if (pendingPhoneQuoteKey) {
                const key = pendingPhoneQuoteKey;
                pendingPhoneQuoteKey = null;
                setTimeout(() => triggerPhoneQuotePreview(key, false), 180);
            }
        });
    }

    window.setSimulatorDeviceWidth = function (px, btn) {
        const shell = document.getElementById('sim-phone-shell');
        if (shell) {
            shell.style.width = px + 'px';
        }
        document.querySelectorAll('.sim-width-btn').forEach((el) => {
            el.className = 'sim-width-btn px-3 py-1.5 rounded-xl text-slate-600 hover:text-slate-900 cursor-pointer transition-all';
        });
        if (btn) {
            btn.className = 'sim-width-btn px-3 py-1.5 rounded-xl bg-[#0B2B25] text-[#C6F26B] shadow-2xs cursor-pointer transition-all';
        }
    };

    window.navigateSimulator = function (url) {
        if (!simFrame) return;
        const icon = document.getElementById('sim-reload-icon');
        if (icon) icon.classList.add('animate-spin');
        simFrame.src = url;
    };

    window.reloadSimulatorFrame = function () {
        if (!simFrame) return;
        const icon = document.getElementById('sim-reload-icon');
        if (icon) icon.classList.add('animate-spin');
        try {
            simFrame.contentWindow.location.reload();
        } catch (_) {
            simFrame.src = simFrame.src;
        }
    };

    window.simHistoryBack = function () {
        if (!simFrame) return;
        try {
            simFrame.contentWindow.history.back();
        } catch (_) {}
    };

    window.triggerPhoneQuotePreview = function (scenarioKey, allowNavigateFallback = true) {
        const payload = simPreviewQuotes ? simPreviewQuotes[scenarioKey] : null;
        if (!payload || !payload.quote) {
            showSimToast('Payload pratinjau quote belum tersedia untuk skenario ini.', true);
            return;
        }

        try {
            const win = simFrame?.contentWindow;
            if (win && typeof win.openAttendanceQuotePopup === 'function') {
                win.openAttendanceQuotePopup(payload);
                return;
            }
        } catch (_) {}

        if (allowNavigateFallback) {
            pendingPhoneQuoteKey = scenarioKey;
            navigateSimulator(SIM_HOME_URL);
        }
    };

    function refreshSimulatorBadges(data) {
        if (data.major) {
            const lbl = document.getElementById('sim-active-major-label');
            if (lbl) lbl.textContent = `Jurusan: ${data.major.code} — ${data.major.name}`;
        }

        if (data.preview_quotes) {
            simPreviewQuotes = data.preview_quotes;
        }

        if (data.today_state) {
            const st = data.today_state;
            const pIn = document.getElementById('sim-pill-checkin');
            const pJr = document.getElementById('sim-pill-journal');
            const pOut = document.getElementById('sim-pill-checkout');

            if (pIn) {
                pIn.textContent = st.has_checkin ? (st.checkin_status === 'terlambat' ? 'Masuk (Telat)' : 'Masuk ✓') : 'Belum Masuk';
                pIn.className = 'px-2.5 py-1 rounded-full ' + (st.has_checkin ? 'bg-emerald-400/20 text-[#C6F26B]' : 'bg-white/10 text-white/70');
            }
            if (pJr) {
                pJr.textContent = st.has_journal ? 'Jurnal ✓' : 'Jurnal Kosong';
                pJr.className = 'px-2.5 py-1 rounded-full ' + (st.has_journal ? 'bg-emerald-400/20 text-[#C6F26B]' : 'bg-amber-400/20 text-amber-200');
            }
            if (pOut) {
                pOut.textContent = st.has_checkout ? 'Pulang ✓' : 'Belum Pulang';
                pOut.className = 'px-2.5 py-1 rounded-full ' + (st.has_checkout ? 'bg-emerald-400/20 text-[#C6F26B]' : 'bg-white/10 text-white/70');
            }
        }

        if (data.time_preset) {
            document.querySelectorAll('[data-preset-btn]').forEach((btn) => {
                const active = btn.getAttribute('data-preset-btn') === data.time_preset;
                btn.className = 'p-3 rounded-2xl border text-left transition-all cursor-pointer ' + (
                    active
                        ? 'bg-[#0B2B25] text-white border-[#0B2B25] shadow-xs'
                        : 'bg-slate-50 hover:bg-slate-100 text-slate-800 border-slate-200'
                );
                const spans = btn.querySelectorAll('span');
                if (spans[0]) spans[0].className = 'block text-xs font-extrabold ' + (active ? 'text-[#C6F26B]' : 'text-slate-900');
                if (spans[1]) spans[1].className = 'block text-[11px] mt-0.5 ' + (active ? 'text-[#B7CEC5]' : 'text-slate-500');
            });
        }

        if (typeof data.gps_enabled === 'boolean') {
            const btn = document.getElementById('sim-gps-toggle-btn');
            const desc = document.getElementById('sim-gps-desc');
            const radius = data.company_coords?.radius_meters || 150;
            if (btn) {
                btn.setAttribute('data-gps-enabled', data.gps_enabled ? '1' : '0');
                btn.textContent = data.gps_enabled ? 'Matikan GPS' : 'Aktifkan GPS';
                btn.className = 'px-3.5 py-2 rounded-xl text-[11px] font-extrabold transition-colors cursor-pointer ' + (
                    data.gps_enabled
                        ? 'bg-amber-600 hover:bg-amber-700 text-white'
                        : 'bg-[#0B2B25] hover:bg-[#12382F] text-[#C6F26B]'
                );
            }
            if (desc) {
                desc.textContent = data.gps_enabled
                    ? `AKTIF: Siswa simulator wajib berada dalam radius ${radius} m dari titik DU/DI Sandbox.`
                    : 'NONAKTIF (Bebas Radius): Anda dapat menguji presensi kamera dari mana saja.';
            }
        }
    }

    window.updateSimulatorConfig = async function (payload, targetFrameUrl = null) {
        try {
            const res = await fetch(SIM_CONFIGURE_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': SIM_CSRF,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(payload),
                credentials: 'same-origin',
            });

            const data = await res.json();
            if (!res.ok || !data.success) {
                showSimToast(data.message || 'Gagal memperbarui konfigurasi simulator.', true);
                return;
            }

            refreshSimulatorBadges(data);
            showSimToast(data.message || 'Konfigurasi simulator diperbarui.');

            if (targetFrameUrl) {
                navigateSimulator(targetFrameUrl);
            } else {
                reloadSimulatorFrame();
            }
        } catch (err) {
            showSimToast('Terjadi kendala jaringan saat menghubungi server simulator.', true);
        }
    };

    window.toggleSandboxGps = function () {
        const btn = document.getElementById('sim-gps-toggle-btn');
        const currentlyOn = btn?.getAttribute('data-gps-enabled') === '1';
        updateSimulatorConfig({
            action: 'geofence',
            gps_enabled: !currentlyOn,
        });
    };

    window.pinSandboxToMyGps = function () {
        if (!navigator.geolocation) {
            showSimToast('Peramban Anda tidak mendukung fitur Geolocation.', true);
            return;
        }
        showSimToast('Mengambil titik koordinat GPS perangkat Anda...');
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                updateSimulatorConfig({
                    action: 'geofence',
                    gps_enabled: true,
                    latitude: pos.coords.latitude,
                    longitude: pos.coords.longitude,
                    radius_meters: 150,
                });
            },
            () => {
                showSimToast('Gagal membaca lokasi perangkat. Pastikan izin Lokasi diizinkan pada browser.', true);
            },
            { enableHighAccuracy: true, timeout: 12000 }
        );
    };
</script>
@endpush
@endsection
