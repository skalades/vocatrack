@props([
    'entityLabel' => 'Pengguna',
])

@php
    $entityLower = strtolower($entityLabel);
@endphp

<!-- Modal Reset Sandi {{ $entityLabel }} -->
<div id="modal-reset-account-password" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl w-full max-w-md shadow-2xl border border-slate-100 overflow-hidden">
        <div class="p-5 sm:p-6 border-b border-slate-100 flex items-center justify-between bg-slate-50/70">
            <div>
                <h3 class="font-bold text-slate-900 text-base">Reset Kata Sandi {{ $entityLabel }}</h3>
                <p id="reset-account-info" class="text-[11px] text-slate-500 mt-0.5 font-medium"></p>
            </div>
            <button type="button" onclick="document.getElementById('modal-reset-account-password').classList.add('hidden')" class="text-slate-400 hover:text-slate-600 p-1.5 rounded-lg hover:bg-slate-200/50 cursor-pointer">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <form id="reset-account-password-form" method="POST" class="p-5 sm:p-6 space-y-4">
            @csrf
            <div>
                <label for="reset-new-password-input" class="block text-xs font-bold text-slate-700 mb-1.5">Kata Sandi Baru Sementara</label>
                <input type="text" name="new_password" id="reset-new-password-input" minlength="8" maxlength="100"
                       placeholder="Kosongkan untuk dibuatkan otomatis (acak)"
                       class="w-full text-xs sm:text-sm px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 font-mono text-slate-900">
                <div class="flex flex-wrap items-center justify-between gap-2 mt-2">
                    <span class="text-[11px] text-slate-400 font-medium">Minimal 8 karakter, atau kosongkan untuk acak.</span>
                    <button type="button" onclick="fillDefaultResetPassword()" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold border border-slate-200 cursor-pointer">
                        Pakai Sandi Default (password)
                    </button>
                </div>
            </div>
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <label for="reset-require-password-change" class="block text-xs font-bold text-slate-800 cursor-pointer">
                        Wajibkan {{ $entityLower }} ganti password saat login
                    </label>
                    <span id="reset-require-hint" class="block text-[11px] text-slate-500 mt-0.5 leading-snug">
                        Jika nonaktif, {{ $entityLower }} langsung masuk tanpa muncul popup wajib ganti password.
                    </span>
                </div>
                <label class="relative inline-flex items-center cursor-pointer shrink-0 mt-0.5">
                    <input type="hidden" name="require_password_change" value="0">
                    <input type="checkbox" name="require_password_change" id="reset-require-password-change" value="1" checked class="sr-only peer" onchange="updateResetRequireHint(this)">
                    <div class="w-10 h-5 bg-slate-300 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-indigo-600"></div>
                </label>
            </div>
            <div class="flex items-center justify-end space-x-2.5 pt-3 border-t border-slate-100">
                <x-button type="button" variant="secondary" size="md" onclick="document.getElementById('modal-reset-account-password').classList.add('hidden')">
                    Batal
                </x-button>
                <x-button type="submit" variant="primary" size="md">
                    Reset Sandi Sekarang
                </x-button>
            </div>
        </form>
    </div>
</div>

