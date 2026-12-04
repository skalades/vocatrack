<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Instance License Lock (Anti-Copy & Masa Berlaku)
    |--------------------------------------------------------------------------
    | Mengunci instalasi VokaTrack pada server sekolah tertentu menggunakan
    | tanda tangan kriptografi ECDSA P-256 (OpenSSL) dari License Server Anda.
    |
    | Untuk keamanan maksimal menghadapi akses root tim sekolah, Anda juga
    | dapat mengaktifkan konstanta FORCE_ENFORCE dan EMBEDDED_PUBLIC_KEY di
    | App\Services\InstanceLicenseService lalu meng-encode berkas tersebut
    | dengan ionCube Encoder sebelum deployment ke server sekolah.
    */

    'enabled' => (bool) env('INSTANCE_LICENSE_ENABLED', false),

    'key' => (string) env('INSTANCE_LICENSE_KEY', ''),

    'server_url' => rtrim((string) env('INSTANCE_LICENSE_SERVER_URL', ''), '/'),

    /*
    | Public Key PEM dari License Server Anda.
    | Mendukung format: PEM langsung, PEM dengan literal "\n", atau Base64 dari PEM.
    */
    'public_key' => (string) env('INSTANCE_LICENSE_PUBLIC_KEY', ''),

    'storage_path' => (string) env('INSTANCE_LICENSE_FILE', storage_path('app/license.lic')),

    /*
    | Masa tenggang offline (hari): jika internet sekolah putus atau VPS
    | License Server sedang maintenance, aplikasi tetap beroperasi normal
    | selama belum melewati batas grace_days sejak sync terakhir maupun
    | melewati expires_at + grace_days (untuk toleransi perpanjangan).
    */
    'grace_days' => max(0, (int) env('INSTANCE_LICENSE_GRACE_DAYS', 7)),

    /*
    | Banner peringatan hanya tampil di dashboard Admin (admin-sekolah &
    | super-admin) mulai H-warning_days sebelum lisensi berakhir.
    */
    'warning_days' => max(1, (int) env('INSTANCE_LICENSE_WARNING_DAYS', 7)),

    /*
    | Interval pengecekan cache lokal (detik) agar request harian tidak
    | membaca disk berulang kali. Default 300 detik (5 menit).
    */
    'cache_ttl_seconds' => max(0, (int) env('INSTANCE_LICENSE_CACHE_TTL', 300)),

    /*
    | Timeout HTTP saat sinkronisasi ke VPS License Server (detik).
    */
    'timeout_seconds' => max(2, (int) env('INSTANCE_LICENSE_TIMEOUT', 8)),

    /*
    | Ikat lisensi ke domain (APP_URL) selain sidik jari server.
    */
    'bind_domain' => (bool) env('INSTANCE_LICENSE_BIND_DOMAIN', true),

    /*
    | Informasi kontak developer yang ditampilkan pada halaman terkunci
    | dan banner peringatan admin.
    */
    'support_contact' => (string) env('INSTANCE_LICENSE_SUPPORT_CONTACT', 'Hubungi Developer VokaTrack'),
];
