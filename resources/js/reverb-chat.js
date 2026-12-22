import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

import { safeUrl } from './utils/dom';

function getMeta(name) {
    return document.querySelector(`meta[name="${name}"]`)?.getAttribute('content') || '';
}

function getReverbConfig() {
    // Gunakan meta server sebagai satu-satunya saklar runtime agar BROADCAST_CONNECTION=null
    // tidak tetap memaksa koneksi WebSocket dari variabel VITE_* hasil build lama.
    if (getMeta('reverb-enabled') !== '1') {
        return null;
    }

    const key = getMeta('reverb-key') || '';
    const host = getMeta('reverb-host') || '';
    const scheme = getMeta('reverb-scheme') || 'https';
    const rawPort = getMeta('reverb-port') || (scheme === 'https' ? '443' : '80');
    const port = parseInt(rawPort, 10) || (scheme === 'https' ? 443 : 80);

    if (!key || !host) {
        return null;
    }

    return { key, host, port, scheme };
}

// ---------------------------------------------------------------------------
// WhatsApp-style Notification Sound (Web Audio API — zero external MP3 files)
// & Browser Tab Title Badge
// ---------------------------------------------------------------------------
let audioCtx = null;
let audioUnlocked = false;

function unlockAudioContext() {
    if (audioUnlocked) return;
    try {
        const Ctx = window.AudioContext || window.webkitAudioContext;
        if (!Ctx) return;
        if (!audioCtx) audioCtx = new Ctx();
        if (audioCtx.state === 'suspended') {
            audioCtx.resume().catch(() => {});
        }
        audioUnlocked = true;
    } catch {
        // Non-blocking bila browser memblokir AudioContext
    }
}

function registerAudioUnlockListeners() {
    if (window.__vtAudioUnlockRegistered) return;
    window.__vtAudioUnlockRegistered = true;
    ['pointerdown', 'keydown', 'touchstart'].forEach((evt) => {
        window.addEventListener(evt, unlockAudioContext, { passive: true, once: true });
    });
}

function playNotificationChime(subtle = false) {
    try {
        const Ctx = window.AudioContext || window.webkitAudioContext;
        if (!Ctx) return;
        if (!audioCtx) audioCtx = new Ctx();
        if (audioCtx.state === 'suspended') {
            audioCtx.resume().catch(() => {});
        }
        if (audioCtx.state !== 'running') return;

        const now = audioCtx.currentTime;
        const playTone = (freq, startOffset, duration, peakGain) => {
            const osc = audioCtx.createOscillator();
            const gain = audioCtx.createGain();
            osc.type = 'sine';
            osc.frequency.setValueAtTime(freq, now + startOffset);
            gain.gain.setValueAtTime(0.0001, now + startOffset);
            gain.gain.exponentialRampToValueAtTime(peakGain, now + startOffset + 0.015);
            gain.gain.exponentialRampToValueAtTime(0.0001, now + startOffset + duration);
            osc.connect(gain);
            gain.connect(audioCtx.destination);
            osc.start(now + startOffset);
            osc.stop(now + startOffset + duration + 0.02);
        };

        if (subtle) {
            // Soft single pop ala WhatsApp saat pesan masuk di room yang sedang aktif
            playTone(740, 0, 0.11, 0.07);
        } else {
            // Crisp two-note chime ala WhatsApp saat pesan masuk di halaman lain / tab background
            playTone(660, 0, 0.12, 0.11);
            playTone(990, 0.09, 0.18, 0.12);
        }
    } catch {
        // Abaikan bila perangkat bisu / tidak mendukung Web Audio
    }
}

const originalDocumentTitle = document.title;
let unreadTabTitleCount = 0;

function bumpTabTitle() {
    unreadTabTitleCount += 1;
    document.title = `(${unreadTabTitleCount}) ${originalDocumentTitle}`;
}

function resetTabTitle() {
    if (unreadTabTitleCount > 0) {
        unreadTabTitleCount = 0;
        document.title = originalDocumentTitle;
    }
}

function showBrowserDesktopNotification({ title, message, url, tag }) {
    // Jika perangkat sudah berlangganan Web Push (Service Worker), hindari notifikasi OS ganda
    if (window.__vtWebPushSubscribed === true) {
        return;
    }
    if (!('Notification' in window) || Notification.permission !== 'granted') {
        return;
    }
    try {
        const notif = new Notification(title || 'VokaTrack PKL', {
            body: message || 'Ada pesan baru masuk.',
            icon: '/images/logo.png',
            badge: '/images/logo.png',
            tag: tag || 'vokatrack-chat',
            renotify: true,
        });
        notif.onclick = () => {
            window.focus();
            if (url && url !== '#') {
                window.location.href = url;
            }
            notif.close();
        };
    } catch {
        // Fallback diam bila browser membatasi constructor Notification (misal sebagian mobile WebView)
    }
}

// ---------------------------------------------------------------------------
// Bubble Builders (XSS-safe textContent + Admin-only Delete button)
// ---------------------------------------------------------------------------
function createDeleteButton(deleteUrl, msgId, isDarkBg) {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.dataset.deleteMsgUrl = deleteUrl;
    btn.dataset.deleteMsgId = String(msgId);
    btn.title = 'Hapus pesan';
    btn.className = (isDarkBg
        ? 'text-white/50 hover:text-rose-300'
        : 'text-slate-400 hover:text-rose-600') + ' transition-colors cursor-pointer p-0.5 rounded';
    btn.innerHTML = '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>';
    return btn;
}

