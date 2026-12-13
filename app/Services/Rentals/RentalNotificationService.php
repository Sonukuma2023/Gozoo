<?php

namespace App\Services\Rentals;

use App\Models\RentalNotification;
use App\Models\UserNotification;

class RentalNotificationService
{
    public function notify(
        int $userId,
        string $eventType,
        string $title,
        string $message,
        ?int $bookingId = null,
        ?int $actorId = null
    ): RentalNotification {
        $rentalNotification = RentalNotification::create([
            'user_id' => $userId,
            'booking_id' => $bookingId,
            'event_type' => $eventType,
            'title' => $title,
            'message' => $message,
            'channel' => 'database',
        ]);

        // Also mirror into existing GOZOO navbar notification bell
        UserNotification::create([
            'user_id' => $userId,
            'actor_id' => $actorId,
            'type' => 'rental_'.$eventType,
            'title' => $title,
            'message' => $message,
        ]);

        return $rentalNotification;
    }
}
