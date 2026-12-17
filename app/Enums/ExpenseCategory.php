<?php

namespace App\Enums;

enum ExpenseCategory: string
{
    case Proyek = 'proyek';
    case MultiProyek = 'multi_proyek';
    case OngkirSupplier = 'ongkir_supplier';
    case Stok = 'stok';
    case Rnd = 'rnd';
    case Kantor = 'kantor';
    case Lainnya = 'lainnya';

    public function label(): string
    {
        return match ($this) {
            self::Proyek => 'Pembelian Proyek',
            self::MultiProyek => 'Multi Proyek (2+ Proyek)',
            self::OngkirSupplier => 'Ongkir Supplier',
            self::Stok => 'Pembelian Stok Umum',
            self::Rnd => 'R&D',
            self::Kantor => 'Keperluan Kantor',
            self::Lainnya => 'Operasional / Lainnya',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Proyek => 'info',
            self::MultiProyek => 'info',
            self::OngkirSupplier => 'warning',
            self::Stok => 'success',
            self::Rnd => 'neutral',
            self::Kantor => 'neutral',
            self::Lainnya => 'neutral',
        };
    }

    public function requiresProject(): bool
    {
        return $this === self::Proyek || $this === self::OngkirSupplier;
    }
}
