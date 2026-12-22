@extends('layouts.app')

@section('page_title', 'Konfigurasi Sekolah & Aturan PKL')
@section('page_subtitle', 'Pengaturan jam kerja presensi, toleransi jurnal, bobot penilaian, dan kop surat resmi')

@section('content')
<div class="w-full space-y-6">

    <!-- Enterprise Hero Banner -->
    <x-page-header 
        title="Konfigurasi Sekolah & Aturan Operasional PKL" 
        subtitle="Kelola jam kerja harian, batas toleransi presensi, bobot penilaian akhir, kop dinas resmi, dan gelombang periode PKL."
        badge="MANAJEMEN SEKOLAH"
    >
        <x-button type="button" variant="secondary" size="sm" onclick="openAddPeriodModal()">
            <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
            <span>+ Periode Baru</span>
        </x-button>
        <x-button type="button" variant="primary" size="sm" onclick="document.getElementById('form-settings').submit()">
            <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
            <span>Simpan Semua Perubahan</span>
        </x-button>
    </x-page-header>

    <!-- Top KPI Rule Summary -->
    <div class="admin-kpi-grid grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4">
        <x-stat-card 
            title="Jam Masuk & Toleransi" 
            :value="substr($settings['checkin_start'] ?? '06:00', 0, 5) . ' – ' . substr($settings['checkin_late'] ?? '08:00', 0, 5)" 
            :subtitle="'Alfa setelah ' . substr($settings['checkin_alfa'] ?? '11:00', 0, 5) . ' WIB'"
            color="indigo"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card 
            title="Jam Pulang Efektif" 
            :value="substr($settings['checkout_start'] ?? '16:00', 0, 5) . ' WIB'" 
            subtitle="Waktu minimal kepulangan siswa"
            color="emerald"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card 
            title="Bobot Penilaian Akhir" 
            :value="($settings['weight_dudi'] ?? 60) . '% : ' . ($settings['weight_guru'] ?? 40) . '%'" 
            subtitle="DU/DI Industri vs Sekolah Guru"
            color="blue"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card 
            title="Periode PKL Aktif" 
            :value="$periods->count() . ' Gelombang'" 
            :subtitle="$periods->firstWhere('is_active', true)?->name ?? 'Belum ada periode aktif'"
            color="amber"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
            </x-slot:icon>
        </x-stat-card>
    </div>

    <!-- Mobile Section Tabs (Minim Scroll on Mobile & Tablet) -->
    <div class="admin-mobile-flex items-center gap-1.5 overflow-x-auto no-scrollbar p-1 rounded-2xl bg-slate-200/70 border border-slate-200">
        <button type="button" data-settings-tab="kop" onclick="switchSettingsMobileTab('kop')"
                class="settings-m-tab shrink-0 flex-1 py-2 px-3 rounded-xl text-[11px] font-extrabold bg-[#0B2B25] text-[#C6F26B] shadow-xs cursor-pointer">
            Profil &amp; Kop
        </button>
        <button type="button" data-settings-tab="tema" onclick="switchSettingsMobileTab('tema')"
                class="settings-m-tab shrink-0 flex-1 py-2 px-3 rounded-xl text-[11px] font-bold text-slate-600 cursor-pointer">
            Tema
        </button>
        <button type="button" data-settings-tab="jam" onclick="switchSettingsMobileTab('jam')"
                class="settings-m-tab shrink-0 flex-1 py-2 px-3 rounded-xl text-[11px] font-bold text-slate-600 cursor-pointer">
            Jam &amp; Bobot
        </button>
        <button type="button" data-settings-tab="periode" onclick="switchSettingsMobileTab('periode')"
                class="settings-m-tab shrink-0 flex-1 py-2 px-3 rounded-xl text-[11px] font-bold text-slate-600 cursor-pointer">
            Periode ({{ $periods->count() }})
        </button>
        <button type="button" data-settings-tab="simulasi" onclick="switchSettingsMobileTab('simulasi')"
                class="settings-m-tab shrink-0 flex-1 py-2 px-3 rounded-xl text-[11px] font-bold text-slate-600 cursor-pointer">
            Simulasi
        </button>
        <button type="button" data-settings-tab="wajah" onclick="switchSettingsMobileTab('wajah')"
                class="settings-m-tab shrink-0 flex-1 py-2 px-3 rounded-xl text-[11px] font-bold text-slate-600 cursor-pointer">
            AI Wajah
        </button>
    </div>

    <!-- Main Configuration Form -->
    <form id="form-settings" action="{{ route('adminsekolah.settings.update') }}" method="POST" enctype="multipart/form-data" class="space-y-6">
        @csrf

        <div class="admin-preview-stack grid grid-cols-1 lg:grid-cols-12 gap-5 sm:gap-6">

            <!-- Left Column: School Identity & Official Letterhead (Kop) -->
            <div id="settings-sec-kop" class="lg:col-span-7 space-y-6">
                <!-- 1. Identitas Sekolah & Kop Surat -->
                <x-card 
                    title="1. Identitas Lembaga & Kop Surat Resmi (PDF)" 
                    subtitle="Informasi ini dicetak pada sertifikat resmi, rekap presensi, dan lembar laporan evaluasi PKL."
                >
                    <div class="space-y-4">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1.5">Nama Resmi Satuan Pendidikan</label>
                                <input type="text" name="school_name" value="{{ old('school_name', $school->name) }}" required 
                                       class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 transition-all font-semibold text-slate-900">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1.5">Nomor Telepon / Kontak Resmi</label>
                                <input type="text" name="school_phone" value="{{ old('school_phone', $school->phone) }}" required 
                                       class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 transition-all font-semibold text-slate-900">
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1.5">Alamat Lengkap Satuan Pendidikan</label>
                            <textarea name="school_address" rows="2" required 
                                      class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 transition-all text-slate-900 leading-relaxed">{{ old('school_address', $school->address) }}</textarea>
                        </div>

                        <!-- Logo Resmi Sekolah -->
                        <div class="p-4 rounded-2xl bg-slate-50/70 border border-slate-200/80 space-y-3">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <svg class="w-4 h-4 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                    <span class="text-xs font-bold text-slate-800">Logo Resmi Sekolah (Kop Surat PDF)</span>
                                </div>
                                <span class="text-[10px] text-slate-500 font-medium">PNG, JPG, WEBP (Maks. 2MB)</span>
                            </div>

                            <div class="flex flex-col sm:flex-row items-start sm:items-center gap-4 pt-1">
                                <!-- Preview Container -->
                                <div class="relative w-20 h-20 rounded-2xl bg-white border border-slate-200/90 shadow-2xs flex items-center justify-center p-2 overflow-hidden shrink-0 group">
                                    @if($school->logo_path)
                                        <img id="logo-preview-img" src="{{ asset('storage/' . $school->logo_path) }}" alt="{{ $school->name }}" class="w-full h-full object-contain">
                                    @else
                                        <img id="logo-preview-img" src="" alt="Preview Logo" class="hidden w-full h-full object-contain">
                                        <div id="logo-placeholder" class="text-center">
                                            <svg class="w-7 h-7 text-slate-300 mx-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                                            <span class="text-[9px] text-slate-400 font-bold block mt-0.5">Belum Ada</span>
                                        </div>
                                    @endif
                                </div>

                                <!-- Upload Controls -->
                                <div class="flex-1 space-y-2 w-full">
                                    <input type="file" name="school_logo" id="school_logo_input" accept="image/png,image/jpeg,image/webp,image/svg+xml" onchange="previewSchoolLogo(this)" 
                                           class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 transition-all cursor-pointer">
                                    <p class="text-[11px] text-slate-500 leading-normal">
                                        Disarankan menggunakan logo resmi berlatar transparan (.PNG). Dicetak di sudut kiri atas dokumen resmi PDF.
                                    </p>
                                    @if($school->logo_path)
                                        <label class="inline-flex items-center gap-1.5 pt-1 text-xs font-semibold text-rose-600 cursor-pointer">
                                            <input type="checkbox" name="remove_logo" value="1" class="rounded border-slate-300 text-rose-600 focus:ring-rose-500">
                                            <span>Hapus logo saat ini (kembalikan tanpa logo)</span>
                                        </label>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <!-- Format Teks Kop Surat -->
                        <div class="p-4 rounded-2xl bg-slate-50/70 border border-slate-200/80 space-y-3">
                            <div class="flex items-center gap-2">
                                <svg class="w-4 h-4 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                <span class="text-xs font-bold text-slate-800">Format Baris Header Kop Surat (PDF)</span>
                            </div>
                            <div class="space-y-2">
                                <input type="text" name="kop_header_line1" value="{{ $settings['kop_header_line1'] ?? 'PEMERINTAH DAERAH PROVINSI' }}" placeholder="Baris 1: PEMERINTAH DAERAH..." 
                                       class="w-full text-xs px-3.5 py-2.5 rounded-xl bg-white border border-slate-200 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 transition-all font-medium text-slate-800">
                                <input type="text" name="kop_header_line2" value="{{ $settings['kop_header_line2'] ?? 'DINAS PENDIDIKAN' }}" placeholder="Baris 2: DINAS PENDIDIKAN..." 
                                       class="w-full text-xs px-3.5 py-2.5 rounded-xl bg-white border border-slate-200 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 transition-all font-medium text-slate-800">
                                <input type="text" name="kop_header_line3" value="{{ $settings['kop_header_line3'] ?? strtoupper($school->name) }}" placeholder="Baris 3: NAMA LENGKAP SEKOLAH..." 
                                       class="w-full text-xs px-3.5 py-2.5 rounded-xl bg-white border border-slate-200 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 transition-all font-bold text-slate-900">
                            </div>
                        </div>

                        <!-- Data Kepala Sekolah -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-1">
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1.5">Nama Kepala Sekolah & Gelar</label>
                                <input type="text" name="kepsek_name" value="{{ $settings['kepsek_name'] ?? 'Dr. H. Bambang Sudarsono, M.Pd.' }}" required 
                                       class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 transition-all font-semibold text-slate-900">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-700 mb-1.5">NIP Kepala Sekolah</label>
                                <input type="text" name="kepsek_nip" value="{{ $settings['kepsek_nip'] ?? '197003121995121001' }}" 
                                       class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 transition-all font-mono text-slate-900">
                            </div>
                        </div>
                    </div>
                </x-card>
            </div>

            <!-- Right Column: Working Hours, Rules, Weights & Periods -->
            <div id="settings-sec-jam" data-mobile-tab-hidden="1" class="lg:col-span-5 space-y-6">

                <!-- 2. Jam Kerja Default & Toleransi -->
                <x-card 
                    title="2. Jam Kerja Presensi Default" 
                    subtitle="Berlaku global untuk seluruh siswa peserta PKL."
                >
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div class="p-3.5 rounded-2xl bg-slate-50/70 border border-slate-200/80">
                            <label class="block text-xs font-bold text-slate-700 mb-1">Check-In Buka</label>
                            <x-time-24-input name="checkin_start" :value="$settings['checkin_start'] ?? '06:00:00'" :required="true" :withSeconds="true" wrapperClass="bg-white border-slate-200 text-slate-900 py-2" />
                            <span class="text-[10px] text-slate-500 font-medium block mt-1">Tombol check-in aktif</span>
                        </div>

                        <div class="p-3.5 rounded-2xl bg-amber-50/50 border border-amber-200/70">
                            <label class="block text-xs font-bold text-amber-900 mb-1">Batas Tepat Waktu</label>
                            <x-time-24-input name="checkin_late" :value="$settings['checkin_late'] ?? '08:00:00'" :required="true" :withSeconds="true" wrapperClass="bg-white border-amber-200 text-amber-900 py-2" />
                            <span class="text-[10px] text-amber-700 font-medium block mt-1">Status jadi Terlambat</span>
                        </div>

                        <div class="p-3.5 rounded-2xl bg-rose-50/50 border border-rose-200/70">
                            <label class="block text-xs font-bold text-rose-900 mb-1">Batas Akhir Masuk</label>
                            <x-time-24-input name="checkin_alfa" :value="$settings['checkin_alfa'] ?? '11:00:00'" :required="true" :withSeconds="true" wrapperClass="bg-white border-rose-200 text-rose-900 py-2" />
                            <span class="text-[10px] text-rose-700 font-medium block mt-1">Otomatis Alfa</span>
                        </div>

                        <div class="p-3.5 rounded-2xl bg-emerald-50/50 border border-emerald-200/70">
                            <label class="block text-xs font-bold text-emerald-900 mb-1">Check-Out Buka</label>
                            <x-time-24-input name="checkout_start" :value="$settings['checkout_start'] ?? '16:00:00'" :required="true" :withSeconds="true" wrapperClass="bg-white border-emerald-200 text-emerald-900 py-2" />
                            <span class="text-[10px] text-emerald-700 font-medium block mt-1">Waktu minimal pulang</span>
                        </div>
                    </div>
                </x-card>

                <!-- 3. Aturan Jurnal & Bobot Penilaian PKL -->
                <x-card 
                    title="3. Bobot Penilaian & Toleransi Jurnal" 
                    subtitle="Proporsi nilai akhir sertifikat dan toleransi susulan logbook."
                >
                    <div class="space-y-3.5">
                        <div class="p-3.5 rounded-2xl bg-slate-50/70 border border-slate-200/80">
                            <label class="block text-xs font-bold text-slate-800 mb-1">Toleransi Susulan Jurnal (Backdate)</label>
                            <div class="relative mt-1">
                                <input type="number" name="journal_backdate_limit" value="{{ $settings['journal_backdate_limit'] ?? 3 }}" min="0" max="30" required 
                                       class="w-full text-xs sm:text-sm font-bold px-3 py-2.5 rounded-xl bg-white border border-slate-200 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600">
                                <span class="absolute inset-y-0 right-3 flex items-center text-xs text-slate-400 font-semibold pointer-events-none">Hari</span>
                            </div>
                            <span class="text-[10px] text-slate-500 block mt-1.5 font-medium">Batas maksimal hari susulan jurnal ke belakang</span>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div class="p-3.5 rounded-2xl bg-indigo-50/50 border border-indigo-200/70">
                                <label class="block text-xs font-bold text-indigo-900 mb-1">DU/DI Industri</label>
                                <div class="relative mt-1">
                                    <input type="number" name="weight_dudi" value="{{ $settings['weight_dudi'] ?? 60 }}" min="0" max="100" required 
                                           class="w-full text-xs sm:text-sm font-bold px-3 py-2.5 rounded-xl bg-white border border-indigo-200 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 text-indigo-900">
                                    <span class="absolute inset-y-0 right-3 flex items-center text-xs text-indigo-500 font-bold pointer-events-none">%</span>
                                </div>
                                <span class="text-[10px] text-indigo-700 block mt-1.5 font-medium">Nilai teknis lapangan</span>
                            </div>

                            <div class="p-3.5 rounded-2xl bg-indigo-50/50 border border-indigo-200/70">
                                <label class="block text-xs font-bold text-indigo-900 mb-1">Sekolah (Guru)</label>
                                <div class="relative mt-1">
                                    <input type="number" name="weight_guru" value="{{ $settings['weight_guru'] ?? 40 }}" min="0" max="100" required 
                                           class="w-full text-xs sm:text-sm font-bold px-3 py-2.5 rounded-xl bg-white border border-indigo-200 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 text-indigo-900">
                                    <span class="absolute inset-y-0 right-3 flex items-center text-xs text-indigo-500 font-bold pointer-events-none">%</span>
                                </div>
                                <span class="text-[10px] text-indigo-700 block mt-1.5 font-medium">Nilai laporan & seminar</span>
                            </div>
                        </div>
                    </div>
                </x-card>

                <!-- 4. Save Button -->
                <div class="p-4 rounded-2xl bg-white border border-slate-200 shadow-xs flex items-center justify-between">
                    <div>
                        <span class="text-xs font-bold text-slate-900 block">Simpan Pengaturan</span>
                        <span class="text-[11px] text-slate-500">Terapkan konfigurasi ke seluruh sistem</span>
                    </div>
                    <x-button type="submit" variant="primary" size="md">
                        <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        <span>Simpan</span>
                    </x-button>
                </div>

            </div>
        </div>
    </form>

    <!-- 4. Tema & Palet Warna Sistem Sekolah -->
    @php
        $savedThemeKey = $activeThemeKey ?? ($schoolThemeKey ?? 'forest');
        $themesList = $availableThemes ?? app(\App\Services\SchoolThemeService::class)->all();
        $savedThemeMetaColor = $themesList[$savedThemeKey]['meta_color'] ?? '#0B2B25';
    @endphp
    <div id="settings-sec-tema" data-mobile-tab-hidden="1">
        <x-card
            title="4. Tema & Palet Warna Sistem Sekolah"
            subtitle="Sesuaikan identitas visual seluruh portal sekolah (Admin, Guru, Kepala Sekolah, DU/DI, Siswa, dan Portal Orang Tua)."
        >
            <form id="form-school-theme" method="POST" action="{{ route('adminsekolah.settings.theme') }}" class="space-y-4">
                @csrf

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @foreach($themesList as $themeKey => $theme)
                        @php
                            $isSaved = $savedThemeKey === $themeKey;
                            $preview = $theme['preview'] ?? [];
                            $pPrimary = $preview['primary'] ?? '#0B2B25';
                            $pPrimaryDark = $preview['primary_dark'] ?? '#071E1A';
                            $pAccent = $preview['accent'] ?? '#C6F26B';
                            $pAccentInk = $preview['accent_ink'] ?? '#0B2B25';
                            $pHeritage = $preview['heritage'] ?? '#0F7A66';
                            $pCanvas = $preview['canvas'] ?? '#F1F4EC';
                            $pMuted = $preview['muted'] ?? '#A9C2B9';
                            $metaColor = $theme['meta_color'] ?? $pPrimary;
                        @endphp
                        <label
                            data-theme-card="{{ $themeKey }}"
                            class="group relative flex flex-col justify-between p-4 rounded-2xl border-2 transition-all cursor-pointer bg-white hover:shadow-md {{ $isSaved ? 'border-slate-900 ring-2 ring-slate-900/10' : 'border-slate-200 hover:border-slate-300' }}"
                        >
                            <input
                                type="radio"
                                name="system_theme"
                                value="{{ $themeKey }}"
                                {{ $isSaved ? 'checked' : '' }}
                                onchange="previewSystemTheme('{{ $themeKey }}', '{{ $metaColor }}')"
                                class="sr-only peer"
                            >

                            <div class="space-y-3.5">
                                <!-- Authentic Inline-Styled Mini UI Preview (Isolated from live CSS theme overrides) -->
                                <div class="rounded-xl overflow-hidden border border-slate-200/90 shadow-2xs" style="background-color: {{ $pCanvas }};">
                                    <div class="h-1 w-full" style="background: linear-gradient(90deg, {{ $pHeritage }} 0%, {{ $pHeritage }} 22%, {{ $pAccent }} 22%, {{ $pAccent }} 52%, {{ $pPrimary }} 52%, {{ $pPrimary }} 100%);"></div>
                                    <div class="flex h-24">
                                        <!-- Mini Sidebar -->
                                        <div class="w-16 p-2 flex flex-col justify-between shrink-0" style="background-color: {{ $pPrimaryDark }};">
                                            <div class="flex items-center gap-1.5">
                                                <span class="w-3 h-3 rounded-md shrink-0" style="background-color: {{ $pAccent }};"></span>
                                                <span class="h-1.5 w-8 rounded-full opacity-90" style="background-color: #FFFFFF;"></span>
                                            </div>
                                            <div class="space-y-1.5">
                                                <div class="h-2.5 w-full rounded-md" style="background-color: {{ $pAccent }};"></div>
                                                <div class="h-1.5 w-9 rounded-full opacity-60" style="background-color: {{ $pMuted }};"></div>
                                                <div class="h-1.5 w-7 rounded-full opacity-45" style="background-color: {{ $pMuted }};"></div>
                                            </div>
                                        </div>

                                        <!-- Mini Main Workspace -->
                                        <div class="flex-1 p-2.5 flex flex-col justify-between min-w-0">
                                            <div class="rounded-lg p-2 flex items-center justify-between gap-2" style="background-color: {{ $pPrimary }};">
                                                <div class="space-y-1 min-w-0">
                                                    <div class="h-1.5 w-16 rounded-full" style="background-color: #FFFFFF;"></div>
                                                    <div class="h-1 w-11 rounded-full opacity-75" style="background-color: {{ $pMuted }};"></div>
                                                </div>
                                                <span class="px-2 py-0.5 rounded-md text-[8px] font-extrabold shrink-0" style="background-color: {{ $pAccent }}; color: {{ $pAccentInk }};">
                                                    AKSI
                                                </span>
                                            </div>

                                            <div class="grid grid-cols-3 gap-1.5">
                                                <div class="h-5 rounded-md bg-white border border-slate-200/80 px-1.5 flex items-center">
                                                    <span class="w-2 h-2 rounded-full" style="background-color: {{ $pPrimary }};"></span>
                                                </div>
                                                <div class="h-5 rounded-md bg-white border border-slate-200/80 px-1.5 flex items-center">
                                                    <span class="w-2 h-2 rounded-full" style="background-color: {{ $pAccent }};"></span>
                                                </div>
                                                <div class="h-5 rounded-md bg-white border border-slate-200/80 px-1.5 flex items-center">
                                                    <span class="w-2 h-2 rounded-full" style="background-color: {{ $pHeritage }};"></span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Theme Title & Badges -->
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="text-xs sm:text-sm font-extrabold text-slate-900 leading-snug">{{ $theme['name'] }}</span>
                                            <span class="px-2 py-0.5 rounded-full text-[9.5px] font-extrabold uppercase tracking-wider" style="background-color: {{ $pPrimary }}; color: {{ $pAccent }};">
                                                {{ $theme['badge'] ?? 'TEMA' }}
                                            </span>
                                            @if($isSaved)
                                                <span class="px-2 py-0.5 rounded-full text-[9.5px] font-extrabold uppercase tracking-wider bg-emerald-100 text-emerald-800 border border-emerald-200">
                                                    AKTIF
                                                </span>
                                            @endif
                                        </div>
                                        <p class="text-[11px] text-slate-600 mt-1 leading-relaxed">
                                            {{ $theme['description'] }}
                                        </p>
                                    </div>

                                    <span data-theme-radio-dot class="w-5 h-5 rounded-full border-2 flex items-center justify-center shrink-0 mt-0.5 transition-colors {{ $isSaved ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-300 bg-white text-transparent' }}">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </span>
                                </div>
                            </div>

                            <!-- Color Swatches -->
                            <div class="mt-3.5 pt-3 border-t border-slate-100 grid grid-cols-2 sm:grid-cols-4 gap-2">
                                @foreach(($theme['swatches'] ?? []) as $swatch)
                                    <div class="flex items-center gap-1.5 min-w-0">
                                        <span class="w-5 h-5 rounded-lg border border-black/10 shrink-0 shadow-2xs" style="background-color: {{ $swatch['hex'] }};"></span>
                                        <div class="min-w-0">
                                            <span class="block text-[9.5px] font-bold text-slate-700 truncate leading-tight">{{ $swatch['label'] }}</span>
                                            <span class="block text-[9px] font-mono text-slate-500 leading-tight">{{ $swatch['hex'] }}</span>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </label>
                    @endforeach
                </div>

                <!-- Live Preview Notice & Submit Controls -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-2 border-t border-slate-100">
                    <div class="flex-1 min-w-0">
                        <div id="theme-preview-banner" class="hidden px-3 py-2 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-[11px] font-semibold flex flex-wrap items-center justify-between gap-2">
                            <span>Pratinjau langsung aktif. Klik <strong>Terapkan Tema Sekolah</strong> untuk menyimpan ke seluruh akun sekolah.</span>
                            <button type="button" onclick="resetSystemThemePreview()" class="px-2.5 py-1 rounded-lg bg-white border border-amber-300 text-amber-900 hover:bg-amber-100 text-[10.5px] font-extrabold cursor-pointer">
                                Batalkan Pratinjau
                            </button>
                        </div>
                        <p id="theme-saved-note" class="text-[11px] text-slate-500 font-medium">
                            Klik kartu tema di atas untuk melihat pratinjau langsung sebelum menyimpan perubahan.
                        </p>
                    </div>

                    <x-button type="submit" variant="primary" size="md" class="shrink-0">
                        <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        <span>Terapkan Tema Sekolah</span>
                    </x-button>
                </div>
            </form>
        </x-card>
    </div>

    <!-- 5. Periode Pelaksanaan PKL (Gelombang / Angkatan) -->
    <div id="settings-sec-periode" data-mobile-tab-hidden="1">
    <x-card 
        title="5. Periode & Gelombang Pelaksanaan PKL" 
        subtitle="Kelola gelombang pelaksanaan PKL, rentang tanggal pelaksanaan, dan status keaktifan periode."
    >
        <x-slot:headerActions>
            <x-button type="button" variant="primary" size="xs" onclick="openAddPeriodModal()">
                <svg class="w-3.5 h-3.5 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                + Tambah Periode
            </x-button>
        </x-slot:headerActions>

        <div class="border border-slate-200/80 rounded-2xl overflow-hidden divide-y divide-slate-100 bg-white">
            @forelse($periods as $pr)
                <div class="p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4 hover:bg-slate-50/70 transition-colors">
                    <div class="min-w-0">
                        <div class="flex items-center space-x-2.5">
                            <span class="text-sm font-extrabold text-slate-900 block truncate">{{ $pr->name }}</span>
                            @if($pr->is_active)
                                <x-badge variant="success" size="xs">
                                    Periode Aktif
                                </x-badge>
                            @else
                                <x-badge variant="neutral" size="xs">
                                    Nonaktif
                                </x-badge>
                            @endif
                        </div>
                        <div class="flex flex-wrap items-center gap-3 text-xs text-slate-500 mt-1.5 font-medium">
                            <span class="flex items-center gap-1.5">
                                <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                <span>{{ \Carbon\Carbon::parse($pr->start_date)->format('d M Y') }} s.d. {{ \Carbon\Carbon::parse($pr->end_date)->format('d M Y') }}</span>
                            </span>
                            <span>&bull;</span>
                            <span class="flex items-center gap-1.5 text-indigo-700 font-semibold">
                                <svg class="w-3.5 h-3.5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                                <span>{{ $pr->student_pkls_count ?? 0 }} Siswa Telah Diplot</span>
                            </span>
                        </div>
                    </div>

                    <div class="flex items-center space-x-2 shrink-0">
                        <form action="{{ route('adminsekolah.periods.toggle-active', $pr) }}" method="POST">
                            @csrf
                            <button type="submit" class="px-3 py-1.5 rounded-xl text-xs font-bold transition-colors cursor-pointer {{ $pr->is_active ? 'bg-amber-50 text-amber-700 hover:bg-amber-100 border border-amber-200' : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200' }}">
                                {{ $pr->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                            </button>
                        </form>

                        <button type="button" 
                                onclick="openEditPeriodModal({{ json_encode([
                                    'id' => $pr->id,
                                    'name' => $pr->name,
                                    'start_date' => $pr->start_date,
                                    'end_date' => $pr->end_date,
                                    'is_active' => (bool)$pr->is_active,
                                ]) }})"
                                class="px-3 py-1.5 rounded-xl text-xs font-bold bg-indigo-50 text-indigo-700 hover:bg-indigo-100 border border-indigo-200 transition-colors cursor-pointer">
                            Edit
                        </button>
                    </div>
                </div>
            @empty
                <div class="p-8 text-center text-slate-400 text-xs">
                    Belum ada periode PKL yang dibuat. Klik tombol di atas untuk membuat gelombang baru.
                </div>
            @endforelse
        </div>
    </x-card>
    </div>

    <!-- 6. Mode Simulasi & Uji Coba Presensi (Stress Test) -->
    <div id="settings-sec-simulasi" data-mobile-tab-hidden="1">
    <x-card 
        title="6. Mode Simulasi & Uji Coba Presensi (Stress Test)" 
        subtitle="Aktifkan untuk menguji beban server secara massal bersama siswa yang belum mulai PKL tanpa batasan radius GPS."
    >
        <div class="space-y-4">
            <!-- Banner Status & Toggle Card -->
            <div class="p-4 sm:p-5 rounded-2xl border transition-all {{ $school->isTestModeActive() ? 'bg-amber-50/70 border-amber-300' : 'bg-slate-50/70 border-slate-200' }}">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div class="space-y-1">
                        <div class="flex items-center gap-2">
                            <span class="text-sm font-extrabold {{ $school->isTestModeActive() ? 'text-amber-900' : 'text-slate-900' }}">
                                Status Mode Simulasi:
                            </span>
                            @if($school->isTestModeActive())
                                <x-badge variant="warning" size="xs">
                                    <span class="w-1.5 h-1.5 rounded-full bg-amber-500 mr-1 animate-pulse"></span>
                                    AKTIF (Uji Coba Berlangsung)
                                </x-badge>
                            @else
                                <x-badge variant="neutral" size="xs">
                                    NONAKTIF (Normal)
                                </x-badge>
                            @endif
                        </div>
                        <p class="text-xs {{ $school->isTestModeActive() ? 'text-amber-800' : 'text-slate-600' }} leading-relaxed">
                            @if($school->isTestModeActive())
                                Siswa pada DU/DI yang berstatus <strong>"Belum Mulai"</strong> dapat melakukan presensi & isi jurnal dari mana saja (geofencing bebas). Siswa yang sudah resmi aktif PKL <strong>tetap wajib GPS kantor</strong>.
                            @else
                                Seluruh aturan geofencing GPS, jam presensi, dan pembatasan DU/DI belum mulai berjalan ketat 100%.
                            @endif
                        </p>
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <form method="POST" action="{{ route('adminsekolah.test-mode.toggle') }}">
                            @csrf
                            <button type="submit" class="inline-flex items-center justify-center px-4 py-2 rounded-xl text-xs font-bold transition-all shadow-xs cursor-pointer {{ $school->isTestModeActive() ? 'bg-amber-600 hover:bg-amber-700 text-white focus:ring-2 focus:ring-amber-500/20' : 'bg-[#0B2B25] hover:bg-[#071E1A] text-[#C6F26B] font-extrabold focus:ring-2 focus:ring-[#C6F26B]/50' }}">
                                @if($school->isTestModeActive())
                                    <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    Nonaktifkan Simulasi
                                @else
                                    <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    Nyalakan Mode Simulasi
                                @endif
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Pintasan Simulator Live Aplikasi Mobile Siswa (1:1 UI Siswa) -->
            <div class="p-4 sm:p-5 rounded-2xl bg-[#0B2B25] text-white border border-[#17463D] flex flex-col sm:flex-row sm:items-center justify-between gap-4 shadow-xs">
                <div class="space-y-1">
                    <div class="flex items-center gap-2">
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-[#C6F26B] text-[#0B2B25] uppercase tracking-wider">
                            LIVE SANDBOX 1:1
                        </span>
                        <span class="text-sm font-extrabold text-white">Simulator Interaktif Aplikasi Mobile Siswa</span>
                    </div>
                    <p class="text-xs text-[#B7CEC5] leading-relaxed">
                        Uji langsung seluruh tampilan &amp; fitur level siswa (Kamera Selfie, GPS, Jurnal, Popup Quotes 5 Kondisi per Jurusan, Pesan, Leaderboard) dalam bingkai HP interaktif tanpa keluar dari akun Admin.
                    </p>
                </div>
                <a href="{{ route('adminsekolah.student-simulator') }}"
                   class="inline-flex items-center justify-center px-4 py-2.5 rounded-xl text-xs font-extrabold bg-[#C6F26B] hover:bg-[#b8e85c] text-[#0B2B25] transition-all shadow-xs shrink-0">
                    <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" stroke-width="2.3" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                    </svg>
                    <span>Buka Simulator Siswa</span>
                </a>
            </div>

            <!-- Panel Statistik & Tombol Pembersihan Batch -->
            <div class="p-4 sm:p-5 rounded-2xl bg-white border border-slate-200 space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <h4 class="text-xs font-bold text-slate-900 uppercase tracking-wider">Pembersihan Data Uji Coba (One-Click Batch Cleanup)</h4>
                        <p class="text-xs text-slate-500 mt-0.5">Hapus sekaligus seluruh data presensi, jurnal, dan berkas foto dummy yang dibuat oleh siswa uji coba.</p>
                    </div>

                    <button type="button" onclick="openCleanTestModal()" class="inline-flex items-center justify-center px-4 py-2 rounded-xl text-xs font-bold bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 transition-colors shadow-xs cursor-pointer">
                        <svg class="w-4 h-4 mr-1.5 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        Bersihkan Data Uji Coba...
                    </button>
                </div>

                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 text-[11px] text-slate-600 flex items-start gap-2.5">
                    <svg class="w-4 h-4 text-emerald-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                    <span><strong>Jaminan Proteksi Data:</strong> Pembersihan batch ini <u>hanya</u> menghapus data dari DU/DI yang statusnya "Belum Mulai" (<code>is_pkl_started = 0</code>). Data kehadiran siswa aktif PKL yang sedang bertugas di industri <strong>dijamin aman 100% dan tidak akan pernah terhapus</strong>.</span>
                </div>
            </div>
        </div>
    </x-card>
    </div>

    <!-- 7. Verifikasi Wajah Presensi (AI Face Recognition) -->
    <div id="settings-sec-wajah" data-mobile-tab-hidden="1">
    <x-card
        title="7. Verifikasi Wajah Presensi Siswa (AI Face Recognition)"
        subtitle="Pencocokan wajah 1:1 terhadap profil wajah siswa dari riwayat swafoto presensi untuk mencegah titip absen."
    >
        @php
            $cameraWiremeshEnabled = $school->isFaceCameraWiremeshEnabled();
        @endphp
        @if(!$school->isFaceRecognitionEntitled())
            <div class="space-y-4">
                <div class="p-4 sm:p-5 rounded-2xl bg-slate-50 border border-slate-200/90 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div class="flex items-start gap-3">
                        <div class="w-10 h-10 rounded-2xl bg-slate-200/80 text-slate-500 flex items-center justify-center shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                        </div>
                        <div class="space-y-1">
                            <div class="flex items-center gap-2">
                                <span class="text-sm font-extrabold text-slate-900">Fitur Belum Diaktifkan oleh SuperAdmin</span>
                                <x-badge variant="neutral" size="xs">TERKUNCI</x-badge>
                            </div>
                            <p class="text-xs text-slate-600 leading-relaxed">
                                Modul AI Face Recognition belum dibuka untuk sekolah Anda. Silakan hubungi SuperAdmin platform untuk mengaktifkan hak akses fitur ini pada paket sekolah Anda.
                            </p>
                        </div>
                    </div>
                </div>

                {{-- Toggle Efek Visual Kamera (Tetap tersedia untuk semua sekolah) --}}
                <form method="POST" action="{{ route('adminsekolah.settings.camera-effects') }}" class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-3.5 rounded-2xl bg-emerald-50/50 border border-emerald-200/80">
                    @csrf
                    <label class="flex items-start justify-between gap-3 flex-1 cursor-pointer">
                        <div>
                            <span class="text-xs font-extrabold text-slate-900 block">Efek Animasi &amp; Wiremesh Biometrik Kamera Selfie</span>
                            <span class="text-[11px] text-slate-600">Tampilkan jaring topologi wajah (wiremesh 3D), titik landmark berdenyut, dan animasi scan biometrik di kamera presensi siswa. Matikan untuk tampilan bingkai oval minimalis.</span>
                        </div>
                        <span class="relative inline-flex items-center shrink-0 mt-0.5">
                            <input type="hidden" name="face_camera_wiremesh_enabled" value="0">
                            <input type="checkbox" name="face_camera_wiremesh_enabled" value="1" {{ $cameraWiremeshEnabled ? 'checked' : '' }} onchange="this.form.submit()" class="sr-only peer">
                            <div class="w-10 h-5.5 bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-4.5 after:w-4.5 after:transition-all peer-checked:bg-emerald-600"></div>
                        </span>
                    </label>
                </form>
            </div>
        @else
            @php
                $faceMode = $school->getFaceRecognitionConfiguredMode();
                $faceScope = $school->getFaceRecognitionScope();
                $faceThreshold = (int) round($school->getFaceRecognitionThreshold());
                $faceAutoSample = $school->isFaceAutoSampleEnabled();
                $globalFaceOn = \App\Models\School::isGlobalFaceRecognitionEnabled();
            @endphp
            <form method="POST" action="{{ route('adminsekolah.settings.face-recognition') }}" class="space-y-4">
                @csrf

                @if(!$globalFaceOn)
                    <div class="p-3.5 rounded-2xl bg-amber-50 border border-amber-200 text-xs text-amber-900 flex items-center gap-2.5">
                        <svg class="w-4 h-4 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                        <span>Layanan AI Face Recognition saat ini sedang dinonaktifkan sementara secara global oleh SuperAdmin (pemeliharaan). Konfigurasi sekolah Anda tetap tersimpan aman.</span>
                    </div>
                @endif

                <div class="p-4 rounded-2xl bg-[#0B2B25]/5 border border-[#0B2B25]/15 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <span class="text-xs font-extrabold text-slate-900 block">Kalibrasi Profil Wajah dari Riwayat Foto Presensi</span>
                        <span class="text-[11px] text-slate-600">Analisis seluruh foto presensi dari hari pertama sampai hari ini, tinjau anomali, atau hitung ulang sampel siswa.</span>
                    </div>
                    <a href="{{ route('adminsekolah.face-calibration') }}" class="inline-flex items-center justify-center px-4 py-2 rounded-xl text-xs font-extrabold bg-[#0B2B25] hover:bg-[#12382F] text-[#C6F26B] transition-colors shadow-xs shrink-0">
                        <span>Buka Halaman Analisis &amp; Kalibrasi Wajah</span>
                        <svg class="w-3.5 h-3.5 ml-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
                    </a>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">Mode Penerapan di Sekolah</label>
                        <select name="face_recognition_mode" class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:ring-2 focus:ring-indigo-500/20 font-bold text-slate-900">
                            <option value="off" {{ $faceMode === 'off' ? 'selected' : '' }}>Nonaktif (OFF)</option>
                            <option value="soft" {{ $faceMode === 'soft' ? 'selected' : '' }}>Soft Flagging — Lolos + Ditandai (Rekomendasi)</option>
                            <option value="strict" {{ $faceMode === 'strict' ? 'selected' : '' }}>Strict Mode — Tolak Presensi Jika Tidak Cocok</option>
                        </select>
                        <span class="text-[10px] text-slate-500 mt-1 block">Pada <strong>Soft Mode</strong>, presensi tetap masuk dengan badge merah di monitoring. Pada <strong>Strict Mode</strong>, siswa dengan &lt; 3 sampel valid otomatis masuk fase <em>Warm-up</em> (lolos + ditandai bila belum cocok), namun presensi <strong>tetap langsung ditolak</strong> jika wajah tidak terlihat jelas/buram, tidak terdeteksi, atau terdeteksi <strong>lebih dari 1 wajah</strong>.</span>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">Cakupan Verifikasi</label>
                        <select name="face_recognition_scope" class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:ring-2 focus:ring-indigo-500/20 font-bold text-slate-900">
                            <option value="checkin_only" {{ $faceScope === 'checkin_only' ? 'selected' : '' }}>Presensi Masuk (Check-In Saja)</option>
                            <option value="checkin_and_checkout" {{ $faceScope === 'checkin_and_checkout' ? 'selected' : '' }}>Check-In &amp; Pulang (Check-Out)</option>
                        </select>
                        <span class="text-[10px] text-slate-500 mt-1 block">Menentukan kapan pencocokan wajah dievaluasi terhadap siswa.</span>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">Ambang Batas Kemiripan (%)</label>
                        <input type="number" name="face_recognition_threshold" min="35" max="90" step="1" value="{{ old('face_recognition_threshold', $faceThreshold) }}"
                               class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:ring-2 focus:ring-indigo-500/20 font-mono font-bold text-slate-900">
                        <span class="text-[10px] text-slate-500 mt-1 block">Standar rekomendasi: <strong>60%</strong> (rentang aman 50% – 75%).</span>
                    </div>
                </div>

                <label class="flex items-start justify-between gap-3 p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 cursor-pointer">
                    <div>
                        <span class="text-xs font-bold text-slate-900 block">Pembelajaran Sampel Otomatis (Auto-Sample Evolution)</span>
                        <span class="text-[11px] text-slate-500">Tambahkan swafoto baru yang sangat jernih dan memiliki kemiripan tinggi (&ge; 80%) ke kumpulan sampel siswa agar profil wajah tetap akurat mengikuti perubahan penampilan (kacamata/potong rambut).</span>
                    </div>
                    <span class="relative inline-flex items-center shrink-0 mt-0.5">
                        <input type="hidden" name="face_recognition_auto_sample" value="0">
                        <input type="checkbox" name="face_recognition_auto_sample" value="1" {{ $faceAutoSample ? 'checked' : '' }} class="sr-only peer">
                        <div class="w-10 h-5.5 bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-4.5 after:w-4.5 after:transition-all peer-checked:bg-emerald-600"></div>
                    </span>
                </label>

                <label class="flex items-start justify-between gap-3 p-3.5 rounded-2xl bg-emerald-50/50 border border-emerald-200/80 cursor-pointer">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="text-xs font-extrabold text-slate-900 block">Efek Animasi &amp; Wiremesh Biometrik Kamera Selfie</span>
                            <span class="px-2 py-0.5 rounded-full text-[9.5px] font-extrabold bg-[#0B2B25] text-[#C6F26B] uppercase tracking-wider">HUD 3D</span>
                        </div>
                        <span class="text-[11px] text-slate-600 mt-0.5 block">Tampilkan jaring topologi wajah (wiremesh), titik landmark biometrik berdenyut, dan animasi scan laser halus pada layar kamera siswa. Nonaktifkan bila ingin bingkai oval polos minimalis.</span>
                    </div>
                    <span class="relative inline-flex items-center shrink-0 mt-0.5">
                        <input type="hidden" name="face_camera_wiremesh_enabled" value="0">
                        <input type="checkbox" name="face_camera_wiremesh_enabled" value="1" {{ $cameraWiremeshEnabled ? 'checked' : '' }} class="sr-only peer">
                        <div class="w-10 h-5.5 bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-4.5 after:w-4.5 after:transition-all peer-checked:bg-emerald-600"></div>
                    </span>
                </label>

                <div class="flex justify-end pt-1">
                    <x-button type="submit" variant="primary" size="sm">
                        <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        <span>Simpan Kebijakan AI Wajah</span>
                    </x-button>
                </div>
            </form>
        @endif
    </x-card>
    </div>

</div>

<script>
    const SAVED_SCHOOL_THEME_KEY = @json($savedThemeKey);
    const SAVED_SCHOOL_THEME_META = @json($savedThemeMetaColor);

    function syncThemeCardSelection(selectedKey) {
        document.querySelectorAll('[data-theme-card]').forEach(card => {
            const isSelected = card.dataset.themeCard === selectedKey;
            const dot = card.querySelector('[data-theme-radio-dot]');
            card.classList.toggle('border-slate-900', isSelected);
            card.classList.toggle('ring-2', isSelected);
            card.classList.toggle('ring-slate-900/10', isSelected);
            card.classList.toggle('border-slate-200', !isSelected);
            if (dot) {
                dot.classList.toggle('border-slate-900', isSelected);
                dot.classList.toggle('bg-slate-900', isSelected);
                dot.classList.toggle('text-white', isSelected);
                dot.classList.toggle('border-slate-300', !isSelected);
                dot.classList.toggle('bg-white', !isSelected);
                dot.classList.toggle('text-transparent', !isSelected);
            }
        });
    }

    function previewSystemTheme(key, metaColor) {
        document.documentElement.dataset.schoolTheme = key;
        const metaTag = document.querySelector('meta[name="theme-color"]');
        if (metaTag && metaColor) {
            metaTag.setAttribute('content', metaColor);
        }
        syncThemeCardSelection(key);

        const banner = document.getElementById('theme-preview-banner');
        const note = document.getElementById('theme-saved-note');
        const isChanged = key !== SAVED_SCHOOL_THEME_KEY;
        if (banner && note) {
            banner.classList.toggle('hidden', !isChanged);
            note.classList.toggle('hidden', isChanged);
        }
    }

    function resetSystemThemePreview() {
        const savedRadio = document.querySelector(`input[name="system_theme"][value="${SAVED_SCHOOL_THEME_KEY}"]`);
        if (savedRadio) {
            savedRadio.checked = true;
        }
        previewSystemTheme(SAVED_SCHOOL_THEME_KEY, SAVED_SCHOOL_THEME_META);
    }

    function switchSettingsMobileTab(tab) {
        const map = {
            kop: document.getElementById('settings-sec-kop'),
            tema: document.getElementById('settings-sec-tema'),
            jam: document.getElementById('settings-sec-jam'),
            periode: document.getElementById('settings-sec-periode'),
            simulasi: document.getElementById('settings-sec-simulasi'),
            wajah: document.getElementById('settings-sec-wajah'),
        };
        const formEl = document.getElementById('form-settings');
        Object.entries(map).forEach(([key, el]) => {
            if (!el) return;
            if (key === tab) {
                el.removeAttribute('data-mobile-tab-hidden');
            } else {
                el.setAttribute('data-mobile-tab-hidden', '1');
            }
        });
        if (formEl) {
            if (tab === 'kop' || tab === 'jam') {
                formEl.removeAttribute('data-mobile-tab-hidden');
            } else {
                formEl.setAttribute('data-mobile-tab-hidden', '1');
            }
        }
        document.querySelectorAll('.settings-m-tab').forEach(btn => {
            const active = btn.dataset.settingsTab === tab;
            btn.className = active
                ? 'settings-m-tab shrink-0 flex-1 py-2 px-3 rounded-xl text-[11px] font-extrabold bg-[#0B2B25] text-[#C6F26B] shadow-xs cursor-pointer'
                : 'settings-m-tab shrink-0 flex-1 py-2 px-3 rounded-xl text-[11px] font-bold text-slate-600 cursor-pointer';
        });
    }
</script>

<!-- Modal Form Period (Add / Edit) -->
<div id="modal-period-form" onclick="if(event.target === this) this.classList.add('hidden')" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white w-full max-w-md rounded-3xl p-4 sm:p-6 max-h-[92dvh] overflow-y-auto shadow-2xl border border-slate-100 animate-in fade-in duration-150">
        <div class="flex items-center justify-between pb-3 mb-4 border-b border-slate-100">
            <h3 id="period-form-title" class="text-base font-extrabold text-slate-900 tracking-tight">Tambah Periode PKL Baru</h3>
            <button type="button" aria-label="Tutup modal" onclick="document.getElementById('modal-period-form').classList.add('hidden')" class="p-1.5 text-slate-400 hover:text-slate-600 rounded-xl hover:bg-slate-100 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form id="form-period" method="POST" class="space-y-4">
            @csrf
            <input type="hidden" name="_method" id="period-form-method" value="POST">

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Nama Periode / Angkatan PKL</label>
                <input type="text" name="name" id="period-name" required placeholder="Contoh: PKL Gelombang 1 TP 2026/2027" 
                       class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-semibold text-slate-900">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Tanggal Mulai</label>
                    <input type="date" name="start_date" id="period-start" required 
                           class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-medium text-slate-900">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Tanggal Berakhir</label>
                    <input type="date" name="end_date" id="period-end" required 
                           class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-medium text-slate-900">
                </div>
            </div>

            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 flex items-center justify-between">
                <div>
                    <span class="text-xs font-bold text-slate-800 block">Jadikan Periode Aktif</span>
                    <span class="text-[10px] text-slate-500">Otomatis dipilih saat memetakan plotting siswa</span>
                </div>
                <label class="relative inline-flex items-center cursor-pointer">
                    <input type="checkbox" name="is_active" id="period-active" value="1" class="w-4 h-4 rounded text-indigo-600 border-slate-300 focus:ring-indigo-500/20 cursor-pointer">
                </label>
            </div>

            <div class="flex items-center justify-end space-x-2.5 pt-3 border-t border-slate-100">
                <x-button type="button" variant="secondary" size="md" onclick="document.getElementById('modal-period-form').classList.add('hidden')">
                    Batal
                </x-button>
                <x-button type="submit" variant="primary" size="md">
                    Simpan Periode
                </x-button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Pembersihan Data Uji Coba Batch -->
<div id="modal-clean-test" onclick="if(event.target === this) closeCleanTestModal()" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white w-full max-w-lg rounded-3xl p-4 sm:p-6 max-h-[92dvh] overflow-y-auto shadow-2xl border border-slate-100 space-y-5 animate-in fade-in duration-150">
        <div class="flex items-center justify-between pb-3 border-b border-slate-100">
            <div class="flex items-center gap-2.5">
                <div class="w-9 h-9 rounded-xl bg-rose-100 text-rose-600 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                </div>
                <div>
                    <h3 class="text-base font-extrabold text-slate-900 tracking-tight">Pembersihan Data Uji Coba</h3>
                    <span class="text-xs text-slate-500">Hapus massal data simulasi tanpa menyentuh siswa aktif</span>
                </div>
            </div>
            <button type="button" aria-label="Tutup modal" onclick="closeCleanTestModal()" class="p-1.5 text-slate-400 hover:text-slate-600 rounded-xl hover:bg-slate-100 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form id="form-clean-test" method="POST" action="{{ route('adminsekolah.test-mode.clean') }}" class="space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Pilih Tanggal Pelaksanaan Uji Coba</label>
                <input type="date" name="date" id="clean-test-date" value="{{ \Carbon\Carbon::today()->toDateString() }}" required onchange="fetchCleanStats()"
                       class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-rose-500/20 focus:border-rose-600 font-semibold text-slate-900">
            </div>

            <!-- Stats Ringkasan Data -->
            <div id="clean-stats-container" class="p-4 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-2 text-xs">
                <div class="flex justify-between items-center text-slate-600">
                    <span>Presensi Uji Coba Ditemukan:</span>
                    <span id="stat-att-count" class="font-extrabold text-slate-900">Memuat...</span>
                </div>
                <div class="flex justify-between items-center text-slate-600">
                    <span>Jurnal Uji Coba Ditemukan:</span>
                    <span id="stat-journal-count" class="font-extrabold text-slate-900">Memuat...</span>
                </div>
                <div class="flex justify-between items-center text-slate-600">
                    <span>Foto Tersimpan di Storage:</span>
                    <span id="stat-photo-count" class="font-extrabold text-slate-900">Memuat...</span>
                </div>
            </div>

            <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-[11px] text-emerald-800 flex items-center gap-2">
                <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                <span>Hanya DU/DI belum mulai yang dibersihkan. Siswa aktif PKL di industri 100% aman.</span>
            </div>

            <div class="flex items-center justify-end space-x-2.5 pt-3 border-t border-slate-100">
                <x-button type="button" variant="secondary" size="md" onclick="closeCleanTestModal()">
                    Batal
                </x-button>
                <button type="submit" id="btn-submit-clean" class="inline-flex items-center justify-center px-4 py-2.5 rounded-xl text-xs font-bold bg-rose-600 hover:bg-rose-700 text-white transition-all shadow-xs cursor-pointer focus:ring-2 focus:ring-rose-500/20">
                    <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    Ya, Bersihkan Data Uji Coba
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
    function openCleanTestModal() {
        document.getElementById('modal-clean-test').classList.remove('hidden');
        fetchCleanStats();
    }

    function closeCleanTestModal() {
        document.getElementById('modal-clean-test').classList.add('hidden');
    }

    function fetchCleanStats() {
        const dateInput = document.getElementById('clean-test-date');
        const date = dateInput ? dateInput.value : '';
        document.getElementById('stat-att-count').textContent = 'Memuat...';
        document.getElementById('stat-journal-count').textContent = 'Memuat...';
        document.getElementById('stat-photo-count').textContent = 'Memuat...';

        fetch(`{{ route('adminsekolah.test-mode.stats') }}?date=${date}`, {
            headers: { 'Accept': 'application/json' }
        })
        .then(r => r.json())
        .then(data => {
            document.getElementById('stat-att-count').textContent = `${data.attendances_count} presensi`;
            document.getElementById('stat-journal-count').textContent = `${data.journals_count} jurnal`;
            document.getElementById('stat-photo-count').textContent = `${data.photos_count} foto`;
        })
        .catch(() => {
            document.getElementById('stat-att-count').textContent = '-';
            document.getElementById('stat-journal-count').textContent = '-';
            document.getElementById('stat-photo-count').textContent = '-';
        });
    }
    function previewSchoolLogo(input) {
        const preview = document.getElementById('logo-preview-img');
        const placeholder = document.getElementById('logo-placeholder');
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            reader.onload = function(e) {
                preview.src = e.target.result;
                preview.classList.remove('hidden');
                if (placeholder) placeholder.classList.add('hidden');
            };
            reader.readAsDataURL(input.files[0]);
        }
    }

    function openAddPeriodModal() {
        const form = document.getElementById('form-period');
        form.action = "{{ route('adminsekolah.periods.store') }}";
        document.getElementById('period-form-method').value = "POST";
        document.getElementById('period-form-title').textContent = "Tambah Periode PKL Baru";
        document.getElementById('period-name').value = "";
        document.getElementById('period-start').value = "";
        document.getElementById('period-end').value = "";
        document.getElementById('period-active').checked = true;

        document.getElementById('modal-period-form').classList.remove('hidden');
    }

    function openEditPeriodModal(data) {
        const form = document.getElementById('form-period');
        form.action = "{{ route('adminsekolah.periods.update', ':id') }}".replace(':id', data.id);
        document.getElementById('period-form-method').value = "PUT";
        document.getElementById('period-form-title').textContent = "Edit Periode PKL";
        document.getElementById('period-name').value = data.name || "";
        document.getElementById('period-start').value = data.start_date ? data.start_date.substring(0, 10) : "";
        document.getElementById('period-end').value = data.end_date ? data.end_date.substring(0, 10) : "";
        document.getElementById('period-active').checked = !!data.is_active;

        document.getElementById('modal-period-form').classList.remove('hidden');
    }
</script>
@endpush
@endsection
