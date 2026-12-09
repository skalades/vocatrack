<!-- Reusable Modal Verifikasi & Koreksi Shift Fleksibel (Lintas Peran: DU/DI, Guru, Kajur, Admin) -->
<div id="modal-shift-verify"
     onclick="if (event.target === this) closeShiftVerifyModal()"
     class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4 overflow-y-auto">
    <div class="bg-white w-full max-w-lg rounded-3xl p-5 sm:p-6 shadow-2xl border border-slate-100 space-y-4">
        <div class="flex items-start justify-between gap-3 pb-3 border-b border-slate-100">
            <div>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-indigo-50 text-indigo-700 border border-indigo-200 uppercase tracking-wider">
                    Verifikasi Shift Fleksibel
                </span>
                <h3 id="sv-student-name" class="text-base font-extrabold text-slate-900 mt-1">-</h3>
                <p id="sv-meta-subtitle" class="text-xs text-slate-500 font-medium">-</p>
            </div>
            <button type="button"
                    onclick="closeShiftVerifyModal()"
                    class="p-1.5 text-slate-400 hover:text-slate-600 rounded-xl hover:bg-slate-100 transition-colors cursor-pointer">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <div class="grid grid-cols-2 gap-2.5 text-xs">
            <div class="p-3 rounded-2xl bg-slate-50 border border-slate-200/70">
                <span class="text-[10px] font-extrabold text-slate-400 uppercase block">Shift Dipilih Siswa</span>
                <span id="sv-current-shift" class="font-extrabold text-slate-900 text-xs mt-0.5 block">-</span>
            </div>
            <div class="p-3 rounded-2xl bg-slate-50 border border-slate-200/70">
                <span class="text-[10px] font-extrabold text-slate-400 uppercase block">Jam Masuk &amp; Status</span>
                <span id="sv-checkin-status" class="font-extrabold text-slate-900 text-xs mt-0.5 block">-</span>
            </div>
        </div>

        <form id="sv-form" method="POST" action="#" class="space-y-4">
            @csrf

            <div class="grid grid-cols-2 gap-2">
                <label class="cursor-pointer select-none">
                    <input type="radio" name="action" value="verify" id="sv-action-verify" checked onchange="toggleShiftVerifyAction()" class="sr-only peer">
                    <span class="flex flex-col items-center justify-center p-3 rounded-2xl border-2 border-slate-200 bg-white text-slate-700 peer-checked:border-emerald-600 peer-checked:bg-emerald-50 peer-checked:text-emerald-900 transition-all text-center">
                        <span class="text-xs font-extrabold">Konfirmasi Sesuai</span>
                        <span class="text-[10px] opacity-75 mt-0.5">Shift pilihan siswa benar</span>
                    </span>
                </label>
                <label class="cursor-pointer select-none">
                    <input type="radio" name="action" value="correct" id="sv-action-correct" onchange="toggleShiftVerifyAction()" class="sr-only peer">
                    <span class="flex flex-col items-center justify-center p-3 rounded-2xl border-2 border-slate-200 bg-white text-slate-700 peer-checked:border-amber-600 peer-checked:bg-amber-50 peer-checked:text-amber-900 transition-all text-center">
                        <span class="text-xs font-extrabold">Koreksi Shift</span>
                        <span class="text-[10px] opacity-75 mt-0.5">Pindah shift &amp; hitung ulang</span>
                    </span>
                </label>
            </div>

            <div id="sv-correct-group-wrap" class="hidden space-y-1.5">
                <label class="block text-xs font-bold text-slate-700">Pilih Shift yang Seharusnya</label>
                <select name="work_group_id" id="sv-work-group-select"
                        class="w-full text-xs font-semibold px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-600">
                    <option value="">-- Pilih Shift --</option>
                </select>
                <p class="text-[11px] text-amber-700 font-medium">
                    Status kehadiran (<strong>Hadir / Terlambat</strong>) akan otomatis dihitung ulang berdasarkan jam masuk riil siswa terhadap batas telat shift tujuan.
                </p>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Catatan Verifikasi (Opsional)</label>
                <input type="text"
                       name="notes"
                       id="sv-notes-input"
                       maxlength="255"
                       placeholder="Misal: Sesuai jadwal jaga hari ini / Seharusnya masuk shift pagi"
                       class="w-full text-xs px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20">
            </div>

            <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                <button type="button"
                        onclick="closeShiftVerifyModal()"
                        class="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 font-bold text-xs cursor-pointer">
                    Batal
                </button>
                <button type="submit"
                        id="sv-submit-btn"
                        class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-xs transition-colors cursor-pointer">
                    Simpan Konfirmasi Shift
                </button>
            </div>
        </form>
    </div>
</div>

@once
<script>
    window.toggleShiftVerifyAction = function () {
        const isCorrect = document.getElementById('sv-action-correct')?.checked;
        const wrap = document.getElementById('sv-correct-group-wrap');
        const select = document.getElementById('sv-work-group-select');
        const btn = document.getElementById('sv-submit-btn');

        if (wrap) wrap.classList.toggle('hidden', !isCorrect);
        if (select) select.required = Boolean(isCorrect);
        if (btn) {
            btn.textContent = isCorrect ? 'Terapkan Koreksi Shift' : 'Simpan Konfirmasi Shift';
            btn.className = isCorrect
                ? 'px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-bold text-xs shadow-xs transition-colors cursor-pointer'
                : 'px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-xs transition-colors cursor-pointer';
        }
    };

    window.openShiftVerifyModal = function (payload) {
        const modal = document.getElementById('modal-shift-verify');
        const form = document.getElementById('sv-form');
        const select = document.getElementById('sv-work-group-select');
        if (!modal || !form || !select) return;

        form.action = payload.actionUrl || '#';
        document.getElementById('sv-student-name').textContent = payload.studentName || 'Siswa';
        document.getElementById('sv-meta-subtitle').textContent = (payload.dateLabel || '-') + (payload.companyName ? ' • ' + payload.companyName : '');
        document.getElementById('sv-current-shift').textContent = payload.currentShiftName || 'Default DU/DI';
        document.getElementById('sv-checkin-status').textContent = (payload.checkinTime ? payload.checkinTime + ' WIB' : '-') + ' • ' + String(payload.currentStatus || '-').toUpperCase();
        document.getElementById('sv-notes-input').value = payload.verificationNotes || '';

        select.innerHTML = '<option value="">-- Pilih Shift Tujuan --</option>';
        const shifts = Array.isArray(payload.shifts) ? payload.shifts : [];
        shifts.forEach(sh => {
            const opt = document.createElement('option');
            opt.value = sh.id;
            opt.textContent = sh.name + (sh.hours_label ? ' (' + sh.hours_label + ')' : '');
            if (payload.currentWorkGroupId && Number(sh.id) === Number(payload.currentWorkGroupId)) {
                opt.selected = true;
            }
            select.appendChild(opt);
        });

        const verifyRadio = document.getElementById('sv-action-verify');
        if (verifyRadio) verifyRadio.checked = true;
        window.toggleShiftVerifyAction();

        modal.classList.remove('hidden');
    };

    window.closeShiftVerifyModal = function () {
        document.getElementById('modal-shift-verify')?.classList.add('hidden');
    };
</script>
@endonce
