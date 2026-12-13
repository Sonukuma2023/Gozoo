<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Booking extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';

    public const CANCELLATION_PENDING_ADMIN = 'pending_admin';
    public const CANCELLATION_APPROVED = 'approved';
    public const CANCELLATION_REJECTED = 'rejected';

    protected $fillable = [
        'ride_id',
        'pickup_stop_id',
        'drop_stop_id',
        'pickup_stop_name',
        'drop_stop_name',
        'segment_distance',
        'price_per_km',
        'driver_id',
        'passenger_id',
        'passenger_name',
        'passenger_email',
        'passenger_phone',
        'seats_requested',
        'total_price',
        'payment_status',
        'pickup_note',
        'status',
        'cancelled_by',
        'cancellation_status',
        'cancellation_reason',
        'cancellation_note',
        'cancellation_requested_at',
        'cancellation_reviewed_at',
        'cancellation_reviewed_by',
        'admin_cancellation_note',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'seats_requested' => 'integer',
            'segment_distance' => 'float',
            'price_per_km' => 'float',
            'total_price' => 'float',
            'cancellation_requested_at' => 'datetime',
            'cancellation_reviewed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function ride(): BelongsTo
    {
        return $this->belongsTo(Ride::class);
    }

    public function pickupStop(): BelongsTo
    {
        return $this->belongsTo(RideStop::class, 'pickup_stop_id');
    }

    public function dropStop(): BelongsTo
    {
        return $this->belongsTo(RideStop::class, 'drop_stop_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function passenger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'passenger_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }
}
