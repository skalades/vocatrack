require('dotenv').config();

const crypto = require('crypto');
const express = require('express');
const { Client, LocalAuth } = require('whatsapp-web.js');
const QRCode = require('qrcode');
const path = require('path');

const PORT = Number(process.env.PORT) || 3005;
const HOST = process.env.HOST || '127.0.0.1';
const API_KEY = (process.env.API_KEY || '').trim();

if (process.env.NODE_ENV !== 'test') {
    if (!API_KEY || API_KEY === 'vokatrack-secret-key-2026' || API_KEY.length < 16) {
        console.error(
            '[VokaTrack WA] FATAL: API_KEY wajib diatur di .env (minimal 16 karakter acak, bukan placeholder).'
        );
        process.exit(1);
    }
}

const app = express();
app.use(express.json({ limit: '64kb' }));
app.use(express.urlencoded({ extended: true, limit: '64kb' }));

// ─── Rate Limiter (60 req/min per IP) ─────────────────────────────────────────
const RATE_LIMIT_WINDOW_MS = 60 * 1000;
const RATE_LIMIT_MAX = 60;
const rateBuckets = new Map();

function rateLimitMiddleware(req, res, next) {
    const ip = req.ip || req.socket?.remoteAddress || 'unknown';
    const now = Date.now();
    let entry = rateBuckets.get(ip);

    if (!entry || now >= entry.resetAt) {
        entry = { count: 0, resetAt: now + RATE_LIMIT_WINDOW_MS };
        rateBuckets.set(ip, entry);
    }

    entry.count += 1;
    if (entry.count > RATE_LIMIT_MAX) {
        const retryAfter = Math.max(1, Math.ceil((entry.resetAt - now) / 1000));
        res.setHeader('Retry-After', String(retryAfter));
        return res.status(429).json({
            success: false,
            error: 'Terlalu banyak permintaan. Coba lagi sebentar.',
        });
    }

    // Bersihkan bucket kadaluarsa secara periodik agar memori tetap stabil
    if (rateBuckets.size > 1000) {
        for (const [key, val] of rateBuckets.entries()) {
            if (now >= val.resetAt) {
                rateBuckets.delete(key);
            }
        }
    }

    next();
}

app.use(rateLimitMiddleware);

// ─── State Global ───────────────────────────────────────────────────────────
let connectionStatus = 'connecting'; // connecting | waiting_scan | connected
let qrCodeDataUrl = null;
let connectedUser = null;
let lastError = null;
let isReconnecting = false;
let isShuttingDown = false;

// ─── Helpers ─────────────────────────────────────────────────────────────────
function formatPhone(phone) {
    if (typeof phone !== 'string') return null;
    let n = phone.replace(/[^0-9]/g, '');
    if (n.startsWith('0')) n = '62' + n.substring(1);
    else if (n.startsWith('8')) n = '62' + n;
    if (!/^62[0-9]{8,14}$/.test(n)) return null;
    return n + '@c.us';
}

function timingSafeTokenMatch(provided, expected) {
    if (!provided || !expected) return false;
    const hashA = crypto.createHash('sha256').update(String(provided)).digest();
    const hashB = crypto.createHash('sha256').update(String(expected)).digest();
    return crypto.timingSafeEqual(hashA, hashB);
}

// ─── WhatsApp Client (whatsapp-web.js) ───────────────────────────────────────
const client = new Client({
    authStrategy: new LocalAuth({
        dataPath: path.join(__dirname, 'auth_info_wwebjs'),
    }),
    puppeteer: {
        headless: true,
        args: [
            '--no-sandbox',
            '--disable-setuid-sandbox',
            '--disable-dev-shm-usage',
            '--disable-accelerated-2d-canvas',
            '--no-first-run',
            '--no-zygote',
            '--single-process',
            '--disable-gpu',
        ],
    },
});

// QR siap di-scan
client.on('qr', async (qr) => {
    connectionStatus = 'waiting_scan';
    lastError = null;
    try {
        qrCodeDataUrl = await QRCode.toDataURL(qr, { width: 300, margin: 2 });

        // Cetak QR di terminal agar bisa langsung scan via SSH
        const qrText = await QRCode.toString(qr, { type: 'terminal', small: true });
        console.log('\n╔══════════════ SCAN QR CODE INI ══════════════╗');
        console.log(qrText);
        console.log('╚══════════════════════════════════════════════╝');
        console.log('[VokaTrack WA] Atau buka halaman WhatsApp Gateway pada panel Super Admin.\n');
    } catch (err) {
        console.error('[VokaTrack WA] Gagal generate QR:', err.message);
    }
});