function createBubbleForStudentView(msg) {
    const isFromStudent = msg.sender_role === 'siswa';
    const isAdmin = msg.sender_role === 'admin-sekolah';

    const row = document.createElement('div');
    row.dataset.msgId = String(msg.id);
    row.dataset.msgScope = 'student';
    if (msg.created_at_date) row.dataset.msgDate = String(msg.created_at_date);
    row.className = isFromStudent ? 'flex justify-end' : 'flex justify-start';

    const bubble = document.createElement('div');
    if (isFromStudent) {
        bubble.className = 'max-w-[85%] bg-[#0B2B25] text-white rounded-[20px] rounded-br-md px-3.5 py-2.5 shadow-xs space-y-1.5';
        if (msg.template_label) {
            const tpl = document.createElement('span');
            tpl.className = 'inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-[#C6F26B]/20 text-[#C6F26B] border border-[#C6F26B]/30 text-[10px] font-extrabold';
            tpl.textContent = msg.template_label;
            bubble.appendChild(tpl);
        }
    } else {
        bubble.className = 'max-w-[86%] rounded-[20px] rounded-bl-md px-3.5 py-2.5 shadow-xs space-y-1.5 ' +
            (isAdmin ? 'bg-amber-50 border border-amber-200/90 text-[#10211D]' : 'bg-white border border-[#DCE7E2] text-[#10211D]');

        const header = document.createElement('div');
        header.className = 'flex items-center gap-1.5 flex-wrap';

        const nameEl = document.createElement('span');
        nameEl.className = 'text-[11px] font-extrabold ' + (isAdmin ? 'text-amber-900' : 'text-[#0B5E4E]');
        nameEl.textContent = msg.sender_name || msg.sender_role_label;

        const roleEl = document.createElement('span');
        roleEl.className = 'px-1.5 py-0.5 rounded-md text-[9.5px] font-extrabold ' +
            (isAdmin ? 'bg-amber-200/80 text-amber-950' : 'bg-[#DDF3EC] text-[#0B5E4E]');
        roleEl.textContent = msg.sender_role_label;

        header.append(nameEl, roleEl);
        bubble.appendChild(header);
    }

    const bodyEl = document.createElement('p');
    bodyEl.className = 'text-[12.5px] leading-relaxed whitespace-pre-line break-words' + (isFromStudent ? '' : ' text-slate-800');
    bodyEl.textContent = msg.body || '';
    bubble.appendChild(bodyEl);

    if (msg.attachment_url) {
        const attachmentUrl = safeUrl(msg.attachment_url);
        if (attachmentUrl !== '#') {
            const link = document.createElement('a');
            link.href = attachmentUrl;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            link.className = 'block pt-1';

            const img = document.createElement('img');
            img.src = attachmentUrl;
            img.alt = 'Lampiran pesan';
            img.className = 'rounded-xl max-h-44 w-auto object-cover border ' + (isFromStudent ? 'border-white/15' : 'border-slate-200');
            link.appendChild(img);
            bubble.appendChild(link);
        }
    }

    const footer = document.createElement('div');
    if (isFromStudent) {
        footer.className = 'flex items-center justify-end gap-1.5 text-[10px] text-[#A9C2B9] pt-0.5';
        const time = document.createElement('span');
        time.textContent = msg.created_at_time || '';
        const dot = document.createElement('span');
        dot.textContent = '·';
        const st = document.createElement('span');
        st.textContent = 'Terkirim';
        footer.append(time, dot, st);
    } else {
        footer.className = 'text-[10px] text-slate-400 text-right pt-0.5';
        footer.textContent = msg.created_at_time || '';
    }
    bubble.appendChild(footer);

    row.appendChild(bubble);
    return row;
}

function resolveDeleteUrlForAdmin(mode, msgId, viewerRole) {
    if (viewerRole !== 'admin-sekolah' || !msgId) return '';
    const selector = mode === 'direct-staff'
        ? '[data-reverb-chat-teacher]'
        : '[data-reverb-chat-spkl]';
    const tpl = document.querySelector(selector)?.dataset?.deleteUrlTemplate || '';
    return tpl ? tpl.replace('__ID__', String(msgId)) : '';
}

function createBubbleForStaffView(msg, currentUserId, viewerRole) {
    const isOwn = Number(msg.sender_id) === Number(currentUserId);
    const isStudent = msg.sender_role === 'siswa';
    const isAdmin = msg.sender_role === 'admin-sekolah';
    const deleteUrl = msg.delete_url || resolveDeleteUrlForAdmin('staff', msg.id, viewerRole);
    const canDelete = viewerRole === 'admin-sekolah' && Boolean(deleteUrl);

    const row = document.createElement('div');
    row.dataset.msgId = String(msg.id);
    row.dataset.msgScope = 'student';
    if (msg.created_at_date) row.dataset.msgDate = String(msg.created_at_date);
    row.className = isStudent ? 'flex justify-start' : 'flex justify-end';

    const bubble = document.createElement('div');
    if (isOwn) {
        bubble.className = 'max-w-[82%] bg-[#0B2B25] text-white rounded-2xl rounded-br-sm px-4 py-3 shadow-xs space-y-1.5';

        const top = document.createElement('div');
        top.className = 'flex items-center justify-between gap-2 text-[10px]';
        const who = document.createElement('span');
        who.className = 'font-extrabold text-[#C6F26B]';
        who.textContent = `Anda (${viewerRole === 'admin-sekolah' ? 'Admin Sekolah' : 'Guru Pembimbing'})`;

        const rightMeta = document.createElement('div');
        rightMeta.className = 'flex items-center gap-2';
        const tm = document.createElement('span');
        tm.className = 'text-[#A9C2B9]';
        tm.textContent = msg.created_at_time || '';
        rightMeta.appendChild(tm);
        if (canDelete) rightMeta.appendChild(createDeleteButton(deleteUrl, msg.id, true));

        top.append(who, rightMeta);
        bubble.appendChild(top);
    } else if (isStudent) {
        bubble.className = 'max-w-[84%] bg-white border border-slate-200/90 text-slate-800 rounded-2xl rounded-bl-sm px-4 py-3 shadow-xs space-y-1.5';

        const top = document.createElement('div');
        top.className = 'flex items-center justify-between gap-2 flex-wrap';
        const left = document.createElement('div');
        left.className = 'flex items-center gap-1.5 flex-wrap';

        const who = document.createElement('span');
        who.className = 'text-[11px] font-extrabold text-slate-900';
        who.textContent = msg.sender_name || msg.student_name || 'Siswa';

        const roleBadge = document.createElement('span');
        roleBadge.className = 'px-1.5 py-0.5 rounded-md bg-slate-100 text-slate-600 text-[9.5px] font-bold';
        roleBadge.textContent = 'Siswa';

        left.append(who, roleBadge);

        if (msg.template_label) {
            const tpl = document.createElement('span');
            tpl.className = 'px-2 py-0.5 rounded-full text-[10px] font-extrabold border ' + (msg.template_badge_class || 'bg-emerald-50 text-emerald-800 border-emerald-200');
            tpl.textContent = msg.template_label;
            left.appendChild(tpl);
        }

        const rightMeta = document.createElement('div');
        rightMeta.className = 'flex items-center gap-2';
        const tm = document.createElement('span');
        tm.className = 'text-[10px] text-slate-400';
        tm.textContent = msg.created_at_time || '';
        rightMeta.appendChild(tm);
        if (canDelete) rightMeta.appendChild(createDeleteButton(deleteUrl, msg.id, false));

        top.append(left, rightMeta);
        bubble.appendChild(top);
    } else {
        bubble.className = 'max-w-[82%] rounded-2xl rounded-br-sm px-4 py-3 shadow-xs space-y-1.5 ' +
            (isAdmin ? 'bg-amber-50 border border-amber-200/90 text-slate-900' : 'bg-[#DDF3EC] border border-[#A3DFC8] text-slate-900');

        const top = document.createElement('div');
        top.className = 'flex items-center justify-between gap-2 flex-wrap text-[10px]';
        const left = document.createElement('div');
        left.className = 'flex items-center gap-1.5';

        const who = document.createElement('span');
        who.className = 'font-extrabold ' + (isAdmin ? 'text-amber-900' : 'text-[#0B5E4E]');
        who.textContent = msg.sender_name || msg.sender_role_label;

        const roleBadge = document.createElement('span');
        roleBadge.className = 'px-1.5 py-0.5 rounded-md font-extrabold ' +
            (isAdmin ? 'bg-amber-200/80 text-amber-950' : 'bg-white/80 text-[#0B5E4E]');
        roleBadge.textContent = msg.sender_role_label;

        left.append(who, roleBadge);

        const rightMeta = document.createElement('div');
        rightMeta.className = 'flex items-center gap-2';
        const tm = document.createElement('span');
        tm.className = 'text-slate-500';
        tm.textContent = msg.created_at_time || '';
        rightMeta.appendChild(tm);
        if (canDelete) rightMeta.appendChild(createDeleteButton(deleteUrl, msg.id, false));

        top.append(left, rightMeta);
        bubble.appendChild(top);
    }

    const bodyEl = document.createElement('p');
    bodyEl.className = 'text-xs leading-relaxed whitespace-pre-line break-words' + (isOwn ? '' : (isStudent ? ' text-slate-700' : ' text-slate-800'));
    bodyEl.textContent = msg.body || '';
    bubble.appendChild(bodyEl);

    if (msg.attachment_url) {
        const attachmentUrl = safeUrl(msg.attachment_url);
        if (attachmentUrl !== '#') {
            const link = document.createElement('a');
            link.href = attachmentUrl;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            link.className = 'block pt-1';

            const img = document.createElement('img');
            img.src = attachmentUrl;
            img.alt = 'Lampiran pesan';
            img.className = 'rounded-xl max-h-48 w-auto object-cover border ' + (isOwn ? 'border-white/15' : 'border-slate-200');
            link.appendChild(img);
            bubble.appendChild(link);
        }
    }

    if (isOwn) {
        const st = document.createElement('div');
        st.className = 'text-[10px] text-right text-[#A9C2B9]';
        st.textContent = 'Terkirim ke siswa';
        bubble.appendChild(st);
    }

    row.appendChild(bubble);
    return row;
}

