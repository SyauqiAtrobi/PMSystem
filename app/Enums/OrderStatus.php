<?php

namespace App\Enums;

enum OrderStatus: string
{
    case OrderBaru = 'order_baru';
    case DesignApprove = 'design_approve';
    case SiapProduksi = 'siap_produksi';
    case SiapKirim = 'siap_kirim';
    case Selesai = 'selesai';
    case Retur = 'retur';

    public function label(): string
    {
        return match ($this) {
            self::OrderBaru => 'Order Baru',
            self::DesignApprove => 'Design Approve',
            self::SiapProduksi => 'Siap Produksi',
            self::SiapKirim => 'Siap Kirim',
            self::Selesai => 'Selesai',
            self::Retur => 'Retur',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::OrderBaru => 'neutral',
            self::DesignApprove => 'info',
            self::SiapProduksi => 'warning',
            self::SiapKirim => 'warning',
            self::Selesai => 'success',
            self::Retur => 'danger',
        };
    }

    /**
     * Urutan status maju. Retur bukan langkah stepper.
     *
     * @return array<int, self>
     */
    public static function pipeline(): array
    {
        return [self::OrderBaru, self::DesignApprove, self::SiapProduksi, self::SiapKirim, self::Selesai];
    }

    public function next(): ?self
    {
        $index = array_search($this, self::pipeline(), true);

        return $index === false ? null : (self::pipeline()[$index + 1] ?? null);
    }

    public function previous(): ?self
    {
        $index = array_search($this, self::pipeline(), true);

        return $index === false || $index === 0 ? null : self::pipeline()[$index - 1];
    }

    public function isFinal(): bool
    {
        return $this === self::Selesai;
    }

    public function isLocked(): bool
    {
        return $this === self::Selesai || $this === self::Retur;
    }
}
