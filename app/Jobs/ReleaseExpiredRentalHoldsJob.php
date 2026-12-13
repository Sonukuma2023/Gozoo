<?php

namespace App\Jobs;

use App\Services\Rentals\RentalBookingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ReleaseExpiredRentalHoldsJob implements ShouldQueue
{
    use Queueable;

    public function handle(RentalBookingService $bookingService): void
    {
        $bookingService->releaseExpiredHolds();
    }
}
