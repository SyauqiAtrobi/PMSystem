<?php

namespace App\Enums;

enum LossType: string
{
    case Kerusakan = 'kerusakan';
    case SelisihRetur = 'selisih_retur';
    case Kompensasi = 'kompensasi';
    case Penyesuaian = 'penyesuaian';
    case Lainnya = 'lainnya';

    public function label(): string
    {
        return match ($this) {
            self::Kerusakan => 'Kerusakan',
            self::SelisihRetur => 'Selisih Retur',
            self::Kompensasi => 'Kompensasi',
            self::Penyesuaian => 'Penyesuaian',
            self::Lainnya => 'Lainnya',
        };
    }
}
