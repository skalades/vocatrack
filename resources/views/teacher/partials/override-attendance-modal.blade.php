@php
    $overrideAction = $overrideAction ?? route('guru.attendance.override');
    $overrideStudents = $overrideStudents ?? ($myStudents ?? collect());
    $overrideRoleLabel = $overrideRoleLabel ?? 'Guru';
    $overrideTitle = $overrideTitle ?? 'Override Presensi Siswa Binaan';
    $overrideStudentLabel = $overrideStudentLabel ?? 'Nama Siswa Binaan';
    $overrideSelectPlaceholder = $overrideSelectPlaceholder ?? '-- Pilih Siswa Bimbingan --';
    $overrideStudentScopeNote = $overrideStudentScopeNote ?? 'Hanya menampilkan siswa yang aktif berada dalam bimbingan Anda.';
@endphp

<!-- Modal Override Presensi Siswa (Terpisah: Masuk/Status vs Pulang) -->
<div id="override-attendance-modal"
     onclick="if(event.target === this) closeOverrideAttendanceModal()"
     class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs items-center justify-center p-3 sm:p-4 transition-all duration-200"
     role="dialog"
     aria-modal="true"
     aria-labelledby="override-modal-title">
    <div class="bg-white rounded-3xl w-full max-w-lg shadow-2xl border border-slate-200 overflow-hidden animate-in fade-in zoom-in-95 duration-200 my-6 max-h-[92vh] flex flex-col">
        <!-- Header Modal -->
        <div class="px-5 sm:px-6 py-4 bg-slate-900 text-white flex items-center justify-between border-b border-slate-800 shrink-0">
            <div class="flex items-center gap-3 min-w-0 pr-2">
                <div class="w-9 h-9 rounded-2xl bg-indigo-500/20 border border-indigo-400/30 text-indigo-300 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                </div>
                <div class="min-w-0">
                    <h3 id="override-modal-title" class="text-sm sm:text-base font-extrabold tracking-tight text-white font-space truncate">
                        {{ $overrideTitle }}
                    </h3>
                    <p class="text-[11px] text-slate-400 font-medium truncate mt-0.5">
                        Solusi resmi saat siswa mengalami kendala perangkat (HP rusak, mati total, dll.)
                    </p>
                </div>
            </div>
            <button type="button"
                    onclick="closeOverrideAttendanceModal()"
                    aria-label="Tutup"
                    class="p-1.5 text-slate-400 hover:text-white rounded-xl hover:bg-slate-800 transition-colors cursor-pointer shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <!-- Form Modal -->
        <form id="override-attendance-form" action="{{ $overrideAction }}" method="POST" onsubmit="return validateOverrideModalForm()" class="p-5 sm:p-6 space-y-4 overflow-y-auto flex-1 custom-scrollbar">
            @csrf
            <input type="hidden" name="override_scope" id="override_scope" value="checkin">

            <!-- Tab Mode Override (Masuk/Status vs Absen Pulang) -->
            <div class="grid grid-cols-2 gap-1.5 p-1 rounded-2xl bg-slate-100 border border-slate-200/80">
                <button type="button" id="override-tab-checkin" onclick="setOverrideScope('checkin')"
                        class="py-2 px-3 rounded-xl text-xs font-extrabold transition-all cursor-pointer bg-indigo-600 text-white shadow-xs">
                    Override Masuk / Status
                </button>
                <button type="button" id="override-tab-checkout" onclick="setOverrideScope('checkout')"
                        class="py-2 px-3 rounded-xl text-xs font-extrabold transition-all cursor-pointer text-slate-600 hover:text-slate-900">
                    Override Absen Pulang
                </button>
            </div>

            <!-- 1. Pilih Siswa -->
            <div>
                <label for="override_student_pkl_id" class="block text-xs font-bold text-slate-800 mb-1.5">
                    {{ $overrideStudentLabel }} <span class="text-rose-500">*</span>
                </label>
                <select name="student_pkl_id" id="override_student_pkl_id" required
                        class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-semibold text-slate-900">
                    <option value="">{{ $overrideSelectPlaceholder }}</option>
                    @foreach($overrideStudents as $sp)
                        <option value="{{ $sp->id }}">
                            {{ $sp->student->user->name ?? 'Siswa' }} (NISN: {{ $sp->student->nisn ?? '-' }}) — {{ $sp->company->name ?? 'DU/DI' }}
                        </option>
                    @endforeach
                </select>
                <p class="text-[10.5px] text-slate-400 mt-1">{{ $overrideStudentScopeNote }}</p>
            </div>

            <!-- 2. Tanggal & Status Grid -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                <div>
                    <label for="override_date" class="block text-xs font-bold text-slate-800 mb-1.5">
                        Tanggal Presensi <span class="text-rose-500">*</span>
                    </label>
                    <input type="date" name="date" id="override_date"
                           max="{{ \Carbon\Carbon::today()->toDateString() }}"
                           value="{{ \Carbon\Carbon::today()->toDateString() }}" required
                           class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-semibold text-slate-900">
                    <p class="text-[10px] text-slate-400 mt-1">Maksimal hari ini.</p>
                </div>

                <!-- Status Kehadiran (Mode Masuk / Status) -->
                <div id="override-status-wrap">
                    <label for="override_status" class="block text-xs font-bold text-slate-800 mb-1.5">
                        Status Kehadiran <span class="text-rose-500">*</span>
                    </label>
                    <select name="status" id="override_status" required onchange="syncOverrideModalFields()"
                            class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-bold text-slate-900">
                        <option value="hadir">Hadir Tepat Waktu</option>
                        <option value="terlambat">Terlambat</option>
                        <option value="izin">Izin Resmi</option>
                        <option value="sakit">Sakit</option>
                        <option value="dinas_luar">Dinas Luar</option>
                        <option value="luar_kantor">WFH / Luar Kantor</option>
                        <option value="alfa">Alfa (Tanpa Keterangan)</option>
                    </select>
                </div>

                <!-- Ringkasan Masuk Read-Only (Mode Absen Pulang) -->
                <div id="override-checkout-context" class="hidden">
                    <span class="block text-xs font-bold text-slate-800 mb-1.5">Info Presensi Masuk</span>
                    <div class="px-3.5 py-2.5 rounded-xl bg-emerald-50/70 border border-emerald-200/80 text-xs font-semibold text-emerald-900">
                        <span id="override-checkout-context-text">Data masuk tidak diubah</span>
                    </div>
                    <p class="text-[10px] text-slate-400 mt-1">Hanya melengkapi jam pulang.</p>
                </div>
            </div>

            <!-- 3A. Jam Masuk (Mode Masuk / Status untuk status kerja) -->
            <div id="override-checkin-section" class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80">
                <label for="override_checkin_time_hour" class="block text-[11px] font-bold text-slate-700 mb-1">
                    Jam Masuk (WIB)
                </label>
                <x-time-24-input name="checkin_time" id="override_checkin_time" value="07:30" />
                <p class="text-[9.5px] text-slate-400 mt-1">Default 07:30 WIB jika hadir. Override pulang dilakukan terpisah melalui tombol Override Pulang.</p>
            </div>

            <!-- 3B. Jam Pulang (Khusus Mode Absen Pulang) -->
            <div id="override-checkout-section" class="hidden p-3.5 rounded-2xl bg-emerald-50/40 border border-emerald-200/80 space-y-1.5">
                <label for="override_checkout_time_hour" class="block text-[11px] font-bold text-slate-800">
                    Jam Pulang (WIB) <span class="text-rose-500">*</span>
                </label>
                <x-time-24-input name="checkout_time" id="override_checkout_time" value="" />
                <p id="override-checkout-error" class="hidden text-[11px] font-bold text-rose-600">Pilih jam pulang terlebih dahulu.</p>
                <p class="text-[9.5px] text-slate-500">Hanya siswa yang sudah presensi masuk (Hadir/Terlambat/Tugas Luar) dan belum absen pulang yang dapat di-override.</p>
            </div>

            <div id="override-nonworking-notice" class="hidden p-3.5 rounded-2xl bg-sky-50 border border-sky-200/80 text-xs text-sky-900 leading-relaxed">
                <div class="flex items-start gap-2.5">
                    <svg class="w-4 h-4 text-sky-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span id="override-nonworking-notice-text">Jam masuk dan jam pulang tidak diperlukan. Siswa tidak berkewajiban melakukan presensi maupun mengisi jurnal harian.</span>
                </div>
            </div>

            <!-- 4. Alasan Override / Bukti -->
            <div>
                <label for="override_reason" class="block text-xs font-bold text-slate-800 mb-1.5">
                    Alasan Override / Catatan {{ $overrideRoleLabel }} <span class="text-rose-500">*</span>
                </label>
                <textarea name="reason" id="override_reason" rows="3" required minlength="5" maxlength="255"
                          placeholder="Contoh: HP siswa rusak/mati total, siswa hadir fisik di lokasi DU/DI dan telah dikonfirmasi langsung oleh mentor lapangan..."
                          class="w-full text-xs sm:text-sm p-3 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-medium text-slate-900 leading-relaxed"></textarea>
                <div class="flex items-center gap-1.5 mt-1.5 text-[10.5px] text-slate-500">
                    <svg class="w-3.5 h-3.5 text-amber-500 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"/></svg>
                    <span>Setelah disimpan, tombol override untuk sisi ini akan terkunci dan tercatat resmi di log audit.</span>
                </div>
            </div>

            <!-- Footer Buttons -->
            <div class="flex items-center gap-2.5 pt-3 border-t border-slate-100">
                <button type="button"
                        onclick="closeOverrideAttendanceModal()"
                        class="flex-1 py-2.5 px-4 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs sm:text-sm font-bold transition-all cursor-pointer">
                    Batal
                </button>
                <button type="submit" id="override-submit-btn"
                        class="flex-1 py-2.5 px-4 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs sm:text-sm font-bold shadow-md shadow-indigo-600/20 transition-all cursor-pointer inline-flex items-center justify-center gap-1.5">
                    <svg class="w-4 h-4 stroke-[2.2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                    <span id="override-submit-label">Simpan Override Masuk</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function openOverrideAttendanceModal(studentPklId = null, date = null, status = 'hadir', checkinTime = '07:30', checkoutTime = '', scope = 'checkin') {
        const modal = document.getElementById('override-attendance-modal');
        if (!modal) return;

        const targetScope = scope === 'checkout' ? 'checkout' : 'checkin';

        const selectEl = document.getElementById('override_student_pkl_id');
        if (selectEl) {
            selectEl.value = studentPklId ? String(studentPklId) : '';
        }

        const dateEl = document.getElementById('override_date');
        if (dateEl) {
            const normalizedDate = date ? String(date).slice(0, 10) : '{{ \Carbon\Carbon::today()->toDateString() }}';
            dateEl.value = normalizedDate;
        }

        const statusEl = document.getElementById('override_status');
        if (statusEl) {
            statusEl.value = status || 'hadir';
        }

        const contextTextEl = document.getElementById('override-checkout-context-text');
        if (contextTextEl) {
            if (studentPklId && status) {
                const statusText = String(status).toUpperCase().replace('_', ' ');
                const inText = checkinTime ? `${checkinTime} WIB` : '-';
                contextTextEl.textContent = `${statusText} · Masuk ${inText}`;
            } else {
                contextTextEl.textContent = 'Data masuk tidak diubah';
            }
        }

        if (typeof window.setTime24Value === 'function') {
            window.setTime24Value('override_checkin_time', checkinTime || '07:30');
            window.setTime24Value('override_checkout_time', checkoutTime || '');
        } else {
            const inEl = document.getElementById('override_checkin_time');
            if (inEl) inEl.value = checkinTime || '07:30';
            const outEl = document.getElementById('override_checkout_time');
            if (outEl) outEl.value = checkoutTime || '';
        }

        const reasonEl = document.getElementById('override_reason');
        if (reasonEl) {
            reasonEl.value = '';
        }

        const errEl = document.getElementById('override-checkout-error');
        if (errEl) {
            errEl.classList.add('hidden');
        }

        setOverrideScope(targetScope);
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }

    function setOverrideScope(scope) {
        const targetScope = scope === 'checkout' ? 'checkout' : 'checkin';
        const scopeInput = document.getElementById('override_scope');
        const tabCheckin = document.getElementById('override-tab-checkin');
        const tabCheckout = document.getElementById('override-tab-checkout');
        const statusWrap = document.getElementById('override-status-wrap');
        const statusEl = document.getElementById('override_status');
        const contextWrap = document.getElementById('override-checkout-context');
        const checkinSection = document.getElementById('override-checkin-section');
        const checkoutSection = document.getElementById('override-checkout-section');
        const noticeEl = document.getElementById('override-nonworking-notice');
        const reasonEl = document.getElementById('override_reason');
        const submitBtn = document.getElementById('override-submit-btn');
        const submitLabel = document.getElementById('override-submit-label');

        if (scopeInput) scopeInput.value = targetScope;

        const isCheckout = targetScope === 'checkout';

        if (tabCheckin && tabCheckout) {
            if (isCheckout) {
                tabCheckin.className = 'py-2 px-3 rounded-xl text-xs font-extrabold transition-all cursor-pointer text-slate-600 hover:text-slate-900';
                tabCheckout.className = 'py-2 px-3 rounded-xl text-xs font-extrabold transition-all cursor-pointer bg-emerald-600 text-white shadow-xs';
            } else {
                tabCheckin.className = 'py-2 px-3 rounded-xl text-xs font-extrabold transition-all cursor-pointer bg-indigo-600 text-white shadow-xs';
                tabCheckout.className = 'py-2 px-3 rounded-xl text-xs font-extrabold transition-all cursor-pointer text-slate-600 hover:text-slate-900';
            }
        }

        if (statusWrap) statusWrap.classList.toggle('hidden', isCheckout);
        if (statusEl) {
            statusEl.disabled = isCheckout;
            statusEl.required = !isCheckout;
        }
        if (contextWrap) contextWrap.classList.toggle('hidden', !isCheckout);
        if (checkoutSection) checkoutSection.classList.toggle('hidden', !isCheckout);

        if (isCheckout) {
            if (checkinSection) checkinSection.classList.add('hidden');
            if (noticeEl) noticeEl.classList.add('hidden');
            if (reasonEl) {
                reasonEl.placeholder = 'Contoh: HP siswa habis baterai/rusak saat jam pulang, telah dikonfirmasi pulang oleh mentor DU/DI...';
            }
            if (submitLabel) submitLabel.textContent = 'Simpan Override Pulang';
            if (submitBtn) {
                submitBtn.classList.remove('bg-indigo-600', 'hover:bg-indigo-700', 'shadow-indigo-600/20');
                submitBtn.classList.add('bg-emerald-600', 'hover:bg-emerald-700', 'shadow-emerald-600/20');
            }
        } else {
            if (reasonEl) {
                reasonEl.placeholder = 'Contoh: HP siswa rusak/mati total, siswa hadir fisik di lokasi DU/DI dan telah dikonfirmasi langsung oleh mentor lapangan...';
            }
            if (submitLabel) submitLabel.textContent = 'Simpan Override Masuk';
            if (submitBtn) {
                submitBtn.classList.remove('bg-emerald-600', 'hover:bg-emerald-700', 'shadow-emerald-600/20');
                submitBtn.classList.add('bg-indigo-600', 'hover:bg-indigo-700', 'shadow-indigo-600/20');
            }
            syncOverrideModalFields();
        }
    }

    function syncOverrideModalFields() {
        const scope = document.getElementById('override_scope')?.value || 'checkin';
        if (scope === 'checkout') return;

        const statusEl = document.getElementById('override_status');
        const checkinSection = document.getElementById('override-checkin-section');
        const noticeEl = document.getElementById('override-nonworking-notice');
        const noticeTextEl = document.getElementById('override-nonworking-notice-text');
        if (!statusEl || !checkinSection) return;

        const status = statusEl.value || 'hadir';
        const isNonWorking = ['izin', 'sakit', 'alfa'].includes(status);

        checkinSection.classList.toggle('hidden', isNonWorking);
        if (noticeEl) {
            noticeEl.classList.toggle('hidden', !isNonWorking);
        }
        if (noticeTextEl && isNonWorking) {
            noticeTextEl.textContent = status === 'alfa'
                ? 'Jam masuk dan jam pulang tidak diperlukan untuk status Alfa (Tanpa Keterangan).'
                : 'Jam masuk dan jam pulang tidak diperlukan. Siswa dengan status Izin atau Sakit tidak berkewajiban melakukan presensi maupun mengisi jurnal harian.';
        }

        if (typeof window.setTime24Value === 'function') {
            if (isNonWorking) {
                window.setTime24Value('override_checkin_time', '');
            } else {
                const currentIn = document.getElementById('override_checkin_time')?.value;
                if (!currentIn) {
                    window.setTime24Value('override_checkin_time', '07:30');
                }
            }
        }
    }

    function validateOverrideModalForm() {
        const scope = document.getElementById('override_scope')?.value || 'checkin';
        const errEl = document.getElementById('override-checkout-error');
        if (scope === 'checkout') {
            const outVal = document.getElementById('override_checkout_time')?.value || '';
            if (!outVal) {
                if (errEl) errEl.classList.remove('hidden');
                document.getElementById('override_checkout_time_hour')?.focus();
                return false;
            }
        }
        if (errEl) errEl.classList.add('hidden');
        return true;
    }

    function closeOverrideAttendanceModal() {
        const modal = document.getElementById('override-attendance-modal');
        if (modal) {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }
    }
</script>
