<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validasi endpoint Web Push agar hanya mengizinkan HTTPS ke layanan push browser tepercaya
 * dan memblokir SSRF ke IP lokal/privat/metadata cloud.
 */
class TrustedWebPushEndpoint implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            $fail('Endpoint notifikasi push tidak valid.');

            return;
        }

        $parts = parse_url($value);
        if (! is_array($parts)) {
            $fail('Format URL endpoint notifikasi push tidak valid.');

            return;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(rtrim((string) ($parts['host'] ?? ''), '.'));
        $port = $parts['port'] ?? null;

        if ($scheme !== 'https' || $host === '') {
            $fail('Endpoint notifikasi push wajib menggunakan protokol HTTPS.');

            return;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            $fail('Endpoint notifikasi push tidak boleh menyertakan kredensial URL.');

            return;
        }

        if ($port !== null && (int) $port !== 443) {
            $fail('Endpoint notifikasi push hanya diizinkan pada port HTTPS standar (443).');

            return;
        }

        // Tolak IP literal (IPv4 maupun IPv6) untuk mencegah akses langsung ke jaringan internal
        $unbracketedHost = trim($host, '[]');
        if (filter_var($unbracketedHost, FILTER_VALIDATE_IP) !== false) {
            $fail('Endpoint notifikasi push tidak boleh menggunakan alamat IP langsung.');

            return;
        }

        if (! $this->isHostAllowed($host)) {
            $fail('Host endpoint notifikasi push tidak termasuk layanan push browser yang diizinkan.');

            return;
        }

        // Proteksi tambahan terhadap DNS rebinding ke IP privat/loopback/link-local
        if ((bool) config('webpush.verify_dns_public_ip', true) && ! app()->runningUnitTests()) {
            $resolvedIps = @gethostbynamel($host);
            if (is_array($resolvedIps)) {
                foreach ($resolvedIps as $ip) {
                    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                        $fail('Endpoint notifikasi push mengarah ke alamat jaringan yang tidak diizinkan.');

                        return;
                    }
                }
            }
        }
    }

    protected function isHostAllowed(string $host): bool
    {
        $patterns = (array) config('webpush.allowed_hosts', [
            'fcm.googleapis.com',
            'android.googleapis.com',
            'updates.push.services.mozilla.com',
            '*.push.services.mozilla.com',
            '*.notify.windows.com',
            'web.push.apple.com',
            '*.push.apple.com',
            '*.push.samsungosp.com',
        ]);

        foreach ($patterns as $rawPattern) {
            $pattern = strtolower(trim((string) $rawPattern));
            if ($pattern === '') {
                continue;
            }

            if (str_starts_with($pattern, '*.')) {
                $suffix = substr($pattern, 1); // ".example.com"
                if (str_ends_with($host, $suffix) && strlen($host) > strlen($suffix)) {
                    return true;
                }
            } elseif ($host === $pattern) {
                return true;
            }
        }

        return false;
    }
}
