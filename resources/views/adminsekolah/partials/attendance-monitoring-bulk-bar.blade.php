@php
    $bulkBarId = 'att-monitoring-bulk';
@endphp

<!-- Sticky Floating Bulk Action Bar -->
<div id="{{ $bulkBarId }}"
     class="fixed bottom-5 left-1/2 -translate-x-1/2 z-50 transition-all duration-300 transform translate-y-28 opacity-0 pointer-events-none w-[94%] max-w-3xl">
    <div class="bg-[#0B2B25]/95 backdrop-blur-md text-white px-4 sm:px-5 py-3 rounded-2xl shadow-2xl border border-[#1C5A4F]/80 flex flex-col sm:flex-row items-center justify-between gap-2.5 sm:gap-3">
        <div class="flex items-center gap-2.5 w-full sm:w-auto justify-between sm:justify-start">
            <div class="flex items-center gap-2.5">
                <span class="flex h-2.5 w-2.5 relative shrink-0">
                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-[#C6F26B] opacity-75"></span>
                    <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-[#C6F26B]"></span>
                </span>
                <span class="text-xs font-bold text-slate-100 whitespace-nowrap">
                    <span id="{{ $bulkBarId }}-count">0</span> siswa dipilih
                </span>
            </div>
            <button type="button"
                    onclick="window.attBulkDeselectAll()"
                    class="sm:hidden px-2.5 py-1 rounded-lg bg-white/10 hover:bg-white/20 text-slate-200 text-[11px] font-semibold transition-colors cursor-pointer">
                Batal
            </button>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-1.5 sm:gap-2 w-full sm:w-auto">
            <button type="button"
                    onclick="window.attBulkDeselectAll()"
                    class="hidden sm:inline-flex px-3 py-1.5 rounded-xl bg-white/10 hover:bg-white/20 text-slate-200 hover:text-white text-xs font-semibold transition-colors cursor-pointer">
                Batal
            </button>

            <button type="button"
                    id="{{ $bulkBarId }}-btn-escalate"
                    onclick="window.attBulkOpenModal('escalate')"
                    class="hidden px-3 py-1.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold shadow-xs transition-colors inline-flex items-center gap-1.5 cursor-pointer">
                <svg class="w-3.5 h-3.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                <span>Eskalasi (<span id="{{ $bulkBarId }}-count-escalate">0</span>)</span>
            </button>

            <button type="button"
                    id="{{ $bulkBarId }}-btn-verify"
                    onclick="window.attBulkOpenModal('verify_shift')"
                    class="hidden px-3.5 py-1.5 rounded-xl bg-[#C6F26B] hover:bg-[#b5e855] text-[#0B2B25] text-xs font-extrabold shadow-xs transition-colors inline-flex items-center gap-1.5 cursor-pointer">
                <svg class="w-3.5 h-3.5 stroke-[2.5]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                <span>ACC Shift (<span id="{{ $bulkBarId }}-count-verify">0</span>)</span>
            </button>

            <button type="button"
                    id="{{ $bulkBarId }}-btn-delete"
                    onclick="window.attBulkOpenModal('delete')"
                    class="hidden px-3 py-1.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-xs transition-colors inline-flex items-center gap-1.5 cursor-pointer">
                <svg class="w-3.5 h-3.5 stroke-[2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                <span>Hapus (<span id="{{ $bulkBarId }}-count-delete">0</span>)</span>
            </button>
        </div>
    </div>
</div>

<!-- Modal Konfirmasi Bulk Action -->
<div id="{{ $bulkBarId }}-modal"
     onclick="if(event.target === this) window.attBulkCloseModal()"
     class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 backdrop-blur-xs hidden p-4">
    <div class="bg-white rounded-3xl shadow-2xl max-w-md w-full overflow-hidden border border-slate-100">
        <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-3">
            <h3 id="{{ $bulkBarId }}-modal-title" class="text-sm font-extrabold text-slate-900">Konfirmasi Aksi Massal</h3>
            <button type="button" aria-label="Tutup modal" onclick="window.attBulkCloseModal()" class="text-slate-400 hover:text-slate-600 p-1 rounded-lg hover:bg-slate-200/60 transition-colors cursor-pointer">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form id="{{ $bulkBarId }}-form" method="POST" action="{{ route('adminsekolah.attendance-monitoring.bulk-action') }}" class="p-6 space-y-4">
            @csrf
            <input type="hidden" name="action" id="{{ $bulkBarId }}-form-action" value="">
            <input type="hidden" name="date" value="{{ $date }}">
            <div id="{{ $bulkBarId }}-form-inputs"></div>

            <p id="{{ $bulkBarId }}-modal-desc" class="text-xs text-slate-600 leading-relaxed"></p>
            <p id="{{ $bulkBarId }}-modal-skip-note" class="hidden text-[11px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2"></p>

            <div>
                <label id="{{ $bulkBarId }}-modal-notes-label" for="{{ $bulkBarId }}-modal-notes" class="block text-[11px] font-bold text-slate-700 mb-1">
                    Catatan (Opsional)
                </label>
                <textarea id="{{ $bulkBarId }}-modal-notes"
                          name="notes"
                          rows="3"
                          maxlength="500"
                          placeholder=""
                          class="w-full text-xs px-3.5 py-2.5 rounded-xl border border-slate-300 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 text-slate-800"></textarea>
            </div>

            <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                <button type="button"
                        onclick="window.attBulkCloseModal()"
                        class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold transition-colors cursor-pointer">
                    Batal
                </button>
                <button type="submit"
                        id="{{ $bulkBarId }}-modal-submit"
                        class="px-4 py-2 rounded-xl text-xs font-extrabold shadow-xs transition-colors cursor-pointer">
                    Konfirmasi
                </button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const barId = '{{ $bulkBarId }}';
    const bar = document.getElementById(barId);
    const modal = document.getElementById(barId + '-modal');
    const form = document.getElementById(barId + '-form');
    const formAction = document.getElementById(barId + '-form-action');
    const formInputs = document.getElementById(barId + '-form-inputs');
    const modalTitle = document.getElementById(barId + '-modal-title');
    const modalDesc = document.getElementById(barId + '-modal-desc');
    const modalSkipNote = document.getElementById(barId + '-modal-skip-note');
    const modalNotesLabel = document.getElementById(barId + '-modal-notes-label');
    const modalNotes = document.getElementById(barId + '-modal-notes');
    const modalSubmit = document.getElementById(barId + '-modal-submit');

    const ACTION_CONFIG = {
        verify_shift: {
            title: 'ACC Shift Massal',
            flag: 'canVerifyShift',
            desc: (n) => 'Konfirmasi bahwa shift pilihan <strong>' + n + ' siswa</strong> sudah sesuai dan verifikasi secara massal.',
            notesLabel: 'Catatan Verifikasi (Opsional)',
            notesPlaceholder: 'Contoh: Shift sudah sesuai jadwal DU/DI hari ini.',
            submitLabel: 'ACC Shift Terpilih',
            submitClass: 'px-4 py-2 rounded-xl bg-[#0B2B25] hover:bg-[#124239] text-[#C6F26B] text-xs font-extrabold shadow-xs transition-colors cursor-pointer',
        },
        escalate: {
            title: 'Eskalasi Massal ke Guru Pembimbing',
            flag: 'canEscalate',
            desc: (n) => 'Kirim pengingat eskalasi ke Guru Pembimbing masing-masing untuk <strong>' + n + ' siswa</strong> yang masih memiliki kekurangan absen atau jurnal.',
            notesLabel: 'Catatan Admin untuk Guru Pembimbing (Opsional)',
            notesPlaceholder: 'Contoh: Mohon segera konfirmasi ke siswa & pembimbing DU/DI hari ini.',
            submitLabel: 'Kirim Eskalasi Massal',
            submitClass: 'px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-extrabold shadow-xs transition-colors cursor-pointer',
        },
        delete: {
            title: 'Hapus Presensi Massal',
            flag: 'canDelete',
            desc: (n) => 'Hapus permanen data presensi <strong>' + n + ' siswa</strong> pada tanggal ini beserta foto swafoto dan sampel wajah terkait. Tindakan ini tidak dapat dibatalkan.',
            notesLabel: 'Alasan Penghapusan (Opsional)',
            notesPlaceholder: 'Contoh: Data duplikat / uji coba presensi.',
            submitLabel: 'Hapus Presensi Terpilih',
            submitClass: 'px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-extrabold shadow-xs transition-colors cursor-pointer',
        },
    };

    function getUniqueSelectedItems() {
        const map = new Map();
        document.querySelectorAll('input.att-bulk-checkbox:checked').forEach((cb) => {
            if (!map.has(cb.value)) {
                map.set(cb.value, {
                    id: cb.value,
                    canVerifyShift: cb.dataset.canVerifyShift === '1',
                    canEscalate: cb.dataset.canEscalate === '1',
                    canDelete: cb.dataset.canDelete === '1',
                });
            }
        });
        return Array.from(map.values());
    }

    function getAllUniqueIds() {
        const ids = new Set();
        document.querySelectorAll('input.att-bulk-checkbox').forEach((cb) => ids.add(cb.value));
        return ids;
    }

    function syncMasterCheckboxes(selectedCount, totalCount) {
        const allChecked = totalCount > 0 && selectedCount === totalCount;
        const partial = selectedCount > 0 && selectedCount < totalCount;
        document.querySelectorAll('input.att-bulk-master').forEach((master) => {
            master.checked = allChecked;
            master.indeterminate = partial;
        });
    }

    function toggleBtn(btnId, countId, count) {
        const btn = document.getElementById(btnId);
        const counter = document.getElementById(countId);
        if (counter) counter.textContent = count;
        if (!btn) return;
        if (count > 0) {
            btn.classList.remove('hidden');
        } else {
            btn.classList.add('hidden');
        }
    }

    function updateBarState() {
        const items = getUniqueSelectedItems();
        const total = items.length;
        const allIds = getAllUniqueIds();

        const countEl = document.getElementById(barId + '-count');
        if (countEl) countEl.textContent = total;

        const verifyCount = items.filter((i) => i.canVerifyShift).length;
        const escalateCount = items.filter((i) => i.canEscalate).length;
        const deleteCount = items.filter((i) => i.canDelete).length;

        toggleBtn(barId + '-btn-verify', barId + '-count-verify', verifyCount);
        toggleBtn(barId + '-btn-escalate', barId + '-count-escalate', escalateCount);
        toggleBtn(barId + '-btn-delete', barId + '-count-delete', deleteCount);

        syncMasterCheckboxes(total, allIds.size);

        if (total > 0) {
            bar.classList.remove('translate-y-28', 'opacity-0', 'pointer-events-none');
            bar.classList.add('translate-y-0', 'opacity-100', 'pointer-events-auto');
        } else {
            bar.classList.remove('translate-y-0', 'opacity-100', 'pointer-events-auto');
            bar.classList.add('translate-y-28', 'opacity-0', 'pointer-events-none');
        }
    }

    window.attBulkDeselectAll = function () {
        document.querySelectorAll('input.att-bulk-checkbox, input.att-bulk-master').forEach((cb) => {
            cb.checked = false;
            cb.indeterminate = false;
        });
        updateBarState();
    };

    window.attBulkOpenModal = function (action) {
        const cfg = ACTION_CONFIG[action];
        if (!cfg) return;

        const items = getUniqueSelectedItems();
        const eligible = items.filter((i) => i[cfg.flag]);
        if (eligible.length === 0) return;

        const skipped = items.length - eligible.length;

        formAction.value = action;
        formInputs.innerHTML = '';
        eligible.forEach((item) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'spkl_ids[]';
            input.value = item.id;
            formInputs.appendChild(input);
        });

        modalTitle.textContent = cfg.title;
        modalDesc.innerHTML = cfg.desc(eligible.length);
        modalNotesLabel.textContent = cfg.notesLabel;
        modalNotes.placeholder = cfg.notesPlaceholder;
        modalNotes.value = '';
        modalSubmit.textContent = cfg.submitLabel;
        modalSubmit.className = cfg.submitClass;
        modalSubmit.disabled = false;

        if (skipped > 0) {
            modalSkipNote.textContent = skipped + ' siswa terpilih lainnya akan dilewati otomatis karena tidak memenuhi syarat untuk aksi ini.';
            modalSkipNote.classList.remove('hidden');
        } else {
            modalSkipNote.classList.add('hidden');
        }

        modal.classList.remove('hidden');
    };

    window.attBulkCloseModal = function () {
        modal.classList.add('hidden');
    };

    form.addEventListener('submit', function () {
        modalSubmit.disabled = true;
        modalSubmit.textContent = 'Memproses...';
    });

    document.addEventListener('change', function (e) {
        const target = e.target;
        if (!target) return;

        if (target.classList && target.classList.contains('att-bulk-master')) {
            const checked = target.checked;
            document.querySelectorAll('input.att-bulk-checkbox').forEach((cb) => {
                cb.checked = checked;
            });
            updateBarState();
            return;
        }

        if (target.classList && target.classList.contains('att-bulk-checkbox')) {
            // Sinkronisasi checkbox desktop & mobile untuk spkl_id yang sama
            const val = target.value;
            const checked = target.checked;
            document.querySelectorAll('input.att-bulk-checkbox').forEach((cb) => {
                if (cb.value === val) cb.checked = checked;
            });
            updateBarState();
        }
    });

    document.addEventListener('DOMContentLoaded', updateBarState);
})();
</script>
