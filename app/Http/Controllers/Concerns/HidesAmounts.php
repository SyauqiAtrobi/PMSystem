<?php

namespace App\Http\Controllers\Concerns;

use App\Enums\Permission;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

trait HidesAmounts
{
    protected function canSeeAmounts(Request $request): bool
    {
        return $request->user()->hasPermission(Permission::AmountsView);
    }

    /**
     * Menghapus kolom nominal dari baris respons bila pengguna tidak memiliki `amounts.view`.
     *
     * @param  array<string, mixed>  $row
     * @param  array<int, string>  $amountFields
     * @return array<string, mixed>
     */
    protected function hideAmounts(bool $canSeeAmounts, array $row, array $amountFields): array
    {
        return $canSeeAmounts ? $row : Arr::except($row, $amountFields);
    }
}
