@extends('layouts.app')

@section('page_title', 'Migrasi Data Siswa (ZIP)')
@section('page_subtitle', 'Export & import presensi, foto selfie, jurnal harian, foto kegiatan, dan izin untuk 1 siswa antar server')

@section('content')
<div class="w-full space-y-6">

    <x-page-header
        title="Tools Export & Import Aktivitas Siswa (.ZIP)"
        subtitle="Pindahkan riwayat absensi, foto selfie privat, jurnal beserta foto & approvalnya untuk satu siswa dari server/domain lama ke server baru dalam 1 paket ZIP."
        badge="UTILITAS MIGRASI"
    >
        <a href="{{ route('adminsekolah.students') }}" class="inline-flex items-center justify-center font-bold rounded-xl transition-all shadow-xs cursor-pointer bg-slate-100 hover:bg-slate-200 text-slate-700 px-3 py-1.5 text-xs">
            <span>Kembali ke Daftar Siswa</span>
        </a>
    </x-page-header>

    @if(session('import_summary'))
        @php($sum = session('import_summary'))
        <div class="bg-emerald-50 border border-emerald-200 rounded-2xl p-4 shadow-2xs space-y-2">
            <div class="flex items-center justify-between gap-2">
                <h3 class="text-sm font-extrabold text-emerald-950">
                    Hasil Import: {{ $sum['student_name'] ?? '-' }}
                    @if(!empty($sum['student_nis']))
                        <span class="text-xs font-mono text-emerald-700">(NIS {{ $sum['student_nis'] }})</span>
                    @endif
                </h3>
                <x-badge variant="emerald" size="xs">Mode: {{ $sum['conflict_mode'] ?? '-' }}</x-badge>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-5 gap-2 text-xs">
                <div class="bg-white rounded-xl p-2.5 border border-emerald-100">
                    <p class="text-[10px] font-bold text-slate-400 uppercase">Presensi Baru</p>
                    <p class="text-base font-extrabold text-slate-900">{{ $sum['attendances_created'] ?? 0 }}</p>
                </div>
                <div class="bg-white rounded-xl p-2.5 border border-emerald-100">
                    <p class="text-[10px] font-bold text-slate-400 uppercase">Alfa Ditimpa</p>
                    <p class="text-base font-extrabold text-emerald-700">{{ $sum['attendances_alfa_replaced'] ?? 0 }}</p>
                </div>
                <div class="bg-white rounded-xl p-2.5 border border-emerald-100">
                    <p class="text-[10px] font-bold text-slate-400 uppercase">Presensi Diupdate</p>
                    <p class="text-base font-extrabold text-slate-900">{{ $sum['attendances_updated'] ?? 0 }}</p>
                </div>
                <div class="bg-white rounded-xl p-2.5 border border-emerald-100">
                    <p class="text-[10px] font-bold text-slate-400 uppercase">Jurnal Diproses</p>
                    <p class="text-base font-extrabold text-slate-900">{{ ($sum['journals_created'] ?? 0) + ($sum['journals_updated'] ?? 0) }}</p>
                </div>
                <div class="bg-white rounded-xl p-2.5 border border-emerald-100">
                    <p class="text-[10px] font-bold text-slate-400 uppercase">File Foto Pulih</p>
                    <p class="text-base font-extrabold text-indigo-700">{{ $sum['files_restored'] ?? 0 }}</p>
                </div>
            </div>
        </div>
    @endif

    <!-- Mobile Switcher: Export vs Import ZIP -->
    <div class="admin-mobile-flex items-center gap-1.5 p-1 rounded-2xl bg-slate-200/70 border border-slate-200">
        <button type="button" data-archive-tab="export" onclick="switchArchiveMobileTab('export')"
                class="archive-m-tab flex-1 py-2 px-3 rounded-xl text-xs font-extrabold bg-[#0B2B25] text-[#C6F26B] shadow-xs cursor-pointer">
            1. Export ZIP
        </button>
        <button type="button" data-archive-tab="import" onclick="switchArchiveMobileTab('import')"
                class="archive-m-tab flex-1 py-2 px-3 rounded-xl text-xs font-bold text-slate-600 cursor-pointer">
            2. Import ZIP
        </button>
    </div>

    <div class="admin-preview-stack grid grid-cols-1 lg:grid-cols-2 gap-5 sm:gap-6">

        {{-- CARD 1: EXPORT ZIP --}}
        <div id="archive-sec-export">
        <x-card title="1. Export Paket Siswa (.ZIP)" subtitle="Jalankan di server/domain lama untuk membungkus riwayat 1 siswa.">
            <form action="{{ route('adminsekolah.student-archive.export') }}" method="POST" class="space-y-4">
                @csrf

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Cari &amp; Pilih Siswa</label>
                    <input type="text" id="export-student-search" placeholder="Ketik nama, NIS, kelas, atau DU/DI untuk memfilter..."
                           oninput="filterStudentSelect('export-student-search', 'export-student-select')"
                           class="w-full text-xs px-3 py-2 mb-2 rounded-xl bg-white border border-slate-200 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 font-medium text-slate-900">
                    <select name="student_id" id="export-student-select" required size="6"
                            class="w-full text-xs p-1.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 font-medium text-slate-900">
                        @forelse($students as $s)
                            <option value="{{ $s->id }}" class="px-2 py-1.5 rounded-lg"
                                    data-search="{{ strtolower(($s->user->name ?? '') . ' ' . ($s->nis ?? '') . ' ' . ($s->class->name ?? '') . ' ' . ($s->activePkl->company->name ?? '')) }}">
                                {{ $s->user->name }} (NIS: {{ $s->nis ?: '-' }} &bull; {{ $s->class->name ?? '-' }}) — {{ $s->attendances_count }} absen, {{ $s->journals_count }} jurnal
                            </option>
                        @empty
                            <option disabled>Belum ada siswa terdaftar.</option>
                        @endforelse
                    </select>
                    <p class="text-[11px] text-slate-500 mt-1">Klik salah satu nama siswa pada daftar di atas.</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 p-3.5 rounded-2xl bg-slate-50 border border-slate-200/70">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Dari Tanggal (Opsional)</label>
                        <input type="date" name="start_date"
                               class="w-full text-xs p-2.5 rounded-xl bg-white border border-slate-200 font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Sampai Tanggal (Opsional)</label>
                        <input type="date" name="end_date"
                               class="w-full text-xs p-2.5 rounded-xl bg-white border border-slate-200 font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600">
                    </div>
                    <p class="sm:col-span-2 text-[10.5px] text-slate-500">Kosongkan tanggal untuk mengekspor seluruh riwayat PKL siswa tersebut.</p>
                </div>

                <div class="p-3 rounded-xl bg-emerald-50/70 border border-emerald-100 text-[11px] text-emerald-900 space-y-1">
                    <p class="font-bold">Isi Paket ZIP:</p>
                    <p>`manifest.json` (data presensi, jurnal, CP, approval, izin) + seluruh berkas selfie &amp; foto jurnal di disk privat.</p>
                </div>

                <div class="flex justify-end pt-2">
                    <x-button type="submit" variant="primary" size="md">
                        <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                        <span>Download Paket ZIP</span>
                    </x-button>
                </div>
            </form>
        </x-card>
        </div>

        {{-- CARD 2: IMPORT ZIP --}}
        <div id="archive-sec-import" data-mobile-tab-hidden="1">
        <x-card title="2. Import Paket Siswa (.ZIP)" subtitle="Jalankan di server/domain baru untuk memulihkan data siswa ke penempatan aktif.">
            <form action="{{ route('adminsekolah.student-archive.import') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                @csrf

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Upload File Arsip (.zip)</label>
                    <input type="file" name="archive" accept=".zip,application/zip" required
                           class="w-full text-xs p-2.5 rounded-xl bg-slate-50 border border-dashed border-slate-300 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-emerald-950 file:text-lime-300 hover:file:bg-emerald-900 cursor-pointer">
                    <p class="text-[10.5px] text-slate-500 mt-1">Maksimal 50 MB. Hanya menerima paket ZIP hasil export VocaTrack.</p>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5">Target Siswa di Server Ini</label>
                    <input type="text" id="import-student-search" placeholder="Opsional: filter nama atau NIS jika ingin target manual..."
                           oninput="filterStudentSelect('import-student-search', 'import-student-select', true)"
                           class="w-full text-xs px-3 py-2 mb-2 rounded-xl bg-white border border-slate-200 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 font-medium text-slate-900">
                    <select name="student_id" id="import-student-select"
                            class="w-full text-xs p-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 font-semibold text-slate-900">
                        <option value="" data-always-show="1">Otomatis Cocokkan NIS / Email dari ZIP (Direkomendasikan)</option>
                        @foreach($students as $s)
                            <option value="{{ $s->id }}"
                                    data-search="{{ strtolower(($s->user->name ?? '') . ' ' . ($s->nis ?? '') . ' ' . ($s->class->name ?? '') . ' ' . ($s->activePkl->company->name ?? '')) }}">
                                {{ $s->user->name }} (NIS: {{ $s->nis ?: '-' }} &bull; {{ $s->class->name ?? '-' }}{{ $s->activePkl?->company ? ' — ' . $s->activePkl->company->name : '' }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="space-y-2">
                    <label class="block text-xs font-bold text-slate-700">Penanganan Jika Tanggal Sudah Ada di Server Ini</label>
                    <label class="flex items-start gap-2.5 p-2.5 rounded-xl bg-emerald-50/70 border border-emerald-200/80 cursor-pointer">
                        <input type="radio" name="conflict_mode" value="overwrite_alfa" checked class="mt-0.5 text-emerald-700 focus:ring-emerald-600">
                        <span class="text-xs">
                            <span class="font-bold text-slate-900 block">Isi Tanggal Kosong &amp; Timpa Status ALFA (Direkomendasikan)</span>
                            <span class="text-[11px] text-slate-600">Otomatis menggantikan status alfa tercetak cron di server baru dengan presensi asli dari ZIP, tanpa menimpa presensi hadir yang sudah ada.</span>
                        </span>
                    </label>
                    <label class="flex items-start gap-2.5 p-2.5 rounded-xl bg-slate-50 border border-slate-200 cursor-pointer">
                        <input type="radio" name="conflict_mode" value="overwrite_all" class="mt-0.5 text-emerald-700 focus:ring-emerald-600">
                        <span class="text-xs">
                            <span class="font-bold text-slate-900 block">Timpa Semua Data pada Tanggal yang Sama</span>
                            <span class="text-[11px] text-slate-600">Menyamakan penuh presensi, jurnal, foto, dan izin pada tanggal yang sama sesuai isi file ZIP.</span>
                        </span>
                    </label>
                    <label class="flex items-start gap-2.5 p-2.5 rounded-xl bg-slate-50 border border-slate-200 cursor-pointer">
                        <input type="radio" name="conflict_mode" value="skip_existing" class="mt-0.5 text-emerald-700 focus:ring-emerald-600">
                        <span class="text-xs">
                            <span class="font-bold text-slate-900 block">Lewati Tanggal yang Sudah Terisi</span>
                            <span class="text-[11px] text-slate-600">Hanya menambahkan tanggal yang benar-benar belum ada catatannya sama sekali.</span>
                        </span>
                    </label>
                </div>

                <div class="flex justify-end pt-2">
                    <x-button type="submit" variant="primary" size="md">
                        <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                        <span>Import &amp; Pulihkan ZIP</span>
                    </x-button>
                </div>
            </form>
        </x-card>
        </div>

    </div>

</div>

@push('scripts')
<script>
    function switchArchiveMobileTab(tab) {
        const exp = document.getElementById('archive-sec-export');
        const imp = document.getElementById('archive-sec-import');
        if (tab === 'import') {
            exp?.setAttribute('data-mobile-tab-hidden', '1');
            imp?.removeAttribute('data-mobile-tab-hidden');
        } else {
            imp?.setAttribute('data-mobile-tab-hidden', '1');
            exp?.removeAttribute('data-mobile-tab-hidden');
        }
        document.querySelectorAll('.archive-m-tab').forEach(btn => {
            const active = btn.dataset.archiveTab === tab;
            btn.className = active
                ? 'archive-m-tab flex-1 py-2 px-3 rounded-xl text-xs font-extrabold bg-[#0B2B25] text-[#C6F26B] shadow-xs cursor-pointer'
                : 'archive-m-tab flex-1 py-2 px-3 rounded-xl text-xs font-bold text-slate-600 cursor-pointer';
        });
    }
    function filterStudentSelect(inputId, selectId, keepFirstOption = false) {
        const input = document.getElementById(inputId);
        const select = document.getElementById(selectId);
        if (!input || !select) return;

        const keyword = input.value.trim().toLowerCase();
        Array.from(select.options).forEach((option, index) => {
            if (keepFirstOption && index === 0 && option.dataset.alwaysShow === '1') {
                option.hidden = false;
                return;
            }
            const haystack = option.dataset.search || option.textContent.toLowerCase();
            option.hidden = keyword !== '' && !haystack.includes(keyword);
        });
    }
</script>
@endpush
@endsection
