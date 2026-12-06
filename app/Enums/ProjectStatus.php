<?php

namespace App\Enums;

enum ProjectStatus: string
{
    case BelumDimulai = 'belum_dimulai';
    case Berjalan = 'berjalan';
    case Selesai = 'selesai';
    case Dibatalkan = 'dibatalkan';

    public function label(): string
    {
        return match ($this) {
            self::BelumDimulai => 'Belum Dimulai',
            self::Berjalan => 'Berjalan',
            self::Selesai => 'Selesai',
            self::Dibatalkan => 'Dibatalkan',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::BelumDimulai => 'neutral',
            self::Berjalan => 'info',
            self::Selesai => 'success',
            self::Dibatalkan => 'danger',
        };
    }

    /**
     * @return array<int, self>
     */
    public static function selectable(): array
    {
        return [self::BelumDimulai, self::Berjalan];
    }
}
