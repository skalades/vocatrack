{{-- Modal Konfirmasi Hapus Presensi Siswa (Khusus Admin Sekolah) --}}
<div id="modal-delete-attendance"
     onclick="if(event.target === this) window.closeDeleteAttendanceModal()"
     class="hidden fixed inset-0 z-[70] bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4 overflow-y-auto"
     role="dialog"
     aria-modal="true"
     aria-labelledby="del-att-title">
    <div class="bg-white w-full max-w-md rounded-3xl p-5 sm:p-6 shadow-2xl border border-slate-100 space-y-4">
        <div class="flex items-start justify-between gap-3 pb-3 border-b border-slate-100">
            <div class="flex items-center gap-3 min-w-0">
                <div class="w-10 h-10 rounded-2xl bg-rose-50 border border-rose-200/80 text-rose-600 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                    </svg>
                </div>
                <div class="min-w-0">
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-50 text-rose-700 border border-rose-200 uppercase tracking-wider">Konfirmasi Hapus</span>
                    <h3 id="del-att-title" class="text-base font-extrabold text-slate-900 mt-0.5 leading-tight">Hapus Data Presensi Siswa</h3>
                </div>
            </div>
            <button type="button"
                    onclick="window.closeDeleteAttendanceModal()"
                    aria-label="Tutup modal hapus presensi"
                    class="p-1.5 text-slate-400 hover:text-slate-600 rounded-xl hover:bg-slate-100 transition-colors cursor-pointer shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        {{-- Ringkasan Presensi yang Akan Dihapus --}}
        <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-1.5 text-xs">
            <div class="flex items-center justify-between gap-2">
                <span class="text-slate-500 font-semibold">Siswa</span>
                <strong id="del-att-student" class="text-slate-900 text-right truncate">-</strong>
            </div>
            <div class="flex items-center justify-between gap-2">
                <span class="text-slate-500 font-semibold">Tanggal</span>
                <span id="del-att-date" class="font-mono font-bold text-slate-800">-</span>
            </div>
            <div class="flex items-center justify-between gap-2">
                <span class="text-slate-500 font-semibold">Status &amp; Waktu</span>
                <span id="del-att-status" class="font-bold text-slate-800 text-right">-</span>
            </div>
        </div>

        <div class="p-3 rounded-2xl bg-rose-50/80 border border-rose-200/80 text-[11.5px] text-rose-900 leading-relaxed space-y-1">
            <p class="font-extrabold">Tindakan ini bersifat permanen:</p>
            <p>Catatan presensi, swafoto masuk/pulang terkait, dan sampel wajah AI dari presensi ini akan dihapus. <strong>Jurnal harian</strong> pada tanggal ini tetap aman, dan siswa dapat melakukan presensi ulang bila hari ini masih aktif.</p>
        </div>

        <form id="form-delete-attendance" method="POST" action="" class="space-y-3.5">
            @csrf
            @method('DELETE')

            <div>
                <label for="del-att-reason" class="block text-xs font-bold text-slate-700 mb-1">
                    Alasan Penghapusan <span class="text-slate-400 font-normal">(opsional, dicatat di Audit Log)</span>
                </label>
                <input type="text"
                       id="del-att-reason"
                       name="reason"
                       maxlength="300"
                       placeholder="Contoh: Foto buram / siswa keliru check-in / reset status alfa..."
                       class="w-full text-xs px-3 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-rose-500/20 focus:border-rose-500 text-slate-800">
            </div>

            <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                <button type="button"
                        onclick="window.closeDeleteAttendanceModal()"
                        class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 transition-colors cursor-pointer">
                    Batal
                </button>
                <button type="submit"
                        id="del-att-submit-btn"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-extrabold text-white bg-rose-600 hover:bg-rose-700 transition-colors shadow-xs cursor-pointer">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                    </svg>
                    <span>Ya, Hapus Presensi</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    window.openDeleteAttendanceModal = function (payload) {
        const modal = document.getElementById('modal-delete-attendance');
        const form = document.getElementById('form-delete-attendance');
        if (!modal || !form || !payload || !payload.delete_url) return;

        form.action = payload.delete_url;
        document.getElementById('del-att-student').textContent = payload.student_name || 'Siswa';
        document.getElementById('del-att-date').textContent = payload.date_label || payload.date || '-';
        document.getElementById('del-att-status').textContent = payload.status_label || '-';

        const reasonInput = document.getElementById('del-att-reason');
        if (reasonInput) reasonInput.value = '';

        const submitBtn = document.getElementById('del-att-submit-btn');
        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.classList.remove('opacity-60', 'cursor-not-allowed');
        }

        modal.classList.remove('hidden');
        if (reasonInput) {
            setTimeout(() => reasonInput.focus(), 60);
        }
    };

    window.closeDeleteAttendanceModal = function () {
        const modal = document.getElementById('modal-delete-attendance');
        if (modal) modal.classList.add('hidden');
    };

    document.getElementById('form-delete-attendance')?.addEventListener('submit', function () {
        const submitBtn = document.getElementById('del-att-submit-btn');
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.classList.add('opacity-60', 'cursor-not-allowed');
        }
    });
</script>
