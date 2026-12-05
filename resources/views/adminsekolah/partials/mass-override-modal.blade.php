{{-- Modal Override Presensi Massal (Darurat Gangguan) — Khusus Admin Sekolah --}}
@php
    $activeMassOverrides = $massOverrideHistory->filter(fn ($item) => !$item->isRevoked());
@endphp

<div
    id="modal-mass-override"
    onclick="if(event.target === this) closeMassOverrideModal()"
    class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-3 sm:p-4 overflow-y-auto"
>
    <div class="bg-white w-full max-w-2xl rounded-3xl p-4 sm:p-6 shadow-2xl border border-slate-100 my-0 sm:my-8 space-y-5 max-h-[92dvh] overflow-y-auto">
        {{-- Header --}}
        <div class="flex items-start justify-between gap-3 pb-3 border-b border-slate-100">
            <div class="space-y-1">
                <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-rose-50 border border-rose-200 text-rose-700 text-[10px] font-extrabold uppercase tracking-wider">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    <span>Aksi Darurat Admin Sekolah</span>
                </div>
                <h3 class="text-base sm:text-lg font-extrabold text-slate-900 tracking-tight">
                    Override Presensi Massal
                </h3>
                <p class="text-xs text-slate-500">
                    Anulir / override absen masuk, pulang, atau seharian secara massal saat terjadi gangguan. Hanya memproses siswa yang dijadwalkan bekerja pada hari tersebut (jadwal DU/DI, shift, libur &amp; izin diperiksa otomatis).
                </p>
            </div>
            <button
                type="button"
                onclick="closeMassOverrideModal()"
                class="p-1.5 text-slate-400 hover:text-slate-600 rounded-xl hover:bg-slate-100 transition-colors cursor-pointer shrink-0"
                aria-label="Tutup modal"
            >
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        {{-- Info Jurnal Wajib Tetap Diisi --}}
        <div class="p-3 rounded-2xl bg-indigo-50/80 border border-indigo-200/80 text-indigo-900 text-xs flex items-start gap-2.5">
            <svg class="w-4 h-4 text-indigo-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <div>
                <span class="font-bold">Jurnal Harian Tetap Wajib Diisi:</span>
                Siswa yang di-override akan tercatat berstatus <span class="font-bold">Hadir</span> sehingga tetap dapat dan wajib mengisi jurnal harian. Siswa yang sudah absen normal tidak akan ditimpa.
            </div>
        </div>

        {{-- Form Override Massal --}}
        <form id="mass-override-form" method="POST" action="{{ route('adminsekolah.attendance-monitoring.mass-override.store') }}" class="space-y-4">
            @csrf

            {{-- Pilih Cakupan (Scope) --}}
            <div class="space-y-1.5">
                <label class="block text-xs font-bold text-slate-700">Cakupan Override Massal</label>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                    <label class="relative flex flex-col gap-1 p-3 rounded-2xl border border-slate-200 hover:border-[#0B2B25]/40 cursor-pointer transition-all has-[:checked]:border-[#0B2B25] has-[:checked]:bg-[#F5F9EE] has-[:checked]:ring-1 has-[:checked]:ring-[#0B2B25]/20">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-extrabold text-slate-900">Absen Masuk</span>
                            <input type="radio" name="scope" value="checkin" checked onchange="refreshMassOverridePreview()" class="text-[#0B2B25] focus:ring-[#0B2B25]">
                        </div>
                        <span class="text-[11px] text-slate-500 leading-snug">Untuk siswa wajib kerja yang belum check-in / alfa.</span>
                    </label>

                    <label class="relative flex flex-col gap-1 p-3 rounded-2xl border border-slate-200 hover:border-[#0B2B25]/40 cursor-pointer transition-all has-[:checked]:border-[#0B2B25] has-[:checked]:bg-[#F5F9EE] has-[:checked]:ring-1 has-[:checked]:ring-[#0B2B25]/20">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-extrabold text-slate-900">Absen Pulang</span>
                            <input type="radio" name="scope" value="checkout" onchange="refreshMassOverridePreview()" class="text-[#0B2B25] focus:ring-[#0B2B25]">
                        </div>
                        <span class="text-[11px] text-slate-500 leading-snug">Untuk siswa yang sudah masuk namun belum check-out.</span>
                    </label>

                    <label class="relative flex flex-col gap-1 p-3 rounded-2xl border border-slate-200 hover:border-[#0B2B25]/40 cursor-pointer transition-all has-[:checked]:border-[#0B2B25] has-[:checked]:bg-[#F5F9EE] has-[:checked]:ring-1 has-[:checked]:ring-[#0B2B25]/20">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-extrabold text-slate-900">Seharian Penuh</span>
                            <input type="radio" name="scope" value="full" onchange="refreshMassOverridePreview()" class="text-[#0B2B25] focus:ring-[#0B2B25]">
                        </div>
                        <span class="text-[11px] text-slate-500 leading-snug">Override masuk &amp; pulang sekaligus (yang sudah masuk dilengkapi pulang).</span>
                    </label>
                </div>
            </div>

            {{-- Tanggal & Filter Target --}}
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label for="mo-date" class="block text-xs font-bold text-slate-700 mb-1">Tanggal</label>
                    <input
                        id="mo-date"
                        type="date"
                        name="date"
                        value="{{ $date }}"
                        max="{{ now()->toDateString() }}"
                        required
                        onchange="refreshMassOverridePreview()"
                        class="w-full rounded-xl border-slate-200 text-xs font-semibold text-slate-800 focus:border-[#0B2B25] focus:ring-[#0B2B25]"
                    >
                </div>
                <div>
                    <label for="mo-major" class="block text-xs font-bold text-slate-700 mb-1">Filter Jurusan (Opsional)</label>
                    <select
                        id="mo-major"
                        name="major_id"
                        onchange="refreshMassOverridePreview()"
                        class="w-full rounded-xl border-slate-200 text-xs font-semibold text-slate-800 focus:border-[#0B2B25] focus:ring-[#0B2B25]"
                    >
                        <option value="">Semua Jurusan</option>
                        @foreach($majors as $major)
                            <option value="{{ $major->id }}" @selected((string) request('major_id') === (string) $major->id)>
                                {{ $major->code ? $major->code . ' — ' : '' }}{{ $major->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="mo-company" class="block text-xs font-bold text-slate-700 mb-1">Filter DU/DI (Opsional)</label>
                    <select
                        id="mo-company"
                        name="company_id"
                        onchange="refreshMassOverridePreview()"
                        class="w-full rounded-xl border-slate-200 text-xs font-semibold text-slate-800 focus:border-[#0B2B25] focus:ring-[#0B2B25]"
                    >
                        <option value="">Semua DU/DI</option>
                        @foreach($allCompanies as $company)
                            <option value="{{ $company->id }}" @selected((string) request('company_id') === (string) $company->id)>
                                {{ $company->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            {{-- Jam Custom Opsional --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 p-3 rounded-2xl bg-slate-50 border border-slate-200/80">
                <div id="mo-checkin-time-wrap">
                    <label for="mo-checkin-time" class="block text-[11px] font-bold text-slate-700 mb-1">
                        Jam Masuk Manual <span class="font-normal text-slate-400">(opsional)</span>
                    </label>
                    <input
                        id="mo-checkin-time"
                        type="time"
                        name="custom_checkin_time"
                        class="w-full rounded-xl border-slate-200 text-xs font-semibold text-slate-800 focus:border-[#0B2B25] focus:ring-[#0B2B25]"
                    >
                    <p class="mt-1 text-[10.5px] text-slate-500">Kosongkan agar otomatis mengikuti jam mulai shift/jadwal masing-masing siswa.</p>
                </div>
                <div id="mo-checkout-time-wrap" class="hidden">
                    <label for="mo-checkout-time" class="block text-[11px] font-bold text-slate-700 mb-1">
                        Jam Pulang Manual <span class="font-normal text-slate-400">(opsional)</span>
                    </label>
                    <input
                        id="mo-checkout-time"
                        type="time"
                        name="custom_checkout_time"
                        class="w-full rounded-xl border-slate-200 text-xs font-semibold text-slate-800 focus:border-[#0B2B25] focus:ring-[#0B2B25]"
                    >
                    <p class="mt-1 text-[10.5px] text-slate-500">Kosongkan agar otomatis mengikuti jam pulang shift/jadwal masing-masing siswa.</p>
                </div>
            </div>

            {{-- Live Preview Dampak --}}
            <div id="mo-preview-box" class="rounded-2xl border border-slate-200 p-3.5 bg-white space-y-2.5">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-extrabold text-slate-800">Pratinjau Dampak Jadwal &amp; Shift</span>
                    <span id="mo-preview-status" class="text-[11px] font-semibold text-slate-400">Memuat...</span>
                </div>

                <div class="grid grid-cols-3 gap-2 text-center">
                    <div class="p-2 rounded-xl bg-emerald-50 border border-emerald-200/70">
                        <div id="mo-stat-affected" class="text-lg font-extrabold text-emerald-700">-</div>
                        <div class="text-[10.5px] font-bold text-emerald-700/80">Akan Di-override</div>
                    </div>
                    <div class="p-2 rounded-xl bg-slate-50 border border-slate-200/80">
                        <div id="mo-stat-skipped" class="text-lg font-extrabold text-slate-700">-</div>
                        <div class="text-[10.5px] font-bold text-slate-500">Otomatis Dilewati</div>
                    </div>
                    <div class="p-2 rounded-xl bg-indigo-50 border border-indigo-200/70">
                        <div id="mo-stat-total" class="text-lg font-extrabold text-indigo-700">-</div>
                        <div class="text-[10.5px] font-bold text-indigo-700/80">Total Siswa Aktif</div>
                    </div>
                </div>

                <div id="mo-breakdown-pills" class="flex flex-wrap gap-1.5 text-[10.5px]"></div>

                <div id="mo-sample-wrap" class="hidden pt-2 border-t border-slate-100 space-y-1">
                    <div class="text-[10.5px] font-bold text-slate-500">Contoh siswa wajib kerja yang akan diproses:</div>
                    <ul id="mo-sample-list" class="text-[11px] text-slate-600 space-y-0.5 max-h-28 overflow-y-auto"></ul>
                </div>
            </div>

            {{-- Alasan Gangguan --}}
            <div>
                <label for="mo-reason" class="block text-xs font-bold text-slate-700 mb-1">
                    Alasan Gangguan <span class="text-rose-600">*</span>
                </label>
                <textarea
                    id="mo-reason"
                    name="reason"
                    rows="2"
                    required
                    minlength="5"
                    maxlength="500"
                    placeholder="Contoh: Server/jaringan mengalami gangguan pada pukul 07.00–08.30 WIB sehingga siswa tidak dapat absen masuk."
                    class="w-full rounded-xl border-slate-200 text-xs text-slate-800 focus:border-[#0B2B25] focus:ring-[#0B2B25]"
                ></textarea>
            </div>

            {{-- Safety Guard Checkbox --}}
            <label class="flex items-start gap-2.5 p-3 rounded-2xl bg-rose-50/70 border border-rose-200/80 cursor-pointer">
                <input
                    id="mo-confirm-checkbox"
                    type="checkbox"
                    name="confirm_mass_override"
                    value="1"
                    required
                    onchange="updateMassOverrideSubmitState()"
                    class="mt-0.5 rounded border-rose-300 text-rose-600 focus:ring-rose-500"
                >
                <span class="text-[11.5px] font-semibold text-rose-900 leading-snug">
                    Saya mengonfirmasi terjadi gangguan dan menyetujui eksekusi override presensi massal ini. Aksi akan tercatat di Audit Log dan dapat dibatalkan (rollback) bila diperlukan.
                </span>
            </label>

            {{-- Actions --}}
            <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                <x-button type="button" variant="secondary" size="sm" onclick="closeMassOverrideModal()">
                    Batal
                </x-button>
                <x-button id="mo-submit-btn" type="submit" variant="danger" size="sm" disabled>
                    <svg class="w-4 h-4 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span id="mo-submit-label">Terapkan Override Massal</span>
                </x-button>
            </div>
        </form>

        {{-- Riwayat Override Massal pada Tanggal Terpilih --}}
        @if($massOverrideHistory->isNotEmpty())
            <div class="pt-4 border-t border-slate-200 space-y-2.5">
                <div class="flex items-center justify-between">
                    <h4 class="text-xs font-extrabold text-slate-800 uppercase tracking-wider">
                        Riwayat Override Massal ({{ \Carbon\Carbon::parse($date)->format('d/m/Y') }})
                    </h4>
                    <span class="text-[11px] font-semibold text-slate-500">
                        {{ $activeMassOverrides->count() }} aktif / {{ $massOverrideHistory->count() }} total
                    </span>
                </div>

                <div class="space-y-2 max-h-56 overflow-y-auto pr-1">
                    @foreach($massOverrideHistory as $batch)
                        <div class="p-3 rounded-2xl border {{ $batch->isRevoked() ? 'bg-slate-50 border-slate-200 opacity-75' : 'bg-amber-50/50 border-amber-200' }} text-xs space-y-1.5">
                            <div class="flex items-start justify-between gap-2">
                                <div class="space-y-0.5">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="font-extrabold text-slate-900">{{ $batch->scope_label }}</span>
                                        @if($batch->isRevoked())
                                            <span class="px-2 py-0.5 rounded-full bg-slate-200 text-slate-700 text-[10px] font-bold">Dibatalkan</span>
                                        @else
                                            <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-bold">Aktif</span>
                                        @endif
                                        @if($batch->major)
                                            <span class="px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-700 text-[10px] font-bold">Jurusan: {{ $batch->major->code ?: $batch->major->name }}</span>
                                        @endif
                                        @if($batch->company)
                                            <span class="px-2 py-0.5 rounded-full bg-sky-100 text-sky-700 text-[10px] font-bold">DU/DI: {{ $batch->company->name }}</span>
                                        @endif
                                    </div>
                                    <div class="text-[11px] text-slate-600">
                                        <strong>{{ $batch->affected_count }} siswa</strong> di-override ({{ $batch->skipped_count }} dilewati) • Oleh {{ $batch->createdBy?->name ?? 'Admin' }} pukul {{ $batch->created_at->format('H:i') }}
                                    </div>
                                    <div class="text-[11px] text-slate-700 italic">"{{ $batch->reason }}"</div>
                                    @if($batch->isRevoked())
                                        <div class="text-[10.5px] text-slate-500">
                                            Dibatalkan oleh {{ $batch->revokedBy?->name ?? 'Admin' }} pada {{ $batch->revoked_at->format('d/m/Y H:i') }}{{ $batch->revoke_reason ? ' — ' . $batch->revoke_reason : '' }}
                                        </div>
                                    @endif
                                </div>

                                @if(!$batch->isRevoked())
                                    <form
                                        method="POST"
                                        action="{{ route('adminsekolah.attendance-monitoring.mass-override.revoke', $batch) }}"
                                        onsubmit="return confirm('Batalkan batch override massal ini? Presensi siswa akan dikembalikan ke kondisi sebelum override (bukti selfie asli siswa tetap dipertahankan).')"
                                        class="shrink-0"
                                    >
                                        @csrf
                                        <x-button type="submit" variant="danger-outline" size="xs">
                                            Batalkan (Undo)
                                        </x-button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</div>

@push('scripts')
<script>
    (function () {
        const previewUrl = @json(route('adminsekolah.attendance-monitoring.mass-override.preview'));
        let lastPreviewAffected = 0;
        let previewAbortController = null;

        function getSelectedScope() {
            const checked = document.querySelector('#mass-override-form input[name="scope"]:checked');
            return checked ? checked.value : 'checkin';
        }

        function syncCustomTimeVisibility() {
            const scope = getSelectedScope();
            const checkinWrap = document.getElementById('mo-checkin-time-wrap');
            const checkoutWrap = document.getElementById('mo-checkout-time-wrap');
            if (!checkinWrap || !checkoutWrap) return;

            checkinWrap.classList.toggle('hidden', scope === 'checkout');
            checkoutWrap.classList.toggle('hidden', scope === 'checkin');
        }

        window.updateMassOverrideSubmitState = function () {
            const btn = document.getElementById('mo-submit-btn');
            const checkbox = document.getElementById('mo-confirm-checkbox');
            const label = document.getElementById('mo-submit-label');
            if (!btn || !checkbox) return;

            btn.disabled = !(checkbox.checked && lastPreviewAffected > 0);
            if (label) {
                label.textContent = lastPreviewAffected > 0
                    ? `Terapkan Override (${lastPreviewAffected} Siswa)`
                    : 'Tidak Ada Siswa Terdampak';
            }
        };

        window.refreshMassOverridePreview = function () {
            syncCustomTimeVisibility();

            const dateEl = document.getElementById('mo-date');
            const majorEl = document.getElementById('mo-major');
            const companyEl = document.getElementById('mo-company');
            const statusEl = document.getElementById('mo-preview-status');
            if (!dateEl || !statusEl) return;

            if (previewAbortController) {
                previewAbortController.abort();
            }
            previewAbortController = new AbortController();

            statusEl.textContent = 'Menghitung jadwal & shift...';
            statusEl.className = 'text-[11px] font-semibold text-slate-400';

            const params = new URLSearchParams({
                date: dateEl.value || '',
                scope: getSelectedScope(),
                major_id: majorEl ? majorEl.value : '',
                company_id: companyEl ? companyEl.value : '',
            });

            fetch(previewUrl + '?' + params.toString(), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: previewAbortController.signal,
            })
                .then(async (res) => {
                    const data = await res.json();
                    if (!res.ok) {
                        const firstError = data?.message || 'Gagal memuat pratinjau.';
                        throw new Error(firstError);
                    }
                    return data;
                })
                .then((data) => {
                    lastPreviewAffected = Number(data.affected_count || 0);
                    document.getElementById('mo-stat-affected').textContent = String(lastPreviewAffected);
                    document.getElementById('mo-stat-skipped').textContent = String(data.skipped_count || 0);
                    document.getElementById('mo-stat-total').textContent = String(data.total_active || 0);

                    statusEl.textContent = data.is_school_holiday
                        ? 'Hari Libur Sekolah (hanya DU/DI kerja libur/override)'
                        : 'Jadwal & shift terverifikasi';
                    statusEl.className = data.is_school_holiday
                        ? 'text-[11px] font-bold text-sky-600'
                        : 'text-[11px] font-bold text-emerald-600';

                    const pillsEl = document.getElementById('mo-breakdown-pills');
                    pillsEl.innerHTML = '';
                    const labels = {
                        off_schedule: 'Off / Bukan Hari Kerja',
                        holiday: 'Libur Sekolah',
                        on_leave: 'Izin / Sakit / Dinas',
                        already_recorded: 'Sudah Tercatat',
                        missing_checkin: 'Belum Absen Masuk',
                        pkl_not_started: 'PKL Belum Mulai',
                        outside_period: 'Di Luar Periode',
                    };
                    const bd = data.breakdown || {};
                    Object.keys(labels).forEach((key) => {
                        const count = Number(bd[key] || 0);
                        if (count > 0) {
                            const span = document.createElement('span');
                            span.className = 'px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 font-semibold';
                            span.textContent = `${labels[key]}: ${count}`;
                            pillsEl.appendChild(span);
                        }
                    });

                    const sampleWrap = document.getElementById('mo-sample-wrap');
                    const sampleList = document.getElementById('mo-sample-list');
                    sampleList.innerHTML = '';
                    if (Array.isArray(data.sample_students) && data.sample_students.length > 0) {
                        data.sample_students.forEach((item) => {
                            const li = document.createElement('li');
                            li.textContent = `• ${item.name} (${item.class}) — ${item.company} [${item.shift}] → ${item.action_label}`;
                            sampleList.appendChild(li);
                        });
                        if (lastPreviewAffected > data.sample_students.length) {
                            const moreLi = document.createElement('li');
                            moreLi.className = 'font-bold text-slate-500';
                            moreLi.textContent = `... dan ${lastPreviewAffected - data.sample_students.length} siswa lainnya.`;
                            sampleList.appendChild(moreLi);
                        }
                        sampleWrap.classList.remove('hidden');
                    } else {
                        sampleWrap.classList.add('hidden');
                    }

                    window.updateMassOverrideSubmitState();
                })
                .catch((err) => {
                    if (err.name === 'AbortError') return;
                    lastPreviewAffected = 0;
                    statusEl.textContent = err.message || 'Gagal memuat pratinjau';
                    statusEl.className = 'text-[11px] font-bold text-rose-600';
                    window.updateMassOverrideSubmitState();
                });
        };

        window.openMassOverrideModal = function () {
            const modal = document.getElementById('modal-mass-override');
            if (!modal) return;
            modal.classList.remove('hidden');
            window.refreshMassOverridePreview();
        };

        window.closeMassOverrideModal = function () {
            const modal = document.getElementById('modal-mass-override');
            if (!modal) return;
            modal.classList.add('hidden');
        };
    })();
</script>
@endpush
