<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RentalAvailabilityBlock extends Model
{
    protected $fillable = [
        'vehicle_id',
        'booking_id',
        'start_at',
        'end_at',
        'block_type',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'end_at' => 'datetime',
        ];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(RentalVehicle::class, 'vehicle_id');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(RentalBooking::class, 'booking_id');
    }
}
