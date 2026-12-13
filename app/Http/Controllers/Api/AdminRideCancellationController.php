<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ride;
use App\Models\UserNotification;
use App\Services\RideCancellationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminRideCancellationController extends Controller
{
    public function approve(Request $request, int $id): JsonResponse
    {
        $ride = Ride::with('driver:id,name')->find($id);

        if (! $ride) {
            return response()->json(['message' => 'Ride not found.'], 404);
        }

        if ($ride->status === 'cancelled') {
            return response()->json(['message' => 'This ride is already cancelled.'], 422);
        }

        $validated = $request->validate([
            'admin_note' => ['nullable', 'string', 'max:500'],
        ]);

        $reason = $ride->cancellation_reason ?: 'Approved by Admin';
        $result = RideCancellationService::cancelRide(
            $ride,
            $request->user(),
            $reason,
            $ride->cancellation_note,
            $validated['admin_note'] ?? null
        );

        return response()->json([
            'message' => 'Ride cancellation approved. Ride cancelled and passengers notified.',
            'ride' => $result['ride'],
            'notified_passengers_count' => $result['notified_passengers_count'],
        ]);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $ride = Ride::find($id);

        if (! $ride) {
            return response()->json(['message' => 'Ride not found.'], 404);
        }

        if ($ride->cancellation_status !== Ride::CANCELLATION_PENDING_ADMIN) {
            return response()->json(['message' => 'This ride does not have a pending cancellation request.'], 422);
        }

        $validated = $request->validate([
            'admin_note' => ['nullable', 'string', 'max:500'],
        ]);

        $adminNote = ! empty($validated['admin_note']) ? trim($validated['admin_note']) : null;

        $ride->update([
            'cancellation_status' => Ride::CANCELLATION_REJECTED,
            'cancellation_reviewed_at' => now(),
            'cancellation_reviewed_by' => $request->user()->id,
            'admin_cancellation_note' => $adminNote,
        ]);

        $dateStr = $ride->journey_date->format('Y-m-d');
        $noteSuffix = $adminNote ? " Note: {$adminNote}" : '';

        UserNotification::create([
            'user_id' => $ride->driver_id,
            'actor_id' => $request->user()->id,
            'ride_id' => $ride->id,
            'type' => UserNotification::TYPE_RIDE_CANCEL_REJECTED,
            'title' => 'Ride Cancellation Request Rejected',
            'message' => "Admin rejected your cancellation request for {$ride->origin_city} → {$ride->destination_city} on {$dateStr}. The ride remains scheduled.{$noteSuffix}",
        ]);

        return response()->json([
            'message' => 'Ride cancellation request rejected. Driver has been notified.',
            'ride' => $ride->fresh(),
        ]);
    }
}
