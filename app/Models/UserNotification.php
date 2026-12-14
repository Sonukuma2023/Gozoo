<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserNotification extends Model
{
    public const TYPE_RIDE_CANCELLED_BY_DRIVER = 'ride_cancelled_by_driver';
    public const TYPE_RIDE_CANCELLED_SELF = 'ride_cancelled_self';
    public const TYPE_RIDE_CANCEL_REQUESTED = 'ride_cancel_requested';
    public const TYPE_RIDE_CANCEL_REQUEST_SUBMITTED = 'ride_cancel_request_submitted';
    public const TYPE_RIDE_CANCEL_REJECTED = 'ride_cancel_rejected';
    public const TYPE_BOOKING_CANCELLED_BY_PASSENGER = 'booking_cancelled_by_passenger';
    public const TYPE_BOOKING_CANCELLED_BY_DRIVER = 'booking_cancelled_by_driver';
    public const TYPE_BOOKING_CANCEL_REQUESTED = 'booking_cancel_requested';
    public const TYPE_BOOKING_CANCEL_REQUEST_SUBMITTED = 'booking_cancel_request_submitted';
    public const TYPE_BOOKING_CANCEL_REJECTED = 'booking_cancel_rejected';
    public const TYPE_BOOKING_CANCELLED_SELF = 'booking_cancelled_self';
    public const TYPE_BOOKING_REQUESTED = 'booking_requested';
    public const TYPE_BOOKING_ACCEPTED = 'booking_accepted';
    public const TYPE_BOOKING_REJECTED = 'booking_rejected';
    public const TYPE_RIDE_UPDATED = 'ride_updated';
    public const TYPE_DIESEL_DRIVER_WELCOME = 'diesel_driver_welcome';
    public const TYPE_DIESEL_DRIVER_ASSIGNED = 'diesel_driver_assigned';

    protected $fillable = [
        'user_id',
        'actor_id',
        'ride_id',
        'booking_id',
        'type',
        'title',
        'message',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function ride(): BelongsTo
    {
        return $this->belongsTo(Ride::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
