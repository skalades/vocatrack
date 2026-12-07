<?php

use NotificationChannels\WebPush\PushSubscription;

return [

    /**
     * Kunci autentikasi VAPID untuk Web Push (Android Chrome/Edge/Samsung Internet & iOS 16.4+ PWA).
     * Wajib stabil dan tidak berubah setelah pengguna berlangganan notifikasi.
     */
    'vapid' => [
        'subject' => env('VAPID_SUBJECT', env('MAIL_FROM_ADDRESS') ? 'mailto:' . env('MAIL_FROM_ADDRESS') : env('APP_URL', 'https://vokatrack.local')),
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'pem_file' => env('VAPID_PEM_FILE'),
    ],

    'model' => PushSubscription::class,

    'table_name' => env('WEBPUSH_DB_TABLE', 'push_subscriptions'),

    /**
     * Gunakan null agar memakai koneksi database default aplikasi (kompatibel SQLite test & PostgreSQL/MySQL produksi).
     */
    'database_connection' => env('WEBPUSH_DB_CONNECTION'),

    /**
     * Timeout HTTP singkat agar jalur notifikasi sinkron (chat/SOS) tidak menahan request terlalu lama.
     */
    'client_options' => [
        'connect_timeout' => (float) env('WEBPUSH_HTTP_CONNECT_TIMEOUT', 3),
        'timeout' => (float) env('WEBPUSH_HTTP_TIMEOUT', 8),
    ],

    /**
     * Allowlist host layanan Web Push browser resmi (mencegah SSRF melalui endpoint subscription).
     */
    'allowed_hosts' => array_values(array_filter(array_map(
        'trim',
        array_merge(
            [
                'fcm.googleapis.com',
                'android.googleapis.com',
                'updates.push.services.mozilla.com',
                '*.push.services.mozilla.com',
                '*.notify.windows.com',
                'web.push.apple.com',
                '*.push.apple.com',
                '*.push.samsungosp.com',
            ],
            explode(',', (string) env('WEBPUSH_EXTRA_ALLOWED_HOSTS', ''))
        )
    ))),

    'verify_dns_public_ip' => (bool) env('WEBPUSH_VERIFY_DNS_PUBLIC_IP', true),

    'automatic_padding' => env('WEBPUSH_AUTOMATIC_PADDING', true),

];
