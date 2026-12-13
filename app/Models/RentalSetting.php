<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RentalSetting extends Model
{
    protected $fillable = [
        'commission_percent',
        'customer_platform_fee',
        'default_security_deposit_bike',
        'default_security_deposit_car',
        'min_rental_hours',
        'max_rental_days',
        'booking_hold_minutes',
        'pickup_buffer_minutes',
        'default_late_fee_per_hour',
        'cancellation_policy',
        'refund_policy',
        'allow_online_payment',
        'allow_cash_on_pickup',
        'required_compliance_documents',
    ];

    protected function casts(): array
    {
        return [
            'commission_percent' => 'float',
            'customer_platform_fee' => 'float',
            'default_security_deposit_bike' => 'float',
            'default_security_deposit_car' => 'float',
            'min_rental_hours' => 'integer',
            'max_rental_days' => 'integer',
            'booking_hold_minutes' => 'integer',
            'pickup_buffer_minutes' => 'integer',
            'default_late_fee_per_hour' => 'float',
            'allow_online_payment' => 'boolean',
            'allow_cash_on_pickup' => 'boolean',
            'required_compliance_documents' => 'array',
        ];
    }

    public static function current(): self
    {
        return self::query()->first() ?? self::create([
            'commission_percent' => 10.00,
            'customer_platform_fee' => 100.00,
            'default_security_deposit_bike' => 1000.00,
            'default_security_deposit_car' => 3000.00,
            'min_rental_hours' => 4,
            'max_rental_days' => 30,
            'booking_hold_minutes' => 30,
            'pickup_buffer_minutes' => 60,
            'default_late_fee_per_hour' => 150.00,
            'cancellation_policy' => 'Free cancellation up to 12 hours before pickup. Late cancellations may forfeit the platform fee.',
            'refund_policy' => 'Security deposits are refunded within 48 hours after vehicle return inspection.',
            'allow_online_payment' => true,
            'allow_cash_on_pickup' => true,
            'required_compliance_documents' => ['rc', 'insurance', 'self_drive_permit'],
        ]);
    }

    /**
     * @return array<int, string>
     */
    public function supportedPaymentMethods(): array
    {
        $methods = [];
        if ($this->allow_online_payment) {
            $methods[] = 'online';
        }
        if ($this->allow_cash_on_pickup) {
            $methods[] = 'cash_on_pickup';
        }

        return count($methods) > 0 ? $methods : ['online'];
    }
}
