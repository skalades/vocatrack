import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

function getMeta(name) {
    return document.querySelector(`meta[name="${name}"]`)?.getAttribute('content') || '';
}

function getReverbConfig() {
    const enabledMeta = getMeta('reverb-enabled') === '1';
    const key = getMeta('reverb-key') || import.meta.env.VITE_REVERB_APP_KEY || '';
    const host = getMeta('reverb-host') || import.meta.env.VITE_REVERB_HOST || '';
    const scheme = getMeta('reverb-scheme') || import.meta.env.VITE_REVERB_SCHEME || 'https';
    const rawPort = getMeta('reverb-port') || import.meta.env.VITE_REVERB_PORT || (scheme === 'https' ? '443' : '80');
    const port = parseInt(rawPort, 10) || (scheme === 'https' ? 443 : 80);

    if ((!enabledMeta && !import.meta.env.VITE_REVERB_APP_KEY) || !key || !host) {
        return null;
    }

    return { key, host, port, scheme };
}

function createBubbleForStudentView(msg) {
    const isFromStudent = msg.sender_role === 'siswa';
    const isAdmin = msg.sender_role === 'admin-sekolah';

    const row = document.createElement('div');
    row.dataset.msgId = String(msg.id);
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
        const link = document.createElement('a');
        link.href = msg.attachment_url;
        link.target = '_blank';
        link.className = 'block pt-1';

        const img = document.createElement('img');
        img.src = msg.attachment_url;
        img.alt = 'Lampiran pesan';
        img.className = 'rounded-xl max-h-44 w-auto object-cover border ' + (isFromStudent ? 'border-white/15' : 'border-slate-200');
        link.appendChild(img);
        bubble.appendChild(link);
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

function createBubbleForStaffView(msg, currentUserId, viewerRole) {
    const isOwn = Number(msg.sender_id) === Number(currentUserId);
    const isStudent = msg.sender_role === 'siswa';
    const isAdmin = msg.sender_role === 'admin-sekolah';

    const row = document.createElement('div');
    row.dataset.msgId = String(msg.id);
    row.className = isStudent ? 'flex justify-start' : 'flex justify-end';

    const bubble = document.createElement('div');
    if (isOwn) {
        bubble.className = 'max-w-[82%] bg-[#0B2B25] text-white rounded-2xl rounded-br-sm px-4 py-3 shadow-xs space-y-1.5';

        const top = document.createElement('div');
        top.className = 'flex items-center justify-between gap-2 text-[10px]';
        const who = document.createElement('span');
        who.className = 'font-extrabold text-[#C6F26B]';
        who.textContent = `Anda (${viewerRole === 'admin-sekolah' ? 'Admin Sekolah' : 'Guru Pembimbing'})`;
        const tm = document.createElement('span');
        tm.className = 'text-[#A9C2B9]';
        tm.textContent = msg.created_at_time || '';
        top.append(who, tm);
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

        const tm = document.createElement('span');
        tm.className = 'text-[10px] text-slate-400';
        tm.textContent = msg.created_at_time || '';
        top.append(left, tm);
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
        const tm = document.createElement('span');
        tm.className = 'text-slate-500';
        tm.textContent = msg.created_at_time || '';
        top.append(left, tm);
        bubble.appendChild(top);
    }

    const bodyEl = document.createElement('p');
    bodyEl.className = 'text-xs leading-relaxed whitespace-pre-line break-words' + (isOwn ? '' : (isStudent ? ' text-slate-700' : ' text-slate-800'));
    bodyEl.textContent = msg.body || '';
    bubble.appendChild(bodyEl);

    if (msg.attachment_url) {
        const link = document.createElement('a');
        link.href = msg.attachment_url;
        link.target = '_blank';
        link.className = 'block pt-1';

        const img = document.createElement('img');
        img.src = msg.attachment_url;
        img.alt = 'Lampiran pesan';
        img.className = 'rounded-xl max-h-48 w-auto object-cover border ' + (isOwn ? 'border-white/15' : 'border-slate-200');
        link.appendChild(img);
        bubble.appendChild(link);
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

function appendMessageToThread(threadEl, msg, mode, currentUserId, viewerRole) {
    if (!threadEl || !msg || !msg.id) return;
    if (threadEl.querySelector(`[data-msg-id="${msg.id}"]`)) {
        return;
    }

    const emptyBox = threadEl.querySelector('[data-chat-empty]');
    if (emptyBox) {
        emptyBox.remove();
        // Ubah container kosong siswa menjadi thread scrollable saat pesan pertama masuk
        if (mode === 'student' && !threadEl.classList.contains('overflow-y-auto')) {
            threadEl.className = 'space-y-3 overflow-y-auto max-h-[46vh] pr-0.5';
        }
    }

    const bubble = mode === 'student'
        ? createBubbleForStudentView(msg)
        : createBubbleForStaffView(msg, currentUserId, viewerRole);

    threadEl.appendChild(bubble);
    threadEl.scrollTop = threadEl.scrollHeight;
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
            if (errorBox) {
                errorBox.textContent = '';
                errorBox.classList.add('hidden');
            }

            try {
                const formData = new FormData(form);
                const csrf = getMeta('csrf-token');
                const headers = {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                };
                if (csrf) headers['X-CSRF-TOKEN'] = csrf;
                if (window.Echo && typeof window.Echo.socketId === 'function') {
                    const sid = window.Echo.socketId();
                    if (sid) headers['X-Socket-ID'] = sid;
                }

                const res = await fetch(form.action, {
                    method: 'POST',
                    headers,
                    body: formData,
                });

                const payload = await res.json().catch(() => null);

                if (res.status === 422 && payload?.errors) {
                    const firstErr = Object.values(payload.errors).flat()[0] || 'Periksa kembali isi pesan Anda.';
                    if (errorBox) {
                        errorBox.textContent = firstErr;
                        errorBox.classList.remove('hidden');
                    }
                    return;
                }

                if (!res.ok || !payload?.message) {
                    if (errorBox) {
                        errorBox.textContent = payload?.message || 'Gagal mengirim pesan. Coba lagi.';
                        errorBox.classList.remove('hidden');
                    }
                    return;
                }

                const mode = form.dataset.chatMode || 'staff';
                const viewerRole = form.dataset.viewerRole || '';
                const threadEl = document.getElementById(mode === 'student' ? 'student-chat-thread' : 'staff-chat-thread');

                appendMessageToThread(threadEl, payload.message, mode, currentUserId, viewerRole);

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
                    } else {
                        const lbl = document.getElementById('staff-reply-file-label');
                        if (lbl) lbl.textContent = 'Lampirkan Foto';
                    }
                }

                if (mode === 'student' && typeof window.clearMessageTemplate === 'function') {
                    window.clearMessageTemplate();
                }
            } catch (err) {
                // Fallback ke submit normal bila fetch bermasalah
                form.submit();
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

function bumpNotifBadges() {
    document.querySelectorAll('[data-notif-badge]').forEach(badge => {
        const current = parseInt((badge.textContent || '0').replace('+', ''), 10) || 0;
        const next = current + 1;
        badge.textContent = next > 9 ? '9+' : String(next);
        badge.classList.remove('hidden');
    });
}

export function initReverbRealtime() {
    const currentUserId = parseInt(getMeta('vt-user-id') || '0', 10);
    const currentRole = getMeta('vt-user-role');
    const schoolId = parseInt(getMeta('vt-school-id') || '0', 10);
    const teacherId = parseInt(getMeta('vt-teacher-id') || '0', 10);

    // Selalu aktifkan AJAX form submit pada halaman chat (tanpa reload) bahkan sebelum Reverb aktif
    wireAjaxChatForms(currentUserId);

    const cfg = getReverbConfig();
    if (!cfg || !currentUserId) {
        return;
    }

    window.Pusher = Pusher;
    const csrf = getMeta('csrf-token');

    window.Echo = new Echo({
        broadcaster: 'reverb',
        key: cfg.key,
        wsHost: cfg.host,
        wsPort: cfg.port,
        wssPort: cfg.port,
        forceTLS: cfg.scheme === 'https',
        enabledTransports: ['ws', 'wss'],
        authEndpoint: '/broadcasting/auth',
        auth: {
            headers: csrf ? { 'X-CSRF-TOKEN': csrf } : {},
        },
    });

    // 1. Subscribe pada thread chat aktif (jika berada di halaman /pesan)
    const activeChatRoot = document.querySelector('[data-reverb-chat-spkl]');
    const activeSpklId = activeChatRoot ? parseInt(activeChatRoot.dataset.reverbChatSpkl || '0', 10) : 0;

    if (activeChatRoot && activeSpklId > 0) {
        const mode = activeChatRoot.dataset.chatMode || 'staff';
        const viewerRole = activeChatRoot.dataset.viewerRole || currentRole;
        const threadEl = document.getElementById(mode === 'student' ? 'student-chat-thread' : 'staff-chat-thread');

        window.Echo.private(`student-messages.spkl.${activeSpklId}`)
            .listen('.student.message.sent', (event) => {
                appendMessageToThread(threadEl, event, mode, currentUserId, viewerRole);
            });
    }

    // 2. Subscribe pada channel inbox global per peran untuk notifikasi real-time sub-detik
    const handleInboxEvent = (event) => {
        if (!event || Number(event.sender_id) === currentUserId) {
            return;
        }
        // Jika sedang membuka thread yang sama persis, bubble sudah langsung tampil tanpa perlu toast dobel
        if (activeSpklId > 0 && Number(event.student_pkl_id) === activeSpklId) {
            return;
        }

        if (currentRole === 'admin-sekolah' && event.sender_role !== 'siswa') {
            return;
        }

        bumpNotifBadges();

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

        if (typeof window.vtShowLiveNotifToast === 'function') {
            window.vtShowLiveNotifToast({
                title,
                message: `${prefix}${event.snippet || event.body || ''}`,
                url,
            });
        }
    };

    if (currentRole === 'admin-sekolah' && schoolId > 0) {
        window.Echo.private(`school-inbox.${schoolId}`)
            .listen('.student.message.sent', handleInboxEvent);
    } else if (currentRole === 'guru-pembimbing' && teacherId > 0) {
        window.Echo.private(`teacher-inbox.${teacherId}`)
            .listen('.student.message.sent', handleInboxEvent);
    } else if (currentRole === 'siswa') {
        window.Echo.private(`student-inbox.${currentUserId}`)
            .listen('.student.message.sent', handleInboxEvent);
    }
}
