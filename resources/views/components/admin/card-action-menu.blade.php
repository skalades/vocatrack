@props([
    'label' => 'Aksi lainnya',
    'align' => 'right',
])

<div class="relative inline-flex shrink-0" data-admin-action-menu>
    <button type="button"
            onclick="toggleAdminCardMenu(this, event)"
            aria-haspopup="menu"
            aria-expanded="false"
            title="{{ $label }}"
            aria-label="{{ $label }}"
            class="w-9 h-8.5 rounded-xl bg-slate-100 hover:bg-slate-200 active:scale-95 text-slate-600 border border-slate-200/80 flex items-center justify-center transition-all cursor-pointer">
        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24">
            <circle cx="12" cy="5" r="1.8"/>
            <circle cx="12" cy="12" r="1.8"/>
            <circle cx="12" cy="19" r="1.8"/>
        </svg>
    </button>

    <div data-admin-action-panel
         role="menu"
         class="hidden absolute {{ $align === 'left' ? 'left-0' : 'right-0' }} bottom-full mb-1.5 w-48 rounded-2xl bg-white border border-slate-200/90 shadow-xl shadow-slate-900/15 py-1.5 z-40 divide-y divide-slate-100/80 animate-in fade-in zoom-in-95 duration-150">
        {{ $slot }}
    </div>
</div>

@once
<script>
    function closeAllAdminCardMenus(exceptPanel) {
        document.querySelectorAll('[data-admin-action-panel]').forEach(function (panel) {
            if (panel !== exceptPanel && !panel.classList.contains('hidden')) {
                panel.classList.add('hidden');
                const btn = panel.closest('[data-admin-action-menu]')?.querySelector('button[aria-haspopup="menu"]');
                if (btn) btn.setAttribute('aria-expanded', 'false');
            }
        });
    }

    function toggleAdminCardMenu(btn, event) {
        if (event) event.stopPropagation();
        const wrap = btn.closest('[data-admin-action-menu]');
        const panel = wrap ? wrap.querySelector('[data-admin-action-panel]') : null;
        if (!panel) return;

        const willOpen = panel.classList.contains('hidden');
        closeAllAdminCardMenus(panel);

        if (willOpen) {
            // Flip downward if near top of viewport
            const rect = btn.getBoundingClientRect();
            if (rect.top < 220) {
                panel.classList.remove('bottom-full', 'mb-1.5');
                panel.classList.add('top-full', 'mt-1.5');
            } else {
                panel.classList.remove('top-full', 'mt-1.5');
                panel.classList.add('bottom-full', 'mb-1.5');
            }
            panel.classList.remove('hidden');
            btn.setAttribute('aria-expanded', 'true');
        } else {
            panel.classList.add('hidden');
            btn.setAttribute('aria-expanded', 'false');
        }
    }

    document.addEventListener('click', function (e) {
        if (!e.target.closest('[data-admin-action-menu]')) {
            closeAllAdminCardMenus(null);
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeAllAdminCardMenus(null);
        }
    });
</script>
@endonce
