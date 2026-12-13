<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Ride;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BookingController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'ride_id' => ['required', 'integer', 'exists:rides,id'],
            'pickup_stop_id' => ['nullable', 'integer', 'exists:ride_stops,id'],
            'drop_stop_id' => ['nullable', 'integer', 'exists:ride_stops,id'],
            'passenger_name' => ['nullable', 'string', 'max:120'],
            'passenger_email' => ['nullable', 'string', 'email', 'max:255'],
            'passenger_phone' => ['nullable', 'string', 'max:30'],
            'seats_requested' => ['required', 'integer', 'min:1', 'max:8'],
            'pickup_note' => ['nullable', 'string', 'max:500'],
        ]);

        $result = DB::transaction(function () use ($validated, $user): array {
            Ride::syncCompletedRides();
            $ride = Ride::query()->lockForUpdate()->findOrFail($validated['ride_id']);

            if ($ride->driver_id === $user->id) {
                return [
                    'error' => 'You cannot book seats on your own published ride.',
                    'status' => 422,
                ];
            }

            if (! in_array($ride->status, [Ride::STATUS_SCHEDULED, Ride::STATUS_ONGOING, Ride::STATUS_DELAYED], true)) {
                return [
                    'error' => 'This ride is no longer accepting bookings.',
                    'status' => 422,
                ];
            }

            $alreadyBookedRide = Booking::query()
                ->where('ride_id', $ride->id)
                ->where('passenger_id', $user->id)
                ->whereIn('status', [Booking::STATUS_PENDING, Booking::STATUS_ACCEPTED])
                ->exists();

            if ($alreadyBookedRide) {
                return [
                    'error' => 'You have already sent a booking request for this ride.',
                    'status' => 422,
                ];
            }

            $journeyDate = $ride->journey_date->format('Y-m-d');
            $conflict = Ride::findBookingConflictForPassenger($user->id, $ride);

            if ($conflict !== null) {
                return [
                    'error' => $conflict['message'],
                    'status' => 422,
                ];
            }

            $seats = (int) $validated['seats_requested'];
            $p2p = app(\App\Services\PointToPointRideService::class);
            $stops = $ride->stops()->orderBy('stop_sequence')->get();

            $pickupStop = null;
            $dropStop = null;
            $segmentDistance = $ride->distance_km;
            $pricePerKm = $ride->price_per_km;

            if ($stops->count() >= 2) {
                $pickupStop = ! empty($validated['pickup_stop_id'])
                    ? $stops->firstWhere('id', (int) $validated['pickup_stop_id'])
                    : $stops->first();
                $dropStop = ! empty($validated['drop_stop_id'])
                    ? $stops->firstWhere('id', (int) $validated['drop_stop_id'])
                    : $stops->last();

                if (! $pickupStop || ! $dropStop || $dropStop->stop_sequence <= $pickupStop->stop_sequence) {
                    return [
                        'error' => 'Invalid pickup and drop stop sequence for this route.',
                        'status' => 422,
                    ];
                }

                if (! in_array($pickupStop->status, ['upcoming', 'arrived'], true)) {
                    return [
                        'error' => "Driver has already departed from {$pickupStop->name}.",
                        'status' => 422,
                    ];
                }

                if (! $p2p->reserveSeats($ride, $pickupStop, $dropStop, $seats)) {
                    $avail = $p2p->availableSeatsForJourney($ride, $pickupStop, $dropStop);
                    return [
                        'error' => "Only {$avail} seat(s) left for {$pickupStop->name} → {$dropStop->name}.",
                        'status' => 422,
                    ];
                }

                $pricing = $p2p->calculatePrice($ride, $pickupStop, $dropStop, $seats);
                $totalPrice = $pricing['total_amount'];
                $segmentDistance = $pricing['segment_distance'];
                $pricePerKm = $pricing['price_per_km'];
            } else {
                if ($ride->available_seats < $seats) {
                    return [
                        'error' => "Only {$ride->available_seats} seat(s) left for this ride.",
                        'status' => 422,
                    ];
                }

                $totalPrice = round($ride->price_per_seat * $seats, 2);
            }

            $booking = Booking::create([
                'ride_id' => $ride->id,
                'pickup_stop_id' => $pickupStop?->id,
                'drop_stop_id' => $dropStop?->id,
                'pickup_stop_name' => $pickupStop?->name ?? $ride->origin_city,
                'drop_stop_name' => $dropStop?->name ?? $ride->destination_city,
                'segment_distance' => $segmentDistance,
                'price_per_km' => $pricePerKm,
                'driver_id' => $ride->driver_id,
                'passenger_id' => $user->id,
                'passenger_name' => trim($validated['passenger_name'] ?? $user->name),
                'passenger_email' => strtolower(trim($validated['passenger_email'] ?? $user->email)),
                'passenger_phone' => $validated['passenger_phone'] ?? $user->phone,
                'seats_requested' => $seats,
                'total_price' => $totalPrice,
                'payment_status' => 'pending',
                'pickup_note' => $validated['pickup_note'] ?? null,
                'status' => Booking::STATUS_PENDING,
            ]);

            $booking->load('ride:id,origin_city,destination_city,journey_date,departure_time,price_per_seat');

            UserNotification::create([
                'user_id' => $ride->driver_id,
                'actor_id' => $user->id,
                'ride_id' => $ride->id,
                'booking_id' => $booking->id,
                'type' => UserNotification::TYPE_BOOKING_REQUESTED,
                'title' => 'New Booking Request',
                'message' => "{$booking->passenger_name} requested {$seats} seat(s) for {$ride->origin_city} → {$ride->destination_city} on {$journeyDate}.",
            ]);

            return [
                'booking' => $booking,
                'status' => 201,
            ];
        });

        if (isset($result['error'])) {
            return response()->json(['message' => $result['error']], $result['status']);
        }

        return response()->json([
            'message' => 'Booking request sent to driver.',
            'booking' => $result['booking'],
        ], 201);
    }

    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'status' => ['required', Rule::in([Booking::STATUS_ACCEPTED, Booking::STATUS_REJECTED])],
        ]);

        $result = DB::transaction(function () use ($id, $validated, $user): array {
            $booking = Booking::query()->lockForUpdate()->find($id);

            if (! $booking) {
                return ['error' => 'Booking request not found.', 'status' => 404];
            }

            if (! $user->isAdmin() && $booking->driver_id !== $user->id) {
                return ['error' => 'Only the driver of this ride can accept or reject booking requests.', 'status' => 403];
            }

            if ($booking->status !== Booking::STATUS_PENDING) {
                return ['error' => 'This booking request has already been processed.', 'status' => 422];
            }

            $ride = Ride::query()->lockForUpdate()->findOrFail($booking->ride_id);

            if ($validated['status'] === Booking::STATUS_ACCEPTED) {
                if (! ($booking->pickup_stop_id && $booking->drop_stop_id)) {
                    if ($ride->available_seats < $booking->seats_requested) {
                        return [
                            'error' => "Cannot accept: only {$ride->available_seats} seat(s) remaining.",
                            'status' => 422,
                        ];
                    }

                    $ride->decrement('available_seats', $booking->seats_requested);
                }
            } else {
                app(\App\Services\PointToPointRideService::class)->restoreSeats($booking);
            }

            $booking->update(['status' => $validated['status']]);
            $booking->load('ride:id,origin_city,destination_city,journey_date,departure_time,price_per_seat,available_seats');

            if ($booking->passenger_id) {
                $isAccepted = $validated['status'] === Booking::STATUS_ACCEPTED;
                $dateStr = $ride->journey_date->format('Y-m-d');
                UserNotification::create([
                    'user_id' => $booking->passenger_id,
                    'actor_id' => $user->id,
                    'ride_id' => $ride->id,
                    'booking_id' => $booking->id,
                    'type' => $isAccepted
                        ? UserNotification::TYPE_BOOKING_ACCEPTED
                        : UserNotification::TYPE_BOOKING_REJECTED,
                    'title' => $isAccepted ? 'Booking Accepted' : 'Booking Rejected',
                    'message' => $isAccepted
                        ? "Your booking ({$booking->seats_requested} seat(s)) for {$ride->origin_city} → {$ride->destination_city} on {$dateStr} was accepted."
                        : "Your booking request for {$ride->origin_city} → {$ride->destination_city} on {$dateStr} was rejected by the driver.",
                ]);
            }

            return [
                'booking' => $booking,
                'ride' => $ride->fresh(),
                'status' => 200,
            ];
        });

        if (isset($result['error'])) {
            return response()->json(['message' => $result['error']], $result['status']);
        }

        return response()->json([
            'message' => "Booking request {$validated['status']}.",
            'booking' => $result['booking'],
            'ride' => $result['ride'],
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $reason = trim((string) $validated['reason']);
        $note = isset($validated['note']) ? trim((string) $validated['note']) : '';

        if (strtolower($reason) === 'other' && $note === '') {
            return response()->json([
                'message' => 'Please write a reason when selecting Other.',
                'errors' => ['note' => ['Please write a reason when selecting Other.']],
            ], 422);
        }

        $result = DB::transaction(function () use ($id, $user, $reason, $note): array {
            $booking = Booking::query()->lockForUpdate()->find($id);

            if (! $booking) {
                return ['error' => 'Booking not found.', 'status' => 404];
            }

            if ($booking->passenger_id !== $user->id) {
                return ['error' => 'You can only cancel your own bookings.', 'status' => 403];
            }

            if (! in_array($booking->status, [Booking::STATUS_PENDING, Booking::STATUS_ACCEPTED], true)) {
                return ['error' => 'Only pending or accepted bookings can be cancelled.', 'status' => 422];
            }

            $ride = Ride::query()->lockForUpdate()->findOrFail($booking->ride_id);
            $wasAccepted = $booking->status === Booking::STATUS_ACCEPTED;

            if ($booking->pickup_stop_id && $booking->drop_stop_id) {
                app(\App\Services\PointToPointRideService::class)->restoreSeats($booking);
            } elseif ($wasAccepted) {
                $ride->increment('available_seats', $booking->seats_requested);
            }

            $booking->update([
                'status' => Booking::STATUS_CANCELLED,
                'cancelled_by' => 'passenger',
                'cancellation_reason' => $reason,
                'cancellation_note' => $note !== '' ? $note : null,
                'cancelled_at' => now(),
            ]);

            $dateStr = $ride->journey_date->format('Y-m-d');
            $acceptedLabel = $wasAccepted ? 'accepted ' : '';
            $reasonDetail = $reason . ($note !== '' ? " ({$note})" : '');

            UserNotification::create([
                'user_id' => $ride->driver_id,
                'actor_id' => $user->id,
                'ride_id' => $ride->id,
                'booking_id' => $booking->id,
                'type' => UserNotification::TYPE_BOOKING_CANCELLED_BY_PASSENGER,
                'title' => 'Booking Cancelled by Passenger',
                'message' => "{$booking->passenger_name} cancelled their {$acceptedLabel}booking ({$booking->seats_requested} seat(s)) for {$ride->origin_city} → {$ride->destination_city} on {$dateStr}. Reason: {$reasonDetail}.",
            ]);

            UserNotification::create([
                'user_id' => $user->id,
                'actor_id' => $user->id,
                'ride_id' => $ride->id,
                'booking_id' => $booking->id,
                'type' => UserNotification::TYPE_BOOKING_CANCELLED_SELF,
                'title' => 'Booking Cancelled',
                'message' => "You cancelled your {$acceptedLabel}booking ({$booking->seats_requested} seat(s)) for {$ride->origin_city} → {$ride->destination_city} on {$dateStr}. Reason: {$reasonDetail}.",
            ]);

            $booking->load('ride:id,origin_city,destination_city,journey_date,departure_time,price_per_seat,available_seats,status');

            return [
                'booking' => $booking,
                'ride' => $ride->fresh(['stops', 'segments']),
                'status' => 200,
            ];
        });

        if (isset($result['error'])) {
            return response()->json(['message' => $result['error']], $result['status']);
        }

        return response()->json([
            'message' => 'Booking cancelled successfully.',
            'booking' => $result['booking'],
            'ride' => $result['ride'],
        ]);
    }

    public function bookOnRide(Request $request, int $id): JsonResponse
    {
        $request->merge(['ride_id' => $id]);

        return $this->store($request);
    }

    public function passengerBookings(Request $request): JsonResponse
    {
        $bookings = Booking::query()
            ->where('passenger_id', $request->user()->id)
            ->with([
                'ride.vehicle',
                'ride.stops',
                'driver:id,name,phone,avatar_url',
                'pickupStop',
                'dropStop',
            ])
            ->latest()
            ->get();

        return response()->json(['bookings' => $bookings]);
    }

    public function driverCancelRequest(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $booking = Booking::with('ride:id,origin_city,destination_city,journey_date,departure_time,driving_driver_name')->find($id);

        if (! $booking) {
            return response()->json(['message' => 'Booking not found.'], 404);
        }

        if ($booking->driver_id !== $user->id && ! $user->isAdmin()) {
            return response()->json(['message' => 'Only the driver of this ride can request passenger cancellation.'], 403);
        }

        if ($booking->status !== Booking::STATUS_ACCEPTED) {
            return response()->json(['message' => 'Only accepted passenger bookings can be requested for cancellation.'], 422);
        }

        if ($booking->cancellation_status === Booking::CANCELLATION_PENDING_ADMIN) {
            return response()->json(['message' => 'A cancellation request for this passenger is already pending admin approval.'], 422);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $reason = trim((string) $validated['reason']);
        $note = isset($validated['note']) ? trim((string) $validated['note']) : '';

        if (strtolower($reason) === 'other' && $note === '') {
            return response()->json([
                'message' => 'Please write a cancellation reason when selecting Other.',
                'errors' => ['note' => ['Please write a cancellation reason when selecting Other.']],
            ], 422);
        }

        $booking->update([
            'cancellation_status' => Booking::CANCELLATION_PENDING_ADMIN,
            'cancellation_reason' => $reason,
            'cancellation_note' => $note !== '' ? $note : null,
            'cancellation_requested_at' => now(),
            'cancellation_reviewed_at' => null,
            'cancellation_reviewed_by' => null,
            'admin_cancellation_note' => null,
        ]);

        $ride = $booking->ride;
        $dateStr = $ride?->journey_date?->format('Y-m-d') ?? '';
        $routeLabel = $ride ? "{$ride->origin_city} → {$ride->destination_city}" : 'ride';
        $driverLabel = $ride?->driving_driver_name ?: $user->name;
        $reasonDetail = $reason . ($note !== '' ? " ({$note})" : '');

        $admins = User::query()->where('role', User::ROLE_ADMIN)->get(['id']);
        foreach ($admins as $admin) {
            UserNotification::create([
                'user_id' => $admin->id,
                'actor_id' => $user->id,
                'ride_id' => $booking->ride_id,
                'booking_id' => $booking->id,
                'type' => UserNotification::TYPE_BOOKING_CANCEL_REQUESTED,
                'title' => 'Passenger Cancellation Approval Needed',
                'message' => "{$driverLabel} requested to cancel passenger {$booking->passenger_name} ({$booking->seats_requested} seat(s)) on {$routeLabel} ({$dateStr}). Reason: {$reasonDetail}.",
            ]);
        }

        UserNotification::create([
            'user_id' => $booking->driver_id,
            'actor_id' => $user->id,
            'ride_id' => $booking->ride_id,
            'booking_id' => $booking->id,
            'type' => UserNotification::TYPE_BOOKING_CANCEL_REQUEST_SUBMITTED,
            'title' => 'Passenger Cancellation Request Sent',
            'message' => "Your request to cancel {$booking->passenger_name} on {$routeLabel} ({$dateStr}) has been sent to Admin for approval.",
        ]);

        return response()->json([
            'message' => 'Passenger cancellation request sent to Admin for approval.',
            'booking' => $booking->fresh(),
        ]);
    }
}