// Auth berhasil (sesi terbaca / QR berhasil di-scan)
client.on('authenticated', () => {
    console.log('[VokaTrack WA] ✔ Autentikasi berhasil. Memuat sesi...');
    connectionStatus = 'connecting';
    qrCodeDataUrl = null;
});

// Siap kirim pesan
client.on('ready', () => {
    connectionStatus = 'connected';
    qrCodeDataUrl = null;
    lastError = null;
    connectedUser = client.info;
    const phone = client.info?.wid?.user || '-';
    console.log('======================================================');
    console.log('✅ [VokaTrack WA] WhatsApp BERHASIL TERHUBUNG!');
    console.log(`   Nomor Pengirim: +${phone}`);
    console.log(`   REST API Siap : http://${HOST}:${PORT}/send-message`);
    console.log('======================================================\n');
});

// Gagal autentikasi
client.on('auth_failure', (msg) => {
    console.error('[VokaTrack WA] ✘ Autentikasi gagal:', msg);
    connectionStatus = 'connecting';
    lastError = typeof msg === 'string' ? msg : 'Autentikasi gagal.';
});

// Koneksi terputus — reinit otomatis dengan mutex anti-overlap
client.on('disconnected', (reason) => {
    console.log('[VokaTrack WA] Terputus:', reason);
    connectionStatus = 'connecting';
    connectedUser = null;
    lastError = typeof reason === 'string' ? reason : 'Terputus dari WhatsApp.';

    if (isShuttingDown || isReconnecting) {
        return;
    }

    isReconnecting = true;
    setTimeout(async () => {
        if (isShuttingDown) {
            isReconnecting = false;
            return;
        }
        try {
            console.log('[VokaTrack WA] Menginisialisasi ulang koneksi...');
            await client.destroy().catch(() => {});
            await client.initialize();
        } catch (err) {
            console.error('[VokaTrack WA] Gagal re-inisialisasi:', err.message);
        } finally {
            isReconnecting = false;
        }
    }, 5000);
});

// Mulai engine
client.initialize().catch((err) => {
    console.error('[VokaTrack WA] Gagal inisialisasi:', err.message);
});

// ─── Middleware Auth ──────────────────────────────────────────────────────────
function authMiddleware(req, res, next) {
    if (!API_KEY) {
        return res.status(500).json({
            success: false,
            error: 'Server misconfiguration: API_KEY is not configured.',
        });
    }

    const authHeader = String(req.headers['authorization'] || '');
    const match = authHeader.match(/^Bearer\s+(.+)$/i);
    const token = match ? match[1].trim() : '';

    if (!token || !timingSafeTokenMatch(token, API_KEY)) {
        return res.status(401).json({
            success: false,
            error: 'Unauthorized: API Key tidak valid.',
        });
    }

    next();
}

// ─── REST API ─────────────────────────────────────────────────────────────────

// POST /send-message
app.post('/send-message', authMiddleware, async (req, res) => {
    const { phone, message } = req.body || {};

    if (typeof phone !== 'string' || typeof message !== 'string') {
        return res.status(422).json({
            success: false,
            error: 'Parameter "phone" dan "message" wajib bertipe string.',
        });
    }

    const trimmedPhone = phone.trim();
    const trimmedMessage = message.trim();

    if (!trimmedPhone || !trimmedMessage) {
        return res.status(422).json({
            success: false,
            error: 'Parameter "phone" dan "message" wajib diisi.',
        });
    }

    if (message.length > 4096) {
        return res.status(422).json({
            success: false,
            error: 'Panjang pesan melebihi batas maksimal 4096 karakter.',
        });
    }

    if (connectionStatus !== 'connected') {
        return res.status(503).json({
            success: false,
            error: 'Gateway belum terhubung. Silakan scan QR terlebih dahulu.',
        });
    }

    const jid = formatPhone(trimmedPhone);
    if (!jid) {
        return res.status(400).json({
            success: false,
            error: 'Nomor telepon tidak valid. Gunakan format Indonesia (08xxx / 628xxx).',
        });
    }

    try {
        const result = await client.sendMessage(jid, message);
        return res.json({
            success: true,
            message: 'Pesan berhasil dikirim.',
            id: result?.id?._serialized,
        });
    } catch (err) {
        console.error('[VokaTrack WA] Gagal kirim ke', jid, ':', err.message);
        return res.status(500).json({ success: false, error: 'Gagal mengirim pesan WhatsApp.' });
    }
});

