<?php

declare(strict_types=1);

namespace VokaTrack\LicenseServer;

use RuntimeException;

final class EnvLoader
{
    /** @return array<string, string> */
    public static function load(string $envPath): array
    {
        $values = [];
        if (!is_file($envPath)) {
            return $values;
        }

        $lines = @file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) {
            return $values;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }

            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }

            $key = trim(substr($trimmed, 0, $pos));
            $val = trim(substr($trimmed, $pos + 1));

            if (
                (str_starts_with($val, '"') && str_ends_with($val, '"')) ||
                (str_starts_with($val, "'") && str_ends_with($val, "'"))
            ) {
                $val = substr($val, 1, -1);
            }

            $values[$key] = $val;
        }

        return $values;
    }

    public static function get(array $env, string $key, string $default = ''): string
    {
        if (isset($env[$key]) && $env[$key] !== '') {
            return $env[$key];
        }

        $sys = getenv($key);
        if ($sys !== false && $sys !== '') {
            return $sys;
        }

        return $default;
    }

    public static function requireNonEmpty(array $env, string $key): string
    {
        $val = self::get($env, $key);
        if ($val === '') {
            throw new RuntimeException("Konfigurasi {$key} wajib diisi pada .env License Server.");
        }

        return $val;
    }

    public static function resolvePath(string $baseDir, string $path): string
    {
        $trimmed = trim($path);
        if ($trimmed === '') {
            return $baseDir;
        }

        // Absolute path (Unix /... atau Windows C:\... / C:/...)
        if (str_starts_with($trimmed, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $trimmed) === 1) {
            return $trimmed;
        }

        return rtrim($baseDir, '/\\') . DIRECTORY_SEPARATOR . preg_replace('#^\.[\\\\/]#', '', $trimmed);
    }
}
