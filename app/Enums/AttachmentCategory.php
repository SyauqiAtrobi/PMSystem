<?php

namespace App\Enums;

enum AttachmentCategory: string
{
    case Spk = 'spk';
    case BuktiKirim = 'bukti_kirim';
    case Nota = 'nota';
    case Dokumentasi = 'dokumentasi';
    case Kerusakan = 'kerusakan';
    case Lainnya = 'lainnya';

    public function label(): string
    {
        return match ($this) {
            self::Spk => 'SPK',
            self::BuktiKirim => 'Bukti Kirim',
            self::Nota => 'Nota',
            self::Dokumentasi => 'Dokumentasi',
            self::Kerusakan => 'Kerusakan',
            self::Lainnya => 'Lainnya',
        };
    }

    public function requiresAmountsPermission(): bool
    {
        return $this === self::Nota;
    }
}
