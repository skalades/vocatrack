<?php

declare(strict_types=1);

namespace VokaTrack\LicenseServer;

use RuntimeException;

final class LicenseSigner
{
    /** @return array{private_key: string, public_key: string, public_key_base64: string} */
    public static function generateKeyPair(): array
    {
        $options = [
            'private_key_type' => OPENSSL_KEYTYPE_EC,
            'curve_name' => 'prime256v1',
        ];

        $cnf = self::resolveOpenSslConfigPath();
        if ($cnf !== null) {
            $options['config'] = $cnf;
        }

        $res = @openssl_pkey_new($options);
        if ($res === false) {
            throw new RuntimeException('Gagal generate ECDSA keypair: '.(openssl_error_string() ?: 'unknown'));
        }

        $privateKey = '';
        if (! @openssl_pkey_export($res, $privateKey, null, $options)) {
            throw new RuntimeException('Gagal export private key: '.(openssl_error_string() ?: 'unknown'));
        }

        $details = openssl_pkey_get_details($res);
        $publicKey = trim((string) ($details['key'] ?? ''));

        return [
            'private_key' => trim($privateKey),
            'public_key' => $publicKey,
            'public_key_base64' => base64_encode($publicKey),
        ];
    }

    public static function sign(array $payload, string $privateKeyPem): string
    {
        $canonical = self::canonicalize($payload);
        $signature = '';
        $ok = @openssl_sign($canonical, $signature, trim($privateKeyPem), OPENSSL_ALGO_SHA256);
        if (! $ok) {
            throw new RuntimeException('Gagal menandatangani payload: '.(openssl_error_string() ?: 'unknown'));
        }

        return base64_encode($signature);
    }

    public static function verify(array $payload, string $signatureBase64, string $publicKeyPem): bool
    {
        $rawSig = base64_decode($signatureBase64, true);
        if ($rawSig === false || $rawSig === '') {
            return false;
        }

        return @openssl_verify(self::canonicalize($payload), $rawSig, trim($publicKeyPem), OPENSSL_ALGO_SHA256) === 1;
    }

    public static function canonicalize(array $payload): string
    {
        $sorted = self::recursiveKeySort($payload);

        return (string) json_encode($sorted, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private static function recursiveKeySort(array $data): array
    {
        if (! array_is_list($data)) {
            ksort($data);
        }

        foreach ($data as $k => $v) {
            if (is_array($v)) {
                $data[$k] = self::recursiveKeySort($v);
            }
        }

        return $data;
    }

    private static function resolveOpenSslConfigPath(): ?string
    {
        $candidates = array_filter([
            getenv('OPENSSL_CONF') ?: null,
            'C:/xampp/apache/conf/openssl.cnf',
            'C:/xampp/php/extras/ssl/openssl.cnf',
            'C:/laragon/bin/apache/conf/openssl.cnf',
            '/etc/ssl/openssl.cnf',
            '/usr/lib/ssl/openssl.cnf',
        ]);

        foreach ($candidates as $path) {
            if (is_string($path) && @is_file($path)) {
                return $path;
            }
        }

        return null;
    }
}
