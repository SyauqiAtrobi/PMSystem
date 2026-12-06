<?php

namespace App\Enums;

enum RefundStatus: string
{
    case Diproses = 'diproses';
    case Terealisasi = 'terealisasi';
    case Dibatalkan = 'dibatalkan';

    public function label(): string
    {
        return match ($this) {
            self::Diproses => 'Diproses',
            self::Terealisasi => 'Terealisasi',
            self::Dibatalkan => 'Dibatalkan',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Diproses => 'warning',
            self::Terealisasi => 'success',
            self::Dibatalkan => 'neutral',
        };
    }
}
