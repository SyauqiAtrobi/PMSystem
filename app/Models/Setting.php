<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['key', 'value'])]
class Setting extends Model
{
    public const DEFAULT_STOCK_RESERVE = 5;

    public const DEFAULT_UPLOAD_LIMIT_MB = 5;

    public static function get(string $key, ?string $default = null): ?string
    {
        $setting = static::query()->where('key', $key)->first();

        if ($setting === null || $setting->value === null || $setting->value === '') {
            return $default;
        }

        return $setting->value;
    }

    public static function put(string $key, ?string $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }

    public static function stockReserve(): int
    {
        return (int) static::get('stock_reserve', (string) self::DEFAULT_STOCK_RESERVE);
    }

    public static function uploadLimitMb(): int
    {
        return (int) static::get('upload_limit_mb', (string) self::DEFAULT_UPLOAD_LIMIT_MB);
    }

    public static function appName(): string
    {
        return static::get('app_name', config('app.name', 'Nouvity PMSystem')) ?? 'Nouvity PMSystem';
    }
}
