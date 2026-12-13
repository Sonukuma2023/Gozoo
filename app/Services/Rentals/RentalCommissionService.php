<?php

namespace App\Services\Rentals;

use App\Models\RentalBooking;
use App\Models\RentalCommission;

class RentalCommissionService
{
    public function recordForBooking(RentalBooking $booking, string $settlementStatus = 'pending'): RentalCommission
    {
        return RentalCommission::query()->updateOrCreate(
            ['booking_id' => $booking->id],
            [
                'owner_id' => $booking->owner_id,
                'rental_amount' => $booking->rental_amount,
                'commission_percent' => $booking->commission_percent_snapshot,
                'commission_amount' => $booking->commission_amount,
                'platform_fee' => $booking->platform_fee,
                'owner_net_earning' => $booking->owner_earning_amount,
                'settlement_status' => $settlementStatus,
            ]
        );
    }
}
