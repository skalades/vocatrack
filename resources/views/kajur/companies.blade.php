@extends(\App\Services\DeviceService::teacherLayout())

@section('page_title', 'Mitra Perusahaan (DU/DI) Jurusan')
@section('page_subtitle', 'Kelola kemitraan dunia usaha & industri untuk jurusan ' . $major->name)
@section('hide_header', true)

@section('content')
@if(\App\Services\DeviceService::isTeacherMobile())
    @include('kajur.partials.companies-mobile')
@else
<div class="w-full space-y-6">

    <!-- Page Header -->
    <x-page-header 
        title="Mitra Perusahaan (DU/DI) Jurusan" 
        subtitle="Daftar mitra industri yang menerima siswa program keahlian {{ $major->name }} ({{ $major->code }})."
        badge="MANAJEMEN KAJUR"
    >
        <x-button type="button" variant="primary" size="sm" onclick="document.getElementById('modal-add-company').classList.remove('hidden')">
            <svg class="w-4 h-4 mr-1.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
            <span>+ Tambah Mitra DU/DI</span>
        </x-button>
    </x-page-header>

    <!-- Search & Filter Bar -->
    <x-card>
        <form method="GET" action="{{ route('kajur.companies') }}" class="flex flex-col sm:flex-row gap-3">
            <div class="relative flex-1">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama perusahaan, PIC, atau alamat..." 
                       class="w-full pl-9 pr-4 py-2.5 text-xs sm:text-sm rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 font-medium text-slate-900">
                <svg class="w-4 h-4 text-slate-400 absolute left-3 top-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            </div>
            <div class="flex items-center gap-2">
                <x-button type="submit" variant="secondary" size="md">
                    Cari
                </x-button>
                @if(request('search'))
                    <a href="{{ route('kajur.companies') }}" class="px-3 py-2 text-xs font-semibold text-slate-500 hover:text-slate-800 transition-colors">
                        Reset
                    </a>
                @endif
            </div>
        </form>
    </x-card>

    <!-- Companies List Grid -->
    @if($companies->isEmpty())
        <x-card>
            <x-empty-state 
                title="Belum Ada Mitra Perusahaan Terhubung" 
                description="Tambahkan mitra industri tempat siswa jurusan {{ $major->name }} melaksanakan Praktik Kerja Lapangan."
                actionLabel="+ Tambah Mitra Sekarang"
                actionClick="document.getElementById('modal-add-company').classList.remove('hidden')"
            />
        </x-card>
    @else
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($companies as $c)
                <div class="bg-white rounded-2xl p-5 border border-slate-200/80 hover:border-emerald-300 transition-all shadow-xs flex flex-col justify-between group">
                    <div class="space-y-3">
                        <div class="flex items-start justify-between gap-3">
                            @if($c->logo_url)
                                <div class="w-10 h-10 rounded-xl bg-white border border-slate-200/90 p-1 flex items-center justify-center shrink-0 overflow-hidden shadow-2xs">
                                    <img src="{{ $c->logo_url }}" alt="Logo {{ $c->name }}" class="w-full h-full object-contain">
                                </div>
                            @else
                                <div class="w-10 h-10 rounded-xl bg-emerald-50 border border-emerald-100 text-emerald-700 flex items-center justify-center font-bold text-sm shrink-0">
                                    {{ substr($c->name, 0, 2) }}
                                </div>
                            @endif
                            <div class="flex items-center gap-1">
                                <x-badge :variant="$c->work_days === '7_days' ? 'purple' : ($c->work_days === '6_days' ? 'indigo' : ($c->work_days === 'custom' ? 'amber' : 'blue'))" size="xs">
                                    {{ $c->work_days_label }}
                                </x-badge>
                                @if($c->gps_enabled)
                                    <span class="inline-flex items-center p-1 rounded-md bg-emerald-50 text-emerald-700 text-[10px] font-bold" title="Geofencing GPS Aktif ({{ $c->radius_meters }}m)">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/></svg>
                                    </span>
                                @endif
                            </div>
                        </div>

                        <div>
                            <h4 class="font-bold text-slate-900 text-sm group-hover:text-emerald-700 transition-colors line-clamp-1">
                                {{ $c->name }}
                            </h4>
                            <p class="text-xs text-slate-500 line-clamp-2 mt-1 leading-relaxed">
                                {{ $c->address }}
                            </p>
                        </div>

                        <div class="pt-3 border-t border-slate-100 space-y-1.5 text-xs text-slate-600">
                            <div class="flex items-center justify-between">
                                <span class="text-slate-400">PIC / HRD:</span>
                                <span class="font-semibold text-slate-900">{{ $c->contact_person }}</span>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="text-slate-400">Kontak:</span>
                                <span class="font-mono text-slate-800">{{ $c->phone }}</span>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="text-slate-400">Siswa Aktif:</span>
                                <span class="font-extrabold text-emerald-700">{{ $c->active_students_count }} Siswa</span>
                            </div>
                            @if($c->custom_work_hours_summary)
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-slate-400">Jam Khusus:</span>
                                    <span class="font-semibold text-emerald-700 text-[11px] text-right">{{ $c->custom_work_hours_summary }}</span>
                                </div>
                            @endif
                            <div class="flex items-center justify-between">
                                <span class="text-slate-400">Status PKL:</span>
                                <span class="inline-flex items-center text-[10.5px] {{ $c->is_pkl_started ? 'text-emerald-700 font-bold bg-emerald-50 px-1.5 py-0.5 rounded border border-emerald-200/60' : 'text-slate-600 font-bold bg-slate-100 px-1.5 py-0.5 rounded border border-slate-200' }}">
                                    <span class="w-1.5 h-1.5 rounded-full {{ $c->is_pkl_started ? 'bg-emerald-500' : 'bg-slate-400' }} mr-1 shrink-0"></span>
                                    {{ $c->is_pkl_started ? 'Sudah Mulai' : 'Belum Mulai' }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="pt-4 mt-4 border-t border-slate-100 flex items-center justify-end gap-2">
                        <a href="{{ route('kajur.companies.schedule', $c) }}"
                           class="px-2.5 py-1.5 text-xs font-semibold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 rounded-lg transition-colors">
                            Jadwal &amp; Shift
                        </a>
                        <button type="button" 
                                onclick="openEditCompanyModal({{ json_encode([
                                    'id' => $c->id,
                                    'name' => $c->name,
                                    'address' => $c->address,
                                    'contact_person' => $c->contact_person,
                                    'phone' => $c->phone,
                                    'logo_url' => $c->logo_url,
                                    'work_days' => $c->work_days,
                                    'custom_work_days' => $c->custom_work_days ?? [],
                                    'override_hours' => (bool) $c->override_hours,
                                    'flexible_shift_enabled' => (bool) $c->flexible_shift_enabled,
                                    'flexible_skip_auto_alfa' => (bool) $c->flexible_skip_auto_alfa,
                                    'custom_work_hours' => $c->custom_work_hours ?? [],
                                    'default_start_date' => $c->default_start_date?->format('Y-m-d'),
                                    'default_end_date' => $c->default_end_date?->format('Y-m-d'),
                                    'requires_industry_approval' => (bool) $c->requires_industry_approval,
                                    'is_pkl_started' => (bool) $c->is_pkl_started,
                                    'gps_enabled' => $c->gps_enabled,
                                    'latitude' => $c->latitude,
                                    'longitude' => $c->longitude,
                                    'radius_meters' => $c->radius_meters,
                                    'update_url' => route('kajur.companies.update', $c),
                                ]) }})"
                                class="px-2.5 py-1.5 text-xs font-semibold text-slate-600 hover:text-emerald-700 hover:bg-emerald-50 rounded-lg transition-colors cursor-pointer">
                            Edit Data
                        </button>

                        @if($c->active_students_count === 0)
                            <form action="{{ route('kajur.companies.destroy', $c) }}" method="POST" class="inline" onsubmit="return confirm('Lepas mitra {{ $c->name }} dari jurusan Anda?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="px-2.5 py-1.5 text-xs font-semibold text-rose-600 hover:bg-rose-50 rounded-lg transition-colors cursor-pointer">
                                    Hapus
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        <div class="pt-2">
            {{ $companies->links() }}
        </div>
    @endif

