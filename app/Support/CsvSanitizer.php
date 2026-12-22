<?php

namespace App\Support;

class CsvSanitizer
{
    /**
     * Cegah CSV Formula Injection (CWE-1236) dengan mengawali sel string berbahaya dengan tanda petik tunggal.
     * Nilai numerik murni (seperti koordinat -6.2 atau skor) dilewati agar tetap terbaca sebagai angka.
     */
    public static function escapeCell(mixed $value): mixed
    {
        if ($value === null || is_int($value) || is_float($value) || is_bool($value)) {
            return $value;
        }

        $str = (string) $value;
        if ($str === '' || $str === '-' || is_numeric($str)) {
            return $value;
        }

        if (in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$str;
        }

        return $str;
    }

    /**
     * @param  array<int|string, mixed>  $row
     * @return array<int|string, mixed>
     */
    public static function escapeRow(array $row): array
    {
        return array_map([self::class, 'escapeCell'], $row);
    }
}
