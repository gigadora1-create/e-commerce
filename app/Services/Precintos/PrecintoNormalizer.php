<?php

namespace App\Services\Precintos;

use Illuminate\Support\Str;

class PrecintoNormalizer
{
    public static function text($value): string
    {
        if ($value === null) {
            return '';
        }

        $text = str_replace(["\xc2\xa0", "\t", "\r", "\n"], ' ', (string) $value);
        $text = preg_replace('/\s+/u', ' ', $text) ?? '';

        return trim($text);
    }

    public static function key($value): string
    {
        $text = Str::ascii(mb_strtoupper(self::text($value)));
        $text = str_replace(['.', ',', '-', '_', '/', '\\', '(', ')', '"', "'"], ' ', $text);
        $text = preg_replace('/\s+/u', ' ', $text) ?? '';

        return trim($text);
    }

    public static function cityKey($value): string
    {
        $key = self::key($value);
        $key = preg_replace('/^OFICINA\s+/', '', $key) ?? $key;

        return trim($key);
    }

    public static function serialOriginal($value): string
    {
        return self::text($value);
    }

    public static function serial($value): string
    {
        $serial = mb_strtoupper(self::text($value));
        $serial = preg_replace('/[^A-Z0-9]/', '', $serial) ?? '';

        // El Excel mezcla seriales con prefijo (A7723 / B1372701) y sin prefijo.
        // Para comparar se elimina el prefijo alfabetico, conservando el original.
        $withoutPrefix = preg_replace('/^[A-Z]+/', '', $serial);

        return $withoutPrefix !== '' ? $withoutPrefix : $serial;
    }

    public static function plate($value): string
    {
        $plate = mb_strtoupper(self::text($value));
        $plate = preg_replace('/[^A-Z0-9]/', '', $plate) ?? '';

        return $plate;
    }

    public static function isPlate($value): bool
    {
        $plate = self::plate($value);

        return (bool) preg_match('/^[A-Z]{3}\d{3}$/', $plate);
    }

    public static function packageKey($value): string
    {
        $key = self::key($value);
        $key = preg_replace('/\s+/', '_', $key) ?? $key;

        return $key;
    }

    public static function date($value, ?string $default = null): ?string
    {
        if ($value === null || $value === '') {
            return $default;
        }

        if (is_numeric($value)) {
            try {
                return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float) $value)
                    ->format('Y-m-d');
            } catch (\Throwable) {
                // Continua con los formatos de texto.
            }
        }

        $text = self::text($value);
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d', 'm/d/Y', 'd-m-y'] as $format) {
            $date = \DateTime::createFromFormat($format, $text);
            if ($date instanceof \DateTime) {
                return $date->format('Y-m-d');
            }
        }

        $timestamp = strtotime($text);

        return $timestamp ? date('Y-m-d', $timestamp) : $default;
    }
}
