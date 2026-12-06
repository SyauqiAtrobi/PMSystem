<?php

namespace App\Http\Requests\Concerns;

trait ValidatesMoney
{
    /**
     * Angka mentah sesuai DECIMAL(15,2). Format rupiah seperti "1.500.000" ditolak.
     *
     * @return array<int, string>
     */
    protected function money(string $min = '0'): array
    {
        return ['numeric', 'decimal:0,2', 'min:'.$min, 'max:9999999999999'];
    }
}
