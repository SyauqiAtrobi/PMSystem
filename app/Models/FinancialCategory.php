<?php

namespace App\Models;

use App\Enums\FinancialType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'type', 'is_active'])]
class FinancialCategory extends Model
{
    protected function casts(): array
    {
        return [
            'type' => FinancialType::class,
            'is_active' => 'boolean',
        ];
    }
}
