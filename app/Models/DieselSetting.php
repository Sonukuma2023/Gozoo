<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DieselSetting extends Model
{
    protected $fillable = [
        'standard_price_per_liter',
        'bulk_price_per_liter',
        'delivery_charge_standard',
        'delivery_charge_bulk',
        'tax_percent',
        'commission_percent',
        'allow_upi',
        'allow_online',
        'allow_cash',
    ];

    protected function casts(): array
    {
        return [
            'standard_price_per_liter' => 'float',
            'bulk_price_per_liter' => 'float',
            'delivery_charge_standard' => 'float',
            'delivery_charge_bulk' => 'float',
            'tax_percent' => 'float',
            'commission_percent' => 'float',
            'allow_upi' => 'boolean',
            'allow_online' => 'boolean',
            'allow_cash' => 'boolean',
        ];
    }

    public static function current(): self
    {
        $setting = self::query()->first();
        if (! $setting) {
            $setting = self::create([
                'standard_price_per_liter' => 92.50,
                'bulk_price_per_liter' => 89.00,
                'delivery_charge_standard' => 150.00,
                'delivery_charge_bulk' => 500.00,
                'tax_percent' => 5.00,
                'commission_percent' => 2.50,
                'allow_upi' => true,
                'allow_online' => true,
                'allow_cash' => true,
            ]);
        }

        DieselProduct::ensureDefaults($setting);

        return $setting;
    }

    /**
     * @return array<int, string>
     */
    public function allowedPaymentMethods(): array
    {
        $methods = [];
        if ($this->allow_upi) {
            $methods[] = 'upi';
        }
        if ($this->allow_online) {
            $methods[] = 'online';
        }
        if ($this->allow_cash) {
            $methods[] = 'cash';
        }

        return count($methods) > 0 ? $methods : ['upi'];
    }
}
