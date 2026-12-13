<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DriverController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $today = now()->toDateString();

        $query = User::query()
            ->where('is_active', true)
            ->where(function ($q) use ($today) {
                $q->where('role', User::ROLE_DRIVER)
                    ->orWhereHas('rides', function ($rq) use ($today) {
                        $rq->where('status', 'scheduled')
                            ->whereDate('journey_date', '>=', $today);
                    });
            })
            ->with([
                'driverProfile',
                'vehicles',
                'rides' => function ($rideQuery) use ($today) {
                    $rideQuery
                        ->with('vehicle:id,vehicle_type,make,model,color,fuel_type,plate_number,body_type,load_capacity,bike_type,engine_capacity,vehicle_image')
                        ->where('status', 'scheduled')
                        ->whereDate('journey_date', '>=', $today)
                        ->orderBy('journey_date')
                        ->orderBy('departure_time');
                },
            ]);

        if ($search !== '') {
            $query->where(function ($subQuery) use ($search) {
                $subQuery
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('destination_city', 'like', "%{$search}%")
                    ->orWhere('pickup_point', 'like', "%{$search}%")
                    ->orWhereHas('vehicles', function ($vehicleQuery) use ($search) {
                        $vehicleQuery
                            ->where('vehicle_type', 'like', "%{$search}%")
                            ->orWhere('make', 'like', "%{$search}%")
                            ->orWhere('model', 'like', "%{$search}%")
                            ->orWhere('plate_number', 'like', "%{$search}%");
                    })
                    ->orWhereHas('rides', function ($rideQuery) use ($search) {
                        $rideQuery
                            ->where('origin_city', 'like', "%{$search}%")
                            ->orWhere('destination_city', 'like', "%{$search}%")
                            ->orWhere('pickup_point', 'like', "%{$search}%");
                    });
            });
        }

        return response()->json([
            'drivers' => $query->orderByDesc('id')->get(),
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $today = now()->toDateString();
        $authUser = $request->user('sanctum');

        $driver = User::query()
            ->where('id', $id)
            ->with([
                'driverProfile',
                'vehicles',
                'rides' => function ($rideQuery) use ($today) {
                    $rideQuery
                        ->with('vehicle:id,vehicle_type,make,model,color,fuel_type,plate_number,body_type,load_capacity,bike_type,engine_capacity,vehicle_image')
                        ->where('status', 'scheduled')
                        ->whereDate('journey_date', '>=', $today)
                        ->orderBy('journey_date')
                        ->orderBy('departure_time');
                },
            ])
            ->first();

        if (! $driver) {
            return response()->json(['message' => 'Driver not found.'], 404);
        }

        if ($authUser && ($authUser->id === $driver->id || $authUser->isAdmin())) {
            $driver->load([
                'driverBookings' => function ($bookingQuery) {
                    $bookingQuery
                        ->with('ride:id,origin_city,destination_city,journey_date,departure_time,price_per_seat,status,driving_driver_name')
                        ->latest();
                },
            ]);
        }

        \App\Models\Ride::syncCompletedRides();

        $myBookings = [];
        $activeBookings = [];
        if ($authUser && $authUser->id !== $driver->id) {
            $myBookings = Booking::query()
                ->where('driver_id', $driver->id)
                ->where('passenger_id', $authUser->id)
                ->with('ride:id,origin_city,destination_city,journey_date,departure_time,arrival_time,duration_label,price_per_seat,status,driving_driver_name')
                ->latest()
                ->get();

            $activeBookings = Booking::query()
                ->where('passenger_id', $authUser->id)
                ->whereIn('status', [Booking::STATUS_PENDING, Booking::STATUS_ACCEPTED])
                ->whereHas('ride', fn ($q) => $q->where('status', \App\Models\Ride::STATUS_SCHEDULED))
                ->with('ride:id,origin_city,destination_city,journey_date,departure_time,arrival_time,duration_label,status')
                ->latest()
                ->get();
        }

        return response()->json([
            'driver' => $driver,
            'my_bookings' => $myBookings,
            'active_bookings' => $activeBookings,
            'booked_dates' => [],
        ]);
    }
}