function createBubbleForDirectStaffView(msg, currentUserId, viewerRole) {
    const isOwn = Number(msg.sender_id) === Number(currentUserId);
    const isAdminMsg = msg.sender_role === 'admin-sekolah';
    const isAdminViewer = viewerRole === 'admin-sekolah';
    const deleteUrl = msg.delete_url || resolveDeleteUrlForAdmin('direct-staff', msg.id, viewerRole);
    const canDelete = isAdminViewer && Boolean(deleteUrl);

    const row = document.createElement('div');
    row.dataset.msgId = String(msg.id);
    row.dataset.msgScope = 'staff';
    if (msg.created_at_date) row.dataset.msgDate = String(msg.created_at_date);
    row.className = isOwn ? 'flex justify-end' : 'flex justify-start';

    const bubble = document.createElement('div');
    if (isOwn) {
        bubble.className = 'max-w-[82%] bg-[#0B2B25] text-white rounded-2xl rounded-br-sm px-4 py-3 shadow-xs space-y-1.5';

        const top = document.createElement('div');
        top.className = 'flex items-center justify-between gap-2 text-[10px]';
        const who = document.createElement('span');
        who.className = 'font-extrabold text-[#C6F26B]';
        who.textContent = `Anda (${isAdminViewer ? 'Admin Sekolah' : 'Guru Pembimbing'})`;

        const rightMeta = document.createElement('div');
        rightMeta.className = 'flex items-center gap-2';
        const tm = document.createElement('span');
        tm.className = 'text-[#A9C2B9]';
        tm.textContent = msg.created_at_time || '';
        rightMeta.appendChild(tm);
        if (canDelete) rightMeta.appendChild(createDeleteButton(deleteUrl, msg.id, true));

        top.append(who, rightMeta);
        bubble.appendChild(top);
    } else {
        bubble.className = 'max-w-[84%] rounded-2xl rounded-bl-sm px-4 py-3 shadow-xs space-y-1.5 ' +
            (isAdminMsg ? 'bg-amber-50 border border-amber-200/90 text-slate-900' : 'bg-white border border-slate-200/90 text-slate-800');

        const top = document.createElement('div');
        top.className = 'flex items-center justify-between gap-2 flex-wrap text-[10px]';
        const left = document.createElement('div');
        left.className = 'flex items-center gap-1.5 flex-wrap';

        const who = document.createElement('span');
        who.className = 'text-[11px] font-extrabold ' + (isAdminMsg ? 'text-amber-900' : 'text-[#0B5E4E]');
        who.textContent = msg.sender_name || msg.sender_role_label;

        const roleBadge = document.createElement('span');
        roleBadge.className = 'px-1.5 py-0.5 rounded-md text-[9.5px] font-extrabold ' +
            (isAdminMsg ? 'bg-amber-200/80 text-amber-950' : 'bg-[#DDF3EC] text-[#0B5E4E]');
        roleBadge.textContent = isAdminMsg ? 'Admin Sekolah' : 'Guru Pembimbing';

        left.append(who, roleBadge);

        const rightMeta = document.createElement('div');
        rightMeta.className = 'flex items-center gap-2';
        const tm = document.createElement('span');
        tm.className = 'text-slate-400';
        tm.textContent = msg.created_at_time || '';
        rightMeta.appendChild(tm);
        if (canDelete) rightMeta.appendChild(createDeleteButton(deleteUrl, msg.id, false));

        top.append(left, rightMeta);
        bubble.appendChild(top);
    }

    const bodyEl = document.createElement('p');
    bodyEl.className = 'text-xs leading-relaxed whitespace-pre-line break-words' + (isOwn ? '' : ' text-slate-800');
    bodyEl.textContent = msg.body || '';
    bubble.appendChild(bodyEl);

    if (msg.attachment_url) {
        const attachmentUrl = safeUrl(msg.attachment_url);
        if (attachmentUrl !== '#') {
            const link = document.createElement('a');
            link.href = attachmentUrl;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            link.className = 'block pt-1';

            const img = document.createElement('img');
            img.src = attachmentUrl;
            img.alt = 'Lampiran pesan';
            img.className = 'rounded-xl max-h-48 w-auto object-cover border ' + (isOwn ? 'border-white/15' : 'border-slate-200');
            link.appendChild(img);
            bubble.appendChild(link);
        }
    }

    if (isOwn) {
        const st = document.createElement('div');
        st.className = 'text-[10px] text-right text-[#A9C2B9]';
        st.textContent = isAdminViewer ? 'Terkirim ke guru' : 'Terkirim ke admin';
        bubble.appendChild(st);
    }

    row.appendChild(bubble);
    return row;
}

function createDateDivider(label, mode) {
    const wrap = document.createElement('div');
    wrap.className = 'flex justify-center py-1';
    const badge = document.createElement('span');
    badge.className = mode === 'student'
        ? 'px-3 py-0.5 rounded-full bg-[#E2EAE6] text-[#4A615B] text-[10px] font-bold'
        : 'px-3 py-0.5 rounded-full bg-slate-200/80 text-slate-600 text-[10px] font-bold';
    badge.textContent = label || 'Hari ini';
    wrap.appendChild(badge);
    return wrap;
}

