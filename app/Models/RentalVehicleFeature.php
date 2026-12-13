<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RentalVehicleFeature extends Model
{
    protected $fillable = [
        'vehicle_id',
        'feature_name',
    ];

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(RentalVehicle::class, 'vehicle_id');
    }
}
