<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RentalDeposit extends Model
{
    protected $fillable = [
        'booking_id',
        'amount',
        'payment_status',
        'refund_amount',
        'deduction_amount',
        'deduction_reason',
        'refund_reference',
        'refunded_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'refund_amount' => 'float',
            'deduction_amount' => 'float',
            'refunded_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(RentalBooking::class, 'booking_id');
    }
}
