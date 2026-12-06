<?php

namespace App\Enums;

enum ReturnCondition: string
{
    case LayakStok = 'layak_stok';
    case Rusak = 'rusak';
    case TidakKembali = 'tidak_kembali';

    public function label(): string
    {
        return match ($this) {
            self::LayakStok => 'Layak Stok',
            self::Rusak => 'Rusak',
            self::TidakKembali => 'Tidak Kembali',
        };
    }
}
