@php
    $wrapId = $wrapId ?? 'target-company-wrap';
    $selectId = $selectId ?? 'target-company-select';
    $majorSelectId = $majorSelectId ?? 'target-major-select';
    $roleSelectId = $roleSelectId ?? null;
    $companyList = $companies ?? collect();
@endphp

<div id="{{ $wrapId }}" class="hidden p-3 rounded-2xl bg-indigo-50/50 border border-indigo-100/90 space-y-1.5">
    <div class="flex items-center justify-between gap-2">
        <label for="{{ $selectId }}" class="block text-xs font-bold text-slate-700">
            Target Perusahaan (DU/DI) <span class="text-slate-400 font-normal">(Opsional)</span>
        </label>
        <span class="text-[10px] font-bold text-indigo-700 bg-white border border-indigo-200/70 px-2 py-0.5 rounded-md">
            Sesuai Jurusan + Lintas
        </span>
    </div>
    <select name="target_company_id"
            id="{{ $selectId }}"
            data-searchable-select
            data-search-placeholder="Cari nama perusahaan DU/DI..."
            class="w-full text-xs font-medium p-2.5 rounded-xl bg-white border border-slate-200 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 text-slate-900">
        <option value="">Semua Perusahaan</option>
        @foreach($companyList as $cp)
            <option value="{{ $cp->id }}" data-majors="{{ $cp->majors->pluck('id')->join(',') }}">
                {{ $cp->name }} {{ $cp->majors->isNotEmpty() ? '[' . $cp->majors->pluck('code')->join(', ') . ']' : '[Lintas Jurusan]' }}
            </option>
        @endforeach
    </select>
    <p class="text-[10px] text-slate-500 leading-snug">
        Hanya menampilkan perusahaan yang terhubung dengan jurusan terpilih &amp; lintas jurusan. Kosongkan untuk mengirim ke seluruh perusahaan pada jurusan tersebut.
    </p>
</div>

@once
<script>
    window.syncAnnouncementCompanyTarget = function (majorSelectId, wrapId, companySelectId, roleSelectId = null, presetCompanyId = '') {
        const majorEl = document.getElementById(majorSelectId);
        const wrapEl = document.getElementById(wrapId);
        const companyEl = document.getElementById(companySelectId);
        const roleEl = roleSelectId ? document.getElementById(roleSelectId) : null;
        if (!majorEl || !wrapEl || !companyEl) return;

        const isKepsek = roleEl && roleEl.value === 'kepala-sekolah';
        const majorVal = isKepsek ? '' : (majorEl.value || '');

        if (isKepsek) {
            majorEl.value = '';
        }

        if (!majorVal) {
            wrapEl.classList.add('hidden');
            companyEl.value = '';
            return;
        }

        wrapEl.classList.remove('hidden');

        if (window.filterSelectOptionsByMajor) {
            window.filterSelectOptionsByMajor(companyEl, majorVal, '');
        }

        if (presetCompanyId !== undefined && presetCompanyId !== null) {
            const targetVal = String(presetCompanyId);
            const matchOpt = Array.from(companyEl.options).find(
                o => o.value === targetVal && o.style.display !== 'none'
            );
            companyEl.value = matchOpt ? targetVal : '';
        }
    };
</script>
@endonce
