<!-- Modal Pindah / Rotasi DU/DI (Transfer Penempatan Siswa) -->
<div id="modal-transfer-plotting" onclick="if(event.target === this) this.classList.add('hidden')" class="hidden fixed inset-0 z-60 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl max-w-lg w-full max-h-[92dvh] overflow-y-auto shadow-2xl border border-slate-100 transform transition-all animate-in fade-in zoom-in-95 duration-200">
        <div class="flex items-center justify-between p-5 border-b border-slate-100">
            <div>
                <h3 class="text-base font-extrabold text-slate-900 tracking-tight">Pindah / Rotasi DU/DI</h3>
                <p id="transfer-student-subtitle" class="text-xs text-slate-500 font-medium mt-0.5">Nama Siswa</p>
            </div>
            <button type="button" aria-label="Tutup modal" onclick="document.getElementById('modal-transfer-plotting').classList.add('hidden')" class="p-1.5 text-slate-400 hover:text-slate-600 rounded-xl hover:bg-slate-100 transition cursor-pointer">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form id="form-transfer-plotting" method="POST" class="p-5 space-y-4">
            @csrf

            <!-- Ringkasan Penempatan Saat Ini -->
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-1 text-xs">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-slate-500 font-semibold">DU/DI Saat Ini</span>
                    <span id="transfer-current-company" class="font-extrabold text-slate-900 text-right">-</span>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-slate-500 font-semibold">Periode Saat Ini</span>
                    <span id="transfer-current-range" class="font-mono text-[11px] font-bold text-slate-700 text-right">-</span>
                </div>
            </div>

            <!-- Perusahaan Tujuan -->
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Perusahaan Tujuan (DU/DI Baru) <span class="text-rose-500">*</span></label>
                <select id="transfer-target-company" name="target_company_id" required
                        onchange="onTransferTargetCompanyChange()"
                        data-searchable-select
                        data-search-placeholder="Cari nama perusahaan tujuan..."
                        class="w-full text-xs p-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 font-semibold text-slate-800">
                    <option value="">-- Pilih Perusahaan Tujuan --</option>
                </select>
            </div>

            <!-- Tanggal Efektif Pindah -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 p-3.5 rounded-2xl bg-indigo-50/50 border border-indigo-100">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Tanggal Mulai di DU/DI Baru <span class="text-rose-500">*</span></label>
                    <input type="date" name="start_date" id="transfer-start-date" required
                           oninput="updateTransferCutoffPreview()"
                           onchange="onTransferStartDateChange()"
                           class="w-full text-xs p-2.5 rounded-xl bg-white border border-slate-200 font-semibold text-slate-800">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Tanggal Selesai di DU/DI Baru</label>
                    <input type="date" name="end_date" id="transfer-end-date"
                           class="w-full text-xs p-2.5 rounded-xl bg-white border border-slate-200 font-semibold text-slate-800">
                    <p class="text-[10px] text-slate-400 mt-0.5">Kosongkan untuk ikut default DU/DI tujuan atau akhir periode.</p>
                </div>
                <div class="sm:col-span-2">
                    <p id="transfer-cutoff-preview" class="text-[11px] font-semibold text-indigo-800 bg-white/80 border border-indigo-200/70 rounded-xl px-3 py-2">
                        Pilih tanggal mulai di DU/DI baru untuk melihat batas penutupan penempatan sebelumnya.
                    </p>
                </div>
            </div>

            <!-- Guru Pembimbing Sekolah -->
            <div>
                <div class="flex items-center justify-between mb-1.5">
                    <label class="block text-xs font-bold text-slate-700">Guru Pembimbing Sekolah</label>
                    <span id="transfer-major-hint" class="text-[10px] font-bold text-indigo-700 bg-indigo-50 border border-indigo-200/60 px-2 py-0.5 rounded-md">Jurusan</span>
                </div>
                <select id="transfer-teacher-select" name="teacher_id"
                        data-searchable-select
                        data-search-placeholder="Cari nama guru atau email..."
                        class="w-full text-xs p-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 font-semibold text-slate-800">
                </select>
                <div class="flex items-center justify-between mt-1.5">
                    <p class="text-[10px] text-slate-400">Default mengikuti guru pembimbing sebelumnya.</p>
                    <label class="inline-flex items-center space-x-1.5 text-[10px] font-semibold text-slate-600 cursor-pointer">
                        <input type="checkbox" id="transfer-toggle-all-teachers" onchange="renderTransferTeacherOptions()" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                        <span>Tampilkan semua jurusan</span>
                    </label>
                </div>
            </div>

            <!-- Mentor Lapangan DU/DI Baru -->
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Mentor Lapangan DU/DI Baru (Opsional)</label>
                <select id="transfer-supervisor-select" name="supervisor_id"
                        class="w-full text-xs p-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 font-semibold text-slate-800">
                    <option value="">-- Belum Ditentukan / Pilih Mentor --</option>
                </select>
            </div>

            <!-- Catatan Kebijakan Data -->
            <div class="p-3 rounded-2xl bg-emerald-50/70 border border-emerald-200/70 text-[11px] text-emerald-900 leading-relaxed">
                <strong>Catatan:</strong> Seluruh riwayat presensi &amp; jurnal di DU/DI sebelumnya tetap tersimpan pada penempatan lama. Penilaian akhir dan e-sertifikat otomatis diarahkan ke DU/DI tujuan.
            </div>

            <div class="flex items-center justify-end space-x-2 pt-2 border-t border-slate-100">
                <button type="button" onclick="document.getElementById('modal-transfer-plotting').classList.add('hidden')"
                        class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100 transition cursor-pointer">
                    Batal
                </button>
                <button type="submit"
                        class="px-4 py-2 rounded-xl text-xs font-extrabold text-[#C6F26B] bg-[#0B2B25] hover:bg-[#071E1A] transition shadow-xs cursor-pointer">
                    Simpan Kepindahan DU/DI
                </button>
            </div>
        </form>
    </div>
