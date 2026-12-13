<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DieselProduct extends Model
{
    public const SERVICE_DELIVERY = 'delivery';
    public const SERVICE_BULK = 'bulk';

    protected $fillable = [
        'name',
        'slug',
        'service_type',
        'min_quantity_liters',
        'price_per_liter',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'min_quantity_liters' => 'float',
            'price_per_liter' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public static function ensureDefaults(DieselSetting $setting): void
    {
        self::query()->firstOrCreate(
            ['slug' => 'standard-diesel'],
            [
                'name' => 'Standard Diesel (HSD)',
                'service_type' => self::SERVICE_DELIVERY,
                'min_quantity_liters' => 10,
                'price_per_liter' => $setting->standard_price_per_liter,
                'description' => 'High-speed diesel (HSD) delivered directly to your site or fleet.',
                'is_active' => true,
            ]
        );

        self::query()->firstOrCreate(
            ['slug' => 'bulk-industrial-diesel'],
            [
                'name' => 'Bulk Industrial Diesel (HSD)',
                'service_type' => self::SERVICE_BULK,
                'min_quantity_liters' => 1000,
                'price_per_liter' => $setting->bulk_price_per_liter,
                'description' => 'Bulk diesel supply (min 1,000 Ltr) for factories, builders, and transport fleets.',
                'is_active' => true,
            ]
        );
    }
}
