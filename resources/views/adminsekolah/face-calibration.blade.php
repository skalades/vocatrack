@extends('layouts.app')

@section('page_title', 'Analisis & Kalibrasi Wajah Siswa')
@section('page_subtitle', 'Ekstraksi profil wajah dari riwayat presensi hari pertama s.d. hari ini & kurasi sampel anomali')

@section('content')
<div class="w-full space-y-6">

    <!-- Header Banner -->
    <x-page-header
        title="Analisis & Kalibrasi Wajah Presensi Siswa"
        subtitle="Bangun dan perbarui profil wajah master siswa menggunakan riwayat foto presensi sejak hari pertama PKL hingga hari ini."
        badge="AI FACE RECOGNITION"
    >
        <a href="{{ route('adminsekolah.settings') }}" class="inline-flex items-center px-3.5 py-2 rounded-xl text-xs font-bold bg-white/10 hover:bg-white/20 text-white border border-white/15 transition-colors">
            <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/></svg>
            <span>Mode: {{ strtoupper($school->getFaceRecognitionEffectiveMode()) }} ({{ (int) $school->getFaceRecognitionThreshold() }}%)</span>
        </a>
    </x-page-header>

    <!-- KPI Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-4">
        <x-stat-card
            title="Profil Siap Verifikasi"
            :value="$readyCount . ' Siswa'"
            :subtitle="'Dari ' . $totalPlacements . ' penempatan PKL'"
            color="emerald"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Perlu Review Anomali"
            :value="$reviewCount . ' Siswa'"
            subtitle="Terdeteksi >1 klaster wajah berbeda"
            color="rose"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Belum Ada Sampel Layak"
            :value="$uncalibratedCount . ' Siswa'"
            subtitle="Belum dianalisis / foto tertutup"
            color="amber"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            title="Total Sampel Terindeks"
            :value="number_format($totalSamples, 0, ',', '.') . ' Foto'"
            :subtitle="$includedSamples . ' aktif • ' . $unanalyzedEstimate . ' foto baru belum dipindai'"
            color="indigo"
        >
            <x-slot:icon>
                <svg class="w-6 h-6 stroke-[1.8]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
            </x-slot:icon>
        </x-stat-card>
    </div>

    <!-- Batch Calibration Control Card -->
    <x-card
        title="Pusat Eksekusi Analisis & Hitung Ulang Sampel"
        subtitle="Ekstraksi vektor AI hanya dilakukan 1x per foto presensi. Saat sampel makin banyak, tombol Hitung Ulang mengkalkulasi seluruh sampel dalam hitungan detik."
    >
        <div class="space-y-4">
            <!-- Sidecar Status & Info -->
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 p-4 rounded-2xl bg-slate-50 border border-slate-200/80">
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-xs font-extrabold text-slate-900">Mesin AI Face Recognition:</span>
                        @if(!empty($serviceHealth['ready']))
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                Siap ({{ $serviceHealth['model'] ?? 'InsightFace ONNX' }})
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                Sidecar Belum Aktif (Kalkulasi Ulang Vektor DB Tetap Bisa Dijalankan)
                            </span>
                        @endif
                    </div>
                    <p class="text-xs text-slate-600 leading-relaxed">
                        Tersedia <strong>{{ number_format($totalAttendancePhotos, 0, ',', '.') }}</strong> foto presensi di server sekolah Anda
                        (<strong>{{ number_format($unanalyzedEstimate, 0, ',', '.') }}</strong> foto baru belum diekstrak ke indeks wajah).
                    </p>
                </div>

                <!-- Action Buttons -->
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <form method="POST" action="{{ route('adminsekolah.face-calibration.run') }}" onsubmit="saveFaceCalibrationScroll()">
                        @csrf
                        <input type="hidden" name="run_type" value="analyze_new_photos">
                        <button type="submit" class="inline-flex items-center px-4 py-2.5 rounded-xl text-xs font-extrabold bg-[#0B2B25] hover:bg-[#12382F] text-[#C6F26B] transition-all shadow-xs cursor-pointer">
                            <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <span>Mulai Analisis Foto (Hari 1 – Hari Ini)</span>
                        </button>
                    </form>

                    <form method="POST" action="{{ route('adminsekolah.face-calibration.run') }}" onsubmit="saveFaceCalibrationScroll()">
                        @csrf
                        <input type="hidden" name="run_type" value="recalculate_centroids">
                        <button type="submit" class="inline-flex items-center px-3.5 py-2.5 rounded-xl text-xs font-bold bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 transition-colors cursor-pointer" title="Kalkulasi ulang centroid & buang outlier dari seluruh vektor sampel yang ada tanpa scan ulang file JPG">
                            <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                            <span>Hitung Ulang Semua Sampel</span>
                        </button>
                    </form>

                    <form method="POST" action="{{ route('adminsekolah.face-calibration.run') }}" onsubmit="if (confirm('Scan ulang seluruh berkas gambar mentah dari nol? Gunakan opsi ini hanya bila model AI baru saja diperbarui.')) { saveFaceCalibrationScroll(); return true; } return false;">
                        @csrf
                        <input type="hidden" name="run_type" value="full_rescan_raw">
                        <button type="submit" class="inline-flex items-center px-3 py-2.5 rounded-xl text-xs font-bold bg-white hover:bg-slate-100 text-slate-600 border border-slate-200 transition-colors cursor-pointer">
                            <span>Scan Ulang Gambar Mentah</span>
                        </button>
                    </form>
                </div>
            </div>

            <!-- Live Progress Bar (Last / Active Run) -->
            @if($latestRun)
                @php
                    $isRunActive = in_array($latestRun->status, ['queued', 'running'], true);
                @endphp
                <div id="calibration-run-box"
                     data-run-id="{{ $latestRun->id }}"
                     data-run-active="{{ $isRunActive ? '1' : '0' }}"
                     data-status-url="{{ route('adminsekolah.face-calibration.run-status', $latestRun) }}"
                     class="p-4 rounded-2xl border {{ $latestRun->status === 'failed' ? 'bg-rose-50/70 border-rose-200' : ($isRunActive ? 'bg-indigo-50/70 border-indigo-200' : 'bg-emerald-50/60 border-emerald-200') }} space-y-2.5">
                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                        <div class="flex items-center gap-2">
                            <span class="font-extrabold text-slate-900" id="run-title-text">{{ $latestRun->run_type_label }}</span>
                            <span id="run-status-pill" class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $latestRun->status === 'completed' ? 'bg-emerald-100 text-emerald-800' : ($latestRun->status === 'failed' ? 'bg-rose-100 text-rose-800' : 'bg-indigo-100 text-indigo-800') }}">
                                {{ $latestRun->status }}
                            </span>
                        </div>
                        <span class="font-mono text-[11px] font-bold text-slate-700" id="run-counter-text">
                            {{ $latestRun->processed_photos }} / {{ $latestRun->total_photos }} foto diproses • {{ $latestRun->valid_samples }} sampel valid
                        </span>
                    </div>

                    <div class="w-full h-2.5 rounded-full bg-white/90 border border-slate-200/70 overflow-hidden">
                        <div id="run-progress-bar"
                             class="h-full transition-all duration-300 {{ $latestRun->status === 'failed' ? 'bg-rose-500' : 'bg-emerald-600' }}"
                             style="width: {{ $latestRun->progress_percent }}%"></div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-600">
                        <span id="run-summary-text">
                            @if($latestRun->status === 'failed')
                                Gagal: {{ $latestRun->error_message }}
                            @elseif($latestRun->status === 'completed')
                                Selesai {{ $latestRun->finished_at?->diffForHumans() }} — {{ $latestRun->ready_students }} siswa siap, {{ $latestRun->flagged_students }} perlu review anomali.
                            @else
                                Sedang berjalan di latar belakang... Halaman akan memperbarui progres secara otomatis.
                            @endif
                        </span>
                        @if($latestRun->started_at)
                            <span class="text-[10px] text-slate-400 font-mono">Mulai: {{ $latestRun->started_at->format('d/m/Y H:i:s') }}</span>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </x-card>

    <!-- Student Face Profiles Table & Filter -->
    <x-card
        title="Daftar Profil Wajah Siswa & Kurasi Sampel"
        subtitle="Klik 'Kelola Sampel' pada siswa untuk melihat seluruh foto presensi historis, mengecualikan foto anomali, atau mengunci Foto Master (Anchor)."
    >
        <div class="space-y-4">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
                <!-- Filter Pills -->
                <div class="flex items-center gap-1.5 overflow-x-auto no-scrollbar pb-1 md:pb-0">
                    @php
                        $tabs = [
                            'all' => ['Semua Siswa', $totalPlacements],
                            'ready' => ['Siap', $readyCount],
                            'needs_review' => ['Perlu Review Anomali', $reviewCount],
                            'uncalibrated' => ['Belum Layak', $uncalibratedCount],
                        ];
                    @endphp
                    @foreach($tabs as $tabKey => [$tabLabel, $tabCount])
                        <a href="{{ route('adminsekolah.face-calibration', ['status' => $tabKey, 'search' => $search]) }}"
                           class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold transition-colors {{ $statusFilter === $tabKey ? 'bg-[#0B2B25] text-[#C6F26B]' : 'bg-slate-100 hover:bg-slate-200 text-slate-700' }}">
                            <span>{{ $tabLabel }}</span>
                            <span class="px-1.5 py-0.2 rounded-full text-[10px] {{ $statusFilter === $tabKey ? 'bg-white/15 text-white' : 'bg-white text-slate-600' }}">{{ $tabCount }}</span>
                        </a>
                    @endforeach
                </div>

                <!-- Search Form -->
                <form method="GET" action="{{ route('adminsekolah.face-calibration') }}" class="flex items-center gap-2">
                    <input type="hidden" name="status" value="{{ $statusFilter }}">
                    <input type="text" name="search" value="{{ $search }}" placeholder="Cari nama siswa, NISN, kelas, DU/DI..."
                           class="w-full md:w-64 text-xs px-3.5 py-2 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 font-medium text-slate-900">
                    <button type="submit" class="px-3.5 py-2 rounded-xl text-xs font-bold bg-slate-900 hover:bg-slate-800 text-white transition-colors cursor-pointer">
                        Cari
                    </button>
                </form>
            </div>

            <!-- Table -->
            <div class="overflow-x-auto border border-slate-200/80 rounded-2xl">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200/80 text-[11px] font-extrabold text-slate-600 uppercase tracking-wider">
                            <th class="py-3 px-4">Foto Master &amp; Siswa</th>
                            <th class="py-3 px-4">Mitra DU/DI</th>
                            <th class="py-3 px-4">Status Kalibrasi</th>
                            <th class="py-3 px-4">Sampel &amp; Konsistensi</th>
                            <th class="py-3 px-4 text-right">Aksi Kurasi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse($placements as $spkl)
                            @php
                                $profile = $spkl->faceProfile;
                                $anchorUrl = $profile?->anchorSample?->photo_url;
                                $pStatus = $profile?->status ?? 'uncalibrated';
                            @endphp
                            <tr class="hover:bg-slate-50/70 transition-colors">
                                <td class="py-3 px-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-11 h-11 rounded-xl bg-slate-100 border border-slate-200 overflow-hidden shrink-0 flex items-center justify-center">
                                            @if($anchorUrl)
                                                <img src="{{ $anchorUrl }}" alt="Foto Master" class="w-full h-full object-cover cursor-pointer" onclick="openImageLightbox('{{ $anchorUrl }}')">
                                            @else
                                                <svg class="w-5 h-5 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                            @endif
                                        </div>
                                        <div class="min-w-0">
                                            <span class="font-extrabold text-slate-900 block truncate">{{ $spkl->student?->user?->name ?? 'Siswa' }}</span>
                                            <span class="text-[11px] text-slate-500 block">NISN: {{ $spkl->student?->nisn ?? '-' }} &bull; {{ $spkl->student?->class?->name ?? '-' }}</span>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3 px-4">
                                    <span class="font-bold text-slate-800 block truncate max-w-[200px]">{{ $spkl->company?->name ?? 'Belum Diplot' }}</span>
                                </td>
                                <td class="py-3 px-4">
                                    @if($pStatus === 'ready')
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                            Siap Verifikasi
                                        </span>
                                    @elseif($pStatus === 'needs_review')
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                            Perlu Review ({{ $spkl->outlier_samples_count }} Anomali)
                                        </span>
                                    @elseif($pStatus === 'no_valid_sample')
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                            Belum Ada Foto Layak
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200">
                                            Belum Dianalisis
                                        </span>
                                    @endif
                                </td>
                                <td class="py-3 px-4">
                                    <div class="space-y-0.5">
                                        <span class="font-bold text-slate-800 block">
                                            {{ $spkl->active_samples_count }} aktif / {{ $spkl->total_samples_count }} total foto
                                        </span>
                                        @if($profile?->consistency_score !== null)
                                            <span class="text-[11px] text-slate-500 block">Konsistensi internal: <strong>{{ number_format($profile->consistency_score, 1) }}%</strong></span>
                                        @else
                                            <span class="text-[11px] text-slate-400 block">Belum ada skor konsistensi</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="py-3 px-4 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button type="button"
                                                onclick="openStudentFaceModal({{ $spkl->id }})"
                                                class="px-3 py-1.5 rounded-xl bg-[#0B2B25] hover:bg-[#12382F] text-[#C6F26B] font-extrabold text-[11px] transition-colors cursor-pointer">
                                            Kelola Sampel
                                        </button>
                                        <form method="POST" action="{{ route('adminsekolah.face-calibration.student-recalculate', $spkl) }}" class="inline" onsubmit="saveFaceCalibrationScroll()">
                                            @csrf
                                            <input type="hidden" name="scan_new" value="1">
                                            <button type="submit" class="px-2.5 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-bold text-[11px] transition-colors cursor-pointer" title="Scan foto baru siswa ini & hitung ulang centroid">
                                                Hitung Ulang
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-10">
                                    <x-empty-state title="Tidak Ada Data Siswa" description="Tidak ditemukan siswa yang sesuai dengan filter pencarian ini." />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div>
                {{ $placements->links() }}
            </div>
        </div>
    </x-card>
