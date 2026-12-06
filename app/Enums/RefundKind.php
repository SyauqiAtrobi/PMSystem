<?php

namespace App\Enums;

enum RefundKind: string
{
    case Retur = 'retur';
    case Pembatalan = 'pembatalan';
    case Kompensasi = 'kompensasi';

    public function label(): string
    {
        return match ($this) {
            self::Retur => 'Retur',
            self::Pembatalan => 'Pembatalan',
            self::Kompensasi => 'Kompensasi',
        };
    }
}
