<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AppSetting extends Model
{
    /** Clés modifiables depuis la console plateforme, avec leur valeur par défaut. */
    public const EDITABLE = [
        'establishment.name' => 'Établissement',
        'establishment.short_name' => 'ETS',
        'establishment.address' => '',
        'establishment.phone' => '',
        'establishment.support_email' => '',
    ];

    protected $fillable = ['key', 'value'];

    public static function get(string $key, ?string $default = null): ?string
    {
        return static::where('key', $key)->value('value') ?? $default;
    }

    public static function put(string $key, ?string $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    /** Toutes les clés éditables, avec la valeur courante ou la valeur par défaut. */
    public static function establishment(): array
    {
        $stored = static::whereIn('key', array_keys(self::EDITABLE))->pluck('value', 'key');
        $result = [];
        foreach (self::EDITABLE as $key => $default) {
            $result[str_replace('establishment.', '', $key)] = $stored->has($key) ? (string) $stored[$key] : $default;
        }
        return $result;
    }
}
