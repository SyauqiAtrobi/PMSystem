<?php

namespace App\Enums;

enum ReturnStatus: string
{
    case Diproses = 'diproses';
    case Selesai = 'selesai';
    case Dibatalkan = 'dibatalkan';

    public function label(): string
    {
        return match ($this) {
            self::Diproses => 'Diproses',
            self::Selesai => 'Selesai',
            self::Dibatalkan => 'Dibatalkan',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Diproses => 'warning',
            self::Selesai => 'success',
            self::Dibatalkan => 'neutral',
        };
    }
}