</div>
@endif

@php($isTeacherMobileModal = \App\Services\DeviceService::isTeacherMobile())

<!-- Modal Add Company (Dengan Fitur Buat Akun Pembimbing Lapangan Sekaligus) -->
<div id="modal-add-company" onclick="if(event.target === this) this.classList.add('hidden')"
     class="{{ $isTeacherMobileModal ? 'hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-3 sm:p-4' : 'hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4 overflow-y-auto' }}">
    <div class="{{ $isTeacherMobileModal ? 'bg-white w-full max-w-lg rounded-3xl p-5 sm:p-6 shadow-2xl border border-slate-100 max-h-[90dvh] flex flex-col' : 'bg-white w-full max-w-lg rounded-3xl p-6 shadow-2xl border border-slate-100 my-8' }}">
        <div class="flex items-center justify-between pb-3 mb-3 border-b border-slate-100 shrink-0">
            <div>
                <h3 class="text-base font-extrabold text-slate-900 tracking-tight">Tambah Mitra Perusahaan (DU/DI)</h3>
                <p class="text-xs text-slate-500 font-medium">Mitra otomatis ditautkan ke jurusan {{ $major->name }}</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-add-company').classList.add('hidden')" class="p-1.5 text-slate-400 hover:text-slate-600 rounded-xl hover:bg-slate-100 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        @if($isTeacherMobileModal)
            @include('kajur.partials.company-wizard-header', ['mode' => 'add', 'step2Label' => 'GPS, Status & Akun'])
        @endif

        <form action="{{ route('kajur.companies.store') }}" method="POST" enctype="multipart/form-data"
              class="{{ $isTeacherMobileModal ? 'flex flex-col flex-1 min-h-0' : 'space-y-4' }}">
            @csrf

            <div class="{{ $isTeacherMobileModal ? 'flex-1 overflow-y-auto space-y-4 pr-0.5' : 'space-y-4' }}">
                <div id="kajur-add-step-1" class="space-y-4">
                    <!-- Section 1: Profil Perusahaan -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">Nama Perusahaan / Instansi</label>
                        <input type="text" name="name" required placeholder="Contoh: PT Telkom Akses / Bengkel Astra" 
                               class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 font-bold text-slate-900">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">Alamat Lengkap Perusahaan</label>
                        <textarea name="address" rows="2" required placeholder="Alamat jalan, gedung, kota..." 
                                  class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 font-medium text-slate-900"></textarea>
                    </div>

                    <x-company-logo-field prefix="kajur-add" accent="emerald" />

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1.5">Penanggung Jawab (PIC / HRD)</label>
                            <input type="text" name="contact_person" required placeholder="Nama lengkap PIC" 
                                   class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 font-medium text-slate-900">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1.5">No. Telepon / WhatsApp</label>
                            <input type="text" name="phone" required placeholder="08xxxxxxxxxx" 
                                   class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 font-mono text-slate-900">
                        </div>
                    </div>

                    <x-company-schedule-fields prefix="kajur-add" accent="emerald" />
                    @include('kajur.partials.company-date-fields', ['startId' => 'add-default-start-date', 'endId' => 'add-default-end-date'])
                </div>

                <div id="kajur-add-step-2" @class(['space-y-4', 'hidden' => $isTeacherMobileModal])>
                    <!-- Section 2: Geofencing GPS (Opsional) -->
                    <div class="{{ $isTeacherMobileModal ? '' : 'pt-3 border-t border-slate-100' }}">
                <div class="flex items-center justify-between mb-2">
                    <label class="text-xs font-bold text-slate-700">Validasi Radius Presensi GPS</label>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="checkbox" name="gps_enabled" value="1" id="add-gps-toggle" onchange="document.getElementById('add-gps-inputs').classList.toggle('hidden', !this.checked)" class="sr-only peer">
                        <div class="w-9 h-5 bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-emerald-600"></div>
                    </label>
                </div>

                <div id="add-gps-inputs" class="hidden space-y-2.5 bg-slate-50 p-3 rounded-2xl border border-slate-200/60 text-xs">
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Latitude</label>
                            <input type="text" id="add-latitude" name="latitude" placeholder="-6.2088" class="w-full p-2 bg-white rounded-lg border border-slate-200 font-mono text-xs">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Longitude</label>
                            <input type="text" id="add-longitude" name="longitude" placeholder="106.8456" class="w-full p-2 bg-white rounded-lg border border-slate-200 font-mono text-xs">
                        </div>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Radius Toleransi (Meter)</label>
                        <input type="number" id="add-radius" name="radius_meters" value="100" min="10" max="5000" class="w-full p-2 bg-white rounded-lg border border-slate-200 font-mono text-xs">
                    </div>
                    <x-geofence-minimap-toggle
                        uid="kajur-create-company"
                        lat-input-id="add-latitude"
                        lng-input-id="add-longitude"
                        radius-input-id="add-radius"
                    />
                </div>
            </div>

            <!-- Status Pelaksanaan PKL -->
            <div class="pt-3 border-t border-slate-100">
                <div class="flex items-center justify-between">
                    <div class="pr-3">
                        <label class="text-xs font-bold text-slate-700 block">Status Pelaksanaan PKL</label>
                        <span class="text-[11px] text-slate-500 font-medium">Jika diaktifkan, siswa wajib menjalankan seluruh kewajiban sistem. Jika mati (posisi off), siswa dianulir/belum diwajibkan absen dan tidak tercatat alfa.</span>
                    </div>
                    <label class="relative inline-flex items-center cursor-pointer shrink-0">
                        <input type="checkbox" name="is_pkl_started" value="1" class="sr-only peer">
                        <div class="w-9 h-5 bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-emerald-600"></div>
                    </label>
                </div>
            </div>

            <!-- Verifikasi Jurnal oleh Industri -->
            <div class="pt-3 border-t border-slate-100">
                <div class="flex items-center justify-between">
                    <div class="pr-3">
                        <label class="text-xs font-bold text-slate-700 block">Verifikasi Jurnal oleh Industri</label>
                        <span class="text-[11px] text-slate-500 font-medium">Jika industri sibuk / tidak berkenan memverifikasi, matikan opsi ini agar jurnal langsung diverifikasi Guru Pembimbing.</span>
                    </div>
                    <label class="relative inline-flex items-center cursor-pointer shrink-0">
                        <input type="checkbox" name="requires_industry_approval" value="1" checked class="sr-only peer">
                        <div class="w-9 h-5 bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-emerald-600"></div>
                    </label>
                </div>
            </div>

            <!-- Section 3: Akun Mentor DU/DI (Opsional) -->
            <div class="pt-3 border-t border-slate-100">
                <h4 class="text-xs font-bold text-slate-700 mb-2">Akun Pembimbing Lapangan (DU/DI) <span class="text-slate-400 font-normal">(Opsional)</span></h4>
                <div class="space-y-2.5 bg-emerald-50/50 p-3 rounded-2xl border border-emerald-100 text-xs">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Nama Pembimbing</label>
                            <input type="text" name="supervisor_name" placeholder="Nama mentor industri" class="w-full p-2 bg-white rounded-lg border border-slate-200 text-xs font-medium">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Jabatan / Posisi</label>
                            <input type="text" name="supervisor_position" placeholder="Contoh: Senior Tech / Supervisor" class="w-full p-2 bg-white rounded-lg border border-slate-200 text-xs font-medium">
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Email Login</label>
                            <input type="email" name="supervisor_email" placeholder="mentor@perusahaan.com" class="w-full p-2 bg-white rounded-lg border border-slate-200 text-xs font-mono">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">No. WhatsApp</label>
                            <input type="text" name="supervisor_phone" placeholder="08xxxxxxxxxx" class="w-full p-2 bg-white rounded-lg border border-slate-200 text-xs font-mono">
                        </div>
                    </div>
                    <p class="text-[11px] text-slate-500">Kata sandi awal akun pembimbing otomatis diatur: <code class="font-bold text-emerald-800">password</code></p>
                </div>
            </div>
                </div>
            </div>

            @if($isTeacherMobileModal)
                @include('kajur.partials.company-wizard-footer', [
                    'mode' => 'add',
                    'modalId' => 'modal-add-company',
                    'submitLabel' => 'Simpan Mitra DU/DI',
                ])
            @else
                <div class="flex items-center justify-end space-x-2.5 pt-4 border-t border-slate-100">
                    <x-button type="button" variant="secondary" size="md" onclick="document.getElementById('modal-add-company').classList.add('hidden')">
                        Batal
                    </x-button>
                    <x-button type="submit" variant="primary" size="md">
                        Simpan Mitra DU/DI
                    </x-button>
                </div>
            @endif
        </form>
    </div>
