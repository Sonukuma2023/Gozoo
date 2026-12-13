<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\DriverProfile;
use App\Models\RecentSearch;
use App\Models\Ride;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\Vehicle;
use App\Services\RideCancellationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RideController extends Controller
{
    private const NEARBY_RADIUS_KM = 15.0;

    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'origin' => ['required', 'string', 'min:1', 'max:120'],
            'destination' => ['required', 'string', 'min:1', 'max:120'],
            'origin_address' => ['nullable', 'string', 'max:255'],
            'destination_address' => ['nullable', 'string', 'max:255'],
            'origin_place_id' => ['nullable', 'string', 'max:255'],
            'destination_place_id' => ['nullable', 'string', 'max:255'],
            'origin_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'origin_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'destination_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'destination_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'date' => ['nullable', 'date', 'after_or_equal:today'],
            'passengers' => ['nullable', 'integer', 'min:1', 'max:8'],
            'vehicle_type' => ['nullable', 'string', Rule::in([...Vehicle::TYPES, ...array_keys(Vehicle::LEGACY_TYPE_ALIASES)])],
            'visitor_id' => ['nullable', 'string', 'max:64'],
            'save_history' => ['nullable', 'boolean'],
        ]);

        $origin = trim((string) $validated['origin']);
        $destination = trim((string) $validated['destination']);
        $originAddress = isset($validated['origin_address']) ? trim((string) $validated['origin_address']) : null;
        $destinationAddress = isset($validated['destination_address']) ? trim((string) $validated['destination_address']) : null;
        $originPlaceId = isset($validated['origin_place_id']) ? trim((string) $validated['origin_place_id']) : null;
        $destinationPlaceId = isset($validated['destination_place_id']) ? trim((string) $validated['destination_place_id']) : null;
        $originLat = isset($validated['origin_lat']) ? (float) $validated['origin_lat'] : null;
        $originLng = isset($validated['origin_lng']) ? (float) $validated['origin_lng'] : null;
        $destLat = isset($validated['destination_lat']) ? (float) $validated['destination_lat'] : null;
        $destLng = isset($validated['destination_lng']) ? (float) $validated['destination_lng'] : null;
        $date = $validated['date'] ?? null;
        $passengers = (int) ($validated['passengers'] ?? 1);
        $vehicleType = ! empty($validated['vehicle_type'])
            ? Vehicle::normalizeType($validated['vehicle_type'])
            : null;
        $visitorId = trim((string) ($validated['visitor_id'] ?? ''));
        $saveHistory = (bool) ($validated['save_history'] ?? false);
        $user = $request->user('sanctum');

        Ride::syncCompletedRides();

        $query = Ride::query()
            ->with([
                'driver:id,name,avatar_url,destination_city,pickup_point',
                'driver.driverProfile:user_id,rating_avg,total_trips,license_verified',
                'rideDriver:id,name,phone,license_number,is_active',
                'vehicle:id,vehicle_type,make,model,custom_make,custom_model,year,color,fuel_type,plate_number,seats,total_seats,available_passenger_seats,bike_type,engine_capacity,body_type,number_of_wheels,axle_count,gross_vehicle_weight,load_capacity,vehicle_image',
                'stops',
                'segments.fromStop',
                'segments.toStop',
            ])
            ->whereIn('status', [Ride::STATUS_SCHEDULED, Ride::STATUS_ONGOING, Ride::STATUS_DELAYED]);

        $query->where(function ($q) use ($origin, $originPlaceId, $originLat, $originLng) {
            $q->where('origin_city', 'like', "%{$origin}%")
                ->orWhere('origin_address', 'like', "%{$origin}%")
                ->orWhere('pickup_point', 'like', "%{$origin}%")
                ->orWhereHas('stops', fn ($sq) => $sq->whereIn('status', ['upcoming', 'arrived'])->where(function ($sub) use ($origin) {
                    $sub->where('name', 'like', "%{$origin}%")->orWhere('address', 'like', "%{$origin}%");
                }))
                ->orWhereHas('driver', fn ($dq) => $dq->where('pickup_point', 'like', "%{$origin}%"));

            if ($originPlaceId) {
                $q->orWhere('origin_place_id', $originPlaceId);
            }

            if ($originLat !== null && $originLng !== null) {
                $q->orWhere(function ($cq) use ($originLat, $originLng) {
                    $cq->whereNotNull('origin_lat')
                        ->whereNotNull('origin_lng')
                        ->whereBetween('origin_lat', [$originLat - 0.2, $originLat + 0.2])
                        ->whereBetween('origin_lng', [$originLng - 0.2, $originLng + 0.2]);
                });
            }
        });

        $query->where(function ($q) use ($destination, $destinationPlaceId, $destLat, $destLng) {
            $q->where('destination_city', 'like', "%{$destination}%")
                ->orWhere('destination_address', 'like', "%{$destination}%")
                ->orWhere('dropoff_point', 'like', "%{$destination}%")
                ->orWhere('pickup_point', 'like', "%{$destination}%")
                ->orWhereHas('stops', fn ($sq) => $sq->where('status', '!=', 'skipped')->where(function ($sub) use ($destination) {
                    $sub->where('name', 'like', "%{$destination}%")->orWhere('address', 'like', "%{$destination}%");
                }))
                ->orWhereHas('driver', function ($dq) use ($destination) {
                    $dq->where('destination_city', 'like', "%{$destination}%")
                        ->orWhere('pickup_point', 'like', "%{$destination}%");
                });

            if ($destinationPlaceId) {
                $q->orWhere('destination_place_id', $destinationPlaceId);
            }

            if ($destLat !== null && $destLng !== null) {
                $q->orWhere(function ($cq) use ($destLat, $destLng) {
                    $cq->whereNotNull('destination_lat')
                        ->whereNotNull('destination_lng')
                        ->whereBetween('destination_lat', [$destLat - 0.2, $destLat + 0.2])
                        ->whereBetween('destination_lng', [$destLng - 0.2, $destLng + 0.2]);
                });
            }
        });

        if ($vehicleType) {
            $query->whereHas('vehicle', function ($vehicleQuery) use ($vehicleType) {
                if ($vehicleType === 'bike') {
                    $vehicleQuery->whereIn('vehicle_type', ['bike', 'bicycle']);
                } else {
                    $vehicleQuery->where('vehicle_type', $vehicleType);
                }
            });
        }

        if ($date) {
            $query->whereDate('journey_date', $date);
        } else {
            $query->whereDate('journey_date', '>=', now()->toDateString());
        }

        $candidates = $query
            ->orderBy('journey_date')
            ->orderBy('departure_time')
            ->get();

        $p2p = app(\App\Services\PointToPointRideService::class);

        $rides = $candidates
            ->map(function (Ride $ride) use (
                $p2p,
                $passengers,
                $origin,
                $destination,
                $originPlaceId,
                $destinationPlaceId,
                $originLat,
                $originLng,
                $destLat,
                $destLng
            ): ?Ride {
                $stops = $ride->stops;
                if ($stops->count() >= 2) {
                    $pickupStop = $stops->first(function ($s) use ($origin, $originPlaceId, $originLat, $originLng) {
                        if (! in_array($s->status, ['upcoming', 'arrived'], true)) {
                            return false;
                        }
                        if ($originPlaceId && $s->place_id && $s->place_id === $originPlaceId) {
                            return true;
                        }
                        if (str_contains(mb_strtolower($s->name), mb_strtolower($origin)) || str_contains(mb_strtolower((string) $s->address), mb_strtolower($origin))) {
                            return true;
                        }
                        return $originLat !== null && $originLng !== null && $s->latitude !== null && $s->longitude !== null
                            && abs($s->latitude - $originLat) <= 0.2 && abs($s->longitude - $originLng) <= 0.2;
                    });

                    if (! $pickupStop) {
                        return null;
                    }

                    $dropStop = $stops->first(function ($s) use ($pickupStop, $destination, $destinationPlaceId, $destLat, $destLng) {
                        if ($s->stop_sequence <= $pickupStop->stop_sequence || $s->status === 'skipped') {
                            return false;
                        }
                        if ($destinationPlaceId && $s->place_id && $s->place_id === $destinationPlaceId) {
                            return true;
                        }
                        if (str_contains(mb_strtolower($s->name), mb_strtolower($destination)) || str_contains(mb_strtolower((string) $s->address), mb_strtolower($destination))) {
                            return true;
                        }
                        return $destLat !== null && $destLng !== null && $s->latitude !== null && $s->longitude !== null
                            && abs($s->latitude - $destLat) <= 0.2 && abs($s->longitude - $destLng) <= 0.2;
                    });

                    if (! $dropStop) {
                        return null;
                    }

                    $segSeats = $p2p->availableSeatsForJourney($ride, $pickupStop, $dropStop);
                    if ($segSeats < $passengers) {
                        return null;
                    }

                    $quote = $p2p->calculatePrice($ride, $pickupStop, $dropStop, $passengers);
                    $ride->setAttribute('matched_pickup_stop', $pickupStop);
                    $ride->setAttribute('matched_drop_stop', $dropStop);
                    $ride->setAttribute('segment_available_seats', $segSeats);
                    $ride->setAttribute('segment_quote', $quote);

                    return $ride;
                }

                if ($ride->available_seats < $passengers) {
                    return null;
                }

                return $this->matchesRouteStopsAndCoordinates(
                    $ride,
                    $origin,
                    $destination,
                    $originPlaceId,
                    $destinationPlaceId,
                    $originLat,
                    $originLng,
                    $destLat,
                    $destLng
                ) ? $ride : null;
            })
            ->filter()
            ->values();

        if ($saveHistory && ($visitorId !== '' || $user)) {
            $this->storeRecentSearch(
                $user?->id,
                $visitorId !== '' ? $visitorId : "user-{$user->id}",
                $origin,
                $destination,
                $originAddress,
                $destinationAddress,
                $originPlaceId,
                $destinationPlaceId,
                $originLat,
                $originLng,
                $destLat,
                $destLng,
                $date,
                $passengers,
                $vehicleType,
                $rides->count()
            );
        }

        return response()->json([
            'rides' => $rides,
            'total' => $rides->count(),
            'filters' => [
                'origin' => $origin,
                'destination' => $destination,
                'origin_place_id' => $originPlaceId,
                'destination_place_id' => $destinationPlaceId,
                'date' => $date,
                'passengers' => $passengers,
                'vehicle_type' => $vehicleType,
            ],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $authUser = $request->user('sanctum');

        $ride = Ride::query()
            ->with([
                'driver:id,name,phone,avatar_url,bio,destination_city,pickup_point',
                'driver.driverProfile:user_id,rating_avg,total_trips,license_verified,years_experience',
                'rideDriver:id,name,phone,license_number,is_active',
                'vehicle:id,vehicle_type,make,model,custom_make,custom_model,year,color,fuel_type,plate_number,seats,total_seats,available_passenger_seats,bike_type,engine_capacity,body_type,number_of_wheels,axle_count,gross_vehicle_weight,load_capacity,vehicle_image',
            ])
            ->find($id);

        if (! $ride) {
            return response()->json(['message' => 'Ride not found.'], 404);
        }

        $bookings = [];
        $myBooking = null;
        $sameDateBooking = null;
        $bookingConflictMessage = null;

        Ride::syncCompletedRides();
        $ride->refresh();

        if ($authUser) {
            if ($authUser->id === $ride->driver_id) {
                $bookings = $ride->bookings()->latest()->get();
            } else {
                $myBooking = Booking::query()
                    ->where('ride_id', $ride->id)
                    ->where('passenger_id', $authUser->id)
                    ->whereIn('status', [Booking::STATUS_PENDING, Booking::STATUS_ACCEPTED])
                    ->latest()
                    ->first()
                    ?? Booking::query()
                        ->where('ride_id', $ride->id)
                        ->where('passenger_id', $authUser->id)
                        ->latest()
                        ->first();

                $conflict = Ride::findBookingConflictForPassenger($authUser->id, $ride);
                $sameDateBooking = $conflict['booking'] ?? null;
                $bookingConflictMessage = $conflict['message'] ?? null;
            }
        }

        $ride->loadMissing(['stops', 'segments.fromStop', 'segments.toStop']);

        $latestLocation = null;
        if ($authUser && ($authUser->id === $ride->driver_id || ($myBooking && $myBooking->status === Booking::STATUS_ACCEPTED) || $authUser->isAdmin())) {
            $latestLocation = $ride->locationLogs()->first();
        }

        return response()->json([
            'ride' => $ride,
            'bookings' => $bookings,
            'my_booking' => $myBooking,
            'same_date_booking' => $sameDateBooking,
            'booking_conflict_message' => $bookingConflictMessage,
            'latest_location' => $latestLocation,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user->is_active) {
            return response()->json([
                'message' => 'Your driver account is inactive and cannot publish rides.',
            ], 403);
        }

        $userVehicles = $user->vehicles()->get();

        if ($userVehicles->isEmpty()) {
            return response()->json([
                'message' => 'Please add a vehicle before publishing a ride.',
            ], 422);
        }

        $validated = $this->validateRidePayload($request, false);

        $vehicle = isset($validated['vehicle_id'])
            ? $userVehicles->firstWhere('id', (int) $validated['vehicle_id'])
            : $userVehicles->first();

        if (! $vehicle) {
            return response()->json([
                'message' => 'Selected vehicle does not belong to your account.',
            ], 422);
        }

        $maxSeats = Vehicle::isCargoType($vehicle->vehicle_type)
            ? max(1, (int) $vehicle->seats)
            : max(1, (int) ($vehicle->available_passenger_seats ?? $vehicle->seats));

        if ((int) $validated['available_seats'] > $maxSeats) {
            return response()->json([
                'message' => "Available seats cannot exceed your vehicle capacity ({$maxSeats}).",
            ], 422);
        }

        $driverAssignment = $this->resolveAssignedDriver($user, $validated);
        if ($driverAssignment instanceof JsonResponse) {
            return $driverAssignment;
        }

        $originCity = trim($validated['origin_city']);
        $destinationCity = trim($validated['destination_city']);
        $pickupPoints = $this->normalizePickupPoints(
            $validated['pickup_points'] ?? null,
            $validated['pickup_point'] ?? null,
            $originCity,
            $destinationCity
        );
        $pickupPointText = count($pickupPoints) > 0 ? implode(', ', $pickupPoints) : null;

        DriverProfile::firstOrCreate(
            ['user_id' => $user->id],
            ['license_verified' => true, 'rating_avg' => 5.0, 'total_trips' => 0]
        );

        $user->update([
            'destination_city' => $destinationCity,
            'pickup_point' => $pickupPointText,
        ]);

        $timing = $this->resolveRouteTiming($validated, $vehicle);

        $ride = Ride::create([
            'driver_id' => $user->id,
            ...$driverAssignment,
            'vehicle_id' => $vehicle->id,
            'origin_city' => $originCity,
            'destination_city' => $destinationCity,
            'origin_address' => $validated['origin_address'] ?? null,
            'destination_address' => $validated['destination_address'] ?? null,
            'origin_place_id' => $validated['origin_place_id'] ?? null,
            'destination_place_id' => $validated['destination_place_id'] ?? null,
            'origin_lat' => $validated['origin_lat'] ?? null,
            'origin_lng' => $validated['origin_lng'] ?? null,
            'destination_lat' => $validated['destination_lat'] ?? null,
            'destination_lng' => $validated['destination_lng'] ?? null,
            'pickup_point' => $pickupPointText,
            'pickup_points' => $pickupPoints,
            'dropoff_point' => ! empty($validated['dropoff_point']) ? trim($validated['dropoff_point']) : null,
            'instructions' => ! empty($validated['instructions']) ? trim((string) $validated['instructions']) : null,
            'journey_date' => $validated['journey_date'],
            'departure_time' => $validated['departure_time'],
            'arrival_time' => $timing['arrival_time'],
            'duration_label' => $timing['duration_label'],
            'distance_km' => $timing['distance_km'],
            'available_seats' => (int) $validated['available_seats'],
            'total_seats' => (int) $validated['available_seats'],
            'price_per_seat' => (float) ($validated['price_per_seat'] ?? 0),
            'pricing_mode' => $validated['pricing_mode'] ?? 'per_seat',
            'price_per_km' => isset($validated['price_per_km']) ? (float) $validated['price_per_km'] : null,
            'status' => 'scheduled',
            'current_stop_sequence' => 0,
        ]);

        app(\App\Services\PointToPointRideService::class)->syncStopsAndSegments(
            $ride,
            $validated['stops'] ?? [],
            $vehicle->vehicle_type ?? 'car'
        );

        $ride->load([
            'driver:id,name,avatar_url,destination_city,pickup_point',
            'rideDriver:id,name,phone,license_number,is_active',
            'vehicle:id,vehicle_type,make,model,custom_make,custom_model,year,color,fuel_type,plate_number,seats,total_seats,available_passenger_seats,bike_type,engine_capacity,body_type,number_of_wheels,axle_count,gross_vehicle_weight,load_capacity,vehicle_image',
            'stops',
            'segments.fromStop',
            'segments.toStop',
        ]);

        return response()->json([
            'message' => 'Ride published! You are acting as the driver for this ride.',
            'ride' => $ride,
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $ride = Ride::find($id);

        if (! $ride) {
            return response()->json(['message' => 'Ride not found.'], 404);
        }

        if ($ride->driver_id !== $user->id && ! $user->isAdmin()) {
            return response()->json(['message' => 'Only the driver of this ride can edit it.'], 403);
        }

        if ($ride->status === 'cancelled') {
            return response()->json(['message' => 'Cancelled rides cannot be edited.'], 422);
        }

        $validated = $this->validateRidePayload($request, true);
        $owner = User::with('driverProfile', 'vehicles')->findOrFail($ride->driver_id);

        $vehicle = isset($validated['vehicle_id'])
            ? $owner->vehicles->firstWhere('id', (int) $validated['vehicle_id'])
            : $owner->vehicles->firstWhere('id', $ride->vehicle_id);

        if (! $vehicle) {
            return response()->json([
                'message' => 'Selected vehicle does not belong to your account.',
            ], 422);
        }

        $maxSeats = Vehicle::isCargoType($vehicle->vehicle_type)
            ? max(1, (int) $vehicle->seats)
            : max(1, (int) ($vehicle->available_passenger_seats ?? $vehicle->seats));

        if ((int) $validated['available_seats'] > $maxSeats) {
            return response()->json([
                'message' => "Available seats cannot exceed your vehicle capacity ({$maxSeats}).",
            ], 422);
        }

        $driverAssignment = $this->resolveAssignedDriver($owner, $validated);
        if ($driverAssignment instanceof JsonResponse) {
            return $driverAssignment;
        }

        $originCity = trim($validated['origin_city']);
        $destinationCity = trim($validated['destination_city']);
        $pickupPoints = $this->normalizePickupPoints(
            $validated['pickup_points'] ?? null,
            $validated['pickup_point'] ?? null,
            $originCity,
            $destinationCity
        );
        $pickupPointText = count($pickupPoints) > 0 ? implode(', ', $pickupPoints) : null;

        $timing = $this->resolveRouteTiming($validated, $vehicle, $ride);

        DB::transaction(function () use ($ride, $vehicle, $driverAssignment, $validated, $originCity, $destinationCity, $pickupPointText, $pickupPoints, $timing, $user): void {
            $ride->update([
                ...$driverAssignment,
                'vehicle_id' => $vehicle->id,
                'origin_city' => $originCity,
                'destination_city' => $destinationCity,
                'origin_address' => array_key_exists('origin_address', $validated) ? $validated['origin_address'] : $ride->origin_address,
                'destination_address' => array_key_exists('destination_address', $validated) ? $validated['destination_address'] : $ride->destination_address,
                'origin_place_id' => array_key_exists('origin_place_id', $validated) ? $validated['origin_place_id'] : $ride->origin_place_id,
                'destination_place_id' => array_key_exists('destination_place_id', $validated) ? $validated['destination_place_id'] : $ride->destination_place_id,
                'origin_lat' => array_key_exists('origin_lat', $validated) ? $validated['origin_lat'] : $ride->origin_lat,
                'origin_lng' => array_key_exists('origin_lng', $validated) ? $validated['origin_lng'] : $ride->origin_lng,
                'destination_lat' => array_key_exists('destination_lat', $validated) ? $validated['destination_lat'] : $ride->destination_lat,
                'destination_lng' => array_key_exists('destination_lng', $validated) ? $validated['destination_lng'] : $ride->destination_lng,
                'pickup_point' => $pickupPointText,
                'pickup_points' => $pickupPoints,
                'dropoff_point' => ! empty($validated['dropoff_point']) ? trim($validated['dropoff_point']) : null,
                'journey_date' => $validated['journey_date'],
                'departure_time' => $validated['departure_time'],
                'arrival_time' => $timing['arrival_time'],
                'duration_label' => $timing['duration_label'],
                'distance_km' => $timing['distance_km'],
                'available_seats' => (int) $validated['available_seats'],
                'price_per_seat' => (float) $validated['price_per_seat'],
            ]);

            $activeBookings = Booking::query()
                ->where('ride_id', $ride->id)
                ->whereIn('status', [Booking::STATUS_PENDING, Booking::STATUS_ACCEPTED])
                ->whereNotNull('passenger_id')
                ->get();

            $dateStr = $ride->journey_date->format('Y-m-d');
            $driverLabel = $ride->driving_driver_name ?: $user->name;

            foreach ($activeBookings as $booking) {
                UserNotification::create([
                    'user_id' => $booking->passenger_id,
                    'actor_id' => $user->id,
                    'ride_id' => $ride->id,
                    'booking_id' => $booking->id,
                    'type' => UserNotification::TYPE_RIDE_UPDATED,
                    'title' => 'Ride Details Updated',
                    'message' => "Ride {$ride->origin_city} → {$ride->destination_city} ({$dateStr} at {$ride->departure_time}) was updated. Driving: {$driverLabel}.",
                ]);
            }
        });

        $ride->load([
            'driver:id,name,avatar_url,destination_city,pickup_point',
            'rideDriver:id,name,phone,license_number,is_active',
            'vehicle:id,vehicle_type,make,model,custom_make,custom_model,year,color,fuel_type,plate_number,seats,total_seats,available_passenger_seats,bike_type,engine_capacity,body_type,number_of_wheels,axle_count,gross_vehicle_weight,load_capacity,vehicle_image',
        ]);

        return response()->json([
            'message' => 'Ride updated successfully.',
            'ride' => $ride,
        ]);
    }

    public function updateDriver(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $ride = Ride::find($id);

        if (! $ride) {
            return response()->json(['message' => 'Ride not found.'], 404);
        }

        if ($ride->driver_id !== $user->id && ! $user->isAdmin()) {
            return response()->json(['message' => 'Only the ride owner can assign who is driving.'], 403);
        }

        if ($ride->status === 'cancelled') {
            return response()->json(['message' => 'Cannot assign driver on a cancelled ride.'], 422);
        }

        $validated = $request->validate([
            'ride_driver_id' => ['nullable', 'integer', 'exists:ride_drivers,id'],
            'driving_driver_name' => ['nullable', 'string', 'max:120'],
            'driving_driver_phone' => ['nullable', 'string', 'max:30'],
            'driving_driver_license' => ['nullable', 'string', 'max:60'],
        ]);

        $owner = User::with('driverProfile')->findOrFail($ride->driver_id);
        $driverAssignment = $this->resolveAssignedDriver($owner, $validated);
        if ($driverAssignment instanceof JsonResponse) {
            return $driverAssignment;
        }

        $ride->update($driverAssignment);
        $ride->load([
            'driver:id,name,avatar_url,destination_city,pickup_point',
            'rideDriver:id,name,phone,license_number,is_active',
            'vehicle:id,vehicle_type,make,model,custom_make,custom_model,year,color,fuel_type,plate_number,seats,total_seats,available_passenger_seats,bike_type,engine_capacity,body_type,number_of_wheels,axle_count,gross_vehicle_weight,load_capacity,vehicle_image',
        ]);

        return response()->json([
            'message' => "Updated driver to {$ride->driving_driver_name}.",
            'ride' => $ride,
        ]);
    }

    public function requestCancel(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $ride = Ride::with('driver:id,name')->find($id);

        if (! $ride) {
            return response()->json(['message' => 'Ride not found.'], 404);
        }

        if ($ride->driver_id !== $user->id && ! $user->isAdmin()) {
            return response()->json(['message' => 'Only the driver of this ride can request cancellation.'], 403);
        }

        if ($ride->status === 'cancelled') {
            return response()->json(['message' => 'This ride is already cancelled.'], 422);
        }

        if ($ride->cancellation_status === Ride::CANCELLATION_PENDING_ADMIN) {
            return response()->json(['message' => 'A cancellation request for this ride is already pending admin approval.'], 422);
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

        $ride->update([
            'cancellation_status' => Ride::CANCELLATION_PENDING_ADMIN,
            'cancellation_reason' => $reason,
            'cancellation_note' => $note !== '' ? $note : null,
            'cancellation_requested_at' => now(),
            'cancellation_reviewed_at' => null,
            'cancellation_reviewed_by' => null,
            'admin_cancellation_note' => null,
        ]);

        $dateStr = $ride->journey_date->format('Y-m-d');
        $driverLabel = $ride->driving_driver_name ?: ($ride->driver?->name ?? $user->name);
        $reasonDetail = $reason . ($note !== '' ? " ({$note})" : '');

        $admins = User::query()->where('role', User::ROLE_ADMIN)->get(['id']);
        foreach ($admins as $admin) {
            UserNotification::create([
                'user_id' => $admin->id,
                'actor_id' => $user->id,
                'ride_id' => $ride->id,
                'type' => UserNotification::TYPE_RIDE_CANCEL_REQUESTED,
                'title' => 'Ride Cancellation Approval Needed',
                'message' => "{$driverLabel} requested to cancel ride {$ride->origin_city} → {$ride->destination_city} on {$dateStr}. Reason: {$reasonDetail}.",
            ]);
        }

        UserNotification::create([
            'user_id' => $ride->driver_id,
            'actor_id' => $user->id,
            'ride_id' => $ride->id,
            'type' => UserNotification::TYPE_RIDE_CANCEL_REQUEST_SUBMITTED,
            'title' => 'Cancellation Request Sent to Admin',
            'message' => "Your request to cancel {$ride->origin_city} → {$ride->destination_city} on {$dateStr} ({$reasonDetail}) has been sent to Admin for approval.",
        ]);

        return response()->json([
            'message' => 'Cancellation request sent to Admin for approval.',
            'ride' => $ride->fresh(),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $ride = Ride::with('driver:id,name')->find($id);

        if (! $ride) {
            return response()->json(['message' => 'Ride not found.'], 404);
        }

        if ($ride->driver_id !== $user->id && ! $user->isAdmin()) {
            return response()->json(['message' => 'Only the driver or admin can cancel this ride.'], 403);
        }

        if ($ride->status === 'cancelled') {
            return response()->json(['message' => 'This ride is already cancelled.'], 422);
        }

        if (! $user->isAdmin()) {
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

            $result = RideCancellationService::cancelRide($ride, $user, $reason, $note !== '' ? $note : null);

            return response()->json([
                'message' => 'Ride cancelled successfully. Affected passengers have been notified.',
                'ride' => $result['ride'],
                'notified_passengers_count' => $result['notified_passengers_count'],
            ]);
        }

        $reason = trim((string) $request->input('reason', 'Cancelled directly by Admin'));
        $note = $request->filled('note') ? trim((string) $request->input('note')) : null;
        $adminNote = $request->filled('admin_note') ? trim((string) $request->input('admin_note')) : null;

        $result = RideCancellationService::cancelRide($ride, $user, $reason, $note, $adminNote);

        return response()->json([
            'message' => 'Ride cancelled directly by Admin.',
            'ride' => $result['ride'],
            'notified_passengers_count' => $result['notified_passengers_count'],
        ]);
    }

    public function recentSearches(Request $request): JsonResponse
    {
        $visitorId = trim((string) $request->query('visitor_id', ''));
        $user = $request->user('sanctum');

        if ($visitorId === '' && ! $user) {
            return response()->json(['recent_searches' => []]);
        }

        $recent = RecentSearch::query()
            ->where(function ($query) use ($visitorId, $user) {
                if ($user) {
                    $query->where('user_id', $user->id);
                    if ($visitorId !== '') {
                        $query->orWhere('visitor_id', $visitorId);
                    }
                } else {
                    $query->where('visitor_id', $visitorId);
                }
            })
            ->orderByDesc('searched_at')
            ->limit(6)
            ->get();

        return response()->json([
            'recent_searches' => $recent,
        ]);
    }

    public function deleteRecentSearch(Request $request, int $id): JsonResponse
    {
        $visitorId = trim((string) $request->query('visitor_id', ''));
        $user = $request->user('sanctum');

        if ($visitorId !== '' || $user) {
            RecentSearch::where('id', $id)
                ->where(function ($query) use ($visitorId, $user) {
                    if ($user) {
                        $query->where('user_id', $user->id);
                        if ($visitorId !== '') {
                            $query->orWhere('visitor_id', $visitorId);
                        }
                    } else {
                        $query->where('visitor_id', $visitorId);
                    }
                })
                ->delete();
        }

        return response()->json(['message' => 'Removed from recent searches.']);
    }

    /**
     * Normalize pickup points from array or comma-separated string, preserving order.
     *
     * @param  array<int, string>|null  $pickupPoints
     * @return array<int, string>
     */
    private function normalizePickupPoints(
        ?array $pickupPoints,
        ?string $pickupPointText,
        string $originCity,
        string $destinationCity
    ): array {
        $rawItems = is_array($pickupPoints) && count($pickupPoints) > 0
            ? $pickupPoints
            : ($pickupPointText ? explode(',', $pickupPointText) : []);

        $normalized = [];
        $seen = [
            mb_strtolower($originCity) => true,
            mb_strtolower($destinationCity) => true,
        ];

        foreach ($rawItems as $item) {
            $clean = trim((string) $item);
            $key = mb_strtolower($clean);
            if ($clean === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $normalized[] = $clean;
        }

        return $normalized;
    }

    /**
     * Build ordered route stops: [origin, ...pickup_points, destination].
     *
     * @return array<int, string>
     */
    private function orderedStops(Ride $ride): array
    {
        $stops = [$ride->origin_city];

        $intermediates = is_array($ride->pickup_points) && count($ride->pickup_points) > 0
            ? $ride->pickup_points
            : ($ride->pickup_point ? array_map('trim', explode(',', $ride->pickup_point)) : []);

        foreach ($intermediates as $point) {
            $point = trim((string) $point);
            if ($point !== '') {
                $stops[] = $point;
            }
        }

        $stops[] = $ride->destination_city;

        return $stops;
    }

    private function locationMatches(string $candidate, string $query): bool
    {
        return str_contains(mb_strtolower($candidate), mb_strtolower($query));
    }

    private function haversineKm(?float $lat1, ?float $lng1, ?float $lat2, ?float $lng2): ?float
    {
        if ($lat1 === null || $lng1 === null || $lat2 === null || $lng2 === null) {
            return null;
        }

        $earthRadiusKm = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * (sin($dLng / 2) ** 2);

        return $earthRadiusKm * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    private function matchesRouteStopsAndCoordinates(
        Ride $ride,
        string $origin,
        string $destination,
        ?string $originPlaceId,
        ?string $destinationPlaceId,
        ?float $originLat,
        ?float $originLng,
        ?float $destLat,
        ?float $destLng
    ): bool {
        $stops = $this->orderedStops($ride);
        $lastIndex = count($stops) - 1;

        $originDistKm = $this->haversineKm($originLat, $originLng, $ride->origin_lat, $ride->origin_lng);
        $destDistKm = $this->haversineKm($destLat, $destLng, $ride->destination_lat, $ride->destination_lng);

        // Guard against matching reverse direction when both sets of coordinates are known
        $reverseOriginDist = $this->haversineKm($originLat, $originLng, $ride->destination_lat, $ride->destination_lng);
        $reverseDestDist = $this->haversineKm($destLat, $destLng, $ride->origin_lat, $ride->origin_lng);
        if (
            $reverseOriginDist !== null && $reverseDestDist !== null
            && $reverseOriginDist <= self::NEARBY_RADIUS_KM
            && $reverseDestDist <= self::NEARBY_RADIUS_KM
            && ($originDistKm === null || $originDistKm > self::NEARBY_RADIUS_KM)
        ) {
            return false;
        }

        $matchedOriginIndices = [];
        for ($i = 0; $i < $lastIndex; $i++) {
            $isTextMatch = $this->locationMatches($stops[$i], $origin)
                || ($i === 0 && $ride->origin_address && $this->locationMatches($ride->origin_address, $origin));
            $isPlaceMatch = $i === 0 && $originPlaceId && $ride->origin_place_id === $originPlaceId;
            $isNearbyMatch = $i === 0 && $originDistKm !== null && $originDistKm <= self::NEARBY_RADIUS_KM;

            if ($isTextMatch || $isPlaceMatch || $isNearbyMatch) {
                $matchedOriginIndices[] = $i;
            }
        }

        if ($matchedOriginIndices === []) {
            return false;
        }

        $earliestOriginIdx = $matchedOriginIndices[0];

        for ($j = $earliestOriginIdx + 1; $j <= $lastIndex; $j++) {
            $isTextMatch = $this->locationMatches($stops[$j], $destination)
                || ($j === $lastIndex && $ride->dropoff_point && $this->locationMatches($ride->dropoff_point, $destination))
                || ($j === $lastIndex && $ride->destination_address && $this->locationMatches($ride->destination_address, $destination));
            $isPlaceMatch = $j === $lastIndex && $destinationPlaceId && $ride->destination_place_id === $destinationPlaceId;
            $isNearbyMatch = $j === $lastIndex && $destDistKm !== null && $destDistKm <= self::NEARBY_RADIUS_KM;

            if ($isTextMatch || $isPlaceMatch || $isNearbyMatch) {
                if ($originDistKm !== null) {
                    $ride->setAttribute('origin_distance_km', round($originDistKm, 1));
                }
                if ($destDistKm !== null) {
                    $ride->setAttribute('destination_distance_km', round($destDistKm, 1));
                }

                return true;
            }
        }

        return false;
    }

    private function storeRecentSearch(
        ?int $userId,
        string $visitorId,
        string $origin,
        string $destination,
        ?string $originAddress,
        ?string $destinationAddress,
        ?string $originPlaceId,
        ?string $destinationPlaceId,
        ?float $originLat,
        ?float $originLng,
        ?float $destLat,
        ?float $destLng,
        ?string $date,
        int $passengers,
        ?string $vehicleType,
        int $resultsCount
    ): void {
        RecentSearch::query()
            ->where(function ($q) use ($userId, $visitorId) {
                if ($userId) {
                    $q->where('user_id', $userId)->orWhere('visitor_id', $visitorId);
                } else {
                    $q->where('visitor_id', $visitorId);
                }
            })
            ->whereRaw('LOWER(origin_city) = ?', [strtolower($origin)])
            ->whereRaw('LOWER(destination_city) = ?', [strtolower($destination)])
            ->where('passengers', $passengers)
            ->when(
                $vehicleType,
                fn ($q) => $q->where('vehicle_type', $vehicleType),
                fn ($q) => $q->whereNull('vehicle_type')
            )
            ->when(
                $date,
                fn ($q) => $q->whereDate('journey_date', $date),
                fn ($q) => $q->whereNull('journey_date')
            )
            ->delete();

        RecentSearch::create([
            'user_id' => $userId,
            'visitor_id' => $visitorId,
            'origin_city' => $origin,
            'destination_city' => $destination,
            'origin_address' => $originAddress,
            'destination_address' => $destinationAddress,
            'origin_place_id' => $originPlaceId,
            'destination_place_id' => $destinationPlaceId,
            'origin_lat' => $originLat,
            'origin_lng' => $originLng,
            'destination_lat' => $destLat,
            'destination_lng' => $destLng,
            'journey_date' => $date,
            'passengers' => $passengers,
            'vehicle_type' => $vehicleType,
            'results_count' => $resultsCount,
            'searched_at' => now(),
        ]);

        $keepIds = RecentSearch::query()
            ->where(function ($q) use ($userId, $visitorId) {
                if ($userId) {
                    $q->where('user_id', $userId)->orWhere('visitor_id', $visitorId);
                } else {
                    $q->where('visitor_id', $visitorId);
                }
            })
            ->orderByDesc('searched_at')
            ->limit(6)
            ->pluck('id');

        RecentSearch::query()
            ->where(function ($q) use ($userId, $visitorId) {
                if ($userId) {
                    $q->where('user_id', $userId)->orWhere('visitor_id', $visitorId);
                } else {
                    $q->where('visitor_id', $visitorId);
                }
            })
            ->whereNotIn('id', $keepIds)
            ->delete();
    }

    /**
     * Validate ride creation or update payload.
     *
     * @return array<string, mixed>
     */
    private function validateRidePayload(Request $request, bool $isUpdate): array
    {
        return $request->validate([
            'vehicle_id' => ['nullable', 'integer', 'exists:vehicles,id'],
            'ride_driver_id' => ['nullable', 'integer', 'exists:ride_drivers,id'],
            'driving_driver_name' => ['nullable', 'string', 'max:120'],
            'driving_driver_phone' => ['nullable', 'string', 'max:30'],
            'driving_driver_license' => ['nullable', 'string', 'max:60'],
            'origin_city' => ['required', 'string', 'max:120'],
            'destination_city' => ['required', 'string', 'max:120'],
            'origin_address' => ['nullable', 'string', 'max:255'],
            'destination_address' => ['nullable', 'string', 'max:255'],
            'origin_place_id' => ['nullable', 'string', 'max:255'],
            'destination_place_id' => ['nullable', 'string', 'max:255'],
            'origin_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'origin_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'destination_lat' => ['nullable', 'numeric', 'between:-90,90'],
            'destination_lng' => ['nullable', 'numeric', 'between:-180,180'],
            'pickup_point' => ['nullable', 'string', 'max:500'],
            'pickup_points' => ['nullable', 'array', 'max:15'],
            'pickup_points.*' => ['string', 'max:120'],
            'dropoff_point' => ['nullable', 'string', 'max:255'],
            'journey_date' => ['required', 'date'],
            'departure_time' => ['required', 'string', 'max:10'],
            'arrival_time' => ['nullable', 'string', 'max:10'],
            'duration_label' => ['nullable', 'string', 'max:40'],
            'distance_km' => ['nullable', 'numeric', 'min:0'],
            'available_seats' => ['required', 'integer', $isUpdate ? 'min:0' : 'min:1', 'max:8'],
            'price_per_seat' => ['required', 'numeric', 'min:0'],
            'pricing_mode' => ['nullable', 'in:per_seat,per_km'],
            'price_per_km' => ['nullable', 'numeric', 'min:0'],
            'instructions' => ['nullable', 'string', 'max:1000'],
            'stops' => ['nullable', 'array', 'max:20'],
            'stops.*.name' => ['required_with:stops', 'string', 'max:150'],
            'stops.*.address' => ['nullable', 'string', 'max:255'],
            'stops.*.place_id' => ['nullable', 'string', 'max:255'],
            'stops.*.latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'stops.*.longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'stops.*.distance_from_prev_km' => ['nullable', 'numeric', 'min:0'],
            'stops.*.duration_from_prev_minutes' => ['nullable', 'integer', 'min:0'],
        ]);
    }

    public function driverRides(Request $request): JsonResponse
    {
        $rides = Ride::query()
            ->where('driver_id', $request->user()->id)
            ->with(['vehicle', 'stops', 'segments.fromStop', 'segments.toStop', 'bookings' => fn ($q) => $q->latest()])
            ->orderBy('journey_date')
            ->orderBy('departure_time')
            ->get();

        return response()->json(['rides' => $rides]);
    }

    public function startRide(Request $request, int $id): JsonResponse
    {
        $ride = Ride::find($id);
        if (! $ride) {
            return response()->json(['message' => 'Ride not found.'], 404);
        }
        if ($ride->driver_id !== $request->user()->id && ! $request->user()->isAdmin()) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $updated = app(\App\Services\PointToPointRideService::class)->startRide($ride);

        return response()->json(['message' => 'Ride started.', 'ride' => $updated]);
    }

    public function arriveStop(Request $request, int $id, int $stopId): JsonResponse
    {
        $ride = Ride::find($id);
        if (! $ride) {
            return response()->json(['message' => 'Ride not found.'], 404);
        }
        if ($ride->driver_id !== $request->user()->id && ! $request->user()->isAdmin()) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $stop = $ride->stops()->find($stopId);
        if (! $stop) {
            return response()->json(['message' => 'Stop does not belong to this ride.'], 404);
        }

        $updated = app(\App\Services\PointToPointRideService::class)->arriveStop($ride, $stop);

        return response()->json(['message' => "Arrived at {$stop->name}.", 'ride' => $updated]);
    }

    public function departStop(Request $request, int $id, int $stopId): JsonResponse
    {
        $ride = Ride::find($id);
        if (! $ride) {
            return response()->json(['message' => 'Ride not found.'], 404);
        }
        if ($ride->driver_id !== $request->user()->id && ! $request->user()->isAdmin()) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $stop = $ride->stops()->find($stopId);
        if (! $stop) {
            return response()->json(['message' => 'Stop does not belong to this ride.'], 404);
        }

        $updated = app(\App\Services\PointToPointRideService::class)->departStop($ride, $stop);

        return response()->json(['message' => "Departed from {$stop->name}.", 'ride' => $updated]);
    }

    public function completeRide(Request $request, int $id): JsonResponse
    {
        $ride = Ride::find($id);
        if (! $ride) {
            return response()->json(['message' => 'Ride not found.'], 404);
        }
        if ($ride->driver_id !== $request->user()->id && ! $request->user()->isAdmin()) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $updated = app(\App\Services\PointToPointRideService::class)->completeRide($ride);

        return response()->json(['message' => 'Ride completed.', 'ride' => $updated]);
    }

    public function updateLocation(Request $request, int $id): JsonResponse
    {
        $ride = Ride::find($id);
        if (! $ride) {
            return response()->json(['message' => 'Ride not found.'], 404);
        }
        if ($ride->driver_id !== $request->user()->id && ! $request->user()->isAdmin()) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $res = app(\App\Services\RideGpsService::class)->recordLocation(
            $ride,
            $request->user(),
            (float) $validated['latitude'],
            (float) $validated['longitude']
        );

        return response()->json($res);
    }

    public function calculatePrice(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ride_id' => ['required', 'integer', 'exists:rides,id'],
            'pickup_stop_id' => ['required', 'integer', 'exists:ride_stops,id'],
            'drop_stop_id' => ['required', 'integer', 'exists:ride_stops,id'],
            'passengers' => ['nullable', 'integer', 'min:1', 'max:8'],
        ]);

        $ride = Ride::with('stops')->findOrFail($validated['ride_id']);
        $pickup = $ride->stops->firstWhere('id', (int) $validated['pickup_stop_id']);
        $drop = $ride->stops->firstWhere('id', (int) $validated['drop_stop_id']);

        if (! $pickup || ! $drop || $drop->stop_sequence <= $pickup->stop_sequence) {
            return response()->json(['message' => 'Invalid pickup/drop stop sequence.'], 422);
        }

        if (! in_array($pickup->status, ['upcoming', 'arrived'], true)) {
            return response()->json(['message' => 'Pickup stop has already departed.'], 422);
        }

        $passengers = (int) ($validated['passengers'] ?? 1);
        $p2p = app(\App\Services\PointToPointRideService::class);

        return response()->json([
            'pickup_stop' => $pickup,
            'drop_stop' => $drop,
            'passengers' => $passengers,
            'available_seats' => $p2p->availableSeatsForJourney($ride, $pickup, $drop),
            ...$p2p->calculatePrice($ride, $pickup, $drop, $passengers),
        ]);
    }

    /**
     * Resolve who is driving this ride from a saved RideDriver, custom name, or account owner.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>|JsonResponse
     */
    private function resolveAssignedDriver(User $owner, array $validated): array|JsonResponse
    {
        if (! empty($validated['ride_driver_id'])) {
            $rideDriver = $owner->rideDrivers()->find((int) $validated['ride_driver_id']);
            if (! $rideDriver) {
                return response()->json([
                    'message' => 'Selected driver does not belong to your account.',
                ], 422);
            }

            return [
                'ride_driver_id' => $rideDriver->id,
                'driving_driver_name' => $rideDriver->name,
                'driving_driver_phone' => $rideDriver->phone,
                'driving_driver_license' => $rideDriver->license_number,
            ];
        }

        if (! empty($validated['driving_driver_name']) && trim((string) $validated['driving_driver_name']) !== '') {
            return [
                'ride_driver_id' => null,
                'driving_driver_name' => trim((string) $validated['driving_driver_name']),
                'driving_driver_phone' => ! empty($validated['driving_driver_phone']) ? trim((string) $validated['driving_driver_phone']) : null,
                'driving_driver_license' => ! empty($validated['driving_driver_license']) ? trim((string) $validated['driving_driver_license']) : null,
            ];
        }

        $owner->loadMissing('driverProfile');

        return [
            'ride_driver_id' => null,
            'driving_driver_name' => $owner->name,
            'driving_driver_phone' => $owner->phone,
            'driving_driver_license' => $owner->driverProfile?->license_number,
        ];
    }

    /**
     * Resolve distance_km, duration_label, and arrival_time automatically when omitted.
     *
     * @param  array<string, mixed>  $validated
     * @return array{distance_km: ?float, duration_label: ?string, arrival_time: ?string}
     */
    private function resolveRouteTiming(array $validated, Vehicle $vehicle, ?Ride $existing = null): array
    {
        $originLat = array_key_exists('origin_lat', $validated) && $validated['origin_lat'] !== null
            ? (float) $validated['origin_lat']
            : $existing?->origin_lat;
        $originLng = array_key_exists('origin_lng', $validated) && $validated['origin_lng'] !== null
            ? (float) $validated['origin_lng']
            : $existing?->origin_lng;
        $destLat = array_key_exists('destination_lat', $validated) && $validated['destination_lat'] !== null
            ? (float) $validated['destination_lat']
            : $existing?->destination_lat;
        $destLng = array_key_exists('destination_lng', $validated) && $validated['destination_lng'] !== null
            ? (float) $validated['destination_lng']
            : $existing?->destination_lng;

        $distanceKm = null;
        if (array_key_exists('distance_km', $validated) && $validated['distance_km'] !== null && $validated['distance_km'] !== '') {
            $distanceKm = round((float) $validated['distance_km'], 1);
        } elseif ($originLat !== null && $originLng !== null && $destLat !== null && $destLng !== null) {
            $straightKm = $this->haversineKm($originLat, $originLng, $destLat, $destLng);
            if ($straightKm !== null) {
                $distanceKm = round($straightKm * 1.25, 1);
            }
        } elseif ($existing?->distance_km !== null) {
            $distanceKm = (float) $existing->distance_km;
        }

        $speedByType = [
            'car' => 55,
            'bike' => 45,
            'bicycle' => 45,
            'minitruck' => 40,
            'bigtruck' => 35,
        ];
        $vehicleType = strtolower((string) ($vehicle->vehicle_type ?? 'car'));
        $speedKmh = $speedByType[$vehicleType] ?? 50;

        $durationMinutes = null;
        if ($distanceKm !== null && $distanceKm > 0) {
            $durationMinutes = max(15, (int) round(($distanceKm / $speedKmh) * 60));
        }

        $durationLabel = ! empty($validated['duration_label']) && trim((string) $validated['duration_label']) !== ''
            ? trim((string) $validated['duration_label'])
            : null;
        if ($durationLabel === null && $durationMinutes !== null) {
            $hours = intdiv($durationMinutes, 60);
            $mins = $durationMinutes % 60;
            $durationLabel = $hours > 0
                ? ($mins > 0 ? "{$hours}h {$mins}m" : "{$hours}h")
                : "{$mins}m";
        } elseif ($durationLabel === null) {
            $durationLabel = $existing?->duration_label;
        }

        $arrivalTime = ! empty($validated['arrival_time']) && trim((string) $validated['arrival_time']) !== ''
            ? trim((string) $validated['arrival_time'])
            : null;
        if ($arrivalTime === null && $durationMinutes !== null && preg_match('/^(\d{1,2}):(\d{2})$/', trim((string) $validated['departure_time']), $matches)) {
            $departureMinutes = ((int) $matches[1] * 60) + (int) $matches[2];
            $arrivalTotal = ($departureMinutes + $durationMinutes) % 1440;
            $arrivalTime = sprintf('%02d:%02d', intdiv($arrivalTotal, 60), $arrivalTotal % 60);
        } elseif ($arrivalTime === null) {
            $arrivalTime = $existing?->arrival_time;
        }

        return [
            'distance_km' => $distanceKm,
            'duration_label' => $durationLabel,
            'arrival_time' => $arrivalTime,
        ];
    }
}
