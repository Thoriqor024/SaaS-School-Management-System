<?php

namespace App\Support;

class Csv
{
    /**
     * Write one CSV row, neutralising cells that spreadsheets would treat as formulas.
     *
     * @param  resource  $handle
     * @param  array<int, mixed>  $fields
     */
    public static function write($handle, array $fields): void
    {
        fputcsv($handle, array_map([self::class, 'safe'], $fields));
    }

    /**
     * Prefix values that start with a formula character so Excel shows them as text.
     */
    public static function safe(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        $trimmed = ltrim($value);
        $first = $trimmed !== '' ? $trimmed[0] : '';

        if (in_array($value[0], ["\t", "\r"], true) || in_array($first, ['=', '+', '-', '@'], true)) {
            return "'".$value;
        }

        return $value;
    }
}