</div>

<script id="transfer-companies-data" type="application/json">
    {!! json_encode($transferCompanies->map(fn($cp) => [
        'id' => $cp->id,
        'name' => $cp->name,
        'default_start_date' => $cp->default_start_date?->format('Y-m-d'),
        'default_end_date' => $cp->default_end_date?->format('Y-m-d'),
        'major_codes' => $cp->majors->pluck('code')->toArray(),
        'supervisors' => $cp->supervisors->map(fn($sup) => [
            'id' => $sup->id,
            'name' => $sup->user->name ?? '-',
            'position' => $sup->position ?? 'Mentor Lapangan DU/DI',
        ])->values()->toArray(),
    ])->values()) !!}
</script>

<script id="transfer-teachers-data" type="application/json">
    {!! json_encode($transferTeachers->map(fn($t) => [
        'id' => $t->id,
        'name' => $t->user->name ?? '-',
        'email' => $t->user->email ?? '',
        'major_ids' => $t->majors->pluck('id')->toArray(),
        'major_codes' => $t->majors->pluck('code')->toArray(),
    ])->values()) !!}
</script>

<script>
    let currentTransferPlacement = null;

    function getTransferCompanies() {
        try {
            return JSON.parse(document.getElementById('transfer-companies-data').textContent || '[]');
        } catch (e) {
            return [];
        }
    }

    function getTransferTeachers() {
        try {
            return JSON.parse(document.getElementById('transfer-teachers-data').textContent || '[]');
        } catch (e) {
            return [];
        }
    }

    function openTransferPlottingModal(data) {
        currentTransferPlacement = data;

        const form = document.getElementById('form-transfer-plotting');
        form.action = data.transfer_url;

        document.getElementById('transfer-student-subtitle').textContent = `${data.student_name || '-'} (NISN: ${data.nisn || '-'}) • ${data.class_name || '-'}`;
        document.getElementById('transfer-current-company').textContent = data.company_name || '-';
        document.getElementById('transfer-current-range').textContent = data.date_range_label || '-';
        document.getElementById('transfer-major-hint').textContent = `Jurusan ${data.major_code || '-'}`;
        document.getElementById('transfer-toggle-all-teachers').checked = false;

        // Isi pilihan perusahaan tujuan (selain perusahaan saat ini)
        const companySelect = document.getElementById('transfer-target-company');
        companySelect.innerHTML = '<option value="">-- Pilih Perusahaan Tujuan --</option>';
        getTransferCompanies().forEach(cp => {
            if (Number(cp.id) === Number(data.company_id)) return;
            const opt = document.createElement('option');
            opt.value = cp.id;
            const majorTag = cp.major_codes && cp.major_codes.length > 0
                ? `[${cp.major_codes.join(', ')}]`
                : '[Semua Jurusan]';
            opt.textContent = `${cp.name} ${majorTag}`;
            companySelect.appendChild(opt);
        });
        companySelect.value = '';

        // Reset tanggal pindah (min = start_date lama + 1 hari)
        const startInput = document.getElementById('transfer-start-date');
        const endInput = document.getElementById('transfer-end-date');
        startInput.value = '';
        endInput.value = '';
        if (data.start_date) {
            const parts = data.start_date.split('-').map(Number);
            const minDate = new Date(parts[0], parts[1] - 1, parts[2] + 1);
            const y = minDate.getFullYear();
            const m = String(minDate.getMonth() + 1).padStart(2, '0');
            const d = String(minDate.getDate()).padStart(2, '0');
            startInput.min = `${y}-${m}-${d}`;
        } else {
            startInput.removeAttribute('min');
        }

        renderTransferTeacherOptions();
        onTransferTargetCompanyChange();
        updateTransferCutoffPreview();

        document.getElementById('modal-transfer-plotting').classList.remove('hidden');
    }

    function renderTransferTeacherOptions() {
        if (!currentTransferPlacement) return;
        const tSelect = document.getElementById('transfer-teacher-select');
        const previousSelected = tSelect.value || currentTransferPlacement.teacher_id;
        tSelect.innerHTML = '';

        const showAll = document.getElementById('transfer-toggle-all-teachers').checked;
        let teachers = getTransferTeachers();

        if (!showAll && currentTransferPlacement.major_id) {
            teachers = teachers.filter(t => {
                const tMajorIds = Array.isArray(t.major_ids) ? t.major_ids : [];
                return tMajorIds.length === 0 || tMajorIds.includes(Number(currentTransferPlacement.major_id));
            });
        }

        if (teachers.length === 0) {
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = "(Tidak ada guru di jurusan ini — centang 'Tampilkan semua jurusan')";
            tSelect.appendChild(opt);
        } else {
            teachers.forEach(t => {
                const opt = document.createElement('option');
                opt.value = t.id;
                const majorText = t.major_codes && t.major_codes.length > 0
                    ? `[${t.major_codes.join(', ')}]`
                    : '[Lintas Jurusan]';
                opt.textContent = `${t.name} ${majorText} (${t.email})`;
                if (Number(t.id) === Number(previousSelected)) {
                    opt.selected = true;
                }
                tSelect.appendChild(opt);
            });
        }
    }

    function onTransferTargetCompanyChange() {
        const companyId = document.getElementById('transfer-target-company').value;
        const supSelect = document.getElementById('transfer-supervisor-select');
        const endInput = document.getElementById('transfer-end-date');
        const startVal = document.getElementById('transfer-start-date').value;

        supSelect.innerHTML = '<option value="">-- Belum Ditentukan / Pilih Mentor --</option>';

        const target = getTransferCompanies().find(c => Number(c.id) === Number(companyId));
        if (!target) return;

        if (Array.isArray(target.supervisors)) {
            target.supervisors.forEach(s => {
                const opt = document.createElement('option');
                opt.value = s.id;
                opt.textContent = `${s.name} - ${s.position}`;
                supSelect.appendChild(opt);
            });
        }

        if (target.default_end_date && (!startVal || target.default_end_date >= startVal)) {
            endInput.value = target.default_end_date;
        }
    }

    function onTransferStartDateChange() {
        const startVal = document.getElementById('transfer-start-date').value;
        const endInput = document.getElementById('transfer-end-date');
        if (startVal) {
            endInput.min = startVal;
            if (endInput.value && endInput.value < startVal) {
                endInput.value = '';
                onTransferTargetCompanyChange();
            }
        } else {
            endInput.removeAttribute('min');
        }
        updateTransferCutoffPreview();
    }

    function updateTransferCutoffPreview() {
        const preview = document.getElementById('transfer-cutoff-preview');
        const startVal = document.getElementById('transfer-start-date').value;
        const companyName = currentTransferPlacement?.company_name || 'DU/DI sebelumnya';

        if (!startVal) {
            preview.textContent = `Pilih tanggal mulai di DU/DI baru untuk melihat batas penutupan penempatan di ${companyName}.`;
            return;
        }

        const parts = startVal.split('-').map(Number);
        const cutoffDate = new Date(parts[0], parts[1] - 1, parts[2] - 1);
        const formattedCutoff = cutoffDate.toLocaleDateString('id-ID', {
            day: '2-digit',
            month: 'short',
            year: 'numeric',
        });

        preview.replaceChildren();
        preview.appendChild(document.createTextNode('Penempatan di '));
        const compStrong = document.createElement('strong');
        compStrong.textContent = companyName;
        preview.appendChild(compStrong);
        preview.appendChild(document.createTextNode(' akan otomatis ditutup per '));
        const dateStrong = document.createElement('strong');
        dateStrong.textContent = formattedCutoff;
        preview.appendChild(dateStrong);
        preview.appendChild(document.createTextNode(' (tidak tumpang tindih).'));
    }
</script>
