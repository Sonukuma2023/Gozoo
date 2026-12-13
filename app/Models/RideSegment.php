<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RideSegment extends Model
{
    protected $fillable = [
        'ride_id',
        'from_stop_id',
        'to_stop_id',
        'distance',
        'total_seats',
        'available_seats',
    ];

    protected function casts(): array
    {
        return [
            'distance' => 'float',
            'total_seats' => 'integer',
            'available_seats' => 'integer',
        ];
    }

    public function ride(): BelongsTo
    {
        return $this->belongsTo(Ride::class);
    }

    public function fromStop(): BelongsTo
    {
        return $this->belongsTo(RideStop::class, 'from_stop_id');
    }

    public function toStop(): BelongsTo
    {
        return $this->belongsTo(RideStop::class, 'to_stop_id');
    }
}