// GET /status (Terlindungi Bearer API_KEY)
app.get('/status', authMiddleware, (req, res) => {
    const phone = connectedUser?.wid?.user || null;
    res.json({
        success: true,
        status: connectionStatus,
        user: phone ? { phone, name: connectedUser?.pushname || '-' } : null,
        error: lastError,
        engine: 'whatsapp-web.js',
    });
});

// GET /qr-data (Terlindungi Bearer API_KEY)
app.get('/qr-data', authMiddleware, (req, res) => {
    res.json({ status: connectionStatus, qr: qrCodeDataUrl });
});

// POST /logout
app.post('/logout', authMiddleware, async (req, res) => {
    try {
        await client.logout();
        connectionStatus = 'connecting';
        connectedUser = null;
        qrCodeDataUrl = null;
        res.json({ success: true, message: 'Logout berhasil. Reinisialisasi...' });
        if (!isReconnecting && !isShuttingDown) {
            isReconnecting = true;
            setTimeout(async () => {
                if (isShuttingDown) {
                    isReconnecting = false;
                    return;
                }
                try {
                    await client.destroy().catch(() => {});
                    await client.initialize();
                } catch (err) {
                    console.error('[VokaTrack WA] Gagal reinisialisasi pasca-logout:', err.message);
                } finally {
                    isReconnecting = false;
                }
            }, 3000);
        }
    } catch (e) {
        res.status(500).json({ success: false, error: e.message });
    }
});

