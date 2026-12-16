@props([
    'prefix' => 'add',
    'accent' => 'indigo',
    'showRemove' => false,
])

@php
    $fileAccent = $accent === 'emerald'
        ? 'file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100'
        : 'file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100';
    $iconAccent = $accent === 'emerald' ? 'text-emerald-600' : 'text-indigo-600';
@endphp

<div class="p-3.5 rounded-2xl bg-slate-50/80 border border-slate-200/80 space-y-2.5">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2 min-w-0">
            <svg class="w-4 h-4 {{ $iconAccent }} shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
            </svg>
            <span class="text-xs font-bold text-slate-800">Logo Resmi Perusahaan <span class="text-slate-400 font-medium">(Opsional — Untuk Sertifikat)</span></span>
        </div>
        <span class="text-[10px] text-slate-500 font-semibold">PNG, JPG, WEBP (Maks. 2MB)</span>
    </div>

    <div class="flex flex-col sm:flex-row items-start sm:items-center gap-3.5 pt-0.5">
        <div class="w-16 h-16 rounded-2xl bg-white border border-slate-200/90 shadow-2xs flex items-center justify-center p-1.5 overflow-hidden shrink-0">
            <img id="{{ $prefix }}-logo-preview-img" src="" alt="Preview Logo Perusahaan" class="hidden w-full h-full object-contain">
            <div id="{{ $prefix }}-logo-placeholder" class="text-center">
                <svg class="w-6 h-6 text-slate-300 mx-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                </svg>
                <span class="text-[9px] text-slate-400 font-bold block mt-0.5 leading-none">Belum Ada</span>
            </div>
        </div>

        <div class="flex-1 space-y-1.5 w-full min-w-0">
            <input type="file"
                   name="logo"
                   id="{{ $prefix }}-logo-input"
                   accept="image/png,image/jpeg,image/webp"
                   onchange="window.previewCompanyLogo('{{ $prefix }}', this)"
                   class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3.5 file:rounded-xl file:border-0 file:text-xs file:font-bold {{ $fileAccent }} transition-all cursor-pointer">
            <p class="text-[11px] text-slate-500 leading-snug">
                Disarankan menggunakan logo berlatar transparan (.PNG) agar rapi saat dicetak pada sertifikat PKL.
            </p>
            @if($showRemove)
                <label id="{{ $prefix }}-remove-logo-wrap" class="hidden inline-flex items-center gap-1.5 pt-0.5 text-xs font-semibold text-rose-600 cursor-pointer">
                    <input type="checkbox" name="remove_logo" id="{{ $prefix }}-remove-logo" value="1" class="rounded border-slate-300 text-rose-600 focus:ring-rose-500">
                    <span>Hapus logo perusahaan saat ini</span>
                </label>
            @endif
        </div>
    </div>
</div>

@once
    <script>
        window.previewCompanyLogo = function (prefix, input) {
            const img = document.getElementById(prefix + '-logo-preview-img');
            const placeholder = document.getElementById(prefix + '-logo-placeholder');
            const removeCheck = document.getElementById(prefix + '-remove-logo');

            if (input && input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function (e) {
                    if (img) {
                        img.src = e.target.result;
                        img.classList.remove('hidden');
                    }
                    if (placeholder) {
                        placeholder.classList.add('hidden');
                    }
                    if (removeCheck) {
                        removeCheck.checked = false;
                    }
                };
                reader.readAsDataURL(input.files[0]);
            }
        };

        window.populateCompanyLogoField = function (prefix, logoUrl) {
            const input = document.getElementById(prefix + '-logo-input');
            const img = document.getElementById(prefix + '-logo-preview-img');
            const placeholder = document.getElementById(prefix + '-logo-placeholder');
            const removeWrap = document.getElementById(prefix + '-remove-logo-wrap');
            const removeCheck = document.getElementById(prefix + '-remove-logo');

            if (input) {
                input.value = '';
            }
            if (removeCheck) {
                removeCheck.checked = false;
            }

            if (logoUrl) {
                if (img) {
                    img.src = logoUrl;
                    img.classList.remove('hidden');
                }
                if (placeholder) {
                    placeholder.classList.add('hidden');
                }
                if (removeWrap) {
                    removeWrap.classList.remove('hidden');
                }
            } else {
                if (img) {
                    img.src = '';
                    img.classList.add('hidden');
                }
                if (placeholder) {
                    placeholder.classList.remove('hidden');
                }
                if (removeWrap) {
                    removeWrap.classList.add('hidden');
                }
            }
        };
    </script>
@endonce
