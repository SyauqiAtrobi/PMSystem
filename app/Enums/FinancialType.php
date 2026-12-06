<?php

namespace App\Enums;

enum FinancialType: string
{
    case Masuk = 'masuk';
    case Keluar = 'keluar';

    public function label(): string
    {
        return match ($this) {
            self::Masuk => 'Pemasukan',
            self::Keluar => 'Pengeluaran',
        };
    }
}
