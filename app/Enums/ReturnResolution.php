<?php

namespace App\Enums;

enum ReturnResolution: string
{
    case Refund = 'refund';
    case Penggantian = 'penggantian';

    public function label(): string
    {
        return match ($this) {
            self::Refund => 'Refund',
            self::Penggantian => 'Penggantian',
        };
    }
}