</div>

<!-- Modal Kurasi Galeri Sampel Wajah Siswa -->
<div id="student-face-modal" onclick="if(event.target === this) closeStudentFaceModal()" class="hidden fixed inset-0 z-[80] bg-slate-950/70 backdrop-blur-xs flex items-center justify-center p-3 sm:p-4">
    <div class="bg-white w-full max-w-4xl rounded-3xl shadow-2xl max-h-[90dvh] flex flex-col border border-slate-200 overflow-hidden">
        <!-- Header -->
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/80 shrink-0">
            <div>
                <h3 class="text-sm sm:text-base font-extrabold text-slate-900" id="sfm-student-name">Galeri Sampel Wajah Siswa</h3>
                <p class="text-xs text-slate-500" id="sfm-student-meta">Memuat riwayat foto sampel...</p>
            </div>
            <button type="button" aria-label="Tutup modal" onclick="closeStudentFaceModal()" class="w-8 h-8 rounded-full bg-white hover:bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-500 cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <!-- Body -->
        <div id="sfm-modal-body" class="p-4 sm:p-6 overflow-y-auto space-y-4 text-xs">
            <div id="sfm-summary-bar" class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 flex flex-wrap items-center justify-between gap-3">
                <div class="space-y-0.5">
                    <span class="text-[11px] font-bold text-slate-800 block" id="sfm-profile-status">-</span>
                    <span class="text-[11px] text-slate-500 block">Foto berlabel merah (Anomali) otomatis dibuang dari profil wajah. Anda juga dapat mengunci 1 foto terbaik sebagai <strong>Anchor</strong> atau mengecualikan foto tertentu secara manual.</span>
                </div>
            </div>

            <div id="sfm-samples-grid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3.5">
                <!-- Cards rendered by JS -->
            </div>
        </div>

        <!-- Footer -->
        <div class="px-5 py-3.5 border-t border-slate-100 flex items-center justify-between bg-slate-50/60 shrink-0">
            <span class="text-[11px] text-slate-400">Setiap perubahan sampel langsung menghitung ulang centroid siswa secara instan.</span>
            <button type="button" onclick="closeStudentFaceModal()" class="py-2 px-4 rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-800 font-bold text-xs cursor-pointer">
                Tutup
            </button>
        </div>
    </div>
