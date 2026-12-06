<?php

namespace App\Enums;

enum TaskPriority: string
{
    case Rendah = 'rendah';
    case Normal = 'normal';
    case Tinggi = 'tinggi';

    public function label(): string
    {
        return match ($this) {
            self::Rendah => 'Rendah',
            self::Normal => 'Normal',
            self::Tinggi => 'Tinggi',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Rendah => 'neutral',
            self::Normal => 'info',
            self::Tinggi => 'danger',
        };
    }
}