function appendMessageToThread(threadEl, msg, mode, currentUserId, viewerRole) {
    if (!threadEl || !msg || !msg.id) return false;
    if (threadEl.querySelector(`[data-msg-id="${msg.id}"]`)) {
        return false;
    }

    const emptyBox = threadEl.querySelector('[data-chat-empty]');
    if (emptyBox) {
        emptyBox.remove();
        if (mode === 'student' && !threadEl.classList.contains('overflow-y-auto')) {
            threadEl.className = 'space-y-3 overflow-y-auto max-h-[46vh] pr-0.5';
        }
    }

    if (msg.created_at_date) {
        const datedRows = threadEl.querySelectorAll('[data-msg-date]');
        const lastDate = datedRows.length ? datedRows[datedRows.length - 1].dataset.msgDate : null;
        if (lastDate !== String(msg.created_at_date)) {
            threadEl.appendChild(createDateDivider(msg.created_at_date_label || 'Hari ini', mode));
        }
    }

    let bubble;
    if (mode === 'student') {
        bubble = createBubbleForStudentView(msg);
    } else if (mode === 'direct-staff') {
        bubble = createBubbleForDirectStaffView(msg, currentUserId, viewerRole);
    } else {
        bubble = createBubbleForStaffView(msg, currentUserId, viewerRole);
    }

    threadEl.appendChild(bubble);
    threadEl.scrollTop = threadEl.scrollHeight;
    return true;
}

function removeMessageFromThread(threadEl, messageId) {
    if (!threadEl || !messageId) return;
    const row = threadEl.querySelector(`[data-msg-id="${messageId}"]`);
    if (row) {
        row.style.transition = 'opacity 180ms ease, transform 180ms ease';
        row.style.opacity = '0';
        row.style.transform = 'scale(0.97)';
        setTimeout(() => row.remove(), 190);
    }
}

async function refreshCsrfToken() {
    try {
        const res = await fetch('/csrf-token', {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });
        if (!res.ok) return null;
        const data = await res.json();
        const freshToken = data?.token || null;
        if (freshToken) {
            const meta = document.querySelector('meta[name="csrf-token"]');
            if (meta) meta.setAttribute('content', freshToken);
            document.querySelectorAll('input[name="_token"]').forEach((el) => {
                el.value = freshToken;
            });
        }
        return freshToken;
    } catch {
        return null;
    }
}

function setBadgesBySelector(selector, value, maxCap = 9) {
    if (typeof value !== 'number' || Number.isNaN(value)) return;
    document.querySelectorAll(selector).forEach((badge) => {
        if (value > 0) {
            badge.textContent = value > maxCap ? `${maxCap}+` : String(value);
            badge.classList.remove('hidden');
        } else {
            badge.textContent = '';
            badge.classList.add('hidden');
        }
    });
}

async function sendMarkRead(url) {
    if (!url) return;
    const doPost = async (tokenOverride = null) => {
        const csrf = tokenOverride || getMeta('csrf-token');
        return fetch(url, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
            },
            credentials: 'same-origin',
            keepalive: true,
        });
    };

    try {
        let res = await doPost();
        if (res.status === 419) {
            const fresh = await refreshCsrfToken();
            if (fresh) res = await doPost(fresh);
        }
        if (res.ok) {
            const data = await res.json().catch(() => null);
            if (data) {
                if (typeof data.bell_unread === 'number') {
                    setBadgesBySelector('[data-notif-badge]', data.bell_unread, 9);
                }
                if (typeof data.unread_total === 'number') {
                    setBadgesBySelector('[data-message-badge]', data.unread_total, 99);
                }
                if (typeof data.student_unread === 'number') {
                    setBadgesBySelector('[data-tab-student-unread]', data.student_unread, 99);
                }
                if (typeof data.staff_unread === 'number') {
                    setBadgesBySelector('[data-tab-staff-unread]', data.staff_unread, 99);
                }
            }
        }
    } catch {
        // Non-blocking
    }
}

function wireAdminDeleteButtons() {
    if (window.__vtDeleteBtnWired) return;
    window.__vtDeleteBtnWired = true;

    document.addEventListener('click', async (e) => {
        const btn = e.target.closest('[data-delete-msg-url]');
        if (!btn) return;

        const url = btn.dataset.deleteMsgUrl;
        const msgId = btn.dataset.deleteMsgId;
        if (!url || btn.dataset.deleting === '1') return;

        if (!window.confirm('Hapus pesan ini untuk semua pihak? Tindakan ini tidak dapat dibatalkan.')) {
            return;
        }

        btn.dataset.deleting = '1';
        btn.disabled = true;
        btn.classList.add('opacity-40', 'cursor-wait');

        const sendDelete = async (tokenOverride = null) => {
            const csrf = tokenOverride || getMeta('csrf-token');
            const headers = {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            };
            if (csrf) headers['X-CSRF-TOKEN'] = csrf;
            if (window.Echo && typeof window.Echo.socketId === 'function') {
                const sid = window.Echo.socketId();
                if (sid) headers['X-Socket-ID'] = sid;
            }
            return fetch(url, {
                method: 'DELETE',
                headers,
                credentials: 'same-origin',
            });
        };

        try {
            let res = await sendDelete();
            if (res.status === 419) {
                const fresh = await refreshCsrfToken();
                if (fresh) res = await sendDelete(fresh);
            }

            if (res.ok) {
                const threadEl = btn.closest('#staff-chat-thread, #direct-staff-chat-thread');
                removeMessageFromThread(threadEl, msgId);
            } else {
                const payload = await res.json().catch(() => null);
                window.alert(payload?.message || 'Gagal menghapus pesan.');
                btn.dataset.deleting = '0';
                btn.disabled = false;
                btn.classList.remove('opacity-40', 'cursor-wait');
            }
        } catch {
            window.alert('Koneksi terganggu saat menghapus pesan. Silakan coba lagi.');
            btn.dataset.deleting = '0';
            btn.disabled = false;
            btn.classList.remove('opacity-40', 'cursor-wait');
        }
    });
}

