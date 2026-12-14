<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Ride;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user()->load([
            'driverProfile',
            'vehicles' => fn ($q) => $q->with(['vehicleMake:id,name,vehicle_type', 'vehicleModel:id,name,vehicle_type'])->latest(),
            'rideDrivers' => fn ($q) => $q->orderByDesc('is_active')->latest(),
            'rides' => fn ($q) => $q->with([
                'vehicle:id,vehicle_type,make,model,custom_make,custom_model,year,color,fuel_type,plate_number,seats,total_seats,available_passenger_seats,bike_type,engine_capacity,body_type,number_of_wheels,axle_count,gross_vehicle_weight,load_capacity,vehicle_image',
                'rideDriver:id,name,phone,license_number,is_active',
                'stops',
                'segments.fromStop',
                'segments.toStop',
                'bookings' => fn ($bq) => $bq->latest(),
            ])->orderBy('journey_date')->orderBy('departure_time'),
            'driverBookings' => fn ($q) => $q->with('ride:id,origin_city,destination_city,journey_date,departure_time,price_per_seat,status,cancellation_status,driving_driver_name')->latest(),
        ]);

        $myBookings = Booking::query()
            ->where('passenger_id', $user->id)
            ->with([
                'ride:id,driver_id,origin_city,destination_city,pickup_point,dropoff_point,journey_date,departure_time,arrival_time,price_per_seat,vehicle_id,status,driving_driver_name,driving_driver_phone',
                'ride.vehicle:id,vehicle_type,make,model,color,fuel_type,plate_number,body_type,load_capacity,vehicle_image',
                'driver:id,name,phone,avatar_url',
            ])
            ->latest()
            ->get();

        $notifications = UserNotification::query()
            ->where('user_id', $user->id)
            ->latest()
            ->limit(20)
            ->get();

        $unreadNotificationsCount = UserNotification::query()
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->count();

        return response()->json([
            'user' => $user,
            'driver_profile' => $user->driverProfile,
            'vehicles' => $user->vehicles,
            'ride_drivers' => $user->rideDrivers,
            'published_rides' => $user->rides,
            'incoming_requests' => $user->driverBookings,
            'my_bookings' => $myBookings,
            'notifications' => $notifications,
            'unread_notifications_count' => $unreadNotificationsCount,
            'stats' => [
                'vehicles_count' => $user->vehicles->count(),
                'drivers_count' => $user->rideDrivers->count() + 1,
                'published_rides' => $user->rides->where('status', 'scheduled')->count(),
                'pending_incoming_requests' => $user->driverBookings->where('status', Booking::STATUS_PENDING)->count(),
                'my_accepted_bookings' => $myBookings->where('status', Booking::STATUS_ACCEPTED)->count(),
                'my_pending_bookings' => $myBookings->where('status', Booking::STATUS_PENDING)->count(),
            ],
        ]);
    }

    public function admin(Request $request): JsonResponse
    {
        $pendingCancelRides = Ride::query()
            ->where('status', 'scheduled')
            ->where('cancellation_status', Ride::CANCELLATION_PENDING_ADMIN)
            ->with([
                'driver:id,name,email,phone',
                'vehicle:id,vehicle_type,make,model,plate_number',
            ])
            ->withCount([
                'bookings as active_bookings_count' => fn ($q) => $q->whereIn('status', [Booking::STATUS_PENDING, Booking::STATUS_ACCEPTED]),
            ])
            ->orderBy('cancellation_requested_at')
            ->get();

        $pendingBookingCancellations = Booking::query()
            ->where('status', Booking::STATUS_ACCEPTED)
            ->where('cancellation_status', Booking::CANCELLATION_PENDING_ADMIN)
            ->with([
                'ride:id,origin_city,destination_city,journey_date,departure_time,driving_driver_name',
                'driver:id,name,email,phone',
            ])
            ->orderBy('cancellation_requested_at')
            ->get();

        $scheduledRides = Ride::query()
            ->where('status', 'scheduled')
            ->with([
                'driver:id,name,email,phone',
                'vehicle:id,vehicle_type,make,model,plate_number',
            ])
            ->withCount([
                'bookings as active_bookings_count' => fn ($q) => $q->whereIn('status', [Booking::STATUS_PENDING, Booking::STATUS_ACCEPTED]),
            ])
            ->orderBy('journey_date')
            ->orderBy('departure_time')
            ->limit(25)
            ->get();

        $recentRideCancellations = Ride::query()
            ->whereIn('cancellation_status', [Ride::CANCELLATION_APPROVED, Ride::CANCELLATION_REJECTED])
            ->with(['driver:id,name,email', 'vehicle:id,make,model,plate_number'])
            ->orderByDesc('cancellation_reviewed_at')
            ->limit(15)
            ->get();

        $recentPassengerCancellations = Booking::query()
            ->where('status', Booking::STATUS_CANCELLED)
            ->where('cancelled_by', 'passenger')
            ->with([
                'ride:id,origin_city,destination_city,journey_date,departure_time',
                'driver:id,name',
            ])
            ->orderByDesc('cancelled_at')
            ->limit(15)
            ->get();

        $users = User::query()
            ->withCount(['rides', 'bookings'])
            ->latest()
            ->get([
                'id',
                'name',
                'email',
                'phone',
                'role',
                'is_active',
                'destination_city',
                'pickup_point',
                'created_at',
            ]);

        return response()->json([
            'user' => $request->user(),
            'users' => $users,
            'stats' => [
                'total_users' => $users->count(),
                'drivers' => User::where('role', User::ROLE_DRIVER)->orWhereHas('rides')->count(),
                'passengers' => User::where('role', User::ROLE_PASSENGER)->count(),
                'pending_ride_cancellations' => $pendingCancelRides->count(),
                'pending_booking_cancellations' => $pendingBookingCancellations->count(),
                'scheduled_rides' => Ride::where('status', 'scheduled')->count(),
                'passenger_cancellations' => Booking::where('status', Booking::STATUS_CANCELLED)
                    ->where('cancelled_by', 'passenger')
                    ->count(),
            ],
            'pending_ride_cancellations' => $pendingCancelRides,
            'pending_booking_cancellations' => $pendingBookingCancellations,
            'scheduled_rides' => $scheduledRides,
            'recent_ride_cancellations' => $recentRideCancellations,
            'recent_passenger_cancellations' => $recentPassengerCancellations,
        ]);
    }
}
