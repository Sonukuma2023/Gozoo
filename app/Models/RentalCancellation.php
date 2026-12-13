<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RentalCancellation extends Model
{
    protected $fillable = [
        'booking_id',
        'cancelled_by',
        'cancelled_by_role',
        'reason',
        'refund_amount',
    ];

    protected function casts(): array
    {
        return [
            'refund_amount' => 'float',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(RentalBooking::class, 'booking_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}
