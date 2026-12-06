<?php

namespace App\Enums;

enum LossStatus: string
{
    case Dilaporkan = 'dilaporkan';
    case Diverifikasi = 'diverifikasi';
    case Ditolak = 'ditolak';

    public function label(): string
    {
        return match ($this) {
            self::Dilaporkan => 'Dilaporkan',
            self::Diverifikasi => 'Diverifikasi',
            self::Ditolak => 'Ditolak',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Dilaporkan => 'warning',
            self::Diverifikasi => 'success',
            self::Ditolak => 'neutral',
        };
    }
}
