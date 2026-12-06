<?php

namespace App\Enums;

enum ReturnType: string
{
    case Supplier = 'supplier';
    case Customer = 'pelanggan';

    public function label(): string
    {
        return match ($this) {
            self::Supplier => 'Supplier',
            self::Customer => 'Pelanggan',
        };
    }
}
