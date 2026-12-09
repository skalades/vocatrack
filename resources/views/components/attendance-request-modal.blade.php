<!-- Modal Quick Request (Floating Centered Modal Dialog) -->
<div id="request-modal" onclick="if(event.target === this) closeRequestModal()" class="hidden fixed inset-0 z-[85] bg-slate-900/60 backdrop-blur-xs flex flex-col justify-center items-center p-3 sm:p-4 transition-all">
    <div class="bg-white w-full max-w-[400px] rounded-3xl shadow-2xl max-h-[85vh] flex flex-col border border-slate-200/80 overflow-hidden animate-in zoom-in-95 duration-200">

        <!-- Header -->
        <div class="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between shrink-0 bg-white">
            <div class="flex items-center space-x-2.5 min-w-0 flex-1 pr-2">
                <div class="w-7 h-7 sm:w-8 sm:h-8 rounded-lg bg-[#EBF6F0] text-[#0F7A66] flex items-center justify-center font-bold text-xs shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                </div>
                <div class="min-w-0 flex-1">
                    <h3 class="text-xs sm:text-sm font-extrabold text-[#10211D] truncate leading-tight font-space" id="modal-req-title">Pengajuan Presensi Khusus</h3>
                    <p id="modal-req-hint" class="text-[10px] sm:text-[11px] text-slate-400 font-medium truncate mt-0.5 leading-tight">Approval: Guru Pembimbing</p>
                </div>
            </div>
            <button type="button" onclick="closeRequestModal()" aria-label="Tutup" class="p-1 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition-colors cursor-pointer shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form action="{{ route('student.request.store') }}" method="POST" enctype="multipart/form-data" class="p-4 sm:p-5 space-y-3.5 overflow-y-auto flex-1 custom-scrollbar">
            @csrf
            <input type="hidden" name="type" id="modal-req-type" value="izin">

            @php
                $reqTodayStr = \Carbon\Carbon::today()->toDateString();
                $reqMaxAdvanceDateObj = \Carbon\Carbon::today()->addDays(\App\Models\AttendanceRequest::MAX_ADVANCE_DAYS);
                $reqMaxAdvanceStr = $reqMaxAdvanceDateObj->toDateString();
                $reqMaxAdvanceLabel = $reqMaxAdvanceDateObj->format('d/m/Y');
            @endphp

            <div class="grid grid-cols-2 gap-2.5">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Mulai Tanggal</label>
                    <input type="date" name="start_date" id="modal-req-start-date" value="{{ $reqTodayStr }}" required
                           data-today="{{ $reqTodayStr }}"
                           data-max-advance="{{ $reqMaxAdvanceStr }}"
                           data-max-advance-label="{{ $reqMaxAdvanceLabel }}"
                           onchange="updateRequestDurationPreview(true)"
                           oninput="updateRequestDurationPreview(true)"
                           class="w-full text-xs p-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0B2B25]/20 focus:border-[#0B2B25] font-medium text-slate-800">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Sampai Tanggal</label>
                    <input type="date" name="end_date" id="modal-req-end-date" value="{{ $reqTodayStr }}" required
                           onchange="updateRequestDurationPreview(false)"
                           oninput="updateRequestDurationPreview(false)"
                           class="w-full text-xs p-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0B2B25]/20 focus:border-[#0B2B25] font-medium text-slate-800">
                </div>
            </div>
            <div id="modal-req-duration-info" role="alert" class="text-[11px] font-semibold px-3 py-2 rounded-xl bg-slate-50 border border-slate-200/80 text-slate-600 leading-relaxed">
                Durasi pengajuan: <strong>1 hari</strong> &bull; Maks. tanggal s.d. <strong>{{ $reqMaxAdvanceLabel }}</strong> (2 hari ke depan)
            </div>
            <div id="modal-req-field-duty-notice" class="hidden text-[11px] font-medium px-3 py-2 rounded-xl bg-teal-50/80 border border-teal-200 text-teal-900 leading-relaxed">
                <strong>Catatan Dinas Luar (Maks. {{ \App\Models\AttendanceRequest::MAX_FIELD_DUTY_SPAN_DAYS }} Hari):</strong> Anda <strong>tetap wajib Presensi Masuk, Presensi Pulang, dan mengisi Jurnal Harian</strong> (mode Bebas Radius aktif). Setelah masa Dinas Luar berakhir, presensi otomatis kembali ke radius kantor.
            </div>

            <div id="dest-container" class="hidden">
                <label class="block text-[11px] font-bold text-slate-700 mb-1">Lokasi Tujuan / Dinas</label>
                <input type="text" name="destination_location" placeholder="Contoh: Kantor Cabang Tangerang" 
                       class="w-full text-xs p-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0B2B25]/20 focus:border-[#0B2B25] font-medium text-slate-800">
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">Alasan Pengajuan (Min. 10 Karakter)</label>
                <textarea name="reason" rows="3" required placeholder="Jelaskan alasan pengajuan secara rinci..." 
                          class="w-full text-xs p-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0B2B25]/20 focus:border-[#0B2B25] font-medium leading-relaxed text-slate-800"></textarea>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">Foto Bukti / Surat Keterangan (Opsional)</label>
                <input type="hidden" name="compressed_attachment" id="request-compressed-attachment" value="">
                <input type="file" name="attachment" id="request-attachment-input"
                       accept="image/*,.heic,.heif,.HEIC,.HEIF"
                       onchange="handleRequestAttachmentSelected(this)"
                       class="w-full text-[11px] text-slate-600 file:mr-2 file:py-1.5 file:px-3 file:rounded-xl file:border-0 file:bg-slate-100 file:text-slate-700 file:font-semibold cursor-pointer">
                <div id="request-attachment-status" class="mt-1.5 text-[10px] text-slate-400">
                    Mendukung JPG, PNG, WEBP, &amp; HEIC/HEIF (otomatis dikonversi &amp; dikompresi agar ukuran sesuai).
                </div>
            </div>

            <div class="flex items-center gap-2.5 pt-2 border-t border-slate-100">
                <button type="button" onclick="closeRequestModal()" class="flex-1 h-11 rounded-2xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs sm:text-sm font-bold cursor-pointer transition-all active:scale-[0.98]">
                    Batal
                </button>
                <button type="submit" id="request-submit-btn" class="flex-1 h-11 rounded-2xl bg-[#0B2B25] hover:bg-[#12382F] text-white text-xs sm:text-sm font-bold shadow-xs cursor-pointer transition-all active:scale-[0.98] disabled:opacity-60 disabled:cursor-wait">
                    Ajukan Permohonan
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    if (typeof openRequestModal === 'undefined') {
        function formatAttachmentBytes(bytes) {
            if (!bytes) return '0 B';
            const i = Math.floor(Math.log(bytes) / Math.log(1024));
            return `${parseFloat((bytes / Math.pow(1024, i)).toFixed(1))} ${['B', 'KB', 'MB', 'GB'][i]}`;
        }

        function resetRequestAttachment() {
            const fileInput = document.getElementById('request-attachment-input');
            const hiddenInput = document.getElementById('request-compressed-attachment');
            const statusEl = document.getElementById('request-attachment-status');
            if (fileInput) fileInput.value = '';
            if (hiddenInput) hiddenInput.value = '';
            if (statusEl) {
                statusEl.innerHTML = 'Mendukung JPG, PNG, WEBP, &amp; HEIC/HEIF (otomatis dikonversi &amp; dikompresi agar ukuran sesuai).';
                statusEl.className = 'mt-1.5 text-[10px] text-slate-400';
            }
        }

        async function handleRequestAttachmentSelected(input) {
            const file = input?.files?.[0];
            const hiddenInput = document.getElementById('request-compressed-attachment');
            const statusEl = document.getElementById('request-attachment-status');
            const submitBtn = document.getElementById('request-submit-btn');

            if (!file) {
                resetRequestAttachment();
                return;
            }

            if (submitBtn) submitBtn.disabled = true;
            if (statusEl) {
                statusEl.innerHTML = '<span class="text-amber-600 font-semibold animate-pulse">Mengonversi &amp; mengompresi foto lampiran...</span>';
                statusEl.className = 'mt-1.5 text-[11px]';
            }

            try {
                if (typeof window.vtCompressImageFile !== 'function') {
                    throw new Error('Kompresor klien belum tersedia');
                }
                const result = await window.vtCompressImageFile(file, {
                    maxSide: 1400,
                    targetMaxBytes: 300 * 1024,
                    initialQuality: 0.78,
                });

                if (hiddenInput) hiddenInput.value = result.dataUrl;
                input.value = '';

                if (statusEl) {
                    const savedNote = result.savingsPercent > 0 ? ` (hemat ${result.savingsPercent}%)` : '';
                    statusEl.innerHTML = `
                        <div class="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-xl bg-emerald-50 border border-emerald-200/80 text-emerald-900">
                            <span class="font-bold truncate">Siap diunggah · ${formatAttachmentBytes(result.size)}${savedNote}</span>
                            <button type="button" onclick="resetRequestAttachment()" class="text-[10px] font-extrabold text-rose-600 hover:underline shrink-0 cursor-pointer">Hapus</button>
                        </div>
                    `;
                }
            } catch (err) {
                console.warn('Attachment client conversion fallback to server compression:', err);
                if (hiddenInput) hiddenInput.value = '';
                if (statusEl) {
                    statusEl.innerHTML = `
                        <div class="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-xl bg-slate-100 border border-slate-200 text-slate-700">
                            <span class="font-semibold truncate">${file.name} (${formatAttachmentBytes(file.size)}) · kompresi server aktif</span>
                            <button type="button" onclick="resetRequestAttachment()" class="text-[10px] font-extrabold text-rose-600 hover:underline shrink-0 cursor-pointer">Hapus</button>
                        </div>
                    `;
                }
            } finally {
                if (submitBtn) submitBtn.disabled = false;
            }
        }

        function updateRequestDurationPreview(fromStartChange) {
            const startInput = document.getElementById('modal-req-start-date');
            const endInput = document.getElementById('modal-req-end-date');
            const typeInput = document.getElementById('modal-req-type');
            const infoEl = document.getElementById('modal-req-duration-info');
            const submitBtn = document.getElementById('request-submit-btn');

            if (!startInput || !endInput || !infoEl) return;

            const reqType = typeInput ? typeInput.value : 'izin';
            const isFieldDuty = (reqType === 'dinas_luar' || reqType === 'luar_kantor');
            const maxSpan = isFieldDuty
                ? {{ \App\Models\AttendanceRequest::MAX_FIELD_DUTY_SPAN_DAYS }}
                : {{ \App\Models\AttendanceRequest::MAX_LEAVE_SPAN_DAYS }};
            const maxAdvanceDays = {{ \App\Models\AttendanceRequest::MAX_ADVANCE_DAYS }};
            const maxAdvanceStr = startInput.dataset.maxAdvance || '';
            const maxAdvanceLabel = startInput.dataset.maxAdvanceLabel || maxAdvanceStr;
            const typeLabel = isFieldDuty ? 'Dinas Luar' : (reqType === 'sakit' ? 'Sakit' : 'Izin');

            if (fromStartChange && startInput.value && (!endInput.value || endInput.value < startInput.value)) {
                endInput.value = startInput.value;
            }
            if (startInput.value) {
                endInput.min = startInput.value;
            }

            if (!startInput.value || !endInput.value) return;

            const s = new Date(startInput.value + 'T00:00:00');
            const e = new Date(endInput.value + 'T00:00:00');
            const diffDays = Math.round((e - s) / 86400000) + 1;

            const exceedsAdvance = Boolean(
                maxAdvanceStr && (startInput.value > maxAdvanceStr || endInput.value > maxAdvanceStr)
            );

            if (exceedsAdvance) {
                infoEl.className = 'text-[11px] font-bold px-3 py-2 rounded-xl bg-rose-50 border border-rose-300 text-rose-700 leading-relaxed';
                infoEl.innerHTML = `&#9888;&#65039; Peringatan: Tanggal pengajuan tidak boleh lebih dari <strong>${maxAdvanceDays} hari ke depan</strong> (maksimal <strong>${maxAdvanceLabel}</strong>).`;
                if (submitBtn) submitBtn.disabled = true;
                if (typeof window.showToast === 'function') {
                    window.showToast(`Tanggal maksimal hanya bisa ${maxAdvanceDays} hari ke depan (${maxAdvanceLabel}).`, 'error');
                }
            } else if (diffDays < 1) {
                infoEl.className = 'text-[11px] font-bold px-3 py-2 rounded-xl bg-rose-50 border border-rose-300 text-rose-700 leading-relaxed';
                infoEl.innerHTML = '&#9888;&#65039; Peringatan: Tanggal selesai tidak boleh sebelum tanggal mulai.';
                if (submitBtn) submitBtn.disabled = true;
            } else if (diffDays > maxSpan) {
                infoEl.className = 'text-[11px] font-bold px-3 py-2 rounded-xl bg-rose-50 border border-rose-300 text-rose-700 leading-relaxed';
                infoEl.innerHTML = `&#9888;&#65039; Peringatan: Pengajuan <strong>${typeLabel}</strong> maksimal <strong>${maxSpan} hari</strong> (Anda memilih ${diffDays} hari).`;
                if (submitBtn) submitBtn.disabled = true;
                if (typeof window.showToast === 'function') {
                    window.showToast(`Pengajuan ${typeLabel} maksimal ${maxSpan} hari.`, 'error');
                }
            } else {
                infoEl.className = 'text-[11px] font-semibold px-3 py-2 rounded-xl bg-slate-50 border border-slate-200/80 text-slate-600 leading-relaxed';
                infoEl.innerHTML = `Durasi: <strong>${diffDays} hari</strong> (maks. ${maxSpan} hari) &bull; Batas tanggal s.d. <strong>${maxAdvanceLabel}</strong>`;
                if (submitBtn) submitBtn.disabled = false;
            }
        }

        function openRequestModal(type) {
            const typeInput = document.getElementById('modal-req-type');
            if (typeInput) typeInput.value = type;

            const titleMap = {
                'izin': 'Permohonan Izin (Verifikator: Guru)',
                'sakit': 'Permohonan Sakit (Verifikator: Guru)',
                'dinas_luar': 'Pengajuan Dinas Luar (DU/DI)',
                'luar_kantor': 'Pengajuan WFH / Luar Kantor'
            };

            const titleElem = document.getElementById('modal-req-title');
            if (titleElem) {
                titleElem.innerText = titleMap[type] || 'Pengajuan Presensi Khusus';
            }

            const hintMap = {
                'izin': 'Approval: Guru Pembimbing Sekolah',
                'sakit': 'Approval: Guru Pembimbing Sekolah',
                'dinas_luar': 'Approval: Mentor / Pembimbing Industri (Perusahaan DU/DI)',
                'luar_kantor': 'Approval: Mentor / Pembimbing Industri (Perusahaan DU/DI)'
            };
            const hintElem = document.getElementById('modal-req-hint');
            if (hintElem) {
                hintElem.innerText = hintMap[type] || 'Approval: Pembimbing';
            }

            const dest = document.getElementById('dest-container');
            if (dest) {
                if (type === 'dinas_luar') {
                    dest.classList.remove('hidden');
                } else {
                    dest.classList.add('hidden');
                }
            }

            const dutyNotice = document.getElementById('modal-req-field-duty-notice');
            if (dutyNotice) {
                if (type === 'dinas_luar' || type === 'luar_kantor') {
                    dutyNotice.classList.remove('hidden');
                } else {
                    dutyNotice.classList.add('hidden');
                }
            }

            updateRequestDurationPreview(false);

            const modal = document.getElementById('request-modal');
            if (modal) {
                modal.classList.remove('hidden');
                document.body.style.overflow = 'hidden';
            }
        }

        function closeRequestModal() {
            resetRequestAttachment();
            updateRequestDurationPreview(false);

            const modal = document.getElementById('request-modal');
            if (modal) {
                modal.classList.add('hidden');
                document.body.style.overflow = '';
            }
        }
    }
</script>
