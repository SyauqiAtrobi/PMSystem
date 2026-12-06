<?php

namespace App\Enums;

enum MovementType: string
{
    case Receipt = 'receipt';
    case ManualIn = 'manual_in';
    case TransferOut = 'transfer_out';
    case TransferIn = 'transfer_in';
    case Issue = 'issue';
    case CustomerReturn = 'customer_return';
    case SupplierReturn = 'supplier_return';
    case Damage = 'damage';
    case Adjustment = 'adjustment';
    case Reversal = 'reversal';

    public function label(): string
    {
        return match ($this) {
            self::Receipt => 'Penerimaan',
            self::ManualIn => 'Stok Manual',
            self::TransferOut => 'Pindah Keluar',
            self::TransferIn => 'Pindah Masuk',
            self::Issue => 'Pemakaian',
            self::CustomerReturn => 'Retur Pelanggan',
            self::SupplierReturn => 'Retur Supplier',
            self::Damage => 'Kerusakan',
            self::Adjustment => 'Penyesuaian',
            self::Reversal => 'Pembalik',
        };
    }
}