function wireAjaxChatForms(currentUserId) {
    document.querySelectorAll('form[data-reverb-form]').forEach(form => {
        if (form.dataset.reverbBound === '1') return;
        form.dataset.reverbBound = '1';

        form.addEventListener('submit', async (e) => {
            e.preventDefault();

            const submitBtn = form.querySelector('button[type="submit"]');
            if (submitBtn && submitBtn.dataset.submitting === '1') {
                return;
            }

            const originalLabel = submitBtn?.querySelector('span')?.textContent || 'Kirim';
            if (submitBtn) {
                submitBtn.dataset.submitting = '1';
                submitBtn.disabled = true;
                submitBtn.classList.add('opacity-70', 'cursor-wait');
                const span = submitBtn.querySelector('span');
                if (span) span.textContent = 'Mengirim...';
            }

            const errorBox = form.querySelector('[data-chat-error]');
            const showFormError = (text) => {
                if (!errorBox) return;
                errorBox.textContent = text;
                errorBox.classList.remove('hidden');
            };
            if (errorBox) {
                errorBox.textContent = '';
                errorBox.classList.add('hidden');
            }

            const postMessage = async (tokenOverride = null) => {
                const formData = new FormData(form);
                const csrf = tokenOverride || getMeta('csrf-token');
                if (csrf) {
                    formData.set('_token', csrf);
                }
                const headers = {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                };
                if (csrf) headers['X-CSRF-TOKEN'] = csrf;
                if (window.Echo && typeof window.Echo.socketId === 'function') {
                    const sid = window.Echo.socketId();
                    if (sid) headers['X-Socket-ID'] = sid;
                }

                return fetch(form.action, {
                    method: 'POST',
                    headers,
                    body: formData,
                    credentials: 'same-origin',
                });
            };

            try {
                let res = await postMessage();

                if (res.status === 419) {
                    const freshToken = await refreshCsrfToken();
                    if (freshToken) {
                        res = await postMessage(freshToken);
                    }
                }

                const payload = await res.json().catch(() => null);

                if (res.status === 422) {
                    const firstErr = payload?.errors
                        ? (Object.values(payload.errors).flat()[0] || 'Periksa kembali isi pesan Anda.')
                        : (payload?.message || 'Periksa kembali isi pesan Anda.');
                    showFormError(firstErr);
                    return;
                }

                if (res.status === 429) {
                    showFormError('Terlalu banyak pesan dalam waktu singkat. Mohon tunggu beberapa detik lalu coba lagi.');
                    return;
                }

                if (!res.ok || !payload?.message) {
                    showFormError(payload?.message || 'Gagal mengirim pesan. Silakan coba lagi.');
                    return;
                }

                if (form.dataset.reloadOnNewSession === '1' || payload?.is_new_session === true) {
                    window.location.href = payload.redirect_url || window.location.href;
                    return;
                }

                const mode = form.dataset.chatMode || 'staff';
                const viewerRole = form.dataset.viewerRole || '';
                const threadElId = mode === 'student'
                    ? 'student-chat-thread'
                    : (mode === 'direct-staff' ? 'direct-staff-chat-thread' : 'staff-chat-thread');
                const threadEl = document.getElementById(threadElId);

                appendMessageToThread(threadEl, payload.message, mode, currentUserId, viewerRole);
                if (mode === 'direct-staff') {
                    updateDirectStaffThreadRow(payload.message, true);
                } else {
                    updateStaffThreadRow(payload.message, true);
                }

                const textarea = form.querySelector('textarea[name="body"]');
                if (textarea) {
                    textarea.value = '';
                    if (mode === 'student' && typeof window.updateMsgCharCount === 'function') {
                        window.updateMsgCharCount(textarea);
                    }
                }

                const fileInput = form.querySelector('input[type="file"][name="attachment"]');
                if (fileInput) {
                    fileInput.value = '';
                    if (mode === 'student' && typeof window.onMsgAttachmentChange === 'function') {
                        window.onMsgAttachmentChange(fileInput);
                    } else if (mode === 'direct-staff') {
                        const lbl = document.getElementById('direct-staff-reply-file-label');
                        if (lbl) lbl.textContent = 'Lampirkan Foto';
                    } else {
                        const lbl = document.getElementById('staff-reply-file-label');
                        if (lbl) lbl.textContent = 'Lampirkan Foto';
                    }
                }

                if (mode === 'student' && typeof window.clearMessageTemplate === 'function') {
                    window.clearMessageTemplate();
                }
            } catch {
                showFormError('Koneksi terganggu saat mengirim pesan. Periksa jaringan Anda lalu coba kirim ulang.');
            } finally {
                if (submitBtn) {
                    submitBtn.dataset.submitting = '0';
                    submitBtn.disabled = false;
                    submitBtn.classList.remove('opacity-70', 'cursor-wait');
                    const span = submitBtn.querySelector('span');
                    if (span) span.textContent = originalLabel;
                }
            }
        });
    });
}

function bumpBadgesBySelector(selector, maxCap = 9) {
    document.querySelectorAll(selector).forEach(badge => {
        const current = parseInt((badge.textContent || '0').replace('+', ''), 10) || 0;
        const next = current + 1;
        badge.textContent = next > maxCap ? `${maxCap}+` : String(next);
        badge.classList.remove('hidden');
    });
}

function updateStaffThreadRow(event, isActiveThread) {
    const list = document.querySelector('[data-thread-list]');
    if (!list || !event?.student_pkl_id) return;

    const row = list.querySelector(`[data-thread-spkl="${event.student_pkl_id}"]`);
    if (!row) return;

    const snippetEl = row.querySelector('[data-thread-snippet]');
    if (snippetEl) {
        snippetEl.textContent = event.snippet || event.body || '';
    }

    const timeEl = row.querySelector('[data-thread-time]');
    if (timeEl) {
        timeEl.textContent = event.created_at_time || 'Baru saja';
    }

    if (!isActiveThread && event.sender_role === 'siswa') {
        const unreadEl = row.querySelector('[data-thread-unread]');
        if (unreadEl) {
            const cur = parseInt((unreadEl.textContent || '0').replace('+', ''), 10) || 0;
            unreadEl.textContent = String(cur + 1);
            unreadEl.classList.remove('hidden');
        }
        const waitingEl = row.querySelector('[data-thread-waiting]');
        if (waitingEl) waitingEl.classList.add('hidden');
    }

    if (list.firstElementChild !== row) {
        list.prepend(row);
    }
}

function updateDirectStaffThreadRow(event, isActiveThread) {
    const list = document.querySelector('[data-staff-thread-list]');
    if (!list || !event?.teacher_id) return;

    const row = list.querySelector(`[data-staff-thread-teacher="${event.teacher_id}"]`);
    if (!row) return;

    const snippetEl = row.querySelector('[data-thread-snippet]');
    if (snippetEl) {
        const prefix = event.sender_role === 'admin-sekolah' ? 'Admin: ' : '';
        snippetEl.textContent = `${prefix}${event.snippet || event.body || ''}`;
    }

    const timeEl = row.querySelector('[data-thread-time]');
    if (timeEl) {
        timeEl.textContent = event.created_at_time || 'Baru saja';
    }

    if (!isActiveThread && event.sender_role === 'guru-pembimbing') {
        const unreadEl = row.querySelector('[data-thread-unread]');
        if (unreadEl) {
            const cur = parseInt((unreadEl.textContent || '0').replace('+', ''), 10) || 0;
            unreadEl.textContent = String(cur + 1);
            unreadEl.classList.remove('hidden');
        }
        const waitingEl = row.querySelector('[data-thread-waiting]');
        if (waitingEl) waitingEl.classList.add('hidden');
    }

    if (list.firstElementChild !== row) {
        list.prepend(row);
    }
}

