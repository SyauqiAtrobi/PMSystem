<?php

namespace App\Support;

class Qty
{
    /**
     * Parse input angka lokal (menerima koma maupun titik sebagai pemisah desimal).
     */
    public static function parse(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return null;
        }

        // Bila ada koma, ubah format Indonesia (1.250,5 -> 1250.5).
        if (str_contains($trimmed, ',')) {
            $trimmed = str_replace('.', '', $trimmed);
            $trimmed = str_replace(',', '.', $trimmed);
        }

        return $trimmed;
    }

    /**
     * Format angka qty untuk tampilan: bilangan bulat tanpa desimal, desimal maksimal 3 angka dengan koma.
     */
    public static function format(float|int|string|null $value): string
    {
        $number = round((float) ($value ?? 0), 3);

        if (abs($number - round($number)) < 0.0001) {
            return number_format((float) round($number), 0, ',', '.');
        }

        return rtrim(rtrim(number_format($number, 3, ',', '.'), '0'), ',');
    }

    public static function round(float|int|string $value): float
    {
        return round((float) $value, 3);
    }
}