@if(is_array(session('temporary_credential')))
    @php
        $resetCred = session('temporary_credential');
        $resetEmail = $resetCred['email'] ?? '-';
        $resetPassword = $resetCred['password'] ?? '';
        $resetContext = $resetCred['context'] ?? $entityLabel;
        $resetRequireChange = (bool) ($resetCred['require_password_change'] ?? true);
    @endphp
    <!-- Popup Hasil Reset Sandi (Siap Salin Email & Password) -->
    <div id="modal-reset-credential-popup" class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
        <div class="bg-white rounded-3xl w-full max-w-md shadow-2xl border border-slate-100 overflow-hidden">
            <div class="p-5 sm:p-6 border-b border-slate-100 flex items-center justify-between bg-emerald-50/70">
                <div class="flex items-center gap-2.5">
                    <span class="w-8 h-8 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                    </span>
                    <div>
                        <h3 class="font-bold text-slate-900 text-base">Kata Sandi Berhasil Direset</h3>
                        <p class="text-[11px] text-slate-600 font-medium">{{ $resetContext }}</p>
                    </div>
                </div>
                <button type="button" onclick="document.getElementById('modal-reset-credential-popup').remove()" class="text-slate-400 hover:text-slate-600 p-1.5 rounded-lg hover:bg-slate-200/50 cursor-pointer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="p-5 sm:p-6 space-y-3 text-xs">
                <div class="p-3 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400">Email Login</span>
                            <code id="popup-reset-email" class="font-mono font-bold text-slate-900 text-xs sm:text-sm break-all select-all">{{ $resetEmail }}</code>
                        </div>
                        <button type="button" onclick="copyResetCredentialText('{{ addslashes($resetEmail) }}', this)" class="px-2.5 py-1.5 rounded-lg bg-white hover:bg-slate-100 text-slate-700 text-[11px] font-bold border border-slate-200 shrink-0 cursor-pointer">
                            Salin
                        </button>
                    </div>
                    <div class="border-t border-slate-200/70 pt-2.5 flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400">Password Baru</span>
                            <code id="popup-reset-password" class="font-mono font-bold text-indigo-700 text-xs sm:text-sm break-all select-all">{{ $resetPassword }}</code>
                        </div>
                        <button type="button" onclick="copyResetCredentialText('{{ addslashes($resetPassword) }}', this)" class="px-2.5 py-1.5 rounded-lg bg-white hover:bg-slate-100 text-slate-700 text-[11px] font-bold border border-slate-200 shrink-0 cursor-pointer">
                            Salin
                        </button>
                    </div>
                </div>
                <p class="text-[11px] text-slate-500 leading-relaxed">
                    @if($resetRequireChange)
                        Bagikan kredensial di atas kepada {{ $entityLower }}. {{ $entityLabel }} wajib mengganti kata sandi saat login berikutnya.
                    @else
                        Bagikan kredensial di atas kepada {{ $entityLower }}. {{ $entityLabel }} dapat langsung login tanpa wajib mengganti kata sandi.
                    @endif
                </p>
                <div class="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button"
                            onclick="copyResetCredentialText('Email: {{ addslashes($resetEmail) }}\nPassword: {{ addslashes($resetPassword) }}', this)"
                            class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-xs cursor-pointer inline-flex items-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                        <span>Salin Email &amp; Password</span>
                    </button>
                    <x-button type="button" variant="secondary" size="md" onclick="document.getElementById('modal-reset-credential-popup').remove()">
                        Tutup
                    </x-button>
                </div>
            </div>
        </div>
    </div>
@endif

@push('scripts')
<script>
    const RESET_ENTITY_LOWER = @json($entityLower);

    function updateResetRequireHint(checkbox) {
        const hint = document.getElementById('reset-require-hint');
        if (!hint || !checkbox) return;
        if (checkbox.checked) {
            hint.textContent = `Aktif: ${RESET_ENTITY_LOWER} wajib mengganti password pada login berikutnya.`;
        } else {
            hint.textContent = `Nonaktif: ${RESET_ENTITY_LOWER} dapat langsung masuk tanpa popup wajib ganti password.`;
        }
    }

    function openResetPasswordModal(data) {
        const form = document.getElementById('reset-account-password-form');
        const info = document.getElementById('reset-account-info');
        const input = document.getElementById('reset-new-password-input');
        const toggle = document.getElementById('reset-require-password-change');
        if (form) form.action = data.reset_url;
        if (info) info.textContent = `${data.name} (${data.email})`;
        if (input) input.value = '';
        if (toggle) {
            toggle.checked = !Boolean(data.skip_prompt);
            updateResetRequireHint(toggle);
        }
        document.getElementById('modal-reset-account-password').classList.remove('hidden');
        if (input) input.focus();
    }

    function fillDefaultResetPassword() {
        const input = document.getElementById('reset-new-password-input');
        if (input) {
            input.value = 'password';
            input.focus();
        }
    }

    function copyResetCredentialText(text, btn) {
        if (!text || !navigator.clipboard || !navigator.clipboard.writeText) return;
        navigator.clipboard.writeText(text).then(() => {
            const label = btn.querySelector('span') || btn;
            const prev = label.textContent;
            label.textContent = 'Tersalin!';
            setTimeout(() => { label.textContent = prev; }, 1400);
        });
    }
</script>
@endpush