function showLiveToast(notif) {
    if (typeof window.vtShowLiveNotifToast === 'function') {
        window.vtShowLiveNotifToast(notif);
        return;
    }

    const existing = document.getElementById('vt-live-notif-toast');
    if (existing) existing.remove();

    const toast = document.createElement('div');
    toast.id = 'vt-live-notif-toast';
    toast.className = 'fixed top-4 right-4 z-[95] max-w-sm w-[calc(100%-2rem)] bg-[#0B2B25] text-white border border-[#C6F26B]/30 rounded-2xl shadow-2xl p-3.5 flex items-start gap-3';

    const iconWrap = document.createElement('div');
    iconWrap.className = 'w-9 h-9 rounded-xl bg-[#C6F26B]/15 text-[#C6F26B] flex items-center justify-center shrink-0 mt-0.5';
    iconWrap.innerHTML = '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>';

    const body = document.createElement('div');
    body.className = 'min-w-0 flex-1 space-y-0.5';

    const title = document.createElement('p');
    title.className = 'text-xs font-extrabold text-[#C6F26B] leading-snug truncate';
    title.textContent = notif.title || 'Pesan Baru';

    const msg = document.createElement('p');
    msg.className = 'text-[11px] text-white/90 leading-snug line-clamp-2';
    msg.textContent = notif.message || '';

    body.append(title, msg);

    const notifUrl = safeUrl(notif.url);
    if (notifUrl !== '#') {
        const link = document.createElement('a');
        link.href = notifUrl;
        link.className = 'inline-flex items-center gap-1 mt-1.5 px-2.5 py-1 rounded-lg bg-[#C6F26B] text-[#0B2B25] text-[10.5px] font-extrabold';
        link.textContent = 'Buka Pesan';
        body.appendChild(link);
    }

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'text-white/60 hover:text-white text-sm font-bold px-1 cursor-pointer';
    closeBtn.textContent = '×';
    closeBtn.onclick = () => toast.remove();

    toast.append(iconWrap, body, closeBtn);
    document.body.appendChild(toast);

    setTimeout(() => {
        if (toast.isConnected) toast.remove();
    }, 9000);
}

