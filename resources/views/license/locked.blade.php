<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Verifikasi Lisensi — {{ config('app.name', 'VokaTrack') }}</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Plus Jakarta Sans", sans-serif;
            min-height: 100vh;
            background: radial-gradient(circle at top right, #12463c 0%, #0b2b25 55%, #071b17 100%);
            color: #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .card {
            width: 100%;
            max-width: 560px;
            background: rgba(15, 23, 42, 0.82);
            border: 1px solid rgba(198, 242, 107, 0.22);
            border-radius: 20px;
            padding: 32px;
            box-shadow: 0 25px 60px rgba(0, 0, 0, 0.45);
            backdrop-filter: blur(12px);
        }
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            padding: 6px 12px;
            border-radius: 999px;
            background: rgba(244, 63, 94, 0.16);
            color: #fda4af;
            border: 1px solid rgba(244, 63, 94, 0.35);
            margin-bottom: 18px;
        }
        h1 {
            font-size: 24px;
            font-weight: 800;
            color: #ffffff;
            line-height: 1.25;
            margin-bottom: 10px;
        }
        .lead {
            font-size: 14px;
            line-height: 1.6;
            color: #cbd5e1;
            margin-bottom: 22px;
        }
        .alert-error {
            background: rgba(244, 63, 94, 0.15);
            border: 1px solid rgba(244, 63, 94, 0.4);
            color: #fecdd3;
            padding: 12px 14px;
            border-radius: 12px;
            font-size: 13px;
            margin-bottom: 18px;
            line-height: 1.5;
        }
        .meta {
            background: rgba(2, 6, 23, 0.55);
            border: 1px solid rgba(148, 163, 184, 0.18);
            border-radius: 14px;
            padding: 16px;
            margin-bottom: 22px;
        }
        .meta-row {
            display: flex;
            flex-direction: column;
            gap: 4px;
            padding: 8px 0;
            border-bottom: 1px solid rgba(148, 163, 184, 0.12);
        }
        .meta-row:last-child { border-bottom: none; padding-bottom: 0; }
        .meta-row:first-child { padding-top: 0; }
        .meta-label {
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #94a3b8;
            font-weight: 700;
        }
        .meta-value {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 12px;
            color: #f8fafc;
            word-break: break-all;
        }
        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: center;
        }
        .btn-primary {
            appearance: none;
            border: none;
            background: #c6f26b;
            color: #0b2b25;
            font-weight: 800;
            font-size: 13px;
            padding: 12px 20px;
            border-radius: 12px;
            cursor: pointer;
            transition: transform 0.12s ease, opacity 0.12s ease;
        }
        .btn-primary:hover { opacity: 0.92; transform: translateY(-1px); }
        .btn-secondary {
            appearance: none;
            border: 1px solid rgba(148, 163, 184, 0.35);
            background: transparent;
            color: #e2e8f0;
            font-weight: 600;
            font-size: 13px;
            padding: 11px 16px;
            border-radius: 12px;
            cursor: pointer;
        }
        .btn-secondary:hover { background: rgba(148, 163, 184, 0.12); }
        .support {
            margin-top: 22px;
            padding-top: 16px;
            border-top: 1px solid rgba(148, 163, 184, 0.15);
            font-size: 12px;
            color: #94a3b8;
            line-height: 1.5;
        }
        .support strong { color: #e2e8f0; }
    </style>
</head>
<body>
    <main class="card">
        <div class="badge">Lisensi Terkunci &bull; {{ strtoupper((string) ($evaluation['code'] ?? 'LOCKED')) }}</div>
        <h1>Verifikasi Lisensi Diperlukan</h1>
        <p class="lead">{{ $evaluation['message'] ?? 'Aplikasi ini memerlukan lisensi aktif yang terverifikasi untuk beroperasi pada server ini.' }}</p>

        @if(session('license_sync_error'))
            <div class="alert-error">
                <strong>Sinkronisasi gagal:</strong> {{ session('license_sync_error') }}
            </div>
        @endif

        <section class="meta">
            <div class="meta-row">
                <span class="meta-label">Domain Terdeteksi</span>
                <span class="meta-value">{{ $evaluation['domain'] ?? '-' }}</span>
            </div>
            <div class="meta-row">
                <span class="meta-label">Server Fingerprint (Kirim ke Developer untuk Aktivasi / Pemindahan)</span>
                <span class="meta-value" id="server-fingerprint">{{ $evaluation['fingerprint'] ?? '-' }}</span>
            </div>
            @if(!empty($evaluation['payload']['school_name']))
                <div class="meta-row">
                    <span class="meta-label">Instansi pada Lisensi Terakhir</span>
                    <span class="meta-value">
                        {{ $evaluation['payload']['school_name'] }}
                        @if(!empty($evaluation['payload']['npsn'])) (NPSN: {{ $evaluation['payload']['npsn'] }}) @endif
                    </span>
                </div>
            @endif
            @if(!empty($evaluation['payload']['expires_at']))
                <div class="meta-row">
                    <span class="meta-label">Masa Berlaku Terakhir</span>
                    <span class="meta-value">{{ $evaluation['payload']['expires_at'] }}</span>
                </div>
            @endif
        </section>

        <div class="actions">
            @if($hasKeyConfigured && $hasServerConfigured)
                <form method="POST" action="{{ route('license.sync') }}">
                    @csrf
                    <button type="submit" class="btn-primary">Cek Ulang Lisensi Sekarang</button>
                </form>
            @endif
            <button type="button" class="btn-secondary" onclick="copyFingerprint()">Salin Fingerprint</button>
        </div>

        <div class="support">
            <strong>Kontak Dukungan:</strong> {{ $supportContact }}<br>
            Jika lisensi baru saja diperpanjang atau server baru dipindahkan, klik <strong>Cek Ulang Lisensi Sekarang</strong> atau jalankan <code>php artisan license:sync</code> di terminal server.
        </div>
    </main>

    <script>
        function copyFingerprint() {
            const el = document.getElementById('server-fingerprint');
            if (!el) return;
            const text = el.textContent.trim();
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(() => alert('Server Fingerprint berhasil disalin.'));
            }
        }
    </script>
</body>
</html>
