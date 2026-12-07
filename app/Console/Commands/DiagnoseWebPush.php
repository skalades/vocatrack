<?php

namespace App\Console\Commands;

use Composer\InstalledVersions;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Minishlink\WebPush\ContentEncoding;
use Minishlink\WebPush\Encryption;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;

class DiagnoseWebPush extends Command
{
    protected $signature = 'vokatrack:webpush-diagnose';

    protected $description = 'Diagnosis konfigurasi PHP, OpenSSL, VAPID, dan tabel push_subscriptions Web Push di server';

    public function handle(): int
    {
        $hasFailure = false;

        $this->info('=== VokaTrack Web Push Diagnostic ===');
        $this->line('PHP Version : ' . PHP_VERSION);
        $this->line('OpenSSL     : ' . (defined('OPENSSL_VERSION_TEXT') ? OPENSSL_VERSION_TEXT : 'tidak tersedia'));

        if (class_exists(InstalledVersions::class)) {
            $wpVer = InstalledVersions::isInstalled('minishlink/web-push')
                ? (InstalledVersions::getPrettyVersion('minishlink/web-push') ?? 'unknown')
                : 'missing';
            $chanVer = InstalledVersions::isInstalled('laravel-notification-channels/webpush')
                ? (InstalledVersions::getPrettyVersion('laravel-notification-channels/webpush') ?? 'unknown')
                : 'missing';
            $this->line("Packages    : webpush={$chanVer}, minishlink/web-push={$wpVer}");
        }

        // 1. Cek ekstensi PHP
        foreach (['openssl', 'curl', 'mbstring'] as $ext) {
            if (extension_loaded($ext)) {
                $this->line("  [OK] Ekstensi wajib {$ext} aktif");
            } else {
                $this->error("  [FAIL] Ekstensi wajib {$ext} tidak aktif!");
                $hasFailure = true;
            }
        }
        $mathExt = extension_loaded('gmp') ? 'gmp' : (extension_loaded('bcmath') ? 'bcmath' : null);
        if ($mathExt) {
            $this->line("  [OK] Ekstensi matematika cepat ({$mathExt}) aktif");
        } else {
            $this->warn('  [WARN] Ekstensi gmp/bcmath tidak terpasang (tetap jalan via PSR-3 logger, disarankan pasang gmp/bcmath)');
        }

        // 2. Cek dukungan kurva prime256v1 & cipher aes-128-gcm + uji pembuatan kunci EC
        $curves = openssl_get_curve_names() ?: [];
        if (in_array('prime256v1', $curves, true)) {
            $this->line('  [OK] OpenSSL mendukung kurva prime256v1');
        } else {
            $this->error('  [FAIL] OpenSSL tidak mendukung kurva prime256v1');
            $hasFailure = true;
        }

        $ciphers = openssl_get_cipher_methods();
        if (in_array('aes-128-gcm', $ciphers, true)) {
            $this->line('  [OK] OpenSSL mendukung cipher aes-128-gcm');
        } else {
            $this->error('  [FAIL] OpenSSL tidak mendukung cipher aes-128-gcm');
            $hasFailure = true;
        }

        $ecTest = @openssl_pkey_new([
            'curve_name' => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ]);
        if ($ecTest !== false) {
            $this->line('  [OK] openssl_pkey_new(prime256v1) berhasil');
        } else {
            $this->error('  [FAIL] openssl_pkey_new(prime256v1) gagal: ' . (openssl_error_string() ?: 'periksa OPENSSL_CONF'));
            $hasFailure = true;
        }

        // 3. Cek VAPID config & uji tanda tangan JWT ES256 nyata
        $vapid = (array) config('webpush.vapid', []);
        $pub = trim((string) ($vapid['public_key'] ?? ''));
        $priv = trim((string) ($vapid['private_key'] ?? ''));
        $sub = trim((string) ($vapid['subject'] ?? ''));

        if ($pub === '' || $priv === '') {
            $this->error('  [FAIL] VAPID_PUBLIC_KEY atau VAPID_PRIVATE_KEY kosong di config/cache');
            $hasFailure = true;
        } else {
            try {
                $validated = VAPID::validate([
                    'subject' => $sub !== '' ? $sub : url('/'),
                    'publicKey' => $pub,
                    'privateKey' => $priv,
                ]);
                $this->line('  [OK] VAPID::validate() lulus (subject: ' . $validated['subject'] . ')');

                $headers = VAPID::getVapidHeaders(
                    'https://fcm.googleapis.com',
                    $validated['subject'],
                    $validated['publicKey'],
                    $validated['privateKey'],
                    ContentEncoding::aes128gcm
                );
                if (! empty($headers['Authorization'])) {
                    $this->line('  [OK] VAPID JWT ES256 signing berhasil');
                }
            } catch (\Throwable $e) {
                $this->error('  [FAIL] VAPID/JWT error: ' . get_class($e) . ': ' . $e->getMessage());
                $hasFailure = true;
            }
        }

        // 4. Cek instansiasi WebPushChannel
        try {
            $channel = app(\NotificationChannels\WebPush\WebPushChannel::class);
            $this->line('  [OK] WebPushChannel berhasil diinstansiasi (' . get_class($channel) . ')');
        } catch (\Throwable $e) {
            $this->error('  [FAIL] Gagal instansiasi WebPushChannel: ' . get_class($e) . ': ' . $e->getMessage());
            $hasFailure = true;
        }

        // 5. Audit baris push_subscriptions di database
        try {
            $table = (string) config('webpush.table_name', 'push_subscriptions');
            $total = DB::table($table)->count();
            $badEncoding = DB::table($table)
                ->whereNotNull('content_encoding')
                ->whereNotIn('content_encoding', ['aesgcm', 'aes128gcm'])
                ->count();
            $emptyKeys = DB::table($table)
                ->where(function ($q): void {
                    $q->whereNull('public_key')->orWhere('public_key', '')
                        ->orWhereNull('auth_token')->orWhere('auth_token', '');
                })
                ->count();

            $this->line("  [INFO] Tabel {$table}: total={$total}, invalid_encoding={$badEncoding}, empty_keys={$emptyKeys}");
            if ($badEncoding > 0 || $emptyKeys > 0) {
                $this->warn('  [WARN] Ditemukan baris subscription tidak lengkap/corrupt — disarankan bersihkan atau re-subscribe.');
            }
        } catch (\Throwable $e) {
            $this->warn('  [WARN] Gagal memeriksa tabel push_subscriptions: ' . $e->getMessage());
        }

        return $hasFailure ? self::FAILURE : self::SUCCESS;
    }
}
