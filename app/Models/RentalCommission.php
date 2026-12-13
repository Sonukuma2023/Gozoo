<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RentalCommission extends Model
{
    protected $fillable = [
        'booking_id',
        'owner_id',
        'rental_amount',
        'commission_percent',
        'commission_amount',
        'platform_fee',
        'owner_net_earning',
        'settlement_status',
    ];

    protected function casts(): array
    {
        return [
            'rental_amount' => 'float',
            'commission_percent' => 'float',
            'commission_amount' => 'float',
            'platform_fee' => 'float',
            'owner_net_earning' => 'float',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(RentalBooking::class, 'booking_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(RentalOwner::class, 'owner_id');
    }
}
