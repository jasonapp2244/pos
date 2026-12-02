<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'array'];
    }

    public const BRANDING_DEFAULTS = [
        'brand_name' => 'PSO',
        'light_teal' => '#F26522',
        'light_gold' => '#C2410C',
        'dark_teal' => '#FF7A3D',
        'dark_gold' => '#FFA266',
    ];

    /** Cache key changes whenever the defaults change, so stale colours never linger. */
    private static function brandingCacheKey(): string
    {
        return 'setting.branding.'.md5(json_encode(self::BRANDING_DEFAULTS));
    }

    public static function branding(): array
    {
        return Cache::rememberForever(self::brandingCacheKey(), function () {
            $row = self::find('branding');

            return array_merge(self::BRANDING_DEFAULTS, $row?->value ?? []);
        });
    }

    public static function putBranding(array $value): void
    {
        self::updateOrCreate(['key' => 'branding'], ['value' => $value]);
        Cache::forget(self::brandingCacheKey());
    }
}
