<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RentalNotification extends Model
{
    protected $fillable = [
        'user_id',
        'booking_id',
        'event_type',
        'title',
        'message',
        'channel',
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

    public function booking(): BelongsTo
    {
        return $this->belongsTo(RentalBooking::class, 'booking_id');
    }
}