// GET / — Dashboard Web UI (Zero unauthenticated PII/QR SSR leak; seluruh konten dinamis di-escape)
app.get('/', (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    res.send(`<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>VokaTrack — WhatsApp Gateway</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&family=Space+Grotesk:wght@600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>body { font-family: 'Plus Jakarta Sans', sans-serif; background: #0B2B25; color: #fff; }</style>
</head>
<body class="min-h-screen flex items-center justify-center p-4">
    <div class="max-w-lg w-full bg-[#12382F] border border-white/10 rounded-3xl p-6 sm:p-8 shadow-2xl space-y-6">

        <!-- Header -->
        <div class="flex items-center justify-between pb-4 border-b border-white/10">
            <div class="flex items-center gap-3">
                <span class="w-10 h-10 rounded-2xl bg-[#C6F26B] text-[#0B2B25] font-extrabold flex items-center justify-center text-lg" style="font-family:'Space Grotesk',sans-serif">V</span>
                <div>
                    <h1 class="font-extrabold text-base text-white leading-none">VokaTrack WA Gateway</h1>
                    <p class="text-[11px] text-[#A9C2B9] mt-1">Engine: whatsapp-web.js · Port ${PORT}</p>
                </div>
            </div>
            <span id="badge" class="px-3 py-1 rounded-full text-xs font-bold bg-white/10 text-[#A9C2B9]">
                Terkunci
            </span>
        </div>

        <!-- Otorisasi Admin -->
        <div class="p-4 rounded-2xl bg-black/20 border border-white/10 text-left space-y-2">
            <label for="test-key" class="block text-xs font-bold text-[#A9C2B9]">API Key Otorisasi Gateway</label>
            <div class="flex gap-2">
                <input type="password" id="test-key" autocomplete="off" placeholder="Tempel API_KEY Gateway untuk membuka status & QR..." class="flex-1 bg-white/10 border border-white/20 rounded-xl px-3 py-2 text-xs text-white placeholder-white/40 focus:outline-none focus:ring-2 focus:ring-[#C6F26B]">
                <button type="button" id="btn-unlock" onclick="unlockGateway()" class="px-4 py-2 rounded-xl bg-[#C6F26B] text-[#0B2B25] font-extrabold text-xs hover:bg-[#b8e65e] transition-colors cursor-pointer">Hubungkan</button>
            </div>
            <p id="auth-hint" class="text-[11px] text-white/50">Status perangkat, QR code, dan kontrol sesi memerlukan API Key yang sah.</p>
        </div>

        <!-- Content Area (Dirender setelah otorisasi Bearer berhasil) -->
        <div id="content-area" class="text-center space-y-4">
            <div class="py-8 px-4 rounded-2xl bg-white/[0.03] border border-white/10 space-y-2">
                <p class="text-sm font-bold text-white">Masukkan API Key untuk Memuat Dashboard</p>
                <p class="text-xs text-[#A9C2B9]">Data nomor pengirim dan QR Code tidak ditampilkan sebelum API Key terverifikasi.</p>
            </div>
        </div>

        <!-- Footer -->
        <div class="pt-4 border-t border-white/10 space-y-1">
            <div class="flex justify-between text-[10px] text-white/40 font-mono">
                <span>● Engine: whatsapp-web.js (Chromium)</span>
                <span>Provider: CUSTOM</span>
            </div>
            <div class="flex justify-between text-[10px] text-white/30">
                <span>Cara penggunaan:</span>
            </div>
            <ol class="text-[10px] text-white/30 list-decimal list-inside space-y-0.5">
                <li>Siswa aktifkan SOS → notifikasi dikirim otomatis via gateway ini</li>
                <li>Admin menerima pesan WhatsApp dari nomor terdaftar</li>
            </ol>
        </div>
    </div>

    <script>
        const STORAGE_KEY = 'vt_wa_gateway_api_key';
        let pollTimer = null;

        function escapeHtml(value) {
            return String(value ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function getApiKey() {
            const el = document.getElementById('test-key');
            return (el ? el.value : '').trim();
        }

        function authHeaders(extra) {
            const key = getApiKey();
            return Object.assign({ 'Authorization': 'Bearer ' + key }, extra || {});
        }

        function setBadge(status) {
            const badge = document.getElementById('badge');
            if (!badge) return;
            if (status === 'connected') {
                badge.className = 'px-3 py-1 rounded-full text-xs font-bold bg-[#C6F26B] text-[#0B2B25]';
                badge.textContent = '● TERHUBUNG';
            } else if (status === 'waiting_scan') {
                badge.className = 'px-3 py-1 rounded-full text-xs font-bold bg-amber-400 text-amber-950';
                badge.textContent = 'Scan QR';
            } else if (status === 'connecting') {
                badge.className = 'px-3 py-1 rounded-full text-xs font-bold bg-amber-400 text-amber-950';
                badge.textContent = 'Menghubungkan...';
            } else {
                badge.className = 'px-3 py-1 rounded-full text-xs font-bold bg-white/10 text-[#A9C2B9]';
                badge.textContent = 'Terkunci';
            }
        }

        async function refreshState() {
            const key = getApiKey();
            const hint = document.getElementById('auth-hint');
            const content = document.getElementById('content-area');
            if (!key) {
                setBadge('locked');
                return;
            }

            try {
                const res = await fetch('/status', { headers: authHeaders() });
                if (res.status === 401 || res.status === 403) {
                    sessionStorage.removeItem(STORAGE_KEY);
                    setBadge('locked');
                    if (hint) {
                        hint.textContent = 'API Key ditolak (401). Periksa kembali API_KEY di .env gateway.';
                        hint.className = 'text-[11px] text-rose-300';
                    }
                    content.innerHTML = '<div class="py-8 px-4 rounded-2xl bg-rose-500/10 border border-rose-400/20 text-xs text-rose-200">Otorisasi gagal. Masukkan API Key yang benar.</div>';
                    return;
                }

                const data = await res.json();
                if (!data.success) return;

                sessionStorage.setItem(STORAGE_KEY, key);
                if (hint) {
                    hint.textContent = 'Sesi dashboard terautentikasi.';
                    hint.className = 'text-[11px] text-[#C6F26B]';
                }

                setBadge(data.status);

                if (data.status === 'connected' && data.user) {
                    const safeName = escapeHtml(data.user.name || '-');
                    const safePhone = escapeHtml(data.user.phone || '-');
                    const prevPhone = document.getElementById('test-phone')?.value || '';
                    const prevMsg = document.getElementById('test-msg')?.value || 'Halo! Ini pesan uji coba dari VokaTrack Gateway.';
                    if (!document.getElementById('connected-panel')) {
                        content.innerHTML = \`
                            <div id="connected-panel" class="space-y-4">
                                <div class="p-5 rounded-2xl bg-white/[0.05] border border-white/10 space-y-3">
                                    <div class="w-16 h-16 rounded-full bg-[#C6F26B]/20 text-[#C6F26B] flex items-center justify-center mx-auto">
                                        <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                    </div>
                                    <h2 class="text-lg font-bold text-white">WhatsApp Terhubung</h2>
                                    <p class="text-xs text-[#A9C2B9]">Nama: <span id="wa-name" class="font-semibold text-white"></span></p>
                                    <p class="text-xs text-[#A9C2B9]">Nomor: <span id="wa-phone" class="font-mono font-bold text-white"></span></p>
                                </div>
                                <div class="p-4 rounded-2xl bg-black/20 border border-white/5 text-left space-y-2">
                                    <label class="block text-xs font-bold text-[#A9C2B9]">Uji Coba Kirim Pesan:</label>
                                    <p class="text-[11px] text-white/50">Kirimkan pesan uji coba ke nomor tujuan.</p>
                                    <label for="test-phone" class="block text-xs text-[#A9C2B9] mt-2">Nomor WhatsApp</label>
                                    <div class="flex gap-2">
                                        <input type="text" id="test-phone" placeholder="Contoh: 08123456789" class="flex-1 bg-white/10 border border-white/20 rounded-xl px-3 py-2 text-xs text-white placeholder-white/40 focus:outline-none focus:ring-2 focus:ring-[#C6F26B]">
                                        <button type="button" onclick="sendTest()" class="px-4 py-2 rounded-xl bg-[#C6F26B] text-[#0B2B25] font-extrabold text-xs hover:bg-[#b8e65e] transition-colors cursor-pointer">Kirim</button>
                                    </div>
                                    <label for="test-msg" class="block text-xs text-[#A9C2B9] mt-2">Isi Pesan</label>
                                    <textarea id="test-msg" rows="2" placeholder="Pesan uji coba..." class="w-full bg-white/10 border border-white/20 rounded-xl px-3 py-2 text-xs text-white placeholder-white/40 focus:outline-none focus:ring-2 focus:ring-[#C6F26B]"></textarea>
                                    <p id="test-result" class="text-[11px]"></p>
                                </div>
                                <button type="button" onclick="logoutGateway()" class="text-xs text-rose-300 hover:text-rose-200 underline font-semibold cursor-pointer">Ganti Nomor (Logout)</button>
                            </div>
                        \`;
                        document.getElementById('test-phone').value = prevPhone;
                        document.getElementById('test-msg').value = prevMsg;
                    }
                    document.getElementById('wa-name').innerHTML = safeName;
                    document.getElementById('wa-phone').innerHTML = '+' + safePhone;
                } else {
                    const qrRes = await fetch('/qr-data', { headers: authHeaders() });
                    const qrData = await qrRes.json();

                    if (qrData.status === 'waiting_scan' && typeof qrData.qr === 'string' && qrData.qr.startsWith('data:image/')) {
                        const existingImg = document.getElementById('qr-img');
                        if (existingImg) {
                            existingImg.src = qrData.qr;
                        } else {
                            content.innerHTML = \`
                                <div class="py-4 space-y-4">
                                    <p class="text-xs text-[#A9C2B9]">Scan QR Code ini dengan WhatsApp:<br>
                                        <span class="text-white font-semibold">WhatsApp › Perangkat Tertaut › Tautkan Perangkat</span></p>
                                    <div class="inline-block p-3 bg-white rounded-2xl shadow-xl mt-2">
                                        <img id="qr-img" alt="QR Code" class="w-64 h-64 mx-auto">
                                    </div>
                                    <p class="text-[11px] text-white/50">QR diperbarui otomatis tiap 5 detik.</p>
                                </div>
                            \`;
                            document.getElementById('qr-img').src = qrData.qr;
                        }
                    } else {
                        const safeErr = data.error ? '<p class="text-[11px] text-rose-300">' + escapeHtml(data.error) + '</p>' : '';
                        content.innerHTML = \`
                            <div class="py-10 space-y-4">
                                <div class="w-16 h-16 rounded-2xl bg-white/10 flex items-center justify-center mx-auto">
                                    <svg class="w-8 h-8 text-[#C6F26B] animate-pulse" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4.5 12.75l6 6 9-13.5"/></svg>
                                </div>
                                <h2 class="text-base font-bold text-white">Engine Aktif — Menyiapkan QR Code...</h2>
                                <p class="text-xs text-[#A9C2B9]">Sedang menghubungkan ke server WhatsApp dan mengambil QR code baru.</p>
                                \${safeErr}
                            </div>
                        \`;
                    }
                }
            } catch (err) {
                if (hint) {
                    hint.textContent = 'Gagal menghubungi gateway: ' + (err?.message || 'error');
                    hint.className = 'text-[11px] text-rose-300';
                }
            }
        }

        function unlockGateway() {
            if (!getApiKey()) {
                alert('Masukkan API Key gateway terlebih dahulu.');
                return;
            }
            refreshState();
            if (!pollTimer) {
                pollTimer = setInterval(refreshState, 5000);
            }
        }

        async function logoutGateway() {
            if (!confirm('Yakin ingin logout sesi WhatsApp ini?')) return;
            try {
                const res = await fetch('/logout', {
                    method: 'POST',
                    headers: authHeaders({ 'Content-Type': 'application/json' }),
                });
                const data = await res.json();
                if (!data.success) {
                    alert('Gagal logout: ' + (data.error || 'Terjadi kesalahan'));
                    return;
                }
                await refreshState();
            } catch (err) {
                alert('Error logout: ' + err.message);
            }
        }

        async function sendTest() {
            const phone = document.getElementById('test-phone')?.value || '';
            const key = getApiKey();
            const msg = document.getElementById('test-msg')?.value || 'Halo! Ini pesan uji coba dari VokaTrack Gateway.';
            const resEl = document.getElementById('test-result');
            if (!phone) return alert('Masukkan nomor tujuan!');
            if (!key) return alert('Masukkan API Key otorisasi!');
            resEl.textContent = 'Mengirim...';
            resEl.className = 'text-[11px] text-amber-300';
            try {
                const r = await fetch('/send-message', {
                    method: 'POST',
                    headers: authHeaders({ 'Content-Type': 'application/json' }),
                    body: JSON.stringify({ phone, message: msg }),
                });
                const data = await r.json();
                if (data.success) {
                    resEl.textContent = '✅ Pesan berhasil terkirim!';
                    resEl.className = 'text-[11px] text-[#C6F26B] font-bold';
                } else {
                    resEl.textContent = '❌ Gagal: ' + (data.error || 'Terjadi kesalahan');
                    resEl.className = 'text-[11px] text-rose-300';
                }
            } catch (err) {
                resEl.textContent = '❌ Error: ' + err.message;
                resEl.className = 'text-[11px] text-rose-300';
            }
        }

        (function init() {
            const saved = sessionStorage.getItem(STORAGE_KEY);
            if (saved) {
                const input = document.getElementById('test-key');
                if (input) input.value = saved;
                unlockGateway();
            }
        })();
    </script>
</body>
</html>`);
});

// ─── Error Handlers & Graceful Shutdown ──────────────────────────────────────
process.on('uncaughtException', (err) => console.error('[VokaTrack WA] Uncaught Exception:', err.message));
process.on('unhandledRejection', (r) => console.error('[VokaTrack WA] Unhandled Rejection:', r));

// ─── Start Server ─────────────────────────────────────────────────────────────
const server = app.listen(PORT, HOST, () => {
    console.log(`[VokaTrack WA Gateway] Web UI aktif di http://${HOST}:${PORT}`);
});
server.on('error', (err) => {
    console.error(`[VokaTrack WA] Server error port ${PORT}:`, err.message);
});

async function shutdown(signal) {
    if (isShuttingDown) return;
    isShuttingDown = true;
    console.log(`[VokaTrack WA] Menerima ${signal}, menutup gateway dengan aman...`);
    try {
        await client.destroy();
    } catch (err) {
        console.error('[VokaTrack WA] Error saat menutup Chromium:', err.message);
    }
    server.close(() => {
        process.exit(0);
    });
    setTimeout(() => process.exit(0), 5000).unref();
}

process.on('SIGINT', () => shutdown('SIGINT'));
process.on('SIGTERM', () => shutdown('SIGTERM'));