</div>

<!-- Modal Edit Company -->
<div id="modal-edit-company" onclick="if(event.target === this) this.classList.add('hidden')"
     class="{{ $isTeacherMobileModal ? 'hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-3 sm:p-4' : 'hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4 overflow-y-auto' }}">
    <div class="{{ $isTeacherMobileModal ? 'bg-white w-full max-w-lg rounded-3xl p-5 sm:p-6 shadow-2xl border border-slate-100 max-h-[90dvh] flex flex-col' : 'bg-white w-full max-w-lg rounded-3xl p-6 shadow-2xl border border-slate-100 my-8' }}">
        <div class="flex items-center justify-between pb-3 mb-3 border-b border-slate-100 shrink-0">
            <div>
                <h3 class="text-base font-extrabold text-slate-900 tracking-tight">Edit Data Mitra Perusahaan</h3>
                <p class="text-xs text-slate-500 font-medium">Perbarui profil dan kontak perusahaan</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-edit-company').classList.add('hidden')" class="p-1.5 text-slate-400 hover:text-slate-600 rounded-xl hover:bg-slate-100 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        @if($isTeacherMobileModal)
            @include('kajur.partials.company-wizard-header', ['mode' => 'edit', 'step2Label' => 'GPS & Kebijakan'])
        @endif

        <form id="edit-company-form" method="POST" enctype="multipart/form-data"
              class="{{ $isTeacherMobileModal ? 'flex flex-col flex-1 min-h-0' : 'space-y-4' }}">
            @csrf
            @method('PUT')

            <div class="{{ $isTeacherMobileModal ? 'flex-1 overflow-y-auto space-y-4 pr-0.5' : 'space-y-4' }}">
                <div id="kajur-edit-step-1" class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">Nama Perusahaan / Instansi</label>
                        <input type="text" id="edit-name" name="name" required 
                               class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 font-bold text-slate-900">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">Alamat Lengkap Perusahaan</label>
                        <textarea id="edit-address" name="address" rows="2" required 
                                  class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 font-medium text-slate-900"></textarea>
                    </div>

                    <x-company-logo-field prefix="kajur-edit" accent="emerald" :showRemove="true" />

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1.5">Penanggung Jawab (PIC / HRD)</label>
                            <input type="text" id="edit-contact-person" name="contact_person" required 
                                   class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 font-medium text-slate-900">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1.5">No. Telepon / WhatsApp</label>
                            <input type="text" id="edit-phone" name="phone" required 
                                   class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-600 font-mono text-slate-900">
                        </div>
                    </div>

                    <x-company-schedule-fields prefix="kajur-edit" accent="emerald" />
                    @include('kajur.partials.company-date-fields', ['startId' => 'edit-default-start-date', 'endId' => 'edit-default-end-date'])
                </div>

                <div id="kajur-edit-step-2" @class(['space-y-4', 'hidden' => $isTeacherMobileModal])>
                    <!-- Geofencing GPS Edit -->
                    <div class="{{ $isTeacherMobileModal ? '' : 'pt-3 border-t border-slate-100' }}">
                <div class="flex items-center justify-between mb-2">
                    <label class="text-xs font-bold text-slate-700">Validasi Radius Presensi GPS</label>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="checkbox" name="gps_enabled" value="1" id="edit-gps-toggle" onchange="document.getElementById('edit-gps-inputs').classList.toggle('hidden', !this.checked)" class="sr-only peer">
                        <div class="w-9 h-5 bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-emerald-600"></div>
                    </label>
                </div>

                <div id="edit-gps-inputs" class="hidden space-y-2.5 bg-slate-50 p-3 rounded-2xl border border-slate-200/60 text-xs">
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Latitude</label>
                            <input type="text" id="edit-latitude" name="latitude" class="w-full p-2 bg-white rounded-lg border border-slate-200 font-mono text-xs">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Longitude</label>
                            <input type="text" id="edit-longitude" name="longitude" class="w-full p-2 bg-white rounded-lg border border-slate-200 font-mono text-xs">
                        </div>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Radius Toleransi (Meter)</label>
                        <input type="number" id="edit-radius" name="radius_meters" min="10" max="5000" class="w-full p-2 bg-white rounded-lg border border-slate-200 font-mono text-xs">
                    </div>
                    <x-geofence-minimap-toggle
                        uid="kajur-edit-company"
                        lat-input-id="edit-latitude"
                        lng-input-id="edit-longitude"
                        radius-input-id="edit-radius"
                    />
                </div>
            </div>

            <!-- Status Pelaksanaan PKL Edit -->
            <div class="pt-3 border-t border-slate-100">
                <div class="flex items-center justify-between">
                    <div class="pr-3">
                        <label class="text-xs font-bold text-slate-700 block">Status Pelaksanaan PKL</label>
                        <span class="text-[11px] text-slate-500 font-medium">Jika diaktifkan, siswa wajib menjalankan seluruh kewajiban sistem. Jika mati (posisi off), siswa dianulir/belum diwajibkan absen dan tidak tercatat alfa.</span>
                    </div>
                    <label class="relative inline-flex items-center cursor-pointer shrink-0">
                        <input type="checkbox" name="is_pkl_started" value="1" id="edit-is-pkl-started" class="sr-only peer">
                        <div class="w-9 h-5 bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-emerald-600"></div>
                    </label>
                </div>
            </div>

            <!-- Verifikasi Jurnal oleh Industri Edit -->
            <div class="pt-3 border-t border-slate-100">
                <div class="flex items-center justify-between">
                    <div class="pr-3">
                        <label class="text-xs font-bold text-slate-700 block">Verifikasi Jurnal oleh Industri</label>
                        <span class="text-[11px] text-slate-500 font-medium">Jika industri sibuk / tidak berkenan memverifikasi, matikan opsi ini agar jurnal langsung diverifikasi Guru Pembimbing.</span>
                    </div>
                    <label class="relative inline-flex items-center cursor-pointer shrink-0">
                        <input type="checkbox" name="requires_industry_approval" value="1" id="edit-requires-industry-approval" class="sr-only peer">
                        <div class="w-9 h-5 bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-emerald-600"></div>
                    </label>
                </div>
            </div>
                </div>
            </div>

            @if($isTeacherMobileModal)
                @include('kajur.partials.company-wizard-footer', [
                    'mode' => 'edit',
                    'modalId' => 'modal-edit-company',
                    'submitLabel' => 'Simpan Perubahan',
                ])
            @else
                <div class="flex items-center justify-end space-x-2.5 pt-4 border-t border-slate-100">
                    <x-button type="button" variant="secondary" size="md" onclick="document.getElementById('modal-edit-company').classList.add('hidden')">
                        Batal
                    </x-button>
                    <x-button type="submit" variant="primary" size="md">
                        Simpan Perubahan
                    </x-button>
                </div>
            @endif
        </form>
    </div>
