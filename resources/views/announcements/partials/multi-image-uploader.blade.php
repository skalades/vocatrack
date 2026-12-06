@php
    $prefix = $prefix ?? 'ann-add';
    $maxImages = $maxImages ?? \App\Services\AnnouncementService::MAX_IMAGES;
    $showExisting = $showExisting ?? false;
    $label = $label ?? 'Gambar / Banner Pengumuman (Opsional, maks. ' . $maxImages . ' foto)';
@endphp

<div class="space-y-2" data-multi-image-uploader="{{ $prefix }}" data-max-images="{{ $maxImages }}">
    <div class="flex items-center justify-between gap-2">
        <label for="{{ $prefix }}-images-input" class="block text-xs font-bold text-slate-700">{{ $label }}</label>
        <span id="{{ $prefix }}-images-counter" class="text-[10.5px] font-bold text-[#0B5E4E] bg-[#DDF3EC] px-2 py-0.5 rounded-full">
            0 / {{ $maxImages }} foto
        </span>
    </div>

    @if($showExisting)
        <div id="{{ $prefix }}-existing-wrapper" class="hidden space-y-2 p-3 rounded-2xl bg-slate-50 border border-slate-200/80">
            <div class="flex items-center justify-between gap-2">
                <p class="text-[11px] font-bold text-slate-600">Gambar Saat Ini (klik tanda silang untuk menghapus):</p>
                <label class="inline-flex items-center gap-1.5 text-[11px] font-bold text-rose-600 cursor-pointer">
                    <input type="checkbox" name="remove_image" id="{{ $prefix }}-remove-all" value="1"
                           onchange="window.vtAnnUploader?.toggleRemoveAll('{{ $prefix }}', this.checked)"
                           class="rounded text-rose-600 focus:ring-rose-500">
                    <span>Hapus semua</span>
                </label>
            </div>
            <div id="{{ $prefix }}-existing-grid" class="grid grid-cols-3 sm:grid-cols-5 gap-2"></div>
            <div id="{{ $prefix }}-removed-inputs"></div>
        </div>
    @endif

    <div class="flex flex-wrap items-center gap-2.5">
        <label for="{{ $prefix }}-images-input"
               class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-[#DDF3EC] hover:bg-[#CBECE0] text-[#0B2B25] border border-[#B5E3D4] text-xs font-extrabold cursor-pointer transition-colors active:scale-95">
            <svg class="w-4 h-4 text-[#0F7A66]" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
            </svg>
            <span>Pilih / Tambah Foto</span>
        </label>
        <input type="file"
               id="{{ $prefix }}-images-input"
               name="images[]"
               multiple
               accept="image/png,image/jpeg,image/webp"
               onchange="window.vtAnnUploader?.handleFiles('{{ $prefix }}', this)"
               class="hidden">
        <span class="text-[10.5px] text-slate-400 font-medium">JPG, PNG, WEBP · maks 2MB/foto · bisa pilih lebih dari 1</span>
    </div>

    <p id="{{ $prefix }}-images-error" class="hidden text-[11px] font-bold text-rose-600"></p>

    <div id="{{ $prefix }}-new-preview-grid" class="hidden grid grid-cols-3 sm:grid-cols-5 gap-2 pt-1"></div>
</div>

@once
<script>
    window.vtAnnUploader = (function () {
        const state = {};

        function getState(prefix) {
            if (!state[prefix]) {
                const root = document.querySelector(`[data-multi-image-uploader="${prefix}"]`);
                state[prefix] = {
                    max: parseInt(root?.dataset.maxImages || '5', 10),
                    files: [],
                    existingPaths: [],
                    removedPaths: new Set(),
                    removeAll: false,
                };
            }
            return state[prefix];
        }

        function syncInputFiles(prefix) {
            const st = getState(prefix);
            const input = document.getElementById(`${prefix}-images-input`);
            if (!input) return;
            try {
                const dt = new DataTransfer();
                st.files.forEach(f => dt.items.add(f));
                input.files = dt.files;
            } catch (e) {
                // Fallback browser lama tanpa DataTransfer constructor
            }
        }

        function activeExistingCount(st) {
            if (st.removeAll) return 0;
            return st.existingPaths.filter(p => !st.removedPaths.has(p)).length;
        }

        function updateCounter(prefix) {
            const st = getState(prefix);
            const counter = document.getElementById(`${prefix}-images-counter`);
            if (!counter) return;
            const total = activeExistingCount(st) + st.files.length;
            counter.textContent = `${total} / ${st.max} foto`;
        }

        function showError(prefix, message) {
            const el = document.getElementById(`${prefix}-images-error`);
            if (!el) return;
            if (message) {
                el.textContent = message;
                el.classList.remove('hidden');
            } else {
                el.textContent = '';
                el.classList.add('hidden');
            }
        }

        function renderNewPreviews(prefix) {
            const st = getState(prefix);
            const grid = document.getElementById(`${prefix}-new-preview-grid`);
            if (!grid) return;

            grid.innerHTML = '';
            if (st.files.length === 0) {
                grid.classList.add('hidden');
                updateCounter(prefix);
                return;
            }

            grid.classList.remove('hidden');
            st.files.forEach((file, idx) => {
                const card = document.createElement('div');
                card.className = 'relative group aspect-square rounded-xl overflow-hidden bg-slate-100 border border-slate-200';

                const img = document.createElement('img');
                img.className = 'w-full h-full object-cover';
                img.alt = file.name;
                const reader = new FileReader();
                reader.onload = e => { img.src = e.target.result; };
                reader.readAsDataURL(file);

                const badge = document.createElement('span');
                badge.className = 'absolute bottom-1 left-1 px-1.5 py-0.5 rounded-md bg-[#0B2B25]/80 text-[#C6F26B] text-[9px] font-extrabold';
                badge.textContent = 'Baru';

                const removeBtn = document.createElement('button');
                removeBtn.type = 'button';
                removeBtn.setAttribute('aria-label', 'Hapus foto');
                removeBtn.className = 'absolute top-1 right-1 w-5 h-5 rounded-full bg-rose-600 hover:bg-rose-700 text-white flex items-center justify-center shadow-xs cursor-pointer text-[11px] font-black leading-none';
                removeBtn.textContent = '×';
                removeBtn.onclick = () => removeNewFile(prefix, idx);

                card.append(img, badge, removeBtn);
                grid.appendChild(card);
            });

            updateCounter(prefix);
        }

        function renderExisting(prefix) {
            const st = getState(prefix);
            const wrap = document.getElementById(`${prefix}-existing-wrapper`);
            const grid = document.getElementById(`${prefix}-existing-grid`);
            const hiddenWrap = document.getElementById(`${prefix}-removed-inputs`);
            if (!wrap || !grid || !hiddenWrap) return;

            grid.innerHTML = '';
            hiddenWrap.innerHTML = '';

            if (st.existingPaths.length === 0) {
                wrap.classList.add('hidden');
                updateCounter(prefix);
                return;
            }

            wrap.classList.remove('hidden');
            st.existingPaths.forEach(path => {
                const isRemoved = st.removeAll || st.removedPaths.has(path);
                const card = document.createElement('div');
                card.className = 'relative aspect-square rounded-xl overflow-hidden bg-slate-100 border ' + (isRemoved ? 'border-rose-300 opacity-45' : 'border-slate-200');

                const img = document.createElement('img');
                img.src = `/storage/${path}`;
                img.alt = 'Foto pengumuman';
                img.className = 'w-full h-full object-cover';

                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'absolute top-1 right-1 px-1.5 h-5 rounded-full text-[10px] font-extrabold shadow-xs cursor-pointer ' + (isRemoved ? 'bg-slate-800 text-white' : 'bg-rose-600 hover:bg-rose-700 text-white');
                btn.textContent = isRemoved ? 'Batal' : '×';
                btn.title = isRemoved ? 'Batalkan penghapusan foto' : 'Tandai foto untuk dihapus';
                btn.onclick = () => toggleExistingPath(prefix, path);

                card.append(img, btn);
                grid.appendChild(card);

                if (st.removedPaths.has(path) && !st.removeAll) {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'removed_images[]';
                    input.value = path;
                    hiddenWrap.appendChild(input);
                }
            });

            updateCounter(prefix);
        }

        function handleFiles(prefix, inputEl) {
            const st = getState(prefix);
            showError(prefix, '');
            const incoming = Array.from(inputEl.files || []);
            if (incoming.length === 0) return;

            const remaining = Math.max(0, st.max - activeExistingCount(st) - st.files.length);
            if (remaining <= 0) {
                showError(prefix, `Maksimal ${st.max} foto per pengumuman. Hapus sebagian foto terlebih dahulu.`);
                syncInputFiles(prefix);
                return;
            }

            let skippedOversize = 0;
            let skippedLimit = 0;

            incoming.forEach(file => {
                if (file.size > 2 * 1024 * 1024) {
                    skippedOversize++;
                    return;
                }
                if ((activeExistingCount(st) + st.files.length) >= st.max) {
                    skippedLimit++;
                    return;
                }
                st.files.push(file);
            });

            const notes = [];
            if (skippedOversize > 0) notes.push(`${skippedOversize} foto melebihi batas 2MB dilewati.`);
            if (skippedLimit > 0) notes.push(`${skippedLimit} foto melebihi batas maksimal ${st.max} foto dilewati.`);
            if (notes.length > 0) showError(prefix, notes.join(' '));

            syncInputFiles(prefix);
            renderNewPreviews(prefix);
        }

        function removeNewFile(prefix, idx) {
            const st = getState(prefix);
            st.files.splice(idx, 1);
            showError(prefix, '');
            syncInputFiles(prefix);
            renderNewPreviews(prefix);
        }

        function toggleExistingPath(prefix, path) {
            const st = getState(prefix);
            if (st.removeAll) {
                st.removeAll = false;
                const cb = document.getElementById(`${prefix}-remove-all`);
                if (cb) cb.checked = false;
            }
            if (st.removedPaths.has(path)) {
                if ((activeExistingCount(st) + 1 + st.files.length) > st.max) {
                    showError(prefix, `Maksimal ${st.max} foto total. Hapus foto baru terlebih dahulu.`);
                    return;
                }
                st.removedPaths.delete(path);
            } else {
                st.removedPaths.add(path);
            }
            showError(prefix, '');
            renderExisting(prefix);
        }

        function toggleRemoveAll(prefix, checked) {
            const st = getState(prefix);
            st.removeAll = Boolean(checked);
            if (st.removeAll) {
                st.removedPaths.clear();
            }
            showError(prefix, '');
            renderExisting(prefix);
        }

        function reset(prefix, existingPaths = []) {
            const st = getState(prefix);
            st.files = [];
            st.existingPaths = Array.isArray(existingPaths) ? existingPaths.filter(Boolean) : [];
            st.removedPaths = new Set();
            st.removeAll = false;
            const cb = document.getElementById(`${prefix}-remove-all`);
            if (cb) cb.checked = false;
            const input = document.getElementById(`${prefix}-images-input`);
            if (input) input.value = '';
            showError(prefix, '');
            renderExisting(prefix);
            renderNewPreviews(prefix);
        }

        return { handleFiles, removeNewFile, toggleExistingPath, toggleRemoveAll, reset };
    })();
</script>
@endonce
