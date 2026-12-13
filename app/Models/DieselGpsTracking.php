<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DieselGpsTracking extends Model
{
    protected $fillable = [
        'order_id',
        'driver_id',
        'latitude',
        'longitude',
        'speed_kmh',
        'heading',
        'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'speed_kmh' => 'float',
            'heading' => 'float',
            'recorded_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(DieselOrder::class, 'order_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(DieselDriver::class, 'driver_id');
    }
}