</div>

@push('scripts')
<script>
    function setKajurCompanyWizardStep(mode, step) {
        const step1 = document.getElementById('kajur-' + mode + '-step-1');
        const step2 = document.getElementById('kajur-' + mode + '-step-2');
        const footer1 = document.getElementById('kajur-' + mode + '-footer-1');
        const footer2 = document.getElementById('kajur-' + mode + '-footer-2');
        const tab1 = document.getElementById('kajur-' + mode + '-tab-1');
        const tab2 = document.getElementById('kajur-' + mode + '-tab-2');
        if (!step1 || !step2 || !footer1 || !footer2) return;

        const isStep2 = step === 2;
        step1.classList.toggle('hidden', isStep2);
        step2.classList.toggle('hidden', !isStep2);
        footer1.classList.toggle('hidden', isStep2);
        footer2.classList.toggle('hidden', !isStep2);

        const activeTabCls = ['bg-[#0B2B25]', 'text-[#C6F26B]', 'font-extrabold', 'shadow-2xs'];
        const idleTabCls = ['text-slate-600', 'font-bold'];
        const activeBadgeCls = ['bg-[#C6F26B]', 'text-[#0B2B25]'];
        const idleBadgeCls = ['bg-slate-200', 'text-slate-600'];

        [
            [tab1, !isStep2],
            [tab2, isStep2],
        ].forEach(([tab, active]) => {
            if (!tab) return;
            activeTabCls.forEach(c => tab.classList.toggle(c, active));
            idleTabCls.forEach(c => tab.classList.toggle(c, !active));
            const badge = tab.querySelector('span:first-child');
            if (badge) {
                activeBadgeCls.forEach(c => badge.classList.toggle(c, active));
                idleBadgeCls.forEach(c => badge.classList.toggle(c, !active));
            }
        });

        const scrollBox = step1.parentElement;
        if (scrollBox) scrollBox.scrollTop = 0;

        if (isStep2 && window.VokaGeofenceMinimap) {
            window.VokaGeofenceMinimap.sync(mode === 'add' ? 'kajur-create-company' : 'kajur-edit-company');
        }
    }

    function goToKajurCompanyWizardStep(mode, targetStep) {
        if (targetStep === 2) {
            const step1 = document.getElementById('kajur-' + mode + '-step-1');
            if (step1) {
                const requiredFields = step1.querySelectorAll('input, textarea, select');
                for (const field of requiredFields) {
                    if (field.willValidate && !field.checkValidity()) {
                        field.reportValidity();
                        return;
                    }
                }
            }
        }
        setKajurCompanyWizardStep(mode, targetStep);
    }

    function openAddCompanyModal() {
        setKajurCompanyWizardStep('add', 1);
        if (window.populateCompanyLogoField) {
            window.populateCompanyLogoField('kajur-add', null);
        }
        document.getElementById('modal-add-company').classList.remove('hidden');
    }

    function openEditCompanyModal(data) {
        setKajurCompanyWizardStep('edit', 1);
        document.getElementById('edit-company-form').action = data.update_url;
        document.getElementById('edit-name').value = data.name;
        document.getElementById('edit-address').value = data.address;
        document.getElementById('edit-contact-person').value = data.contact_person;
        document.getElementById('edit-phone').value = data.phone;
        if (window.populateCompanyLogoField) {
            window.populateCompanyLogoField('kajur-edit', data.logo_url || null);
        }
        window.populateCompanyScheduleFields('kajur-edit', data);
        document.getElementById('edit-default-start-date').value = data.default_start_date || '';
        document.getElementById('edit-default-end-date').value = data.default_end_date || '';
        
        const pklStartedToggle = document.getElementById('edit-is-pkl-started');
        if (pklStartedToggle) {
            pklStartedToggle.checked = Boolean(data.is_pkl_started);
        }

        const industryToggle = document.getElementById('edit-requires-industry-approval');
        if (industryToggle) {
            industryToggle.checked = data.requires_industry_approval !== undefined ? Boolean(data.requires_industry_approval) : true;
        }

        const gpsToggle = document.getElementById('edit-gps-toggle');
        gpsToggle.checked = Boolean(data.gps_enabled);
        document.getElementById('edit-gps-inputs').classList.toggle('hidden', !gpsToggle.checked);
        document.getElementById('edit-latitude').value = data.latitude || '';
        document.getElementById('edit-longitude').value = data.longitude || '';
        document.getElementById('edit-radius').value = data.radius_meters || 100;
        if (window.VokaGeofenceMinimap) {
            window.VokaGeofenceMinimap.hide('kajur-edit-company');
            window.VokaGeofenceMinimap.sync('kajur-edit-company');
        }

        document.getElementById('modal-edit-company').classList.remove('hidden');
    }

    ['add', 'edit'].forEach((mode) => {
        const step1 = document.getElementById('kajur-' + mode + '-step-1');
        if (!step1) return;
        step1.addEventListener('invalid', () => {
            if (step1.classList.contains('hidden')) {
                setKajurCompanyWizardStep(mode, 1);
            }
        }, true);
    });
</script>
@endpush
@endsection
