<?php

namespace App\Support;

class Rupiah
{
    public static function format(int|float|string $amount, bool $withPrefix = true): string
    {
        $numeric = round((float) $amount);
        $isNegative = $numeric < 0;
        $formatted = number_format(abs($numeric), 0, ',', '.');

        $prefix = $withPrefix ? 'Rp ' : '';

        return ($isNegative ? '-' : '').$prefix.$formatted;
    }

    public static function parse(string $formatted): float
    {
        $cleaned = preg_replace('/[^0-9,\-]/', '', $formatted) ?? '';

        if ($cleaned === '' || $cleaned === '-') {
            return 0.0;
        }

        return (float) str_replace(',', '.', $cleaned);
    }
}
