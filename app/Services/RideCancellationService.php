<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Ride;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Facades\DB;

class RideCancellationService
{
    /**
     * Cancel a scheduled ride, cancel its active bookings, and notify passengers and driver.
     *
     * @return array{ride: Ride, notified_passengers_count: int}
     */
    public static function cancelRide(
        Ride $ride,
        User $actor,
        string $reason,
        ?string $note = null,
        ?string $adminNote = null
    ): array {
        return DB::transaction(function () use ($ride, $actor, $reason, $note, $adminNote): array {
            $lockedRide = Ride::query()->with('driver:id,name')->lockForUpdate()->findOrFail($ride->id);

            $lockedRide->update([
                'status' => 'cancelled',
                'cancellation_status' => Ride::CANCELLATION_APPROVED,
                'cancellation_reason' => trim($reason),
                'cancellation_note' => $note !== null && trim($note) !== '' ? trim($note) : $lockedRide->cancellation_note,
                'cancellation_requested_at' => $lockedRide->cancellation_requested_at ?? now(),
                'cancellation_reviewed_at' => now(),
                'cancellation_reviewed_by' => $actor->id,
                'admin_cancellation_note' => $adminNote !== null && trim($adminNote) !== '' ? trim($adminNote) : null,
            ]);

            $activeBookings = Booking::query()
                ->where('ride_id', $lockedRide->id)
                ->whereIn('status', [Booking::STATUS_PENDING, Booking::STATUS_ACCEPTED])
                ->lockForUpdate()
                ->get();

            $dateStr = $lockedRide->journey_date->format('Y-m-d');
            $driverLabel = $lockedRide->driving_driver_name ?: ($lockedRide->driver?->name ?? 'Driver');
            $reasonDetail = trim($reason) . ($lockedRide->cancellation_note ? " ({$lockedRide->cancellation_note})" : '');
            $notifiedCount = 0;

            foreach ($activeBookings as $booking) {
                $booking->update([
                    'status' => Booking::STATUS_CANCELLED,
                    'cancelled_by' => $actor->isAdmin() && $actor->id !== $lockedRide->driver_id ? 'admin' : 'driver',
                    'cancellation_reason' => trim($reason),
                    'cancellation_note' => $lockedRide->cancellation_note,
                    'cancelled_at' => now(),
                ]);

                if ($booking->passenger_id) {
                    $notifiedCount++;
                    UserNotification::create([
                        'user_id' => $booking->passenger_id,
                        'actor_id' => $actor->id,
                        'ride_id' => $lockedRide->id,
                        'booking_id' => $booking->id,
                        'type' => UserNotification::TYPE_RIDE_CANCELLED_BY_DRIVER,
                        'title' => 'Ride Cancelled',
                        'message' => "{$driverLabel} cancelled the ride {$lockedRide->origin_city} → {$lockedRide->destination_city} on {$dateStr} at {$lockedRide->departure_time}. Reason: {$reasonDetail}.",
                    ]);
                }
            }

            $driverMessage = $actor->isAdmin() && $actor->id !== $lockedRide->driver_id
                ? "Admin approved cancellation for {$lockedRide->origin_city} → {$lockedRide->destination_city} on {$dateStr}. Reason: {$reasonDetail}. {$notifiedCount} passenger(s) notified."
                : "Ride {$lockedRide->origin_city} → {$lockedRide->destination_city} on {$dateStr} was cancelled. {$notifiedCount} passenger(s) notified.";

            UserNotification::create([
                'user_id' => $lockedRide->driver_id,
                'actor_id' => $actor->id,
                'ride_id' => $lockedRide->id,
                'type' => UserNotification::TYPE_RIDE_CANCELLED_SELF,
                'title' => 'Ride Cancellation Approved',
                'message' => $driverMessage,
            ]);

            return [
                'ride' => $lockedRide->fresh(),
                'notified_passengers_count' => $notifiedCount,
            ];
        });
    }
}
