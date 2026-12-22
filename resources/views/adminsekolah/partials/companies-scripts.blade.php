<!-- Data Semua Guru Sekolah untuk Pemilihan Cepat -->
<script id="all-teachers-data" type="application/json">
    {!! json_encode($allTeachers->map(fn($t) => [
        'id' => $t->id,
        'name' => $t->user->name ?? '-',
        'nip' => $t->nip ?? '',
        'email' => $t->user->email ?? '',
        'major_ids' => $t->majors->pluck('id')->toArray(),
        'major_codes' => $t->majors->pluck('code')->toArray(),
    ]), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}
</script>

<script>
    const escHtml = (v) => window.vtEscapeHtml
        ? window.vtEscapeHtml(v)
        : String(v ?? '').replace(/[&<>"']/g, (m) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[m]));

    let currentCompanyData = null;
    let currentCompanyTab = 'tab-profile';

    function syncReopenCompanyInputs(form) {
        if (!form || !currentCompanyData || !currentCompanyData.id) return;
        const fields = {
            _reopen_company_id: currentCompanyData.id,
            _reopen_company_tab: currentCompanyTab || 'tab-profile',
        };
        Object.entries(fields).forEach(([name, value]) => {
            let input = form.querySelector(`input[name="${name}"]`);
            if (!input) {
                input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                form.appendChild(input);
            }
            input.value = String(value);
        });
    }

    function getAllTeachers() {
        try {
            return JSON.parse(document.getElementById('all-teachers-data').textContent || '[]');
        } catch (e) {
            return [];
        }
    }

    function openAddCompanyModal() {
        if (window.populateCompanyLogoField) {
            window.populateCompanyLogoField('add', null);
        }
        document.getElementById('modal-add-company').classList.remove('hidden');
    }

    function toggleGpsFields() {
        const checked = document.getElementById('check-gps').checked;
        const fields = document.getElementById('gps-fields');
        if (checked) {
            fields.classList.remove('hidden');
        } else {
            fields.classList.add('hidden');
        }
    }

    function toggleEditGpsFields() {
        const checked = document.getElementById('edit-check-gps').checked;
        const fields = document.getElementById('edit-gps-fields');
        if (checked) {
            fields.classList.remove('hidden');
        } else {
            fields.classList.add('hidden');
        }
    }

    function toggleAllMajors(className, checked) {
        document.querySelectorAll('.' + className).forEach(el => {
            el.checked = checked;
        });
    }

    function switchCompanyTab(tabId) {
        currentCompanyTab = tabId || 'tab-profile';

        // Sembunyikan semua tab pane
        document.querySelectorAll('.company-tab-pane').forEach(el => el.classList.add('hidden'));

        // Reset style tombol tab
        document.querySelectorAll('.company-tab-btn').forEach(btn => {
            btn.className = "company-tab-btn px-3.5 py-2 rounded-xl text-slate-600 hover:text-slate-900 hover:bg-white/80 transition-all flex items-center space-x-1.5 shrink-0 cursor-pointer";
        });

        // Tampilkan pane aktif
        const activePane = document.getElementById(currentCompanyTab);
        if (activePane) activePane.classList.remove('hidden');

        // Beri style aktif pada tombol
        const activeBtn = document.getElementById('btn-' + currentCompanyTab);
        if (activeBtn) {
            activeBtn.className = "company-tab-btn px-3.5 py-2 rounded-xl bg-[#0B2B25] text-[#C6F26B] font-extrabold shadow-xs transition-all flex items-center space-x-1.5 shrink-0 cursor-pointer";
        }
    }

    function openEditCompanyModal(data, initialTab = 'tab-profile') {
        currentCompanyData = data;

        // Buka pada tab yang ditentukan (default: profil)
        switchCompanyTab(initialTab || 'tab-profile');

        // Judul modal
        document.getElementById('modal-company-title').textContent = data.name || 'Mitra DU/DI';

        // 1. Populasi Form Edit Profil
        const form = document.getElementById('form-edit-company');
        form.action = data.update_url;

        document.getElementById('edit-name').value = data.name || '';
        document.getElementById('edit-address').value = data.address || '';
        document.getElementById('edit-contact-person').value = data.contact_person || '';
        document.getElementById('edit-phone').value = data.phone || '';
        if (window.populateCompanyLogoField) {
            window.populateCompanyLogoField('edit', data.logo_url || null);
        }
        window.populateCompanyScheduleFields('edit', data);
        document.getElementById('edit-start-date').value = data.default_start_date || '';
        document.getElementById('edit-end-date').value = data.default_end_date || '';

        const isPklStartedCheck = document.getElementById('edit-check-is-pkl-started');
        if (isPklStartedCheck) {
            isPklStartedCheck.checked = Boolean(data.is_pkl_started);
        }

        const industryApprovalCheck = document.getElementById('edit-check-requires-industry-approval');
        if (industryApprovalCheck) {
            industryApprovalCheck.checked = data.requires_industry_approval !== undefined ? !!data.requires_industry_approval : true;
        }

        const gpsCheck = document.getElementById('edit-check-gps');
        gpsCheck.checked = !!data.gps_enabled;
        document.getElementById('edit-lat-in').value = data.latitude !== null ? data.latitude : '';
        document.getElementById('edit-lng-in').value = data.longitude !== null ? data.longitude : '';
        document.getElementById('edit-radius-in').value = data.radius_meters || 100;
        toggleEditGpsFields();
        if (window.VokaGeofenceMinimap) {
            window.VokaGeofenceMinimap.hide('admin-edit-company');
            window.VokaGeofenceMinimap.sync('admin-edit-company');
        }

        document.querySelectorAll('.edit-major-check').forEach(el => {
            el.checked = false;
        });
        if (Array.isArray(data.major_ids)) {
            data.major_ids.forEach(id => {
                const el = document.getElementById('edit-major-' + id);
                if (el) el.checked = true;
            });
        }

        // 2. Populasi Tab Siswa PKL
        const students = Array.isArray(data.students) ? data.students : [];
        document.getElementById('modal-badge-student-count').textContent = students.length;

        const studentTbody = document.getElementById('modal-student-tbody');
        const studentCards = document.getElementById('modal-student-cards');
        const studentsListWrap = document.getElementById('modal-students-list-wrap');
        const studentsEmpty = document.getElementById('modal-students-empty');
        studentTbody.innerHTML = '';
        if (studentCards) studentCards.innerHTML = '';

        if (students.length > 0) {
            studentsEmpty.classList.add('hidden');
            if (studentsListWrap) studentsListWrap.classList.remove('hidden');

            students.forEach((st, index) => {
                const nameSafe = escHtml(st.name || '-');
                const initialSafe = escHtml((st.name || '?').charAt(0));
                const nisnSafe = escHtml(st.nisn || '-');
                const classSafe = escHtml(st.class || '-');
                const teacherSafe = escHtml(st.teacher_name || '-');
                const supervisorSafe = escHtml(st.supervisor_name || '-');
                const statusSafe = escHtml(st.status || '-');
                const dateRangeSafe = escHtml(st.date_range_label || '-');
                const unplotUrlSafe = escHtml(st.unplot_url || '');

                const statusClass = (() => {
                    switch (st.computed_status) {
                        case 'completed':
                            return 'bg-blue-50 text-blue-700 border-blue-200';
                        case 'withdrawn':
                            return 'bg-rose-50 text-rose-700 border-rose-200';
                        case 'pending_start':
                            return 'bg-amber-50 text-amber-700 border-amber-200';
                        default:
                            return 'bg-emerald-50 text-emerald-700 border-emerald-200';
                    }
                })();

                const transferBtnDesktop = st.can_transfer
                    ? `<button type="button" onclick="openTransferFromCompanyModal(${index})"
                               class="px-2 py-1 rounded-lg bg-amber-50 text-amber-800 text-[10px] font-bold border border-amber-200 hover:bg-amber-100 transition cursor-pointer"
                               title="Pindahkan siswa ke perusahaan mitra lain mulai tanggal tertentu">
                           Pindah DU/DI
                       </button>`
                    : '';

                const transferBtnMobile = st.can_transfer
                    ? `<button type="button" onclick="openTransferFromCompanyModal(${index})"
                               class="px-2.5 py-2 rounded-xl bg-amber-50 text-amber-800 text-[11px] font-bold border border-amber-200 hover:bg-amber-100 transition cursor-pointer text-center">
                           Pindah DU/DI
                       </button>`
                    : '';

                const tr = document.createElement('tr');
                tr.className = "hover:bg-slate-50/70 transition-colors";
                tr.innerHTML = `
                    <td class="py-3 px-4">
                        <div class="flex items-center space-x-2.5">
                            <div class="w-7 h-7 rounded-lg bg-indigo-50 text-indigo-700 font-bold text-xs flex items-center justify-center shrink-0">
                                ${initialSafe}
                            </div>
                            <div class="min-w-0">
                                <span class="font-bold text-slate-900 block truncate">${nameSafe}</span>
                                <span class="text-[10px] text-slate-400 font-mono block">NISN: ${nisnSafe}</span>
                                <span class="text-[10px] text-indigo-600 font-mono font-semibold block">${dateRangeSafe}</span>
                            </div>
                        </div>
                    </td>
                    <td class="py-3 px-3">
                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200/60">
                            ${classSafe}
                        </span>
                    </td>
                    <td class="py-3 px-3">
                        <span class="font-semibold text-slate-800 block text-xs">${teacherSafe}</span>
                    </td>
                    <td class="py-3 px-3">
                        <span class="font-medium text-slate-700 block text-xs">${supervisorSafe}</span>
                    </td>
                    <td class="py-3 px-3 text-center">
                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[9px] font-bold border ${statusClass}">
                            ${statusSafe}
                        </span>
                    </td>
                    <td class="py-3 px-4 text-right whitespace-nowrap space-x-1">
                        <button type="button" onclick="openSingleReassignModal(${index})"
                                class="px-2 py-1 rounded-lg bg-indigo-50 text-indigo-700 text-[10px] font-bold border border-indigo-200 hover:bg-indigo-100 transition cursor-pointer"
                                title="Edit jadwal magang atau ganti pembimbing siswa ini">
                            Edit &amp; Pembimbing
                        </button>
                        ${transferBtnDesktop}
                        <button type="button" data-url="${unplotUrlSafe}" data-name="${nameSafe}" onclick="submitUnplot(this.dataset.url, this.dataset.name)"
                                class="px-2 py-1 rounded-lg bg-rose-50 text-rose-700 text-[10px] font-bold border border-rose-200 hover:bg-rose-100 transition cursor-pointer"
                                title="Batalkan penugasan siswa dari mitra ini">
                            Unplot
                        </button>
                    </td>
                `;
                studentTbody.appendChild(tr);

                if (studentCards) {
                    const card = document.createElement('div');
                    card.className = "rounded-2xl border border-slate-200/80 bg-white p-3.5 space-y-2.5 shadow-2xs";
                    card.innerHTML = `
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <div class="w-8 h-8 rounded-xl bg-indigo-50 text-indigo-700 font-bold text-xs flex items-center justify-center shrink-0">
                                    ${initialSafe}
                                </div>
                                <div class="min-w-0">
                                    <p class="font-bold text-slate-900 text-xs truncate">${nameSafe}</p>
                                    <p class="text-[10px] text-slate-400 font-mono">NISN: ${nisnSafe}</p>
                                </div>
                            </div>
                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold border shrink-0 ${statusClass}">
                                ${statusSafe}
                            </span>
                        </div>
                        <div class="grid grid-cols-1 gap-1.5 text-[11px] bg-slate-50/80 rounded-xl p-2.5 border border-slate-100">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-slate-400 font-semibold">Kelas</span>
                                <span class="font-bold text-indigo-700 text-right">${classSafe}</span>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-slate-400 font-semibold">Jadwal PKL</span>
                                <span class="font-mono font-bold text-indigo-700 text-right">${dateRangeSafe}</span>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-slate-400 font-semibold">Guru Pembimbing</span>
                                <span class="font-semibold text-slate-800 text-right">${teacherSafe}</span>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-slate-400 font-semibold">Mentor DU/DI</span>
                                <span class="font-medium text-slate-700 text-right">${supervisorSafe}</span>
                            </div>
                        </div>
                        <div class="grid ${st.can_transfer ? 'grid-cols-3' : 'grid-cols-2'} gap-2 pt-0.5">
                            <button type="button" onclick="openSingleReassignModal(${index})"
                                    class="px-2.5 py-2 rounded-xl bg-indigo-50 text-indigo-700 text-[11px] font-bold border border-indigo-200 hover:bg-indigo-100 transition cursor-pointer text-center">
                                Edit &amp; Pembimbing
                            </button>
                            ${transferBtnMobile}
                            <button type="button" data-url="${unplotUrlSafe}" data-name="${nameSafe}" onclick="submitUnplot(this.dataset.url, this.dataset.name)"
                                    class="px-2.5 py-2 rounded-xl bg-rose-50 text-rose-700 text-[11px] font-bold border border-rose-200 hover:bg-rose-100 transition cursor-pointer text-center">
                                Unplot
                            </button>
                        </div>
                    `;
                    studentCards.appendChild(card);
                }
            });
        } else {
            if (studentsListWrap) studentsListWrap.classList.add('hidden');
            studentsEmpty.classList.remove('hidden');
        }

        // 3. Populasi Tab Guru Pembimbing
        const teachers = Array.isArray(data.teachers) ? data.teachers : [];
        document.getElementById('modal-badge-teacher-count').textContent = teachers.length;

        const teacherContainer = document.getElementById('modal-teacher-container');
        const teachersEmpty = document.getElementById('modal-teachers-empty');
        const teacherSearchWrap = document.getElementById('modal-teacher-search-wrap');
        const teacherSearchInput = document.getElementById('modal-teacher-search');
        const teachersNoMatch = document.getElementById('modal-teachers-no-match');
        teacherContainer.innerHTML = '';
        if (teacherSearchInput) teacherSearchInput.value = '';
        if (teachersNoMatch) teachersNoMatch.classList.add('hidden');

        if (teachers.length > 0) {
            teachersEmpty.classList.add('hidden');
            teacherContainer.classList.remove('hidden');
            if (teacherSearchWrap) teacherSearchWrap.classList.remove('hidden');

            teachers.forEach(tc => {
                const tcNameSafe = escHtml(tc.name || '-');
                const tcInitialSafe = escHtml((tc.name || '?').charAt(0));
                const tcNipSafe = escHtml(tc.nip || '-');
                const tcEmailSafe = escHtml(tc.email || '');
                const tcPhoneSafe = tc.phone ? escHtml(tc.phone) : '';
                const tcCountSafe = escHtml(tc.student_count ?? 0);

                const card = document.createElement('div');
                card.className = "company-teacher-card p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 flex items-start space-x-3";
                card.setAttribute('data-teacher-search', `${tc.name || ''} ${tc.nip || ''} ${tc.email || ''}`.toLowerCase());
                card.innerHTML = `
                    <div class="w-9 h-9 rounded-xl bg-blue-100 text-blue-700 flex items-center justify-center font-bold text-xs shrink-0">
                        ${tcInitialSafe}
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between">
                            <span class="font-bold text-slate-900 block text-xs truncate">${tcNameSafe}</span>
                        </div>
                        <span class="text-[10px] text-slate-400 font-mono block">NIP: ${tcNipSafe}</span>
                        <div class="flex items-center space-x-2 mt-1 text-[11px] text-slate-500">
                            <span>${tcEmailSafe}</span>
                            ${tcPhoneSafe ? `<span>&bull; ${tcPhoneSafe}</span>` : ''}
                        </div>
                        <div class="flex items-center justify-between mt-2.5 pt-2 border-t border-slate-200/60">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-extrabold bg-blue-50 text-blue-700 border border-blue-200/80">
                                Membimbing ${tcCountSafe} Siswa di DU/DI ini
                            </span>
                            <button type="button"
                                    data-replace-teacher-id="${escHtml(tc.id)}"
                                    data-replace-teacher-name="${tcNameSafe}"
                                    data-replace-teacher-count="${tcCountSafe}"
                                    class="inline-flex items-center px-2.5 py-1 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-[10px] font-bold transition shadow-xs cursor-pointer">
                                Ganti Guru Ini
                            </button>
                        </div>
                    </div>
                `;
                teacherContainer.appendChild(card);
            });
        } else {
            teacherContainer.classList.add('hidden');
            teachersEmpty.classList.remove('hidden');
            if (teacherSearchWrap) teacherSearchWrap.classList.add('hidden');
        }

        // 4. Populasi Tab Mentor DU/DI
        const supervisors = Array.isArray(data.supervisors) ? data.supervisors : [];
        document.getElementById('modal-badge-mentor-count').textContent = supervisors.length;

        const mentorContainer = document.getElementById('modal-mentor-container');
        const mentorsEmpty = document.getElementById('modal-mentors-empty');
        mentorContainer.innerHTML = '';

        if (supervisors.length > 0) {
            mentorsEmpty.classList.add('hidden');
            mentorContainer.classList.remove('hidden');

            supervisors.forEach((sup, index) => {
                const supNameSafe = escHtml(sup.name || '-');
                const supInitialSafe = escHtml((sup.name || '?').charAt(0));
                const supPosSafe = escHtml(sup.position || '-');
                const supCountSafe = escHtml(sup.student_count ?? 0);
                const supEmailSafe = escHtml(sup.email || '');
                const supPhoneSafe = sup.phone ? escHtml(sup.phone) : '';

                const card = document.createElement('div');
                card.className = "p-3 rounded-2xl bg-white border border-slate-200 flex items-center justify-between gap-3";
                card.innerHTML = `
                    <div class="flex items-center space-x-3 min-w-0">
                        <div class="w-8 h-8 rounded-xl bg-emerald-100 text-emerald-800 font-bold text-xs flex items-center justify-center shrink-0">
                            ${supInitialSafe}
                        </div>
                        <div class="min-w-0">
                            <div class="flex items-center space-x-1.5 flex-wrap">
                                <span class="font-bold text-slate-900 text-xs block truncate">${supNameSafe}</span>
                                <span class="text-[9px] font-semibold px-1.5 py-0.2 rounded bg-slate-100 text-slate-600 border border-slate-200">
                                    ${supPosSafe}
                                </span>
                                <span class="text-[9px] font-extrabold px-1.5 py-0.2 rounded ${sup.has_students ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-500'}">
                                    ${supCountSafe} Siswa
                                </span>
                            </div>
                            <span class="text-[11px] text-slate-400 font-mono block truncate">${supEmailSafe} ${supPhoneSafe ? '&bull; ' + supPhoneSafe : ''}</span>
                        </div>
                    </div>

                    <div class="flex items-center space-x-1.5 shrink-0">
                        <button type="button" onclick="openEditSupervisorModal(${Number(index)})"
                                class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200 border border-slate-200 text-[10px] font-bold transition cursor-pointer"
                                title="Edit data profil & akun login mentor">
                            Edit
                        </button>
                        <button type="button" onclick="handleDestroySupervisor(${Number(index)})"
                                class="px-2.5 py-1 rounded-lg bg-rose-50 text-rose-700 hover:bg-rose-100 border border-rose-200 text-[10px] font-bold transition cursor-pointer"
                                title="Hapus akun mentor ini">
                            Hapus
                        </button>
                    </div>
                `;
                mentorContainer.appendChild(card);
            });
        } else {
            mentorContainer.classList.add('hidden');
            mentorsEmpty.classList.remove('hidden');
        }

        // Set action URL form tambah mentor baru
        document.getElementById('form-add-supervisor-to-company').action = data.store_supervisor_url;

        // Buka Modal
        document.getElementById('modal-edit-company').classList.remove('hidden');
    }

    let currentSingleStudent = null;
    let batchExcludedTeacherId = null;

    function renderBatchTeacherOptions() {
        if (!currentCompanyData) return;
        const tSelect = document.getElementById('batch-teacher-select');
        tSelect.innerHTML = '<option value="">-- Pilih Guru Pengganti --</option>';

        const showAll = document.getElementById('batch-toggle-all-teachers').checked;
        const companyMajorIds = Array.isArray(currentCompanyData.major_ids) ? currentCompanyData.major_ids : [];
        const allTeachers = getAllTeachers();

        let filteredTeachers = allTeachers;
        if (batchExcludedTeacherId) {
            filteredTeachers = filteredTeachers.filter(t => Number(t.id) !== Number(batchExcludedTeacherId));
        }

        if (!showAll && companyMajorIds.length > 0) {
            filteredTeachers = filteredTeachers.filter(t => {
                const tMajorIds = Array.isArray(t.major_ids) ? t.major_ids : [];
                return tMajorIds.length === 0 || tMajorIds.some(id => companyMajorIds.includes(id));
            });
        }

        if (filteredTeachers.length === 0) {
            const opt = document.createElement('option');
            opt.value = "";
            opt.textContent = "(Tidak ada guru di jurusan ini — centang 'Tampilkan semua jurusan')";
            tSelect.appendChild(opt);
        } else {
            filteredTeachers.forEach(t => {
                const opt = document.createElement('option');
                opt.value = t.id;
                const majorText = (t.major_codes && t.major_codes.length > 0) 
                    ? `[${t.major_codes.join(', ')}]` 
                    : '[Lintas Jurusan]';
                opt.textContent = `${t.name} ${majorText} (${t.email})`;
                tSelect.appendChild(opt);
            });
        }
    }

    function filterModalTeachers() {
        const input = document.getElementById('modal-teacher-search');
        const noMatch = document.getElementById('modal-teachers-no-match');
        const cards = document.querySelectorAll('#modal-teacher-container .company-teacher-card');
        if (!input) return;
        const q = input.value.trim().toLowerCase();
        let visible = 0;
        cards.forEach(card => {
            const hay = card.getAttribute('data-teacher-search') || '';
            const show = !q || hay.includes(q);
            card.classList.toggle('hidden', !show);
            if (show) visible++;
        });
        if (noMatch) {
            noMatch.classList.toggle('hidden', cards.length === 0 || visible > 0);
        }
    }

    function renderSingleTeacherOptions() {
        if (!currentSingleStudent) return;
        const st = currentSingleStudent;
        const tSelect = document.getElementById('single-reassign-teacher-select');
        tSelect.innerHTML = '';

        const showAll = document.getElementById('single-toggle-all-teachers').checked;
        const allTeachers = getAllTeachers();

        let filteredTeachers = allTeachers;
        if (!showAll && st.major_id) {
            filteredTeachers = filteredTeachers.filter(t => {
                const tMajorIds = Array.isArray(t.major_ids) ? t.major_ids : [];
                return tMajorIds.length === 0 || tMajorIds.includes(Number(st.major_id));
            });
        }

        if (filteredTeachers.length === 0) {
            const opt = document.createElement('option');
            opt.value = "";
            opt.textContent = "(Tidak ada guru di jurusan ini — centang 'Tampilkan semua jurusan')";
            tSelect.appendChild(opt);
        } else {
            filteredTeachers.forEach(t => {
                const opt = document.createElement('option');
                opt.value = t.id;
                const majorText = (t.major_codes && t.major_codes.length > 0) 
                    ? `[${t.major_codes.join(', ')}]` 
                    : '[Lintas Jurusan]';
                opt.textContent = `${t.name} ${majorText} (${t.email})`;
                if (Number(t.id) === Number(st.teacher_id)) opt.selected = true;
                tSelect.appendChild(opt);
            });
        }
    }

    function openSingleReassignModal(studentIndex) {
        if (!currentCompanyData || !currentCompanyData.students) return;
        const st = currentCompanyData.students[studentIndex];
        if (!st) return;

        currentSingleStudent = st;
        document.getElementById('single-reassign-student-name').textContent = `${st.name} (NISN: ${st.nisn}) - ${st.class}`;
        document.getElementById('single-major-hint').textContent = `Jurusan ${st.major || '-'}`;
        document.getElementById('single-toggle-all-teachers').checked = false;
        document.getElementById('single-reassign-start-date').value = st.start_date || '';
        document.getElementById('single-reassign-end-date').value = st.end_date || '';

        renderSingleTeacherOptions();

        // Populate supervisors
        const sSelect = document.getElementById('single-reassign-supervisor-select');
        sSelect.innerHTML = '<option value="">(Belum Ada / Lepas Mentor DU/DI)</option>';
        if (Array.isArray(currentCompanyData.supervisors)) {
            currentCompanyData.supervisors.forEach(s => {
                const opt = document.createElement('option');
                opt.value = s.id;
                opt.textContent = `${s.name} - ${s.position}`;
                if (Number(s.id) === Number(st.supervisor_id)) opt.selected = true;
                sSelect.appendChild(opt);
            });
        }

        const form = document.getElementById('form-single-reassign');
        form.action = st.reassign_url;

        document.getElementById('modal-single-reassign').classList.remove('hidden');
    }

    function openTransferFromCompanyModal(studentIndex) {
        if (!currentCompanyData || !currentCompanyData.students) return;
        const st = currentCompanyData.students[studentIndex];
        if (!st || !window.openTransferPlottingModal) return;

        window.openTransferPlottingModal({
            student_name: st.name,
            nisn: st.nisn,
            class_name: st.class,
            major_id: st.major_id,
            major_code: st.major,
            company_id: st.company_id || currentCompanyData.id,
            company_name: currentCompanyData.name,
            date_range_label: st.date_range_label,
            start_date: st.start_date,
            teacher_id: st.teacher_id,
            transfer_url: st.transfer_url,
        });
    }

    function openBatchReassignModal() {
        if (!currentCompanyData) return;

        batchExcludedTeacherId = null;
        document.getElementById('batch-reassign-modal-title').textContent = "Ganti Pembimbing Massal";
        document.getElementById('batch-reassign-company-name').textContent = currentCompanyData.name;
        document.getElementById('batch-notice-box').classList.add('hidden');
        document.getElementById('batch-filter-teacher-id').value = '';
        document.getElementById('batch-filter-supervisor-id').value = '';

        const majorCodes = Array.isArray(currentCompanyData.major_codes) && currentCompanyData.major_codes.length > 0 
            ? currentCompanyData.major_codes.join(', ') 
            : 'Lintas Jurusan';
        document.getElementById('batch-major-hint').textContent = `Jurusan: ${majorCodes}`;
        document.getElementById('batch-toggle-all-teachers').checked = false;

        const targetSelect = document.getElementById('batch-target-type-select');
        targetSelect.value = 'teacher';
        targetSelect.disabled = false;
        handleBatchTargetChange();

        renderBatchTeacherOptions();

        // Populate supervisors
        const sSelect = document.getElementById('batch-supervisor-select');
        sSelect.innerHTML = '<option value="">(Lepas Penugasan Mentor DU/DI)</option>';
        if (Array.isArray(currentCompanyData.supervisors)) {
            currentCompanyData.supervisors.forEach(s => {
                const opt = document.createElement('option');
                opt.value = s.id;
                opt.textContent = `${s.name} - ${s.position}`;
                sSelect.appendChild(opt);
            });
        }

        const form = document.getElementById('form-batch-reassign');
        form.action = currentCompanyData.batch_reassign_url;

        document.getElementById('modal-batch-reassign').classList.remove('hidden');
    }

    function openReplaceTeacherModal(teacherId, teacherName, studentCount) {
        if (!currentCompanyData) return;

        batchExcludedTeacherId = teacherId;
        document.getElementById('batch-reassign-modal-title').textContent = "Ganti Guru Pembimbing";
        document.getElementById('batch-reassign-company-name').textContent = currentCompanyData.name;

        const majorCodes = Array.isArray(currentCompanyData.major_codes) && currentCompanyData.major_codes.length > 0 
            ? currentCompanyData.major_codes.join(', ') 
            : 'Lintas Jurusan';
        document.getElementById('batch-major-hint').textContent = `Jurusan: ${majorCodes}`;
        document.getElementById('batch-toggle-all-teachers').checked = false;

        const noticeBox = document.getElementById('batch-notice-box');
        noticeBox.classList.remove('hidden');
        document.getElementById('batch-notice-text').innerHTML = `Memindahkan <b>${escHtml(studentCount)} siswa</b> di ${escHtml(currentCompanyData.name)} yang saat ini dibimbing oleh <b>${escHtml(teacherName)}</b> ke guru pembimbing baru.`;

        document.getElementById('batch-filter-teacher-id').value = teacherId;
        document.getElementById('batch-filter-supervisor-id').value = '';

        const targetSelect = document.getElementById('batch-target-type-select');
        targetSelect.value = 'teacher';
        targetSelect.disabled = false;
        handleBatchTargetChange();

        renderBatchTeacherOptions();

        const form = document.getElementById('form-batch-reassign');
        form.action = currentCompanyData.batch_reassign_url;

        document.getElementById('modal-batch-reassign').classList.remove('hidden');
    }

    function handleBatchTargetChange() {
        const type = document.getElementById('batch-target-type-select').value;
        const fieldT = document.getElementById('batch-field-teacher');
        const fieldS = document.getElementById('batch-field-supervisor');

        if (type === 'teacher') {
            fieldT.classList.remove('hidden');
            fieldS.classList.add('hidden');
            document.getElementById('batch-teacher-select').required = true;
        } else if (type === 'supervisor') {
            fieldT.classList.add('hidden');
            fieldS.classList.remove('hidden');
            document.getElementById('batch-teacher-select').required = false;
        } else {
            fieldT.classList.remove('hidden');
            fieldS.classList.remove('hidden');
            document.getElementById('batch-teacher-select').required = true;
        }
    }

    function openEditSupervisorModal(index) {
        if (!currentCompanyData || !currentCompanyData.supervisors) return;
        const sup = currentCompanyData.supervisors[index];
        if (!sup) return;

        document.getElementById('edit-sup-name').value = sup.name || '';
        document.getElementById('edit-sup-email').value = sup.email || '';
        document.getElementById('edit-sup-position').value = sup.position || '';
        document.getElementById('edit-sup-phone').value = sup.phone || '';
        document.getElementById('edit-sup-password').value = '';

        const form = document.getElementById('form-edit-supervisor');
        form.action = sup.update_url;

        document.getElementById('modal-edit-supervisor').classList.remove('hidden');
    }

    function handleDestroySupervisor(index) {
        if (!currentCompanyData || !currentCompanyData.supervisors) return;
        const sup = currentCompanyData.supervisors[index];
        if (!sup) return;

        if (!sup.has_students) {
            if (confirm(`Hapus akun mentor DU/DI "${sup.name}"?`)) {
                const form = document.getElementById('form-destroy-supervisor-from-modal');
                form.action = sup.destroy_url;
                syncReopenCompanyInputs(form);
                form.submit();
            }
            return;
        }

        // Has students: open safe removal modal
        document.getElementById('remove-sup-title-name').textContent = sup.name;
        document.getElementById('remove-sup-count').textContent = sup.student_count;

        const others = currentCompanyData.supervisors.filter(s => s.id !== sup.id);
        const reassignContainer = document.getElementById('remove-sup-opt-reassign-container');
        const selectReplacement = document.getElementById('remove-sup-replacement-select');

        selectReplacement.innerHTML = '';
        if (others.length > 0) {
            reassignContainer.classList.remove('hidden');
            others.forEach(s => {
                const opt = document.createElement('option');
                opt.value = s.id;
                opt.textContent = `${s.name} (${s.position})`;
                selectReplacement.appendChild(opt);
            });
            document.getElementById('radio-sup-reassign').checked = true;
        } else {
            reassignContainer.classList.add('hidden');
            document.getElementById('radio-sup-detach').checked = true;
        }

        toggleRemoveSupMode();

        const form = document.getElementById('form-remove-supervisor');
        form.action = sup.destroy_url;

        document.getElementById('modal-remove-supervisor').classList.remove('hidden');
    }

    function toggleRemoveSupMode() {
        const isDetach = document.getElementById('radio-sup-detach').checked;
        const sel = document.getElementById('remove-sup-replacement-select');
        const confirmDetach = document.getElementById('remove-sup-confirm-detach');

        if (isDetach) {
            if (sel) sel.disabled = true;
            confirmDetach.value = '1';
        } else {
            if (sel) sel.disabled = false;
            confirmDetach.value = '0';
        }
    }

    function submitUnplot(url, studentName) {
        if (confirm(`Batalkan penugasan PKL siswa "${studentName}" dari mitra industri ini?`)) {
            const form = document.getElementById('form-unplot-from-modal');
            form.action = url;
            syncReopenCompanyInputs(form);
            form.submit();
        }
    }

    function submitDestroySupervisor(url, mentorName) {
        if (confirm(`Hapus akun mentor lapangan "${mentorName}"?`)) {
            const form = document.getElementById('form-destroy-supervisor-from-modal');
            form.action = url;
            syncReopenCompanyInputs(form);
            form.submit();
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        const teacherContainerEl = document.getElementById('modal-teacher-container');
        if (teacherContainerEl) {
            teacherContainerEl.addEventListener('click', (e) => {
                const btn = e.target.closest('[data-replace-teacher-id]');
                if (!btn) return;
                openReplaceTeacherModal(
                    Number(btn.dataset.replaceTeacherId),
                    btn.dataset.replaceTeacherName || '',
                    Number(btn.dataset.replaceTeacherCount || 0)
                );
            });
        }

        [
            'form-edit-company',
            'form-add-supervisor-to-company',
            'form-single-reassign',
            'form-batch-reassign',
            'form-edit-supervisor',
            'form-remove-supervisor',
            'form-transfer-plotting',
        ].forEach((formId) => {
            const form = document.getElementById(formId);
            if (form) {
                form.addEventListener('submit', () => syncReopenCompanyInputs(form));
            }
        });

        const companyModalMap = @json($companyModalMap);
        const reopenCompanyId = @json($reopenCompanyId ?? session('reopen_company_id') ?? old('_reopen_company_id'));
        const reopenCompanyTab = @json($reopenCompanyTab ?? session('reopen_company_tab') ?? old('_reopen_company_tab') ?? 'tab-profile');

        if (reopenCompanyId && companyModalMap[String(reopenCompanyId)]) {
            openEditCompanyModal(companyModalMap[String(reopenCompanyId)], reopenCompanyTab);
            const currentUrl = new URL(window.location.href);
            if (currentUrl.searchParams.has('edit_company') || currentUrl.searchParams.has('tab')) {
                currentUrl.searchParams.delete('edit_company');
                currentUrl.searchParams.delete('tab');
                window.history.replaceState({}, '', currentUrl.toString());
            }
        }
    });
</script>