export function initReverbRealtime() {
    const currentUserId = parseInt(getMeta('vt-user-id') || '0', 10);
    const currentRole = getMeta('vt-user-role');
    const schoolId = parseInt(getMeta('vt-school-id') || '0', 10);
    const teacherId = parseInt(getMeta('vt-teacher-id') || '0', 10);

    if (!(window.__vtReverbShownMsgIds instanceof Set)) {
        window.__vtReverbShownMsgIds = new Set();
    }

    registerAudioUnlockListeners();
    wireAjaxChatForms(currentUserId);
    wireAdminDeleteButtons();

    // Reset badge judul tab saat pengguna kembali fokus ke tab browser VokaTrack
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            resetTabTitle();
        }
    });
    window.addEventListener('focus', resetTabTitle);

    const cfg = getReverbConfig();
    if (!cfg || !currentUserId) {
        window.__vtReverbConnected = false;
        return;
    }

    window.Pusher = Pusher;

    // Custom authorizer membaca CSRF token terbaru secara dinamis & retry 1x pada HTTP 419
    // agar reconnect setelah tab/PWA idle lama tidak gagal otorisasi channel privat.
    const createDynamicAuthorizer = (channel) => ({
        authorize: (socketId, callback) => {
            const sendAuth = async (tokenOverride = null) => {
                const token = tokenOverride || getMeta('csrf-token');
                return fetch('/broadcasting/auth', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        ...(token ? { 'X-CSRF-TOKEN': token } : {}),
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        socket_id: socketId,
                        channel_name: channel.name,
                    }),
                });
            };

            (async () => {
                try {
                    let res = await sendAuth();
                    if (res.status === 419) {
                        const fresh = await refreshCsrfToken();
                        if (fresh) {
                            res = await sendAuth(fresh);
                        }
                    }
                    if (!res.ok) {
                        callback(new Error(`Broadcast auth failed (${res.status})`), null);
                        return;
                    }
                    const data = await res.json();
                    callback(null, data);
                } catch (err) {
                    callback(err instanceof Error ? err : new Error('Broadcast auth error'), null);
                }
            })();
        },
    });

    window.Echo = new Echo({
        broadcaster: 'reverb',
        key: cfg.key,
        wsHost: cfg.host,
        wsPort: cfg.port,
        wssPort: cfg.port,
        forceTLS: cfg.scheme === 'https',
        enabledTransports: ['ws', 'wss'],
        authorizer: createDynamicAuthorizer,
    });

    // Pastikan koneksi WebSocket diputus bersih saat pengguna logout
    if (!window.__vtReverbLogoutBound) {
        window.__vtReverbLogoutBound = true;
        document.addEventListener('submit', (e) => {
            const action = e.target?.getAttribute?.('action') || '';
            if (/\/(logout|impersonate\/leave)$/.test(action) && window.Echo && typeof window.Echo.disconnect === 'function') {
                try { window.Echo.disconnect(); } catch {}
            }
        }, true);
    }

    const activeChatRoot = document.querySelector('[data-reverb-chat-spkl]');
    const activeSpklId = activeChatRoot ? parseInt(activeChatRoot.dataset.reverbChatSpkl || '0', 10) : 0;
    const activeSessionId = activeChatRoot ? parseInt(activeChatRoot.dataset.reverbSessionId || '0', 10) : 0;
    const markReadUrl = activeChatRoot?.dataset.markReadUrl || '';
    const activeChatSyncUrl = activeChatRoot?.dataset.syncUrl || '';
    let pendingMarkRead = false;

    const activeStaffRoot = document.querySelector('[data-reverb-chat-teacher]');
    const activeStaffTeacherId = activeStaffRoot ? parseInt(activeStaffRoot.dataset.reverbChatTeacher || '0', 10) : 0;
    const staffMarkReadUrl = activeStaffRoot?.dataset.markReadUrl || '';
    const activeStaffSyncUrl = activeStaffRoot?.dataset.syncUrl || '';
    let pendingStaffMarkRead = false;

    async function catchUpActiveThread() {
        const trySync = async (syncUrl, threadEl, mode, viewerRole, readUrl, scopePrefix) => {
            if (!syncUrl || !threadEl) return;
            const rows = threadEl.querySelectorAll('[data-msg-id]');
            let maxId = 0;
            rows.forEach((r) => {
                const n = parseInt(r.dataset.msgId || '0', 10) || 0;
                if (n > maxId) maxId = n;
            });

            const sep = syncUrl.includes('?') ? '&' : '?';
            try {
                const res = await fetch(`${syncUrl}${sep}after_id=${maxId}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                if (!res.ok) return;
                const data = await res.json().catch(() => null);
                if (!Array.isArray(data?.messages) || data.messages.length === 0) return;

                let addedIncoming = false;
                data.messages.forEach((msg) => {
                    const inserted = appendMessageToThread(threadEl, msg, mode, currentUserId, viewerRole);
                    if (msg?.id) {
                        window.__vtReverbShownMsgIds.add(`${scopePrefix}:${Number(msg.id)}`);
                    }
                    if (inserted && Number(msg.sender_id) !== currentUserId) {
                        addedIncoming = true;
                    }
                });

                if (addedIncoming && !document.hidden && readUrl) {
                    sendMarkRead(readUrl);
                }
            } catch {
                // Abaikan kegagalan catch-up sementara
            }
        };

        if (activeChatRoot && activeSpklId > 0 && activeChatSyncUrl) {
            const mode = activeChatRoot.dataset.chatMode || 'staff';
            const viewerRole = activeChatRoot.dataset.viewerRole || currentRole;
            const threadEl = document.getElementById(mode === 'student' ? 'student-chat-thread' : 'staff-chat-thread');
            await trySync(activeChatSyncUrl, threadEl, mode, viewerRole, markReadUrl, 'student');
        }

        if (activeStaffRoot && activeStaffTeacherId > 0 && activeStaffSyncUrl) {
            const viewerRole = activeStaffRoot.dataset.viewerRole || currentRole;
            const staffThreadEl = document.getElementById('direct-staff-chat-thread');
            await trySync(activeStaffSyncUrl, staffThreadEl, 'direct-staff', viewerRole, staffMarkReadUrl, 'staff');
        }
    }

    let hasConnectedOnce = false;
    const pusherConn = window.Echo?.connector?.pusher?.connection;
    if (pusherConn && typeof pusherConn.bind === 'function') {
        pusherConn.bind('connected', () => {
            window.__vtReverbConnected = true;
            if (hasConnectedOnce) {
                // Tarik pesan yang terlewat selama koneksi WebSocket terputus
                catchUpActiveThread();
            }
            hasConnectedOnce = true;
        });
        ['disconnected', 'unavailable', 'failed', 'error'].forEach((state) => {
            pusherConn.bind(state, () => {
                window.__vtReverbConnected = false;
            });
        });
    }

    // 1A. Subscribe pada thread chat siswa aktif (jika berada di halaman /pesan siswa)

    if (markReadUrl) {
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden && pendingMarkRead) {
                pendingMarkRead = false;
                sendMarkRead(markReadUrl);
            }
        });
    }

    if (activeChatRoot && activeSpklId > 0) {
        const mode = activeChatRoot.dataset.chatMode || 'staff';
        const viewerRole = activeChatRoot.dataset.viewerRole || currentRole;
        const threadEl = document.getElementById(mode === 'student' ? 'student-chat-thread' : 'staff-chat-thread');

        window.Echo.private(`student-messages.spkl.${activeSpklId}`)
            .listen('.student.message.sent', (event) => {
                // Bila sedang melihat arsip sesi tertentu dan pesan masuk untuk sesi baru/lain, jangan campur ke DOM sesi lama
                if (activeSessionId > 0 && event?.session_id && Number(event.session_id) !== activeSessionId) {
                    updateStaffThreadRow(event, false);
                    if (Number(event.sender_id) !== currentUserId) {
                        playNotificationChime(false);
                        showLiveToast({
                            title: mode === 'student' ? 'Sesi Baru Dimulai' : `Pesan Baru: ${event.student_name || event.sender_name}`,
                            message: event.snippet || event.body || '',
                            url: mode === 'student'
                                ? (event.url_student || '/siswa/pesan')
                                : (currentRole === 'admin-sekolah' ? (event.url_admin || '/admin-sekolah/pesan') : (event.url_teacher || '/guru/pesan')),
                        });
                    }
                    return;
                }

                // Bila siswa sedang di layar form pra-chat (belum ada sesi aktif) dan guru/admin mengirim pesan baru -> segarkan ke sesi aktif
                if (mode === 'student' && !threadEl && Number(event.sender_id) !== currentUserId) {
                    window.location.href = event.url_student || '/siswa/pesan';
                    return;
                }

                const inserted = appendMessageToThread(threadEl, event, mode, currentUserId, viewerRole);
                updateStaffThreadRow(event, true);

                if (event?.id) {
                    window.__vtReverbShownMsgIds.add(`student:${Number(event.id)}`);
                }

                if (inserted && Number(event.sender_id) !== currentUserId) {
                    if (document.hidden) {
                        pendingMarkRead = true;
                        playNotificationChime(false);
                        bumpTabTitle();
                        const title = mode === 'student'
                            ? `Balasan dari ${event.sender_role_label || 'Sekolah'}`
                            : `Pesan Baru: ${event.student_name || event.sender_name}`;
                        const url = mode === 'student'
                            ? (event.url_student || '/siswa/pesan')
                            : (currentRole === 'admin-sekolah' ? (event.url_admin || '/admin-sekolah/pesan') : (event.url_teacher || '/guru/pesan'));
                        showBrowserDesktopNotification({
                            title,
                            message: event.snippet || event.body || '',
                            url,
                            tag: `student-message-${event.student_pkl_id}`,
                        });
                    } else {
                        // WhatsApp-style soft pop saat pesan tiba di room aktif yang sedang dilihat
                        playNotificationChime(true);
                        if (markReadUrl) sendMarkRead(markReadUrl);
                    }
                }
            })
            .listen('.student.session.closed', (event) => {
                if (!event?.session_id) return;
                if (activeSessionId > 0 && Number(event.session_id) === activeSessionId) {
                    const targetUrl = mode === 'student'
                        ? (event.url_student || window.location.href)
                        : (currentRole === 'admin-sekolah' ? (event.url_admin || window.location.href) : (event.url_teacher || window.location.href));
                    showLiveToast({
                        title: 'Sesi Percakapan Ditutup',
                        message: `Ditutup oleh ${event.closed_by_role_label || 'Pengguna'}. Memperbarui tampilan...`,
                        url: targetUrl,
                    });
                    setTimeout(() => {
                        window.location.href = targetUrl;
                    }, 700);
                }
            })
            .listen('.message.deleted', (event) => {
                if (event?.scope === 'student' && event?.message_id) {
                    removeMessageFromThread(threadEl, event.message_id);
                }
            });
    }

    // 1B. Subscribe pada thread chat privat Admin <-> Guru aktif

    if (staffMarkReadUrl) {
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden && pendingStaffMarkRead) {
                pendingStaffMarkRead = false;
                sendMarkRead(staffMarkReadUrl);
            }
        });
    }

    if (activeStaffRoot && activeStaffTeacherId > 0) {
        const viewerRole = activeStaffRoot.dataset.viewerRole || currentRole;
        const staffThreadEl = document.getElementById('direct-staff-chat-thread');

        window.Echo.private(`staff-messages.teacher.${activeStaffTeacherId}`)
            .listen('.staff.message.sent', (event) => {
                const inserted = appendMessageToThread(staffThreadEl, event, 'direct-staff', currentUserId, viewerRole);
                updateDirectStaffThreadRow(event, true);

                if (event?.id) {
                    window.__vtReverbShownMsgIds.add(`staff:${Number(event.id)}`);
                }

                if (inserted && Number(event.sender_id) !== currentUserId) {
                    if (document.hidden) {
                        pendingStaffMarkRead = true;
                        playNotificationChime(false);
                        bumpTabTitle();
                        const title = currentRole === 'admin-sekolah'
                            ? `Pesan Guru: ${event.teacher_name || event.sender_name}`
                            : 'Pesan dari Admin Sekolah';
                        const url = currentRole === 'admin-sekolah'
                            ? (event.url_admin || '/admin-sekolah/pesan?tab=guru')
                            : (event.url_teacher || '/guru/pesan?tab=admin');
                        showBrowserDesktopNotification({
                            title,
                            message: event.snippet || event.body || '',
                            url,
                            tag: `staff-message-${event.teacher_id}`,
                        });
                    } else {
                        playNotificationChime(true);
                        if (staffMarkReadUrl) sendMarkRead(staffMarkReadUrl);
                    }
                }
            })
            .listen('.message.deleted', (event) => {
                if (event?.scope === 'staff' && event?.message_id) {
                    removeMessageFromThread(staffThreadEl, event.message_id);
                }
            });
    }

    // 2A. Handler inbox global untuk pesan Siswa
    const handleStudentInboxEvent = (event) => {
        if (!event || Number(event.sender_id) === currentUserId) {
            return;
        }

        const isViewingSameThread = activeSpklId > 0 && Number(event.student_pkl_id) === activeSpklId;
        updateStaffThreadRow(event, isViewingSameThread);

        // Jika sedang membuka thread yang sama persis, channel thread di atas sudah menangani bunyi & notif background
        if (isViewingSameThread) {
            return;
        }

        if (currentRole === 'admin-sekolah' && event.sender_role !== 'siswa') {
            return;
        }

        if (event.id) {
            window.__vtReverbShownMsgIds.add(`student:${Number(event.id)}`);
        }

        bumpBadgesBySelector('[data-notif-badge]', 9);
        bumpBadgesBySelector('[data-message-badge]', 99);
        bumpBadgesBySelector('[data-tab-student-unread]', 99);

        let title = 'Pesan Baru';
        let url = '#';
        const prefix = event.template_label ? `[${event.template_label}] ` : '';

        if (currentRole === 'admin-sekolah') {
            title = `Pesan Siswa: ${event.student_name}`;
            url = event.url_admin || '/admin-sekolah/pesan';
        } else if (currentRole === 'guru-pembimbing') {
            title = event.sender_role === 'admin-sekolah'
                ? `Balasan Admin pada Pesan ${event.student_name}`
                : `Pesan Baru dari ${event.student_name}`;
            url = event.url_teacher || '/guru/pesan';
        } else if (currentRole === 'siswa') {
            title = `Balasan dari ${event.sender_role_label}`;
            url = event.url_student || '/siswa/pesan';
        }

        const messageText = `${prefix}${event.snippet || event.body || ''}`;

        // WhatsApp-style alert: suara chime + toast in-app + tab title & browser notif bila tab background
        playNotificationChime(false);
        showLiveToast({ title, message: messageText, url });

        if (document.hidden) {
            bumpTabTitle();
            showBrowserDesktopNotification({
                title,
                message: messageText,
                url,
                tag: `student-message-${event.student_pkl_id}`,
            });
        }
    };

    // 2B. Handler inbox global untuk pesan privat Admin <-> Guru
    const handleStaffInboxEvent = (event) => {
        if (!event || Number(event.sender_id) === currentUserId) {
            return;
        }

        const isViewingSameStaffThread = activeStaffTeacherId > 0 && Number(event.teacher_id) === activeStaffTeacherId;
        updateDirectStaffThreadRow(event, isViewingSameStaffThread);

        if (isViewingSameStaffThread) {
            return;
        }

        if (currentRole === 'admin-sekolah' && event.sender_role !== 'guru-pembimbing') {
            return;
        }

        if (currentRole === 'guru-pembimbing' && event.sender_role !== 'admin-sekolah') {
            return;
        }

        if (event.id) {
            window.__vtReverbShownMsgIds.add(`staff:${Number(event.id)}`);
        }

        bumpBadgesBySelector('[data-notif-badge]', 9);
        bumpBadgesBySelector('[data-message-badge]', 99);
        bumpBadgesBySelector('[data-tab-staff-unread]', 99);

        const title = currentRole === 'admin-sekolah'
            ? `Pesan Guru: ${event.teacher_name || event.sender_name}`
            : 'Pesan dari Admin Sekolah';
        const url = currentRole === 'admin-sekolah'
            ? (event.url_admin || '/admin-sekolah/pesan?tab=guru')
            : (event.url_teacher || '/guru/pesan?tab=admin');
        const messageText = event.snippet || event.body || '';

        playNotificationChime(false);
        showLiveToast({ title, message: messageText, url });

        if (document.hidden) {
            bumpTabTitle();
            showBrowserDesktopNotification({
                title,
                message: messageText,
                url,
                tag: `staff-message-${event.teacher_id}`,
            });
        }
    };

    // 2C. Sinkronisasi hapus pesan di daftar thread sidebar bila pesan dihapus dari tab/sesi lain
    const handleInboxMessageDeleted = (event) => {
        if (!event?.message_id) return;
        if (event.scope === 'student') {
            const threadEl = document.getElementById('student-chat-thread') || document.getElementById('staff-chat-thread');
            removeMessageFromThread(threadEl, event.message_id);
        } else if (event.scope === 'staff') {
            const staffThreadEl = document.getElementById('direct-staff-chat-thread');
            removeMessageFromThread(staffThreadEl, event.message_id);
        }
    };

    if (currentRole === 'admin-sekolah' && schoolId > 0) {
        window.Echo.private(`school-inbox.${schoolId}`)
            .listen('.student.message.sent', handleStudentInboxEvent)
            .listen('.staff.message.sent', handleStaffInboxEvent)
            .listen('.message.deleted', handleInboxMessageDeleted);
    } else if (currentRole === 'guru-pembimbing' && teacherId > 0) {
        window.Echo.private(`teacher-inbox.${teacherId}`)
            .listen('.student.message.sent', handleStudentInboxEvent)
            .listen('.staff.message.sent', handleStaffInboxEvent)
            .listen('.message.deleted', handleInboxMessageDeleted);
    } else if (currentRole === 'siswa') {
        window.Echo.private(`student-inbox.${currentUserId}`)
            .listen('.student.message.sent', handleStudentInboxEvent)
            .listen('.message.deleted', handleInboxMessageDeleted);
    }
}
