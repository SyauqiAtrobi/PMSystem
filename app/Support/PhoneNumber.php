<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

class PhoneNumber
{
    /**
     * Ubah nomor ke format E.164. Nomor tanpa kode negara dianggap Indonesia (+62); kode negara lain harus diawali "+".
     */
    public static function toE164(?string $value): string
    {
        $digits = preg_replace('/\D+/', '', (string) $value) ?? '';

        if ($digits === '') {
            throw ValidationException::withMessages(['phone' => 'Nomor telepon wajib diisi.']);
        }

        $isForeign = str_starts_with(trim((string) $value), '+') && ! str_starts_with($digits, '62');

        if ($isForeign) {
            if (! preg_match('/^[1-9][0-9]{7,14}$/', $digits)) {
                throw ValidationException::withMessages([
                    'phone' => 'Nomor telepon tidak valid. Contoh: +60123456789.',
                ]);
            }

            return '+'.$digits;
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        if (! preg_match('/^62[1-9][0-9]{7,12}$/', $digits)) {
            throw ValidationException::withMessages([
                'phone' => 'Nomor telepon tidak valid. Contoh: 081234567890.',
            ]);
        }

        return '+'.$digits;
    }

    public static function isValid(?string $value): bool
    {
        try {
            self::toE164($value);

            return true;
        } catch (ValidationException) {
            return false;
        }
    }
}
