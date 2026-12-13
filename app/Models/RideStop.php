<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RideStop extends Model
{
    public const STATUS_UPCOMING = 'upcoming';
    public const STATUS_ARRIVED = 'arrived';
    public const STATUS_DEPARTED = 'departed';
    public const STATUS_SKIPPED = 'skipped';

    protected $fillable = [
        'ride_id',
        'name',
        'address',
        'place_id',
        'latitude',
        'longitude',
        'stop_sequence',
        'distance_from_prev_km',
        'cumulative_distance_km',
        'duration_from_prev_minutes',
        'estimated_arrival_time',
        'estimated_arrival_at',
        'actual_arrival_time',
        'actual_departure_time',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'stop_sequence' => 'integer',
            'distance_from_prev_km' => 'float',
            'cumulative_distance_km' => 'float',
            'duration_from_prev_minutes' => 'integer',
            'estimated_arrival_at' => 'datetime',
            'actual_arrival_time' => 'datetime',
            'actual_departure_time' => 'datetime',
        ];
    }

    public function ride(): BelongsTo
    {
        return $this->belongsTo(Ride::class);
    }
}
