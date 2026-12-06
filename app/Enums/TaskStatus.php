<?php

namespace App\Enums;

enum TaskStatus: string
{
    case BelumDikerjakan = 'belum_dikerjakan';
    case Dikerjakan = 'dikerjakan';
    case Selesai = 'selesai';

    public function label(): string
    {
        return match ($this) {
            self::BelumDikerjakan => 'Belum Dikerjakan',
            self::Dikerjakan => 'Dikerjakan',
            self::Selesai => 'Selesai',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::BelumDikerjakan => 'neutral',
            self::Dikerjakan => 'info',
            self::Selesai => 'success',
        };
    }
}
