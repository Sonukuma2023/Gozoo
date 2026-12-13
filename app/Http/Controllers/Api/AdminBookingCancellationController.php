<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Ride;
use App\Models\UserNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminBookingCancellationController extends Controller
{
    public function approve(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'admin_note' => ['nullable', 'string', 'max:500'],
        ]);

        $admin = $request->user();
        $adminNote = ! empty($validated['admin_note']) ? trim((string) $validated['admin_note']) : null;

        $result = DB::transaction(function () use ($id, $admin, $adminNote): array {
            $booking = Booking::query()->lockForUpdate()->find($id);

            if (! $booking) {
                return ['error' => 'Booking not found.', 'status' => 404];
            }

            if ($booking->status !== Booking::STATUS_ACCEPTED) {
                return ['error' => 'Only accepted bookings can be cancelled via approval.', 'status' => 422];
            }

            $ride = Ride::query()->with('driver:id,name')->lockForUpdate()->findOrFail($booking->ride_id);

            $ride->increment('available_seats', $booking->seats_requested);

            $reason = $booking->cancellation_reason ?: 'Approved by Admin';
            $booking->update([
                'status' => Booking::STATUS_CANCELLED,
                'cancelled_by' => 'driver',
                'cancellation_status' => Booking::CANCELLATION_APPROVED,
                'cancellation_reason' => $reason,
                'cancellation_reviewed_at' => now(),
                'cancellation_reviewed_by' => $admin->id,
                'admin_cancellation_note' => $adminNote,
                'cancelled_at' => now(),
            ]);

            $dateStr = $ride->journey_date->format('Y-m-d');
            $driverLabel = $ride->driving_driver_name ?: ($ride->driver?->name ?? 'Driver');
            $reasonDetail = $reason . ($booking->cancellation_note ? " ({$booking->cancellation_note})" : '');

            if ($booking->passenger_id) {
                UserNotification::create([
                    'user_id' => $booking->passenger_id,
                    'actor_id' => $admin->id,
                    'ride_id' => $ride->id,
                    'booking_id' => $booking->id,
                    'type' => UserNotification::TYPE_BOOKING_CANCELLED_BY_DRIVER,
                    'title' => 'Booking Cancelled by Driver',
                    'message' => "{$driverLabel} cancelled your accepted booking ({$booking->seats_requested} seat(s)) for {$ride->origin_city} → {$ride->destination_city} on {$dateStr} (Admin approved). Reason: {$reasonDetail}.",
                ]);
            }

            UserNotification::create([
                'user_id' => $booking->driver_id,
                'actor_id' => $admin->id,
                'ride_id' => $ride->id,
                'booking_id' => $booking->id,
                'type' => UserNotification::TYPE_BOOKING_CANCELLED_SELF,
                'title' => 'Passenger Cancellation Approved',
                'message' => "Admin approved your request to cancel {$booking->passenger_name}'s booking on {$ride->origin_city} → {$ride->destination_city} ({$dateStr}). {$booking->seats_requested} seat(s) restored.",
            ]);

            return [
                'booking' => $booking->fresh(),
                'ride' => $ride->fresh(),
                'status' => 200,
            ];
        });

        if (isset($result['error'])) {
            return response()->json(['message' => $result['error']], $result['status']);
        }

        return response()->json([
            'message' => 'Passenger booking cancellation approved. Seat(s) restored and passenger notified.',
            'booking' => $result['booking'],
            'ride' => $result['ride'],
        ]);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $booking = Booking::with('ride:id,origin_city,destination_city,journey_date')->find($id);

        if (! $booking) {
            return response()->json(['message' => 'Booking not found.'], 404);
        }

        if ($booking->cancellation_status !== Booking::CANCELLATION_PENDING_ADMIN) {
            return response()->json(['message' => 'This booking does not have a pending cancellation request.'], 422);
        }

        $validated = $request->validate([
            'admin_note' => ['nullable', 'string', 'max:500'],
        ]);

        $adminNote = ! empty($validated['admin_note']) ? trim((string) $validated['admin_note']) : null;

        $booking->update([
            'cancellation_status' => Booking::CANCELLATION_REJECTED,
            'cancellation_reviewed_at' => now(),
            'cancellation_reviewed_by' => $request->user()->id,
            'admin_cancellation_note' => $adminNote,
        ]);

        $dateStr = $booking->ride?->journey_date?->format('Y-m-d') ?? '';
        $routeLabel = $booking->ride ? "{$booking->ride->origin_city} → {$booking->ride->destination_city}" : 'ride';
        $noteSuffix = $adminNote ? " Note: {$adminNote}" : '';

        UserNotification::create([
            'user_id' => $booking->driver_id,
            'actor_id' => $request->user()->id,
            'ride_id' => $booking->ride_id,
            'booking_id' => $booking->id,
            'type' => UserNotification::TYPE_BOOKING_CANCEL_REJECTED,
            'title' => 'Passenger Cancellation Request Rejected',
            'message' => "Admin rejected your request to cancel {$booking->passenger_name}'s booking for {$routeLabel} ({$dateStr}). The booking remains accepted.{$noteSuffix}",
        ]);

        return response()->json([
            'message' => 'Passenger cancellation request rejected. Driver has been notified.',
            'booking' => $booking->fresh(),
        ]);
    }
}