</div>

@push('scripts')
<script>
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
    const FACE_CAL_SCROLL_KEY = 'vt_face_cal_scroll_v1';
    let currentSpklId = null;
    let isMutatingSample = false;
    let hasMutatedInModal = false;

    function getMainScrollContainer() {
        return document.querySelector('main');
    }

    function saveFaceCalibrationScroll() {
        try {
            const mainEl = getMainScrollContainer();
            sessionStorage.setItem(FACE_CAL_SCROLL_KEY, JSON.stringify({
                url: window.location.pathname + window.location.search,
                mainTop: mainEl ? mainEl.scrollTop : 0,
                winY: window.scrollY || window.pageYOffset || 0,
                ts: Date.now(),
            }));
        } catch (e) {}
    }

    (function restoreFaceCalibrationScroll() {
        try {
            const raw = sessionStorage.getItem(FACE_CAL_SCROLL_KEY);
            if (!raw) return;
            sessionStorage.removeItem(FACE_CAL_SCROLL_KEY);

            const saved = JSON.parse(raw);
            if (!saved || saved.url !== (window.location.pathname + window.location.search)) return;
            if (Date.now() - (saved.ts || 0) > 20000) return;

            const applyScroll = () => {
                const mainEl = getMainScrollContainer();
                if (mainEl && typeof saved.mainTop === 'number' && saved.mainTop > 0) {
                    mainEl.scrollTop = saved.mainTop;
                }
                if (typeof saved.winY === 'number' && saved.winY > 0) {
                    window.scrollTo(0, saved.winY);
                }
            };

            applyScroll();
            requestAnimationFrame(applyScroll);
            window.addEventListener('load', applyScroll, { once: true });
        } catch (e) {}
    })();

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    // Live polling jika terdapat proses batch yang sedang berjalan
    (function initCalibrationPolling() {
        const box = document.getElementById('calibration-run-box');
        if (!box || box.dataset.runActive !== '1') return;

        const statusUrl = box.dataset.statusUrl;
        const timer = setInterval(() => {
            fetch(statusUrl, { headers: { 'Accept': 'application/json' } })
                .then(r => r.json())
                .then(payload => {
                    if (!payload || !payload.run) return;
                    const run = payload.run;
                    document.getElementById('run-status-pill').textContent = run.status;
                    document.getElementById('run-counter-text').textContent =
                        `${run.processed_photos} / ${run.total_photos} foto diproses • ${run.valid_samples} sampel valid`;
                    document.getElementById('run-progress-bar').style.width = `${run.progress_percent}%`;

                    if (run.status === 'completed' || run.status === 'failed') {
                        clearInterval(timer);
                        saveFaceCalibrationScroll();
                        window.location.reload();
                    }
                })
                .catch(() => {});
        }, 2500);
    })();

    function openStudentFaceModal(spklId) {
        currentSpklId = spklId;
        hasMutatedInModal = false;
        const modal = document.getElementById('student-face-modal');
        const grid = document.getElementById('sfm-samples-grid');
        const modalBody = document.getElementById('sfm-modal-body');
        if (modalBody) modalBody.scrollTop = 0;
        document.getElementById('sfm-student-name').textContent = 'Memuat Sampel Siswa...';
        document.getElementById('sfm-student-meta').textContent = 'Mohon tunggu sebentar';
        grid.innerHTML = '<div class="col-span-full py-10 text-center text-slate-400 font-semibold">Memuat riwayat foto sampel...</div>';
        modal.classList.remove('hidden');

        loadStudentSamples(spklId, false);
    }

    function closeStudentFaceModal() {
        document.getElementById('student-face-modal').classList.add('hidden');
        if (hasMutatedInModal) {
            hasMutatedInModal = false;
            saveFaceCalibrationScroll();
            window.location.reload();
        }
    }

    function loadStudentSamples(spklId, preserveModalScroll = false) {
        const modalBody = document.getElementById('sfm-modal-body');
        const savedModalScrollTop = (preserveModalScroll && modalBody) ? modalBody.scrollTop : 0;
        const url = "{{ route('adminsekolah.face-calibration.student-samples', ':id') }}".replace(':id', spklId);
        fetch(url, { headers: { 'Accept': 'application/json' } })
            .then(r => r.json())
            .then(data => {
                if (!data || !data.success) return;
                document.getElementById('sfm-student-name').textContent =
                    `${data.student.name} (NISN: ${data.student.nisn})`;
                document.getElementById('sfm-student-meta').textContent =
                    `${data.student.class_name} • ${data.student.company_name}`;

                const p = data.profile;
                const consText = p.consistency_score !== null ? ` • Konsistensi: ${p.consistency_score}%` : '';
                document.getElementById('sfm-profile-status').textContent =
                    `Status: ${p.status_label} (${p.samples_count} sampel aktif, ${p.outliers_count} anomali${consText})`;

                renderSamplesGrid(data.samples || []);

                if (preserveModalScroll && modalBody) {
                    requestAnimationFrame(() => {
                        modalBody.scrollTop = savedModalScrollTop;
                    });
                }
            });
    }

    function renderSamplesGrid(samples) {
        const grid = document.getElementById('sfm-samples-grid');
        if (!samples.length) {
            grid.innerHTML = '<div class="col-span-full py-10 text-center text-slate-400">Belum ada foto presensi yang terindeks untuk siswa ini. Klik "Hitung Ulang" pada baris siswa untuk memindai foto baru.</div>';
            return;
        }

        grid.innerHTML = samples.map(s => {
            const isReserveSample = !s.is_included && s.excluded_reason === 'window_limit';
            let statusBadge = '';
            if (s.is_anchor) {
                statusBadge = '<span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-[#0B2B25] text-[#C6F26B]">ANCHOR MASTER</span>';
            } else if (s.is_included) {
                statusBadge = '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">Aktif Digunakan</span>';
            } else if (isReserveSample) {
                statusBadge = `<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700 border border-slate-200">${escapeHtml(s.excluded_reason_label || 'Cadangan')}</span>`;
            } else {
                statusBadge = `<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">${escapeHtml(s.excluded_reason_label || 'Dikecualikan')}</span>`;
            }

            const sampleId = parseInt(s.id, 10) || 0;
            const simText = s.similarity_to_centroid !== null ? `${escapeHtml(s.similarity_to_centroid)}%` : '-';
            const sourceLabel = s.photo_source === 'checkout' ? 'Pulang' : 'Masuk';
            const isManuallyExcluded = s.excluded_reason === 'excluded_by_admin';
            const safePhotoUrl = s.photo_url ? escapeHtml(s.photo_url) : '';
            const safeDate = escapeHtml(s.captured_date);
            const safeQuality = escapeHtml(s.quality_score);
            const safeFaceCount = escapeHtml(s.face_count);
            const cardBorderClass = s.is_included
                ? 'border-slate-200 bg-white'
                : (isReserveSample ? 'border-slate-200 bg-slate-50/50' : 'border-rose-200/80 bg-rose-50/30');

            return `
                <div class="rounded-2xl border ${cardBorderClass} overflow-hidden flex flex-col shadow-2xs">
                    <div class="relative aspect-4/3 bg-slate-100 overflow-hidden">
                        ${safePhotoUrl ? `<img src="${safePhotoUrl}" data-lightbox-url="${safePhotoUrl}" alt="Sampel" class="w-full h-full object-cover cursor-pointer" onclick="openImageLightbox(this.dataset.lightboxUrl)">` : ''}
                        <div class="absolute top-2 left-2 flex flex-wrap gap-1">
                            ${statusBadge}
                        </div>
                        <span class="absolute bottom-2 right-2 px-2 py-0.5 rounded-md bg-slate-950/75 text-white text-[10px] font-mono font-bold">
                            ${safeDate} (${sourceLabel})
                        </span>
                    </div>
                    <div class="p-3 space-y-2.5 flex-1 flex flex-col justify-between">
                        <div class="grid grid-cols-3 gap-1.5 text-center bg-slate-50 p-2 rounded-xl border border-slate-100">
                            <div>
                                <span class="text-[9px] text-slate-400 uppercase font-bold block">Kemiripan</span>
                                <span class="font-mono font-extrabold ${s.similarity_to_centroid !== null && s.similarity_to_centroid < 55 ? 'text-rose-600' : 'text-slate-900'}">${simText}</span>
                            </div>
                            <div>
                                <span class="text-[9px] text-slate-400 uppercase font-bold block">Kualitas</span>
                                <span class="font-mono font-bold text-slate-800">${safeQuality}</span>
                            </div>
                            <div>
                                <span class="text-[9px] text-slate-400 uppercase font-bold block">Wajah</span>
                                <span class="font-mono font-bold text-slate-800">${safeFaceCount}</span>
                            </div>
                        </div>

                        <div class="flex items-center gap-1.5">
                            ${s.has_valid_vector ? `
                                <button type="button" onclick="setSampleAnchor(${sampleId})" class="flex-1 py-1.5 px-2 rounded-xl text-[11px] font-bold border ${s.is_anchor ? 'bg-amber-50 text-amber-800 border-amber-200' : 'bg-white hover:bg-slate-50 text-slate-700 border-slate-200'} cursor-pointer">
                                    ${s.is_anchor ? 'Lepas Anchor' : 'Jadikan Anchor'}
                                </button>
                            ` : ''}
                            <button type="button" onclick="toggleSampleExclude(${sampleId}, '${isManuallyExcluded ? 'include' : 'exclude'}')" class="flex-1 py-1.5 px-2 rounded-xl text-[11px] font-bold ${isManuallyExcluded ? 'bg-emerald-600 hover:bg-emerald-700 text-white' : 'bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200'} cursor-pointer">
                                ${isManuallyExcluded ? 'Sertakan Lagi' : 'Kecualikan'}
                            </button>
                        </div>
                    </div>
                </div>
            `;
        }).join('');
    }

    function toggleSampleExclude(sampleId, action) {
        if (isMutatingSample) return;
        isMutatingSample = true;
        const url = "{{ route('adminsekolah.face-calibration.sample-toggle', ':id') }}".replace(':id', sampleId);
        fetch(url, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({ action }),
        })
        .then(async r => {
            const payload = await r.json().catch(() => ({}));
            if (r.ok) {
                hasMutatedInModal = true;
            } else if (payload.message) {
                alert(payload.message);
            }
        })
        .finally(() => {
            isMutatingSample = false;
            if (currentSpklId) loadStudentSamples(currentSpklId, true);
        });
    }

    function setSampleAnchor(sampleId) {
        if (isMutatingSample) return;
        isMutatingSample = true;
        const url = "{{ route('adminsekolah.face-calibration.sample-anchor', ':id') }}".replace(':id', sampleId);
        fetch(url, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
        })
        .then(async r => {
            const payload = await r.json().catch(() => ({}));
            if (r.ok) {
                hasMutatedInModal = true;
            } else if (payload.message) {
                alert(payload.message);
            }
        })
        .finally(() => {
            isMutatingSample = false;
            if (currentSpklId) loadStudentSamples(currentSpklId, true);
        });
    }
</script>
@endpush
@endsection
